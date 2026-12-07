<?php
declare(strict_types=1);

/**
 * UC031 through the REAL common UC074 proposal/store/confirmation/executor.
 * SQLite memory and synthetic actor/config/evidence only; no environment config,
 * transport, migration runner, HTTP or real AEAT service is loaded.
 * The SQLite fixture does not verify MySQL advisory locks or concurrency.
 */
foreach (['pdo_sqlite', 'dom', 'mbstring'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "[NO EXECUTAT] Missing extension: {$extension}\n");
        exit(2);
    }
}
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Service\{FiscalCorrectionCaseRuntime, FiscalCorrectionCaseExecutor,
    FiscalCorrectionCaseService, InternalFiscalCorrectionScopeResolver};
use Prisma\Sif\Tests\Support\{SubsanationDatabase, Assert};

function uc031CommonContext(string $state): array
{
    $db = new SubsanationDatabase($state);
    $config = ['env' => 'test', 'fiscal_correction' => [
        'enabled' => true, 'workflow_enabled' => true, 'policy_version' => 'test-uc031-common-v2',
        'write_roles' => ['FACTURACIO'], 'workflow_record_write_roles' => ['FACTURACIO'],
    ], 'fiscal_record_correction' => [
        'approval_enabled' => true, 'execution_enabled' => true,
        'approval_roles' => ['FACTURACIO'], 'execution_roles' => ['FACTURACIO'],
        'allowed_record_types' => ['SUBSANACIO'], 'subsanacio_reason_codes' => ['REGISTRATION_REPAIR'],
    ]];
    $actor = (new InternalFiscalCorrectionScopeResolver(['FACTURACIO']))->resolve([
        'actor_id' => 'synthetic-common-operator', 'request_id' => 'synthetic-common-request',
        'roles' => ['FACTURACIO'],
    ]);
    return [$db, FiscalCorrectionCaseRuntime::make($db, $config), $actor, $config];
}

function uc031CommonPropose(FiscalCorrectionCaseService $service, array $actor,
    SubsanationDatabase $db, int $sequence = 1): array
{
    return $service->handle($actor, [
        'action' => 'propose_case', 'operation_request_id' => sprintf('31000000-0000-4000-9000-%012x', $sequence),
        'uuid_factura' => $db->uuid, 'cause' => 'REGISTRATION_SUBSANATION',
        'business_facts' => 'Synthetic issued invoice is correct; only registration description needs reconstruction',
        'legal_basis' => 'Synthetic human-reviewed registration-only correction; no invoice or payment change',
        'details' => ['correction_summary' => 'Rebuild registration from the immutable issued invoice'],
        'source_type' => 'INVOICE_REVIEW', 'source_id' => $db->uuid,
    ]);
}

function uc031CommonConfirm(FiscalCorrectionCaseService $service, array $actor, array $proposal): array
{
    return $service->handle($actor, ['action' => 'confirm_case', 'case_uuid' => $proposal['case_uuid'],
        'proposal_fingerprint' => $proposal['proposal_fingerprint'], 'confirmed' => true]);
}

