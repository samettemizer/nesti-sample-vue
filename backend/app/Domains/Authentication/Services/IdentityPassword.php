<?php

namespace App\Domains\Authentication\Services;

final class IdentityPassword
{
    public function hash(string $password): string
    {
        $salt = random_bytes(16);
        return base64_encode("\x01".pack('NNN', 2, 100000, 16).$salt.hash_pbkdf2('sha512', $password, $salt, 100000, 32, true));
    }

    public function verify(string $password, ?string $encoded): bool
    {
        if ($encoded === null || strlen($encoded) > 4096) {
            return false;
        }
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || $bytes === '' || base64_encode($bytes) !== $encoded) {
            return false;
        }
        if ($bytes[0] === "\x00") {
            return strlen($bytes) === 49 && hash_equals(substr($bytes, 17), hash_pbkdf2('sha1', $password, substr($bytes, 1, 16), 1000, 32, true));
        }
        if ($bytes[0] !== "\x01" || strlen($bytes) < 13) {
            return false;
        }
        $header = unpack('Nprf/Niterations/NsaltLength', substr($bytes, 1, 12));
        $algorithm = [0 => 'sha1', 1 => 'sha256', 2 => 'sha512'][$header['prf']] ?? null;
        $saltLength = $header['saltLength'];
        $iterations = $header['iterations'];
        // Bound corrupted work factors before PBKDF2 can exhaust a request worker.
        if ($algorithm === null || $iterations < 1 || $iterations > 10000000 || $saltLength < 16 || $saltLength > strlen($bytes) - 29) {
            return false;
        }
        $subkey = substr($bytes, 13 + $saltLength);
        return hash_equals($subkey, hash_pbkdf2($algorithm, $password, substr($bytes, 13, $saltLength), $iterations, strlen($subkey), true));
    }

    public function needsRehash(string $encoded): bool
    {
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || strlen($bytes) < 13 || $bytes[0] !== "\x01") {
            return true;
        }
        $header = unpack('Nprf/Niterations', substr($bytes, 1, 8));
        return $header['prf'] !== 2 || $header['iterations'] < 100000;
    }

    public function errors(string $password): array
    {
        $errors = [];
        if (mb_strlen($password) < 10) {
            $errors[] = 'Passwords must be at least 10 characters.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Passwords must have at least one digit ('0'-'9').";
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Passwords must have at least one lowercase ('a'-'z').";
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "Passwords must have at least one uppercase ('A'-'Z').";
        }
        return $errors;
    }
}
