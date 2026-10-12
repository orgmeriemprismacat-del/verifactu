<?php

require dirname(__DIR__) . '/src/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Prisma\\Sif\\Tests\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Explicit synthetic postal fixture for test runners and their subprocesses.
// Never loaded by production entry points. Tests that exercise missing fields
// temporarily unset individual keys and restore the original values.
foreach ([
    'SIF_ISSUER_ADDRESS' => 'Carrer Fiscal de Prova 12',
    'SIF_ISSUER_POSTAL_CODE' => '08001',
    'SIF_ISSUER_CITY' => 'Barcelona',
    'SIF_ISSUER_PROVINCE' => 'Barcelona',
    'SIF_ISSUER_COUNTRY' => 'ES',
] as $key => $value) {
    if (getenv($key) === false || trim((string) getenv($key)) === '') {
        putenv($key . '=' . $value);
    }
}

date_default_timezone_set('Europe/Madrid');
