<?php

declare(strict_types=1);

/** Synthetic transport only. No session bootstrap, database, HTTP or fiscal writes. */
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/Uc075CancellationWorkflow.php';

$passed = 0;
$check = static function (bool $value, string $label) use (&$passed): void {
    if (!$value) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
    echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $fn, int $code, string $label) use ($check): void {
    try { $fn(); } catch (RuntimeException $error) {
        $check($error->getCode() === $code, $label);
        return;
    }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'],
    'reason_codes' => ['SYNTHETIC_TEST']];
$actor = ['actor_id' => 'synthetic-actor', 'roles' => ['APPROVER', 'EXECUTOR'],
    'can_approve' => true, 'can_execute' => true];
$prepare = ['action' => 'prepare', 'uuid_factura' => '00000000-0000-4000-8000-000000000075',
    'reason' => 'SYNTHETIC_TEST', 'cancellation_mode' => 'RECHAZO_PREVIO', 'detail' => 'Prova sintètica',
    'legal_basis' => 'Base jurídica sintètica per a la prova', 'business_facts' => 'Fets sintètics sense dades de negoci'];
$calls = [];
$approvedInput = null;
$queuedInput = null;
$lastPayload = static function (string $action) use (&$calls): array {
    foreach (array_reverse($calls) as $call) if ($call[2]['action'] === $action) return $call[2];
    throw new RuntimeException('Missing action ' . $action);
};
$send = static function (string $id, array $roles, array $payload) use (&$calls, &$approvedInput, &$queuedInput): array {
    $calls[] = [$id, $roles, $payload];
    if ($payload['action'] === 'view_invoice') {
        return ['_http_status' => 200, 'ok' => true, 'invoice' => [
            'uuid_factura' => $payload['uuid_factura'], 'num_visible' => 'TEST/75',
            'tipus_factura' => 'F1', 'data_emissio' => '2026-10-26',
            'estat_factura' => 'CANCELLED', 'estat_aeat_registre' => 'REJECTED',
            'private_field_not_for_summary' => 'must not leak']];
    }
    if ($payload['action'] === 'approve_record') {
        $approvedInput = $payload['input'];
        return ['_http_status' => 200, 'ok' => true,
            'decision_event_uuid' => '00000000-0000-4000-8000-000000000074',
            'classification' => ['decision' => 'REGISTER_CANCELLATION', 'record_type' => 'ANULACIO',
                'record_mode' => $payload['input']['cancellation_mode'], 'reason_code' => $payload['input']['reason']]];
    }
    if ($payload['action'] === 'get_record') {
        $remote = ['_http_status' => 200, 'ok' => true, 'decision_event_uuid' => $payload['classification_event_uuid'],
            'state' => $queuedInput === $approvedInput ? 'QUEUED' : 'APPROVED_PENDING_EXECUTION',
            'fiscal_record' => null,
            'approved_review' => ['invoice' => ['uuid_factura' => $payload['uuid_factura'], 'num_visible' => 'TEST/75', 'total' => '100.00'],
                'reason' => $approvedInput['reason'], 'cancellation_mode' => $approvedInput['cancellation_mode'],
                'detail' => $approvedInput['detail'] ?? null, 'input' => $approvedInput,
                'approval_evidence' => ['legal_basis' => 'Base jurídica sintètica per a la prova', 'business_facts' => 'Fets sintètics sense dades de negoci'],
                'approved_by' => 'synthetic-actor']];
        if ($queuedInput === $approvedInput) {
            $remote['fiscal_record'] = ['uuid_factura' => $payload['uuid_factura'], 'record_type' => 'ANULACIO', 'fiscal_order' => 75,
                'queue_idempotency_key' => 'AEAT|ANULACIO|REF:' . $approvedInput['reference']];
            $remote['delivery'] = ['STATUS' => 'PENDING', 'ATTEMPTS' => 0];
            $remote['aeat'] = ['ESTAT_AEAT' => 'PENDING'];
            $remote['execution_event'] = ['UUID_EVENT' => '00000000-0000-4000-8000-000000000077'];
        }
        return $remote;
    }
    $queuedInput = $approvedInput;
    return ['_http_status' => 200, 'ok' => true, 'uuid_factura' => $payload['uuid_factura'],
        'record_type' => 'ANULACIO', 'fiscal_order' => 75,
        'queue_idempotency_key' => 'AEAT|ANULACIO|REF:' . $approvedInput['reference'], 'idempotency_reused' => true];
};
$session = [];
$workflow = new Uc075CancellationWorkflow($session, $config);
$check($workflow->handle(['action' => 'status'], $actor, $send)['workspace'] === null, 'status is inert before preparation');
$reject(fn () => (new Uc075CancellationWorkflow($session, ['enabled' => false]))->handle(['action' => 'status'], $actor, $send), 503, 'config OFF blocks the workflow');
$reject(fn () => $workflow->handle($prepare + ['aeat' => []], $actor, $send), 422, 'native AEAT injection rejected');
$bad = $prepare; $bad['reason'] = 'UNAPPROVED';
$reject(fn () => $workflow->handle($bad, $actor, $send), 422, 'unconfigured fiscal reason rejected');
$bad = $prepare; $bad['cancellation_mode'] = 'SUBSANACION';
$reject(fn () => $workflow->handle($bad, $actor, $send), 422, 'UC076 cannot enter the cancellation workspace');
$bad = $prepare; $bad['legal_basis'] = 'short';
$reject(fn () => $workflow->handle($bad, $actor, $send), 422, 'legal evidence minimum enforced');
$prepared = $workflow->handle($prepare, $actor, $send)['workspace'];
$approvalBundle = ['stage' => 'approval', 'uuid_factura' => $prepared['uuid_factura'], 'input' => $prepared['input'],
    'approval_request_id' => $prepared['approval_request_id'], 'approval_evidence' => $prepared['approval_evidence'],
    'approval_actor_id' => $prepared['actor_id']];
