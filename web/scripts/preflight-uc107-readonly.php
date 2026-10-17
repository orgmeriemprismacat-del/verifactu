<?php
declare(strict_types=1);

/**
 * UC-107 WEB DEV/PRE metadata preflight.
 *
 * PREPARED, NOT EXECUTED during implementation. Future operator usage:
 *   php web/scripts/preflight-uc107-readonly.php
 *
 * Read-only schema/metadata inspection on the selected WEB connection.
 * No GET_LOCK, DDL, journal UPDATE, enrollment, SMTP, HTTP, fiscal write,
 * token generation, migration, automatic repair, or activation.
 * The results are readiness *observations*, never authorization to deploy.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$checks = [
    'supported_environment' => false,
    'exact_selected_web_schema' => false,
    'non_persistent_connection' => false,
    'mysqli_available' => extension_loaded('mysqli'),
    'web_database_config_available' => is_file(dirname(__DIR__) . '/inc/WebDatabaseConfig.php'),
    'web_session_connected' => false,
    'session_autocommit_enabled' => false,
    'required_tables_innodb' => false,
    'required_columns_present' => false,
    'receipt_request_hash_unique' => false,
    'uc106_attempt_id_unique' => false,
    'recovery_columns_present' => false,
    'recovery_audit_request_hash_unique' => false,
    'campus_binding_enrollment_id_unique' => false,
    'idpag_sequence_initialized' => false,
    'recovery_audit_innodb' => false,
    'campus_binding_innodb' => false,
];
$expected = ['development' => 'web_dev', 'preproduction' => 'web_pre'];
$environment = strtolower(trim((string) getenv('SIF_ENV')));
$expectedDatabase = $expected[$environment] ?? null;
$checks['supported_environment'] = $expectedDatabase !== null;
$recoveryEnabled = getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1';
$warnings = [];
$tables = [];
$columns = [];
$unique = [];
$db = null;

try {
    if (!$checks['supported_environment'] || !$checks['mysqli_available']
        || !$checks['web_database_config_available']) {
        throw new RuntimeException('PREFLIGHT_PREREQUISITES_NOT_MET');
    }

    require_once dirname(__DIR__) . '/inc/WebDatabaseConfig.php';
    $configuration = WebDatabaseConfig::read();
    $checks['exact_selected_web_schema'] = $configuration['name'] === $expectedDatabase;
    $host = $configuration['host'] ?? null;
    $checks['non_persistent_connection'] =
        is_string($host) && $host !== '' && !str_starts_with($host, 'p:');
    if (!$checks['exact_selected_web_schema'] || !$checks['non_persistent_connection']) {
        throw new RuntimeException('PREFLIGHT_WRONG_WEB_DATABASE_OR_SESSION');
    }

    $db = new mysqli(
        $configuration['host'], $configuration['user'],
        $configuration['password'], $configuration['name'],
        (int) $configuration['port']
    );
    if ($db->connect_errno !== 0 || !$db->set_charset('utf8mb4')) {
        throw new RuntimeException('PREFLIGHT_WEB_CONNECTION_UNAVAILABLE');
    }
    $checks['web_session_connected'] = true;

    // DATABASE() is read from THIS mysqli, not the configured env alone.
    $result = $db->query('SELECT DATABASE() AS selected_schema, @@autocommit AS autocommit_flag');
    if ($result === false || $result->num_rows !== 1) {
        throw new RuntimeException('PREFLIGHT_WEB_SESSION_UNAVAILABLE');
    }
    $session = $result->fetch_assoc();
    $result->free();
    $checks['exact_selected_web_schema'] = is_array($session)
        && ($session['selected_schema'] ?? null) === $expectedDatabase;
    $checks['session_autocommit_enabled'] =
        (int) ($session['autocommit_flag'] ?? -1) === 1;
    if (!$checks['exact_selected_web_schema']) {
        throw new RuntimeException('PREFLIGHT_WEB_SCHEMA_CHANGED');
    }

    $tableNames = [
        'inscripcions', 'uc107_enrollment_receipt',
        'course_enrollment_attempt_journal', 'idpag_sequence',
        'uc107_confirmation_reissue_audit', 'uc106_campus_enrollment_binding',
    ];
    $query = $db->query(
        "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES " .
        "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN " .
        "('inscripcions','uc107_enrollment_receipt'," .
        "'course_enrollment_attempt_journal','idpag_sequence'," .
        "'uc107_confirmation_reissue_audit','uc106_campus_enrollment_binding')"
    );
    if ($query === false) throw new RuntimeException('PREFLIGHT_TABLE_METADATA_UNAVAILABLE');
    while (true) {
        $row = $query->fetch_assoc();
        if ($row === null) break;
        if (!is_array($row)) throw new RuntimeException('PREFLIGHT_TABLE_RESULT_INVALID');
        $tables[(string) $row['TABLE_NAME']] = strtoupper((string) ($row['ENGINE'] ?? ''));
    }
    $query->free();

    $required = array_slice($tableNames, 0, 4);
    $checks['required_tables_innodb'] = count($required) ===
        count(array_filter($required,
            static fn(string $name): bool => ($tables[$name] ?? '') === 'INNODB'));
    // Even when the recovery flag is OFF, report *future* readiness
    // truthfully. An absent migration is not a PASS for enabling the flag.
    $checks['recovery_audit_innodb'] =
        ($tables['uc107_confirmation_reissue_audit'] ?? '') === 'INNODB';
    $checks['campus_binding_innodb'] =
        ($tables['uc106_campus_enrollment_binding'] ?? '') === 'INNODB';

    // Check only field names and key metadata; no student/payment data.
    $query = $db->query(
        "SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS " .
        "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN " .
        "('inscripcions','uc107_enrollment_receipt'," .
        "'course_enrollment_attempt_journal','idpag_sequence'," .
        "'uc107_confirmation_reissue_audit','uc106_campus_enrollment_binding')"
    );
    if ($query === false) throw new RuntimeException('PREFLIGHT_COLUMN_METADATA_UNAVAILABLE');
    while (true) {
        $row = $query->fetch_assoc();
        if ($row === null) break;
        if (!is_array($row)) throw new RuntimeException('PREFLIGHT_COLUMN_RESULT_INVALID');
        $columns[(string) $row['TABLE_NAME']][(string) $row['COLUMN_NAME']] = true;
    }
    $query->free();

    $mandatory = [
        'inscripcions' => ['ID','DNI','CURS','ANY','MES','INSC CURS','IDPAG'],
        'uc107_enrollment_receipt' => [
            'REQUEST_HASH','ACADEMIC_KEY','PAYLOAD_HASH','CHANNEL',
            'STATUS','IDPAG','ID_INSC','RETURN_TOKEN','RESOLUTION_JSON',
        ],
        'course_enrollment_attempt_journal' => [
            'ATTEMPT_ID','ACADEMIC_LOCK_KEY','STATE','IDPAG','ID_INSC',
        ],
        'idpag_sequence' => ['ID','LAST_IDPAG'],
    ];
    $checks['required_columns_present'] = true;
    foreach ($mandatory as $table => $names) {
        foreach ($names as $name) {
            if (!isset($columns[$table][$name])) {
                $checks['required_columns_present'] = false;
            }
        }
    }
    $recoveryMandatory = [
        'uc107_confirmation_reissue_audit' => [
            'REQUEST_HASH', 'CHANNEL', 'ENROLLMENT_ID', 'TOKEN_SHA256',
        ],
        'uc106_campus_enrollment_binding' => [
            'ENROLLMENT_ID', 'MOODLE_ORIGIN', 'MOODLE_USER_ID',
            'STATUS', 'VERIFICATION_REF_SHA256', 'VERIFIED_AT',
        ],
    ];
    $checks['recovery_columns_present'] = true;
    foreach ($recoveryMandatory as $table => $names) {
        foreach ($names as $name) {
            if (!isset($columns[$table][$name])) {
                $checks['recovery_columns_present'] = false;
            }
        }
    }

    $query = $db->query(
        "SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME FROM information_schema.STATISTICS " .
        "WHERE TABLE_SCHEMA=DATABASE() AND NON_UNIQUE=0 " .
        "AND TABLE_NAME IN " .
        "('uc107_enrollment_receipt','course_enrollment_attempt_journal'," .
        "'uc107_confirmation_reissue_audit','uc106_campus_enrollment_binding') " .
        "ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX"
    );
    if ($query === false) throw new RuntimeException('PREFLIGHT_UNIQUE_METADATA_UNAVAILABLE');
    while (true) {
        $row = $query->fetch_assoc();
        if ($row === null) break;
        if (!is_array($row)) throw new RuntimeException('PREFLIGHT_UNIQUE_RESULT_INVALID');
        $unique[(string) $row['TABLE_NAME']][(string) $row['INDEX_NAME']][] =
            (string) $row['COLUMN_NAME'];
    }
    $query->free();
    // A composite PK containing REQUEST_HASH is NOT proof of uniqueness
    // of REQUEST_HASH on its own. Both durable journals need single-column
    // primary keys for replay and incident reconciliation to be safe.
    $checks['receipt_request_hash_unique'] =
        ($unique['uc107_enrollment_receipt']['PRIMARY'] ?? []) === ['REQUEST_HASH'];
    $checks['uc106_attempt_id_unique'] =
        ($unique['course_enrollment_attempt_journal']['PRIMARY'] ?? []) === ['ATTEMPT_ID'];
    // Anti-replay on reissue needs a UNIQUE REQUEST_HASH by itself,
    // whether declared as a primary or separate unique key.
    $auditIndexes = array_values($unique['uc107_confirmation_reissue_audit'] ?? []);
    $checks['recovery_audit_request_hash_unique'] =
        in_array(['REQUEST_HASH'], $auditIndexes, true);
    $checks['campus_binding_enrollment_id_unique'] =
        ($unique['uc106_campus_enrollment_binding']['PRIMARY'] ?? []) === ['ENROLLMENT_ID'];

    if ($checks['required_tables_innodb'] && $checks['required_columns_present']) {
        // Inspect only existence, not counter value or any student IDPAG.
        $query = $db->query('SELECT EXISTS(SELECT 1 FROM idpag_sequence WHERE ID=1) AS initialized');
        if ($query === false) throw new RuntimeException('PREFLIGHT_SEQUENCE_CHECK_FAILED');
        $counter = $query->fetch_assoc();
        $query->free();
        $checks['idpag_sequence_initialized'] = (int) ($counter['initialized'] ?? 0) === 1;
    }
} catch (Throwable) {
    // Generic diagnostic only; never emit host, password, SQL, IDPAG or PII.
    $warnings[] = 'WEB UC107 schema preflight incomplete; inspect the selected DEV/PRE environment.';
} finally {
    if ($db instanceof mysqli) {
        try { $db->close(); } catch (Throwable) {}
    }
}

$core = [
    'supported_environment', 'exact_selected_web_schema',
    'non_persistent_connection', 'mysqli_available',
    'web_database_config_available', 'web_session_connected',
    'session_autocommit_enabled', 'required_tables_innodb',
    'required_columns_present', 'receipt_request_hash_unique',
    'uc106_attempt_id_unique', 'idpag_sequence_initialized',
];
$schemaCompatible = true;
foreach ($core as $key) {
    if ($checks[$key] !== true) $schemaCompatible = false;
}
$recoveryMetadataCompatible = $schemaCompatible
    && $checks['recovery_audit_innodb']
    && $checks['campus_binding_innodb']
    && $checks['recovery_columns_present']
    && $checks['recovery_audit_request_hash_unique']
    && $checks['campus_binding_enrollment_id_unique'];

$answer = [
    'scope' => 'UC107_WEB_DEV_PRE_SCHEMA_READ_ONLY',
    'environment' => $environment,
    'checks' => $checks,
    'observations' => [
        'schema_compatible_for_deferred_core_tests' => $schemaCompatible,
        'recovery_metadata_compatible_for_future_activation' => $recoveryMetadataCompatible,
        'recovery_flag_currently_enabled' => $recoveryEnabled,
    ],
    'authorization' => [
        'execute_final_tests' => false,
        'activate_recovery_flag' => false,
        'apply_migrations' => false,
        'deploy_or_merge' => false,
        'real_payment_or_fiscal_operations' => false,
    ],
    'warnings' => $warnings,
    'notes' => [
        'Metadata only: no enrollment/concurrency/SMTP/Redsys/AEAT test has run.',
        '@@autocommit=1 does not prove no explicit transaction is active in writers.',
        'Required migrations and SELECT permissions must be reviewed separately.',
        'Use UC014 operator checks to reconcile the persistent IDPAG counter against legacy max values.',
    ],
];
echo json_encode($answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
// If recovery is already enabled, refuse a green exit when its metadata
// is absent. Any positive exit is only a metadata observation, never GO.
exit($schemaCompatible && (!$recoveryEnabled || $recoveryMetadataCompatible) ? 0 : 2);
