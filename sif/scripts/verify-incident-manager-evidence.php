<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$args = $argv;
array_shift($args);
if (count($args) !== 1 || !ctype_digit((string) $args[0]) || (int) $args[0] < 1) {
    fwrite(STDERR, "Usage: php sif/scripts/verify-incident-manager-evidence.php <incident_id>\n");
    exit(2);
}

$incidentId = (int) $args[0];
$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = (string) ($config['env'] ?? 'local');
$manageRoles = normalizeRoles((array) (($config['incidents'] ?? [])['manage_roles'] ?? []));

$result = [
    'ok' => false,
    'scope' => 'uc-008-manager-e2e-evidence',
    'production_authorized' => false,
    'read_only' => true,
    'environment' => $environment,
    'verified_at' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
    'incident_id' => $incidentId,
    'checks' => [
        'environment_not_production' => in_array($environment, ['test', 'preproduction'], true),
        'manage_roles_configured' => $manageRoles !== [],
    ],
];

try {
    $db = ConnectionFactory::make($config);

    $stmt = $db->prepare(
        'SELECT ID, UUID_INCIDENT, TIPUS_INCIDENCIA, SOURCE_TYPE, SOURCE_ID,
                IDEMPOTENCY_KEY, ESTAT, ASSIGNED_TO, CORRELATION_ID,
                RESOLVED_AT, RESOLUTION_NOTES, CLOSURE_CRITERIA
         FROM errors_verifactu
         WHERE ID = ?
         LIMIT 1'
    );
    $stmt->execute([$incidentId]);
    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    $result['checks']['incident_exists'] = is_array($incident);

    if (is_array($incident)) {
        $result['incident'] = [
            'id' => (int) $incident['ID'],
            'uuid_incident' => (string) $incident['UUID_INCIDENT'],
            'type' => (string) $incident['TIPUS_INCIDENCIA'],
            'source_type' => (string) ($incident['SOURCE_TYPE'] ?? ''),
            'source_id' => (string) ($incident['SOURCE_ID'] ?? ''),
            'status' => (string) $incident['ESTAT'],
            'correlation_id' => (string) ($incident['CORRELATION_ID'] ?? ''),
        ];

        $result['checks']['synthetic_manager_incident'] =
            strtoupper((string) $incident['TIPUS_INCIDENCIA']) === 'UC008_E2E_MANAGER'
            && strtoupper((string) ($incident['SOURCE_TYPE'] ?? '')) === 'UC008_E2E';

        $sourceId = trim((string) ($incident['SOURCE_ID'] ?? ''));
        $expectedCorrelation = 'UC008-E2E-MANAGER:' . $sourceId;
        $expectedIdempotencyKey = 'UC008|MANAGER-E2E|' . $sourceId;
        $result['checks']['synthetic_prepare_source_id_valid'] =
            $sourceId !== ''
            && strlen($sourceId) <= 80
            && preg_match('/^[A-Za-z0-9._:-]+$/D', $sourceId) === 1;
        $result['checks']['synthetic_prepare_correlation_exact'] =
            $result['checks']['synthetic_prepare_source_id_valid']
            && hash_equals(
                $expectedCorrelation,
                (string) ($incident['CORRELATION_ID'] ?? '')
            );
        $result['checks']['synthetic_prepare_idempotency_exact'] =
            $result['checks']['synthetic_prepare_source_id_valid']
            && hash_equals(
                $expectedIdempotencyKey,
                (string) ($incident['IDEMPOTENCY_KEY'] ?? '')
            );
        $result['checks']['synthetic_prepare_contract'] =
            $result['checks']['synthetic_manager_incident']
            && $result['checks']['synthetic_prepare_source_id_valid']
            && $result['checks']['synthetic_prepare_correlation_exact']
            && $result['checks']['synthetic_prepare_idempotency_exact'];

        $result['checks']['incident_resolved'] = (string) $incident['ESTAT'] === 'RESOLVED';
        $result['checks']['assignee_present'] = trim((string) ($incident['ASSIGNED_TO'] ?? '')) !== '';
        $result['checks']['resolved_at_present'] = trim((string) ($incident['RESOLVED_AT'] ?? '')) !== '';
        $result['checks']['resolution_notes_present'] =
            trim((string) ($incident['RESOLUTION_NOTES'] ?? '')) !== '';
        $result['checks']['closure_criteria_present'] =
            trim((string) ($incident['CLOSURE_CRITERIA'] ?? '')) !== '';

        $actions = actionRows($db, $incidentId);
        $result['action_count'] = count($actions);

        foreach (['ASSIGN', 'ADD_EVIDENCE', 'RESOLVE'] as $requiredAction) {
            $matches = array_values(array_filter(
                $actions,
                static fn (array $row): bool =>
                    strtoupper((string) ($row['ACTION_TYPE'] ?? '')) === $requiredAction
            ));
            $key = strtolower($requiredAction);
            $result['checks'][$key . '_present'] = $matches !== [];

            if ($matches !== []) {
                $last = $matches[count($matches) - 1];
                $actorRole = strtoupper(trim((string) ($last['ACTOR_ROLE'] ?? '')));
                $result['checks'][$key . '_manager_role'] =
                    $actorRole !== '' && in_array($actorRole, $manageRoles, true);
                $result['checks'][$key . '_actor_present'] =
                    trim((string) ($last['ACTOR_ID'] ?? '')) !== '';
                $result['checks'][$key . '_correlation_matches'] =
                    trim((string) ($last['CORRELATION_ID'] ?? '')) !== ''
                    && hash_equals(
                        (string) ($incident['CORRELATION_ID'] ?? ''),
                        (string) ($last['CORRELATION_ID'] ?? '')
                    );
            } else {
                $result['checks'][$key . '_manager_role'] = false;
                $result['checks'][$key . '_actor_present'] = false;
                $result['checks'][$key . '_correlation_matches'] = false;
            }
        }

        $result['checks']['add_evidence_payload_present'] =
            actionHasEvidence($actions, 'ADD_EVIDENCE');
        $result['checks']['resolve_evidence_payload_present'] =
            actionHasEvidence($actions, 'RESOLVE');

        $flow = managerFlow($actions, $incidentId);
        $result['flow'] = $flow['summary'];
        $result['checks']['manager_flow_same_cycle'] = $flow['same_cycle'];
        $result['checks']['manager_flow_order_valid'] = $flow['order_valid'];
        $result['checks']['manager_flow_same_actor'] = $flow['same_actor'];
        $result['checks']['manager_flow_final_resolve_is_last_action'] =
            $flow['final_resolve_is_last_action'];
        $result['checks']['manager_flow_panel_origin_contract'] =
            $flow['panel_origin_contract'];
    } else {
        foreach ([
            'synthetic_manager_incident',
            'synthetic_prepare_source_id_valid',
            'synthetic_prepare_correlation_exact',
            'synthetic_prepare_idempotency_exact',
            'synthetic_prepare_contract',
            'incident_resolved',
            'assignee_present',
            'resolved_at_present',
            'resolution_notes_present',
            'closure_criteria_present',
            'assign_present',
            'assign_manager_role',
            'assign_actor_present',
            'assign_correlation_matches',
            'add_evidence_present',
            'add_evidence_manager_role',
            'add_evidence_actor_present',
            'add_evidence_correlation_matches',
            'resolve_present',
            'resolve_manager_role',
            'resolve_actor_present',
            'resolve_correlation_matches',
            'add_evidence_payload_present',
            'resolve_evidence_payload_present',
            'manager_flow_same_cycle',
            'manager_flow_order_valid',
            'manager_flow_same_actor',
            'manager_flow_final_resolve_is_last_action',
            'manager_flow_panel_origin_contract',
        ] as $check) {
            $result['checks'][$check] = false;
        }
    }
} catch (Throwable $exception) {
    $result['checks']['database_query_ok'] = false;
    $result['error'] = $exception->getMessage();
}

