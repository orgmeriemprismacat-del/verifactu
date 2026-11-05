<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\WebInvoiceHistoricalPlanJournal;

$checks = 0;
function historicalJournalCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
function historicalJournalReject(callable $work, string $label): void
{
    try { $work(); } catch (Throwable $error) {
        historicalJournalCheck(true, $label); return;
    }
    throw new RuntimeException($label);
}
function historicalJournalRemove(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) as $child) if ($child !== '.' && $child !== '..') historicalJournalRemove($path . '/' . $child);
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) unlink($path);
}

$root = sys_get_temp_dir() . '/prisma-web-historical-journal-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$uuid = '00000000-0000-4000-a000-000000000045';
$case = ['uuid_factura' => $uuid, 'legacy_invoice_id' => 45];
$target = ['sif' => ['database' => 'synthetic_sif', 'server_uuid' => '00000000-0000-4000-a000-000000000001'],
    'web' => ['database' => 'synthetic_web', 'server_uuid' => '00000000-0000-4000-a000-000000000002']];
$plan = ['format' => 'SYNTHETIC_JOURNAL_ONLY_NOT_AN_APPLY_PLAN', 'targets' => $target, 'cases' => [$case]];
$bytes = json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$source = $root . '/reviewed.json'; file_put_contents($source, $bytes); chmod($source, 0600);
$sha = hash('sha256', $bytes);
$claim = ['uuid' => $uuid, 'token' => str_repeat('a', 32), 'attempt' => 1];
$event = ['ID' => 1, 'UUID_FACTURA' => $uuid, 'LEASE_TOKEN' => $claim['token'], 'ATTEMPT' => 1,
    'RESULT_STATUS' => 'DONE', 'RESULT_CODE' => 'HISTORICAL_DOCUMENTARY_LINK'];
