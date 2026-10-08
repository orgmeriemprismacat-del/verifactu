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
    'sif_invoice_before_payment_coverage_table' => false,
    'sif_factura_table' => false,
    'sif_fact_rels_table' => false,
    'uc004_coverage_complete' => false,
    'uc004_coverage_not_orphaned' => false,
    'uc004_coverage_idempotency_matches' => false,
    'legacy_web_database_connectivity' => false,
    'legacy_web_inscripcions_table' => false,
    'legacy_web_curs_table' => false,
    'legacy_intranet_database_connectivity' => false,
    'legacy_intranet_entitats_table' => false,
    'legacy_intranet_entitats_resp_table' => false,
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
    $checks['sif_invoice_before_payment_coverage_table'] = tableExists(
        $sifDb,
        'invoice_before_payment_coverage'
    );
    $checks['sif_factura_table'] = tableExists($sifDb, 'factura');
    $checks['sif_fact_rels_table'] = tableExists($sifDb, 'fact_rels');
    if ($checks['sif_invoice_before_payment_coverage_table']
        && $checks['sif_factura_table']
        && $checks['sif_fact_rels_table']
    ) {
        $coverageAudit = uc004CoverageAudit($sifDb);
        $checks['uc004_coverage_complete'] = $coverageAudit['missing_claims'] === 0;
        $checks['uc004_coverage_not_orphaned'] = $coverageAudit['orphaned_claims'] === 0;
        $checks['uc004_coverage_idempotency_matches'] =
            $coverageAudit['idempotency_mismatches'] === 0;
    }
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
if (is_array($coverageAudit)) {
    $result['coverage_audit'] = $coverageAudit;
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
