<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = (string) ($config['env'] ?? 'local');
$intranetRoot = dirname(__DIR__, 2) . '/codi-drive/intranet-actual';
$checks = [
    'environment_not_production' => $env !== 'production',
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'workspace_endpoint_secure' => fileContainsAll(
        $intranetRoot . '/ajax/alumnes/efectuarPagament.php',
        [
            "REQUEST_METHOD",
            "!== 'POST'",
            'LegacyInvoiceMutationAuthorization::assertSameOrigin()',
            'LegacyInvoiceMutationAuthorization::assertCanEdit',
            'HTTP_X_CSRF_TOKEN',
            'hash_equals($csrfSession, $csrfReceived)',
            'registerPayment(',
        ]
    ),
    'workspace_csrf_present' => fileContainsAll(
        $intranetRoot . '/alumnes-pagaments.php',
        ['csrf_alumnes_pagaments', 'random_bytes(32)', 'csrf-token-alumnes-pagaments']
    ) && fileContainsAll(
        $intranetRoot . '/js/alumnes-pagaments.js',
        ['X-CSRF-Token', 'X-Requested-With', 'sifCsrfToken']
    ),
    'old_get_mutations_retired' => fileContainsAll(
        $intranetRoot . '/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php',
        ['http_response_code(410)', 'mutation_performed']
    ) && fileContainsAll(
        $intranetRoot . '/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php',
        ['http_response_code(410)', 'mutation_performed']
    ),
    'tpv_reconciliation_csrf_present' => fileContainsAll(
        $intranetRoot . '/ajax/alumnes/analitzarFitxerTPV.php',
        [
            'LegacyInvoiceMutationAuthorization::assertCanEdit',
            'HTTP_X_CSRF_TOKEN',
            'hash_equals($csrfSession, $csrfReceived)',
            'reconcileTpvFile(',
        ]
    ) && fileContainsAll(
        $intranetRoot . '/js/alumnes-pagaments.js',
        [
            'alumnes/analitzarFitxerTPV.php',
            '"X-CSRF-Token": csrfToken',
            '"X-Requested-With": "XMLHttpRequest"',
        ]
    ),
    'fiscal_chain_state_seeded' => false,
];
$errors = [];

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    $checks['factura_table'] = tableExists($sifDb, 'factura');
    $checks['payment_transaction_table'] = tableExists($sifDb, 'payment_transaction');
    $checks['payment_allocation_table'] = tableExists($sifDb, 'payment_allocation');
    $checks['fiscal_chain_state_seeded'] = rowExists(
        $sifDb,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => count($failed) === 0,
    'environment' => $env,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}

if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit(count($failed) === 0 ? 0 : 1);

function fileContainsAll(string $path, array $needles): bool
{
    if (!is_file($path)) {
        return false;
    }

    $source = file_get_contents($path);
    if (!is_string($source)) {
        return false;
    }

    foreach ($needles as $needle) {
        if (!str_contains($source, (string) $needle)) {
            return false;
        }
    }

    return true;
}

function tableExists(\PDO $db, string $table): bool
{
    $stmt = $db->query('SHOW TABLES LIKE ' . $db->quote($table));

    return $stmt !== false && $stmt->fetchColumn() !== false;
}

function rowExists(\PDO $db, string $sql): bool
{
    $stmt = $db->query($sql);

    return $stmt !== false && (int) $stmt->fetchColumn() === 1;
}
