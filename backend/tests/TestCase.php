<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $settings = $app['config']->get('database.connections.'.$connection, []);

        if (! $app->environment('testing') || $connection !== 'pgsql'
            || ($settings['database'] ?? null) !== 'fuat_laravel_test'
            || ($settings['username'] ?? null) !== 'fuat_laravel_test'
            || ! empty($settings['url']) || ! empty($settings['read']) || ! empty($settings['write'])) {
            throw new RuntimeException('Tests require APP_ENV=testing and the isolated fuat_laravel_test PostgreSQL database and login.');
        }

        $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username, rolsuper, rolcreatedb, rolcreaterole FROM pg_roles WHERE rolname = current_user');
        if ($identity->database !== 'fuat_laravel_test' || $identity->username !== 'fuat_laravel_test'
            || $identity->rolsuper || $identity->rolcreatedb || $identity->rolcreaterole) {
            throw new RuntimeException('Unsafe PostgreSQL test connection; no migration or test mutation was permitted.');
        }

        return $app;
    }
}