try {
    $journal = new WebInvoiceHistoricalPlanJournal($source, $sha, $root . '/journal');
    historicalJournalCheck($journal->plan() === $plan && $journal->planSha256() === $sha, 'external plan identity');
    historicalJournalCheck(!file_exists($root . '/journal'), 'preflight creates no journal');
    historicalJournalReject(fn() => new WebInvoiceHistoricalPlanJournal($source, str_repeat('0', 64), $root . '/wrong'), 'wrong external SHA denied');
    historicalJournalReject(fn() => $journal->appendPrepared($case, $claim, $target), 'preparation requires case lock');
    $receipt = $journal->withCaseLock($uuid, function () use ($journal, $case, $claim, $target): array {
        $first = $journal->appendPrepared($case, $claim, $target);
        historicalJournalCheck($journal->appendPrepared($case, $claim, $target) === $first, 'same lease preparation idempotent');
        historicalJournalReject(fn() => $journal->withCaseLock($claim['uuid'], fn() => null), 'lock reentry denied');
        historicalJournalReject(fn() => $journal->appendPrepared($case, $claim, []), 'target mismatch denied');
        return $first;
    });
    historicalJournalCheck($receipt['plan_sha256'] === $sha && $receipt['targets'] === $target, 'full hash and targets precede WEB operation');
    historicalJournalCheck($receipt['outbox_claim'] === $claim, 'prepared lease and attempt bound');
    historicalJournalCheck((fileperms($root . '/journal') & 0777) === 0700, 'private journal directory');
    foreach (['plan.json', $uuid . '.lock', $uuid . '.jsonl'] as $file) {
        historicalJournalCheck((fileperms($root . '/journal/' . $file) & 0777) === 0600, 'private file modes');
    }
    $reopened = new WebInvoiceHistoricalPlanJournal($source, $sha, $root . '/journal');
    historicalJournalCheck($reopened->latestPrepared($uuid, $claim['token']) === $receipt, 'restart finds exact prepared lease');
    $result = $reopened->appendResult($claim, 'DONE', 'HISTORICAL_DOCUMENTARY_LINK', $event);
    historicalJournalCheck($result['prepared_record_sha256'] === $receipt['record_sha256'], 'SIF event bound to prepared record');
    historicalJournalCheck($result['outbox_event'] === $event, 'actual immutable SIF event retained');
    historicalJournalCheck($reopened->appendResult($claim, 'DONE', 'HISTORICAL_DOCUMENTARY_LINK', $event) === $result, 'result recovery is idempotent');
    $wrongEvent = $event; $wrongEvent['LEASE_TOKEN'] = str_repeat('b', 32);
    historicalJournalReject(fn() => $reopened->appendResult($claim, 'DONE', 'HISTORICAL_DOCUMENTARY_LINK', $wrongEvent), 'other event lease denied');
    $unprepared = $claim; $unprepared['token'] = str_repeat('c', 32); $unprepared['attempt'] = 2;
    $unpreparedEvent = $event; $unpreparedEvent['LEASE_TOKEN'] = $unprepared['token']; $unpreparedEvent['ATTEMPT'] = 2; $unpreparedEvent['ID'] = 2;
    historicalJournalReject(fn() => $reopened->appendResult($unprepared, 'DONE', 'HISTORICAL_DOCUMENTARY_LINK', $unpreparedEvent), 'DONE without durable prepare denied');
    historicalJournalCheck(count(file($root . '/journal/' . $uuid . '.jsonl')) === 2, 'failed/replayed result adds no records');
    $journalBytes = file_get_contents($root . '/journal/' . $uuid . '.jsonl');
    file_put_contents($root . '/journal/' . $uuid . '.jsonl', substr($journalBytes, 0, -1));
    historicalJournalReject(fn() => $reopened->latestPrepared($uuid, $claim['token']), 'partial journal write fails closed');
    file_put_contents($root . '/journal/' . $uuid . '.jsonl', $journalBytes);
    $corrupt = str_replace('WEB_PREPARED', 'WEB_PREPAREX', $journalBytes);
    file_put_contents($root . '/journal/' . $uuid . '.jsonl', $corrupt);
    historicalJournalReject(fn() => $reopened->latestPrepared($uuid, $claim['token']), 'hash-chain tampering fails closed');
    file_put_contents($root . '/journal/' . $uuid . '.jsonl', $journalBytes);
    file_put_contents($root . '/journal/plan.json', $bytes . "\n");
    historicalJournalReject(fn() => $reopened->withCaseLock($uuid, fn() => null), 'changed immutable archive denied');
    file_put_contents($root . '/journal/plan.json', $bytes);
    file_put_contents($source, $bytes . "\n");
    historicalJournalReject(fn() => $journal->plan(), 'changed source denied after constructor');
    file_put_contents($source, $bytes);
    chmod($source, 0644);
    historicalJournalReject(fn() => new WebInvoiceHistoricalPlanJournal($source, $sha, $root . '/bad-mode'), 'publicly readable plan denied');
    chmod($source, 0600);
    symlink($source, $root . '/alias.json');
    historicalJournalReject(fn() => new WebInvoiceHistoricalPlanJournal($root . '/alias.json', $sha, $root . '/alias-journal'), 'symlink plan denied');
    mkdir($root . '/wrong-mode', 0755); chmod($root . '/wrong-mode', 0755);
    historicalJournalReject(fn() => new WebInvoiceHistoricalPlanJournal($source, $sha, $root . '/wrong-mode'), 'nonprivate journal directory denied');
    $checkout = dirname(__DIR__, 2);
    historicalJournalReject(fn() => new WebInvoiceHistoricalPlanJournal($source, $sha, $checkout . '/journal'), 'checkout journal denied');
    // The same existing runtime policy supports a flat FTP release without
    // interpreting its whole domain parent as a Git checkout.
    $flat=$root.'/flat/htdocs';
    mkdir($flat.'/src',0700,true);mkdir($flat.'/public',0700);mkdir($flat.'/private',0700);
    $flatPlan=$flat.'/private/reviewed.json';file_put_contents($flatPlan,$bytes);chmod($flatPlan,0600);
    $flatJournal=new WebInvoiceHistoricalPlanJournal($flatPlan,$sha,$flat.'/private/journal',null,$flat.'/public',$flat);
    historicalJournalCheck($flatJournal->plan()===$plan,'flat private source accepted');
    $flatJournal->withCaseLock($uuid,fn()=>$flatJournal->appendPrepared($case,$claim,$target));
    historicalJournalCheck(is_file($flat.'/private/journal/plan.json'),'flat durable journal accepted');
    $publicPlan=$flat.'/public/reviewed.json';file_put_contents($publicPlan,$bytes);chmod($publicPlan,0600);
    historicalJournalReject(fn()=>new WebInvoiceHistoricalPlanJournal($publicPlan,$sha,$flat.'/private/other',null,$flat.'/public',$flat),'flat public source denied');
    mkdir($flat.'/config',0700);$codePlan=$flat.'/config/reviewed.json';file_put_contents($codePlan,$bytes);chmod($codePlan,0600);
    historicalJournalReject(fn()=>new WebInvoiceHistoricalPlanJournal($codePlan,$sha,$flat.'/private/other',null,$flat.'/public',$flat),'flat nonprivate runtime source denied');
    historicalJournalReject(fn()=>new WebInvoiceHistoricalPlanJournal($flatPlan,$sha,$flat.'/config/journal',null,$flat.'/public',$flat),'flat nonprivate runtime journal denied');
    mkdir(dirname($flat).'/.git',0700);
    historicalJournalReject(fn()=>new WebInvoiceHistoricalPlanJournal($flatPlan,$sha,$flat.'/private/other',null,$flat.'/public',$flat),'Git checkout private subdirectory still denied');
    echo 'Historical WEB private journal: PASS (' . $checks . " assertions; no DB/network)\n";
} finally { historicalJournalRemove($root); }
