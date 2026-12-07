<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/inc/LegacyWebErrorLogger.php';

function expect(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

$base = sys_get_temp_dir() . '/prisma-web-log-' . bin2hex(random_bytes(8));
$missing = $base . '/missing/error-log-web.txt';
$privateDir = $base . '/logsWeb';
$privateFile = $privateDir . '/error-log-web.txt';
$failover = [];
try {
    LegacyWebErrorLogger::record('Error', '701', 'https://web-dev.prisma.cat/cursos/example', $missing,
        static function (string $message) use (&$failover): void { $failover[] = $message; });
    expect(count($failover) === 1 && str_contains($failover[0], 'Error. 701'), 'Must fall back without terminating');
    expect(!is_file($missing), 'Never create an unmanaged directory');

    expect(mkdir($privateDir, 0700, true), 'Cannot create private test directory');
    LegacyWebErrorLogger::record('Warning', "No disponible\nINJECTED", 'https://web-dev.prisma.cat/cursos/example', $privateFile,
        static function (string $message) use (&$failover): void { $failover[] = $message; });
    LegacyWebErrorLogger::record('Error', '711', 'https://web-dev.prisma.cat/cursos/example', $privateFile,
        static function (string $message) use (&$failover): void { $failover[] = $message; });
    $saved = (string) file_get_contents($privateFile);
    expect(count($failover) === 1, 'Writable file must not use fallback');
    expect(substr_count($saved, "\n") === 2, 'Both log entries must append exactly one line');
    expect(str_contains($saved, 'Warning. No disponible INJECTED'), 'Sanitize log newlines');
    expect(str_contains($saved, 'Error. 711'), 'Preserve original error code');
} finally {
    if (is_file($privateFile)) unlink($privateFile);
    if (is_dir($privateDir)) rmdir($privateDir);
    if (is_dir($base)) rmdir($base);
}

echo "LegacyWebErrorLogger OK\n";
