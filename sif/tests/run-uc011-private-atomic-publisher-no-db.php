<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentPrivateAtomicPublisher as Writer;

if (PHP_SAPI !== 'cli') exit(2);
if (($argv[1] ?? null) === '--child') {
    try {
        Writer::publish((string)($argv[2] ?? ''), str_repeat((string)($argv[3] ?? ''), 200000));
        exit(0);
    } catch (RuntimeException $error) {
        exit($error->getMessage() === 'IMMUTABLE_BATCH_CONFLICT' ? 11 : 12);
    }
}
$root = sys_get_temp_dir() . '/uc011_atomic_' . bin2hex(random_bytes(7));
if (!mkdir($root, 0700)) exit(2);
$passed = 0; $failed = 0;
$check = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "PASS {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "FAIL {$name}: {$error->getMessage()}\n"; }
};
$same = static function (mixed $a, mixed $b): void {
    if ($a !== $b) throw new RuntimeException('ASSERTION_FAILED');
};
$reject = static function (callable $fn, string $expected): void {
    try { $fn(); } catch (RuntimeException $error) {
        if ($error->getMessage() === $expected) return;
        throw $error;
    }
    throw new RuntimeException('EXPECTED_' . $expected);
};
$clean = static function () use ($root): void {
    foreach (scandir($root) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $path = $root . '/' . $name;
        if (is_file($path) || is_link($path)) unlink($path);
    }
    rmdir($root);
};
try {
    $check('new-file-content-and-private-permissions', static function () use ($root, $same): void {
        $path = $root . '/first'; Writer::publish($path, "hello\n");
        clearstatcache(true, $path);
        $same(file_get_contents($path), "hello\n");
        $same(fileperms($path) & 0077, 0);
    });
    $check('existing-output-is-never-replaced', static function () use ($root, $same, $reject): void {
        $path = $root . '/first'; $old = hash_file('sha256', $path);
        $reject(static fn () => Writer::publish($path, 'different'), 'IMMUTABLE_BATCH_CONFLICT');
        $same(hash_file('sha256', $path), $old);
    });
    $check('preexisting-output-symlink-is-not-followed', static function () use ($root, $same, $reject): void {
        $source = $root . '/untouched'; $link = $root . '/symlink';
        file_put_contents($source, 'source'); symlink($source, $link);
        try {
            $reject(static fn () => Writer::publish($link, 'changed'), 'IMMUTABLE_BATCH_CONFLICT');
            $same(file_get_contents($source), 'source');
        } finally { unlink($link); }
    });
    $check('empty-file-can-only-be-created-once', static function () use ($root, $same, $reject): void {
        $path = $root . '/empty'; Writer::publish($path, '');
        $same(filesize($path), 0);
        $reject(static fn () => Writer::publish($path, 'x'), 'IMMUTABLE_BATCH_CONFLICT');
    });
    $check('large-content-is-exact', static function () use ($root, $same): void {
        $body = str_repeat('abcdef0123456789', 140000); $path = $root . '/large';
        Writer::publish($path, $body);
        $same(hash_file('sha256', $path), hash('sha256', $body));
    });
    $check('existing-directory-is-never-replaced', static function () use ($root, $reject): void {
        $reject(static fn () => Writer::publish($root, 'bytes'), 'IMMUTABLE_BATCH_CONFLICT');
    });
    $check('missing-parent-fails-closed', static function () use ($root, $reject): void {
        $reject(static fn () => Writer::publish($root . '/missing/file', 'bytes'), 'PRIVATE_OUTPUT_FAILED');
    });
    $check('eight-racing-different-writers-have-one-winner', static function () use ($root, $same): void {
        if (!function_exists('proc_open')) throw new RuntimeException('PROC_OPEN_REQUIRED');
        $target = $root . '/race'; $workers = []; $allowed = [];
        for ($i = 1; $i <= 8; $i++) {
            $body = str_repeat((string)$i, 200000);
            $allowed[] = hash('sha256', $body);
            $proc = proc_open([PHP_BINARY, __FILE__, '--child', $target, (string)$i],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($proc)) throw new RuntimeException('PROC_START_FAILED');
            fclose($pipes[0]); $workers[] = [$proc, $pipes];
        }
        $winners = 0; $conflicts = 0;
        foreach ($workers as [$proc, $pipes]) {
            stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            $result = proc_close($proc);
            if ($result === 0) $winners++;
            elseif ($result === 11) $conflicts++;
            else throw new RuntimeException('UNEXPECTED_EXIT_' . $result);
        }
        $same([$winners, $conflicts], [1, 7]);
        if (!in_array(hash_file('sha256', $target), $allowed, true)) {
            throw new RuntimeException('RACE_CONTENT_CORRUPTED');
        }
        foreach (scandir($root) ?: [] as $name) {
            if (str_contains($name, '.tmp.')) throw new RuntimeException('TEMP_LEAK');
        }
    });
} finally { $clean(); }
echo json_encode(['suite' => 'UC011_PRIVATE_ATOMIC_PUBLISHER',
    'passed' => $passed, 'failed' => $failed, 'mysql' => 'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($failed === 0 && $passed === 8 ? 0 : 1);
