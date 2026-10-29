<?php
declare(strict_types=1);

/** Real consumer -> canonical SIF services -> SQLite memory SQL, synthetic transport. */
require dirname(__DIR__, 2) . '/sif/tests/bootstrap.php';
require dirname(__DIR__) . '/Uc076SubsanationConfig.php';
require dirname(__DIR__) . '/Uc076SubsanationWorkflow.php';
use Prisma\Sif\Service\FiscalSubsanationWorkflow;
use Prisma\Sif\Tests\Support\SubsanationDatabase;

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $run, int $code, string $label) use ($check): void {
    try { $run(); } catch (Throwable $e) { $check((int) $e->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'],
    'reason_codes' => ['TEST_REGISTRATION_ERROR']];
$approver = ['actor_id' => 'synthetic-approver', 'roles' => ['APPROVER']];
$executor = ['actor_id' => 'synthetic-executor', 'roles' => ['EXECUTOR']];
$actor = ['actor_id' => 'synthetic-approver', 'roles' => ['APPROVER', 'EXECUTOR']];
$db = new SubsanationDatabase();
$policy = ['approval_enabled' => true, 'execution_enabled' => true, 'approval_roles' => ['APPROVER'],
    'execution_roles' => ['EXECUTOR'], 'allowed_record_types' => ['SUBSANACIO'],
    'subsanacio_reason_codes' => $config['reason_codes']];
$serverConfig = ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-policy-v1']];
$server = new FiscalSubsanationWorkflow($db, $serverConfig, $policy);
$calls = [];
$send = static function (string $id, array $roles, array $request) use (&$calls, $server): array {
    $calls[] = $request;
    try { return ['_http_status' => 200] + $server->handle(['actor_id' => $id, 'roles' => $roles,
        'request_id' => 'synthetic-signed-request'], $request); }
    catch (Throwable $e) { return ['_http_status' => (int) $e->getCode(), 'ok' => false]; }
};
$prepare = ['action' => 'prepare', 'uuid_factura' => $db->uuid, 'reason' => 'TEST_REGISTRATION_ERROR',
    'subsanation_kind' => 'SIN_REGISTRO_PREVIO', 'detail' => 'Detall de prova <script>never executed</script>',
    'legal_basis' => 'Synthetic legal basis for registration correction',
    'business_facts' => 'The immutable invoice is correct; its registration description is wrong'];
$session = []; $client = new Uc076SubsanationWorkflow($session, $config);
$check($client->handle(['action' => 'status'], $actor, $send)['workspace'] === null && $calls === [], 'initial status does not call SIF');
$reject(fn () => (new Uc076SubsanationWorkflow($session, ['enabled' => false]))->handle(['action' => 'status'], $actor, $send), 503, 'channel defaults OFF');
$bad = $prepare; $bad['aeat'] = [];
$reject(fn () => $client->handle($bad, $actor, $send), 422, 'native fiscal payload cannot enter channel');
$bad = $prepare; $bad['reason'] = 'NOT_APPROVED';
$reject(fn () => $client->handle($bad, $actor, $send), 422, 'unconfigured cause refused');
$bad = $prepare; $bad['legal_basis'] = false;
$reject(fn () => $client->handle($bad, $actor, $send), 422, 'evidence is textual and cannot be coerced');
$reject(fn () => $client->handle($prepare, $executor, $send), 403, 'executor cannot prepare an approval');
$bad = $prepare; $bad['subsanation_kind'] = 'RECHAZO_PREVIO';
$reject(fn () => $client->handle($bad, $actor, $send), 409,
    'historical rejection alias cannot prepare an initial rejected alta without remote registration');
$preview = $client->handle($prepare, $actor, $send);
$work = $preview['workspace']; $approvalBundle = $preview['continuation'];
$check($work['state'] === 'PROPOSED' && $db->countRows('sif_audit_event') === 0
    && $db->countRows('factura_registres') === 1, 'prepare really previews immutable SQL source without writing a decision or fiscal record');
$check($work['invoice_summary']['num_visible'] === 'A2026/000001' && strlen($work['proposal_fingerprint']) === 64,
    'real backend invoice and proposal hash reach review');
$approve = ['action' => 'approve', 'operation_id' => $work['operation_id'], 'confirmed' => true];
$bad = $approve; $bad['input'] = ['reason' => 'OTHER'];
$reject(fn () => $client->handle($bad, $actor, $send), 422, 'approval cannot replace prepared input');
$bad = $approve; $bad['confirmed'] = false;
$reject(fn () => $client->handle($bad, $actor, $send), 422, 'approval requires express confirmation');
$unknown = $client->handle($approve, $actor, static function ($id, $roles, $request) use ($send): array {
    $send($id, $roles, $request); throw new RuntimeException('synthetic lost approval acknowledgement');
});
$firstApproval = end($calls);
$check(!$unknown['ok'] && $unknown['workspace']['state'] === 'APPROVAL_UNKNOWN'
    && $db->countRows('sif_audit_event') === 1, 'lost acknowledgement retains uncertainty after durable SIF approval');
$unknownDenial = $client->handle($approve, $actor, static fn (): array => ['_http_status' => 403, 'ok' => false]);
$check($unknownDenial['workspace']['state'] === 'APPROVAL_UNKNOWN', 'later denial cannot erase an earlier uncertain approval success');
$reject(fn () => $client->handle(['action' => 'reset'], $actor, $send), 409, 'unknown approval cannot be reset');
$reject(fn () => $client->handle($prepare, $actor, $send), 409, 'unknown approval cannot allocate another business reference');
$recoverSession = []; $recover = new Uc076SubsanationWorkflow($recoverSession, $config);
$recovered = $recover->handle(['action' => 'recover', 'continuation' => $approvalBundle], $actor, $send);
$check($recovered['workspace']['state'] === 'APPROVAL_UNKNOWN', 'new session imports original proposal as uncertain');
$recoverApprove = ['action' => 'approve', 'operation_id' => $recovered['workspace']['operation_id'], 'confirmed' => true];
$approved = $recover->handle($recoverApprove, $actor, $send);
$check($approved['workspace']['state'] === 'APPROVED_PENDING_EXECUTION' && end($calls) === $firstApproval
    && $db->countRows('sif_audit_event') === 1, 'new-session replay uses exact proposal fingerprint input evidence and request ID');
$approval2 = $client->handle($approve, $actor, $send);
$check($approval2['workspace']['classification_event_uuid'] === $approved['workspace']['classification_event_uuid'], 'original session recovers same durable approval');
$reject(fn () => $recover->handle(['action' => 'reset'], $actor, $send), 409, 'approved unexecuted operation cannot be silently replaced');
$otherSession = []; $other = new Uc076SubsanationWorkflow($otherSession, $config);
$reject(fn () => $other->handle(['action' => 'recover', 'continuation' => $approvalBundle], $executor, $send), 403, 'different actor cannot impersonate approver');
$tampered = $approvalBundle; $tampered['input']['corrected_fields'] = [];
$reject(fn () => $other->handle(['action' => 'recover', 'continuation' => $tampered], $actor, $send), 422, 'continuation is strict business-only input');
$tampered = $approved['continuation']; $tampered['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
$reject(fn () => $other->handle(['action' => 'recover', 'continuation' => $tampered], $executor, $send), 503, 'execution handoff really checks invoice and approval ownership at SIF');
$imported = $other->handle(['action' => 'recover', 'continuation' => $approved['continuation']], $executor, $send);
$check($imported['workspace']['state'] === 'APPROVED_PENDING_EXECUTION' && end($calls)['action'] === 'get_record',
    'separate executor consults canonical approval without resubmitting fiscal input');
$check($imported['workspace']['invoice_summary']['num_visible'] === 'A2026/000001'
    && $imported['workspace']['business_summary']['reason'] === $prepare['reason']
    && $imported['workspace']['approval_evidence']['business_facts'] === $prepare['business_facts']
    && $imported['workspace']['approved_by'] === $approver['actor_id'] && !isset($imported['workspace']['input']),
    'separate executor reviews authoritative invoice reason evidence and approving actor without accepting a browser command');
$approvedRemote = $send($executor['actor_id'], $executor['roles'], ['action' => 'get_record', 'record_type' => 'SUBSANACIO',
    'uuid_factura' => $db->uuid, 'classification_event_uuid' => $approved['workspace']['classification_event_uuid']]);
$execute = ['action' => 'execute', 'operation_id' => $imported['workspace']['operation_id'], 'confirmed' => true];
$unknownExecution = $other->handle($execute, $executor, static function ($id, $roles, $request) use ($send): array {
    $send($id, $roles, $request); return ['_http_status' => 503, 'ok' => false];
});
$firstExecution = end($calls);
$check($unknownExecution['workspace']['state'] === 'EXECUTION_UNKNOWN' && $db->countRows('factura_registres') === 2,
    'lost execution acknowledgement leaves recoverable record and uncertainty');
$created = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=2')->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
$check($created['aeat']['record']['Subsanacion'] === 'S' && $created['aeat']['record']['RechazoPrevio'] === 'X',
    'confirmed first rejection reaches an X correction through the actual consumer and canonical writer');
$check(array_keys($firstExecution) === ['action', 'record_type', 'uuid_factura', 'classification_event_uuid'],
    'execution transmits only approved identity, never input or AEAT fields');
$reject(fn () => $other->handle(['action' => 'reset'], $executor, $send), 409, 'unknown execution cannot be reset');
$priorUnknown = $otherSession;
$pending = $approvedRemote;
$stillUnknown = $other->handle(['action' => 'refresh', 'operation_id' => $execute['operation_id']], $executor, static fn () => $pending);
$check($stillUnknown['workspace']['state'] === 'EXECUTION_UNKNOWN', 'concurrent absent read cannot erase uncertain execution');
$queued = $other->handle(['action' => 'refresh', 'operation_id' => $execute['operation_id']], $executor, $send);
$check($queued['workspace']['state'] === 'QUEUED' && $db->countRows('factura_registres') === 2
    && $db->countRows('factura_registre_control') === 1 && $db->countRows('sif_audit_event') === 3
    && (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'")->fetchColumn() === 1
    && $db->query("SELECT ACTOR_ID FROM sif_audit_event WHERE ACTION='FISCAL_SUBSANATION_EXECUTED'")->fetchColumn() === $executor['actor_id'],
    'read-only recovery finds one record, control, execution actor and terminal-resolution certificate');
$queuedRemote = $send($executor['actor_id'], $executor['roles'], ['action' => 'get_record', 'record_type' => 'SUBSANACIO',
    'uuid_factura' => $db->uuid, 'classification_event_uuid' => $approved['workspace']['classification_event_uuid']]);
$otherSession = $priorUnknown; $other->rebindSession($otherSession);
$retried = $other->handle($execute, $executor, $send);
$check($retried['workspace']['state'] === 'QUEUED' && end($calls) === $firstExecution
    && $db->countRows('factura_registres') === 2 && $db->countRows('sif_audit_event') === 3,
    'exact execution replay recovers same fiscal order without duplicate records or resolution events');
$db->exec("UPDATE fiscal_queue SET STATUS='REVIEW' WHERE ID=2");
$db->exec("UPDATE factura_registres SET ESTAT_AEAT='ERROR' WHERE ID=2");
$reviewResult = $other->handle(['action' => 'refresh', 'operation_id' => $execute['operation_id']], $executor, $send);
$check($reviewResult['workspace']['state'] === 'REQUIRES_REVIEW' && $reviewResult['workspace']['result']['aeat_status'] === 'ERROR',
    'worker review and technical AEAT error remain explicit');
$db->setTerminal(2, 'REJECTED');
$rejectedResult = $other->handle(['action' => 'refresh', 'operation_id' => $execute['operation_id']], $executor, $send);
$check($rejectedResult['workspace']['state'] === 'REQUIRES_REVIEW'
    && $rejectedResult['workspace']['result']['delivery_status'] === 'DEAD_LETTER'
    && $rejectedResult['workspace']['result']['aeat_status'] === 'REJECTED',
    'known AEAT rejection remains explicit with the current worker dead-letter terminal');
$stale = $other->handle(['action' => 'refresh', 'operation_id' => $execute['operation_id']], $executor, static fn () => $queuedRemote);
$check($stale['workspace']['state'] === 'REQUIRES_REVIEW'
    && $stale['workspace']['result']['delivery_status'] === 'DEAD_LETTER'
    && $stale['workspace']['result']['aeat_status'] === 'REJECTED',
    'delayed queued response cannot overwrite the known rejected terminal');
$reject(fn () => $other->handle($execute, $executor, $send), 409,
    'a known rejected result cannot execute the same approved correction again');
$broken = $queuedRemote; $broken['fiscal_record']['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
$reject(fn () => $other->handle(['action' => 'refresh', 'operation_id' => $execute['operation_id']], $executor, static fn () => $broken), 503,
    'foreign invoice result cannot replace known operation');
$reject(fn () => $other->handle(['action' => 'status'], ['actor_id' => 'foreign', 'roles' => ['EXECUTOR']], $send), 403, 'workspace bound to actor');
$reject(fn () => $other->handle(['action' => 'status'], ['actor_id' => $executor['actor_id'], 'roles' => ['OTHER'], 'can_execute' => true], $send), 403,
    'capability booleans cannot bypass current configured role');
$check($other->handle(['action' => 'reset'], $executor, $send)['workspace'] === null, 'known completed result may leave workspace');
// A concurrent approval must not be overwritten by a slower read-only preparation.
$newSession = []; $newClient = new Uc076SubsanationWorkflow($newSession, $config);
$raceServer = new FiscalSubsanationWorkflow(new SubsanationDatabase(), $serverConfig, $policy);
$reject(static function () use ($newClient, $prepare, $actor, $raceServer, &$newSession): void {
    $newClient->handle($prepare, $actor, static function ($id, $roles, $request) use ($raceServer, &$newSession): array {
        $response = ['_http_status' => 200] + $raceServer->handle(['actor_id' => $id, 'roles' => $roles, 'request_id' => 'race-test'], $request);
        $newSession[Uc076SubsanationWorkflow::SESSION_KEY] = ['operation_id' => 'concurrent', 'state' => 'APPROVAL_UNKNOWN'];
        return $response;
    });
}, 409, 'slower preview cannot overwrite a concurrent operation');
$deniedSession = []; $deniedClient = new Uc076SubsanationWorkflow($deniedSession, $config);
$raceSend = static fn ($id, $roles, $request): array => ['_http_status' => 200] + $raceServer->handle([
    'actor_id' => $id, 'roles' => $roles, 'request_id' => 'denial-test'], $request);
$preparedDenial = $deniedClient->handle($prepare, $actor, $raceSend);
$denial = $deniedClient->handle(['action' => 'approve', 'operation_id' => $preparedDenial['workspace']['operation_id'], 'confirmed' => true],
    $actor, static fn (): array => ['_http_status' => 409, 'ok' => false]);
$check(!$denial['ok'] && $denial['workspace']['state'] === 'REJECTED', 'definitive first denial requires review and a fresh proposal');
$pendingDb = new SubsanationDatabase('PENDING');
$pendingServer = new FiscalSubsanationWorkflow($pendingDb, $serverConfig, $policy);
$pendingSession = []; $pendingClient = new Uc076SubsanationWorkflow($pendingSession, $config);
$reject(fn () => $pendingClient->handle($prepare, $actor,
    static fn ($id, $roles, $request): array => ['_http_status' => 200] + $pendingServer->handle([
        'actor_id' => $id, 'roles' => $roles, 'request_id' => 'synthetic-unsent-original'], $request)),
    409, 'an unsent original cannot become a new X correction through the real consumer');
$check($pendingSession === [] && $pendingDb->countRows('factura_registres') === 1
    && $pendingDb->countRows('fiscal_queue') === 1 && $pendingDb->countRows('sif_audit_event') === 0,
    'unsent-original refusal creates no approval, fiscal record, queue entry or continuation');
echo "UC076 consumer SQL contract: {$passed} PASS / 0 FAIL; SQLite memory, no HTTP/MySQL/AEAT\n";
