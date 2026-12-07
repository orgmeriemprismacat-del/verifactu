<?php

declare(strict_types=1);

// UC-007 / dependency UC-078. Only synthetic private temporary files.
// No PDO, MySQL, web requests, SMTP, AEAT, invoice issuance or flags.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/PrivateDocumentStore.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrivateDocumentStore;

$pass = 0;
$fail = 0;
$check = static function (string $label, callable $call) use (&$pass, &$fail): void {
    try { $call(); ++$pass; echo "PASS {$label}\n"; }
    catch (Throwable $error) {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
};
$equal = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) { throw new RuntimeException('Result does not match'); }
};
$reject = static function (int $status, callable $call): void {
    try { $call(); }
    catch (SifException $error) {
        if ($error->getCode() === $status) { return; }
        throw new RuntimeException('Expected ' . $status . ', got ' . $error->getCode());
    }
    throw new RuntimeException('Call unexpectedly succeeded; expected ' . $status);
};
$removeTree = static function (string $root) use (&$removeTree): void {
    if (is_link($root) || is_file($root)) { unlink($root); return; }
    if (!is_dir($root)) { return; }
    foreach (array_diff(scandir($root) ?: [], ['.', '..']) as $child) {
        $removeTree($root . DIRECTORY_SEPARATOR . $child);
    }
    rmdir($root);
};
$base = sys_get_temp_dir() . '/sif-uc007-private-store-' . bin2hex(random_bytes(10));
$root = $base . '/custody';
$outside = $base . '/outside';
$links = $base . '/links';
foreach ([$root . '/nested', $outside, $links] as $path) {
    if (!mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Could not prepare isolated private fixture');
    }
}
$contents = "%PDF-1.4\nSynthetic PDF UC-078\n%%EOF\n";
$hash = hash('sha256', $contents);
file_put_contents($root . '/real.pdf', $contents);
file_put_contents($root . '/nested/real.pdf', $contents);
file_put_contents($outside . '/other.pdf', $contents);
file_put_contents($root . '/empty.pdf', '');
$store = new PrivateDocumentStore($root);
try {
    $check('ordinary relative file retains original bytes', static fn () => $equal(
        $contents, $store->readVerified('real.pdf', $hash)
    ));
    $check('nested real file remains readable', static fn () => $equal(
        $contents, $store->readVerified('nested/real.pdf', $hash)
    ));
    $check('ordinary absolute path within root remains readable', static fn () => $equal(
        $contents, $store->readVerified($root . '/real.pdf', $hash)
    ));
    $check('uppercase normalized hash stays supported', static fn () => $equal(
        $contents, $store->readVerified('real.pdf', ' ' . strtoupper($hash) . ' ')
    ));
    $check('mismatched hash rejects bytes', static fn () => $reject(409,
        static fn () => $store->readVerified('real.pdf', str_repeat('0', 64))
    ));
    $check('zero length is unavailable, even with matching hash', static fn () => $reject(503,
        static fn () => $store->readVerified('empty.pdf', hash('sha256', ''))
    ));
    $check('absent file remains unavailable', static fn () => $reject(503,
        static fn () => $store->readVerified('missing.pdf', $hash)
    ));
    $check('external absolute file is rejected', static fn () => $reject(403,
        static fn () => $store->readVerified($outside . '/other.pdf', $hash)
    ));

    if (DIRECTORY_SEPARATOR === '/' && function_exists('symlink')) {
        foreach ([
            [$root . '/alias.pdf', $root . '/real.pdf'],
            [$root . '/nested-alias', $root . '/nested'],
            [$root . '/external-alias.pdf', $outside . '/other.pdf'],
            [$root . '/external-dir-alias', $outside],
            [$root . '/dangling.pdf', $root . '/does-not-exist.pdf'],
            [$links . '/root-alias', $root],
        ] as [$alias, $target]) {
            if (!@symlink($target, $alias)) {
                throw new RuntimeException('Symlink fixture unavailable in POSIX test');
            }
        }
        $check('internal file symlink with matching SHA rejected', static fn () => $reject(403,
            static fn () => $store->readVerified('alias.pdf', $hash)
        ));
        $check('internal directory symlink with matching SHA rejected', static fn () => $reject(403,
            static fn () => $store->readVerified('nested-alias/real.pdf', $hash)
        ));
        $check('absolute path through internal directory symlink rejected', static fn () => $reject(403,
            static fn () => $store->readVerified($root . '/nested-alias/real.pdf', $hash)
        ));
        $check('external file symlink rejected', static fn () => $reject(403,
            static fn () => $store->readVerified('external-alias.pdf', $hash)
        ));
        $check('external directory symlink rejected', static fn () => $reject(403,
            static fn () => $store->readVerified('external-dir-alias/other.pdf', $hash)
        ));
        $check('dangling symlink rejected rather than followed', static fn () => $reject(403,
            static fn () => $store->readVerified('dangling.pdf', $hash)
        ));
        $check('absolute outside-root symlink back inside custody rejected', static fn () => $reject(403,
            static fn () => $store->readVerified($links . '/root-alias/real.pdf', $hash)
        ));
        $check('reject symlink ancestor even across dot dot segments', static fn () => $reject(403,
            static fn () => $store->readVerified('nested-alias/../real.pdf', $hash)
        ));
        $check('rejected aliases have not changed immutable originals', static fn () => $equal(
            $contents, file_get_contents($root . '/real.pdf')
        ));
    } else {
        echo "SKIP symlink cases on platforms lacking POSIX symbolic links\n";
    }
    echo "UC007 private storage: {$pass} PASS, {$fail} FAIL\n";
    exit($fail === 0 && $pass >= 8 ? 0 : 1);
} finally {
    $removeTree($base);
}
