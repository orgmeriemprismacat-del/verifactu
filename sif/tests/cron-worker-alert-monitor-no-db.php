<?php

declare(strict_types=1);

/**
 * Offline regression tests for Comvive worker failure monitoring.
 * No database, SMTP, AEAT, Redsys or external credentials required.
 *
 * Run: php sif/tests/cron-worker-alert-monitor-no-db.php
 */
require dirname(__DIR__) . '/src/Service/CronWorkerAlertMonitor.php';

use Prisma\Sif\Service\CronWorkerAlertMonitor as Monitor;

$check = static function (bool $ok, string $why): void {
    if (!$ok) {
        throw new RuntimeException('FAILED: ' . $why);
    }
};

$now = time();
$check(Monitor::classify([
    'status' => 'BLOCKED', 'error_code' => 'PDF_DEV_DISABLED',
], $now) === null, 'disabled worker is not an incident');
$check(Monitor::classify([
    'status' => 'SUCCEEDED', 'worker_result' => ['ok' => true],
], $now) === null, 'success is not an incident');
// The Redsys preflight recorder intentionally omits `status`.
$healthyPreflight = [
    'checked_at_utc' => gmdate('Y-m-d\\TH:i:s\\Z', $now),
    'ok' => true, 'read_only' => true, 'environment' => 'development',
    'checks' => ['credentials_present' => true], 'failed' => [], 'errors' => [],
];
$check(Monitor::classify($healthyPreflight, $now) === null,
    'healthy Redsys preflight must not trigger a false alarm');
$brokenPreflight = $healthyPreflight;
$brokenPreflight['ok'] = false;
$brokenPreflight['error'] = 'REDSYS_PREFLIGHT_OUTPUT_INVALID';
$check((Monitor::classify($brokenPreflight, $now)['code'] ?? null)
    === 'REDSYS_PREFLIGHT_OUTPUT_INVALID',
    'failed Redsys preflight must still alert');

$check((Monitor::classify([
    'status' => 'BLOCKED_OR_FAILED',
    'worker_result' => ['ok' => false, 'reason' => 'SMTP_PROFILE_UNAVAILABLE'],
], $now)['code'] ?? null) === 'SMTP_PROFILE_UNAVAILABLE', 'worker error reason');
$check((Monitor::classify([
    'status' => 'SUCCEEDED',
    'worker_result' => ['ok' => true, 'review' => 2],
], $now)['code'] ?? null) === 'REVIEW_REQUIRED', 'review count');
$check((Monitor::classify([
    'status' => 'SUCCEEDED', 'ok' => true, 'counts' => ['incidents' => 1],
], $now)['code'] ?? null) === 'REDSYS_INCIDENTS', 'Redsys incidents');
$check((Monitor::classify([
    'status' => 'STARTED', 'started_at_utc' => gmdate('Y-m-d\TH:i:s\Z', $now - 1800),
], $now)['code'] ?? null) === 'STALLED', 'stalled execution');
$check(Monitor::classify([
    'status' => 'STARTED', 'started_at_utc' => gmdate('Y-m-d\TH:i:s\Z', $now - 60),
], $now) === null, 'recent STARTED execution');

$expected = Monitor::parseExpected('factures-generar-pdf:30,pagaments-redsys-processar-cua-run:10');
$manualExpected = Monitor::parseExpected('correus-factures-manuals:15');
$check($manualExpected === ['correus-factures-manuals-last.json' => 900],
    'manual invoice mail heartbeat is recognized');
$check(count($expected) === 2
    && $expected['factures-generar-pdf-last.json'] === 1800, 'configured heartbeats');
try {
    Monitor::parseExpected('not-a-real-worker:5');
    throw new RuntimeException('FAILED: unknown worker accepted');
} catch (InvalidArgumentException) {
    // Expected.
}

