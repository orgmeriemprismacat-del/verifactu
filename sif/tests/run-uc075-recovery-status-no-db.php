<?php
declare(strict_types=1);

/** Actual approval/writer/status services with a PDO state model, no connection/transport. */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/Uc075RecoveryFixture.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository, SifAuditEventRepository};
use Prisma\Sif\Service\{FiscalCancellationWorkflow, FiscalCorrectionSourceFingerprint,
    FiscalRecordPayloadBuilder, FiscalRecordUc074ApiRequest, FiscalRecordUc074ApprovalService,
    FiscalRecordUc074Fingerprint, FiscalRecordService};
use Prisma\Sif\Tests\Support\AeatFixtures;


$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('[FAIL] '.$label);
    ++$checks; echo '[PASS] '.$label."\n";
};
$deny = static function (callable $call, int $code, string $label) use ($check): void {
    try { $call(); } catch (SifException $e) { $check($e->getCode() === $code, $label); return; }
    throw new RuntimeException('[FAIL] '.$label.' accepted');
};
$uuid = '00000000-0000-4000-8000-000000000075';
$invoice = ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => '12345678/G33', 'TOTAL' => '121.00',
    'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => 'ACCEPTED'];
$payload = ['uuid_factura' => $uuid, 'type' => 'F1', 'fiscal_order' => 1, 'aeat' => AeatFixtures::snapshot()];
$record = ['ID' => 1, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA',
    'ESTAT_AEAT' => 'ACCEPTED', 'HASH_FACT' => (new HashCalculator())->calculate($payload, null),
    'HASH_FACT_ANT' => null, 'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR)];
$db = new Uc075RecoveryStatusPdo($invoice, $record, []);
$config = ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'UC075-SYNTHETIC']];
$policy = ['execution_enabled' => true, 'approval_roles' => ['TEST_APPROVER'], 'execution_roles' => ['TEST_EXECUTOR'],
    'allowed_record_types' => ['ANULACIO'], 'anulacio_reason_codes' => ['SYNTHETIC_ONLY']];
$input = ['reason' => 'SYNTHETIC_ONLY', 'reference' => 'UC075-RECOVERY-STATUS', 'detail' => 'Synthetic cancellation only',
    'cancellation_mode' => 'NORMAL'];
$evidence = ['legal_basis' => 'Synthetic basis, not fiscal approval', 'business_facts' => 'Synthetic incorrect registration, no real data'];
$actor = ['actor_id' => 'synthetic-executor', 'roles' => ['TEST_EXECUTOR'], 'request_id' => '00000000-0000-4000-8000-000000000001'];
$approver = ['actor_id' => 'synthetic-approver', 'roles' => ['TEST_APPROVER'], 'request_id' => '00000000-0000-4000-8000-000000000002',
    'fiscal_correction_role' => 'TEST_APPROVER', 'fiscal_correction_scope' => ['approve_record_correction' => true]];
$approval = (new FiscalRecordUc074ApprovalService(new ManualPaymentInvoiceRepository(), new FiscalRecordRepository(new HashCalculator()),
    new FiscalRecordPayloadBuilder(), new SifAuditEventRepository(), new FiscalCorrectionSourceFingerprint(),
    new FiscalRecordUc074Fingerprint(), 'test', 'UC075-SYNTHETIC', ['ANULACIO'], ['ANULACIO' => ['SYNTHETIC_ONLY']]))
    ->approve($db, $approver, $uuid, 'ANULACIO', $input, $evidence, 'uc075-recovery-status');
$request = ['action' => 'get_record', 'record_type' => 'ANULACIO', 'uuid_factura' => $uuid,
    'classification_event_uuid' => $approval['decision_event_uuid']];
$workflow = static fn (array $settings = []): FiscalCancellationWorkflow => new FiscalCancellationWorkflow($db, $config, array_replace($policy, $settings));
$read = $workflow()->handle($actor, $request);
$check($read['state'] === 'APPROVED_PENDING_EXECUTION' && $read['fiscal_record'] === null, 'read recovers pending approval by identity only');
$check($read['approved_review']['input'] === $input && $read['approved_review']['approval_evidence'] === $evidence
    && $read['approved_review']['approved_by'] === $approver['actor_id'], 'executor review comes from immutable approval');
$before = $db->state();
$check($workflow(['execution_enabled' => false])->handle($approver, $request)['state'] === 'APPROVED_PENDING_EXECUTION',
    'approver can read while execution is disabled');
