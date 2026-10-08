<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$repoRoot = dirname($baseDir);
$config = require $baseDir . '/config/sif.php';
$env = (string) ($config['env'] ?? 'local');

$groupCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$groupLegacyDrainConfirmed = filter_var(
    getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$callbackUrl = trim((string) (getenv('SIF_REDSYS_CALLBACK_URL') ?: ''));
$intentApiUrl = trim((string) (getenv('SIF_REDSYS_INTENT_API_URL') ?: ''));
$paymentUrl = trim((string) (getenv('SIF_REDSYS_PAYMENT_URL') ?: ''));

$checks = [
    'environment_not_production' => $env !== 'production',
    'group_cutover_enabled' => $groupCutoverEnabled,
    'group_legacy_drain_confirmed' => $groupLegacyDrainConfirmed,
    'group_cutover_and_drain_consistent' =>
        $groupCutoverEnabled && $groupLegacyDrainConfirmed,
    'redsys_merchant_key_configured' =>
        trim((string) ($config['redsys']['merchant_key'] ?? '')) !== '',
    'redsys_merchant_code_configured' =>
        trim((string) ($config['redsys']['merchant_code'] ?? '')) !== '',
    'internal_api_key_configured' =>
        trim((string) ($config['internal_api']['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' =>
        trim((string) ($config['internal_api']['secret'] ?? '')) !== '',
    'intent_create_roles_configured' =>
        (array) ($config['redsys']['intent_create_roles'] ?? []) !== [],
    'checkout_actor_roles_configured' =>
        trim((string) (getenv('SIF_REDSYS_INTENT_ACTOR_ROLES') ?: '')) !== '',
    'callback_url_secure' => secureUrl($callbackUrl),
    'intent_api_url_secure' => secureUrl($intentApiUrl),
    'redsys_payment_url_allowed' => redsysPaymentUrl($paymentUrl),
    'legacy_db_configured' => trim((string) ($config['legacy_db']['dsn'] ?? '')) !== '',

    'group_commercial_services_present' => allFilesPresent($baseDir, [
        'src/Service/GroupPaymentCommercialStager.php',
        'src/Service/RedsysGroupPaymentIntentService.php',
        'src/Service/RedsysGroupInvoiceService.php',
        'src/Service/LegacyGroupInvoicePayloadBuilder.php',
    ]),
    'group_checkout_gate_present' => allFilesPresent($repoRoot, [
        'codi-drive/web-actual/inc/GroupPaymentGate.php',
        'codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php',
    ]),
    'group_checkout_cutover_present' => filesContain(
        $repoRoot,
        [
            'codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php',
        ],
        [
            'SIF_REDSYS_GROUP_CUTOVER_ENABLED',
            'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED',
            "'source_type' => 'GRUP'",
            '$groupCallbackUrl',
        ]
    ),
    'group_legacy_callback_guard_present' => filesContain(
        $repoRoot,
        [
            'codi-drive/web-actual/realitzaPagamentGrupAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentGrupAutomatic.php',
        ],
        [
            'SIF_REDSYS_GROUP_CUTOVER_ENABLED',
            'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED',
            'http_response_code(410)',
        ]
    ),
    'intent_create_endpoint_present' =>
        is_file($baseDir . '/public/api/redsys/intents/create.php'),
    'callback_endpoint_present' =>
        is_file($baseDir . '/public/api/redsys/callback.php'),
    'worker_script_present' =>
        is_file($baseDir . '/scripts/process-redsys-callback-queue.php'),
    'verification_script_present' =>
        is_file($baseDir . '/scripts/verify-redsys-group-preproduction.php'),

    'sif_database_connectivity' => false,
    'legacy_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'fact_rels_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'redsys_payment_intent_table' => false,
    'redsys_notifications_table' => false,
    'redsys_callback_queue_table' => false,
    'commercial_operation_table' => false,
    'commercial_operation_party_table' => false,
    'commercial_operation_line_table' => false,
    'operation_line_invoice_link_table' => false,
    'fiscal_chain_state_seeded' => false,
    'legacy_inscripcions_table' => false,
    'legacy_curs_table' => false,
    'legacy_respGrups_table' => false,
];
$errors = [];

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    foreach ([
        'factura',
        'factura_linia',
        'fact_rels',
        'payment_transaction',
        'payment_allocation',
        'redsys_payment_intent',
        'redsys_notifications',
        'redsys_callback_queue',
        'commercial_operation',
        'commercial_operation_party',
        'commercial_operation_line',
        'operation_line_invoice_link',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($sifDb, $table);
    }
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
    'ok' => $failed === [],
    'scope' => 'uc-redsys-group-cutover-preflight',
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

function rowExists(\PDO $db, string $sql): bool
{
    $stmt = $db->query($sql);

    return $stmt !== false && (int) $stmt->fetchColumn() === 1;
}

function secureUrl(string $url): bool
{
    if ($url === '') {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($scheme === 'https') {
        return true;
    }

    $allowLocalHttp = filter_var(
        getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );

    return $allowLocalHttp
        && $scheme === 'http'
        && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
}

function redsysPaymentUrl(string $url): bool
{
    return in_array(
        $url,
        [
            'https://sis.redsys.es/sis/realizarPago',
            'https://sis-t.redsys.es:25443/sis/realizarPago',
        ],
        true
    );
}

function allFilesPresent(string $root, array $paths): bool
{
    foreach ($paths as $path) {
        if (!is_file($root . '/' . $path)) {
            return false;
        }
    }

    return true;
}

function filesContain(string $root, array $paths, array $needles): bool
{
    foreach ($paths as $path) {
        $source = @file_get_contents($root . '/' . $path);
        if (!is_string($source)) {
            return false;
        }
        foreach ($needles as $needle) {
            if (!str_contains($source, $needle)) {
                return false;
            }
        }
    }

    return true;
}
