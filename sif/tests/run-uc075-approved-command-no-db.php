<?php

declare(strict_types=1);

/**
 * The real UC-074 producer, UC-075 writer, repositories, hash/XML codecs and
 * audit repository run against an in-memory PDO model. No service/repository
 * shims, database, HTTP, transport nonce authentication or MySQL lock semantics.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository, SifAuditEventRepository};
use Prisma\Sif\Service\{FiscalCorrectionSourceFingerprint, FiscalRecordPayloadBuilder,
    FiscalRecordService, FiscalRecordUc074ApprovalService, FiscalRecordUc074EvidenceGuard,
    FiscalRecordUc074Fingerprint, FiscalRecordUc075ExecutionContext,
    InternalFiscalRecordExecutionScopeResolver};
use Prisma\Sif\Tests\Support\{AeatFixtures, Uc075ExecutionPdo};

if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc075-approved-command-no-db.php\n");
    exit(2);
}

/** Extend the common writer model with the producer's SELECT/lock contract. */
final class Uc075ApprovedCommandPdo extends Uc075ExecutionPdo
{
    public function execute(string $sql, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        if ($sql === 'SELECT GET_LOCK(?, 5)' || $sql === 'SELECT RELEASE_LOCK(?)') {
            return [['synthetic_lock_result' => 1]];
        }
        if (str_starts_with($sql, 'SELECT UUID_EVENT, ACTOR_ID, ACTOR_ROLE, RESULT, RESOURCE_TYPE,')) {
            foreach ($this->eventRows() as $row) {
                if ($row['REQUEST_ID'] === $params[0] && $row['ACTION'] === 'FISCAL_CORRECTION_CLASSIFIED') {
                    return [$row];
                }
            }
            return [];
        }
        if (str_starts_with($sql, 'SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE,')) {
            foreach ($this->eventRows() as $row) {
                if ($row['UUID_EVENT'] === $params[0]) { return [$row]; }
            }
            return [];
        }
        if ($sql === "SELECT * FROM factura_registres WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE IN ('ALTA', 'SUBSANACIO') AND FISCAL_ORDER < ? ORDER BY FISCAL_ORDER DESC LIMIT 1 FOR UPDATE") {
            foreach (array_reverse($this->records) as $row) {
                if ($row['UUID_FACTURA'] === $params[0] && $row['FISCAL_ORDER'] < $params[1]
                    && in_array($row['TIPUS_REGISTRE'], ['ALTA', 'SUBSANACIO'], true)) {
                    return [$row];
                }
            }
            return [];
        }
        return parent::execute($sql, $params);
    }

    public function eventRows(): array
    {
        $fields = ['UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID', 'CAUSATION_ID',
            'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID', 'SOURCE_ENVIRONMENT',
            'SOURCE_CHANNEL', 'ACTOR_TYPE', 'ACTOR_ID', 'ACTOR_ROLE', 'REASON_CODE',
            'BEFORE_HASH', 'AFTER_HASH', 'CHANGESET_JSON', 'ERROR_CODE', 'OCCURRED_AT'];
        return array_map(static fn (array $params): array => array_combine($fields, $params), $this->audits);
    }

    public function state(): array
    {
        return [$this->invoice, $this->records, $this->queues, $this->audits, $this->chain];
    }
}

$checks = 0;
$pass = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) { throw new RuntimeException('[FAIL] ' . $label); }
    ++$checks;
    echo '[PASS] ' . $label . PHP_EOL;
};
$deny = static function (callable $call, string $label) use ($pass): void {
    try { $call(); }
    catch (SifException $error) { $pass($error->getCode() === 409, $label); return; }
    throw new RuntimeException('[FAIL] accepted: ' . $label);
};

$uuid = '00000000-0000-4000-8000-000000000075';
$policy = 'UC075-SYNTHETIC-POLICY';
$evidence = ['legal_basis' => 'Synthetic test basis, not legal approval',
    'business_facts' => 'Synthetic incorrect invoice, no real customer data'];
$input = ['reason' => 'SYNTHETIC_ONLY', 'reference' => 'UC075-APPROVE-EXECUTE', 'cancellation_mode' => 'NORMAL'];
$approver = ['actor_id' => 'synthetic-approver', 'request_id' => '00000000-0000-4000-8000-000000000001',
    'fiscal_correction_role' => 'TEST_APPROVER', 'fiscal_correction_scope' => ['approve_record_correction' => true]];
