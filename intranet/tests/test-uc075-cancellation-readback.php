<?php
declare(strict_types=1);

/** Real consumer with synthetic SIF responses; no network, database or fiscal writes. */
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/Uc075CancellationWorkflow.php';
$checks = 0;
function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks; echo '[PASS] ' . $label . "\n";
}
function deny(callable $run, int $status, string $label): void {
    try { $run(); } catch (RuntimeException $error) { check($error->getCode() === $status, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
}
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'], 'reason_codes' => ['TEST']];
$actor = ['actor_id' => 'executor', 'roles' => ['EXECUTOR'], 'can_approve' => false, 'can_execute' => true];
$invoice = '00000000-0000-4000-8000-000000000075';
$event = '00000000-0000-4000-8000-000000000074';
$input = ['reason' => 'TEST', 'cancellation_mode' => 'NORMAL', 'reference' => 'UC075:' . str_repeat('b', 32), 'detail' => 'Canonical approved detail'];
$pending = ['_http_status' => 200, 'ok' => true, 'decision_event_uuid' => $event, 'state' => 'APPROVED_PENDING_EXECUTION', 'fiscal_record' => null,
    'approved_review' => ['invoice' => ['uuid_factura' => $invoice, 'num_visible' => 'TEST/75', 'total' => '100.00'],
        'reason' => 'TEST', 'cancellation_mode' => 'NORMAL', 'detail' => $input['detail'], 'input' => $input,
        'approval_evidence' => ['legal_basis' => 'Canonical legal basis', 'business_facts' => 'Canonical business facts'], 'approved_by' => 'original-approver']];
$remote = $pending;
$calls = [];
$send = static function (string $id, array $roles, array $payload) use (&$calls, &$remote): array {
    $calls[] = $payload;
    // This read response also makes the previous consumer's weaker import
    // path executable in the documented before/after counterproof.
    if ($payload['action'] === 'view_invoice') return ['_http_status' => 200, 'ok' => true,
        'invoice' => ['uuid_factura' => $payload['uuid_factura'], 'num_visible' => 'TEST/75',
            'tipus_factura' => 'F1', 'data_emissio' => '2026-10-26', 'estat_factura' => 'ISSUED', 'estat_aeat_registre' => 'ACCEPTED']];
    if ($payload['action'] !== 'get_record') throw new RuntimeException('Read must never execute or approve');
    return $remote;
};
$packet = ['stage' => 'execution', 'uuid_factura' => $invoice, 'classification_event_uuid' => $event];
$forged = $packet + ['input' => ['reason' => 'TEST', 'cancellation_mode' => 'RECHAZO_PREVIO',
    'reference' => 'UC075:' . str_repeat('c', 32), 'detail' => 'Forged narrative from the browser']];
$session = [];
$workflow = new Uc075CancellationWorkflow($session, $config);
$work = $workflow->handle(['action' => 'import', 'handoff' => $forged], $actor, $send)['workspace'];
check($work['input'] === $input, 'legacy handoff narrative is replaced by the authoritative approved command');
check($work['approval_evidence'] === $pending['approved_review']['approval_evidence'] && $work['approved_by'] === 'original-approver', 'different executor sees authoritative justification and approver before confirmation');
check($work['approved_review_verified'] === true && $work['invoice_summary']['num_visible'] === 'TEST/75', 'authoritative approval and invoice are marked reviewed');
check($calls === [['action' => 'get_record', 'uuid_factura' => $invoice, 'record_type' => 'ANULACIO', 'classification_event_uuid' => $event]], 'import sends only approved identity and performs no fiscal command');
deny(fn () => $workflow->handle(['action' => 'reset'], $actor, $send), 409, 'pending approved operation cannot be discarded into a new reference');
$empty = []; $opaqueWorkflow = new Uc075CancellationWorkflow($empty, $config);
$opaque = $opaqueWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send)['workspace'];
check($opaque['input'] === $input, 'new identity-only packet recovers the same approved command');
$commonSession = []; $commonWorkflow = new Uc075CancellationWorkflow($commonSession, $config);
$remote = $pending; $remote['approved_review']['input']['reference'] = 'UC074:00000000-0000-4000-8000-000000000074';
$common = $commonWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send)['workspace'];
check($common['input']['reference'] === $remote['approved_review']['input']['reference'], 'authoritative common UC074 approval preserves its existing reference');
$invalids = [];
$bad = $pending; $bad['decision_event_uuid'] = '00000000-0000-4000-8000-000000000099'; $invalids[] = $bad;
$bad = $pending; $bad['approved_review']['invoice']['uuid_factura'] = $bad['decision_event_uuid']; $invalids[] = $bad;
$bad = $pending; unset($bad['approved_review']['approval_evidence']); $invalids[] = $bad;
$bad = $pending; $bad['approved_review']['input']['aeat'] = []; $invalids[] = $bad;
$bad = $pending; $bad['approved_review']['cancellation_mode'] = 'RECHAZO_PREVIO'; $invalids[] = $bad;
foreach ($invalids as $i => $bad) {
    $isolated = []; $isolatedWorkflow = new Uc075CancellationWorkflow($isolated, $config); $remote = $bad;
    try { $isolatedWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send); check(false, 'invalid review accepted'); }
    catch (RuntimeException) { check($isolated === [], 'incomplete/mismatched approved review cannot install an executable workspace ' . $i); }
}
$remote = $pending;
$session['_uc075_cancellation']['state'] = 'EXECUTION_UNKNOWN';
$unknown = $workflow->handle(['action' => 'status'], $actor, $send)['workspace'];
check($unknown['state'] === 'EXECUTION_UNKNOWN', 'a concurrent absent result cannot erase execution uncertainty');
deny(fn () => $workflow->handle(['action' => 'reset'], $actor, $send), 409, 'read without a result does not allow a fresh fiscal reference');
$completed = $pending;
$completed['state'] = 'DELIVERED';
$completed['fiscal_record'] = ['uuid_factura' => $invoice, 'record_type' => 'ANULACIO', 'fiscal_order' => 75,
    'queue_idempotency_key' => 'AEAT|ANULACIO|REF:' . $input['reference']];