$check($prepared['state'] === 'PREPARED', 'prepare performs no approval');
$check(strlen($prepared['input']['reference']) <= 48, 'reference remains stable within SIF key-part limit');
$check($prepared['invoice_summary']['num_visible'] === 'TEST/75'
    && !isset($prepared['invoice_summary']['private_field_not_for_summary']), 'only reviewed invoice fields shown');
$command = ['action' => 'approve', 'operation_id' => $prepared['operation_id'], 'confirmed' => true];
$bad = $command; $bad['confirmed'] = false;
$reject(fn () => $workflow->handle($bad, $actor, $send), 422, 'explicit approval confirmation required');
$noApproval = $actor; $noApproval['can_approve'] = false;
$reject(fn () => $workflow->handle($command, $noApproval, $send), 403, 'execution role does not grant approval');
$changed = $command; $changed['input'] = ['reason' => 'OTHER'];
$reject(fn () => $workflow->handle($changed, $actor, $send), 422, 'frozen input cannot be changed at approval');
$unknown = $workflow->handle($command, $actor, static function ($id, $roles, $payload) use (&$calls): array {
    $calls[] = [$id, $roles, $payload]; throw new RuntimeException('synthetic timeout');
});
$check($unknown['workspace']['state'] === 'APPROVAL_UNKNOWN', 'timeout preserves unknown approval state');
$firstPayload = $calls[count($calls)-1][2];
$reject(fn () => $workflow->handle(['action' => 'reset'], $actor, $send), 409, 'unknown approval cannot be reset');
$reject(fn () => $workflow->handle($prepare, $actor, $send), 409, 'unknown approval cannot create new fiscal reference');
$approved = $workflow->handle($command, $actor, $send)['workspace'];
$check($approved['state'] === 'APPROVED', 'replay recovers classification');
$check($firstPayload === $lastPayload('approve_record'), 'approval replay has exact same business payload and ID');
$executionBundle = ['stage' => 'execution', 'uuid_factura' => $approved['uuid_factura'],
    'input' => $approved['input'], 'classification_event_uuid' => $approved['classification_event_uuid']];
$executor = $actor; $executor['actor_id'] = 'different-executor'; $executor['can_approve'] = false;
$executor['roles'] = ['EXECUTOR'];
$executorSession = [];
$executorWorkflow = new Uc075CancellationWorkflow($executorSession, $config);
$imported = $executorWorkflow->handle(['action' => 'import', 'handoff' => $executionBundle], $executor, $send)['workspace'];
$check($imported['state'] === 'READY_FOR_EXECUTION' && $imported['approved_review_verified'], 'different executor reviews authoritative approved facts before execution');
$check($imported['input'] === $approved['input']
    && $imported['classification_event_uuid'] === $approved['classification_event_uuid'], 'handoff preserves exact frozen command and approval');