function uc031CommonPayload(SubsanationDatabase $db, int $recordId): array
{
    $query = $db->prepare('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=?');
    $query->execute([$recordId]);
    return json_decode((string) $query->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
}

function uc031CommonCount(SubsanationDatabase $db, string $action): int
{
    $query = $db->prepare('SELECT COUNT(*) FROM sif_audit_event WHERE ACTION=?');
    $query->execute([$action]);
    return (int) $query->fetchColumn();
}

function uc031CommonCheck(string $id, callable $work): array
{
    try {
        return ['id' => $id, 'status' => 'PASS'] + $work();
    } catch (Throwable $error) {
        return ['id' => $id, 'status' => 'FAIL', 'error_type' => $error::class,
            'message' => $error->getMessage()];
    }
}

$results = [];
$results[] = uc031CommonCheck('common_initial_rejection_uses_x_and_commits_certificate', static function (): array {
    [$db, $service, $actor] = uc031CommonContext('REJECTED');
    $beforeInvoice = $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC);
    $beforeRecord = $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    $proposal = uc031CommonPropose($service, $actor, $db);
    Assert::same('PROPOSED', $proposal['state']);
    Assert::same('SUBSANACIO', $proposal['proposal']['decision']);
    Assert::same('UC-076', $proposal['proposal']['target_uc']);
    Assert::same('SIN_REGISTRO_PREVIO', $proposal['proposal']['display']['mode']);
    Assert::same(false, isset($proposal['proposal']['plan']));
    Assert::same(1, $db->countRows('factura_registres'));
    $result = uc031CommonConfirm($service, $actor, $proposal);
    Assert::same('COMPLETED', $result['state']);
    Assert::same('FISCAL_COMMITTED', $result['result']['status']);
    $payload = uc031CommonPayload($db, 2);
    Assert::same('S', $payload['aeat']['record']['Subsanacion']);
    Assert::same('X', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same('ABSENT', $payload['subsanation_state']['remote_presence']);
    Assert::same(1, uc031CommonCount($db, 'FISCAL_CORRECTION_CLASSIFIED'));
    Assert::same(1, uc031CommonCount($db, 'FISCAL_SUBSANATION_EXECUTED'));
    Assert::same(1, uc031CommonCount($db, 'FISCAL_QUEUE_TERMINAL_RESOLVED'));
    Assert::same($beforeInvoice, $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC));
    Assert::same($beforeRecord, $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC));
    Assert::stringContainsString('RegistroAlta', (new XmlCodec())->request($payload['aeat']));
    return ['common_state' => $result['state'], 'flags' => ['S', 'X'], 'certificate_count' => 1,
        'invoice_and_origin_preserved' => true, 'local_xml_xsd' => 'PASS'];
});

