<?php

declare(strict_types=1);

// The existing 24 verifier checks run first; no SQL server is contacted.
require __DIR__ . '/run-uc047-postcommit-no-db.php';

use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Service\LegacySummaryRecoveryService;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;

$recovery = new LegacySummaryRecoveryService($proj);
$journal = new LegacySummaryProjectionJournal();
$sif = new Uc047JournalPdo();
$web = new SummaryDb([11 => insc(), 12 => insc()]);
$first = $recovery->project($sif, $web, $rel, $uuid, 'A2026/7', 'PAID');
$key = $first['projection_key'];
check($first['status'] === 'VERIFIED' && count($first['relations']) === 2, 'Two durable relation outcomes');
check(array_column($first['relations'], 'result') === ['UPDATED', 'UPDATED'], 'First outcomes are material updates');
check(count($sif->projections) === 1 && count($sif->items) === 2 && count($sif->events) === 2, 'Request, items and append-only events');
echo "[PASS] durable request and per-relation success\n";
$replay = $recovery->recover($sif, $web, $key);
check(array_column($replay['relations'], 'result') === ['ALREADY_SYNCED', 'ALREADY_SYNCED'], 'Recovery revalidates existing rows');
check(count($sif->events) === 4 && $sif->projections[$key]['ATTEMPTS'] === 2, 'Replay appends history, not request');
echo "[PASS] recovery reuses the request and rechecks WEB\n";

