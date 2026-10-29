<?php

declare(strict_types=1);

require __DIR__ . '/run-uc047-recovery-no-db.php';

use Prisma\Sif\Repository\LegacySummaryRevisionRepository;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;

$stateSif = new Uc047JournalPdo();
$stateSif->invoice['ESTAT_COBRAMENT'] = 'PARTIAL';
$stateWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$partial = $recovery->project($stateSif, $stateWeb, $rel, $uuid, 'A2026/7', 'PAID');
check($partial['revision'] === 1 && $partial['estat_cobrament'] === 'PARTIAL', 'Read current SIF, not stale caller state');
check(count($stateWeb->states) === 2 && count($stateWeb->history) === 2, 'Structured current and history per source');
echo "[PASS] current SIF partial state overrides stale transport snapshot\n";

$stateSif->invoice['ESTAT_COBRAMENT'] = 'PAID';
$paid = $recovery->project($stateSif, $stateWeb, $rel, $uuid, 'A2026/7', 'PARTIAL');
check($paid['revision'] === 2 && $paid['estat_cobrament'] === 'PAID', 'Same UUID legitimately advances to paid');
check(count($stateWeb->history) === 4, 'Previous partial history preserved');
check(str_contains($stateWeb->inscriptions[11]['OBSERVACIONS'], 'PARTIAL'), 'Original note remains historical');
check($stateWeb->states[$uuid . ':INSCRIPCIO:11']['ESTAT_COBRAMENT'] === 'PAID', 'Structured current state is paid');
echo "[PASS] partial to paid advances revision while preserving history\n";

$oldReplay = $recovery->recover($stateSif, $stateWeb, $partial['projection_key']);
check($oldReplay['projection_key'] === $paid['projection_key'] && $oldReplay['revision'] === 2, 'Old replay reads newest revision');
check($stateSif->projections[$partial['projection_key']]['STATUS'] === 'SUPERSEDED', 'Old request is explicitly superseded');
check($stateSif->projections[$partial['projection_key']]['SUPERSEDED_BY'] === $paid['projection_key'], 'Replacement is traceable');
check(count($stateWeb->history) === 4, 'Stale retry does not create another history row');
echo "[PASS] old recovery cannot regress a newer WEB state\n";

$recovery->recover($stateSif, $stateWeb, $partial['projection_key']);
check(count($stateWeb->history) === 4, 'Repeated stale replay is idempotent');
echo "[PASS] superseded request remains safely recoverable without duplication\n";

foreach (['REFUNDED', 'PARTIALLY_REFUNDED', 'PARTIAL', 'OVERPAID', 'PENDING'] as $index => $state) {
    $stateSif->invoice['ESTAT_COBRAMENT'] = $state;
    $result = $recovery->project($stateSif, $stateWeb, $rel, $uuid, 'A2026/7', 'PAID');
    check($result['revision'] === $index + 3 && $result['estat_cobrament'] === $state, 'Monotonic observed-state revision');
    check($stateWeb->states[$uuid . ':INSCRIPCIO:11']['ESTAT_COBRAMENT'] === $state, 'WEB reflects latest authoritative state');
    echo "[PASS] latest SIF state {$state} receives a newer revision\n";
}
$beforeState = [$stateWeb->states, $stateWeb->history, $stateWeb->inscriptions];
conflict(fn () => $proj->sync($stateWeb, $rel, $uuid, 'A2026/7', 'PAID', [
    'revision' => 2, 'snapshot_hash' => LegacySummaryRevisionRepository::hash('A2026/7', 'PAID'),
    'projection_key' => $paid['projection_key'],
]), 'WEB fence rejects an old revision even when directly invoked');
check([$stateWeb->states, $stateWeb->history, $stateWeb->inscriptions] === $beforeState, 'Old revision cannot mutate any WEB table');
conflict(fn () => $proj->sync($stateWeb, $rel, $uuid, 'A2026/7', 'PAID', [
    'revision' => 7, 'snapshot_hash' => LegacySummaryRevisionRepository::hash('A2026/7', 'PAID'),
    'projection_key' => $paid['projection_key'],
]), 'same revision cannot carry a different state');
check([$stateWeb->states, $stateWeb->history, $stateWeb->inscriptions] === $beforeState, 'Collision is atomic');

