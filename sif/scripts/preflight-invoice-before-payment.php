<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\DompdfPdfEngine;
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
        $coverageAudit = uc004CoverageAudit($sifDb);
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


function uc004CoverageAudit(\PDO $db): array
{
    $missing = scalarCount(
        $db,
        "SELECT COUNT(*)
         FROM fact_rels fr
         INNER JOIN factura f
           ON f.UUID_FACTURA = fr.UUID_FACTURA
         LEFT JOIN invoice_before_payment_coverage c
           ON c.SOURCE_TYPE = 'INSCRIPCIO'
          AND c.SOURCE_ID = fr.SOURCE_ID
          AND c.UUID_FACTURA = fr.UUID_FACTURA
         WHERE f.EMESA_ABANS_COBRAMENT = 1
           AND fr.SOURCE_TYPE = 'INSCRIPCIO'
           AND fr.RELATION_TYPE = 'ORIGIN'
           AND fr.SOURCE_ID IS NOT NULL
           AND c.ID IS NULL"
    );

    $orphaned = scalarCount(
        $db,
        "SELECT COUNT(*)
         FROM invoice_before_payment_coverage c
         LEFT JOIN factura f
           ON f.UUID_FACTURA = c.UUID_FACTURA
         LEFT JOIN fact_rels fr
           ON fr.UUID_FACTURA = c.UUID_FACTURA
          AND fr.SOURCE_TYPE = 'INSCRIPCIO'
          AND fr.SOURCE_ID = c.SOURCE_ID
          AND fr.RELATION_TYPE = 'ORIGIN'
         WHERE c.SOURCE_TYPE <> 'INSCRIPCIO'
            OR f.UUID_FACTURA IS NULL
            OR f.EMESA_ABANS_COBRAMENT <> 1
            OR fr.ID IS NULL"
    );

    $mismatches = scalarCount(
        $db,
        "SELECT COUNT(*)
         FROM invoice_before_payment_coverage c
         INNER JOIN factura f
           ON f.UUID_FACTURA = c.UUID_FACTURA
         WHERE NOT (c.IDEMPOTENCY_KEY <=> f.IDEMPOTENCY_KEY)"
    );

    return [
        'missing_claims' => $missing,
        'orphaned_claims' => $orphaned,
        'idempotency_mismatches' => $mismatches,
    ];
}

function scalarCount(\PDO $db, string $sql): int
{
    $stmt = $db->query($sql);
    if ($stmt === false) {
        throw new \RuntimeException('Could not execute UC-004 coverage audit query');
    }

    return (int) $stmt->fetchColumn();
}
