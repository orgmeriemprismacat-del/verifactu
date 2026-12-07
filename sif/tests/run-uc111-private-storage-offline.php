<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FilesystemNovicePromotionPrivateEvidenceStorage;

$passed = 0;
$failed = 0;
$skipped = 0;
$run = static function (string $name, callable $test) use (&$passed, &$failed, &$skipped): void {
    try {
        if ($test() === 'SKIP') {
            echo "[SKIP] {$name} (platform support absent)\n";
            ++$skipped;
            return;
        }
        echo "[PASS] {$name}\n";
        ++$passed;
    } catch (Throwable $error) {
        echo "[FAIL] {$name}: " . $error->getMessage() . "\n";
        ++$failed;
    }
};
$require = static function (bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
};
$rejects = static function (int $httpCode, callable $call) use ($require): void {
    try {
        $call();
    } catch (SifException $error) {
        $require($error->getCode() === $httpCode, 'wrong conflict/status code ' . $error->getCode());
        return;
    }
    throw new RuntimeException('expected SIF exception ' . $httpCode);
};

$root = sys_get_temp_dir() . '/uc111-immutable-fixture-' . bin2hex(random_bytes(8));
$outside = sys_get_temp_dir() . '/uc111-immutable-outside-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($outside, 0700);
$source = $root . '/source';
file_put_contents($source, "private academic evidence\n");
$bytes = filesize($source);
$hash = hash_file('sha256', $source);
$ref1 = 'novice-evidence/12345678-1234-4234-8234-123456789abc.bin';
$ref2 = 'novice-evidence/12345678-1234-4234-8234-123456789abd.bin';
$ref3 = 'novice-evidence/12345678-1234-4234-8234-123456789abe.bin';
$path1 = $root . '/' . $ref1;
$path2 = $root . '/' . $ref2;
$path3 = $root . '/' . $ref3;
$store = new FilesystemNovicePromotionPrivateEvidenceStorage($root);
$write = static fn (string $ref) => $store->putPrivate($source, $ref, 'application/pdf', $hash, $bytes);

try {
    $run('invalid reference is rejected before writing', static function () use ($write, $rejects): void {
        $rejects(422, static fn () => $write('../out.bin'));
    });
    $run('wrong expected checksum fails closed', static function () use ($store, $source, $ref1, $bytes, $rejects): void {
        $rejects(409, static fn () => $store->putPrivate($source, $ref1, 'application/pdf', str_repeat('0', 64), $bytes));
    });
    $run('creates private directory and immutable 0600 file', static function () use ($write, $ref1, $path1, $hash, $root, $require): void {
        $write($ref1);
        $require(is_file($path1) && hash_file('sha256', $path1) === $hash, 'incorrect stored bytes');
        $require((fileperms($path1) & 0777) === 0600, 'unsafe object mode');
        $require((fileperms($root . '/novice-evidence') & 0777) === 0700, 'unsafe directory mode');
    });
    $run('idempotent replay preserves inode', static function () use ($write, $ref1, $path1, $require): void {
        $before = fileinode($path1);
        $write($ref1);
        clearstatcache(true, $path1);
        $require(fileinode($path1) === $before, 'idempotent retry rewrote stored inode');
    });
    $run('conflicting snapshot never overwrites', static function () use ($store, $root, $ref1, $path1, $hash, $rejects, $require): void {
        $other = $root . '/other';
        file_put_contents($other, 'different evidence bytes');
        $rejects(409, static fn () => $store->putPrivate($other, $ref1, 'application/pdf', hash_file('sha256', $other), filesize($other)));
        $require(hash_file('sha256', $path1) === $hash, 'stored bytes changed');
    });
    $run('symbolic-link destination never followed', static function () use ($write, $ref2, $path2, $outside, $require, $rejects) {
        $other = $outside . '/private';
        file_put_contents($other, 'protected outside');
        if (!function_exists('symlink') || !@symlink($other, $path2)) return 'SKIP';
        $rejects(409, static fn () => $write($ref2));
        $require(file_get_contents($other) === 'protected outside', 'external target modified');
    });
    $run('restricted deletion never follows a symlink', static function () use ($store, $ref2, $path2, $outside, $rejects, $require) {
        if (!is_link($path2)) return 'SKIP';
        $rejects(409, static fn () => $store->deletePrivate($ref2));
        $require(file_get_contents($outside . '/private') === 'protected outside', 'external target deleted');
        unlink($path2);
    });
    $run('delete is scoped and idempotent', static function () use ($store, $write, $ref1, $ref2, $path1, $path2, $require): void {
        $write($ref2);
        $store->deletePrivate($ref1);
        $store->deletePrivate($ref1);
        $require(!file_exists($path1) && is_file($path2), 'deleted wrong object or left deleted object');
    });
    $run('world-readable directory fails closed', static function () use ($root, $write, $ref3, $rejects): void {
        chmod($root . '/novice-evidence', 0755);
        try {
            $rejects(409, static fn () => $write($ref3));
        } finally {
            chmod($root . '/novice-evidence', 0700);
        }
    });
    $run('private directory symlink fails closed', static function () use ($root, $outside, $store, $source, $ref3, $hash, $bytes, $rejects) {
        $directory = $root . '/novice-evidence';
        foreach (glob($directory . '/*') ?: [] as $entry) unlink($entry);
        rmdir($directory);
        if (!function_exists('symlink') || !@symlink($outside, $directory)) {
            mkdir($directory, 0700);
            return 'SKIP';
        }
        try {
            $rejects(409, static fn () => $store->putPrivate($source, $ref3, 'application/pdf', $hash, $bytes));
        } finally {
            unlink($directory);
            mkdir($directory, 0700);
        }
    });
    $run('two competing writers cannot overwrite the winner', static function () use ($root, $store, $source, $ref3, $path3, $hash, $bytes, $require) {
        if (!function_exists('pcntl_fork') || !function_exists('pcntl_waitpid')) return 'SKIP';
        $alternative = $root . '/competitor';
        file_put_contents($alternative, 'competing immutable evidence');
        $alternativeHash = hash_file('sha256', $alternative);
        $pid = pcntl_fork();
        if ($pid === -1) throw new RuntimeException('pcntl_fork failed');
        if ($pid === 0) {
            try {
                $store->putPrivate($source, $ref3, 'application/pdf', $hash, $bytes);
                exit(0);
            } catch (SifException $error) {
                exit($error->getCode() === 409 ? 9 : 8);
            }
        }
        $otherStatus = null;
        try {
            $store->putPrivate($alternative, $ref3, 'application/pdf', $alternativeHash, filesize($alternative));
            $otherStatus = 0;
        } catch (SifException $error) {
            $otherStatus = $error->getCode() === 409 ? 9 : 8;
        }
        pcntl_waitpid($pid, $status);
        $childStatus = pcntl_wexitstatus($status);
        $require(($childStatus === 0 && $otherStatus === 9) || ($childStatus === 9 && $otherStatus === 0), 'not exactly one winner, statuses ' . $childStatus . '/' . $otherStatus);
        $finalHash = hash_file('sha256', $path3);
        $require(in_array($finalHash, [$hash, $alternativeHash], true), 'collision corrupted stored bytes');
    });
} finally {
    // Fixture-only cleanup. No configured service directory or real evidence.
    foreach ([$root, $outside] as $dir) {
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') continue;
            $path = $dir . '/' . $name;
            if (is_dir($path) && !is_link($path)) {
                foreach (glob($path . '/*') ?: [] as $item) unlink($item);
                rmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}

echo "[UC111 private immutable storage] {$passed} passed, {$failed} failed, {$skipped} skipped\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
