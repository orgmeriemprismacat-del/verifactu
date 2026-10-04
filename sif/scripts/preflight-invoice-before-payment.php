<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\FiscalDocumentRendererFactoryInterface;
use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtoupper(trim((string) ($config['env'] ?? 'local')));
$qualified = in_array($env, ['PREPROD', 'PREPRODUCTION', 'PROD', 'PRODUCTION'], true);
$production = in_array($env, ['PROD', 'PRODUCTION'], true);

$documents = $config['documents'] ?? [];
$uc004 = $config['invoice_before_payment'] ?? [];
$issuer = $config['issuer'] ?? [];
$aeat = $config['aeat'] ?? [];

$enqueueDocuments = !empty($documents['uc004_enqueue_on_issue']);
$documentGeneratorVersion = trim((string) ($documents['uc004_generator_version'] ?? ''));
$documentRoot = trim((string) ($documents['root'] ?? ''));

$checks = [
    'environment_not_production' => !$production,
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'factura_registres_table' => false,
    'fiscal_queue_table' => false,
    'fact_rels_table' => false,
    'invoice_before_payment_coverage_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'document_job_table' => false,
    'factura_documents_table' => false,
    'fiscal_chain_state_seeded' => false,
    'document_queue_configuration_safe' =>
        !$enqueueDocuments || $documentGeneratorVersion !== '',
    'document_root_ready_if_queue_enabled' =>
        !$enqueueDocuments || documentRootReady($documentRoot),
    'document_renderer_factory_ready_if_queue_enabled' =>
        !$enqueueDocuments || rendererFactoryReady(
            (string) ($documents['uc004_renderer_factory_class'] ?? '')
        ),
    'aeat_mapping_ready_if_qualified' =>
        !$qualified || aeatMappingReady($uc004),
    'aeat_identity_ready_if_qualified' =>
        !$qualified || aeatIdentityReady($issuer, $aeat),
];
$errors = [];

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    $checks['factura_table'] = tableExists($sifDb, 'factura');
    $checks['factura_linia_table'] = tableExists($sifDb, 'factura_linia');
    $checks['factura_registres_table'] = tableExists($sifDb, 'factura_registres');
    $checks['fiscal_queue_table'] = tableExists($sifDb, 'fiscal_queue');
    $checks['fact_rels_table'] = tableExists($sifDb, 'fact_rels');
    $checks['invoice_before_payment_coverage_table'] = tableExists(
        $sifDb,
        'invoice_before_payment_coverage'
    );
    $checks['payment_transaction_table'] = tableExists($sifDb, 'payment_transaction');
    $checks['payment_allocation_table'] = tableExists($sifDb, 'payment_allocation');
    $checks['document_job_table'] = tableExists($sifDb, 'document_job');
    $checks['factura_documents_table'] = tableExists($sifDb, 'factura_documents');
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
    'qualified_environment' => $qualified,
    'document_enqueue_enabled' => $enqueueDocuments,
    'checks' => $checks,
    'known_pending' => [
        'document_renderer_pdf_qr_xml',
        'document_worker_entrypoint_supervision',
        'cross_channel_coverage_classifier',
        'uc002_secure_channel_pr167_e2e',
    ],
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
exit(count($failed) === 0 ? 0 : 1);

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

function documentRootReady(string $root): bool
{
    if ($root === '') {
        return false;
    }

    $resolved = realpath($root);

    return $resolved !== false && is_dir($resolved) && is_writable($resolved);
}

function aeatMappingReady(array $uc004): bool
{
    foreach (['aeat_tax_code', 'aeat_regime_key', 'aeat_exemption_reason'] as $key) {
        if (trim((string) ($uc004[$key] ?? '')) === '') {
            return false;
        }
    }

    return true;
}

function aeatIdentityReady(array $issuer, array $aeat): bool
{
    $issuerNif = strtoupper(trim((string) ($issuer['nif'] ?? '')));
    $issuerName = trim((string) ($issuer['name'] ?? ''));

    if ($issuerNif === '' || $issuerNif === 'G00000000' || $issuerName === '') {
        return false;
    }

    foreach (['system_name', 'system_id', 'system_version', 'installation_id'] as $key) {
        if (trim((string) ($aeat[$key] ?? '')) === '') {
            return false;
        }
    }

    return true;
}


function rendererFactoryReady(string $factoryClass): bool
{
    $factoryClass = trim($factoryClass);

    return $factoryClass !== ''
        && class_exists($factoryClass)
        && is_subclass_of(
            $factoryClass,
            FiscalDocumentRendererFactoryInterface::class
        );
}