$completed['delivery'] = ['STATUS' => 'SENT', 'ATTEMPTS' => 1];
$completed['aeat'] = ['ESTAT_AEAT' => 'ACCEPTED', 'DATE_SENT' => '2026-10-26'];
$completed['execution_event'] = ['UUID_EVENT' => '00000000-0000-4000-8000-000000000077'];
$remote = $completed; $before = count($calls);
$known = $workflow->handle(['action' => 'status'], $actor, $send)['workspace'];
check($known['state'] === 'DELIVERED' && $known['result']['aeat_status'] === 'ACCEPTED', 'read recovers a committed execution and exposes its terminal AEAT result');
check(count($calls) === $before + 1 && end($calls)['action'] === 'get_record', 'recovery after lost execution response reads without replay or SOAP');
$remote = $pending;
check($workflow->handle(['action' => 'refresh', 'operation_id' => $known['operation_id']], $actor, $send)['workspace']['result'] === $known['result'], 'slower pending response cannot erase an already confirmed fiscal result');
$remote = $completed; $remote['delivery']['STATUS'] = 'RETRY'; $remote['state'] = 'QUEUED';
check($workflow->handle(['action' => 'status'], $actor, $send)['workspace']['state'] === 'DELIVERED', 'slower queue response cannot roll delivered state backwards');
$remote = ['_http_status' => 503, 'ok' => false];
$failedRead = $workflow->handle(['action' => 'status'], $actor, $send);
check($failedRead['ok'] === false && $failedRead['workspace'] === $session['_uc075_cancellation'], 'status failure preserves the recoverable operation instead of inventing a fresh one');
$concurrentSession = []; $concurrentWorkflow = new Uc075CancellationWorkflow($concurrentSession, $config);
$remote = $pending;
$concurrent = $concurrentWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send)['workspace'];
$execution = ['action' => 'execute', 'operation_id' => $concurrent['operation_id'], 'confirmed' => true];
$concurrentResult = $concurrentWorkflow->handle($execution, $actor,
    static function (string $id, array $roles, array $request) use (&$concurrentSession, $concurrent, $known): array {
        if ($request['action'] !== 'execute_record' || array_key_exists('input', $request)) throw new RuntimeException('Expected approved identity only');
        // The session was released for the command. A status request has already
        // recovered the committed result while the original HTTP reply is slow.
        $concurrentSession['_uc075_cancellation'] = array_replace($known, ['operation_id' => $concurrent['operation_id']]);
        return ['_http_status' => 200, 'ok' => true, 'state' => 'QUEUED', 'fiscal_record' => null];
    });
check($concurrentResult['workspace']['state'] === 'DELIVERED' && $concurrentSession['_uc075_cancellation']['state'] === 'DELIVERED', 'slow command response cannot overwrite a concurrently recovered delivered result');
$rejectedSession = []; $rejectedWorkflow = new Uc075CancellationWorkflow($rejectedSession, $config);
$remote = $completed; $remote['state'] = 'REQUIRES_REVIEW'; $remote['aeat']['ESTAT_AEAT'] = 'REJECTED';
$rejected = $rejectedWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send)['workspace'];
check($rejected['state'] === 'REQUIRES_REVIEW' && $rejected['result']['delivery_status'] === 'SENT' && $rejected['result']['aeat_status'] === 'REJECTED', 'SENT with AEAT rejection requires review and never counts as acceptance');
$incoherentSession = []; $incoherentWorkflow = new Uc075CancellationWorkflow($incoherentSession, $config);
$remote = $completed; $remote['aeat']['ESTAT_AEAT'] = 'PENDING';
deny(fn () => $incoherentWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send), 503, 'SENT without terminal AEAT result cannot be shown as delivered');
foreach (['REVIEW', 'DEAD_LETTER'] as $delivery) {
    $reviewSession = []; $reviewWorkflow = new Uc075CancellationWorkflow($reviewSession, $config);
    $remote = $completed; $remote['delivery']['STATUS'] = $delivery; $remote['state'] = 'REQUIRES_REVIEW';
    $review = $reviewWorkflow->handle(['action' => 'import', 'handoff' => $packet], $actor, $send)['workspace'];
    check($review['state'] === 'REQUIRES_REVIEW' && $review['result']['delivery_status'] === $delivery, 'read exposes queue incidence without automatic reopening ' . $delivery);
    deny(fn () => $reviewWorkflow->handle(['action' => 'execute', 'operation_id' => $review['operation_id'], 'confirmed' => true], $actor, $send), 409, 'queue incidence cannot start a second execution ' . $delivery);
}
echo "UC-075 authoritative readback: {$checks} PASS / 0 FAIL (synthetic transport only)\n";
