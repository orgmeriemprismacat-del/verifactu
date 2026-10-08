<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\DompdfPdfEngine;
use Prisma\Sif\Service\InvoiceBeforePaymentCoverageAuditService;
use Prisma\Sif\Service\QrencodeCliPngEncoder;
use Prisma\Sif\Service\ZbarCliQrDecoder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = (string) ($config['env'] ?? 'local');
$checks = [
    'environment_not_production' => $env !== 'production',
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'factura_registres_table' => false,
    'fiscal_queue_table' => false,
    'fact_rels_table' => false,
    'invoice_before_payment_coverage_table' => false,
    'uc004_coverage_complete' => false,
    'uc004_coverage_not_orphaned' => false,
    'uc004_coverage_idempotency_matches' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'fiscal_chain_state_seeded' => false,
    'internal_api_key_id_configured' => false,
    'internal_api_secret_strong' => false,
    'internal_api_clock_skew_bounded' => false,
    'uc004_signed_path_exact' => false,
    'uc004_document_signed_path_exact' => false,
    'uc004_write_roles_configured' => false,
    'issuer_identity_configured' => false,
    'issuer_fiscal_domicile_configured' => false,
    'document_root_writable' => false,
    'document_generator_version_configured' => false,
    'verifactu_qr_url_valid' => false,
    'verifactu_qr_size_valid' => false,
    'qrencode_available' => false,
    'zbarimg_available' => false,
    'dompdf_available' => false,
];
$errors = [];
$coverageAudit = null;

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    $checks['factura_table'] = tableExists($sifDb, 'factura');
    $checks['factura_linia_table'] = tableExists($sifDb, 'factura_linia');
    $checks['factura_registres_table'] = tableExists($sifDb, 'factura_registres');
    $checks['fiscal_queue_table'] = tableExists($sifDb, 'fiscal_queue');
    $checks['fact_rels_table'] = tableExists($sifDb, 'fact_rels');
    $checks['invoice_before_payment_coverage_table'] = tableExists($sifDb, 'invoice_before_payment_coverage');
    if ($checks['invoice_before_payment_coverage_table']
        && $checks['factura_table']
        && $checks['fact_rels_table']
    ) {
        $coverageAudit = (new InvoiceBeforePaymentCoverageAuditService())->audit($sifDb);
        $checks['uc004_coverage_complete'] = $coverageAudit['missing_claims'] === 0;
        $checks['uc004_coverage_not_orphaned'] = $coverageAudit['orphaned_claims'] === 0;
        $checks['uc004_coverage_idempotency_matches'] =
            $coverageAudit['idempotency_mismatches'] === 0;
    }
    $checks['payment_transaction_table'] = tableExists($sifDb, 'payment_transaction');
    $checks['payment_allocation_table'] = tableExists($sifDb, 'payment_allocation');
    $checks['fiscal_chain_state_seeded'] = rowExists(
        $sifDb,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

$internalApi = is_array($config['internal_api'] ?? null) ? $config['internal_api'] : [];
$uc004 = is_array($config['invoice_before_payment'] ?? null)
    ? $config['invoice_before_payment']
    : [];

$keyId = trim((string) ($internalApi['key_id'] ?? ''));
$secret = (string) ($internalApi['secret'] ?? '');
$maxSkew = (int) ($internalApi['max_clock_skew_seconds'] ?? 0);
$writeRoles = normalizeRoles((array) ($uc004['write_roles'] ?? []));

$checks['internal_api_key_id_configured'] =
    $keyId !== '' && strlen($keyId) <= 128;
$checks['internal_api_secret_strong'] = strlen($secret) >= 32;
$checks['internal_api_clock_skew_bounded'] =
    $maxSkew >= 30 && $maxSkew <= 900;
$checks['uc004_signed_path_exact'] =
    (string) ($internalApi['invoice_before_payment_signed_path'] ?? '')
        === '/api/factures/before-payment.php';
$checks['uc004_document_signed_path_exact'] =
    (string) ($internalApi['invoice_before_payment_document_signed_path'] ?? '')
        === '/api/factures/before-payment-document.php';
$checks['uc004_write_roles_configured'] = $writeRoles !== [];

$issuer = is_array($config['issuer'] ?? null) ? $config['issuer'] : [];
$documents = is_array($config['documents'] ?? null) ? $config['documents'] : [];

$issuerNif = strtoupper(trim((string) ($issuer['nif'] ?? '')));
$issuerName = trim((string) ($issuer['name'] ?? ''));
$checks['issuer_identity_configured'] =
    preg_match('/^[A-Z0-9]{9}$/D', $issuerNif) === 1
    && $issuerNif !== 'G00000000'
    && $issuerName !== '';

$checks['issuer_fiscal_domicile_configured'] =
    trim((string) ($issuer['address'] ?? '')) !== ''
    && trim((string) ($issuer['postal_code'] ?? '')) !== ''
    && trim((string) ($issuer['city'] ?? '')) !== ''
    && trim((string) ($issuer['country'] ?? '')) !== '';

$documentRoot = trim((string) ($documents['root'] ?? ''));
$resolvedDocumentRoot = $documentRoot !== '' ? realpath($documentRoot) : false;
$checks['document_root_writable'] =
    is_string($resolvedDocumentRoot)
    && is_dir($resolvedDocumentRoot)
    && is_writable($resolvedDocumentRoot);

$generatorVersion = trim((string) ($documents['generator_version'] ?? ''));
$checks['document_generator_version_configured'] =
    preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $generatorVersion) === 1;

try {
    new AeatInvoiceQrUrlBuilder(
        (string) ($documents['verifactu_qr_base_url'] ?? ''),
        (string) ($documents['qr_spec_version'] ?? '0.5.0')
    );
    $checks['verifactu_qr_url_valid'] = true;
} catch (\Throwable $exception) {
    $errors['verifactu_qr_url'] = $exception->getMessage();
}

$qrSize = (int) ($documents['qr_size_mm'] ?? 0);
$checks['verifactu_qr_size_valid'] = $qrSize >= 30 && $qrSize <= 40;

try {
    new QrencodeCliPngEncoder(
        (string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode')
    );
    $checks['qrencode_available'] = true;
} catch (\Throwable $exception) {
    $errors['qrencode'] = $exception->getMessage();
}

try {
    new ZbarCliQrDecoder(
        (string) ($documents['zbarimg_binary'] ?? '/usr/bin/zbarimg')
    );
    $checks['zbarimg_available'] = true;
} catch (\Throwable $exception) {
    $errors['zbarimg'] = $exception->getMessage();
}

try {
    new DompdfPdfEngine(
        (($documents['dompdf_autoload'] ?? '') ?: null)
    );
    $checks['dompdf_available'] = true;
} catch (\Throwable $exception) {
    $errors['dompdf'] = $exception->getMessage();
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
if (is_array($coverageAudit)) {
    $result['coverage_audit'] = $coverageAudit;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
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

function normalizeRoles(array $roles): array
{
    $normalized = [];
    foreach ($roles as $role) {
        $role = strtoupper(trim((string) $role));
        if ($role !== '') {
            $normalized[$role] = true;
        }
    }

    $result = array_keys($normalized);
    sort($result, SORT_STRING);

    return $result;
}
