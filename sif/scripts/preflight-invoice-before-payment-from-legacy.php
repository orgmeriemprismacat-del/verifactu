<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\InvoiceBeforePaymentEvidenceSchemaPreflight;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));

$checks = [
    'environment_not_production' => in_array($env, ['development', 'test', 'testing', 'preproduction', 'local'], true),
    'sif_database_connectivity' => false,
    'sif_invoice_before_payment_coverage_table' => false,
    'sif_billing_profile_history_table' => false,
    'sif_billing_profile_history_columns' => false,
    'sif_billing_profile_unique_version' => false,
    'sif_billing_profile_storage' => false,
    'sif_audit_event_table' => false,
    'sif_audit_event_columns' => false,
    'sif_audit_event_storage' => false,
    'legacy_web_database_connectivity' => false,
    'legacy_web_inscripcions_table' => false,
    'legacy_web_curs_table' => false,
    'legacy_intranet_database_connectivity' => false,
    'legacy_intranet_entitats_table' => false,
    'legacy_intranet_entitats_resp_table' => false,
];
$errors = [];

// Production must be rejected BEFORE any connection is even attempted.
// This is a read-only deployment preflight, not a production data inspector.
if (!$checks['environment_not_production']) {
    echo json_encode([
        'ok' => false,
        'environment' => $env,
        'checks' => $checks,
        'failed' => array_keys($checks),
        'error' => 'UC004 preflight requires a known non-production environment; no database was contacted',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    $checks['sif_invoice_before_payment_coverage_table'] = tableExists(
        $sifDb,
        'invoice_before_payment_coverage'
    );
    $checks = array_replace($checks, InvoiceBeforePaymentEvidenceSchemaPreflight::inspect($sifDb));
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

try {
    $legacyWebDb = ConnectionFactory::makeLegacy($config);
    $checks['legacy_web_database_connectivity'] = true;
    $checks['legacy_web_inscripcions_table'] = tableExists($legacyWebDb, 'inscripcions');
    $checks['legacy_web_curs_table'] = tableExists($legacyWebDb, 'curs');
} catch (\Throwable $exception) {
    $errors['legacy_web_database'] = $exception->getMessage();
}

try {
    $legacyIntranetDb = ConnectionFactory::makeLegacyIntranet($config);
    $checks['legacy_intranet_database_connectivity'] = true;
    $checks['legacy_intranet_entitats_table'] = tableExists($legacyIntranetDb, 'entitats');
    $checks['legacy_intranet_entitats_resp_table'] = tableExists($legacyIntranetDb, 'entitats_resp');
} catch (\Throwable $exception) {
    $errors['legacy_intranet_database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));

$result = [
    'ok' => $failed === [],
    'environment' => $env,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}
if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);

function tableExists(\PDO $db, string $table): bool
{
    $stmt = $db->query('SHOW TABLES LIKE ' . $db->quote($table));

    return $stmt !== false && $stmt->fetchColumn() !== false;
}