$results[] = uc031CommonCheck('common_accepted_origin_uses_n_without_terminal_certificate', static function (): array {
    [$db, $service, $actor] = uc031CommonContext('ACCEPTED_WITH_ERRORS');
    $proposal = uc031CommonPropose($service, $actor, $db);
    Assert::same('SUBSANACION', $proposal['proposal']['display']['mode']);
    $result = uc031CommonConfirm($service, $actor, $proposal);
    Assert::same('COMPLETED', $result['state']);
    $payload = uc031CommonPayload($db, 2);
    Assert::same('N', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same('EXISTS', $payload['subsanation_state']['remote_presence']);
    Assert::same(0, uc031CommonCount($db, 'FISCAL_QUEUE_TERMINAL_RESOLVED'));
    return ['flags' => ['S', 'N'], 'certificate_count' => 0];
});

$results[] = uc031CommonCheck('common_rejected_subsanation_with_registered_history_uses_s', static function (): array {
    [$db, $service, $actor] = uc031CommonContext('ACCEPTED');
    uc031CommonConfirm($service, $actor, uc031CommonPropose($service, $actor, $db));
    $db->setTerminal(2, 'REJECTED');
    $proposal = uc031CommonPropose($service, $actor, $db, 2);
    Assert::same('SUBSANACION_RECHAZADA', $proposal['proposal']['display']['mode']);
    $result = uc031CommonConfirm($service, $actor, $proposal);
    Assert::same('COMPLETED', $result['state']);
    $payload = uc031CommonPayload($db, 3);
    Assert::same('S', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same('EXISTS', $payload['subsanation_state']['remote_presence']);
    Assert::same(2, $payload['subsanation_state']['latest_terminal']['record_id']);
    Assert::same(1, uc031CommonCount($db, 'FISCAL_QUEUE_TERMINAL_RESOLVED'));
    return ['flags' => ['S', 'S'], 'remote_presence' => 'EXISTS', 'certificate_count' => 1];
});

$results[] = uc031CommonCheck('common_repeated_rejection_without_registered_history_keeps_x', static function (): array {
    [$db, $service, $actor] = uc031CommonContext('REJECTED');
    uc031CommonConfirm($service, $actor, uc031CommonPropose($service, $actor, $db));
    $db->setTerminal(2, 'REJECTED');
    $proposal = uc031CommonPropose($service, $actor, $db, 2);
    Assert::same('SIN_REGISTRO_PREVIO', $proposal['proposal']['display']['mode']);
    uc031CommonConfirm($service, $actor, $proposal);
    $payload = uc031CommonPayload($db, 3);
    Assert::same('X', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same('ABSENT', $payload['subsanation_state']['remote_presence']);
    Assert::same(2, uc031CommonCount($db, 'FISCAL_QUEUE_TERMINAL_RESOLVED'));
    return ['flags' => ['S', 'X'], 'remote_presence' => 'ABSENT', 'certificate_count' => 2];
});

$results[] = uc031CommonCheck('common_pending_zero_becomes_durable_manual_review', static function (): array {
    [$db, $service, $actor] = uc031CommonContext('PENDING');
    $proposal = uc031CommonPropose($service, $actor, $db);
    Assert::same('REVIEW_REQUIRED', $proposal['state']);
    Assert::same('REVIEW_REQUIRED', $proposal['proposal']['decision']);
    Assert::same(false, $proposal['proposal']['available']);
    Assert::same(false, $proposal['capabilities']['confirm']);
    Assert::throws(SifException::class, fn () => uc031CommonConfirm($service, $actor, $proposal), 409);
    $status = $service->handle($actor, ['action' => 'case_status', 'case_uuid' => $proposal['case_uuid']]);
    Assert::same('REVIEW_REQUIRED', $status['state']);
    Assert::same(1, $db->countRows('factura_registres'));
    Assert::same(1, $db->countRows('fiscal_queue'));
    Assert::same(1, uc031CommonCount($db, 'FISCAL_CORRECTION_CASE_REVIEW_REQUIRED'));
    Assert::same(0, uc031CommonCount($db, 'FISCAL_CORRECTION_CLASSIFIED'));
    return ['common_state' => $status['state'], 'confirmation_http_status' => 409,
        'fiscal_records' => 1, 'manual_review_events' => 1];
});

$results[] = uc031CommonCheck('common_confirmation_and_canonical_reconciliation_are_idempotent', static function (): array {
    [$db, $service, $actor, $config] = uc031CommonContext('REJECTED');
    $proposal = uc031CommonPropose($service, $actor, $db);
    $first = uc031CommonConfirm($service, $actor, $proposal);
    $auditCount = $db->countRows('sif_audit_event');
    $repeat = uc031CommonConfirm($service, $actor, $proposal);
    Assert::same($first['result']['fiscal_order'], $repeat['result']['fiscal_order']);
    Assert::same($first['result']['decision_event_uuid'], $repeat['result']['decision_event_uuid']);
    $case = (new FiscalCorrectionCaseRepository($db))->load($proposal['case_uuid']);
    $replayed = (new FiscalCorrectionCaseExecutor($db, $config))->reconcile($actor, $case);
    Assert::same(true, $replayed['idempotency_reused']);
    Assert::same($first['result']['decision_event_uuid'], $replayed['decision_event_uuid']);
    Assert::same(2, $db->countRows('factura_registres'));
    Assert::same(2, $db->countRows('fiscal_queue'));
    Assert::same($auditCount, $db->countRows('sif_audit_event'));
    Assert::same(1, uc031CommonCount($db, 'FISCAL_QUEUE_TERMINAL_RESOLVED'));
    return ['common_state' => $repeat['state'], 'canonical_replay' => true,
        'fiscal_records' => 2, 'duplicate_audit_events' => 0];
});

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
echo json_encode(['suite' => 'UC031 through canonical common UC074 case', 'php' => PHP_VERSION,
    'storage' => 'SQLite in memory', 'remote_services_called' => false,
    'mysql_locks_concurrency_http_hosting' => 'NO EXECUTAT',
    'summary' => ['PASS' => count($results) - $failed, 'FAIL' => $failed], 'results' => $results],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit($failed > 0 ? 1 : 0);
