<?php

declare(strict_types=1);

// UC-011 review-only offline candidate inventory, never a fiscal importer.
// Usage:
// php sif/scripts/preview-uc011-rectification-candidates.php /private/r-rows.json [--after-id=0] [--limit=100]
// Input: {"invoices":[...gestio.factures...],"sif_origins":[...SIF source+UUID+number...]}
// Keep source data in private storage outside the repository and HTTP roots.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalRectificationCandidateIndex;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
try {
    if ($argc < 2 || $argc > 4 || !is_string($argv[1]) || trim($argv[1]) === '') {
        throw new RuntimeException('INVALID_ARGUMENTS');
    }
    $opts = ['after-id' => 0, 'limit' => 100];
    foreach (array_slice($argv, 2) as $arg) {
        if (!preg_match('/^--(after-id|limit)=(\d{1,10})$/D', $arg, $matches)) {
            throw new RuntimeException('INVALID_PAGE');
        }
        $n = filter_var($matches[2], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $matches[1] === 'limit' ? 1 : 0,
                          'max_range' => $matches[1] === 'limit' ? 500 : 2147483647],
        ]);
        if ($n === false) throw new RuntimeException('INVALID_PAGE');
        $opts[$matches[1]] = $n;
    }
    $input = realpath($argv[1]);
    $repository = realpath(dirname(__DIR__, 2));
    $public = realpath(dirname(__DIR__) . '/public');
    if ($input === false || !is_file($input) || !is_readable($input) || is_link($argv[1])
        || ($repository !== false && str_starts_with($input, $repository . DIRECTORY_SEPARATOR))
        || ($public !== false && str_starts_with($input, $public . DIRECTORY_SEPARATOR))
        || filesize($input) === false || filesize($input) > 64 * 1024 * 1024) {
        throw new RuntimeException('INVALID_PRIVATE_INPUT');
    }
    $raw = file_get_contents($input);
    if ($raw === false) throw new RuntimeException('INVALID_PRIVATE_INPUT');
    $bundle = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($bundle) || !array_is_list($bundle['invoices'] ?? null)
        || !array_is_list($bundle['sif_origins'] ?? null)
        || (array_key_exists('sif_rectifications', $bundle)
            && !array_is_list($bundle['sif_rectifications']))) {
        throw new RuntimeException('INVALID_SOURCE_BUNDLE');
    }
    $result = (new HistoricalRectificationCandidateIndex())->inspect(
        $bundle['invoices'], $bundle['sif_origins'], $opts['after-id'], $opts['limit'],
        $bundle['sif_rectifications'] ?? null
    );
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    exit(0);
} catch (Throwable $e) {
    // Never echo private input, path, PII, raw exceptions or source SQL.
    echo json_encode(['ok' => false, 'read_only' => true, 'ready_for_import' => false,
        'error_code' => 'UC011_CANDIDATE_PREVIEW_REJECTED'], JSON_THROW_ON_ERROR), "\n";
    exit(2);
}
