<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrivateDocumentStore;

$base = sys_get_temp_dir() . '/uc055-read-' . bin2hex(random_bytes(8));
if (!mkdir($base, 0700) || !mkdir($base . '/private', 0700)) {
    throw new RuntimeException('Could not create isolated UC-055 fixture');
}
$private = $base . '/private';
$files = ['document.pdf', 'empty.pdf', 'large.pdf', 'outside.pdf', 'outside-link.pdf'];
$count = 0;

$expectCode = static function (callable $action, int $code, string $label) use (&$count): void {
    try {
        $action();
        throw new RuntimeException($label . ' unexpectedly succeeded');
    } catch (SifException $error) {
        if ($error->getCode() !== $code) {
            throw new RuntimeException($label . ' returned unexpected code', 0, $error);
        }
    }
    ++$count;
};

try {
    $bytes = "%PDF-1.4\nSynthetic fiscal invoice\n%%EOF";
    file_put_contents($private . '/document.pdf', $bytes);
    file_put_contents($private . '/empty.pdf', '');
    file_put_contents($private . '/large.pdf', str_repeat('L', 1025));
    file_put_contents($base . '/outside.pdf', 'unrelated data');

    $store = new PrivateDocumentStore($private, 1024);
    $hash = hash('sha256', $bytes);
    if ($store->readVerified('document.pdf', $hash) !== $bytes) {
        throw new RuntimeException('Valid relative private document read did not return exact bytes');
    }
    ++$count;
    if ($store->readVerified($private . '/document.pdf', $hash) !== $bytes) {
        throw new RuntimeException('Valid absolute private document read did not return exact bytes');
    }
    ++$count;

    $expectCode(fn () => $store->readVerified('document.pdf', str_repeat('a', 64)), 409, 'Hash mismatch');
    $expectCode(fn () => $store->readVerified('empty.pdf', hash('sha256', '')), 503, 'Empty original');
    $expectCode(fn () => $store->readVerified('missing.pdf', $hash), 503, 'Missing original');
    $expectCode(fn () => $store->readVerified($base . '/outside.pdf', $hash), 403, 'Absolute escape');
    $expectCode(fn () => $store->readVerified('../outside.pdf', $hash), 403, 'Relative escape');
    $expectCode(fn () => $store->readVerified('document.pdf', 'invalid-hash'), 503, 'Invalid metadata');
    $expectCode(fn () => $store->readVerified('large.pdf', hash('sha256', str_repeat('L', 1025))), 503, 'Oversize');
    if (function_exists('symlink') && @symlink($base . '/outside.pdf', $private . '/outside-link.pdf')) {
        $expectCode(fn () => $store->readVerified('outside-link.pdf', $hash), 403, 'Symlink escape');
    }
} finally {
    foreach ($files as $file) {
        @unlink($private . '/' . $file);
    }
    @unlink($base . '/outside.pdf');
    @rmdir($private);
    @rmdir($base);
}

echo "UC-055 private original read: {$count}/{$count} PASS (no database)\n";
