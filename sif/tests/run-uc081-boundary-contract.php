<?php
declare(strict_types=1);

/**
 * UC-081 / UC-008: contracte estàtic de les fronteres integrades.
 *
 * No usa BD, xarxa, sessió, secrets ni executa mutacions. NO és prova de
 * lifecycle MySQL, concurrència, HTTP o desplegament. Execució manual:
 * php sif/tests/run-uc081-boundary-contract.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(405);
    exit(1);
}

$root = dirname(__DIR__, 2);
$paths = [
    'service' => 'sif/src/Service/IncidentLifecycleService.php',
    'incident' => 'sif/src/Repository/IncidentRepository.php',
    'journal' => 'sif/src/Repository/IncidentActionRepository.php',
    'recovery_tests' => 'sif/tests/Integration/IncidentLifecycleRecoveryTest.php',
    'recovery_model' => 'sif/tests/Support/Uc081MemoryPdo.php',
    'internal' => 'sif/public/api/incidents/manage.php',
    'panel' => 'sif/public/sif/incidencies/actions.php',
    'intranet_read' => 'intranet/ajax/sif/sifIncidents.php',
    'intranet_launch' => 'intranet/ajax/sif/sifPanelLaunch.php',
    'intranet_gate' => 'intranet/SifIncidentPanelRuntimeGate.php',
    'intranet_page' => 'intranet/sif-verifactu.php',
    'intranet_js' => 'intranet/js/sif-verifactu.js',
    'migration' => 'sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql',
    'sync' => 'intranet/scripts/sync-sif-incidents.php',
    'alternate_sync' => 'intranet/SifIncidentSyncApplication.php',
];

$sources = [];
foreach ($paths as $name => $path) {
    $absolute = $root . '/' . $path;
    $contents = is_file($absolute) ? file_get_contents($absolute) : false;
    $sources[$name] = is_string($contents) ? $contents : '';
}

$has = static function (string $name, array $needles) use ($sources): bool {
    return $sources[$name] !== ''
        && array_reduce($needles, static fn (bool $ok, string $needle): bool =>
            $ok && str_contains($sources[$name], $needle), true);
};

$checks = [
    'shared_lifecycle_operations' => $has('service', [
        'function open(', 'function assign(', 'function addEvidence(',
        'function resolve(', 'function dismiss(', 'function reopen(',
    ]),
    'read_authorization_and_redaction' => $has('service', [
        '$this->assertRead($actor)', 'publicIncident(', 'publicAction(',
        "unset(\$incident['IDEMPOTENCY_KEY'], \$incident['IDEMPOTENCY_PAYLOAD_HASH'])",
        "unset(\$action['IDEMPOTENCY_KEY'], \$action['PAYLOAD_HASH'])",
    ]),
    'manage_authorization' => $has('service', [
        '$this->assertManage($actor)', 'function assertManage(',
    ]),
    'resolution_requires_evidence' => $has('service', [
        "if (\$targetStatus === 'RESOLVED'", 'Resolution evidence is required',
        "requiredString(\$payload, 'closure_criteria'",
        "requiredString(\$payload, 'resolution_notes'",
    ]),
    'no_fiscal_or_economic_writes_in_lifecycle' => $sources['service'] !== ''
        && !preg_match('/\\b(?:INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\s+(?:factura|payment_transaction|payment_allocation|factura_registres|fiscal_queue)\\b/i', $sources['service']),
    'atomic_open_and_rollback' => $has('incident', [
        'function openDetailedWithJournal(', '$db->beginTransaction()',
        '$db->commit()', '$db->rollBack()', "if (!(\$result['reused'] ?? false))",
        "'action_type' => 'OPEN'",
    ]),
    'aeat_terminal_journal_matches_locked_header' => $has('incident', [
        "SELECT ID, NEW_STATUS FROM sif_incident_action",
        "Incident header and action journal diverged before AEAT reconciliation",
        "\$lastAction['NEW_STATUS']",
        "throw SifException::conflict(",
    ]),
    'aeat_terminal_journal_model_support' => $has('recovery_model', [
        "SELECT ID, NEW_STATUS", "'NEW_STATUS'=>\$r['NEW_STATUS']",
    ]),
    'aeat_terminal_journal_recovery_cases' => $has('recovery_tests', [
        "testAeatReconciliationRejectsUnjournaledProgressState",
        "testAeatReconciliationRejectsHeaderReopenWithoutJournal",
        "testAeatReconciliationPreservesHistoricIncidentWithoutOpenJournal",
        "testAeatBatchJournalDriftRollsBackEarlierClosure",
        "testAeatNestedJournalDriftPreservesCallerTransaction",
    ]),
    'aeat_literal_type_prefix_only' => $has('incident', [
        "LEFT(TIPUS_INCIDENCIA, 5) = 'AEAT_'",
    ]) && !str_contains($sources['incident'], "TIPUS_INCIDENCIA LIKE 'AEAT_%'"),
    'aeat_literal_type_regression' => $has('recovery_tests', [
        'testAeatReconciliationRequiresLiteralIncidentTypePrefix',
        "'AEATX_REVIEW'", "'AEAT-REVIEW'",
    ]),
    'aeat_model_exposes_prior_like_wildcard' => $has('recovery_model', [
        "matchesAeatTypeFilter", "TIPUS_INCIDENCIA LIKE 'AEAT_%'",
        "LEFT(TIPUS_INCIDENCIA, 5) = 'AEAT_'",
    ]),
    'caller_open_savepoint_atomicity' => $has('incident', [
        "'uc081_open_' . bin2hex(random_bytes(8))",
        "ROLLBACK TO SAVEPOINT ' . \$savepoint",
        "RELEASE SAVEPOINT ' . \$savepoint",
    ]),
    'caller_aeat_savepoint_isolation' => $has('incident', [
        "'uc081_aeat_' . bin2hex(random_bytes(8))",
        "ROLLBACK TO SAVEPOINT ' . \$savepoint",
        "RELEASE SAVEPOINT ' . \$savepoint",
    ]) && !str_contains($sources['incident'], "'SAVEPOINT uc081_aeat_close'"),
    'caller_open_recovery_regressions_present' => $has('recovery_tests', [
        'testOpenJournalFailureInsideCallerTransactionRollsBackOnlyNewIncident',
        'testOpenJournalSuccessRespectsCallerTransactionRollback',
        'testOpenJournalReplayWithinCallerTransactionIsStillIdempotent',
    ]),
    'caller_aeat_savepoint_collision_regression_present' => $has('recovery_tests', [
        'testAeatReconciliationPreservesCallerNamedSavepoint',
        'ROLLBACK TO SAVEPOINT uc081_aeat_close',
    ]),
    'closure_v2_requires_envelope_and_frozen_hash' => $has('journal', [
        "'_sif_closure_version'", "array_key_exists('closure_criteria'", 
        "array_key_exists('evidence'", 
        "hash_equals(", '$validator->calculateHash($payload)',
        '$validator->assertMatches($legacyPayload',
    ]),
    'legacy_evidence_version_collision_regressions' => $has('recovery_tests', [
        'testLegacyClosureEvidenceVersionMarkerDoesNotImpersonateV2Envelope',
        'testLegacyClosureFullV2LookingEvidenceMustUseStoredLegacyHash',
    ]),
    'assignment_replay_header_coherence' => $has('service', [
        "(\$incident['ASSIGNED_TO'] ?? null) !== \$assigneeId",
        "(string) (\$incident['SEVERITY'] ?? '') !== \$severity",
        "(\$incident['RESOLVED_AT'] ?? null) !== null",
        "(\$incident['RESOLUTION_NOTES'] ?? null) !== null",
        "(\$incident['CLOSURE_CRITERIA'] ?? null) !== null",
    ]),
    'reopen_replay_clears_closed_header' => $has('service', [
        "Incident header changed since reopening",
        "(\$incident['ASSIGNED_TO'] ?? null) !== null",
        "(\$incident['RESOLVED_AT'] ?? null) !== null",
        "(\$incident['RESOLUTION_NOTES'] ?? null) !== null",
        "(\$incident['CLOSURE_CRITERIA'] ?? null) !== null",
    ]),
    'header_replay_drift_regressions' => $has('recovery_tests', [
        'testAssignmentReplayRejectsSeverityDriftWithSameAssignee',
        'testAssignmentReplayRejectsResidualClosureFields',
        'testReopenReplayRejectsUnjournaledAssignee',
        'testReopenReplayRejectsResidualClosureFields',
    ]),
    'append_only_journal' => $has('journal', ['function append(', 'INSERT INTO sif_incident_action'])
        && !preg_match('/\\b(?:UPDATE|DELETE\\s+FROM)\\s+sif_incident_action\\b/i', $sources['journal']),
    'incident_idempotency_unique' => $has('migration', [
        'uq_errors_verifactu_idempotency', 'uq_sif_incident_action_idempotency',
        'UUID_INCIDENT', 'RESOURCE_TYPE', 'RESOURCE_ID',
    ]),
    'internal_hmac_authentication' => $has('internal', [
        'InternalApiAuthenticator', '->authenticate(', 'incident_signed_path',
    ]),
    'browser_session_and_csrf' => $has('panel', [
        'IncidentPanelSession', '->actor()', '->assertCsrf(',
    ]),
    'intranet_queries_read_only' => $has('intranet_read', [
        "['summary', 'list', 'view']", 'Incident mutation is only allowed in the official SIF panel',
        "hash_equals(\$stored, \$csrf)",
    ]),
    'intranet_launch_session_and_csrf' => $has('intranet_launch', [
        'comprovarSessio.php', "hash_equals(\$stored, \$csrf)",
        'SifPanelLaunchToken',
    ]),
    'intranet_dev_gate_off_unless_enabled' => $has('intranet_gate', [
        "SIF_INTRANET_INCIDENT_PANEL_ENABLED", "['dev', 'development']",
        'UC008_PANEL_NOT_ENABLED', 'http_response_code(503)',
    ]),
    'intranet_same_origin_assets' => $has('intranet_page', [
        '/js/sif-verifactu.js', '/css/sif-verifactu.css',
    ]) && $has('intranet_js', [
        "'/ajax/sif/sifIncidents.php'", "'/ajax/sif/sifPanelLaunch.php'",
    ]),
    // El worker canonic encara esta en quarantena per #819. Veure el
    // consumidor al fitxer NO implica que pugui executar-se: exit(2)
    // s'ha de trobar abans de qualsevol require / connexio / HMAC.
    'intranet_notification_sync_quarantined' => $has('sync', [
        'PHP_SAPI', 'Alternate incident projection is disabled; see issue #819.',
        'exit(2);', 'incidentNotificationProjectionPage(',
    ]) && strpos($sources['sync'], "\nexit(2);\n") !== false
       && strpos($sources['sync'], "\nrequire dirname(__DIR__)") !== false
       && strpos($sources['sync'], "\nexit(2);\n")
          < strpos($sources['sync'], "\nrequire dirname(__DIR__)"),
    'alternate_notification_writer_is_gated' => $has('alternate_sync', [
        'SIF notification synchronization is disabled',
        'SIF notification synchronization is authorized only in intra_dev',
    ]),
];

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode([
    'scope' => 'UC-081 boundary contract (static only)',
    'ok' => $failed === [],
    'verification' => 'static_source_contract_only',
    'production_authorized' => false,
    'checks' => $checks,
    'failed' => $failed,
    'not_executed' => [
        'PHP/MySQL lifecycle integration', 'concurrent mutations',
        'HTTP/session/HMAC', 'preproduction environment',
        'closure destination evidence', 'historical journal diagnostics',
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($failed === [] ? 0 : 1);
