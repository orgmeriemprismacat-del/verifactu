<?php
declare(strict_types=1);

/** UC030 read-only discovery contract: SQLite memory and synthetic transport only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (count($argv ?? []) !== 1) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc030-discovery-no-db.php (no arguments)\n");
    exit(2);
}
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\SerialWorker;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\AeatSubmissionAttemptRepository;
use Prisma\Sif\Service\{AeatRejectedHeadPolicy, AeatRejectedHeadReviewService};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: PDO SQLite is required for the synthetic in-memory fixture.\n");
    exit(2);
}
require_once __DIR__ . '/Support/Uc030RejectedHeadFixture.php';

function uc030DiscoverySnapshot(object $f): array
{
    return ['fiscal' => uc030FiscalSnapshot($f->db),
        'audit' => $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC)];
}

function uc030DiscoveryReadOnly(object $f, callable $work): mixed
{
    $before = uc030DiscoverySnapshot($f);
    $f->db->executedSql = [];
    try { return $work(); }
    finally {
        $queries = $f->db->executedSql;
        foreach ($queries as $query) {
            commonRecordAssert(preg_match('/^\s*SELECT\b/i', $query) === 1,
                'Discovery may only read functional state, including error and absence paths');
        }
        commonRecordAssert($before === uc030DiscoverySnapshot($f),
            'Discovery changes no invoice, record, queue, control, chain, attempt, flow or audit row');
    }
}

function uc030Discover(object $f): array
{
    return uc030DiscoveryReadOnly($f, static fn (): array => $f->review->handle($f->actor, ['action' => 'discover']));
}

function uc030DiscoveryReject(callable $work, int $expected = 409): void
{
    try { $work(); }
    catch (SifException $error) {
        commonRecordAssert($error->getCode() === $expected,
            'Expected ' . $expected . ', got ' . $error->getCode() . ': ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected discovery rejection');
}

function uc030DiscoveryUnavailable(callable $work): void
{
    try { $work(); }
    catch (SifException $error) {
        commonRecordAssert($error->getCode() === 503, 'SQL failure must remain unavailable');
        return;
    }
    catch (RuntimeException $error) {
        commonRecordAssert(str_contains($error->getMessage(), 'query failed'), 'Only a database failure may satisfy the infrastructure expectation');
        return;
    }
    throw new RuntimeException('SQL failure was converted to an absent reviewable head');
}

function uc030DiscoveryNoHead(array $result, string $reason, ?int $headId, ?string $headStatus): void
{
    commonRecordAssert(($result['ok'] ?? null) === true && ($result['state'] ?? null) === 'NO_REVIEWABLE_HEAD'
        && ($result['reason_code'] ?? null) === $reason
        && array_key_exists('head_queue_id', $result) && $result['head_queue_id'] === $headId
        && array_key_exists('head_status', $result) && $result['head_status'] === $headStatus
        && is_array($result['queue_observation'] ?? null), 'Typed absence is explicit: ' . $reason);
    foreach (['proof_fingerprint', 'receipt_event_uuid', 'successor_queue_id', 'attempt_uuid'] as $key) {
        commonRecordAssert(!isset($result[$key]), 'Absence supplies no confirmation identity: ' . $key);
    }
}

function uc030DiscoveryExtraQueue(object $f, string $key, array $payload): void
{
    $f->db->prepare('INSERT INTO fiscal_queue (UUID_FACTURA, IDEMPOTENCY_KEY, PAYLOAD_JSON, STATUS, ATTEMPTS)
        VALUES (?, ?, ?, ?, 0)')->execute([$f->db->uuid, $key,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'PENDING']);
}

$tests = [];
foreach (['ALTA', 'ANULACIO'] as $type) {
    $tests['discovery derives all identities and the exact explicit preview for rejected ' . $type] = static function () use ($type): void {
        $f = uc030RejectedHeadFixture($type);
        $discovered = uc030Discover($f);
        $preview = $f->review->handle($f->actor, $f->previewRequest);
        commonRecordAssert($discovered === $preview && $discovered['state'] === 'READY_FOR_REVIEW'
            && $discovered['head_queue_id'] === $f->headQueueId
            && $discovered['successor_queue_id'] === $f->successorQueueId
            && $discovered['attempt_uuid'] === $f->attemptUuid, 'Caller provides no database identity or evidence');
        commonRecordAssert(!isset($discovered['receipt_event_uuid']) && !isset($discovered['command_id']),
            'Discovery cannot confirm or generate a durable review command');
    };
}
$tests['default-deny discovery rejects before any database query'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    foreach ([[], ['enabled' => false, 'review_roles' => ['SYNTHETIC_STAFF']]] as $config) {
        $service = new AeatRejectedHeadReviewService(new TransactionRunner($f->db), new AeatRejectedHeadPolicy($config), $f->context);
        $f->db->executedSql = [];
        uc030DiscoveryReject(static fn () => $service->handle($f->actor, ['action' => 'discover']), 403);
        commonRecordAssert($f->db->executedSql === [], 'Default deny precedes every database read or write');
    }
};
$tests['discovery uses the same authenticated reviewer ACL before querying'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    foreach ([[array_replace($f->actor, ['actor_id' => '']), 401],
        [array_replace($f->actor, ['roles' => ['OTHER']]), 403]] as [$actor, $code]) {
        $f->db->executedSql = [];
        uc030DiscoveryReject(static fn () => $f->review->handle($actor, ['action' => 'discover']), $code);
        commonRecordAssert($f->db->executedSql === [], 'No identity discovery before authentication and role authorization');
    }
};
$tests['discovery and action-mismatched inputs obey the same strict API normalizer'] = static function (): void {
    commonRecordAssert(AeatRejectedHeadReviewService::normalize(['action' => 'discover']) === ['action' => 'discover'],
        'The complete discovery request is just its action');
    $f = uc030RejectedHeadFixture();
    foreach ([['action' => 'discover', 'head_queue_id' => $f->headQueueId],
        ['action' => 'discover', 'successor_queue_id' => $f->successorQueueId],
        ['action' => 'discover', 'attempt_uuid' => $f->attemptUuid],
        ['action' => 'discover', 'confirmed' => true],
        ['action' => 'discover', 'command_id' => '30000000-0000-4000-8000-000000000030'],
        ['action' => 'discover', 'actor_id' => 'forged'], ['action' => 'discover', 'roles' => ['ADMIN']],
        ['action' => 'preview'], ['action' => 'confirm'], ['action' => 'status'],
        ['action' => 'DISCOVER'], []] as $invalid) {
        uc030DiscoveryReject(static fn () => AeatRejectedHeadReviewService::normalize($invalid), 422);
        $f->db->executedSql = [];
        uc030DiscoveryReject(static fn () => $f->review->handle($f->actor, $invalid), 422);
        commonRecordAssert($f->db->executedSql === [], 'Mismatched action fields are rejected before any SQL');
    }
};
$tests['empty effective FIFO returns an explicit read-only absence'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $f->db->exec("UPDATE fiscal_queue SET STATUS = 'SENT'");
    uc030DiscoveryNoHead(uc030Discover($f), 'EMPTY', null, null);
};
$tests['a nonterminal effective head cannot be replaced by a later candidate'] = static function (): void {
    foreach (['PENDING', 'REVIEW', 'PROCESSING', 'RETRY'] as $state) {
        $f = uc030RejectedHeadFixture();
        $f->db->prepare('UPDATE fiscal_queue SET STATUS = ? WHERE ID = ?')->execute([$state, $f->headQueueId]);
        uc030DiscoveryNoHead(uc030Discover($f), 'HEAD_NOT_TERMINAL', $f->headQueueId, $state);
    }
};
$tests['missing untouched approved successor is explicit and never auto-creates a replacement'] = static function (): void {
    foreach (['missing', 'already_attempted', 'nonpending', 'different_predecessor'] as $kind) {
        $f = uc030RejectedHeadFixture();
        if ($kind === 'missing') $f->db->exec('DELETE FROM fiscal_queue WHERE ID = ' . $f->successorQueueId);
        elseif ($kind === 'already_attempted') $f->db->exec('UPDATE fiscal_queue SET ATTEMPTS = 1 WHERE ID = ' . $f->successorQueueId);
        elseif ($kind === 'nonpending') $f->db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = " . $f->successorQueueId);
        else {
            $payload = json_decode($f->db->query('SELECT PAYLOAD_JSON FROM fiscal_queue WHERE ID = ' . $f->successorQueueId)
                ->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
            $payload['previous_record']['id'] = 1;
            $f->db->prepare('UPDATE fiscal_queue SET PAYLOAD_JSON = ? WHERE ID = ?')
                ->execute([json_encode($payload, JSON_THROW_ON_ERROR), $f->successorQueueId]);
        }
        uc030DiscoveryNoHead(uc030Discover($f), 'NO_APPROVED_SUCCESSOR', $f->headQueueId, 'DEAD_LETTER');
    }
};
$tests['two plausible successors for the same rejected predecessor are refused as ambiguous'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $payload = json_decode($f->db->query('SELECT PAYLOAD_JSON FROM fiscal_queue WHERE ID = ' . $f->successorQueueId)
        ->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
    // Deliberate corrupt duplicate reference, not a second legitimate fiscal approval.
    uc030DiscoveryExtraQueue($f, 'UC030-DISCOVERY-AMBIGUOUS', $payload);
    uc030DiscoveryReject(static fn () => uc030Discover($f));
};
$tests['more than fifty same-invoice pending candidates cannot be silently truncated'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $payload = json_decode($f->db->query('SELECT PAYLOAD_JSON FROM fiscal_queue WHERE ID = ' . $f->successorQueueId)
        ->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
    $payload['record_type'] = 'SUBSANACIO'; // Readable unrelated rows still consume the bounded candidate scan.
    for ($index = 0; $index < 50; ++$index) uc030DiscoveryExtraQueue($f, 'UC030-DISCOVERY-LIMIT-' . $index, $payload);
    uc030DiscoveryReject(static fn () => uc030Discover($f));
};
foreach (['malformed_payload', 'changed_record_hash', 'missing_approval'] as $kind) {
    $tests['matching candidate with ' . $kind . ' fails closed instead of appearing absent'] = static function () use ($kind): void {
        $f = uc030RejectedHeadFixture();
        if ($kind === 'malformed_payload') {
            $f->db->prepare('UPDATE fiscal_queue SET PAYLOAD_JSON = ? WHERE ID = ?')->execute(['{broken', $f->successorQueueId]);
        } elseif ($kind === 'changed_record_hash') {
            $f->db->prepare('UPDATE factura_registres SET HASH_FACT = ? WHERE FISCAL_ORDER = ?')
                ->execute([str_repeat('0', 64), $f->successorFiscalOrder]);
        } else {
            $f->db->exec("DELETE FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
                AND UUID_EVENT = (SELECT CAUSATION_ID FROM sif_audit_event WHERE ACTION = 'FISCAL_RECORD_EXECUTED'
                AND RESOURCE_ID = '" . $f->successorFiscalOrder . "')");
        }
        uc030DiscoveryReject(static fn () => uc030Discover($f));
    };
}
$tests['missing or unresolved latest attempt cannot fall back to an older rejection'] = static function (): void {
    foreach (['missing', 'newer_unresolved'] as $kind) {
        $f = uc030RejectedHeadFixture();
        if ($kind === 'missing') $f->db->exec('DELETE FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = ' . $f->headQueueId);
        else {
            $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
            $head['ATTEMPTS'] = 2;
            (new AeatSubmissionAttemptRepository('preproduction'))->begin($f->db, $head,
                json_decode($head['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR));
            $f->db->exec('UPDATE fiscal_queue SET ATTEMPTS = 2 WHERE ID = ' . $f->headQueueId);
        }
        uc030DiscoveryReject(static fn () => uc030Discover($f));
    }
};
$tests['tied latest attempt numbers cannot choose an arbitrary attempt UUID'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $row = $f->db->query('SELECT * FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = '
        . $f->headQueueId . ' ORDER BY ID LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    unset($row['ID']);
    $row['UUID_ATTEMPT'] = '40000000-0000-4000-8000-000000000030';
    $row['FACTURA_REGISTRE_ID'] = (int) $f->db->query('SELECT ID FROM factura_registres WHERE FISCAL_ORDER = '
        . $f->successorFiscalOrder)->fetchColumn(); // Per-record uniqueness must not mask the queue-level tie.
    $f->db->prepare('INSERT INTO aeat_submission_attempt (' . implode(',', array_keys($row))
        . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    uc030DiscoveryReject(static fn () => uc030Discover($f));
};

$queryFailures = [
    'effective head' => "FROM fiscal_queue WHERE STATUS <> 'SENT'",
    'latest attempt' => 'ORDER BY ATTEMPT_NO DESC, ID DESC',
    'candidate queues' => 'WHERE UUID_FACTURA = ? AND ID > ?',
];
foreach ($queryFailures as $label => $needle) {
    foreach (['prepare', 'execute'] as $operation) {
        $tests[$label . ' ' . $operation . '=false remains an infrastructure failure'] = static function () use ($needle, $operation): void {
            $f = uc030RejectedHeadFixture();
            if ($operation === 'prepare') $f->db->falsePrepareContaining = $needle;
            else $f->db->falseExecuteContaining = $needle;
            try { uc030DiscoveryUnavailable(static fn () => uc030Discover($f)); }
            finally { $f->db->falsePrepareContaining = null; $f->db->falseExecuteContaining = null; }
        };
    }
}
$tests['discovery IDs support explicit confirmation, status and one canonical worker delivery'] = static function (): void {
    $f = uc030RejectedHeadFixture();
    $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
    $record = $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = ' . $f->headFiscalOrder)->fetch(PDO::FETCH_ASSOC);
    $discovered = uc030Discover($f);
    $command = ['action' => 'confirm', 'head_queue_id' => $discovered['head_queue_id'],
        'successor_queue_id' => $discovered['successor_queue_id'], 'attempt_uuid' => $discovered['attempt_uuid'],
        'command_id' => '30000000-0000-4000-8000-000000000030',
        'expected_fingerprint' => $discovered['proof_fingerprint'], 'confirmed' => true,
        'reason' => 'Synthetic explicit human review after automatic identity discovery.'];
    $receipt = $f->review->handle($f->actor, $command);
    commonRecordAssert($receipt['state'] === 'REVIEWED_FOR_CONTINUATION', 'Only explicit confirm appends the receipt');
    uc030DiscoveryNoHead(uc030Discover($f), 'HEAD_NOT_TERMINAL', $f->successorQueueId, 'PENDING');
    $transport = new Uc030AcceptedSyntheticTransport();
    $worker = new SerialWorker($f->db, $transport, 3, 60, 3600, 'preproduction', null, $f->policy, $f->context);
    $sent = $worker->runOnce();
    commonRecordAssert(($sent['processed'] ?? false) === true && ($sent['aeat_status'] ?? null) === 'ACCEPTED'
        && $transport->calls === 1 && $transport->orders === [$f->successorFiscalOrder], 'Exactly the discovered successor is delivered');
    $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $discovered['head_queue_id'],
        'command_id' => $command['command_id']]);
    commonRecordAssert($status['receipt_event_uuid'] === $receipt['receipt_event_uuid'], 'Receipt remains recoverable after delivery');
    uc030DiscoveryNoHead(uc030Discover($f), 'EMPTY', null, null);
    commonRecordAssert(($worker->runOnce()['processed'] ?? false) === false && $transport->calls === 1,
        'Rediscovery cannot cause a second delivery');
    commonRecordAssert($head === $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC)
        && $record === $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = ' . $f->headFiscalOrder)->fetch(PDO::FETCH_ASSOC)
        && (int) $f->db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'AEAT_REJECTED_HEAD_REVIEWED'")->fetchColumn() === 1,
        'Original rejection remains unchanged and one human receipt authorizes the single continuation');
};

$passed = 0; $failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); ++$passed; echo '[PASS] ' . $name . "\n"; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $name . ': ' . $error->getMessage() . "\n"; }
}
echo "UC030 discovery: $passed PASS / $failed FAIL\n";
echo "NO EXECUTAT: MySQL locks/concurrency, deployed HTTP nonce/routing, Intranet session, private evidence custody, real AEAT or hosting.\n";
exit($failed === 0 ? 0 : 1);
