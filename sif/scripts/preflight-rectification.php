<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtoupper(trim((string) ($config['env'] ?? 'local')));
$qualifiedEnvironment = in_array(
    $environment,
    ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'],
    true
);

$internalApi = $config['internal_api'] ?? [];
$rectification = $config['rectification'] ?? [];
$fiscalCorrection = $config['fiscal_correction'] ?? [];
$issuer = $config['issuer'] ?? [];
$aeat = $config['aeat'] ?? [];
$documents = $config['documents'] ?? [];

$roles = array_values(array_filter(
    array_map(
        static fn (mixed $role): string => trim((string) $role),
        (array) ($rectification['write_roles'] ?? [])
    ),
    static fn (string $role): bool => $role !== ''
));

$classificationRoles = array_values(array_filter(
    array_map(
        static fn (mixed $role): string => trim((string) $role),
        (array) ($fiscalCorrection['write_roles'] ?? [])
    ),
    static fn (string $role): bool => $role !== ''
));
$classificationPolicyVersion = trim((string) (
    $fiscalCorrection['policy_version'] ?? ''
));

$issuerNif = strtoupper(trim((string) ($issuer['nif'] ?? '')));
$issuerName = trim((string) ($issuer['name'] ?? ''));
$generatorVersion = trim((string) ($documents['generator_version'] ?? ''));
$documentRoot = trim((string) ($documents['root'] ?? ''));
$qrBinary = trim((string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode'));
$dompdfAutoload = trim((string) ($documents['dompdf_autoload'] ?? ''));
$qrBaseUrl = trim((string) ($documents['verifactu_qr_base_url'] ?? ''));

$dompdfAvailable = class_exists('Dompdf\\Dompdf')
    || class_exists('DOMPDF')
    || ($dompdfAutoload !== '' && is_file($dompdfAutoload));

$checks = [
    'uc005_feature_enabled' => ($rectification['enabled'] ?? false) === true,
    'uc005_write_roles_configured' => $roles !== [],
    'uc005_write_roles_audit_safe' => $roles !== []
        && count(array_filter(
            $roles,
            static fn (string $role): bool =>
                mb_strlen($role, 'UTF-8') > 80
        )) === 0,
    'uc074_feature_enabled' => ($fiscalCorrection['enabled'] ?? false) === true,
    'uc074_write_roles_configured' => $classificationRoles !== [],
    'uc074_write_roles_audit_safe' => $classificationRoles !== []
        && count(array_filter(
            $classificationRoles,
            static fn (string $role): bool =>
                mb_strlen($role, 'UTF-8') > 80
        )) === 0,
    'uc074_policy_version_configured' => $classificationPolicyVersion !== ''
        && mb_strlen($classificationPolicyVersion, 'UTF-8') <= 40,
    'internal_api_key_id_configured' => trim((string) ($internalApi['key_id'] ?? '')) !== '',
    'internal_api_secret_strong' => strlen(
        (string) ($internalApi['secret'] ?? '')
    ) >= 32,
    'rectification_signed_path_configured' => trim((string) (
        $internalApi['rectification_signed_path'] ?? ''
    )) !== '',
    'fiscal_correction_signed_path_configured' => trim((string) (
        $internalApi['fiscal_correction_signed_path'] ?? ''
    )) !== '',
    'issuer_nif_configured' => $issuerNif !== '' && $issuerNif !== 'G00000000',
    'issuer_name_configured' => $issuerName !== '',
    'document_generator_version_configured' => $generatorVersion !== ''
        && mb_strlen($generatorVersion, 'UTF-8') <= 80,
    'document_root_ready' => $documentRoot !== ''
        && is_dir($documentRoot)
        && is_writable($documentRoot),
    'document_qrencode_available' => $qrBinary !== ''
        && is_file($qrBinary)
        && is_executable($qrBinary),
    'document_dompdf_available' => $dompdfAvailable,
    'document_qr_base_url_configured' => $qrBaseUrl !== ''
        && filter_var($qrBaseUrl, FILTER_VALIDATE_URL) !== false
        && str_starts_with(strtolower($qrBaseUrl), 'https://'),
    'document_pdf_renderer_available' => class_exists(
        \Prisma\Sif\Service\VerifactuFiscalPdfRenderer::class
    ),
    'document_xml_renderer_available' => class_exists(
        \Prisma\Sif\Service\VerifactuFiscalXmlRenderer::class
    ),
    'document_qr_renderer_available' => class_exists(
        \Prisma\Sif\Service\VerifactuFiscalQrRenderer::class
    ),
    'document_dispatcher_available' => class_exists(
        \Prisma\Sif\Service\VerifactuFiscalDocumentRenderer::class
    ),
    'uc074_classifier_available' => class_exists(
        \Prisma\Sif\Service\FiscalCorrectionClassifier::class
    ),
    'uc074_scope_resolver_available' => class_exists(
        \Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver::class
    ),
    'rectification_type_compatibility_available' => class_exists(
        \Prisma\Sif\Service\FiscalRectificationTypeCompatibility::class
    ),
    'rectification_source_aeat_send_guard_available' => class_exists(
        \Prisma\Sif\Service\RectificationSourceAeatSendGuard::class
    ),
    'uc074_source_fingerprint_available' => class_exists(
        \Prisma\Sif\Service\FiscalCorrectionSourceFingerprint::class
    ),
    'uc074_source_guard_available' => class_exists(
        \Prisma\Sif\Service\FiscalCorrectionSourceGuard::class
    ),
    'aeat_system_name_configured' => !$qualifiedEnvironment
        || trim((string) ($aeat['system_name'] ?? '')) !== '',
    'aeat_system_id_configured' => !$qualifiedEnvironment
        || trim((string) ($aeat['system_id'] ?? '')) !== '',
    'aeat_system_version_configured' => !$qualifiedEnvironment
        || trim((string) ($aeat['system_version'] ?? '')) !== '',
    'aeat_installation_id_configured' => !$qualifiedEnvironment
        || trim((string) ($aeat['installation_id'] ?? '')) !== '',
    'sif_database_connectivity' => false,
    'internal_api_request_table' => false,
    'sif_audit_event_table' => false,
    'operational_event_table' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'factura_registres_table' => false,
    'factura_rectificacio_table' => false,
    'factura_registre_control_table' => false,
    'fiscal_sequence_table' => false,
    'fiscal_chain_state_table' => false,
    'fiscal_queue_table' => false,
    'fact_rels_table' => false,
    'document_job_table' => false,
    'factura_documents_table' => false,
    'fiscal_chain_state_seeded' => false,
];

$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'internal_api_request',
        'sif_audit_event',
        'operational_event',
        'factura',
        'factura_linia',
        'factura_registres',
        'factura_rectificacio',
        'factura_registre_control',
        'fiscal_sequence',
        'fiscal_chain_state',
        'fiscal_queue',
        'fact_rels',
        'document_job',
        'factura_documents',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($db, $table);
    }

    $checks['fiscal_chain_state_seeded'] = rowExists(
        $db,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => $failed === [],
    'environment' => (string) ($config['env'] ?? 'local'),
    'qualified_environment' => $qualifiedEnvironment,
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
    $statement = $db->prepare(
        'SELECT TABLE_NAME
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $statement->execute([$table]);

    return $statement->fetchColumn() !== false;
}

function rowExists(\PDO $db, string $sql): bool
{
    $statement = $db->query($sql);

    return $statement !== false && (int) $statement->fetchColumn() === 1;
}
