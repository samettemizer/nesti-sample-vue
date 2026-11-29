<?php

// The dev container injects the app DB env into $_SERVER, which Laravel reads before PHPUnit's <env> ($_ENV/putenv).
if (($_SERVER['DB_USERNAME'] ?? 'fuat_laravel_test') !== 'fuat_laravel_test') {
    unset($_SERVER['DB_PASSWORD'], $_ENV['DB_PASSWORD']);
    putenv('DB_PASSWORD');
}

$_SERVER = array_merge($_SERVER, $_ENV);

require __DIR__.'/../vendor/autoload.php';
