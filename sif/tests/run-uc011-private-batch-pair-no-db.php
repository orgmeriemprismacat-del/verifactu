<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentPrivateAtomicPublisher as FilePublisher;
use Prisma\Sif\Service\HistoricalStudentPrivateBatchPairPublisher as Pair;

if (PHP_SAPI !== 'cli') exit(2);
$body = static fn (string $tag): string => str_repeat($tag, 40000) . "\n";
$meta = static fn (string $payload): string => json_encode([
    'contract' => 'UC011-STUDENT-BATCH-V1', 'jsonl_sha256' => hash('sha256', $payload),
], JSON_THROW_ON_ERROR) . "\n";
if (($argv[1] ?? '') === '--child') {
    try {
        $directory = (string) ($argv[2] ?? '');
        $name = (string) ($argv[3] ?? '');
        $payload = $body((string) ($argv[4] ?? 'X'));
        $state = Pair::publishOrReuse($directory, $name, $payload, $meta($payload));
        exit(match ($state) {
            Pair::WRITTEN => 0, Pair::REUSED => 10, Pair::RECOVERED => 12,
            default => 13,
        });
    } catch (RuntimeException $error) {
        exit($error->getMessage() === 'IMMUTABLE_BATCH_CONFLICT' ? 11 : 13);
    }
}
$root = sys_get_temp_dir() . '/uc011_pair_' . bin2hex(random_bytes(7));
if (!mkdir($root, 0700)) exit(2);
$passed = 0; $failed = 0;
$assert = static function (bool $ok): void { if (!$ok) throw new RuntimeException('ASSERTION_FAILED'); };
$expect = static function (callable $fn, string $message): void {
    try { $fn(); } catch (RuntimeException $error) {
        if ($error->getMessage() === $message) return;
        throw $error;
    }
    throw new RuntimeException('MISSING_' . $message);
};
$check = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "PASS {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "FAIL {$name}: {$error->getMessage()}\n"; }
};
$directory = static function (string $suffix) use ($root): string {
    $path = $root . '/' . $suffix;
    if (!mkdir($path, 0700)) throw new RuntimeException('FIXTURE_MKDIR_FAILED');
    return $path;
};
$runWorkers = static function (string $dir, string $name, array $tags) use ($assert): array {
    if (!function_exists('proc_open')) throw new RuntimeException('PROC_OPEN_REQUIRED');
    $processes = [];
    foreach ($tags as $tag) {
        $process = proc_open([PHP_BINARY, __FILE__, '--child', $dir, $name, $tag],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('PROC_START_FAILED');
        fclose($pipes[0]);
        $processes[] = [$process, $pipes];
    }
    $exits = [];
    foreach ($processes as [$process, $pipes]) {
        stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exits[] = proc_close($process);
    }
    $assert(count($exits) === count($tags));
    return $exits;
};
$cleanup = static function (string $path) use (&$cleanup): void {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $cleanup($path . '/' . $item);
    }
    rmdir($path);
};
try {
    $check('write-private-pair-with-hashes', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('write'); $data = $body('A');
        $assert(Pair::publishOrReuse($dir, 'batch-000001', $data, $meta($data)) === Pair::WRITTEN);
        $assert(file_get_contents($dir . '/batch-000001.jsonl') === $data);
        $assert(file_get_contents($dir . '/batch-000001.manifest.json') === $meta($data));
        foreach (['batch-000001.jsonl', 'batch-000001.manifest.json', '.batch-000001.lock', '.batch-000001.intent.json'] as $name) {
            $assert((fileperms($dir . '/' . $name) & 0077) === 0);
        }
    });
    $check('exact-replay-is-reused', static function () use ($root, $body, $meta, $assert): void {
        $data = $body('A');
        $assert(Pair::publishOrReuse($root . '/write', 'batch-000001', $data, $meta($data)) === Pair::REUSED);
    });
    $check('interrupted-valid-jsonl-recovered-not-overwritten', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('recover'); $data = $body('B');
        Pair::publishOrReuse($dir, 'batch-000002', $data, $meta($data));
        unlink($dir . '/batch-000002.manifest.json'); // simulate crash after JSONL
        $before = hash_file('sha256', $dir . '/batch-000002.jsonl');
        $assert(Pair::publishOrReuse($dir, 'batch-000002', $data, $meta($data)) === Pair::RECOVERED);
        $assert(hash_file('sha256', $dir . '/batch-000002.jsonl') === $before);
        $assert(Pair::publishOrReuse($dir, 'batch-000002', $data, $meta($data)) === Pair::REUSED);
    });
    $check('different-interrupted-jsonl-is-a-hard-conflict', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('different'); $source = $body('C');
        Pair::publishOrReuse($dir, 'batch-000003', $source, $meta($source));
        unlink($dir . '/batch-000003.manifest.json');
        $other = $body('D');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000003', $other, $meta($other)), 'IMMUTABLE_BATCH_CONFLICT');
        $assert(file_get_contents($dir . '/batch-000003.jsonl') === $source);
        $assert(!file_exists($dir . '/batch-000003.manifest.json'));
    });
    $check('manifest-without-jsonl-is-not-recovered', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('meta-only'); $data = $body('E');
        Pair::publishOrReuse($dir, 'batch-000004', $data, $meta($data));
        unlink($dir . '/batch-000004.jsonl');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000004', $data, $meta($data)), 'IMMUTABLE_BATCH_CONFLICT');
    });
    $check('unmarked-legacy-jsonl-orphan-requires-review', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('no-intent'); $data = $body('L');
        FilePublisher::publish($dir . '/batch-000013.jsonl', $data);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000013', $data, $meta($data)), 'IMMUTABLE_BATCH_CONFLICT');
    });
    $check('intent-only-crash-resumes-the-same-snapshot', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('intent-only'); $data = $body('M');
        Pair::publishOrReuse($dir, 'batch-000014', $data, $meta($data));
        unlink($dir . '/batch-000014.jsonl');
        unlink($dir . '/batch-000014.manifest.json');
        $assert(Pair::publishOrReuse($dir, 'batch-000014', $data, $meta($data)) === Pair::RECOVERED);
        $assert(file_get_contents($dir . '/batch-000014.jsonl') === $data);
    });
    $check('complete-legacy-pair-without-intent-is-reusable', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('legacy-pair'); $data = $body('N');
        Pair::publishOrReuse($dir, 'batch-000015', $data, $meta($data));
        unlink($dir . '/.batch-000015.intent.json');
        $assert(Pair::publishOrReuse($dir, 'batch-000015', $data, $meta($data)) === Pair::REUSED);
        $assert(!file_exists($dir . '/.batch-000015.intent.json'));
    });
    $check('existing-manifest-mismatch-never-overwritten', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('meta-conflict'); $data = $body('F');
        Pair::publishOrReuse($dir, 'batch-000005', $data, $meta($data));
        $path = $dir . '/batch-000005.manifest.json';
        $before = hash_file('sha256', $path);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000005', $data, $meta($data) . 'x'), 'IMMUTABLE_BATCH_CONFLICT');
        $assert(hash_file('sha256', $path) === $before);
    });
    $check('symlinks-never-followed', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('links'); $source = $dir . '/protected';
        file_put_contents($source, 'original');
        foreach (['.batch-000006.lock', 'batch-000007.jsonl', 'batch-000008.manifest.json', '.batch-000012.intent.json'] as $target) {
            $link = $dir . '/' . $target;
            symlink($source, $link);
            $name = preg_match('/batch-[0-9]{6}/', $target, $m) ? $m[0] : 'batch-000006';
            $data = $body('G');
            try {
                $expect(static fn () => Pair::publishOrReuse($dir, $name, $data, $meta($data)), 'IMMUTABLE_BATCH_CONFLICT');
                $assert(file_get_contents($source) === 'original');
            } finally { unlink($link); }
        }
    });
    $check('invalid-batch-name-and-permissive-dir-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('invalid'); $data = $body('H');
        $expect(static fn () => Pair::publishOrReuse($dir, '../batch-000001', $data, $meta($data)), 'UNSAFE_PRIVATE_BATCH_DIRECTORY');
        chmod($dir, 0755);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000001', $data, $meta($data)), 'UNSAFE_PRIVATE_BATCH_DIRECTORY');
        chmod($dir, 0700);
    });
    $check('eight-same-payload-workers-write-once-then-reuse', static function () use ($directory, $runWorkers, $body, $meta, $assert): void {
        $dir = $directory('parallel-same');
        $codes = $runWorkers($dir, 'batch-000009', array_fill(0, 8, 'I'));
        $assert(count(array_filter($codes, static fn ($n) => $n === 0)) === 1);
        $assert(count(array_filter($codes, static fn ($n) => $n === 10)) === 7);
        $data = $body('I');
        $assert(file_get_contents($dir . '/batch-000009.jsonl') === $data);
        $assert(file_get_contents($dir . '/batch-000009.manifest.json') === $meta($data));
    });
    $check('eight-different-payload-workers-one-winner-seven-conflicts', static function () use ($directory, $runWorkers, $body, $meta, $assert): void {
        $dir = $directory('parallel-different');
        $tags = ['A','B','C','D','E','F','G','H'];
        $codes = $runWorkers($dir, 'batch-000010', $tags);
        $assert(count(array_filter($codes, static fn ($n) => $n === 0)) === 1);
        $assert(count(array_filter($codes, static fn ($n) => $n === 11)) === 7);
        $file = file_get_contents($dir . '/batch-000010.jsonl');
        $assert(in_array($file, array_map($body, $tags), true));
        $assert(file_get_contents($dir . '/batch-000010.manifest.json') === $meta($file));
    });
    $check('orphan-recovery-is-serialized-under-concurrency', static function () use ($directory, $runWorkers, $body, $meta, $assert): void {
        $dir = $directory('parallel-recovery'); $data = $body('K');
        Pair::publishOrReuse($dir, 'batch-000011', $data, $meta($data));
        unlink($dir . '/batch-000011.manifest.json');
        $codes = $runWorkers($dir, 'batch-000011', array_fill(0, 8, 'K'));
        $assert(count(array_filter($codes, static fn ($n) => $n === 12)) === 1);
        $assert(count(array_filter($codes, static fn ($n) => $n === 10)) === 7);
        $assert(file_get_contents($dir . '/batch-000011.manifest.json') === $meta($data));
    });
} finally { $cleanup($root); }
echo json_encode(['suite' => 'UC011_PRIVATE_BATCH_PAIR', 'passed' => $passed,
    'failed' => $failed, 'mysql' => 'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($passed === 14 && $failed === 0 ? 0 : 1);
