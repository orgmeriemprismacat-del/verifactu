<?php
declare(strict_types=1);

/** UC030 reviewed continuation: real services + SQLite memory; never live AEAT. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (count($argv ?? []) !== 1) {
    fwrite(STDERR, "Usage: php run-uc030-reviewed-continuation-no-db.php (no arguments)\n");
    exit(2);
}
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\SerialWorker;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalQueueRepository};
use Prisma\Sif\Service\{AeatEffectiveQueueHead, AeatRejectedHeadPolicy, AeatRejectedHeadProof,
    AeatRejectedHeadReviewService, AeatReviewedHeadReceipt};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: PDO SQLite is required for the synthetic in-memory fixture.\n");
    exit(2);
}
require_once __DIR__ . '/Support/Uc030RejectedHeadFixture.php';

function uc030ReviewReject(callable $work, int|array $expected = 409): void
{
    try { $work(); }
    catch (SifException $error) {
        commonRecordAssert(in_array($error->getCode(), (array) $expected, true),
            'Unexpected rejection ' . $error->getCode() . ': ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected a domain rejection');
}

function uc030Worker(object $f, Uc030AcceptedSyntheticTransport $transport, ?AeatRejectedHeadPolicy $policy = null): SerialWorker
{
    return new SerialWorker($f->db, $transport, 3, 60, 3600, 'preproduction', null,
        $policy ?? $f->policy, $f->context);
}

function uc030ReviewCount(PDO $db): int
{
    return (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'AEAT_REJECTED_HEAD_REVIEWED'")->fetchColumn();
}

function uc030AssertCannotSend(object $f): void
{
    $transport = new Uc030AcceptedSyntheticTransport();
    try {
        $result = uc030Worker($f, $transport)->runOnce();
        commonRecordAssert(($result['processed'] ?? false) === false, 'Unsafe successor was processed');
    } catch (SifException $error) {
        commonRecordAssert(in_array($error->getCode(), [403, 409, 503], true), 'Unexpected refusal');
    }
    commonRecordAssert($transport->calls === 0, 'A refusal must precede any transport');
}

function uc030InfrastructureReject(callable $work): void
{
    try { $work(); }
    catch (SifException $error) {
        commonRecordAssert($error->getCode() === 503, 'SQL failure must remain unavailable, not a domain absence');
        return;
    }
    catch (RuntimeException) { return; }
    throw new RuntimeException('Expected infrastructure failure, not absent receipt or EMPTY queue');
}

function uc030RewriteReviewReceipt(object $f, callable $rewrite): void
{
    $event = $f->db->query("SELECT * FROM sif_audit_event WHERE ACTION = 'AEAT_REJECTED_HEAD_REVIEWED'")
        ->fetch(PDO::FETCH_ASSOC);
    $data = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
    $rewrite($data, $event);
    $f->db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON = ?, AFTER_HASH = ?, REQUEST_ID = ?, ACTOR_ROLE = ? WHERE ID = ?')
        ->execute([json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            AeatReviewedHeadReceipt::receiptHash($data), $event['REQUEST_ID'], $event['ACTOR_ROLE'], $event['ID']]);
}

$tests = [];
$tests['fixture retains genuine rejected ANULACIO and writer-approved RECHAZO_PREVIO successor'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
    $successor = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->successorQueueId)->fetch(PDO::FETCH_ASSOC);
    $payload = json_decode($successor['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
    commonRecordAssert($head['STATUS'] === 'DEAD_LETTER' && (int) $head['ATTEMPTS'] === 1,
        'Rejected head remains terminal and attempted');
    commonRecordAssert($payload['record_type'] === 'ANULACIO' && $payload['cancellation_mode'] === 'RECHAZO_PREVIO'
        && $payload['previous_record']['fiscal_order'] === 2 && $payload['fiscal_order'] === 3,
        'Successor is a distinct immutable record from the real writer');
    commonRecordAssert($f->db->countRows('factura_registres') === 3 && $f->db->countRows('fiscal_queue') === 3,
        'Exactly ALTA, rejected ANULACIO and approved successor');
};
$tests['policy defaults OFF and a disabled policy cannot authorize a preview'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    foreach ([[], ['enabled' => false, 'review_roles' => ['SYNTHETIC_STAFF']]] as $config) {
        $service = new AeatRejectedHeadReviewService(new TransactionRunner($f->db), new AeatRejectedHeadPolicy($config), $f->context);
        uc030ReviewReject(static fn () => $service->handle($f->actor, $f->previewRequest), 403);
    }
    commonRecordAssert(uc030ReviewCount($f->db) === 0, 'OFF cannot persist a review');
};
$tests['OFF ignores malformed dormant role settings and preserves the legacy queue constructor'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $names = ['SIF_UC030_HEAD_REVIEW_ENABLED', 'SIF_UC030_HEAD_REVIEW_ROLES'];
    $saved = [];
    foreach ($names as $name) $saved[$name] = getenv($name);
    try {
        // Process-local test only: the flag is never enabled here.
        putenv('SIF_UC030_HEAD_REVIEW_ENABLED=0');
        putenv('SIF_UC030_HEAD_REVIEW_ROLES=INVALID ROLE');
        $legacy = new FiscalQueueRepository();
        commonRecordAssert(AeatRejectedHeadPolicy::fromEnvironment()->enabled() === false, 'Dormant gate remains OFF');
        $head = $legacy->headForWorker($f->db);
        commonRecordAssert((int) $head['ID'] === $f->headQueueId && $head['STATUS'] === 'DEAD_LETTER',
            'Legacy constructor and physical FIFO remain available with invalid inactive role configuration');
    } finally {
        foreach ($saved as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
    }
};
$tests['review requires authenticated identity and an explicitly permitted reviewer role'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    foreach ([[], array_replace($f->actor, ['actor_id' => '']), array_replace($f->actor, ['roles' => ['OTHER']]),
        array_replace($f->actor, ['roles' => []])] as $actor) {
        uc030ReviewReject(static fn () => $f->review->handle($actor, $f->previewRequest), [401, 403, 422]);
    }
    commonRecordAssert(uc030ReviewCount($f->db) === 0, 'Unauthorized actor creates no receipt');
};
$tests['preview and missing status are read only and do not claim or alter a queue'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $before = uc030FiscalSnapshot($f->db); $audit = $f->db->countRows('sif_audit_event');
    $preview = $f->review->handle($f->actor, $f->previewRequest);
    commonRecordAssert($preview['state'] === 'READY_FOR_REVIEW'
        && preg_match('/^[a-f0-9]{64}$/D', $preview['proof_fingerprint']) === 1, 'Bound preview fingerprint');
    $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $f->headQueueId]);
    commonRecordAssert($status['state'] === 'NOT_REVIEWED', 'Missing receipt is explicit');
    commonRecordAssert($before === uc030FiscalSnapshot($f->db) && $audit === $f->db->countRows('sif_audit_event'),
        'Preview/status cause no writes');
};
$tests['confirmation appends exactly one audit receipt and preserves every fiscal row and original audit'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f);
    $before = uc030FiscalSnapshot($f->db);
    $audit = $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    $receipt = $f->review->handle($f->actor, $command);
    commonRecordAssert($receipt['state'] === 'REVIEWED_FOR_CONTINUATION' && $receipt['idempotency_reused'] === false
        && preg_match('/^[a-f0-9-]{36}$/D', $receipt['receipt_event_uuid']) === 1, 'New receipt is explicit');
    commonRecordAssert($before === uc030FiscalSnapshot($f->db), 'Confirmation must not update fiscal, queue, attempt or flow state');
    $after = $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    commonRecordAssert(count($after) === count($audit) + 1 && array_slice($after, 0, count($audit)) === $audit
        && uc030ReviewCount($f->db) === 1, 'One append-only receipt; historical events unchanged');
};
$tests['exact command replay and status recover one receipt with no repeated append'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f);
    $first = $f->review->handle($f->actor, $command); $before = uc030FiscalSnapshot($f->db);
    $f->actor['request_id'] = '10000000-0000-4000-8000-000000000003';
    $again = $f->review->handle($f->actor, $command);
    $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $f->headQueueId,
        'command_id' => $command['command_id']]);
    commonRecordAssert($again['receipt_event_uuid'] === $first['receipt_event_uuid'] && $again['idempotency_reused'] === true
        && $status['receipt_event_uuid'] === $first['receipt_event_uuid'], 'Stable receipt identity across request IDs');
    commonRecordAssert(uc030ReviewCount($f->db) === 1 && $before === uc030FiscalSnapshot($f->db), 'Replay/status preserve rows');
};
$tests['same command cannot be reused for changed human justification or a different command binding'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $f->review->handle($f->actor, $command);
    foreach (['reason' => 'A different synthetic human justification for this same command.',
        'command_id' => '30000000-0000-4000-8000-000000000002'] as $key => $value) {
        uc030ReviewReject(static fn () => $f->review->handle($f->actor, array_replace($command, [$key => $value])));
    }
    commonRecordAssert(uc030ReviewCount($f->db) === 1, 'Conflicts cannot create a second receipt');
};
$tests['a command bound to one head cannot target another head before any write or target lookup'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $f->review->handle($f->actor, $command);
    $before = uc030FiscalSnapshot($f->db);
    $audit = $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    $other = array_replace($command, ['head_queue_id' => $f->successorQueueId,
        'successor_queue_id' => $f->successorQueueId + 1]);
    $f->db->executedSql = [];
    try {
        $f->review->handle($f->actor, $other);
        throw new RuntimeException('Expected the existing command binding to prevent another target');
    } catch (SifException $error) {
        commonRecordAssert($error->getCode() === 409 && str_contains($error->getMessage(), 'another queue head'),
            'Global command binding must reject independently of the eligibility of the other head');
    }
    foreach ($f->db->executedSql as $sql) {
        commonRecordAssert(!str_contains($sql, 'SELECT * FROM fiscal_queue WHERE ID = ?')
            && preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i', $sql) !== 1, 'Reject before target lookup or persistence');
    }
    commonRecordAssert($before === uc030FiscalSnapshot($f->db)
        && $audit === $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),
        'Cross-head replay changes neither audit nor fiscal state');
};
foreach (['successor_queue_id' => 4, 'attempt_uuid' => '40000000-0000-4000-8000-000000000009'] as $key => $value) {
    $tests['preview cannot reuse an existing receipt with a different ' . $key] = static function () use ($key, $value): void {
        $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
        $before = uc030FiscalSnapshot($f->db);
        $audit = $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        uc030ReviewReject(static fn () => $f->review->handle($f->actor,
            array_replace($f->previewRequest, [$key => $value])));
        commonRecordAssert($before === uc030FiscalSnapshot($f->db)
            && $audit === $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),
            'Mismatched preview is refused without returning or changing the valid receipt');
    };
}
$tests['explicit confirmation, bounded reason, v4 command and the exact preview fingerprint are mandatory'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f);
    foreach ([['confirmed' => false], ['reason' => 'too short'], ['reason' => str_repeat('x', 2001)],
        ['command_id' => '30000000-0000-1000-8000-000000000001']] as $change) {
        uc030ReviewReject(static fn () => $f->review->handle($f->actor, array_replace($command, $change)), [400, 422]);
    }
    uc030ReviewReject(static fn () => $f->review->handle($f->actor,
        array_replace($command, ['expected_fingerprint' => str_repeat('0', 64)])));
    commonRecordAssert(uc030ReviewCount($f->db) === 0, 'Invalid confirmation remains write-free');
};
$tests['lost receipt COMMIT acknowledgement is recovered by status and exact replay without a duplicate'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $before = uc030FiscalSnapshot($f->db);
    $f->db->loseNextCommitAcknowledgement = true;
    uc030ReviewReject(static fn () => $f->review->handle($f->actor, $command), 503);
    $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $f->headQueueId,
        'command_id' => $command['command_id']]);
    $replay = $f->review->handle($f->actor, $command);
    commonRecordAssert($status['state'] === 'REVIEWED_FOR_CONTINUATION'
        && $status['receipt_event_uuid'] === $replay['receipt_event_uuid'] && $replay['idempotency_reused'] === true,
        'Persisted receipt is recoverable after lost acknowledgement');
    commonRecordAssert(uc030ReviewCount($f->db) === 1 && $before === uc030FiscalSnapshot($f->db), 'No second mutation');
};
$tests['uncertain lock release after durable COMMIT returns 503 and one recoverable receipt'] = static function (): void {
    foreach (['zero', 'prepare_false', 'execute_false'] as $failure) {
        $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $before = uc030FiscalSnapshot($f->db);
        if ($failure === 'zero') $f->db->releaseLockReturnsZero = true;
        elseif ($failure === 'prepare_false') $f->db->falsePrepareContaining = 'RELEASE_LOCK(';
        else $f->db->falseExecuteContaining = 'RELEASE_LOCK(';
        try { uc030ReviewReject(static fn () => $f->review->handle($f->actor, $command), 503); }
        finally {
            $f->db->releaseLockReturnsZero = false;
            $f->db->falsePrepareContaining = null; $f->db->falseExecuteContaining = null;
        }
        commonRecordAssert(uc030ReviewCount($f->db) === 1 && $before === uc030FiscalSnapshot($f->db),
            'Uncertain release must not hide or repeat the durable append');
        $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $f->headQueueId,
            'command_id' => $command['command_id']]);
        $replay = $f->review->handle($f->actor, $command);
        commonRecordAssert($status['state'] === 'REVIEWED_FOR_CONTINUATION'
            && $status['receipt_event_uuid'] === $replay['receipt_event_uuid'] && $replay['idempotency_reused'] === true
            && uc030ReviewCount($f->db) === 1, 'Status and exact replay recover the single committed receipt');
    }
};
$tests['release failure preserves the primary 409 from an invalid confirmation and writes no receipt'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $before = uc030FiscalSnapshot($f->db);
    $command['expected_fingerprint'] = str_repeat('0', 64);
    $f->db->failPrepareContaining = 'RELEASE_LOCK(';
    try { uc030ReviewReject(static fn () => $f->review->handle($f->actor, $command), 409); }
    finally { $f->db->failPrepareContaining = null; }
    commonRecordAssert(uc030ReviewCount($f->db) === 0 && $before === uc030FiscalSnapshot($f->db),
        'Cleanup error cannot mask the original transaction rejection or create authorization');
};
$tests['audit persistence failure cannot enable continuation'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $before = uc030FiscalSnapshot($f->db);
    $f->db->failPrepareContaining = 'INSERT INTO sif_audit_event';
    try { $f->review->handle($f->actor, $command); throw new RuntimeException('Expected append failure'); }
    catch (PDOException $error) { commonRecordAssert(str_contains($error->getMessage(), 'Synthetic UC030'), 'Expected injected error'); }
    finally { $f->db->failPrepareContaining = null; }
    commonRecordAssert(uc030ReviewCount($f->db) === 0 && $before === uc030FiscalSnapshot($f->db), 'Failed audit leaves no authorization');
    uc030AssertCannotSend($f);
};

$corruptions = [
    'head is REVIEW instead of terminal rejection' => static fn ($f) => $f->db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = {$f->headQueueId}"),
    'head attempt budget contradicts ledger' => static fn ($f) => $f->db->exec("UPDATE fiscal_queue SET ATTEMPTS = 2 WHERE ID = {$f->headQueueId}"),
    'attempt is unresolved STARTED' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET STATUS = 'STARTED' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'attempt is uncertain' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET STATUS = 'UNCERTAIN' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'attempt request hash differs from XML' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET REQUEST_HASH = '" . str_repeat('0', 64) . "' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'response line contradicts REJECTED' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET RESPONSE_CODE = 'Correcto' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'HTTP response anchor is not successful' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET EVIDENCE_HTTP_STATUS = 500 WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'response hash anchor differs' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET EVIDENCE_RESPONSE_SHA256 = '" . str_repeat('0', 64) . "' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'AEAT destination environment differs' => static fn ($f) => $f->db->exec("UPDATE aeat_submission_attempt SET ENVIRONMENT = 'production', RELEASE_ID = 'SYNTHETIC-OTHER-RELEASE' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}"),
    'head response projection differs' => static fn ($f) => $f->db->exec("UPDATE factura_registres SET AEAT_RESPONSE_JSON = '{}' WHERE FISCAL_ORDER = 2"),
    'head XML projection differs' => static fn ($f) => $f->db->exec("UPDATE factura_registres SET XML_PAYLOAD = '<invalid/>' WHERE FISCAL_ORDER = 2"),
    'head immutable chain hash differs' => static fn ($f) => $f->db->exec("UPDATE factura_registres SET HASH_FACT = '" . str_repeat('0', 64) . "' WHERE FISCAL_ORDER = 2"),
    'successor queue payload differs' => static fn ($f) => $f->db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON = '{}' WHERE ID = {$f->successorQueueId}"),
    'successor already has an attempt' => static fn ($f) => $f->db->exec("UPDATE fiscal_queue SET ATTEMPTS = 1 WHERE ID = {$f->successorQueueId}"),
    'successor is already in REVIEW' => static fn ($f) => $f->db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = {$f->successorQueueId}"),
    'successor execution actor was changed' => static fn ($f) => $f->db->exec("UPDATE sif_audit_event SET ACTOR_ID = 'OTHER' WHERE ACTION = 'FISCAL_RECORD_EXECUTED' AND RESOURCE_ID = '3'"),
    'successor human approval was removed' => static fn ($f) => $f->db->exec("DELETE FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED' AND UUID_EVENT = (SELECT CAUSATION_ID FROM sif_audit_event WHERE ACTION = 'FISCAL_RECORD_EXECUTED' AND RESOURCE_ID = '3')"),
];
foreach ($corruptions as $label => $corrupt) {
    $tests['proof refuses ' . $label] = static function () use ($corrupt): void {
        $f = uc030RejectedHeadFixture(); $corrupt($f); $before = uc030FiscalSnapshot($f->db);
        uc030ReviewReject(static fn () => $f->review->handle($f->actor, $f->previewRequest));
        commonRecordAssert(uc030ReviewCount($f->db) === 0 && $before === uc030FiscalSnapshot($f->db),
            'Invalid proof cannot repair or rewrite its inputs');
    };
}
$tests['source drift between preview and confirmation cannot append a stale receipt'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f);
    $f->db->exec("UPDATE aeat_submission_attempt SET STATUS = 'UNCERTAIN' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}");
    uc030ReviewReject(static fn () => $f->review->handle($f->actor, $command));
    commonRecordAssert(uc030ReviewCount($f->db) === 0, 'Preview is not authorization to ignore changed proof');
};
$tests['reset PENDING and zero attempts cannot hide an existing successor attempt'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $item = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->successorQueueId)->fetch(PDO::FETCH_ASSOC);
    // Model a corrupted mutable counter after an actual ledger entry. The queue
    // still says PENDING/0; the canonical attempt repository records attempt 1.
    $item['ATTEMPTS'] = 1;
    (new AeatSubmissionAttemptRepository('preproduction'))->begin($f->db, $item,
        json_decode($item['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR));
    uc030ReviewReject(static fn () => $f->review->handle($f->actor, $f->previewRequest));
    commonRecordAssert(uc030ReviewCount($f->db) === 0, 'Attempt ledger is mandatory independently of mutable counters');
};
$tests['stale and tied maximum attempt numbers cannot authorize a continuation'] = static function (): void {
    foreach (['newer', 'tied'] as $kind) {
        $f = uc030RejectedHeadFixture();
        if ($kind === 'newer') {
            $item = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
            $item['ATTEMPTS'] = 2;
            (new AeatSubmissionAttemptRepository('preproduction'))->begin($f->db, $item,
                json_decode($item['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR));
            $f->db->exec('UPDATE fiscal_queue SET ATTEMPTS = 2 WHERE ID = ' . $f->headQueueId);
        } else {
            $row = $f->db->query('SELECT * FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = '
                . $f->headQueueId . ' ORDER BY ID LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            unset($row['ID']);
            $row['UUID_ATTEMPT'] = '40000000-0000-4000-8000-000000000001';
            // Physical uniqueness is per record, not queue. Do not collide with
            // the canonical seed's accepted ALTA attempt while forming this tie.
            $row['FACTURA_REGISTRE_ID'] = (int) $f->db->query('SELECT ID FROM factura_registres WHERE FISCAL_ORDER = '
                . $f->successorFiscalOrder)->fetchColumn();
            $f->db->prepare('INSERT INTO aeat_submission_attempt (' . implode(',', array_keys($row))
                . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
            $f->previewRequest['attempt_uuid'] = $row['UUID_ATTEMPT'];
        }
        uc030ReviewReject(static fn () => $f->review->handle($f->actor, $f->previewRequest));
        commonRecordAssert(uc030ReviewCount($f->db) === 0, 'Latest identity and unique maximum both required');
    }
};
$tests['mutable successor progress does not invalidate immutable receipt/status or regenerate approval'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $receipt = $f->review->handle($f->actor, $command);
    $audit = $f->db->countRows('sif_audit_event');
    foreach (['PROCESSING', 'REVIEW', 'SENT'] as $queueState) {
        $f->db->prepare('UPDATE fiscal_queue SET STATUS = ?, ATTEMPTS = 1, LOCKED_AT = ?, CLAIM_TOKEN = ? WHERE ID = ?')
            ->execute([$queueState, $queueState === 'PROCESSING' ? $f->db->clock : null,
                $queueState === 'PROCESSING' ? 'synthetic-progress' : null, $f->successorQueueId]);
        $f->db->prepare('UPDATE factura_registres SET ESTAT_AEAT = ? WHERE FISCAL_ORDER = 3')
            ->execute([$queueState === 'SENT' ? 'ACCEPTED' : 'PENDING']);
        $before = uc030FiscalSnapshot($f->db);
        $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $f->headQueueId,
            'command_id' => $command['command_id']]);
        commonRecordAssert($status['receipt_event_uuid'] === $receipt['receipt_event_uuid']
            && $audit === $f->db->countRows('sif_audit_event') && $before === uc030FiscalSnapshot($f->db),
            'Status uses immutable evidence after ' . $queueState . ', not initial PENDING state');
    }
};
$tests['without a receipt and with OFF policy the canonical worker never sends a later queue item'] = static function (): void {
    $f = uc030RejectedHeadFixture(); uc030AssertCannotSend($f);
    $f->review->handle($f->actor, uc030ReviewCommand($f));
    $transport = new Uc030AcceptedSyntheticTransport();
    $result = uc030Worker($f, $transport, new AeatRejectedHeadPolicy(['enabled' => false, 'review_roles' => ['SYNTHETIC_STAFF']]))->runOnce();
    commonRecordAssert(($result['processed'] ?? false) === false && $transport->calls === 0, 'OFF preserves historical FIFO gate');
};
$tests['selector and claim choose the same successor while preserving the rejected head'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
    $before = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
    $queue = new FiscalQueueRepository($f->policy, $f->context);
    $selected = $queue->headForWorker($f->db);
    $claimed = (new TransactionRunner($f->db))->run(static fn (PDO $db): ?array => $queue->claimNext($db, 3));
    commonRecordAssert((int) $selected['ID'] === $f->successorQueueId && (int) $claimed['ID'] === $f->successorQueueId,
        'Preflight and atomic claim share reviewed FIFO selection');
    commonRecordAssert($before === $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC),
        'Rejected head stays DEAD_LETTER with the same attempts and payload');
};
$tests['an earlier unrelated REVIEW remains a FIFO blocker after a later head was reviewed'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
    $f->db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = 1");
    uc030AssertCannotSend($f);
    $selected = (new FiscalQueueRepository($f->policy, $f->context))->headForWorker($f->db);
    commonRecordAssert((int) $selected['ID'] === 1 && $selected['STATUS'] === 'REVIEW', 'No jump over an unreviewed earlier record');
};
$tests['persistent HOLD cannot be bypassed by a valid review receipt'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
    $f->db->exec("UPDATE aeat_worker_state SET NEXT_SEND_AT = '9999-12-31 23:59:59' WHERE ID = 1");
    $before = uc030FiscalSnapshot($f->db); uc030AssertCannotSend($f);
    commonRecordAssert($before === uc030FiscalSnapshot($f->db), 'HOLD retains zero successor attempts');
};
$tests['forged receipt and changed terminal attempt cannot bypass worker gates'] = static function (): void {
    foreach (['receipt', 'attempt'] as $kind) {
        $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
        if ($kind === 'receipt') $f->db->exec("UPDATE sif_audit_event SET CHANGESET_JSON = '{}' WHERE ACTION = 'AEAT_REJECTED_HEAD_REVIEWED'");
        else $f->db->exec("UPDATE aeat_submission_attempt SET STATUS = 'UNCERTAIN' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}");
        uc030AssertCannotSend($f);
    }
};
$receiptCorruptions = [
    'changed request fingerprint' => static function (array &$data, array &$event): void {
        $data['request_fingerprint'] = str_repeat('0', 64);
    },
    'non-v4 command with consistent event identity and request hash' => static function (array &$data, array &$event): void {
        $data['command_id'] = '30000000-0000-1000-8000-000000000001';
        $event['REQUEST_ID'] = $data['command_id'];
        $data['request_fingerprint'] = AeatRejectedHeadReviewService::requestHash([
            'action' => 'confirm', 'head_queue_id' => $data['head_queue_id'],
            'successor_queue_id' => $data['successor_queue_id'], 'attempt_uuid' => $data['attempt_uuid'],
            'command_id' => $data['command_id'], 'expected_fingerprint' => $data['proof_fingerprint'],
            'reason' => $data['reason'], 'confirmed' => true], $event['ACTOR_ID']);
    },
    'invalid original reviewer request UUID' => static function (array &$data, array &$event): void {
        $data['reviewer']['request_id'] = 'not-a-review-request-uuid';
    },
    'impossible historical reviewer role with consistent event role' => static function (array &$data, array &$event): void {
        $data['reviewer']['actor_role'] = "INVALID\nROLE";
        $event['ACTOR_ROLE'] = $data['reviewer']['actor_role'];
    },
];
foreach ($receiptCorruptions as $label => $corrupt) {
    $tests['recomputed AFTER_HASH cannot legitimize ' . $label] = static function () use ($corrupt): void {
        $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
        uc030RewriteReviewReceipt($f, $corrupt);
        $before = uc030FiscalSnapshot($f->db);
        $audit = $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        uc030ReviewReject(static fn () => $f->review->handle($f->actor,
            ['action' => 'status', 'head_queue_id' => $f->headQueueId]), 409);
        $transport = new Uc030AcceptedSyntheticTransport();
        uc030ReviewReject(static fn () => uc030Worker($f, $transport)->runOnce(), 409);
        commonRecordAssert($transport->calls === 0 && $before === uc030FiscalSnapshot($f->db)
            && $audit === $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),
            'Invalid producer-impossible receipt cannot be read as valid, rewritten or used for transport');
    };
}
$lookupFailures = [
    'receipt find' => 'AND RESOURCE_ID = ? ORDER BY ID LIMIT 2',
    'receipt findByCommand' => 'AND REQUEST_ID = ? ORDER BY ID LIMIT 2',
    'effective queue select' => "FROM fiscal_queue WHERE STATUS <> 'SENT'",
];
foreach ($lookupFailures as $lookup => $needle) {
    foreach (['prepare', 'execute'] as $operation) {
        $tests[$lookup . ' treats ' . $operation . '=false as infrastructure failure, never absence'] = static function () use ($lookup, $needle, $operation): void {
            $f = uc030RejectedHeadFixture(); $command = uc030ReviewCommand($f); $f->review->handle($f->actor, $command);
            $before = uc030FiscalSnapshot($f->db);
            $audit = $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
            if ($operation === 'prepare') $f->db->falsePrepareContaining = $needle;
            else $f->db->falseExecuteContaining = $needle;
            try {
                if ($lookup === 'receipt find') {
                    uc030InfrastructureReject(static fn () => (new AeatReviewedHeadReceipt())->find($f->db, $f->headQueueId));
                } elseif ($lookup === 'receipt findByCommand') {
                    uc030InfrastructureReject(static fn () => (new AeatReviewedHeadReceipt())->findByCommand($f->db, $command['command_id']));
                } else {
                    foreach ([false, true] as $forUpdate) {
                        uc030InfrastructureReject(static fn () => (new AeatEffectiveQueueHead())->select($f->db, $f->context, $forUpdate));
                    }
                }
                if ($lookup === 'receipt findByCommand') {
                    uc030InfrastructureReject(static fn () => $f->review->handle($f->actor,
                        ['action' => 'status', 'head_queue_id' => $f->headQueueId, 'command_id' => $command['command_id']]));
                } else {
                    $transport = new Uc030AcceptedSyntheticTransport();
                    uc030InfrastructureReject(static fn () => uc030Worker($f, $transport)->runOnce());
                    commonRecordAssert($transport->calls === 0, 'Query failure cannot become EMPTY or permission to transport');
                }
            } finally {
                $f->db->falsePrepareContaining = null; $f->db->falseExecuteContaining = null;
            }
            commonRecordAssert($before === uc030FiscalSnapshot($f->db)
                && $audit === $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),
                'Read failure changes no fiscal state, command binding or receipt');
        };
    }
}
$tests['canonical SerialWorker delivers the approved successor exactly once and never resends rejected bytes'] = static function (): void {
    $f = uc030RejectedHeadFixture(); $f->review->handle($f->actor, uc030ReviewCommand($f));
    $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
    $record = $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 2')->fetch(PDO::FETCH_ASSOC);
    $attemptsBefore = $f->db->query('SELECT * FROM aeat_submission_attempt ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    $transport = new Uc030AcceptedSyntheticTransport(); $worker = uc030Worker($f, $transport);
    $first = $worker->runOnce();
    commonRecordAssert(($first['processed'] ?? false) === true && ($first['aeat_status'] ?? null) === 'ACCEPTED'
        && (int) $first['queue_id'] === $f->successorQueueId, 'Real processor commits the successor response');
    $again = $worker->runOnce();
    commonRecordAssert(($again['processed'] ?? false) === false && $transport->calls === 1 && $transport->orders === [3],
        'Only the successor fiscal order was delivered once');
    commonRecordAssert($head === $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC)
        && $record === $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 2')->fetch(PDO::FETCH_ASSOC),
        'Rejected immutable history and DEAD_LETTER projection remain unchanged');
    $attemptsAfter = $f->db->query('SELECT * FROM aeat_submission_attempt ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    commonRecordAssert(count($attemptsAfter) === count($attemptsBefore) + 1
        && array_slice($attemptsAfter, 0, count($attemptsBefore)) === $attemptsBefore
        && uc030ReviewCount($f->db) === 1, 'Preserved accepted/rejected history, one new accepted attempt, one review receipt');
};
$tests['rejected ALTA can continue through a distinct approved ANULACIO without rewriting the ALTA'] = static function (): void {
    $f = uc030RejectedHeadFixture('ALTA');
    $head = $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 1')->fetch(PDO::FETCH_ASSOC);
    $f->review->handle($f->actor, uc030ReviewCommand($f));
    $transport = new Uc030AcceptedSyntheticTransport(); $worker = uc030Worker($f, $transport);
    $result = $worker->runOnce();
    commonRecordAssert(($result['processed'] ?? false) === true && ($result['aeat_status'] ?? null) === 'ACCEPTED'
        && $transport->calls === 1 && $transport->orders === [2], 'Writer-approved ANULACIO follows rejected ALTA');
    commonRecordAssert($head === $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 1')->fetch(PDO::FETCH_ASSOC)
        && $f->db->query('SELECT STATUS FROM fiscal_queue WHERE ID = 1')->fetchColumn() === 'DEAD_LETTER',
        'Historical ALTA and its rejected queue projection remain unchanged');
    commonRecordAssert(($worker->runOnce()['processed'] ?? false) === false && $transport->calls === 1, 'No repeated delivery');
};
$tests['historical proof survives current release rollover but binds the rejected attempt release'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    // Pure historical-evidence inspection. This does not authorize a production
    // service context or transport for the synthetic test source environment.
    $f->db->exec("UPDATE aeat_submission_attempt SET ENVIRONMENT = 'production', RELEASE_ID = 'old-release-0001' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}");
    $f->context['submission_environment'] = 'production'; $f->context['release_id'] = 'new-release-0002';
    $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
    $proof = new AeatRejectedHeadProof();
    $inspect = static fn (): array => $proof->inspect($f->db, $head,
        $f->successorQueueId, $f->attemptUuid, $f->context, true);
    $first = $inspect();
    commonRecordAssert($first['release_id'] === 'old-release-0001', 'Proof carries the historical attempt release');
    $f->context['release_id'] = 'new-release-0003';
    $next = $inspect();
    commonRecordAssert($first === $next,
        'Current deployment release is independent from historical rejection identity');
    $f->db->exec("UPDATE aeat_submission_attempt SET RELEASE_ID = 'changed-release-0004' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}");
    $changed = $inspect();
    commonRecordAssert($first !== $changed && $changed['release_id'] === 'changed-release-0004',
        'Changing historical evidence changes the immutable proof');
    $f->db->exec("UPDATE aeat_submission_attempt SET RELEASE_ID = 'bad' WHERE FISCAL_QUEUE_ID = {$f->headQueueId}");
    uc030ReviewReject($inspect);
    commonRecordAssert(uc030ReviewCount($f->db) === 0, 'Evidence inspection never authorizes a receipt');
};

$passed = 0; $failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); ++$passed; echo "[PASS] $name\n"; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $name . ': ' . $error->getMessage() . "\n"; }
}
echo "UC030 reviewed continuation: $passed PASS / $failed FAIL\n";
echo "NO EXECUTAT: MySQL locks/concurrency, live HTTP/RBAC/HMAC, private evidence custody, real AEAT or hosting.\n";
exit($failed === 0 ? 0 : 1);
