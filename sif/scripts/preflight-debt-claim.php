<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));
$internalApi = (array) ($config['internal_api'] ?? []);
$debtClaims = (array) ($config['debt_claims'] ?? []);

$roles = array_values(array_filter(array_map(
    static fn (mixed $role): string => trim((string) $role),
    (array) ($debtClaims['manage_roles'] ?? [])
)));

$checks = [
    'environment_not_production' =>
        !in_array($env, ['production', 'prod'], true),
    'lifecycle_enabled' =>
        ($debtClaims['enabled'] ?? false) === true,
    'internal_api_key_configured' =>
        trim((string) ($internalApi['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' =>
        trim((string) ($internalApi['secret'] ?? '')) !== '',
    'debt_claim_signed_path_configured' =>
        trim((string) (
            $internalApi['debt_claim_signed_path'] ?? ''
        )) !== '',
    'debt_claim_manage_roles_configured' => $roles !== [],
    'extension_guard_mode_explicit' =>
        strtoupper(trim((string) (
            $debtClaims['extension_guard_mode'] ?? 'BLOCK'
        ))) === 'LEGACY_NONE',
    'policy_version_configured' =>
        trim((string) ($debtClaims['policy_version'] ?? '')) !== '',
    'defaulter_repeat_days_valid' =>
        (int) ($debtClaims['defaulter_repeat_days'] ?? 0) >= 1,
    'sif_database_connectivity' => false,
    'debt_claim_case_table' => false,
    'debt_claim_event_table' => false,
    'notification_outbox_table' => false,
    'notification_delivery_attempt_table' => false,
    'notification_cancellation_columns' => false,
    'debt_claim_case_columns' => false,
    'debt_claim_event_columns' => false,
    'uc012_case_migration_ledger' => false,
    'uc012_notification_migration_ledger' => false,
    'internal_api_request_table' => false,
    'legacy_database_connectivity' => false,
    'legacy_inscripcions_table' => false,
    'legacy_claim_columns' => false,
];
$errors = [];

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'debt_claim_case',
        'debt_claim_event',
        'notification_outbox',
        'notification_delivery_attempt',
        'internal_api_request',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($sifDb, $table);
    }

    if ($checks['notification_outbox_table']) {
        $notificationColumns = tableColumns(
            $sifDb,
            'notification_outbox'
        );
        $checks['notification_cancellation_columns'] =
            array_diff(
                ['CANCELLED_AT', 'CANCEL_REASON'],
                $notificationColumns
            ) === [];
    }

    if ($checks['debt_claim_case_table']) {
        $caseColumns = tableColumns($sifDb, 'debt_claim_case');
        $checks['debt_claim_case_columns'] = array_diff(
            [
                'UUID_CASE',
                'OPEN_CASE_KEY',
                'SOURCE_TYPE',
                'SOURCE_ID',
                'UUID_FACTURA',
                'PAYER_TYPE',
                'PAYER_KEY_HASH',
                'STATE',
                'CURRENT_STAGE',
                'POLICY_VERSION',
                'REASON_CODE',
                'CORRELATION_ID',
                'LAST_NOTICE_AT',
                'NEXT_ACTION_AT',
                'LOCK_VERSION',
                'CLOSED_AT',
            ],
            $caseColumns
        ) === [];
    }

    if ($checks['debt_claim_event_table']) {
        $eventColumns = tableColumns($sifDb, 'debt_claim_event');
        $checks['debt_claim_event_columns'] = array_diff(
            [
                'UUID_EVENT',
                'UUID_CASE',
                'IDEMPOTENCY_KEY',
                'REQUEST_ID',
                'EVENT_TYPE',
                'STAGE',
                'RESULT',
                'PAYLOAD_HASH',
                'PAYLOAD_JSON',
                'RESULT_JSON',
                'CORRELATION_ID',
                'OCCURRED_AT',
                'COMPLETED_AT',
            ],
            $eventColumns
        ) === [];
    }

    $migrationDir = dirname(__DIR__) . '/database/migrations';
    $checks['uc012_case_migration_ledger'] =
        migrationMatchesLedger(
            $sifDb,
            $migrationDir,
            '2026_10_08_000001_add_debt_claim_case.sql'
        );
    $checks['uc012_notification_migration_ledger'] =
        migrationMatchesLedger(
            $sifDb,
            $migrationDir,
            '2026_10_08_000002_add_notification_cancellation.sql'
        );
} catch (Throwable $exception) {
    $errors['sif_database'] = safeError($exception);
}

try {
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $checks['legacy_database_connectivity'] = true;
    $checks['legacy_inscripcions_table'] = tableExists(
        $legacyDb,
        'inscripcions'
    );

    if ($checks['legacy_inscripcions_table']) {
        $required = [
            'ID',
            'IDPAG',
            'A_PAGAR',
            'PAGAMENT',
            'data_reclamacio',
            'RECLAMAT',
            'pag_observacions',
            'TIPUS_INSC',
            'ENTITAT',
            'CERTIFICAT',
            'INSC CURS',
        ];
        $available = tableColumns($legacyDb, 'inscripcions');
        $checks['legacy_claim_columns'] =
            array_diff($required, $available) === [];
    }
} catch (Throwable $exception) {
    $errors['legacy_database'] = safeError($exception);
}

$failed = array_keys(array_filter(
    $checks,
    static fn (bool $ok): bool => !$ok
));

$result = [
    'ok' => $failed === [],
    'environment' => $env,
    'policy_version' => (string) (
        $debtClaims['policy_version'] ?? ''
    ),
    'extension_guard_mode' => (string) (
        $debtClaims['extension_guard_mode'] ?? 'BLOCK'
    ),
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
    JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);

function tableExists(PDO $db, string $table): bool
{
    $stmt = $db->query('SHOW TABLES LIKE ' . $db->quote($table));

    return $stmt !== false && $stmt->fetchColumn() !== false;
}

function tableColumns(PDO $db, string $table): array
{
    if (preg_match('/^[A-Za-z0-9_]+$/D', $table) !== 1) {
        throw new InvalidArgumentException('Invalid table name');
    }

    $stmt = $db->query('SHOW COLUMNS FROM ' . $table);
    if ($stmt === false) {
        return [];
    }

    $columns = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $field = trim((string) ($row['Field'] ?? ''));
        if ($field !== '') {
            $columns[] = $field;
        }
    }

    return $columns;
}

function migrationMatchesLedger(
    PDO $db,
    string $migrationDir,
    string $file
): bool {
    if (preg_match('/^[A-Za-z0-9._-]+$/D', $file) !== 1) {
        throw new InvalidArgumentException('Invalid migration file name');
    }

    $path = rtrim($migrationDir, '/') . '/' . $file;
    if (!is_file($path)) {
        return false;
    }

    if (!tableExists($db, 'sif_schema_migration')) {
        return false;
    }

    $stmt = $db->prepare(
        'SELECT SHA256
         FROM sif_schema_migration
         WHERE MIGRATION_FILE = ?'
    );
    $stmt->execute([$file]);
    $stored = $stmt->fetchColumn();

    return is_string($stored)
        && preg_match('/^[a-f0-9]{64}$/D', $stored) === 1
        && hash_equals($stored, hash_file('sha256', $path));
}

function safeError(Throwable $exception): string
{
    return $exception::class . ': configuration/connectivity check failed';
}
