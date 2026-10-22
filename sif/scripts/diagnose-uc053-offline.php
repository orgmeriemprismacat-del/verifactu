<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;

// CLI-only. Data is read from stdin; no database, network, secrets or writes.
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "Usage: php sif/scripts/diagnose-uc053-offline.php < scoped-snapshot.json\n");
    exit(2);
}
try {
    $raw = stream_get_contents(STDIN, 5_000_001);
    if ($raw === false || strlen($raw) > 5_000_000) {
        throw new InvalidArgumentException('Input missing or too large');
    }
    $snapshot = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($snapshot)) {
        throw new InvalidArgumentException('Input must be an object');
    }
    $result = (new LegacyDivergenceSnapshotInspector())->inspect($snapshot);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    // NO-GO is intentional: reference comparisons cannot prove UC-053 resolved.
    exit(3);
} catch (Throwable $e) {
    fwrite(STDERR, 'UC053_INVALID_SNAPSHOT: ' . $e->getMessage() . "\n");
    exit(2);
}
