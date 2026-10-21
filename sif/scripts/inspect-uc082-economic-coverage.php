<?php

declare(strict_types=1);

/**
 * Offline ONLY: combines exported UC-082 status with UC-053 economic previews.
 * No PDO, HTTP, configuration, signer, scheduler or new fiscal operation.
 * Exit 3 always denotes diagnostic/NO-GO, even on complete advisory coverage.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if ($argc !== 1) {
    fwrite(STDERR, "Usage: php sif/scripts/inspect-uc082-economic-coverage.php < bundle.json\n");
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

try {
    $bytes = stream_get_contents(STDIN, 1_000_001);
    if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 1_000_000) {
        throw new InvalidArgumentException('Invalid input bytes');
    }
    $request = json_decode($bytes, true, 48, JSON_THROW_ON_ERROR);
    if (!is_array($request) || array_is_list($request)
        || array_diff(array_keys($request), ['run','scope_ids','proofs']) !== []
        || count($request) !== 3
        || !is_array($request['run'] ?? null)
        || !is_array($request['scope_ids'] ?? null)
        || !is_array($request['proofs'] ?? null)) {
        throw new InvalidArgumentException('Invalid bundle shape');
    }
    $view = (new \Prisma\Sif\Service\LegacyReconciliationEconomicCoverageGate())
        ->assess($request['run'], $request['scope_ids'], $request['proofs']);
    echo json_encode($view, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(3);
} catch (Throwable) {
    // Never echo input, source paths, DB errors, notes, or private content.
    fwrite(STDERR, "UC082_ECONOMIC_COVERAGE_INPUT_FAILED\n");
    exit(2);
}
