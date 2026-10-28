<?php
declare(strict_types=1);

/** Real channel workflow with synthetic SIF responses; no HTTP, DB or fiscal writer. */
require dirname(__DIR__) . '/Uc076SubsanationConfig.php';
require dirname(__DIR__) . '/Uc076SubsanationWorkflow.php';

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $run, int $code, string $label) use ($check): void {
    try { $run(); }
    catch (RuntimeException $error) {
        $check($error->getCode() === $code && !str_contains($error->getMessage(), 'UPSTREAM_PRIVATE_MARKER'), $label);
        return;
    }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'],
    'reason_codes' => ['SYNTHETIC_REGISTRATION_ERROR']];
$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['APPROVER', 'EXECUTOR']];
$uuid = '11111111-1111-4111-8111-111111111111';
$event = '22222222-2222-4222-8222-222222222222';
$prepare = ['action' => 'prepare', 'uuid_factura' => $uuid, 'reason' => 'SYNTHETIC_REGISTRATION_ERROR',
    'subsanation_kind' => 'SIN_REGISTRO_PREVIO', 'legal_basis' => 'Synthetic reviewed legal basis',
    'business_facts' => 'Synthetic confirmed rejection of an unregistered original'];
$preview = ['_http_status' => 200, 'ok' => true, 'state' => 'PROPOSED', 'record_type' => 'SUBSANACIO',
    'proposal_fingerprint' => str_repeat('a', 64),
    'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'SYNTHETIC/031', 'total' => '120.00'],
    'source' => ['contract' => 'FROZEN_INVOICE_V1', 'snapshot_sha256' => str_repeat('b', 64)]];
$session = [];
$client = new Uc076SubsanationWorkflow($session, $config);

foreach ([401, 403, 409, 422, 503] as $status) {
    $reject(fn () => $client->handle($prepare, $actor,
        static fn (): array => ['_http_status' => $status, 'ok' => false, 'error' => 'UPSTREAM_PRIVATE_MARKER']),
        $status, 'preview preserves status ' . $status . ' using a local controlled message');
    $check($session === [], 'denied preview ' . $status . ' creates no workspace or continuation');
}
foreach ([401, 403, 503, 0] as $status) {
    $reject(fn () => $client->handle($prepare, $actor,
        static fn (): array => throw new RuntimeException('UPSTREAM_PRIVATE_MARKER', $status)),
        $status === 0 ? 503 : $status, 'thrown transport failure ' . $status . ' is classified without leaking its message');
}
foreach ([
    ['_http_status' => '403', 'ok' => false],
    ['_http_status' => 200, 'ok' => false],
    ['_http_status' => 502, 'ok' => false],
    array_replace($preview, ['state' => 'QUEUED']),
    array_replace($preview, ['source' => ['contract' => 'UNTRUSTED_SOURCE']]),
    array_replace($preview, ['invoice' => ['uuid_factura' => 'foreign']]),
    array_replace($preview, ['proposal_fingerprint' => 'UPSTREAM_PRIVATE_MARKER']),
    array_replace($preview, ['invoice' => array_replace($preview['invoice'], ['total' => false])]),
    array_replace($preview, ['source' => ['contract' => 'FROZEN_INVOICE_V1', 'snapshot_sha256' => null]]),
] as $index => $invalid) {
    $reject(fn () => $client->handle($prepare, $actor, static fn (): array => $invalid), 503,
        'malformed or incoherent preview ' . $index . ' is unavailable rather than a business rejection');
}
$client->handle($prepare, $actor, static fn (): array => $preview);
$before = $session;
$reject(fn () => $client->handle($prepare, $actor,
    static fn (): array => ['_http_status' => 403, 'ok' => false, 'error' => 'UPSTREAM_PRIVATE_MARKER']),
    403, 'a denied replacement preview preserves the permission failure');
$check($session === $before, 'failed replacement does not erase the previously reviewed proposal');

// A legacy approval handoff retains the exact input: no migration or new fiscal authority is inferred.
$historical = ['contract' => 'UC076_CONTINUATION_V1', 'stage' => 'approval', 'uuid_factura' => $uuid,
    'approval_actor_id' => $actor['actor_id'],
    'input' => ['reason' => 'SYNTHETIC_REGISTRATION_ERROR', 'subsanation_kind' => 'RECHAZO_PREVIO',
        'reference' => 'UC076:' . str_repeat('c', 32)],
    'approval_request_id' => 'uc076.' . str_repeat('c', 32),
    'approval_evidence' => ['legal_basis' => $prepare['legal_basis'], 'business_facts' => $prepare['business_facts']],
    'expected_proposal_fingerprint' => str_repeat('d', 64)];