$execution = static function (int $nonce): FiscalRecordUc075ExecutionContext {
    $actor = ['actor_id' => 'synthetic-executor', 'roles' => ['TEST_EXECUTOR'],
        'request_id' => sprintf('00000000-0000-4000-8000-%012d', $nonce)];
    $actor = (new InternalFiscalRecordExecutionScopeResolver(['TEST_EXECUTOR']))->resolve($actor);
    return FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($actor, 'test');
};
$fixture = static function (string $state = 'ACCEPTED') use ($uuid): Uc075ApprovedCommandPdo {
    $invoice = ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => '12345678/G33',
        'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => $state];
    $payload = ['uuid_factura' => $uuid, 'type' => 'F1', 'fiscal_order' => 1, 'aeat' => AeatFixtures::snapshot()];
    $record = ['ID' => 1, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA',
        'ESTAT_AEAT' => $state, 'HASH_FACT' => (new HashCalculator())->calculate($payload, null),
        'HASH_FACT_ANT' => null, 'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR)];
    return new Uc075ApprovedCommandPdo($invoice, $record, []);
};
$producer = new FiscalRecordUc074ApprovalService(new ManualPaymentInvoiceRepository(),
    new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder(), new SifAuditEventRepository(),
    new FiscalCorrectionSourceFingerprint(), new FiscalRecordUc074Fingerprint(), 'test', $policy,
    ['ANULACIO'], ['ANULACIO' => ['SYNTHETIC_ONLY']]);
$writer = static fn (PDO $db): FiscalRecordService => new FiscalRecordService(new TransactionRunner($db),
    new ManualPaymentInvoiceRepository(), new FiscalRecordRepository(new HashCalculator()),
    new FiscalRecordPayloadBuilder(), new FiscalRecordUc074EvidenceGuard('test', $policy));

// Nominal flow, including replay of both stages with fresh signed-transport IDs.
$db = $fixture();
$approval = $producer->approve($db, $approver, $uuid, 'ANULACIO', $input, $evidence, 'uc075-command-1');
$pass($approval['idempotency_reused'] === false && count($db->audits) === 1,
    'real producer writes one new human approval');
$pass(count($db->records) === 1 && count($db->queues) === 1 && $db->invoice['ESTAT_FACTURA'] === 'ISSUED',
    'approval does not create a fiscal record, queue item or cancellation');
$result = $writer($db)->createApprovedCancellationByUuid($uuid, $input, $approval['decision_event_uuid'], $execution(2));
$pass($result['idempotency_reused'] === false && count($db->records) === 2 && count($db->queues) === 2,
    'real approved writer adds exactly one cancellation and queue item');
$pass(count($db->audits) === 2 && $db->eventRows()[1]['ACTION'] === 'FISCAL_RECORD_EXECUTED'
    && $db->eventRows()[1]['CAUSATION_ID'] === $approval['decision_event_uuid'],
    'execution audit refers to the actual producer approval');
$payload = json_decode($db->records[1]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$pass($payload['uc074_classification_event_uuid'] === $approval['decision_event_uuid']
    && $payload['uc075_execution']['actor_id'] === 'synthetic-executor',
    'immutable cancellation preserves approval and executor identity');
$pass(str_contains((new XmlCodec())->request($payload['aeat']), 'RegistroAnulacion'),
    'new cancellation passes the real local XML/XSD codec');
$replayActor = array_replace($approver, ['request_id' => '00000000-0000-4000-8000-000000000003']);
$approvalReplay = $producer->approve($db, $replayActor, $uuid, 'ANULACIO', $input, $evidence, 'uc075-command-1');
$pass($approvalReplay['idempotency_reused'] === true
    && $approvalReplay['decision_event_uuid'] === $approval['decision_event_uuid'],
    'fresh approval transport request reuses the immutable business approval');
$replay = $writer($db)->createApprovedCancellationByUuid($uuid, $input, $approval['decision_event_uuid'], $execution(4));
$pass($replay['idempotency_reused'] === true && $replay['hash'] === $result['hash'],
    'fresh execution transport request reuses the same fiscal result');
$pass(count($db->records) === 2 && count($db->queues) === 2 && count($db->audits) === 2,
    'two-stage replay duplicates neither registration, queue item nor audit');
$pass(json_decode($db->records[1]['PAYLOAD_JSON'], true)['uc075_execution']['request_id']
    === '00000000-0000-4000-8000-000000000002', 'replay preserves the first executor transport provenance');

// Rejected ALTA uses the explicit rejection mode through the producer and writer.
$rejected = $fixture('REJECTED');
$rejectionInput = array_replace($input, ['reference' => 'UC075-REJECTED-ALTA', 'cancellation_mode' => 'RECHAZO_PREVIO']);
$rejectionApproval = $producer->approve($rejected, $approver, $uuid, 'ANULACIO', $rejectionInput, $evidence, 'uc075-command-rejected-alta');
$rejectionResult = $writer($rejected)->createApprovedCancellationByUuid($uuid, $rejectionInput,
    $rejectionApproval['decision_event_uuid'], $execution(5));
$rejectionPayload = json_decode($rejected->records[1]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$pass($rejectionResult['fiscal_order'] === 2 && $rejectionPayload['aeat']['record']['RechazoPrevio'] === 'S',
    'rejected ALTA is approved and cancelled with explicit RechazoPrevio');

// Simulate the worker's terminal rejection of the previous real cancellation.
$db->records[1]['ESTAT_AEAT'] = 'REJECTED';
$db->queues[1]['STATUS'] = 'SENT';
$db->queues[1]['ATTEMPTS'] = 1;
$db->invoice['ESTAT_AEAT'] = 'REJECTED';
$recoveryInput = array_replace($input, ['reference' => 'UC075-REJECTED-CANCELLATION', 'cancellation_mode' => 'RECHAZO_PREVIO']);
$recoveryApproval = $producer->approve($db, $approver, $uuid, 'ANULACIO', $recoveryInput, $evidence, 'uc075-command-rejected-cancellation');
$pass($recoveryApproval['classification']['source_fiscal_order'] === 2
    && $recoveryApproval['classification']['previous_aeat_state'] === 'REJECTED',
    'recovery approval remains bound to the rejected cancellation predecessor');
$recoveryResult = $writer($db)->createApprovedCancellationByUuid($uuid, $recoveryInput,
    $recoveryApproval['decision_event_uuid'], $execution(6));
$recoveryPayload = json_decode($db->records[2]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$pass($recoveryResult['fiscal_order'] === 3 && count($db->records) === 3 && count($db->queues) === 3,
    'real writer creates one new recovery record after rejected cancellation');
$pass($recoveryPayload['previous_record']['fiscal_order'] === 2
    && $db->records[2]['HASH_FACT_ANT'] === $db->records[1]['HASH_FACT'],
    'recovery retains the rejected predecessor and global internal chain');
$pass($recoveryPayload['aeat_original'] === json_decode($db->records[0]['PAYLOAD_JSON'], true)['aeat']
    && $recoveryPayload['aeat']['record']['RechazoPrevio'] === 'S',
    'recovery restores the exact immutable ALTA without replacing the predecessor');
$pass(str_contains((new XmlCodec())->request($recoveryPayload['aeat']), 'RegistroAnulacion'),
    'recovery cancellation passes the real XML/XSD codec');

// Stale source and audit failure must preserve the entire simulated fiscal graph.
$stale = $fixture();
$staleApproval = $producer->approve($stale, $approver, $uuid, 'ANULACIO', $input, $evidence, 'uc075-command-stale');
$stale->invoice['BILLING_NOM_RAO'] = 'Synthetic source changed after approval';
$staleBefore = $stale->state();
$deny(fn () => $writer($stale)->createApprovedCancellationByUuid($uuid, $input,
    $staleApproval['decision_event_uuid'], $execution(7)), 'stale original invalidates its old approval');
$pass($stale->state() === $staleBefore && $stale->rollbacks === 1,
    'stale approval leaves no cancellation, queue, chain or execution audit change');
$auditFailure = $fixture();
$auditApproval = $producer->approve($auditFailure, $approver, $uuid, 'ANULACIO', $input, $evidence, 'uc075-command-audit-failure');
$auditBefore = $auditFailure->state();
$auditFailure->failAudit = true;
try {
    $writer($auditFailure)->createApprovedCancellationByUuid($uuid, $input, $auditApproval['decision_event_uuid'], $execution(8));
    throw new LogicException('Audit append failure was ignored');
} catch (RuntimeException $error) {
    $pass($error->getMessage() === 'SYNTHETIC_AUDIT_FAILURE', 'execution audit append error propagates');
}
$pass($auditFailure->state() === $auditBefore && $auditFailure->rollbacks === 1,
    'failed execution audit rolls back registration, queue, invoice state and chain');

echo "UC-075 real approve/execute/replay: {$checks} PASS / 0 FAIL; PDO state model only, no DB/HTTP\n";
