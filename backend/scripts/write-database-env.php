<?php

declare(strict_types=1);

// Invoked only by explicit provisioning; no credentials are printed.
[$script, $destination, $database, $credentials] = $argv;
if (! in_array($database, ['fuat_laravel', 'fuat_laravel_test'], true) || is_link($destination)) {
    throw new RuntimeException('Unsafe environment destination.');
}
$password = trim(file_get_contents($credentials));
if (! preg_match('/\A[a-f0-9]{96}\z/', $password)) {
    throw new RuntimeException('Invalid provisioned database credential.');
}
$content = is_file($destination) ? file_get_contents($destination) : '';
if ($content === '' && $database === 'fuat_laravel_test' && is_file(dirname($destination).'/.env')) {
    $content = file_get_contents(dirname($destination).'/.env');
}
$values = [
    'APP_ENV' => $database === 'fuat_laravel_test' ? 'testing' : 'local',
    'APP_DEBUG' => 'false',
    'DB_CONNECTION' => 'pgsql',
    'DB_URL' => '',
    'DB_HOST' => 'fuat-db',
    'DB_PORT' => '5432',
    'DB_DATABASE' => $database,
    'DB_USERNAME' => $database,
    'DB_PASSWORD' => $password,
];
if (! preg_match('/^APP_KEY=["\']?base64:[A-Za-z0-9+\/=]+["\']?\s*$/m', $content)) {
    $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
}
$lines = preg_split('/\r?\n/', $content);
foreach ($values as $key => $value) {
    $lines = array_values(array_filter($lines, fn ($line) => ! preg_match('/^\s*(?:export\s+)?'.preg_quote($key, '/').'\s*=/', $line)));
    $lines[] = $key.'='.$value;
}
$temporary = tempnam(dirname($destination), '.provision-');
try {
    chmod($temporary, 0600);
    if (file_put_contents($temporary, implode("\n", $lines)."\n", LOCK_EX) === false || ! rename($temporary, $destination)) {
        throw new RuntimeException('Could not persist database credentials.');
    }
} finally {
    if (is_file($temporary)) {
        unlink($temporary);
    }
}
