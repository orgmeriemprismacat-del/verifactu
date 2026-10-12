<?php

declare(strict_types=1);

// Safe local custody regression. Never uses PDO, MySQL, AEAT, invoices,
// migrations or application storage. All files are temporary and synthetic.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/Contract/DocumentStorageWriterInterface.php';
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/PrivateDocumentWriter.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrivateDocumentWriter;

$passed = 0;
$skipped = 0;
$assert = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAILED ' . $label);
    }
    ++$passed;
    echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (int $code, callable $call, string $label) use ($assert): void {
    try {
        $call();
    } catch (SifException $exception) {
        $assert($exception->getCode() === $code, $label);
        return;
    }
    throw new RuntimeException('Expected SifException ' . $code . ' for ' . $label);
};
$removeTree = static function (string $path) use (&$removeTree): void {
    if (is_file($path) || is_link($path)) {
        unlink($path);
        return;
    }
    if (is_dir($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $child) {
            $removeTree($path . DIRECTORY_SEPARATOR . $child);
        }
        rmdir($path);
    }
};

$root = sys_get_temp_dir() . '/sif-immutable-pdf-'
    . bin2hex(random_bytes(8));
if (!mkdir($root, 0700, true)) {
    throw new RuntimeException('Could not create isolated custody test root');
}

try {
    $writer = new PrivateDocumentWriter($root);
    $key = 'factures/00000000-0000-4000-8000-000000000001/pdf/v1-job.pdf';
    $bytes = "%PDF-1.4\nFactura synthetic À\n%%EOF\n";

    $assert($writer->readVerifiedIfExists($key) === null, 'missing target returns null');
    $first = $writer->writeVerified($key, $bytes);
    $assert($first['reused'] === false, 'first publication is immutable');
    $actual = $writer->readVerifiedIfExists($key);
    $assert(is_array($actual) && $actual['contents'] === $bytes
        && $actual['hash'] === hash('sha256', $bytes) && $actual['reused'] === true,
        'read back exact bytes and SHA-256');
    $repeat = $writer->writeVerified($key, $bytes);
    $assert($repeat['reused'] === true && $repeat['hash'] === $first['hash'],
        'same bytes reuse immutable key');

    $reject(409, static fn () => $writer->writeVerified(
        $key, "%PDF-1.4\nDifferent bytes\n%%EOF\n"
    ), 'different contents cannot overwrite original');
    $reject(422, static fn () => $writer->readVerifiedIfExists('../escape.pdf'),
        'traversal path forbidden');

    $physical = $root . '/' . $key;
    if (DIRECTORY_SEPARATOR === '/') {
        $assert((fileperms($physical) & 0777) === 0600, 'private file mode 0600');
        $assert((fileperms(dirname($physical)) & 0777) === 0700,
            'private directory mode 0700');

        $alias = $root . '/factures/alias';
        if (!symlink(dirname(dirname($physical)), $alias)) {
            throw new RuntimeException('Symlink fixture unavailable on POSIX host');
        }
        $reject(403, static fn () => $writer->readVerifiedIfExists(
            'factures/alias/pdf/v1-job.pdf'
        ), 'reject symlinked parent on read');
        $reject(403, static fn () => $writer->writeVerified(
            'factures/alias/pdf/new.pdf', $bytes
        ), 'reject symlinked parent on write');

        $direct = $root . '/factures/direct-file.pdf';
        if (!symlink($physical, $direct)) {
            throw new RuntimeException('Symlink target fixture unavailable');
        }
        $reject(403, static fn () => $writer->readVerifiedIfExists(
            'factures/direct-file.pdf'
        ), 'reject symlinked target');
    } else {
        $skipped += 5;
        echo '[SKIP] POSIX file permissions and symlink assertions (Windows)' . PHP_EOL;
    }

    $assert(file_get_contents($physical) === $bytes,
        'original bytes remain unchanged after rejected operations');
    echo "RESULT: {$passed} passed, {$skipped} skipped, 0 failed"
        . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, '[FAIL] ' . $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $removeTree($root);
}
