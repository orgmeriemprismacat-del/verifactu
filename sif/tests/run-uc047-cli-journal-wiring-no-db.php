<?php
declare(strict_types=1);

// Structural check of staged UC-047 command-line consumers. Never runs a
// fiscal CLI or opens MySQL; actual acceptance stays in #1239.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$sif = dirname(__DIR__);
$read = static function (string $name) use ($sif): string {
    $path = $sif . '/scripts/' . $name;
    if (!is_file($path) || is_link($path)) throw new RuntimeException('Missing script');
    $text = file_get_contents($path);
    if (!is_string($text)) throw new RuntimeException('Unreadable script');
    return $text;
};
$service = file_get_contents($sif . '/src/Service/LegacySyncService.php');
if (!is_string($service)) throw new RuntimeException('Missing legacy summary service');
$checks = [
    'old signature and compatibility' => str_contains($service, 'public function syncAfterSifSuccess(')
        && str_contains($service, '?\\PDO $sifDb = null')
        && str_contains($service, 'return null;'),
    'versioned branch checks SIF context' => str_contains($service, 'if ($sifDb !== null)')
        && str_contains($service, 'LegacySummaryRecoveryService('),
];
foreach (['manual-course', 'manual-gift', 'manual-group', 'manual-pack',
          'redsys-course', 'redsys-gift', 'redsys-group', 'redsys-pack'] as $type) {
    $code = $read('process-' . $type . '.php');
    $checks[$type . ' separate WEB writer'] =
        str_contains($code, 'Uc047LegacyWebWriterConnection::open($config, $legacyDb)');
    $checks[$type . ' journal identity'] =
        str_contains($code, '$sifDb,')
        && str_contains($code, 'legacy_summary_projection');
    $checks[$type . ' explicit opt-in'] =
        str_contains($code, '$syncLegacy');
}
$failed = array_keys(array_filter($checks, static fn(bool $yes): bool => !$yes));
echo json_encode([
    'status' => $failed === [] ? 'STATIC_READY_RUNTIME_PENDING' : 'NO_GO',
    'checks' => $checks, 'failed' => $failed, 'executed_php_scripts' => false,
    'mysql_tested' => false, 'http_tested' => false, 'deploy_allowed' => false
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