$root = sys_get_temp_dir() . '/prisma-worker-alert-' . bin2hex(random_bytes(7));
$logs = $root . '/private/logs';
if (!mkdir($logs, 0700, true)) {
    throw new RuntimeException('Cannot create temporary test directory');
}
$filename = 'correus-pagaments-denegats-last.json';
$path = $logs . '/' . $filename;
$write = static function (array $payload, int $at) use ($path): void {
    file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR));
    touch($path, $at);
    clearstatcache(true, $path);
};
$sentBatches = [];
$sender = static function (array $events) use (&$sentBatches): void {
    $sentBatches[] = $events;
};
try {
    $bad = ['status' => 'BLOCKED_OR_FAILED',
        'worker_result' => ['ok' => false, 'reason' => 'SMTP_PROFILE_UNAVAILABLE']];
    $write($bad, $now);
    $one = Monitor::run($root, $now, $sender);
    $check($one['status'] === 'SENT' && $one['sent'] === 1,
        'first failure must send');
    $two = Monitor::run($root, $now + 60, $sender);
    $check($two['status'] === 'NO_NEW_ALERTS' && $two['sent'] === 0
        && count($sentBatches) === 1, 'repeated identical failure suppressed');

    $write(['status' => 'SUCCEEDED', 'worker_result' => ['ok' => true]], $now + 70);
    $ok = Monitor::run($root, $now + 70, $sender);
    $check($ok['detected'] === 0, 'recovery clears active alert');

    $write($bad, $now + 80);
    $again = Monitor::run($root, $now + 80, $sender);
    $check($again['status'] === 'SENT' && count($sentBatches) === 2,
        'reoccurrence after recovery must notify');

    $write(['status' => 'BLOCKED_OR_FAILED',
        'worker_result' => ['ok' => false, 'reason' => 'WEB_DATABASE_UNAVAILABLE']], $now + 90);
    $fail = Monitor::run($root, $now + 90, static function (): void {
        throw new RuntimeException('Simulated SMTP unavailable');
    });
    $check($fail['status'] === 'SMTP_SEND_FAILED' && $fail['sent'] === 0,
        'SMTP errors must not mark alerts as delivered');
    $retry = Monitor::run($root, $now + 100, $sender);
    $check($retry['status'] === 'SENT' && count($sentBatches) === 3,
        'failed SMTP must retry next run');

    // All three manual reports must alert when they fail. The two punctual
    // QA jobs are never required to run periodically unless explicitly configured.
    $manualReports = [
        'correus-factures-manuals-last.json',
        'factures-manuals-preflight-last.json',
        'factures-manuals-qa-pura-last.json',
    ];
    $events = Monitor::scan($logs, $now, $manualExpected);
    $missingManual = array_values(array_filter($events, static fn(array $event): bool =>
        in_array($event['file'], $manualReports, true)));
    $check(count($missingManual) === 1
        && $missingManual[0]['file'] === $manualReports[0]
        && $missingManual[0]['code'] === 'MISSING_REPORT', 'only scheduled manual mail is expected');
    foreach ($manualReports as $manualReport) {
        file_put_contents($logs . '/' . $manualReport, json_encode($bad, JSON_THROW_ON_ERROR));
        touch($logs . '/' . $manualReport, $now);
    }
    $events = Monitor::scan($logs, $now, $manualExpected);
    $check(count(array_filter($events, static fn(array $event): bool =>
        in_array($event['file'], $manualReports, true))) === 3, 'all manual failures observed');
    foreach ($manualReports as $manualReport) {
        file_put_contents($logs . '/' . $manualReport,
            json_encode(['status'=>'SUCCEEDED', 'worker_result'=>['ok'=>true]], JSON_THROW_ON_ERROR));
        touch($logs . '/' . $manualReport, $now);
    }
    $events = Monitor::scan($logs, $now, $manualExpected);
    $check(count(array_filter($events, static fn(array $event): bool =>
        in_array($event['file'], $manualReports, true))) === 0, 'manual reports recover without alerts');
    touch($logs . '/' . $manualReports[0], $now - 901);
    clearstatcache(true, $logs . '/' . $manualReports[0]);
    $events = Monitor::scan($logs, $now, $manualExpected);
    $check(count(array_filter($events, static fn(array $event): bool =>
        $event['file'] === $manualReports[0] && $event['code'] === 'NO_RECENT_RUN')) === 1,
        'stale manual mail heartbeat is detected');

    // A copied DEV-only QA report cannot trigger an unrelated PROD SMTP alert.
    file_put_contents($logs . '/' . $manualReports[2],
        json_encode(['status'=>'FAILED','environment'=>'development'],JSON_THROW_ON_ERROR));
    touch($logs . '/' . $manualReports[2], $now);
    $prod = Monitor::scan($logs, $now, [], 1200, 'production');
    $check(count(array_filter($prod, static fn(array $e):bool=>$e['file']===$manualReports[2]))===0,
        'unconfigured DEV QA report ignored on PROD');
    $prod = Monitor::scan($logs, $now, [$manualReports[2]=>900], 1200, 'production');
    $check(count(array_filter($prod, static fn(array $e):bool=>$e['file']===$manualReports[2]))===1,
        'explicit QA monitoring remains observable');

    $staleExpected = Monitor::parseExpected('factures-generar-pdf:15');
    $missing = Monitor::scan($logs, $now, $staleExpected);
    $check(count(array_filter($missing,
        static fn (array $event): bool => $event['code'] === 'MISSING_REPORT')) === 1,
        'missing configured scheduled worker detected');

    $check(is_file($logs . '/cron-worker-alert-state.json')
        && is_file($logs . '/cron-worker-alert-last.json'), 'private result files exist');
} finally {
    foreach (glob($logs . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($logs);
    rmdir(dirname($logs));
    rmdir($root);
}
echo "OK cron-worker-alert-monitor-no-db\n";