$failureSif = new Uc047JournalPdo();
$failureWeb = new SummaryDb([11 => insc()]);
conflict(fn () => $recovery->project($failureSif, $failureWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'missing relation leaves durable review');
check($failureSif->projections[$key]['STATUS'] === 'REVIEW_REQUIRED', 'Review checkpoint persisted');
check(array_column($failureSif->items, 'RESULT') === ['REVIEW_REQUIRED', 'REVIEW_REQUIRED'], 'No partial success after WEB rollback');
check($failureWeb->inscriptions[11]['OBSERVACIONS'] === 'Earlier note', 'No partial WEB commit');
$eventCount = count($failureSif->events);
conflict(fn () => $recovery->recover($failureSif, $failureWeb, $key), 'review does not reopen automatically');
check(count($failureSif->events) === $eventCount, 'Blocked retry does not forge new attempts');
conflict(fn () => $recovery->reopen($failureSif, $key, '', 'ROW_REPAIRED'), 'reopen requires actor', 422);
$failureWeb->inscriptions[12] = insc();
$recovery->reopen($failureSif, $key, 'qa-operator', 'ROW_REPAIRED');
check(end($failureSif->events)['action'] === 'REOPEN', 'Explicit reopening is journaled');
$recovery->recover($failureSif, $failureWeb, $key);
check($failureSif->projections[$key]['STATUS'] === 'VERIFIED', 'Repair resumes original summary only');
echo "[PASS] reviewed reopen preserves conflict history and resumes\n";
conflict(fn () => $recovery->reopen($failureSif, $key, 'qa', 'ALREADY_OK'), 'verified projection cannot be reopened');

$retrySif = new Uc047JournalPdo(); $retryWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$retryWeb->failReadId = 12;
conflict(fn () => $recovery->project($retrySif, $retryWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'transient failure checkpoints retry', 503);
check($retrySif->projections[$key]['STATUS'] === 'RETRY', 'Transient checkpoint status');
$retryWeb->failReadId = null;
$recovery->recover($retrySif, $retryWeb, $key);
check($retrySif->projections[$key]['STATUS'] === 'VERIFIED', 'Technical retry succeeds');
echo "[PASS] automatic technical recovery retains original identity\n";

$ackSif = new Uc047JournalPdo(); $ackWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$ackSif->failCommitAt = 3;
conflict(fn () => $recovery->project($ackSif, $ackWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'lost checkpoint after WEB commit is recoverable', 503);
check($ackSif->projections[$key]['STATUS'] === 'PENDING', 'Immutable request survives missing acknowledgement');
check(str_contains($ackWeb->inscriptions[11]['OBSERVACIONS'], $uuid), 'WEB really committed in the double');
$ackSif->failCommitAt = null;
$ack = $recovery->recover($ackSif, $ackWeb, $key);
check(array_column($ack['relations'], 'result') === ['ALREADY_SYNCED', 'ALREADY_SYNCED'], 'Recovery never appends a duplicate marker');
echo "[PASS] WEB commit without SIF acknowledgement replays safely\n";

$downSif = new Uc047JournalPdo(); $downWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$downSif->failQuery = 'INSERT INTO sif_legacy_summary_projection ';
conflict(fn () => $recovery->project($downSif, $downWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'journal unavailable blocks WEB', 503);
check($downWeb->locks === [], 'No WEB access before durable request');
$downSif->failQuery = null; $downSif->failCommitAt = $downSif->commits + 1;
conflict(fn () => $recovery->project($downSif, $downWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'failed request commit blocks WEB', 503);
check($downWeb->locks === [] && $downSif->projections === [], 'No projected uncommitted request');

$staleSif = new Uc047JournalPdo(); $staleWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$staleSif->invoice['ESTAT_COBRAMENT'] = 'PARTIALLY_PAID';
conflict(fn () => $recovery->project($staleSif, $staleWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'unknown SIF state goes to review');
check($staleWeb->locks === [] && current($staleSif->projections)['STATUS'] === 'REVIEW_REQUIRED', 'No invalid SIF state WEB write');
$foreignSif = new Uc047JournalPdo(); $foreignSif->sources = [];
conflict(fn () => $recovery->project($foreignSif, $staleWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'foreign SIF relation blocked');
check($staleWeb->locks === [], 'No write for foreign invoice source');

$busy = new Uc047JournalPdo(); $busy->busy = true;
conflict(fn () => $recovery->project($busy, $staleWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'concurrent session lock is retryable', 503);
check($busy->projections === [] && $staleWeb->locks === [], 'No side effects while another projector owns lock');
$active = new Uc047JournalPdo(); $active->active = true;
conflict(fn () => $recovery->project($active, $staleWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'recovery cannot join SIF transaction');
conflict(fn () => $recovery->project($sif, $sif, $rel, $uuid, 'A2026/7', 'PAID'), 'one PDO cannot represent both systems');

$corrupt = new Uc047JournalPdo(); $corrupt->projections = $sif->projections;
$corrupt->projections[$key]['PAYLOAD_JSON'] = str_replace('A2026/7', 'A2026/8', $corrupt->projections[$key]['PAYLOAD_JSON']);
conflict(fn () => $recovery->recover($corrupt, $staleWeb, $key), 'tampered recovery payload blocked');
$ordered = $journal->load($sif, $key)['payload'];
check($journal->key(array_reverse($ordered, true)) === $key, 'MySQL JSON object-key reordering must preserve hash');
$reverse = $recovery->project($sif, $web, array_reverse($rel), $uuid, 'A2026/7', 'PAID');
check($reverse['projection_key'] === $key, 'Relation ordering is canonical');
echo "[PASS] canonical identity survives JSON normalization and relation order\n";

$sif->invoice['ESTAT_COBRAMENT'] = 'PARTIALLY_PAID';
conflict(fn () => $recovery->project($sif, $web, $rel, $uuid, 'A2026/7', 'PARTIALLY_PAID'), 'unrecognized state label remains explicit review');
check(count($sif->projections) === 2, 'State attempt has its own immutable request; no rewrite of prior checkpoint');
$checkpointDown = new Uc047JournalPdo();
$checkpointWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$checkpointDown->failQuery = 'UPDATE sif_legacy_summary_projection_item';
conflict(fn () => $recovery->project($checkpointDown, $checkpointWeb, $rel, $uuid, 'A2026/7', 'PAID'),
    'item checkpoint failure preserves pending request', 503);
check($checkpointDown->projections[$key]['STATUS'] === 'PENDING', 'No false VERIFIED batch after item failure');
check(array_column($checkpointDown->items, 'RESULT') === ['PENDING', 'PENDING'], 'No partial checkpoint transaction');
$checkpointDown->failQuery = null;
$recovery->recover($checkpointDown, $checkpointWeb, $key);
check($checkpointDown->projections[$key]['STATUS'] === 'VERIFIED', 'Recover acknowledgement after checkpoint outage');

$revalidate = new Uc047JournalPdo(); $revalidateWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$recovery->project($revalidate, $revalidateWeb, $rel, $uuid, 'A2026/7', 'PAID');
unset($revalidateWeb->inscriptions[12]);
conflict(fn () => $recovery->recover($revalidate, $revalidateWeb, $key),
    'previously VERIFIED checkpoint never bypasses fresh WEB validation');
check($revalidate->projections[$key]['STATUS'] === 'REVIEW_REQUIRED', 'Fresh divergence is journaled');

$noteOnly = new SummaryDb([11 => insc()]);
$noteOnly->inscriptions[11]['OBSERVACIONS'] .= "\nSIF A2026/7 PAID " . $uuid;
$changedGroup = $proj->sync($noteOnly, [$rel[0]], $uuid, 'A2026/7', 'PAID');
check($changedGroup[0]['result'] === 'UPDATED', 'Existing note with missing group is an update, not an idempotent no-op');
echo "[PASS] typed outcome includes structured group changes\n";
$inspectionBefore = [$failureSif->projections, $failureSif->items, $failureSif->events, $failureSif->commits];
$inspection = $journal->inspect($failureSif, $key);
check(count($inspection['relations']) === 2 && count($inspection['recent_events']) > 0, 'Inspection exposes per-source outcomes and history');
check($inspectionBefore === [$failureSif->projections, $failureSif->items, $failureSif->events, $failureSif->commits], 'Inspection has no writes');
echo "[PASS] operational inspection is read-only and relation-specific\n";
$paidSif = new Uc047JournalPdo(); $paidWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$paymentUuid = '22222222-2222-4222-8222-222222222222';
$paid = $recovery->project($paidSif, $paidWeb, $rel, $uuid, 'A2026/7', 'PAID', $paymentUuid);
check($journal->load($paidSif, $paid['projection_key'])['payload']['uuid_payment'] === $paymentUuid,
    'Triggering confirmed payment is retained for recovery');
check($recovery->recover($paidSif, $paidWeb, $paid['projection_key'])['status'] === 'VERIFIED', 'Recovery retains payment identity');
echo "[PASS] payment provenance remains part of immutable summary identity\n";
$unconfirmedSif = new Uc047JournalPdo(); $unconfirmedSif->confirmedPayment = false;
$unconfirmedWeb = new SummaryDb([11 => insc(), 12 => insc()]);
conflict(fn () => $recovery->project($unconfirmedSif, $unconfirmedWeb, $rel, $uuid, 'A2026/7', 'PAID', $paymentUuid),
    'unconfirmed or foreign payment is not accepted as a summary source');
check($unconfirmedWeb->locks === [], 'No WEB change for payment not allocated to invoice');
echo "UC-047 durable recovery no-DB: PASS (with the inherited verifier checks)\n";
