<?php

declare(strict_types=1);

/**
 * UC-116 synthetic private-storage regressions; no MySQL/HTTP/SMTP/real PII.
 * Usage: php sif/tests/run-uc116-private-storage-pure.php
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;

$base = sys_get_temp_dir() . '/uc116-storage-test-' . bin2hex(random_bytes(8));
$private = $base . '/private';
$public = $base . '/public';
$outside = $base . '/outside';
mkdir($base, 0700);
mkdir($private, 0700);
mkdir($public, 0755);
mkdir($outside, 0700);
$source = $base . '/synthetic.pdf';
$secondSource = $base . '/second.pdf';
file_put_contents($source, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
file_put_contents($secondSource, "%PDF-1.4\n1 0 obj\n<< /Type /Pages >>\nendobj\n%%EOF\n");
$hash = hash_file('sha256', $source);
$size = filesize($source);
$ref = 'discount-evidence/12345678-1234-4234-8234-123456789abc.bin';
$ref2 = 'discount-evidence/12345678-1234-4234-8234-123456789abd.bin';
$passes = 0;
$failures = 0;

function uc116Case(string $name, callable $test): void
{
    global $passes, $failures;
    try {
        $test();
        echo "PASS {$name}\n";
        $passes++;
    } catch (Throwable $error) {
        echo "FAIL {$name}: {$error->getMessage()}\n";
        $failures++;
    }
}

function uc116Ok(bool $value, string $reason = 'unexpected outcome'): void
{
    if (!$value) throw new RuntimeException($reason);
}

function uc116Reject(callable $task, int $code): void
{
    try {
        $task();
    } catch (SifException $error) {
        uc116Ok($error->getCode() === $code, 'wrong fail-closed status ' . $error->getCode());
        return;
    }
    throw new RuntimeException('operation unexpectedly accepted');
}

function uc116Clean(string $folder): void
{
    if (!is_dir($folder) || is_link($folder)) return;
    foreach (scandir($folder) ?: [] as $file) {
        if ($file === '.' || $file === '..') continue;
        $path = $folder . DIRECTORY_SEPARATOR . $file;
        if (is_link($path) || is_file($path)) unlink($path);
        elseif (is_dir($path)) uc116Clean($path);
    }
    rmdir($folder);
}

try {
    $make = static fn (): DiscountEvidencePrivateStorage =>
        new DiscountEvidencePrivateStorage($private, $public, 1024, ['application/pdf']);
    uc116Case('reject private root inside DocumentRoot', static function () use ($public): void {
        $inside = $public . '/evidence';
        mkdir($inside, 0700);
        uc116Reject(static fn () => new DiscountEvidencePrivateStorage($inside, $public, 1024, ['application/pdf']), 503);
    });
    uc116Case('reject private root that encloses DocumentRoot', static function () use ($base, $public): void {
        uc116Reject(static fn () => new DiscountEvidencePrivateStorage($base, $public, 1024, ['application/pdf']), 503);
    });
    uc116Case('reject overly broad private root mode', static function () use ($base, $public): void {
        $permissive = $base . '/permissive';
        mkdir($permissive, 0755);
        uc116Reject(static fn () => new DiscountEvidencePrivateStorage($permissive, $public, 1024, ['application/pdf']), 403);
    });
    uc116Case('reject symlink private root', static function () use ($base, $private, $public): void {
        $link = $base . '/private-link';
        symlink($private, $link);
        uc116Reject(static fn () => new DiscountEvidencePrivateStorage($link, $public, 1024, ['application/pdf']), 503);
    });
    uc116Case('reject empty MIME allowlist', static function () use ($private, $public): void {
        uc116Reject(static fn () => new DiscountEvidencePrivateStorage($private, $public, 1024, []), 422);
    });
    uc116Case('reject script-compatible MIME policy', static function () use ($private, $public): void {
        uc116Reject(static fn () => new DiscountEvidencePrivateStorage($private, $public, 1024, ['text/html']), 422);
    });
    $storage = $make();
    uc116Case('reject traversal storage reference', static function () use ($storage, $source, $hash, $size): void {
        uc116Reject(static fn () => $storage->putVerified($source, 'discount-evidence/../outside.php', $hash, $size), 422);
    });
    uc116Case('reject malformed digest', static function () use ($storage, $source, $ref, $size): void {
        uc116Reject(static fn () => $storage->putVerified($source, $ref, 'bad', $size), 422);
    });
    uc116Case('reject wrong digest', static function () use ($storage, $source, $ref, $size): void {
        uc116Reject(static fn () => $storage->putVerified($source, $ref, str_repeat('f',64), $size), 409);
    });
    uc116Case('reject wrong expected size', static function () use ($storage, $source, $ref, $hash, $size): void {
        uc116Reject(static fn () => $storage->putVerified($source, $ref, $hash, $size+1), 409);
    });
    uc116Case('reject disallowed real MIME not filename extension', static function () use ($storage, $base, $ref): void {
        $html = $base . '/fake.pdf';
        file_put_contents($html, '<script>alert(1)</script>');
        uc116Reject(static fn () => $storage->putVerified($html, $ref, hash_file('sha256', $html), filesize($html)), 422);
    });
    uc116Case('reject empty file', static function () use ($storage, $base, $ref): void {
        $empty = $base . '/empty.pdf';
        file_put_contents($empty, '');
        uc116Reject(static fn () => $storage->putVerified($empty, $ref, hash_file('sha256', $empty), 1), 422);
    });
    uc116Case('reject oversized file', static function () use ($storage, $base, $ref): void {
        $large = $base . '/large.pdf';
        file_put_contents($large, "%PDF-1.5\n" . str_repeat('A', 1024));
        uc116Reject(static fn () => $storage->putVerified($large, $ref, hash_file('sha256', $large), filesize($large)), 422);
    });
    uc116Case('read-only source preflight exposes no public path', static function () use ($storage, $source, $hash, $size, $private): void {
        $metadata = $storage->inspectSource($source);
        uc116Ok($metadata['content_hash'] === $hash && $metadata['size_bytes'] === $size);
        uc116Ok($metadata['mime_type'] === 'application/pdf');
        uc116Ok(!is_dir($private . '/discount-evidence'), 'preflight must not create the storage folder');
    });
    uc116Case('valid synthetic PDF is stored under opaque reference', static function () use ($storage, $source, $ref, $hash, $size, $private): void {
        $meta = $storage->putVerified($source, $ref, $hash, $size);
        uc116Ok($meta['storage_ref'] === $ref && $meta['content_hash'] === $hash && $meta['mime_type'] === 'application/pdf');
        uc116Ok($meta['idempotency_reused'] === false && $meta['size_bytes'] === $size);
        uc116Ok(!str_contains(json_encode($meta), $private), 'physical path leaked');
        uc116Ok(!str_contains(json_encode($meta), 'http'), 'public URL leaked');
    });
    uc116Case('private root and object have restricted permissions', static function () use ($private, $ref): void {
        $folder = $private . '/discount-evidence';
        $path = $folder . '/' . basename($ref);
        uc116Ok(is_file($path) && (fileperms($folder)&0077) === 0 && (fileperms($path)&0077) === 0);
    });
    uc116Case('verified read returns metadata not sensitive bytes', static function () use ($storage, $ref, $hash, $size): void {
        $metadata = $storage->verifyPrivate($ref, $hash, $size);
        uc116Ok($metadata['content_hash'] === $hash && !array_key_exists('bytes', $metadata));
    });
    uc116Case('same reference + same content is idempotent', static function () use ($storage, $source, $ref, $hash, $size): void {
        uc116Ok($storage->putVerified($source, $ref, $hash, $size)['idempotency_reused'] === true);
    });
    uc116Case('same reference + different content cannot overwrite', static function () use ($storage, $secondSource, $ref): void {
        uc116Reject(static fn () => $storage->putVerified($secondSource, $ref, hash_file('sha256', $secondSource), filesize($secondSource)), 409);
    });
    uc116Case('mismatched metadata is blocked', static function () use ($storage, $ref, $size): void {
        uc116Reject(static fn () => $storage->verifyPrivate($ref, str_repeat('0',64), $size), 409);
    });
    uc116Case('tamper of private bytes is detected', static function () use ($storage, $private, $ref, $hash, $size): void {
        $file = $private . '/discount-evidence/' . basename($ref);
        file_put_contents($file, "%PDF-1.4\nCorrupted\n%%EOF\n");
        uc116Reject(static fn () => $storage->verifyPrivate($ref, $hash, $size), 409);
    });
    uc116Case('ref with symlink target is rejected', static function () use ($storage, $private, $ref2, $outside, $source, $hash, $size): void {
        $target = $private . '/discount-evidence/' . basename($ref2);
        $sentinel = $outside . '/sentinel';
        file_put_contents($sentinel, 'do-not-modify');
        symlink($sentinel, $target);
        uc116Reject(static fn () => $storage->putVerified($source, $ref2, $hash, $size), 403);
        uc116Ok(file_get_contents($sentinel) === 'do-not-modify');
        unlink($target);
    });
    uc116Case('symlink folder rejected before writing outside', static function () use ($private, $outside, $public, $source, $ref2, $hash, $size): void {
        $folder = $private . '/discount-evidence';
        uc116Clean($folder);
        symlink($outside, $folder);
        $storage = new DiscountEvidencePrivateStorage($private, $public, 1024, ['application/pdf']);
        uc116Reject(static fn () => $storage->putVerified($source, $ref2, $hash, $size), 403);
        uc116Ok(!file_exists($outside . '/' . basename($ref2)), 'escaped storage write');
        unlink($folder);
    });
    uc116Case('verified read never creates missing storage folder', static function () use ($storage, $private, $ref2, $hash, $size): void {
        $folder = $private . '/discount-evidence';
        uc116Ok(!file_exists($folder));
        uc116Reject(static fn () => $storage->verifyPrivate($ref2, $hash, $size), 503);
        uc116Ok(!file_exists($folder), 'read verification unexpectedly created a folder');
    });
    uc116Case('symlinked source file rejected', static function () use ($storage, $base, $source, $ref2, $hash, $size): void {
        $srcLink = $base . '/source-link.pdf';
        symlink($source, $srcLink);
        uc116Reject(static fn () => $storage->putVerified($srcLink, $ref2, $hash, $size), 503);
    });
} finally {
    uc116Clean($base);
}

echo "UC-116 private storage: {$passes} PASS / {$failures} FAIL (pure synthetic filesystem; no HTTP/DB)\n";
exit($failures === 0 && $passes > 0 ? 0 : 1);
