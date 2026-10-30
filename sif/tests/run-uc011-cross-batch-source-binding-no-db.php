<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentPrivateBatchPairPublisher as Pair;

if (PHP_SAPI !== 'cli') exit(2);

$record = static fn (string $tag): string => json_encode([
    'contract' => 'UC011-STUDENT-HISTORY-V1',
    'student_key' => hash('sha256', 'UC011-SYNTHETIC-CONCURRENT|' . $tag),
    'read_only' => true,
    'ready_for_import' => false,
    'error_code' => 'STUDENT_RECONSTRUCTION_REVIEW_REQUIRED',
    'record_count' => 1,
    'issues' => ['INVALID_STUDENT_HISTORY'],
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
$manifest = static function (string $name, string $jsonl, string $source): string {
    return json_encode([
        'contract' => 'UC011-STUDENT-BATCH-V1',
        'source_fingerprint_sha256' => hash('sha256', 'UC011-SYNTHETIC-SOURCE|' . $source),
        'batch' => (int) substr($name, 6),
        'count' => 1,
        'jsonl_sha256' => hash('sha256', $jsonl),
        'read_only' => true,
        'ledger_written' => false,
        'fully_reconciled' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
};

if (($argv[1] ?? '') === '--child') {
    [$command, $dir, $name, $tag, $source] = array_pad(array_slice($argv, 1), 5, '');
    try {
        $data = $record($tag);
        $status = Pair::publishOrReuse($dir, $name, $data, $manifest($name, $data, $source));
        exit(in_array($status, [Pair::WRITTEN, Pair::REUSED, Pair::RECOVERED], true) ? 0 : 13);
    } catch (RuntimeException $e) {
        exit($e->getMessage() === 'IMMUTABLE_BATCH_CONFLICT' ? 11 : 13);
    }
}

$root = sys_get_temp_dir() . '/uc011_global_concurrency_' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) exit(2);
$passed = 0;
$failed = 0;
$assert = static function (bool $condition): void {
    if (!$condition) throw new RuntimeException('ASSERT_FAILED');
};
$run = static function (string $dir, array $tasks): array {
    $open = [];
    foreach ($tasks as [$name, $tag, $source]) {
        $proc = proc_open([PHP_BINARY, __FILE__, '--child', $dir, $name, $tag, $source],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('CHILD_START_FAILED');
        fclose($pipes[0]);
        $open[] = [$proc, $pipes];
    }
    $statuses = [];
    foreach ($open as [$proc, $pipes]) {
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $statuses[] = proc_close($proc);
    }
    return $statuses;
};
$test = static function (string $name, callable $callback) use (&$passed, &$failed): void {
    try { $callback(); $passed++; echo "PASS {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "FAIL {$name}\n"; }
};
$cleanup = static function (string $dir) use (&$cleanup): void {
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $path = $dir . '/' . $name;
        if (is_link($path) || is_file($path)) unlink($path);
        elseif (is_dir($path)) $cleanup($path);
    }
    rmdir($dir);
};
try {
    $test('same-source-parallel-distinct-batches-eventual-replay', static function () use (
        $root, $record, $manifest, $run, $assert
    ): void {
        $dir = $root . '/same'; mkdir($dir, 0700);
        $tasks = [];
        for ($i = 1; $i <= 8; $i++) {
            $tasks[] = ['batch-' . str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'S' . $i, 'SAME'];
        }
        $statuses = $run($dir, $tasks);
        $assert(count(array_filter($statuses, static fn ($s) => $s === 0)) >= 1);
        $assert(count(array_filter($statuses, static fn ($s) => $s !== 0 && $s !== 11)) === 0);
        foreach ($tasks as [$name, $tag, $source]) {
            $data = $record($tag);
            $state = Pair::publishOrReuse($dir, $name, $data, $manifest($name, $data, $source));
            $assert(in_array($state, [Pair::WRITTEN, Pair::REUSED], true));
            $assert(is_file($dir . '/' . $name . '.jsonl'));
            $assert(is_file($dir . '/' . $name . '.manifest.json'));
        }
        $binding = json_decode(file_get_contents($dir . '/.uc011-source-binding.json'), true, 32, JSON_THROW_ON_ERROR);
        $assert($binding['source_fingerprint_sha256'] === hash('sha256', 'UC011-SYNTHETIC-SOURCE|SAME'));
    });
    $test('different-source-parallel-distinct-batches-one-provenance-only', static function () use (
        $root, $run, $assert
    ): void {
        $dir = $root . '/different'; mkdir($dir, 0700);
        $tasks = [];
        for ($i = 1; $i <= 8; $i++) {
            $tasks[] = ['batch-' . str_pad((string) ($i + 10), 6, '0', STR_PAD_LEFT), 'D' . $i, 'DIFF' . $i];
        }
        $statuses = $run($dir, $tasks);
        $assert(count(array_filter($statuses, static fn ($s) => $s === 0)) === 1);
        $assert(count(array_filter($statuses, static fn ($s) => $s === 11)) === 7);
        $binding = json_decode(file_get_contents($dir . '/.uc011-source-binding.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifests = glob($dir . '/batch-*.manifest.json') ?: [];
        $assert(count($manifests) === 1);
        $published = json_decode(file_get_contents($manifests[0]), true, 32, JSON_THROW_ON_ERROR);
        $assert($published['source_fingerprint_sha256'] === $binding['source_fingerprint_sha256']);
    });
    $test('source-binding-symlink-rejected-before-batch-publication', static function () use (
        $root, $record, $manifest, $assert
    ): void {
        $dir = $root . '/symlink'; mkdir($dir, 0700);
        file_put_contents($dir . '/protected', 'unchanged');
        symlink($dir . '/protected', $dir . '/.uc011-source-binding.json');
        $name = 'batch-000041'; $data = $record('LINK');
        try {
            try {
                Pair::publishOrReuse($dir, $name, $data, $manifest($name, $data, 'LINK'));
                throw new RuntimeException('UNEXPECTED_SUCCESS');
            } catch (RuntimeException $error) {
                $assert($error->getMessage() === 'IMMUTABLE_BATCH_CONFLICT');
            }
            $assert(file_get_contents($dir . '/protected') === 'unchanged');
            $assert(!file_exists($dir . '/' . $name . '.jsonl'));
        } finally {
            unlink($dir . '/.uc011-source-binding.json');
        }
    });
} finally {
    $cleanup($root);
}
echo json_encode(['suite' => 'UC011_CROSS_BATCH_SOURCE_BINDING',
    'passed' => $passed, 'failed' => $failed, 'mysql' => 'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($passed === 3 && $failed === 0 ? 0 : 1);
