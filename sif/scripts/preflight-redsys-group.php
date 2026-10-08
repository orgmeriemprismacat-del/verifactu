<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = (string) ($config['env'] ?? 'local');
$groupCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$groupLegacyDrainConfirmed = filter_var(
    getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$repoRoot = dirname(dirname(__DIR__));
$checks = [
    'environment_not_production' => $env !== 'production',
    'redsys_merchant_key_configured' => (string) ($config['redsys']['merchant_key'] ?? '') !== '',
    'legacy_db_configured' => (string) ($config['legacy_db']['dsn'] ?? '') !== '',
    'group_cutover_enabled' => $groupCutoverEnabled,
    'group_legacy_drain_confirmed' => $groupLegacyDrainConfirmed,
    'group_cutover_and_drain_consistent' =>
        $groupCutoverEnabled && $groupLegacyDrainConfirmed,
    'group_legacy_callback_retired' => groupLegacyCallbackRetired(
        $repoRoot . '/codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentGrupAutomatic.php'
    ) && groupLegacyCallbackRetired(
        $repoRoot . '/codi-drive/web-actual/realitzaPagamentGrupAutomatic.php'
    ),
    'sif_database_connectivity' => false,
    'legacy_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'fact_rels_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'redsys_notifications_table' => false,
    'redsys_payment_intent_table' => false,
    'redsys_callback_queue_table' => false,
    'commercial_operation_table' => false,
    'commercial_operation_party_table' => false,
    'commercial_operation_line_table' => false,
    'operation_line_invoice_link_table' => false,
    'group_commercial_staging_present' => is_file(
        dirname(__DIR__) . '/src/Service/GroupInvoiceCommercialStager.php'
    ),
    'group_intent_service_present' => is_file(
        dirname(__DIR__) . '/src/Service/RedsysGroupPaymentIntentService.php'
    ),
    'group_intent_endpoint_present' => is_file(
        dirname(__DIR__) . '/public/api/redsys/group-intent.php'
    ),
    'fiscal_chain_state_seeded' => false,
    'legacy_inscripcions_table' => false,
    'legacy_curs_table' => false,
    'legacy_respGrups_table' => false,
];
$errors = [];

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    $checks['factura_table'] = tableExists($sifDb, 'factura');
    $checks['factura_linia_table'] = tableExists($sifDb, 'factura_linia');
    $checks['fact_rels_table'] = tableExists($sifDb, 'fact_rels');
    $checks['payment_transaction_table'] = tableExists($sifDb, 'payment_transaction');
    $checks['payment_allocation_table'] = tableExists($sifDb, 'payment_allocation');
    $checks['redsys_notifications_table'] = tableExists($sifDb, 'redsys_notifications');
    $checks['redsys_payment_intent_table'] = tableExists($sifDb, 'redsys_payment_intent');
    $checks['redsys_callback_queue_table'] = tableExists($sifDb, 'redsys_callback_queue');
    $checks['commercial_operation_table'] = tableExists($sifDb, 'commercial_operation');
    $checks['commercial_operation_party_table'] = tableExists($sifDb, 'commercial_operation_party');
    $checks['commercial_operation_line_table'] = tableExists($sifDb, 'commercial_operation_line');
    $checks['operation_line_invoice_link_table'] = tableExists($sifDb, 'operation_line_invoice_link');
    $checks['fiscal_chain_state_seeded'] = rowExists(
        $sifDb,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

try {
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $checks['legacy_database_connectivity'] = true;
    $checks['legacy_inscripcions_table'] = tableExists($legacyDb, 'inscripcions');
    $checks['legacy_curs_table'] = tableExists($legacyDb, 'curs');
    $checks['legacy_respGrups_table'] = tableExists($legacyDb, 'respGrups');
} catch (\Throwable $exception) {
    $errors['legacy_database'] = $exception->getMessage();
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

function groupLegacyCallbackRetired(string $path): bool
{
    $source = @file_get_contents($path);

    return is_string($source)
        && str_contains($source, 'SIF_REDSYS_GROUP_CUTOVER_ENABLED')
        && str_contains($source, 'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED')
        && str_contains($source, 'http_response_code(410)');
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