$check($before === $db->state(), 'status does not write approval, invoice, record, chain or queue');
$selects = $db->selects;
$deny(fn () => $workflow()->handle(array_replace($actor, ['roles' => ['STUDENT']]), $request), 403, 'unconfigured read role denied');
$check($selects === $db->selects, 'unauthorized reader denied before SQL');
$execute = array_replace($request, ['action' => 'execute_record']);
$deny(fn () => $workflow()->handle($approver, $execute), 403, 'approver read permission cannot execute');
$deny(fn () => $workflow(['execution_enabled' => false])->handle($actor, $execute), 403, 'execution flag remains mandatory');
$deny(fn () => $workflow()->handle($actor, $execute + ['input' => array_replace($input, ['detail' => 'Forged handoff narrative'])]),
    409, 'forged command cannot replace frozen approval');
$denied = array_replace($request, ['uuid_factura' => '00000000-0000-4000-8000-000000000076']);
$deny(fn () => $workflow()->handle($actor, $denied), 409, 'approval from another invoice denied');
$deny(fn () => (new FiscalRecordUc074ApiRequest())->parse($request + ['input' => $input]), 422, 'read cannot accept a browser command');
$deny(fn () => (new FiscalRecordUc074ApiRequest())->parse($request + ['aeat' => []]), 422, 'native fiscal trees rejected');
$commits = $db->commits;
$executed = $workflow()->handle($actor, $execute);
$check($executed['state'] === 'QUEUED' && $executed['idempotency_reused'] === false
    && $db->commits === $commits + 1 && count($db->records) === 2 && count($db->audits) === 2,
    'identity-only execution uses one existing writer transaction and execution audit');
$check($executed['delivery']['STATUS'] === 'PENDING' && $executed['aeat']['ESTAT_AEAT'] === 'PENDING'
    && $executed['execution_event']['ACTOR_ID'] === $actor['actor_id'], 'local queue/AEAT/executor states are distinct');
$after = $db->state();
$replay = $workflow()->handle(array_replace($actor, ['request_id' => '00000000-0000-4000-8000-000000000003']), $execute);
$check($replay['idempotency_reused'] === true && $db->state() === $after, 'fresh-nonce identity replay never duplicates fiscal work');
foreach (['PENDING' => ['PENDING', 'QUEUED'], 'PROCESSING' => ['PENDING', 'QUEUED'], 'SENT' => ['ACCEPTED', 'DELIVERED'],
    'REVIEW' => ['PENDING', 'REQUIRES_REVIEW'], 'DEAD_LETTER' => ['REJECTED', 'REQUIRES_REVIEW']] as $queue => [$aeat, $expected]) {
    $db->queues[1]['STATUS'] = $queue;
    $db->records[1]['ESTAT_AEAT'] = $aeat;
    $before = $db->state();
    $state = $workflow()->handle($actor, $request);
    $check($state['state'] === $expected && $state['delivery']['STATUS'] === $queue
        && $state['aeat']['ESTAT_AEAT'] === $aeat && $db->state() === $before, $queue.' read reports remote result without resend or writes');
}
$db->queues[1]['STATUS'] = 'SENT';
$db->records[1]['ESTAT_AEAT'] = 'REJECTED';
$before = $db->state();
$check($workflow()->handle($actor, $request)['state'] === 'REQUIRES_REVIEW' && $db->state() === $before,
    'terminal rejected response is never displayed as accepted delivery');
