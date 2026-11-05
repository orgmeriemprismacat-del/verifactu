<?php
declare(strict_types=1);

/**
 * Post-commit SIF -> WEB fact_rels worker (CLI only).
 *
 * php sif/scripts/sync-web-invoice-relations.php --max=10
 * Requires SIF_WEB_FACT_RELS_WORKER_ENABLED=1, a migrated SIF outbox,
 * WEB_BRIDGE_WRITE_DSN/USER/PASSWORD, and a matching SIF/WEB database pair.
 * Does not issue any invoice, payment or AEAT registration.
 *
 * Historical documentary preflight (default mode, SELECT-only):
 * --historical-plan=/private/reviewed.json --historical-sha256=<external SHA256>
 * --journal-dir=/private/web-history-journal [--mode=preflight|apply] [--max=10]
 * Preflight requires WEB_BRIDGE_READ_*; apply requires WEB_BRIDGE_WRITE_*,
 * development configuration and SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED=1
 * together with the two ordinary outbox/worker flags. No flags are enabled here.
 * The plan selects exactly one named reviewed finite cohort. Outbox
 * claims receive that validated plan; UUID lists cannot widen the scope.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\WebInvoiceRelationOutbox;
use Prisma\Sif\Service\WebInvoiceRelationWriter;
use Prisma\Sif\Service\WebInvoiceHistoricalPlanJournal;
use Prisma\Sif\Service\WebSifInvoiceBridgePlanner;
use Prisma\Sif\Service\WebSifInvoiceBridgeReadService;

/**
 * Explicit documentary mode of this same worker; the ordinary path below keeps
 * rejecting historical documents. Preflight is SELECT-only and creates no journal.
 * The SHA must be supplied separately from the private reviewed plan.
 */