if (!array_key_exists('database_query_ok', $result['checks'])) {
    $result['checks']['database_query_ok'] = true;
}

$failed = array_keys(array_filter(
    $result['checks'],
    static fn ($value): bool => $value !== true
));
$result['ok'] = $failed === [];
if ($failed !== []) {
    $result['failed'] = $failed;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($result['ok'] ? 0 : 1);

function actionRows(PDO $db, int $incidentId): array
{
    $stmt = $db->prepare(
        'SELECT ACTION_TYPE, ACTOR_ID, ACTOR_ROLE, EVIDENCE_JSON, CORRELATION_ID,
                IDEMPOTENCY_KEY, CREATED_AT, ID
         FROM sif_incident_action
         WHERE INCIDENT_ID = ?
         ORDER BY CREATED_AT, ID'
    );
    $stmt->execute([$incidentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function managerFlow(array $actions, int $incidentId): array
{
    $normalized = [];
    foreach ($actions as $index => $action) {
        $normalized[] = [
            'index' => $index,
            'id' => (int) ($action['ID'] ?? 0),
            'type' => strtoupper(trim((string) ($action['ACTION_TYPE'] ?? ''))),
            'actor_id' => trim((string) ($action['ACTOR_ID'] ?? '')),
            'correlation_id' => trim((string) ($action['CORRELATION_ID'] ?? '')),
            'idempotency_key' => trim((string) ($action['IDEMPOTENCY_KEY'] ?? '')),
            'created_at' => (string) ($action['CREATED_AT'] ?? ''),
        ];
    }

    $resolveIndexes = [];
    foreach ($normalized as $row) {
        if ($row['type'] === 'RESOLVE') {
            $resolveIndexes[] = $row['index'];
        }
    }
    $finalResolveIndex = $resolveIndexes === [] ? null : max($resolveIndexes);

    $cycleStartIndex = null;
    if ($finalResolveIndex !== null) {
        foreach ($normalized as $row) {
            if (
                $row['index'] < $finalResolveIndex
                && in_array($row['type'], ['OPEN', 'REOPEN'], true)
            ) {
                $cycleStartIndex = $row['index'];
            }
        }
    }

    $assignIndex = null;
    $evidenceIndex = null;
    if ($cycleStartIndex !== null && $finalResolveIndex !== null) {
        foreach ($normalized as $row) {
            if ($row['index'] <= $cycleStartIndex || $row['index'] >= $finalResolveIndex) {
                continue;
            }
            if ($assignIndex === null && $row['type'] === 'ASSIGN') {
                $assignIndex = $row['index'];
                continue;
            }
            if (
                $assignIndex !== null
                && $evidenceIndex === null
                && $row['index'] > $assignIndex
                && $row['type'] === 'ADD_EVIDENCE'
            ) {
                $evidenceIndex = $row['index'];
            }
        }
    }

    $sameCycle = $cycleStartIndex !== null
        && $assignIndex !== null
        && $evidenceIndex !== null
        && $finalResolveIndex !== null
        && $cycleStartIndex < $assignIndex
        && $assignIndex < $evidenceIndex
        && $evidenceIndex < $finalResolveIndex;

    $actorIds = [];
    foreach ([$assignIndex, $evidenceIndex, $finalResolveIndex] as $index) {
        if ($index === null || !isset($normalized[$index])) {
            $actorIds[] = '';
            continue;
        }
        $actorIds[] = $normalized[$index]['actor_id'];
    }
    $sameActor = $sameCycle
        && $actorIds[0] !== ''
        && $actorIds[0] === $actorIds[1]
        && $actorIds[1] === $actorIds[2];

    $panelOriginContract = $sameCycle
        && panelActionContract($normalized[$assignIndex] ?? null, 'ASSIGN', $incidentId)
        && panelActionContract($normalized[$evidenceIndex] ?? null, 'EVIDENCE', $incidentId)
        && panelActionContract($normalized[$finalResolveIndex] ?? null, 'RESOLVE', $incidentId);

    $lastIndex = $normalized === [] ? null : count($normalized) - 1;
    $finalResolveIsLastAction = $finalResolveIndex !== null
        && $lastIndex !== null
        && $finalResolveIndex === $lastIndex;

    $summaryFor = static function (?int $index) use ($normalized): ?array {
        if ($index === null || !isset($normalized[$index])) {
            return null;
        }
        return [
            'id' => $normalized[$index]['id'],
            'type' => $normalized[$index]['type'],
            'actor_id' => $normalized[$index]['actor_id'],
            'created_at' => $normalized[$index]['created_at'],
        ];
    };

    return [
        'same_cycle' => $sameCycle,
        'order_valid' => $sameCycle,
        'same_actor' => $sameActor,
        'panel_origin_contract' => $panelOriginContract,
        'final_resolve_is_last_action' => $finalResolveIsLastAction,
        'summary' => [
            'cycle_start' => $summaryFor($cycleStartIndex),
            'assign' => $summaryFor($assignIndex),
            'add_evidence' => $summaryFor($evidenceIndex),
            'resolve' => $summaryFor($finalResolveIndex),
        ],
    ];
}

function panelActionContract(?array $action, string $panelAction, int $incidentId): bool
{
    if ($action === null || $incidentId < 1) {
        return false;
    }

    $prefix = 'PANEL|' . strtoupper($panelAction) . '|' . $incidentId . '|';
    $idempotencyKey = (string) ($action['idempotency_key'] ?? '');
    $correlationId = strtolower((string) ($action['correlation_id'] ?? ''));

    if (!str_starts_with($idempotencyKey, $prefix)) {
        return false;
    }

    $operationId = strtolower(substr($idempotencyKey, strlen($prefix)));
    if (preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
        $operationId
    ) !== 1) {
        return false;
    }

    return $correlationId !== '' && hash_equals($correlationId, $operationId);
}

function actionHasEvidence(array $actions, string $type): bool
{
    foreach ($actions as $action) {
        if (strtoupper((string) ($action['ACTION_TYPE'] ?? '')) !== $type) {
            continue;
        }
        $raw = trim((string) ($action['EVIDENCE_JSON'] ?? ''));
        if ($raw === '') {
            continue;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && $decoded !== []) {
            return true;
        }
    }
    return false;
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
