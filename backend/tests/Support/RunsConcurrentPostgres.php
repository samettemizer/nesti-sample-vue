<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

trait RunsConcurrentPostgres
{
    /**
     * Run committed operations on independent connections, contending on a real parent-held row lock.
     * Fixtures must already be committed. Expected business exceptions belong inside the callbacks.
     *
     * @param array<Closure(): mixed> $operations
     * @param Closure(): void $holdLock
     * @return array<mixed>
     */
    protected function runConcurrentPostgres(array $operations, Closure $holdLock): array
    {
        $this->assertTrue(function_exists('pcntl_fork') && function_exists('posix_kill'), 'Concurrency tests require pcntl and posix.');
        $this->assertSame(0, DB::transactionLevel(), 'Concurrent fixtures must be committed, not wrapped in DatabaseTransactions.');
        $this->assertGreaterThanOrEqual(2, count($operations));

        // A PDO socket inherited across fork can corrupt its parent's PostgreSQL session on destruction.
        foreach (array_keys(DB::getConnections()) as $connection) {
            DB::purge($connection);
        }

        $workers = [];
        try {
            foreach ($operations as $operation) {
                $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
                if ($sockets === false) {
                    throw new RuntimeException('Cannot create worker synchronization sockets.');
                }
                $pid = pcntl_fork();
                if ($pid === -1) {
                    fclose($sockets[0]);
                    fclose($sockets[1]);
                    throw new RuntimeException('Cannot fork PostgreSQL test worker.');
                }
                if ($pid === 0) {
                    fclose($sockets[0]);
                    foreach ($workers as $worker) {
                        fclose($worker['socket']);
                    }
                    $this->runPostgresWorker($sockets[1], $operation);
                }
                fclose($sockets[1]);
                stream_set_timeout($sockets[0], 25);
                $workers[] = ['pid' => $pid, 'socket' => $sockets[0], 'reaped' => false];
            }

            foreach ($workers as $index => $worker) {
                $ready = $this->readPostgresWorker($worker['socket']);
                $this->assertSame('ready', $ready['phase'] ?? null, json_encode($ready));
                $workers[$index]['backendPid'] = $ready['backendPid'];
            }

            DB::beginTransaction();
            $holdLock();
            foreach ($workers as $worker) {
                $this->assertSame(3, fwrite($worker['socket'], "go\n"));
                $deadline = hrtime(true) + 5_000_000_000;
                do {
                    DB::select('SELECT pg_stat_clear_snapshot()');
                    $activity = DB::selectOne('SELECT wait_event_type FROM pg_stat_activity WHERE pid = ?', [$worker['backendPid']]);
                    if (($activity->wait_event_type ?? null) === 'Lock') {
                        break;
                    }
                    usleep(10_000);
                } while (hrtime(true) < $deadline);
                $this->assertSame('Lock', $activity->wait_event_type ?? null, 'Worker never contended on the held PostgreSQL row lock.');
            }
            DB::commit();

            $results = [];
            foreach ($workers as $index => $worker) {
                $message = $this->readPostgresWorker($worker['socket']);
                $this->assertSame('result', $message['phase'] ?? null, json_encode($message));
                $deadline = hrtime(true) + 3_000_000_000;
                do {
                    $exited = pcntl_waitpid($worker['pid'], $status, WNOHANG);
                    if ($exited !== 0) {
                        break;
                    }
                    usleep(10_000);
                } while (hrtime(true) < $deadline);
                $workers[$index]['reaped'] = $exited === $worker['pid'];
                $this->assertTrue($workers[$index]['reaped'], 'Worker did not exit after publishing its result.');
                $this->assertTrue(pcntl_wifexited($status));
                $this->assertSame(0, pcntl_wexitstatus($status));
                $results[] = $message['result'];
            }

            return $results;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if (is_resource($worker['socket'])) {
                    fclose($worker['socket']);
                }
                if (! $worker['reaped']) {
                    $exited = pcntl_waitpid($worker['pid'], $status, WNOHANG);
                    if ($exited === 0) {
                        posix_kill($worker['pid'], SIGKILL);
                        pcntl_waitpid($worker['pid'], $status);
                    }
                }
            }
        }
    }

    private function runPostgresWorker(mixed $socket, Closure $operation): never
    {
        $exitCode = 0;
        try {
            $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username, pg_backend_pid() AS pid');
            if ($identity->database !== 'fuat_laravel_test' || $identity->username !== 'fuat_laravel_test') {
                throw new RuntimeException('Refusing concurrent writes outside the isolated PostgreSQL test database and role.');
            }
            DB::statement("SET lock_timeout TO '15s'");
            DB::statement("SET statement_timeout TO '20s'");
            stream_set_timeout($socket, 25);
            fwrite($socket, json_encode(['phase' => 'ready', 'backendPid' => $identity->pid], JSON_THROW_ON_ERROR)."\n");
            if (fgets($socket) !== "go\n") {
                throw new RuntimeException('Worker did not receive its start signal.');
            }
            $result = $operation();
            if (DB::transactionLevel() !== 0) {
                throw new RuntimeException('Worker operation returned with an uncommitted transaction.');
            }
            $message = ['phase' => 'result', 'result' => $result];
        } catch (Throwable $exception) {
            $exitCode = 1;
            $message = ['phase' => 'error', 'exception' => $exception::class, 'message' => $exception->getMessage()];
        }
        fwrite($socket, json_encode($message, JSON_THROW_ON_ERROR)."\n");
        fclose($socket);
        DB::disconnect();
        exit($exitCode);
    }

    private function readPostgresWorker(mixed $socket): array
    {
        $line = fgets($socket);
        $this->assertNotFalse($line, 'Worker closed its socket or exceeded the synchronization timeout.');

        return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }
}
