<?php

declare(strict_types=1);

require __DIR__ . '/RunIdentity.php';

use Prisma\Sif\Tools\Uc082\RunIdentity;

if (PHP_SAPI !== 'cli' || ($argc !== 4 && $argc !== 5)) {
    fwrite(STDERR, "Usage: php inspect-run.php manifest.json sif-snapshot.json web-snapshot.json [previous-fingerprint.json]\n");
    exit(2);
}
try {
    $data = [];
    for ($i = 1; $i < $argc; $i++) {
        if (!is_file($argv[$i]) || !is_readable($argv[$i]) || is_link($argv[$i])
            || filesize($argv[$i]) > 5_000_000) {
            throw new InvalidArgumentException('Missing, unsafe or oversized input');
        }
        $bytes = file_get_contents($argv[$i]);
        if (!is_string($bytes) || $bytes === '') {
            throw new InvalidArgumentException('Empty input');
        }
        $data[] = $bytes;
    }
    $manifest = json_decode($data[0], true, 64, JSON_THROW_ON_ERROR);
    $previous = isset($data[3]) ? json_decode($data[3], true, 64, JSON_THROW_ON_ERROR) : null;
    if (!is_array($manifest) || (isset($data[3]) && !is_array($previous))) {
        throw new InvalidArgumentException('Invalid metadata JSON');
    }
    $result = (new RunIdentity())->inspect($manifest, $data[1], $data[2], $previous);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    // A diagnostic NEVER gives a functional GO. Conflicts and partial exports are NO-GO too.
    exit($result['status'] === 'CONFLICT_DIFFERENT_INPUT_SAME_KEY' ? 1 : 3);
} catch (Throwable $exception) {
    // Inputs may be sensitive. Never log paths, raw JSON or exception messages.
    fwrite(STDERR, "UC082_INVALID_OR_INCOMPLETE_INPUT\n");
    exit(2);
}
