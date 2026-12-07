<?php
declare(strict_types=1);

/** Actual channel->approval->writer->status composition with an explicit PDO model. */
require dirname(__DIR__, 2) . '/sif/tests/bootstrap.php';
require dirname(__DIR__, 2) . '/sif/tests/Support/Uc075RecoveryFixture.php';
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/Uc075CancellationWorkflow.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository, SifAuditEventRepository};
use Prisma\Sif\Service\{FiscalCancellationWorkflow, FiscalCorrectionSourceFingerprint, FiscalRecordPayloadBuilder,
    FiscalRecordUc074ApprovalService, FiscalRecordUc074Fingerprint};
use Prisma\Sif\Tests\Support\AeatFixtures;

$checks = 0;
function check(bool $ok, string $label): void {
    global $checks; if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks; echo '[PASS] ' . $label . "\n";
}
$uuid = '00000000-0000-4000-8000-000000000075';
$invoice = ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => '12345678/G33', 'TOTAL' => '121.00', 'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => 'ACCEPTED'];
$alta = ['uuid_factura' => $uuid, 'type' => 'F1', 'fiscal_order' => 1, 'aeat' => AeatFixtures::snapshot()];
$record = ['ID' => 1, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'ACCEPTED',
    'HASH_FACT' => (new HashCalculator())->calculate($alta, null), 'HASH_FACT_ANT' => null, 'PAYLOAD_JSON' => json_encode($alta, JSON_THROW_ON_ERROR)];
$db = new Uc075RecoveryStatusPdo($invoice, $record, []);
$sif = ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'UC075-CHANNEL-SYNTHETIC']];
$policy = ['execution_enabled' => true, 'approval_roles' => ['TEST_APPROVER'], 'execution_roles' => ['TEST_EXECUTOR'],
    'allowed_record_types' => ['ANULACIO'], 'anulacio_reason_codes' => ['SYNTHETIC_ONLY']];
$channel = ['enabled' => true, 'approval_roles' => ['TEST_APPROVER'], 'execution_roles' => ['TEST_EXECUTOR'], 'reason_codes' => ['SYNTHETIC_ONLY']];
$approver = ['actor_id' => 'synthetic-approver', 'roles' => ['TEST_APPROVER'], 'can_approve' => true, 'can_execute' => false];
$executor = ['actor_id' => 'synthetic-executor', 'roles' => ['TEST_EXECUTOR'], 'can_approve' => false, 'can_execute' => true];
$calls = []; $loseExecutionReply = false; $loseApprovalReply = false;
$send = static function (string $id, array $roles, array $payload) use (&$db, $sif, $policy, &$calls, &$loseExecutionReply, &$loseApprovalReply): array {
    $calls[] = $payload;
    if ($payload['action'] === 'view_invoice') return ['_http_status' => 200, 'ok' => true, 'invoice' => [
        'uuid_factura' => $db->invoice['UUID_FACTURA'], 'num_visible' => $db->invoice['NUM_VISIBLE'], 'tipus_factura' => 'F1', 'data_emissio' => '2026-10-26',
        'estat_factura' => $db->invoice['ESTAT_FACTURA'], 'estat_aeat_registre' => $db->records[0]['ESTAT_AEAT']]];
    $actor = ['actor_id' => $id, 'roles' => $roles, 'request_id' => (new Prisma\Sif\Domain\UuidGenerator())->generate()];
    if ($payload['action'] === 'approve_record') {
        $actor += ['fiscal_correction_role' => 'TEST_APPROVER', 'fiscal_correction_scope' => ['approve_record_correction' => true]];
        $result = (new FiscalRecordUc074ApprovalService(new ManualPaymentInvoiceRepository(), new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder(), new SifAuditEventRepository(), new FiscalCorrectionSourceFingerprint(),
            new FiscalRecordUc074Fingerprint(), 'test', 'UC075-CHANNEL-SYNTHETIC', ['ANULACIO'], ['ANULACIO' => ['SYNTHETIC_ONLY']]))
            ->approve($db, $actor, $payload['uuid_factura'], 'ANULACIO', $payload['input'], $payload['approval_evidence'], $payload['approval_request_id']);
        if ($loseApprovalReply) { $loseApprovalReply = false; throw new RuntimeException('Synthetic lost approval reply after commit'); }
    } else {
        $result = (new FiscalCancellationWorkflow($db, $sif, $policy))->handle($actor, $payload);
        if ($payload['action'] === 'execute_record' && $loseExecutionReply) {
            $loseExecutionReply = false; throw new RuntimeException('Synthetic lost execution reply after commit');
        }
    }
    return $result + ['_http_status' => 200];
};
$prepare = ['action' => 'prepare', 'uuid_factura' => $uuid, 'reason' => 'SYNTHETIC_ONLY', 'cancellation_mode' => 'NORMAL',
    'detail' => 'Synthetic approved cancellation', 'legal_basis' => 'Synthetic legal basis, not operational approval',
    'business_facts' => 'Synthetic incorrect registration, no actual business data'];