$db->records[1]['ESTAT_AEAT'] = 'PENDING';
$deny(fn () => $workflow()->handle($actor, $request), 503, 'SENT with uncertain AEAT result requires reconciliation, not resend');
$db->queues[1]['STATUS'] = 'REVIEW';
$db->hideExecutionAudit = true;
$deny(fn () => $workflow()->handle($actor, $request), 503, 'missing durable execution audit requires reconciliation');
$db->hideExecutionAudit = false;
$queueBackup = $db->queues[1];
$corrupt = json_decode($db->queues[1]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$corrupt['uc075_execution']['actor_id'] = 'forged-executor';
$db->queues[1]['PAYLOAD_JSON'] = json_encode($corrupt, JSON_THROW_ON_ERROR);
$deny(fn () => $workflow()->handle($actor, $request), 409, 'status verifies mutable queue against immutable record');
$db->queues[1] = $queueBackup;
$stored = json_decode($db->audits[0][16], true, 512, JSON_THROW_ON_ERROR);
$saved = $db->audits[0][16];
$stored['approved_record_input']['detail'] = 'Forged approved text';
$db->audits[0][16] = json_encode($stored, JSON_THROW_ON_ERROR);
$deny(fn () => $workflow()->handle($actor, $request), 409, 'tampered frozen command fingerprint denied');
$stored = json_decode($saved, true, 512, JSON_THROW_ON_ERROR);
unset($stored['approved_record_input']);
$db->audits[0][16] = json_encode($stored, JSON_THROW_ON_ERROR);
$deny(fn () => $workflow()->handle($actor, $request), 409, 'older approval without recoverable input is not guessed');
$legacyReplay = $workflow()->handle($actor, $execute + ['input' => $input]);
$check($legacyReplay['idempotency_reused'] === true, 'old complete-input replay remains compatible when immutable fingerprint matches');
$db->audits[0][16] = $saved;

// Preserve the source-bound preview added to main after the older candidate.
// The source-proposal adapter needs this method, and a successful mutation's
// own source drift must never break exact replay recovery.
$previewDb = new Uc075RecoveryStatusPdo($invoice, $record, []);
$service = new FiscalRecordService(new TransactionRunner($previewDb), new ManualPaymentInvoiceRepository(),
    new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder());
$previewBefore = $previewDb->state();
$preview = $service->previewByUuid($uuid, 'ANULACIO', $input);
$check($preview['record_input']['expected_source_fingerprint'] === $preview['source_fingerprint']
    && $preview['payload']['aeat']['type'] === 'RegistroAnulacion' && $previewDb->state() === $previewBefore,
    'main source-bound preview is preserved and does not write fiscal state');
$deny(fn () => $service->previewByUuid($uuid, 'ANULACIO', $input + ['expected_source_fingerprint' => str_repeat('a', 64)]),
    409, 'preview rejects a stale expected source under locks');
$privateInput = $preview['record_input'] + ['created_by' => $approver['actor_id']];
$privateProducer = new FiscalRecordUc074ApprovalService(new ManualPaymentInvoiceRepository(), new FiscalRecordRepository(new HashCalculator()),
    new FiscalRecordPayloadBuilder(), new SifAuditEventRepository(), new FiscalCorrectionSourceFingerprint(),
    new FiscalRecordUc074Fingerprint(), 'test', 'UC075-SYNTHETIC', ['ANULACIO'], ['ANULACIO' => ['SYNTHETIC_ONLY']]);
$raceBefore = $previewDb->state();
foreach ([str_repeat('a', 64), 'malformed'] as $staleSource) {
    $deny(fn () => $privateProducer->approve($previewDb, $approver, $uuid, 'ANULACIO',
        array_replace($privateInput, ['expected_source_fingerprint' => $staleSource]), $evidence, 'uc075-stale-source'),
        409, 'new approval rejects stale/malformed source under invoice and record locks');
}
$check($previewDb->state() === $raceBefore, 'source race rejection appends no stale approval or fiscal work');
$privateApproval = $privateProducer->approve($previewDb, $approver, $uuid, 'ANULACIO', $privateInput, $evidence, 'uc075-private-source');
$privateRequest = array_replace($request, ['classification_event_uuid' => $privateApproval['decision_event_uuid']]);
$privateWorkflow = new FiscalCancellationWorkflow($previewDb, $config, $policy);
$privateRead = $privateWorkflow->handle($actor, $privateRequest);
$check(!isset($privateRead['approved_review']['input']['created_by'])
    && !isset($privateRead['approved_review']['input']['expected_source_fingerprint'])
    && $privateRead['approved_review']['input'] === $input, 'common-producer private binding stays off public business input');
$privateExecute = array_replace($privateRequest, ['action' => 'execute_record']);
$privateWorkflow->handle($actor, $privateExecute);
$privateAfter = $previewDb->state();
$privateReplay = $privateWorkflow->handle($actor, $privateExecute);
$check($privateReplay['idempotency_reused'] === true && $privateAfter === $previewDb->state(),
    'exact replay precedes expected-source checks after successful cancellation');
$approvalReplay = $privateProducer->approve($previewDb, $approver, $uuid, 'ANULACIO', $privateInput, $evidence, 'uc075-private-source');
$check($approvalReplay['idempotency_reused'] === true && $approvalReplay['decision_event_uuid'] === $privateApproval['decision_event_uuid']
    && $privateAfter === $previewDb->state(), 'approval replay precedes stale-source check after committed cancellation');
$previewDb->records[1]['ESTAT_AEAT'] = 'REJECTED';
$previewDb->invoice['ESTAT_AEAT'] = 'REJECTED';
$previewDb->queues[1]['STATUS'] = 'DEAD_LETTER';
$rejectedBefore = $previewDb->state();
$recoveryPreview = (new FiscalRecordService(new TransactionRunner($previewDb), new ManualPaymentInvoiceRepository(),
    new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder()))->previewByUuid($uuid, 'ANULACIO',
        array_replace($input, ['reference' => 'UC075-REJECTED-PREVIEW', 'cancellation_mode' => 'RECHAZO_PREVIO']));
$check($recoveryPreview['payload']['aeat_original'] === $payload['aeat']
    && $recoveryPreview['payload']['aeat']['record']['RechazoPrevio'] === 'S'
    && $recoveryPreview['payload']['previous_record']['fiscal_order'] === 2 && $previewDb->state() === $rejectedBefore,
    'common preview restores immutable ALTA after rejected cancellation without changing state or predecessor');
echo "UC-075 authoritative recovery/status: {$checks} PASS / 0 FAIL; PDO model, no DB/HTTP/AEAT\n";
