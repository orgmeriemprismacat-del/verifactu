<?php
declare(strict_types=1);

// Static compositional regression only. Never opens databases or contacts Redsys.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$read = static function (string $file) use ($root): string {
    $path = $root . '/' . $file;
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Missing or unsafe source: ' . $file);
    }
    $data = file_get_contents($path);
    if (!is_string($data)) throw new RuntimeException('Cannot read source');
    return $data;
};
$worker = $read('scripts/process-redsys-callback-queue.php');
$processor = $read('src/Service/RedsysLegacySyncingProcessor.php');
$sync = $read('src/Service/LegacySyncService.php');
$writer = $read('src/Database/Uc047LegacyWebWriterConnection.php');
$checks = [
    'worker opt-in is strict and OFF by default' =>
        str_contains($worker, "getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'"),
    'worker never reuses generic WEB reader as summary writer' =>
        str_contains($worker, 'Uc047LegacyWebWriterConnection::open($config, $legacyDb)'),
    'worker supplies writer as optional sixth argument' =>
        str_contains($worker, "$summaryWriterDb\n    );"),
    'writer blocked in production and requires distinct account' =>
        str_contains($writer, "'preproduction' => 'web_pre'")
        && str_contains($writer, "['enabled'] ?? null")
        && str_contains($writer, '$user === $readerUser'),
    'existing legacy method remains available' =>
        str_contains($sync, 'public function syncAfterSifSuccess('),
    'journal receipt method is separate from existing legacy method' =>
        str_contains($sync, 'public function refreshPaymentSummaries('),
    'receipt method only observes confirmed SIF allocations' =>
        str_contains($sync, "pt.ESTAT = 'CONFIRMED'"),
    'processor optional flag controls all journal operations' =>
        substr_count($processor, "getenv('SIF_UC047_WEB_WRITE_ENABLED') !== '1'") === 2,
    'processor still runs original legacy sync' =>
        str_contains($processor, '$this->legacySync->syncAfterSifSuccess('),
    'postcommit ledger uses canonical journal path' =>
        str_contains($processor, '$this->legacySync->refreshPaymentSummaries('),
    'new projection invoked on four successful legacy paths' =>
        substr_count($processor, '$this->maybeProjectSummary($sifDb, $result);') === 4,
    'no inline money writer in journal' =>
        !str_contains($processor, 'createPayment(')
        && !str_contains($processor, 'issueInvoice('),
];
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode(['uc' => 'UC-047', 'mode' => 'STATIC_NO_DB',
    'status' => $failed === [] ? 'STATIC_READY_RUNTIME_PENDING' : 'NO_GO',
    'checks' => $checks, 'failed' => $failed,
    'mysql_tested' => false, 'http_tested' => false,
    'deploy_allowed' => false, 'production_authorized' => false],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
