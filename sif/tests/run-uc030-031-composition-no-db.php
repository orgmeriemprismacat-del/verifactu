<?php
declare(strict_types=1);

/** Real UC030/031 writers and shared scheduling, SQLite memory, synthetic AEAT only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (count($argv ?? []) !== 1) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc030-031-composition-no-db.php (no arguments)\n");
    exit(2);
}
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\{FiscalMapper, RecordFactory, RegistrationSnapshot, ResponseParser, SerialWorker, XmlCodec};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalQueueMetricsRepository,
    FiscalQueueRepository, FiscalQueueSchedulingHead, FiscalRecordRepository};
use Prisma\Sif\Service\{AeatRejectedHeadPolicy, AeatRejectedHeadReviewService,
    FiscalCorrectionCaseRuntime, PayloadIdempotencyValidator};
use Prisma\Sif\Tests\Support\AeatFixtures;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: PDO SQLite is required for the synthetic composition fixture.\n");
    exit(2);
}
require_once __DIR__ . '/Support/Uc030RejectedHeadFixture.php';

/** Settings affect this isolated test process only and are always restored. */
function u3031Environment(bool $reviewEnabled, callable $work): mixed
{
    $settings = ['SIF_ENV' => 'test', 'SIF_AEAT_MODE' => 'preproduction', 'SIF_AEAT_RELEASE_ID' => null,
        'SIF_UC030_HEAD_REVIEW_ENABLED' => $reviewEnabled ? '1' : '0',
        'SIF_UC030_HEAD_REVIEW_ROLES' => 'SYNTHETIC_STAFF'];
    $saved = [];
    foreach ($settings as $name => $value) { $saved[$name] = getenv($name); putenv($value === null ? $name : $name . '=' . $value); }
    try { return $work(); }
    finally { foreach ($saved as $name => $value) putenv($value === false ? $name : $name . '=' . $value); }
}

function u3031Policy(bool $enabled): AeatRejectedHeadPolicy
{
    return new AeatRejectedHeadPolicy(['enabled' => $enabled, 'review_roles' => ['SYNTHETIC_STAFF']]);
}

function u3031Snapshot(object $f): array
{
    return ['fiscal' => uc030FiscalSnapshot($f->db),
        'audit' => $f->db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC)];
}

function u3031Worker(object $f, Uc030AcceptedSyntheticTransport $transport, bool $enabled): SerialWorker
{
    return new SerialWorker($f->db, $transport, 3, 60, 3600, 'preproduction', null, u3031Policy($enabled), $f->context);
}