$historySession = []; $history = new Uc076SubsanationWorkflow($historySession, $config); $calls = [];
$send = static function ($id, $roles, $request) use (&$calls): array {
    $calls[] = $request;
    return ['_http_status' => 409, 'ok' => false];
};
$recovered = $history->handle(['action' => 'recover', 'continuation' => $historical], $actor, $send);
$check($calls === [] && $recovered['workspace']['state'] === 'APPROVAL_UNKNOWN'
    && $recovered['continuation'] == $historical && $recovered['continuation']['input'] === $historical['input'],
    'historical approval continuation preserves the exact business input and fingerprint as uncertain');
$reject(fn () => $history->handle(['action' => 'reset'], $actor, $send), 409,
    'historical uncertain approval cannot be reset to bypass recovery');
$reject(fn () => $history->handle($prepare, $actor, $send), 409,
    'historical uncertain approval cannot be replaced by a new X proposal');
$denied = $history->handle(['action' => 'approve', 'operation_id' => $recovered['workspace']['operation_id'], 'confirmed' => true], $actor, $send);
$check($denied['workspace']['state'] === 'APPROVAL_UNKNOWN' && $calls[0]['input'] === $historical['input']
    && $calls[0]['expected_proposal_fingerprint'] === $historical['expected_proposal_fingerprint'],
    'backend denial cannot rewrite the historical command or erase a possible committed approval');

// Historical executed operations remain readable, but the read must come from SIF and match its identities.
foreach (['SIN_REGISTRO_PREVIO', 'RECHAZO_PREVIO'] as $mode) {
    $readSession = []; $reader = new Uc076SubsanationWorkflow($readSession, $config); $readCalls = [];
    $continuation = ['contract' => 'UC076_CONTINUATION_V1', 'stage' => 'execution', 'uuid_factura' => $uuid,
        'classification_event_uuid' => $event];
    $remote = ['_http_status' => 200, 'ok' => true, 'decision_event_uuid' => $event, 'state' => 'DELIVERED',
        'approved_review' => ['invoice' => $preview['invoice'], 'reason' => $prepare['reason'],
            'subsanation_kind' => $mode, 'approval_evidence' => $historical['approval_evidence'], 'approved_by' => 'original-approver'],
        'fiscal_record' => ['uuid_factura' => $uuid, 'record_type' => 'SUBSANACIO', 'fiscal_order' => 31,
            'queue_idempotency_key' => 'AEAT|SUBSANACIO|REF:UC076:' . str_repeat('e', 32)],
        'delivery' => ['STATUS' => 'SENT'], 'aeat' => ['ESTAT_AEAT' => 'ACCEPTED'],
        'execution_event' => ['UUID_EVENT' => '33333333-3333-4333-8333-333333333333']];
    $result = $reader->handle(['action' => 'recover', 'continuation' => $continuation], $actor,
        static function ($id, $roles, $request) use (&$readCalls, $remote): array { $readCalls[] = $request; return $remote; });
    $check(count($readCalls) === 1 && $readCalls[0]['action'] === 'get_record'
        && $result['workspace']['state'] === 'DELIVERED' && $result['workspace']['business_summary']['subsanation_kind'] === $mode,
        'historical executed ' . $mode . ' is read without mode translation or another write');
    $foreignSession = []; $foreign = new Uc076SubsanationWorkflow($foreignSession, $config);
    $foreignRemote = array_replace($remote, ['decision_event_uuid' => '44444444-4444-4444-8444-444444444444']);
    $reject(fn () => $foreign->handle(['action' => 'recover', 'continuation' => $continuation], $actor,
        static fn (): array => $foreignRemote), 503, 'historical ' . $mode . ' recovery still rejects a different approval identity');
    $check($foreignSession === [], 'unverified historical ' . $mode . ' result never becomes a workspace');
}
echo "UC076 preview and recovery: {$passed} PASS / 0 FAIL; synthetic SIF responses, no HTTP/DB\n";