$approverSession = []; $approvalChannel = new Uc075CancellationWorkflow($approverSession, $channel);
$prepared = $approvalChannel->handle($prepare, $approver, $send)['workspace'];
check($prepared['state'] === 'PREPARED' && count($db->audits) === 0 && count($db->records) === 1, 'channel preparation performs no approval or fiscal write');
$approved = $approvalChannel->handle(['action' => 'approve', 'operation_id' => $prepared['operation_id'], 'confirmed' => true], $approver, $send);
check($approved['ok'] && $approved['workspace']['state'] === 'APPROVED' && $approved['workspace']['approved_review_verified'], 'real producer approval is reread through the real status service');
check($approved['workspace']['approved_by'] === $approver['actor_id'] && count($db->audits) === 1 && count($db->records) === 1, 'channel displays authoritative approver while fiscal record remains absent');
$packet = ['stage' => 'execution', 'uuid_factura' => $uuid, 'classification_event_uuid' => $approved['workspace']['classification_event_uuid']];
$executorSession = []; $executionChannel = new Uc075CancellationWorkflow($executorSession, $channel);
$work = $executionChannel->handle(['action' => 'import', 'handoff' => $packet], $executor, $send)['workspace'];
check($work['state'] === 'READY_FOR_EXECUTION' && $work['approval_evidence'] === $prepared['approval_evidence'] && $work['input'] === $prepared['input'], 'different executor imports opaque approval and reviews canonical business facts');
$loseExecutionReply = true; $commits = $db->commits;
$uncertain = $executionChannel->handle(['action' => 'execute', 'operation_id' => $work['operation_id'], 'confirmed' => true], $executor, $send)['workspace'];
check($uncertain['state'] === 'EXECUTION_UNKNOWN' && $db->commits === $commits + 1 && count($db->records) === 2 && count($db->audits) === 2, 'lost reply preserves uncertainty after one real modeled writer transaction');
$afterExecution = $db->state(); $before = count($calls);
$known = $executionChannel->handle(['action' => 'status'], $executor, $send)['workspace'];
check($known['state'] === 'QUEUED' && $known['result']['delivery_status'] === 'PENDING' && $known['result']['aeat_status'] === 'PENDING', 'status recovers queued execution from actual repositories');
check($db->state() === $afterExecution && count($calls) === $before + 1 && end($calls)['action'] === 'get_record', 'recovery reads existing result without command replay or additional writes');
$executions = array_values(array_filter($calls, static fn ($call) => $call['action'] === 'execute_record'));
check(count($executions) === 1 && !array_key_exists('input', $executions[0]), 'only one execution request is sent and it carries approved identity alone');
$db->queues[1]['STATUS'] = 'SENT'; $db->records[1]['ESTAT_AEAT'] = 'REJECTED';
$before = $db->state();
$rejected = $executionChannel->handle(['action' => 'refresh', 'operation_id' => $work['operation_id']], $executor, $send)['workspace'];
check($rejected['state'] === 'REQUIRES_REVIEW' && $rejected['result']['delivery_status'] === 'SENT' && $rejected['result']['aeat_status'] === 'REJECTED', 'real SENT plus AEAT rejection is shown as requiring review');
check($db->state() === $before, 'terminal rejection read changes no fiscal state or resend budget');
$db->records[1]['ESTAT_AEAT'] = 'PENDING';
$incoherent = $executionChannel->handle(['action' => 'status'], $executor, $send);
check(!$incoherent['ok'] && $incoherent['workspace'] === $rejected, 'SENT without terminal AEAT result keeps prior recoverable state');
// A separate modeled invoice run proves approval recovery, without sharing the
// committed cancellation or pretending that the PDO fixture is a real DB.
$db = new Uc075RecoveryStatusPdo($invoice, $record, []);
$approvalSession = []; $approvalChannel = new Uc075CancellationWorkflow($approvalSession, $channel);
$prepared = $approvalChannel->handle($prepare, $approver, $send)['workspace'];
$loseApprovalReply = true;
$approvalUnknown = $approvalChannel->handle(['action' => 'approve', 'operation_id' => $prepared['operation_id'], 'confirmed' => true], $approver, $send)['workspace'];
check($approvalUnknown['state'] === 'APPROVAL_UNKNOWN' && count($db->audits) === 1, 'lost real approval reply preserves original request identity');
$approvalPacket = ['stage' => 'approval', 'uuid_factura' => $uuid, 'input' => $prepared['input'], 'approval_request_id' => $prepared['approval_request_id'],
    'approval_evidence' => $prepared['approval_evidence'], 'approval_actor_id' => $prepared['actor_id']];
$newSession = []; $recoverChannel = new Uc075CancellationWorkflow($newSession, $channel);
$recover = $recoverChannel->handle(['action' => 'import', 'handoff' => $approvalPacket], $approver, $send)['workspace'];
$recovered = $recoverChannel->handle(['action' => 'approve', 'operation_id' => $recover['operation_id'], 'confirmed' => true], $approver, $send);
check($recovered['ok'] && $recovered['workspace']['state'] === 'APPROVED' && count($db->audits) === 1 && count($db->records) === 1, 'new session exact approval replay recovers one original durable approval');
$directSession = []; $directChannel = new Uc075CancellationWorkflow($directSession, $channel);
$direct = $directChannel->handle(['action' => 'import', 'handoff' => ['stage' => 'execution', 'uuid_factura' => $uuid,
    'classification_event_uuid' => $recovered['workspace']['classification_event_uuid']]], $executor, $send)['workspace'];
$executed = $directChannel->handle(['action' => 'execute', 'operation_id' => $direct['operation_id'], 'confirmed' => true], $executor, $send);
check($executed['ok'] && $executed['workspace']['state'] === 'QUEUED' && $executed['workspace']['result']['fiscal_order'] === 2,
    'successful actual service nested execution response is consumed without a second command');
echo "UC-075 channel/services integration: {$checks} PASS / 0 FAIL; actual services, PDO model, no DB/HTTP/AEAT\n";
