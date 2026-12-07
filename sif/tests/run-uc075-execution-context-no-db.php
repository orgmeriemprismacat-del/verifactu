<?php

declare(strict_types=1);

/** Actual engine/repositories and codecs with in-memory PDO doubles only. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository};
use Prisma\Sif\Service\{FiscalCorrectionSourceFingerprint, FiscalRecordPayloadBuilder,
    FiscalRecordService, FiscalRecordUc074EvidenceGuard, FiscalRecordUc074Fingerprint,
    FiscalRecordUc075ExecutionContext, InternalFiscalRecordExecutionScopeResolver};
use Prisma\Sif\Tests\Support\{AeatFixtures, Uc075ExecutionPdo};

$checks = 0;
$pass = static function (bool $ok, string $name) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('[FAIL] ' . $name); }
    ++$checks; echo '[PASS] ' . $name . PHP_EOL;
};
$deny = static function (callable $fn, int $code, string $name) use ($pass): void {
    try { $fn(); } catch (SifException $e) { $pass($e->getCode() === $code, $name); return; }
    throw new RuntimeException('[FAIL] ' . $name . ': accepted');
};
$actor = ['actor_id' => 'synthetic-executor', 'roles' => ['FACTURACIO'],
    'request_id' => '34b43374-0075-4000-8000-000000000001'];
$resolved = (new InternalFiscalRecordExecutionScopeResolver(['FACTURACIO']))->resolve($actor);
$context = FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($resolved, 'test');
$pass($context->payload()['actor_role'] === 'FACTURACIO', 'context uses resolved server role');
$deny(fn () => FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($actor, 'test'), 403,
    'unresolved actor cannot create execution context');
$deny(fn () => FiscalRecordUc075ExecutionContext::fromAuthenticatedActor(
    array_replace($resolved, ['roles' => ['READ_ONLY']]), 'test'), 403, 'forged scope with unrelated role denied');
$deny(fn () => FiscalRecordUc075ExecutionContext::fromAuthenticatedActor(
    array_replace($resolved, ['request_id' => 'browser-nonce']), 'test'), 403, 'transport request must be UUID');
$deny(fn () => FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($resolved, 'unknown'), 503,
    'missing server environment denied');

$uuid = '00000000-0000-4000-8000-000000000075';
$decision = '00000000-0000-4000-8000-000000000074';
$invoice = ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => '12345678/G33',
    'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => 'ACCEPTED'];
$original = ['uuid_factura' => $uuid, 'type' => 'F1', 'fiscal_order' => 1, 'aeat' => AeatFixtures::snapshot()];
$record = ['ID' => 1, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA',
    'ESTAT_AEAT' => 'ACCEPTED', 'HASH_FACT' => (new HashCalculator())->calculate($original, null),
    'HASH_FACT_ANT' => null, 'PAYLOAD_JSON' => json_encode($original, JSON_THROW_ON_ERROR),
    'QUEUE_STATUS' => 'SENT', 'QUEUE_ATTEMPTS' => 1];
$input = ['reason' => 'SYNTHETIC_ONLY', 'reference' => 'UC075-EXECUTION-TEST', 'cancellation_mode' => 'NORMAL'];
$approval = ['UUID_EVENT' => $decision, 'ACTION' => 'FISCAL_CORRECTION_CLASSIFIED', 'RESULT' => 'SUCCEEDED',
    'RESOURCE_TYPE' => 'FACTURA', 'RESOURCE_ID' => $uuid, 'SOURCE_ENVIRONMENT' => 'TEST',
    'ACTOR_TYPE' => 'HUMAN', 'ACTOR_ID' => 'synthetic-approver', 'ACTOR_ROLE' => 'FACTURACIO',
    'CHANGESET_JSON' => json_encode(['classification' => [
        'decision' => 'REGISTER_CANCELLATION', 'source_uc' => 'UC-74', 'record_type' => 'ANULACIO',
        'record_mode' => 'NORMAL', 'reason_code' => 'SYNTHETIC_ONLY', 'policy_version' => 'TEST-POLICY',
        'source_fiscal_order' => 1, 'previous_aeat_state' => 'ACCEPTED', 'previous_queue_status' => 'SENT',
        'previous_queue_attempts' => 1],
        'source_fingerprint' => (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $record),
        'request_fingerprint' => (new FiscalRecordUc074Fingerprint())->calculate('ANULACIO', $input),
        'approval_evidence' => ['legal_basis' => 'Synthetic legal evidence only', 'business_facts' => 'Synthetic business evidence only']], JSON_THROW_ON_ERROR)];
$service = static fn (PDO $db): FiscalRecordService => new FiscalRecordService(
    new TransactionRunner($db), new ManualPaymentInvoiceRepository(), new FiscalRecordRepository(new HashCalculator()),
    new FiscalRecordPayloadBuilder(), new FiscalRecordUc074EvidenceGuard('test', 'TEST-POLICY'));
$db = new Uc075ExecutionPdo($invoice, $record, $approval);
$deny(fn () => $service($db)->createApprovedCancellationByUuid($uuid, $input, $decision), 403,
    'missing executor denied before fiscal transaction');
$pass($db->begins === 0, 'missing executor never touches PDO');
$first = $service($db)->createApprovedCancellationByUuid($uuid, $input, $decision, $context);
$pass($first['idempotency_reused'] === false && count($db->records) === 2 && count($db->queues) === 2,
    'real engine creates one registration and one queue item');
$payload = json_decode($db->records[1]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$pass($payload['uc075_execution'] === $context->payload(), 'executor frozen in immutable fiscal payload');
$pass(count($db->audits) === 1 && $db->audits[0][4] === 'FISCAL_RECORD_EXECUTED'
    && $db->audits[0][3] === $decision && $db->audits[0][11] === 'synthetic-executor',
    'audit links executor, approval and fiscal result');
$pass($db->commits === 1 && $db->rollbacks === 0, 'fiscal graph and audit share successful transaction');
$next = array_replace($resolved, ['request_id' => '34b43374-0075-4000-8000-000000000002']);
$second = $service($db)->createApprovedCancellationByUuid($uuid, $input, $decision,
    FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($next, 'test'));
$pass($second['idempotency_reused'] === true && $first['hash'] === $second['hash'],
    'fresh transport nonce reuses functional command');
$pass(count($db->records) === 2 && count($db->queues) === 2 && count($db->audits) === 1,
    'replay creates neither duplicate registration nor duplicate execution audit');
$queueBefore = $db->queues[1]['PAYLOAD_JSON'];
$mutated = json_decode($queueBefore, true, 512, JSON_THROW_ON_ERROR);
$mutated['record_type'] = 'SUBSANACIO';
$db->queues[1]['PAYLOAD_JSON'] = json_encode($mutated, JSON_THROW_ON_ERROR);
$deny(fn () => $service($db)->createApprovedCancellationByUuid($uuid, $input, $decision, $context), 409,
    'approved replay rejects changed queue type despite same request and approval');
$db->queues[1]['PAYLOAD_JSON'] = $queueBefore;
$mutated = json_decode($queueBefore, true, 512, JSON_THROW_ON_ERROR);
$mutated['uc075_execution']['actor_id'] = 'forged-executor';
$db->queues[1]['PAYLOAD_JSON'] = json_encode($mutated, JSON_THROW_ON_ERROR);
$deny(fn () => $service($db)->createApprovedCancellationByUuid($uuid, $input, $decision, $context), 409,
    'approved replay rejects a forged executor in the queue copy');
$db->queues[1]['PAYLOAD_JSON'] = $queueBefore;
$recordHashBefore = $db->records[1]['HASH_FACT'];
$db->records[1]['HASH_FACT'] = str_repeat('a', 64);
$deny(fn () => $service($db)->createApprovedCancellationByUuid($uuid, $input, $decision, $context), 409,
    'approved replay rechecks immutable registration hash');
$db->records[1]['HASH_FACT'] = $recordHashBefore;
$pass(count($db->records) === 2 && count($db->queues) === 2 && count($db->audits) === 1,
    'rejected replay integrity checks do not create fiscal or audit rows');
$deny(fn () => $context->record($db, $decision, $first), 409, 'audit cannot be appended outside transaction');
$failing = new Uc075ExecutionPdo($invoice, $record, $approval); $failing->failAudit = true;
try { $service($failing)->createApprovedCancellationByUuid($uuid, $input, $decision, $context);
    throw new LogicException('audit failure ignored'); }
catch (RuntimeException $e) {
    $pass($e->getMessage() === 'SYNTHETIC_AUDIT_FAILURE', 'audit error is propagated');
}
$pass(count($failing->records) === 1 && count($failing->queues) === 1 && $failing->audits === []
    && $failing->invoice['ESTAT_FACTURA'] === 'ISSUED' && $failing->rollbacks === 1,
    'simulated transaction rolls back fiscal graph if audit fails');
echo "UC-075 execution identity: {$checks} PASS / 0 FAIL; real engine, simulated PDO only\n";