function historicalWebInvoiceWorker(array $arguments): array
{
    $options = ['mode' => 'preflight', 'max' => '10'];
    $seen = [];
    foreach (array_slice($arguments, 1) as $argument) {
        if (preg_match('/^--(historical-plan|historical-sha256|journal-dir|mode|max)=(.+)$/D', $argument, $match) !== 1
            || isset($seen[$match[1]])) throw new RuntimeException('INVALID_HISTORICAL_WORKER_ARGUMENTS');
        $seen[$match[1]] = true; $options[$match[1]] = $match[2];
    }
    if (!isset($options['historical-plan'], $options['historical-sha256'], $options['journal-dir'])
        || !in_array($options['mode'], ['preflight','apply'], true)
        || preg_match('/^[1-9][0-9]?$/D', $options['max']) !== 1) {
        throw new RuntimeException('INVALID_HISTORICAL_WORKER_ARGUMENTS');
    }
    $journal = new WebInvoiceHistoricalPlanJournal(
        $options['historical-plan'], $options['historical-sha256'], $options['journal-dir']
    );
    $plan = $journal->plan();
    WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan);
    $apply = $options['mode'] === 'apply';
    if ($apply && (getenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED') !== '1'
        || getenv('SIF_WEB_FACT_RELS_WORKER_ENABLED') !== '1'
        || getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED') !== '1')) {
        throw new RuntimeException('HISTORICAL_DOCUMENTARY_WORKER_NOT_ENABLED');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (!in_array(strtolower(trim((string) ($config['env'] ?? ''))), ['dev','development'], true)) {
        throw new RuntimeException('HISTORICAL_DOCUMENTARY_DEVELOPMENT_REQUIRED');
    }
    $credentialMode = $apply ? 'WRITE' : 'READ';
    $dsn = trim((string) (getenv('WEB_BRIDGE_' . $credentialMode . '_DSN') ?: ''));
    $user = trim((string) (getenv('WEB_BRIDGE_' . $credentialMode . '_USER') ?: ''));
    $password = getenv('WEB_BRIDGE_' . $credentialMode . '_PASSWORD');
    if (!str_starts_with($dsn, 'mysql:') || $user === '' || !is_string($password) || $password === '') {
        throw new RuntimeException('HISTORICAL_DOCUMENTARY_CREDENTIALS_REQUIRED');
    }
    $sif = ConnectionFactory::make($config);
    $web = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $sif->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!$apply) {
        $sif->exec('SET SESSION TRANSACTION READ ONLY');
        $web->exec('SET SESSION TRANSACTION READ ONLY');
    }
    $reader = new WebSifInvoiceBridgeReadService();
    $preflight = $reader->previewHistorical($sif, $web, $plan);
    if (!$apply || ($preflight['status'] ?? null) !== 'QUALIFIED') {
        $reasonCounts = [];
        foreach ($preflight['cases'] ?? [] as $caseResult) {
            foreach ($caseResult['reason_codes'] ?? [] as $reason) {
                if (is_string($reason) && preg_match('/^[A-Z0-9_]{2,80}$/D', $reason) === 1) {
                    $reasonCounts[$reason] = ($reasonCounts[$reason] ?? 0) + 1;
                }
            }
        }
        ksort($reasonCounts);
        return ['mode' => $options['mode'], 'status' => $preflight['status'] ?? 'REVIEW_REQUIRED',
            'case_count' => count($plan['cases']), 'plan_sha256' => $journal->planSha256(),
            'reason_counts' => $reasonCounts, 'ready_for_write' => false, 'application_executed' => false];
    }
    $web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $outbox = new WebInvoiceRelationOutbox(); $writer = new WebInvoiceRelationWriter();
    $uuids = array_column($plan['cases'], 'uuid_factura');
    // Repair only a missing private receipt after an already committed finish.
    // A recorded WEB_PREPARED identifies the original lease and the exact plan.
    $eventLookup = $sif->prepare('SELECT ID, UUID_FACTURA, LEASE_TOKEN, ATTEMPT, RESULT_STATUS, RESULT_CODE
        FROM web_invoice_relation_projection_event WHERE UUID_FACTURA=? ORDER BY ID');
    foreach ($uuids as $uuid) {
        if (!$eventLookup instanceof PDOStatement || $eventLookup->execute([$uuid]) !== true || $eventLookup->errorCode() !== '00000') throw new RuntimeException('HISTORICAL_OUTBOX_EVENT_READ_FAILED');
        foreach ($eventLookup->fetchAll(PDO::FETCH_ASSOC) as $event) {
            if ($journal->latestPrepared($uuid, (string) $event['LEASE_TOKEN']) === null) continue;
            $claim = ['uuid' => $uuid, 'token' => (string) $event['LEASE_TOKEN'], 'attempt' => (int) $event['ATTEMPT']];
            $journal->appendResult($claim, (string) $event['RESULT_STATUS'], (string) $event['RESULT_CODE'], $event);
        }
    }
    foreach ($uuids as $uuid) $outbox->enqueue($sif, $uuid, true);
    $counts = ['DONE' => 0, 'RETRY' => 0, 'REVIEW_REQUIRED' => 0, 'SKIPPED' => 0];
    $leaseLost = 0;
    for ($i = 0, $max = min(20, (int) $options['max']); $i < $max; $i++) {
        $claim = $outbox->claimForHistorical($sif, $plan);
        if ($claim === null) break;
        $state = 'DONE'; $code = 'HISTORICAL_DOCUMENTARY_LINK';
        try {
            $writer->syncHistorical($sif, $web, $journal, $claim);
        } catch (DomainException $error) {
            $state = 'REVIEW_REQUIRED';
            $code = preg_match('/^[A-Z0-9_]{2,80}$/D', $error->getMessage()) === 1
                ? $error->getMessage() : 'HISTORICAL_DOCUMENTARY_CONFLICT';
        } catch (Throwable $error) {
            error_log('WEB_HISTORICAL_DOCUMENTARY_RETRY:' . get_class($error));
            $state = 'RETRY'; $code = 'HISTORICAL_WEB_UNAVAILABLE';
        }
        if (!$outbox->finish($sif, $claim, $state, $code, true)) { $leaseLost++; continue; }
        if (!$eventLookup instanceof PDOStatement || $eventLookup->execute([$claim['uuid']]) !== true || $eventLookup->errorCode() !== '00000') throw new RuntimeException('HISTORICAL_OUTBOX_EVENT_READ_FAILED');
        $events = array_values(array_filter($eventLookup->fetchAll(PDO::FETCH_ASSOC),
            static fn(array $event): bool => $event['LEASE_TOKEN'] === $claim['token']));
        if (count($events) !== 1) throw new RuntimeException('HISTORICAL_OUTBOX_EVENT_NOT_UNIQUE');
        $journal->appendResult($claim, $state, $code, $events[0]);
        $counts[$state]++;
    }
    $marks=implode(',',array_fill(0,count($uuids),'?'));
    $scopeLookup=$sif->prepare("SELECT STATUS,COUNT(*) AS count_rows FROM web_invoice_relation_outbox
        WHERE UUID_FACTURA IN ($marks) GROUP BY STATUS");
    if (!$scopeLookup instanceof PDOStatement || $scopeLookup->execute($uuids)!==true
        || $scopeLookup->errorCode()!=='00000') throw new RuntimeException('HISTORICAL_OUTBOX_STATE_READ_FAILED');
    $scopeStates=[];
    foreach ($scopeLookup->fetchAll(PDO::FETCH_ASSOC) as $row) $scopeStates[$row['STATUS']]=(int)$row['count_rows'];
    if ($scopeLookup->errorCode()!=='00000') throw new RuntimeException('HISTORICAL_OUTBOX_STATE_READ_FAILED');
    ksort($scopeStates);
    $remaining=count($uuids)-($scopeStates['DONE']??0);
    return ['mode' => 'apply', 'plan_sha256' => $journal->planSha256(),
        'case_count' => count($uuids), 'processed' => array_sum($counts), 'states' => $counts,
        'scope_states'=>$scopeStates,'scope_remaining'=>$remaining,'outbox_scope_complete'=>$remaining===0,
        'lease_lost' => $leaseLost, 'application_executed' => array_sum($counts)>0,
        'ready_for_cutover'=>false];
}

try {
    if (array_filter(array_slice($argv, 1), static fn(string $arg): bool =>
        str_starts_with($arg, '--historical-') || str_starts_with($arg, '--journal-dir=')
        || str_starts_with($arg, '--mode=')) !== []) {
        echo json_encode(historicalWebInvoiceWorker($argv), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    $max = 10;
    if ($argc > 2 || ($argc === 2 && preg_match('/^--max=([1-9][0-9]?)$/D', $argv[1], $m) !== 1)) {
        throw new RuntimeException('INVALID_WORKER_ARGUMENTS');
    }
    if ($argc === 2) $max = min(20, (int) $m[1]);
    if (getenv('SIF_WEB_FACT_RELS_WORKER_ENABLED') !== '1'
        || getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED') !== '1') {
        throw new RuntimeException('WORKER_NOT_ENABLED');
    }
    $dsn = trim((string) (getenv('WEB_BRIDGE_WRITE_DSN') ?: ''));
    $user = trim((string) (getenv('WEB_BRIDGE_WRITE_USER') ?: ''));
    $password = getenv('WEB_BRIDGE_WRITE_PASSWORD');
    if (!str_starts_with($dsn, 'mysql:') || $user === ''
        || !is_string($password) || $password === '') {
        throw new RuntimeException('WEB_BRIDGE_WRITE_CREDENTIALS_REQUIRED');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    $web = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $sif->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pairs = [
        'sif_dev' => 'web_dev',
        'sif_test' => 'web_test',
        'sif_pre' => 'web_pre',
        'factures' => 'web',
    ];
    $sifName = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
    $webName = (string) $web->query('SELECT DATABASE()')->fetchColumn();
    if (!isset($pairs[$sifName]) || $pairs[$sifName] !== $webName) {
        throw new RuntimeException('SIF_WEB_DATABASE_PAIR_MISMATCH');
    }
    // A typo in the environment selector must never reach a different DB pair.
    $sifEnvironment = strtolower(trim((string) ($config['env'] ?? '')));
    $allowed = [
        'sif_dev' => ['dev','development'],
        'sif_test' => ['test','testing'],
        'sif_pre' => ['pre','preproduction'],
        'factures' => ['prod','production'],
    ];
    if (!in_array($sifEnvironment, $allowed[$sifName], true)) {
        throw new RuntimeException('SIF_ENVIRONMENT_PAIR_MISMATCH');
    }
    $web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $outbox = new WebInvoiceRelationOutbox();
    $writer = new WebInvoiceRelationWriter();
    $counts = ['DONE' => 0, 'RETRY' => 0, 'REVIEW_REQUIRED' => 0, 'SKIPPED' => 0];
    $leaseLost = 0;
    for ($i = 0; $i < $max; $i++) {
        $claim = $outbox->claim($sif);
        if ($claim === null) break;
        $state = 'DONE';
        $code = 'LINK_VERIFIED';
        try {
            $outcome = $writer->sync($sif, $web, $claim['uuid']);
            if ($outcome === 'SKIPPED') {
                $state = 'SKIPPED';
                $code = 'NO_EXPLICIT_ENROLLMENT_ORIGIN';
            }
        } catch (DomainException $error) {
            $state = 'REVIEW_REQUIRED';
            $code = preg_match('/^[A-Z0-9_]{2,80}$/D', $error->getMessage())
                ? $error->getMessage() : 'BUSINESS_CONFLICT';
        } catch (Throwable $error) {
            // Network/SQL outage must not affect the committed SIF invoice.
            error_log('WEB_INVOICE_RELATION_RETRY:' . get_class($error));
            $state = 'RETRY';
            $code = 'WEB_PROJECTION_UNAVAILABLE';
        }
        if (!$outbox->finish($sif, $claim, $state, $code)) {
            // Lease expired: another worker may own this UUID now.
            error_log('WEB_INVOICE_RELATION_LEASE_LOST');
            $leaseLost++;
            continue; // No persisted result belongs to this claim anymore.
        }
        $counts[$state]++;
    }
    echo json_encode(['processed'=>array_sum($counts),'states'=>$counts,'lease_lost'=>$leaseLost],
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    error_log('WEB_INVOICE_RELATION_WORKER_ABORT:' . get_class($error));
    fwrite(STDERR, "WEB_INVOICE_RELATION_WORKER_ABORT\n");
    exit(2);
}