/** Auxiliary invoice uses the canonical record repository and global XML/hash chain. */
function u3031OtherInvoice(object $f): array
{
    $invoice = $f->db->query('SELECT * FROM factura ORDER BY UUID_FACTURA LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $invoice['UUID_FACTURA'] = '22222222-2222-4222-8222-222222222222';
    $invoice['NUM_VISIBLE'] = 'B2026/000002'; $invoice['ESTAT_AEAT'] = 'PENDING';
    $keys = array_keys($invoice);
    $f->db->prepare('INSERT INTO factura (' . implode(',', $keys) . ') VALUES ('
        . implode(',', array_fill(0, count($keys), '?')) . ')')->execute(array_values($invoice));
    $original = json_decode($f->db->query('SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1')
        ->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
    $snapshot = $original['fiscal_snapshot']; $snapshot['invoice']['number'] = $invoice['NUM_VISIBLE'];
    $mapped = (new FiscalMapper())->map($snapshot);
    $chain = $f->db->query('SELECT * FROM fiscal_chain_state WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    $previous = (new RegistrationSnapshot())->previous($f->db, $chain, true);
    $aeat = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'], $mapped['aeat_fields'],
        $previous, new DateTimeImmutable('2026-10-28T12:00:01+01:00'));
    $payload = ['uuid_factura' => $invoice['UUID_FACTURA'], 'num_visible' => $invoice['NUM_VISIBLE'],
        'record_type' => 'ALTA', 'type' => 'F1', 'fiscal_snapshot' => $snapshot,
        'fiscal_snapshot_sha256' => (new PayloadIdempotencyValidator())->calculateHash($snapshot), 'aeat' => $aeat];
    $result = (new TransactionRunner($f->db))->run(static fn (PDO $db): array =>
        (new FiscalRecordRepository(new HashCalculator()))->create($db, $invoice, 'ALTA',
            'TEST-UC030031-OTHER-INVOICE', $payload, false));
    $query = $f->db->prepare('SELECT ID FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ?');
    $query->execute([$result['queue_idempotency_key']]);
    $f->otherQueueId = (int) $query->fetchColumn();
    $f->otherFiscalOrder = $result['fiscal_order'];
    return $result;
}

function u3031Fixture(string $family, bool $interleaved = false, bool $review = true): object
{
    if ($family === '030') {
        $f = uc030RejectedHeadFixture('ANULACIO', $interleaved ? static fn ($f) => u3031OtherInvoice($f) : null);
        $f->evidenceAction = 'AEAT_REJECTED_HEAD_REVIEWED';
        $f->reviewCommand = uc030ReviewCommand($f);
        if ($review) $f->receipt = $f->review->handle($f->actor, $f->reviewCommand);
    } else {
        $f = commonRecordFixture('REJECTED');
        $f->db = new Uc030RejectedHeadDatabase($f->db);
        $f->core = FiscalCorrectionCaseRuntime::make($f->db, $f->config);
        $f->headQueueId = 1; $f->headFiscalOrder = 1;
        $f->context = ['source_environment' => 'test', 'submission_environment' => 'preproduction', 'release_id' => null];
        $f->policy = u3031Policy(true);
        $f->review = new AeatRejectedHeadReviewService(new TransactionRunner($f->db), $f->policy, $f->context);
        if ($interleaved) u3031OtherInvoice($f);
        $original = $f->db->query('SELECT * FROM factura WHERE UUID_FACTURA = ' . $f->db->quote($f->db->uuid))->fetch(PDO::FETCH_ASSOC);
        $head = $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 1')->fetch(PDO::FETCH_ASSOC);
        $f->proposal = $f->core->handle($f->actor, commonRecordRequest($f, 'SUBSANACIO'));
        commonRecordAssert($f->proposal['state'] === 'PROPOSED'
            && $f->proposal['proposal']['display']['mode'] === 'SIN_REGISTRO_PREVIO', 'Real UC031 proposal uses anchored rejection');
        $f->successorResult = commonRecordConfirm($f, $f->proposal);
        $f->successorQueueId = (int) $f->db->query('SELECT MAX(ID) FROM fiscal_queue')->fetchColumn();
        $f->successorFiscalOrder = $f->successorResult['result']['fiscal_order'];
        $f->evidenceAction = 'FISCAL_QUEUE_TERMINAL_RESOLVED';
        commonRecordAssert($original === $f->db->query('SELECT * FROM factura WHERE UUID_FACTURA = '
            . $f->db->quote($f->db->uuid))->fetch(PDO::FETCH_ASSOC)
            && $head === $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 1')->fetch(PDO::FETCH_ASSOC),
            'UC031 real writer preserves the issued invoice and rejected record');
    }
    $f->family = $family;
    return $f;
}

function u3031Metrics(object $f): array
{
    $before = u3031Snapshot($f); $f->db->executedSql = [];
    try { return (new FiscalQueueMetricsRepository())->snapshot($f->db); }
    finally {
        $queries = $f->db->executedSql;
        foreach ($queries as $sql) {
            commonRecordAssert(preg_match('/\b(?:FOR UPDATE|GET_LOCK|RELEASE_LOCK)\b|^\s*(?:UPDATE|INSERT|DELETE|ALTER|DROP|REPLACE)\b/i', $sql) !== 1,
                'Real metrics must neither lock nor write while verifying either certificate family');
        }
        commonRecordAssert($before === u3031Snapshot($f), 'Metrics preserve every functional row and all audit evidence');
    }
}

function u3031Selection(object $f, bool $enabled, ?int $expectedId, int $resolved = 1, int $unresolved = 0): array
{
    $before = u3031Snapshot($f);
    $metrics = u3031Metrics($f);
    commonRecordAssert($metrics['resolved_terminal'] === $resolved && $metrics['unresolved_dead_letter'] === $unresolved
        && $metrics['counts']['DEAD_LETTER'] === $resolved + $unresolved, 'Historical counters preserve both resolved and unresolved terminals');
    $scheduler = new FiscalQueueSchedulingHead(u3031Policy($enabled), $f->context);
    $queue = new FiscalQueueRepository(u3031Policy($enabled), $f->context);
    $head = $scheduler->next($f->db); $workerHead = $queue->headForWorker($f->db);
    commonRecordAssert(($metrics['head']['queue_id'] ?? null) === $expectedId
        && (isset($head['ID']) ? (int) $head['ID'] : null) === $expectedId
        && (isset($workerHead['ID']) ? (int) $workerHead['ID'] : null) === $expectedId,
        'Real metrics, shared selector and worker preflight expose the same FIFO head');
    $f->db->beginTransaction();
    try { $claimed = $queue->claimNext($f->db, 3); }
    finally { $f->db->rollBack(); }
    $claimable = $head !== null && in_array($head['STATUS'], ['PENDING', 'RETRY'], true) && (int) $head['IS_DUE'] === 1;
    commonRecordAssert((isset($claimed['ID']) ? (int) $claimed['ID'] : null) === ($claimable ? $expectedId : null),
        'Transactional claim obeys the same selection without jumping to a linked successor');
    commonRecordAssert($before === u3031Snapshot($f), 'Observation and rolled-back claim preserve all state');
    return $metrics;
}

function u3031Replay(object $f): void
{
    $before = u3031Snapshot($f);
    if ($f->family === '030') {
        $again = $f->review->handle($f->actor, $f->reviewCommand);
        commonRecordAssert($again['receipt_event_uuid'] === $f->receipt['receipt_event_uuid'] && $again['idempotency_reused'] === true,
            'UC030 replays the same human review receipt');
    } else {
        $again = commonRecordConfirm($f, $f->proposal);
        commonRecordAssert($again['result']['fiscal_order'] === $f->successorFiscalOrder
            && $again['result']['decision_event_uuid'] === $f->successorResult['result']['decision_event_uuid'],
            'UC031 common producer replays the same execution and atomic certificate');
    }
    commonRecordAssert($before === u3031Snapshot($f), 'Replay appends nothing and preserves both kinds of historical proof');
}

function u3031Blocked(object $f, bool $enabled): void
{
    $before = u3031Snapshot($f); $transport = new Uc030AcceptedSyntheticTransport();
    try {
        $result = u3031Worker($f, $transport, $enabled)->runOnce();
        commonRecordAssert(($result['processed'] ?? false) === false && ($result['reason'] ?? null) === 'HEAD_REQUIRES_REVIEW',
            'An unresolved terminal remains an explicit worker blocker');
    } catch (SifException $error) {
        commonRecordAssert($error->getCode() === 409, 'Corrupt or conflicting proof fails closed with a conflict');
    }
    commonRecordAssert($transport->calls === 0 && $before === u3031Snapshot($f), 'Refusal precedes transport and creates no replacement proof');
}

function u3031Unavailable(callable $work): void
{
    try { $work(); }
    catch (PDOException) { return; }
    catch (RuntimeException $error) {
        if ($error instanceof SifException) {
            commonRecordAssert($error->getCode() === 503, 'SQL failure cannot become a normal domain absence');
        } else commonRecordAssert(str_contains($error->getMessage(), 'query failed'), 'Only the injected query failure satisfies this test');
        return;
    }
    throw new RuntimeException('Infrastructure failure returned apparent scheduling success');
}

$cases = [];
foreach ([['030', true], ['031', false], ['031', true]] as [$family, $enabled]) {
    $cases['real producer ' . $family . ', replay, metrics and one delivery with UC030 ' . ($enabled ? 'ON' : 'OFF')] = static function () use ($family, $enabled): void {
        u3031Environment($enabled, static function () use ($family, $enabled): void {
            $f = u3031Fixture($family); u3031Replay($f);
            $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
            u3031Selection($f, $enabled, $f->successorQueueId);
            if ($enabled) {
                $discovery = $f->review->handle($f->actor, ['action' => 'discover']);
                commonRecordAssert($discovery['state'] === 'NO_REVIEWABLE_HEAD'
                    && $discovery['head_queue_id'] === $f->successorQueueId
                    && $discovery['queue_observation']['preflight_uses_effective_head'] === true
                    && $discovery['queue_observation']['scheduling_contract'] === FiscalQueueSchedulingHead::CONTRACT,
                    'Discovery and operational preflight share the same composed head contract');
            }
            $transport = new Uc030AcceptedSyntheticTransport(); $worker = u3031Worker($f, $transport, $enabled);
            $sent = $worker->runOnce();
            commonRecordAssert(($sent['processed'] ?? false) === true && ($sent['aeat_status'] ?? null) === 'ACCEPTED'
                && $transport->orders === [$f->successorFiscalOrder], 'The real processor sends the approved successor once');
            u3031Replay($f); u3031Selection($f, $enabled, null);
            commonRecordAssert(($worker->runOnce()['processed'] ?? false) === false && $transport->calls === 1
                && $head === $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC),
                'Successful continuation never resends or rewrites the original rejected job');
        });
    };
}
$cases['UC030 requires its enabled policy and explicit receipt while UC031 remains independently available'] = static function (): void {
    $f = u3031Fixture('030', false, false);
    u3031Environment(true, static function () use ($f): void { u3031Selection($f, true, $f->headQueueId, 0, 1); u3031Blocked($f, true); });
    $f->receipt = $f->review->handle($f->actor, $f->reviewCommand);
    u3031Environment(false, static function () use ($f): void { u3031Selection($f, false, $f->headQueueId, 0, 1); u3031Blocked($f, false); });
    u3031Environment(true, static function () use ($f): void { u3031Selection($f, true, $f->successorQueueId); });
};
foreach (['030', '031'] as $family) {
    $cases[$family . ' preserves an interleaved pending invoice before its linked successor'] = static function () use ($family): void {
        u3031Environment(true, static function () use ($family): void {
            $f = u3031Fixture($family, true);
            u3031Selection($f, true, $f->otherQueueId);
            $transport = new Uc030AcceptedSyntheticTransport(); $worker = u3031Worker($f, $transport, true);
            commonRecordAssert(($worker->runOnce()['processed'] ?? false) === true
                && $transport->orders === [$f->otherFiscalOrder], 'FIFO delivers the independent obligation first');
            commonRecordAssert($f->db->query('SELECT STATUS FROM fiscal_queue WHERE ID = ' . $f->successorQueueId)->fetchColumn() === 'PENDING',
                'Linked successor remains unclaimed until the earlier obligation finishes');
            $f->db->clock = '2026-10-28 12:10:00'; // Advance only the synthetic clock past the response wait.
            u3031Selection($f, true, $f->successorQueueId);
            commonRecordAssert(($worker->runOnce()['processed'] ?? false) === true
                && $transport->orders === [$f->otherFiscalOrder, $f->successorFiscalOrder], 'Successor follows the ordinary FIFO and flow wait');
        });
    };
    $cases[$family . ' preserves persistent HOLD in both real metrics and the worker'] = static function () use ($family): void {
        u3031Environment(true, static function () use ($family): void {
            $f = u3031Fixture($family);
            $f->db->exec("UPDATE aeat_worker_state SET NEXT_SEND_AT = '9999-12-31 23:59:59' WHERE ID = 1");
            $before = u3031Snapshot($f); $metrics = u3031Metrics($f);
            commonRecordAssert($metrics['flow_control_hold'] === true && $metrics['head']['queue_id'] === $f->successorQueueId,
                'Metrics distinguish an eligible FIFO head from permission to transmit');
            $transport = new Uc030AcceptedSyntheticTransport(); $result = u3031Worker($f, $transport, true)->runOnce();
            commonRecordAssert(($result['reason'] ?? null) === 'FLOW_CONTROL_HOLD_REQUIRES_REVIEW'
                && $transport->calls === 0 && $before === u3031Snapshot($f), 'Neither certificate clears HOLD or starts a new attempt');
        });
    };
    $cases[$family . ' missing or corrupt evidence cannot resolve a terminal or create replacement evidence'] = static function () use ($family): void {
        foreach (['missing', 'corrupt'] as $kind) {
            u3031Environment(true, static function () use ($family, $kind): void {
                $f = u3031Fixture($family);
                $query = $kind === 'missing' ? 'DELETE FROM sif_audit_event WHERE ACTION = ?'
                    : "UPDATE sif_audit_event SET CHANGESET_JSON = '{}' WHERE ACTION = ?";
                $f->db->prepare($query)->execute([$f->evidenceAction]);
                try {
                    $metrics = u3031Metrics($f);
                    commonRecordAssert($metrics['head']['queue_id'] === $f->headQueueId && $metrics['resolved_terminal'] === 0
                        && $metrics['unresolved_dead_letter'] === 1, 'Invalid proof is never projected as resolved');
                } catch (SifException $error) { commonRecordAssert($error->getCode() === 409, 'Malformed UC030 receipt is an explicit conflict'); }
                u3031Blocked($f, true);
            });
        }
    };
    foreach (['prepare_false', 'execute_false', 'reader_exception'] as $failure) {
        $cases[$family . ' ' . $failure . ' is unavailable across metrics, selection, claim and worker'] = static function () use ($family, $failure): void {
            u3031Environment(true, static function () use ($family, $failure): void {
                $f = u3031Fixture($family); $before = u3031Snapshot($f);
                if ($failure === 'prepare_false') $f->db->falsePrepareContaining = 'SELECT DISTINCT ACTION FROM sif_audit_event';
                elseif ($failure === 'execute_false') $f->db->falseExecuteContaining = 'SELECT DISTINCT ACTION FROM sif_audit_event';
                else $f->db->failPrepareContaining = 'SELECT * FROM sif_audit_event';
                $transport = new Uc030AcceptedSyntheticTransport();
                try {
                    u3031Unavailable(static fn () => u3031Metrics($f));
                    u3031Unavailable(static fn () => (new FiscalQueueSchedulingHead(u3031Policy(true), $f->context))->next($f->db));
                    u3031Unavailable(static fn () => (new TransactionRunner($f->db))->run(static fn (PDO $db) =>
                        (new FiscalQueueRepository(u3031Policy(true), $f->context))->claimNext($db, 3)));
                    u3031Unavailable(static fn () => u3031Worker($f, $transport, true)->runOnce());
                } finally {
                    $f->db->falsePrepareContaining = null; $f->db->falseExecuteContaining = null; $f->db->failPrepareContaining = null;
                }
                commonRecordAssert($transport->calls === 0 && !$f->db->inTransaction() && $before === u3031Snapshot($f),
                    'Storage failure never becomes absent evidence, a claim, a silent skip or transport');
            });
        };
    }
}
$cases['conflicting evidence families fail closed when enabled; OFF still preserves the valid UC031 contract'] = static function (): void {
    $f = u3031Fixture('031');
    $event = $f->db->query("SELECT * FROM sif_audit_event WHERE ACTION = 'FISCAL_QUEUE_TERMINAL_RESOLVED'")->fetch(PDO::FETCH_ASSOC);
    unset($event['ID']); $event['UUID_EVENT'] = '33000000-0000-4000-8000-000000000001';
    $event['ACTION'] = 'AEAT_REJECTED_HEAD_REVIEWED'; $event['CHANGESET_JSON'] = '{}';
    $keys = array_keys($event);
    $f->db->prepare('INSERT INTO sif_audit_event (' . implode(',', $keys) . ') VALUES ('
        . implode(',', array_fill(0, count($keys), '?')) . ')')->execute(array_values($event));
    u3031Environment(true, static function () use ($f): void {
        $conflict = false;
        try { u3031Metrics($f); } catch (SifException $error) { $conflict = $error->getCode() === 409; }
        commonRecordAssert($conflict, 'Two families cannot silently choose one authorization');
        u3031Blocked($f, true);
    });
    u3031Environment(false, static function () use ($f): void { u3031Selection($f, false, $f->successorQueueId); });
};
$cases['real UC031 rejected correction can continue through UC075 cancellation with both certificate families in one FIFO'] = static function (): void {
    u3031Environment(true, static function (): void {
        $f = commonRecordFixture('REJECTED');
        $subsanationProposal = $f->core->handle($f->actor, commonRecordRequest($f, 'SUBSANACIO'));
        $subsanation = commonRecordConfirm($f, $subsanationProposal);
        commonRecordAssert($subsanation['state'] === 'COMPLETED', 'Real UC031 common writer commits its correction and certificate');
        $record = $f->db->query('SELECT * FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        commonRecordAssert($record['TIPUS_REGISTRE'] === 'SUBSANACIO', 'The producer created a real SUBSANACIO predecessor');
        // Canonical UC031 fixture anchors a synthetic rejection; this does not
        // claim execution of an external transport or an incident journal.
        $terminal = $f->db->setTerminal((int) $record['ID'], 'REJECTED');
        $f->db = new Uc030RejectedHeadDatabase($f->db);
        $f->core = FiscalCorrectionCaseRuntime::make($f->db, $f->config);
        $f->context = ['source_environment' => 'test', 'submission_environment' => 'preproduction', 'release_id' => null];
        $f->policy = u3031Policy(true);
        $f->review = new AeatRejectedHeadReviewService(new TransactionRunner($f->db), $f->policy, $f->context);
        $f->actor['request_id'] = '10000000-0000-4000-8000-000000000040';
        $request = commonRecordRequest($f, 'ANULACIO');
        $request['operation_request_id'] = '20000000-0000-4000-8000-000000000040';
        $cancellationProposal = $f->core->handle($f->actor, $request);
        commonRecordAssert($cancellationProposal['state'] === 'PROPOSED'
            && $cancellationProposal['proposal']['display']['mode'] === 'RECHAZO_PREVIO', 'Existing UC074/075 policy approves cancellation after the rejected subsanation');
        $f->successorResult = commonRecordConfirm($f, $cancellationProposal);
        $f->headQueueId = $terminal['queue_id']; $f->headFiscalOrder = (int) $record['FISCAL_ORDER'];
        $f->successorQueueId = (int) $f->db->query('SELECT MAX(ID) FROM fiscal_queue')->fetchColumn();
        $f->successorFiscalOrder = $f->successorResult['result']['fiscal_order'];
        $f->attemptUuid = $terminal['attempt_uuid']; $f->family = '030';
        $f->previewRequest = ['action' => 'preview', 'head_queue_id' => $f->headQueueId,
            'successor_queue_id' => $f->successorQueueId, 'attempt_uuid' => $f->attemptUuid];
        u3031Selection($f, true, $f->headQueueId, 1, 1);
        $beforeDiscovery = u3031Snapshot($f);
        $discovery = $f->review->handle($f->actor, ['action' => 'discover']);
        commonRecordAssert($discovery['state'] === 'READY_FOR_REVIEW'
            && $discovery['head_queue_id'] === $f->headQueueId
            && $discovery['review']['predecessor']['record_type'] === 'SUBSANACIO'
            && $beforeDiscovery === u3031Snapshot($f), 'Discovery derives the existing SUBSANACIO rejection without changing it');
        $f->reviewCommand = uc030ReviewCommand($f, $discovery);
        $f->receipt = $f->review->handle($f->actor, $f->reviewCommand);
        u3031Replay($f); u3031Selection($f, true, $f->successorQueueId, 2, 0);
        $historicalRecords = $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER < '
            . $f->successorFiscalOrder . ' ORDER BY FISCAL_ORDER')->fetchAll(PDO::FETCH_ASSOC);
        $historicalQueues = $f->db->query('SELECT * FROM fiscal_queue WHERE ID < ' . $f->successorQueueId . ' ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        $historicalAttempts = $f->db->query('SELECT * FROM aeat_submission_attempt ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        $transport = new Uc030AcceptedSyntheticTransport(); $worker = u3031Worker($f, $transport, true);
        $sent = $worker->runOnce();
        commonRecordAssert(($sent['processed'] ?? false) === true && ($sent['aeat_status'] ?? null) === 'ACCEPTED'
            && $transport->orders === [$f->successorFiscalOrder], 'The common worker skips both independently verified historical terminals and delivers ANULACIO once');
        $beforeReplay = u3031Snapshot($f);
        $status = $f->review->handle($f->actor, ['action' => 'status', 'head_queue_id' => $f->headQueueId,
            'command_id' => $f->reviewCommand['command_id']]);
        u3031Replay($f);
        $oldProducerReplay = commonRecordConfirm($f, $subsanationProposal);
        $cancellationReplay = commonRecordConfirm($f, $cancellationProposal);
        commonRecordAssert($status['receipt_event_uuid'] === $f->receipt['receipt_event_uuid']
            && $oldProducerReplay['result']['decision_event_uuid'] === $subsanation['result']['decision_event_uuid']
            && $cancellationReplay['result']['fiscal_order'] === $f->successorFiscalOrder
            && $beforeReplay === u3031Snapshot($f), 'Both real producers, receipt status and review replay recover their original result without a second append');
        u3031Selection($f, true, null, 2, 0);
        commonRecordAssert(($worker->runOnce()['processed'] ?? false) === false && $transport->calls === 1
            && $historicalRecords === $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER < '
                . $f->successorFiscalOrder . ' ORDER BY FISCAL_ORDER')->fetchAll(PDO::FETCH_ASSOC)
            && $historicalQueues === $f->db->query('SELECT * FROM fiscal_queue WHERE ID < ' . $f->successorQueueId . ' ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),
            'Both rejected records and queue projections survive successful continuation unchanged');
        $attempts = $f->db->query('SELECT * FROM aeat_submission_attempt ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        commonRecordAssert(count($attempts) === count($historicalAttempts) + 1
            && array_slice($attempts, 0, count($historicalAttempts)) === $historicalAttempts,
            'One accepted successor attempt is appended to the unchanged anchored rejection history');
    });
};

$passed = 0; $failed = 0;
foreach ($cases as $name => $work) {
    try { $work(); ++$passed; echo '[PASS] ' . $name . "\n"; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $name . ': ' . $error::class . ': ' . $error->getMessage() . "\n"; }
}
echo "UC030/UC031 composition: $passed PASS / $failed FAIL\n";
echo "NO EXECUTAT: MySQL locks/concurrency, external HMAC/HTTP/session, private evidence custody, real AEAT or hosting.\n";
exit($failed === 0 ? 0 : 1);