$noOpSif = new Uc047JournalPdo(); $noOpWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$noOpWeb->dropStructuredId = 12;
conflict(fn () => $recovery->project($noOpSif, $noOpWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'lost structured row rolls back legacy/current/history');
check($noOpWeb->states === [] && $noOpWeb->history === [] && $noOpWeb->inscriptions[11]['OBSERVACIONS'] === 'Earlier note', 'All WEB side effects rolled back');

$myisamSif = new Uc047JournalPdo(); $myisamWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$myisamWeb->engines['sif_legacy_summary_history'] = 'MyISAM';
conflict(fn () => $recovery->project($myisamSif, $myisamWeb, $rel, $uuid, 'A2026/7', 'PAID'), 'nontransactional version history is refused');
check($myisamWeb->states === [] && $myisamWeb->history === [], 'No write with incompatible history engine');

$movingSif = new Uc047JournalPdo(); $movingSif->invoice['ESTAT_COBRAMENT'] = 'PARTIAL';
$movingWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$movingWeb->afterCommit = static function () use ($movingSif): void { $movingSif->invoice['ESTAT_COBRAMENT'] = 'PAID'; };
$moving = $recovery->project($movingSif, $movingWeb, $rel, $uuid, 'A2026/7', 'PARTIAL');
check($moving['revision'] === 2 && $moving['estat_cobrament'] === 'PAID', 'Postflight detects a new SIF commit');
check(count($movingWeb->history) === 4, 'Both observed versions have immutable history');
echo "[PASS] state changed during WEB commit converges before success\n";

// Commit WEB can race with an ownership/payment change on SIF. The postflight
// must recheck scope before VERIFIED; WEB has already committed and is not rolled back.
$scopeSif = new Uc047JournalPdo();
$scopeWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$scopeWeb->afterCommit = static function () use ($scopeSif): void {
    $scopeSif->sources = array_values(array_filter($scopeSif->sources,
        static fn (array $source): bool => (string) $source['SOURCE_ID'] !== '12'));
};
conflict(fn () => $recovery->project($scopeSif, $scopeWeb, $rel, $uuid, 'A2026/7', 'PAID'),
    'SIF relation removed during WEB commit cannot produce VERIFIED', 409);
$scopeKey = array_key_first($scopeSif->projections);
check($scopeSif->projections[$scopeKey]['STATUS'] === 'REVIEW_REQUIRED',
    'Postcommit relation mismatch is durable REVIEW_REQUIRED');
check(count($scopeWeb->history) === 2 && count($scopeWeb->states) === 2,
    'WEB committed but is not mislabeled as a verified current SIF scope');

$paymentScopeSif = new Uc047JournalPdo();
$paymentScopeWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$paymentScopeWeb->afterCommit = static function () use ($paymentScopeSif): void {
    $paymentScopeSif->confirmedPayment = false;
};
conflict(fn () => $recovery->project($paymentScopeSif, $paymentScopeWeb, $rel,
    $uuid, 'A2026/7', 'PAID', '22222222-2222-4222-8222-222222222222'),
    'SIF payment deallocation during WEB commit cannot produce VERIFIED', 409);
$paymentScopeKey = array_key_first($paymentScopeSif->projections);
check($paymentScopeSif->projections[$paymentScopeKey]['STATUS'] === 'REVIEW_REQUIRED',
    'Lost initiating payment is durably marked for manual review');

$postflightOutageSif = new Uc047JournalPdo();
$postflightOutageWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$postflightOutageWeb->afterCommit = static function () use ($postflightOutageSif): void {
    $postflightOutageSif->failQuery = 'SELECT SOURCE_TYPE';
};
conflict(fn () => $recovery->project($postflightOutageSif, $postflightOutageWeb,
    $rel, $uuid, 'A2026/7', 'PAID'),
    'SIF outage after WEB commit is retryable, not VERIFIED', 503);
$outageKey = array_key_first($postflightOutageSif->projections);
check($postflightOutageSif->projections[$outageKey]['STATUS'] === 'RETRY',
    'Unknown postcommit source check is recorded as RETRY');
$historyBeforeRecovery = count($postflightOutageWeb->history);
$postflightOutageSif->failQuery = null;
$outageRecovered = $recovery->recover($postflightOutageSif, $postflightOutageWeb, $outageKey);
check($outageRecovered['status'] === 'VERIFIED'
    && array_column($outageRecovered['relations'], 'result') === ['ALREADY_SYNCED', 'ALREADY_SYNCED'],
    'Postflight outage can recover by verifying committed WEB state');
check(count($postflightOutageWeb->history) === $historyBeforeRecovery,
    'Recovered postflight outage does not duplicate immutable history');
echo "[PASS] UC-047 source/payment postflight race and outage recovery\n";

$churnSif = new Uc047JournalPdo(); $churnSif->invoice['ESTAT_COBRAMENT'] = 'PARTIAL';
$churnWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$hook = static function () use ($churnSif, $churnWeb, &$hook): void {
    $churnSif->invoice['ESTAT_COBRAMENT'] = $churnSif->invoice['ESTAT_COBRAMENT'] === 'PAID' ? 'PARTIAL' : 'PAID';
    $churnWeb->afterCommit = $hook;
};
$churnWeb->afterCommit = $hook;
conflict(fn () => $recovery->project($churnSif, $churnWeb, $rel, $uuid, 'A2026/7', 'PARTIAL'), 'continuous source churn is bounded and retryable', 503);
check(count($churnWeb->history) === 6, 'At most three versions are applied in one invocation');

$refreshSif = new Uc047JournalPdo(); $refreshWeb = new SummaryDb([11 => insc(), 12 => insc()], [77 => ['OBSERVACIONS'=>'Gift']]);
$fresh = $recovery->refresh($refreshSif, $refreshWeb, $uuid);
check(count($fresh['relations']) === 3, 'Refresh derives all supported current relations from SIF');
$refreshSif->invoice['ESTAT_COBRAMENT'] = 'REFUNDED';
$refreshed = $recovery->refresh($refreshSif, $refreshWeb, $uuid);
check($refreshed['revision'] === 2 && $refreshWeb->states[$uuid . ':REGAL:77']['ESTAT_COBRAMENT'] === 'REFUNDED', 'Refresh follows a later refund without a receipt producer');
check(str_contains($refreshWeb->gifts[77]['OBSERVACIONS'], 'PAID'), 'Historical paid note is preserved after refund, never used as current truth');
echo "[PASS] tracked refresh updates sources after later refund without fiscal replay\n";

// Before advancing a new revision, the currently applied revision must still
// have matching immutable history. Earlier test only covered replay of same version.
$missingCurrentSif = new Uc047JournalPdo();
$missingCurrentWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$recovery->project($missingCurrentSif, $missingCurrentWeb, $rel, $uuid, 'A2026/7', 'PAID');
unset($missingCurrentWeb->states[$uuid . ':INSCRIPCIO:11']);
$missingCurrentSif->invoice['ESTAT_COBRAMENT'] = 'REFUNDED';
conflict(fn () => $recovery->project($missingCurrentSif, $missingCurrentWeb,
    $rel, $uuid, 'A2026/7', 'REFUNDED'),
    'missing current state with immutable history cannot be recreated silently');
check(count($missingCurrentWeb->history) === 2
    && !isset($missingCurrentWeb->states[$uuid . ':INSCRIPCIO:11']),
    'Orphan history is preserved and requires reviewed repair');
echo "[PASS] missing current WEB state with history fails closed\n";

$advanceHistorySif = new Uc047JournalPdo();
$advanceHistoryWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$advanceHistoryOriginal = $recovery->project($advanceHistorySif, $advanceHistoryWeb,
    $rel, $uuid, 'A2026/7', 'PAID');
unset($advanceHistoryWeb->history[$uuid . ':INSCRIPCIO:11:1']);
$advanceHistorySif->invoice['ESTAT_COBRAMENT'] = 'REFUNDED';
conflict(fn () => $recovery->project($advanceHistorySif, $advanceHistoryWeb,
    $rel, $uuid, 'A2026/7', 'REFUNDED'),
    'missing previous immutable history blocks next WEB revision');
check($advanceHistoryWeb->states[$uuid . ':INSCRIPCIO:11']['VERSION_NO'] === 1
    && count($advanceHistoryWeb->history) === 1,
    'Missing predecessor history cannot be silently overwritten');
$reviewKeys = array_values(array_filter(array_keys($advanceHistorySif->projections),
    static fn (string $key): bool => $key !== $advanceHistoryOriginal['projection_key']));
check(count($reviewKeys) === 1 && $advanceHistorySif->projections[$reviewKeys[0]]['STATUS'] === 'REVIEW_REQUIRED',
    'Corrupt historical chain is auditable and requires explicit review');

$corruptVersionSif = new Uc047JournalPdo();
$corruptVersionWeb = new SummaryDb([11 => insc(), 12 => insc()]);
$recovery->project($corruptVersionSif, $corruptVersionWeb, $rel, $uuid, 'A2026/7', 'PAID');
$corruptVersionWeb->states[$uuid . ':INSCRIPCIO:11']['VERSION_NO'] = 'not-a-number';
$corruptVersionSif->invoice['ESTAT_COBRAMENT'] = 'REFUNDED';
conflict(fn () => $recovery->project($corruptVersionSif, $corruptVersionWeb,
    $rel, $uuid, 'A2026/7', 'REFUNDED'),
    'corrupt current WEB revision cannot be promoted');
check(count($corruptVersionWeb->history) === 2,
    'Invalid current revision cannot append another history record');

$badHistorySif = new Uc047JournalPdo(); $badHistoryWeb = new SummaryDb([11 => insc(),12 => insc()]);
$historyResult = $recovery->project($badHistorySif, $badHistoryWeb, $rel, $uuid, 'A2026/7', 'PAID');
unset($badHistoryWeb->history[$uuid . ':INSCRIPCIO:11:1']);
conflict(fn () => $recovery->recover($badHistorySif, $badHistoryWeb, $historyResult['projection_key']), 'missing immutable history is not accepted as synchronized');
$multiSif = new Uc047JournalPdo(); $multiWeb = new SummaryDb([11=>insc(),12=>insc()]);
$invoiceTwo = '33333333-3333-4333-8333-333333333333';
$multiSif->allocatedInvoices = [$uuid, $invoiceTwo];
$multiSif->invoiceByUuid = [$uuid=>['NUM_VISIBLE'=>'A2026/7','ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID'],
    $invoiceTwo=>['NUM_VISIBLE'=>'A2026/8','ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PARTIAL']];
$multiSif->sourcesByUuid = [$uuid=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'11','FACTURA_RELACIONADA'=>'100']],
    $invoiceTwo=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12','FACTURA_RELACIONADA'=>'100']]];
