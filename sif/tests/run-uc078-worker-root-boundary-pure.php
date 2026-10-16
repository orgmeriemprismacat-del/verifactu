<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrivateDocumentRootGuard;

$root = sys_get_temp_dir() . '/sif-uc078-root-' . bin2hex(random_bytes(8));
$public = $root . '/public';
$insidePublic = $public . '/documents';
$private = $root . '/private/documents';
$prefixSibling = $root . '/public-backup/documents';

foreach ([$insidePublic, $private, $prefixSibling] as $directory) {
    if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create synthetic test fixture');
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $name, callable $operation) use (&$passed, &$failed): void {
    try {
        $operation();
        ++$passed;
        echo 'PASS ' . $name . PHP_EOL;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL);
    }
};
$expectError = static function (string $class, ?int $code, callable $operation): void {
    try {
        $operation();
    } catch (Throwable $error) {
        if ($error instanceof $class && ($code === null || $error->getCode() === $code)) {
            return;
        }
        throw new RuntimeException('Unexpected exception: ' . $error::class . '/' . $error->getCode());
    }
    throw new RuntimeException('Expected error was not thrown');
};

try {
    $check('private sibling is allowed', static fn () => PrivateDocumentRootGuard::assertOutsidePublic($private, $public));
    $check('similar-name sibling is allowed', static fn () => PrivateDocumentRootGuard::assertOutsidePublic($prefixSibling, $public));
    $check('exact public root is rejected', static fn () => $expectError(
        SifException::class, 409, static fn () => PrivateDocumentRootGuard::assertOutsidePublic($public, $public)
    ));
    $check('public descendant is rejected', static fn () => $expectError(
        SifException::class, 409, static fn () => PrivateDocumentRootGuard::assertOutsidePublic($insidePublic, $public)
    ));
    $check('missing private root is rejected', static fn () => $expectError(
        RuntimeException::class, null, static fn () => PrivateDocumentRootGuard::assertOutsidePublic($root . '/missing', $public)
    ));
    $check('missing public root is rejected', static fn () => $expectError(
        RuntimeException::class, null, static fn () => PrivateDocumentRootGuard::assertOutsidePublic($private, $root . '/missing-public')
    ));

    if (DIRECTORY_SEPARATOR !== '\\' && function_exists('symlink')) {
        $alias = $root . '/alias-to-public';
        if (!@symlink($insidePublic, $alias)) {
            fwrite(STDERR, 'SKIP symlink fixture (not permitted)' . PHP_EOL);
        } else {
            $check('symlink into public is rejected', static fn () => $expectError(
                SifException::class, 409, static fn () => PrivateDocumentRootGuard::assertOutsidePublic($alias, $public)
            ));
        }
    }

    $check('worker guard executes before database or rendering', static function (): void {
        $source = file_get_contents(dirname(__DIR__) . '/scripts/run-document-worker.php');
        if (!is_string($source)) {
            throw new RuntimeException('Worker source is missing');
        }
        $guard = strpos($source, 'PrivateDocumentRootGuard::assertOutsidePublic(');
        $db = strpos($source, 'ConnectionFactory::make(');
        $worker = strpos($source, 'new FiscalDocumentJobProcessor(');
        if ($guard === false || $db === false || $worker === false || !($guard < $db && $db < $worker)) {
            throw new RuntimeException('Worker custody guard must precede DB and processing');
        }
    });
} finally {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $path = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($root);
}

echo 'UC-078 worker root boundary: ' . $passed . ' PASS, ' . $failed . ' FAIL' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