$executorResult = $executorWorkflow->handle(['action' => 'execute', 'operation_id' => $imported['operation_id'], 'confirmed' => true], $executor, $send);
$check($executorResult['workspace']['state'] === 'QUEUED'
    && $calls[count($calls)-1][0] === 'different-executor'
    && !array_key_exists('input', $lastPayload('execute_record')), 'separate executor signs its own identity and reuses server-owned approval');
$recoverySession = [];
$recoveryWorkflow = new Uc075CancellationWorkflow($recoverySession, $config);
$recover = $recoveryWorkflow->handle(['action' => 'import', 'handoff' => $approvalBundle], $actor, $send)['workspace'];
$check($recover['state'] === 'APPROVAL_UNKNOWN', 'new session conservatively recovers prepared/uncertain approval');
$reject(fn () => $recoveryWorkflow->handle(['action' => 'reset'], $actor, $send), 409, 'imported uncertain approval cannot allocate fresh reference');
$recoveryWorkflow->handle(['action' => 'approve', 'operation_id' => $recover['operation_id'], 'confirmed' => true], $actor, $send);
$check($firstPayload === $lastPayload('approve_record'), 'new-session approval replay preserves original request ID/input/evidence');
$otherRecoverySession = [];
$otherRecoveryWorkflow = new Uc075CancellationWorkflow($otherRecoverySession, $config);
$reject(fn () => $otherRecoveryWorkflow->handle(['action' => 'import', 'handoff' => $approvalBundle], $executor, $send), 403, 'executor cannot impersonate original approver during approval recovery');
$tamperedBundle = $executionBundle; $tamperedBundle['input']['aeat'] = [];
$reject(fn () => $otherRecoveryWorkflow->handle(['action' => 'import', 'handoff' => $tamperedBundle], $executor, $send), 422, 'handoff cannot inject native fiscal data');
$execute = ['action' => 'execute', 'operation_id' => $prepared['operation_id'], 'confirmed' => true];
$noExecute = $actor; $noExecute['can_execute'] = false;
$reject(fn () => $workflow->handle($execute, $noExecute, $send), 403, 'approval role does not grant execution');
$unknownExecution = $workflow->handle($execute, $actor, static function ($id, $roles, $payload) use (&$calls): array {
    $calls[] = [$id, $roles, $payload]; return ['_http_status' => 503, 'ok' => false];
});
$check($unknownExecution['workspace']['state'] === 'EXECUTION_UNKNOWN', 'ambiguous execution preserves recovery state');
$firstExecutionPayload = $calls[count($calls)-1][2];
$reject(fn () => $workflow->handle(['action' => 'reset'], $actor, $send), 409, 'unknown execution cannot be reset');
$queued = $workflow->handle($execute, $actor, $send)['workspace'];
$check($queued['state'] === 'QUEUED' && $queued['result']['fiscal_order'] === 75, 'execution result stays QUEUED, never remote ACCEPTED');
$check($firstExecutionPayload === $lastPayload('execute_record'), 'execution replay uses exact approval UUID without caller fiscal input');
$otherActor = $actor; $otherActor['actor_id'] = 'other-actor';
$reject(fn () => $workflow->handle(['action' => 'status'], $otherActor, $send), 403, 'workspace bound to authenticated actor');
$workflow->handle(['action' => 'reset'], $actor, $send);
$prepared = $workflow->handle($prepare, $actor, $send)['workspace'];
$command['operation_id'] = $prepared['operation_id'];
$denied = $workflow->handle($command, $actor, static fn (): array => ['_http_status' => 403, 'ok' => false]);
$check($denied['workspace']['state'] === 'REJECTED', 'definitive initial denial can be corrected without unknown result');
$check($workflow->handle(['action' => 'reset'], $actor, $send)['workspace'] === null, 'definitively rejected preparation can be reset');
echo "UC-075 workspace: {$passed} PASS / 0 FAIL (synthetic transport, no DB/HTTP)\n";