$allInvoices = (new \Prisma\Sif\Service\LegacySyncService(new \Prisma\Sif\Repository\LegacySyncRepository()))
    ->refreshPaymentSummaries($multiSif,$multiWeb,'22222222-2222-4222-8222-222222222222');
check(count($allInvoices['invoices']) === 2 && count($multiWeb->states) === 2, 'Every invoice of shared payment gets a current summary');
check($multiWeb->states[$invoiceTwo . ':INSCRIPCIO:12']['ESTAT_COBRAMENT'] === 'PARTIAL', 'Second invoice keeps its independent current state');
echo "[PASS] shared receipt refresh covers all allocated invoices independently\n";

require_once dirname(__DIR__) . '/src/Service/CourseLegacyPaymentSyncService.php';
foreach (['WITHDRAWN_COURSE_DEBT','SHARED_RECEIPT','CURS'] as $source) {
    $guardWeb = new SummaryDb([11=>insc()]);
    $guardResult = ['ok'=>true,'uuid_factura'=>$uuid];
    if ($source === 'SHARED_RECEIPT') $guardResult['shared_receipt_sync'] = [];
    $guard = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(new SummarySifProcessor($guardResult), $guardWeb,
        new \Prisma\Sif\Service\LegacySyncService(new \Prisma\Sif\Repository\LegacySyncRepository()),
        $source === 'CURS' ? new \Prisma\Sif\Service\CourseLegacyPaymentSyncService() : null);
    conflict(fn () => $guard->process(new SummarySifDb(), ['SOURCE_TYPE'=>$source]), $source . ' incomplete result fails before any projection');
    check($guardWeb->locks === [], 'No WEB read/write before confirmed result');
}
$advanceSif = new Uc047JournalPdo(); $advanceSif->invoice['ESTAT_COBRAMENT'] = 'PARTIAL';
$advanceSif->failCommitAt = 3;
$advanceWeb = new SummaryDb([11=>insc(),12=>insc()]);
conflict(fn () => $recovery->project($advanceSif,$advanceWeb,$rel,$uuid,'A2026/7','PARTIAL'),
    'WEB commit with lost acknowledgement leaves immutable partial request',503);
$pendingKey = array_key_first($advanceSif->projections);
$advanceSif->failCommitAt = null; $advanceSif->invoice['ESTAT_COBRAMENT'] = 'PAID';
$advance = $recovery->recover($advanceSif,$advanceWeb,$pendingKey);
check($advance['revision'] === 2 && $advanceSif->projections[$pendingKey]['STATUS'] === 'SUPERSEDED',
    'Interrupted request upgrades to the newest state, not its frozen state');
check(count($advanceWeb->history) === 4, 'Interrupted old version is not duplicated');
echo "[PASS] interrupted partial acknowledgement resumes latest paid state\n";

$restoreSif = new Uc047JournalPdo(); $restoreWeb = new SummaryDb([11=>insc(),12=>insc()]);
$recovery->project($restoreSif,$restoreWeb,$rel,$uuid,'A2026/7','PAID');
$restoreSif->invoice['ESTAT_COBRAMENT'] = 'REFUNDED';
$recovery->project($restoreSif,$restoreWeb,$rel,$uuid,'A2026/7','REFUNDED');
$restoreBefore = [$restoreWeb->states,$restoreWeb->history,$restoreWeb->inscriptions];
$restoreSif->revisions[$uuid] = ['VERSION_NO'=>0,'SNAPSHOT_HASH'=>''];
conflict(fn () => $recovery->project($restoreSif,$restoreWeb,$rel,$uuid,'A2026/7','REFUNDED'),
    'restored older SIF cursor cannot overwrite a newer WEB revision');
check($restoreBefore === [$restoreWeb->states,$restoreWeb->history,$restoreWeb->inscriptions], 'No regression after cursor restore');
echo "UC-047 versioned state no-DB: PASS\n";
