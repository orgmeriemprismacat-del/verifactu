<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrivateDocumentWriter;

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
    $check('private sibling is allowed', static fn () => new PrivateDocumentWriter($private, publicRoot: $public));
    $check('similar-name sibling is allowed', static fn () => new PrivateDocumentWriter($prefixSibling, publicRoot: $public));

    $check('private root containing HTTP root is rejected', static fn () => $expectError(
        SifException::class, 409, static fn () => new PrivateDocumentWriter($root, publicRoot: $public)
    ));

    $check('exact public root is rejected', static fn () => $expectError(
        SifException::class, 409, static fn () => new PrivateDocumentWriter($public, publicRoot: $public)
    ));
    $check('public descendant is rejected', static fn () => $expectError(
        SifException::class, 409, static fn () => new PrivateDocumentWriter($insidePublic, publicRoot: $public)
    ));
    $check('missing private root is rejected', static fn () => $expectError(
        RuntimeException::class, null, static fn () => new PrivateDocumentWriter($root . '/missing', publicRoot: $public)
    ));
    $check('missing public root is rejected', static fn () => $expectError(
        RuntimeException::class, null, static fn () => new PrivateDocumentWriter($private, publicRoot: $root . '/missing-public')
    ));

    if (DIRECTORY_SEPARATOR !== '\\' && function_exists('symlink')) {
        $alias = $root . '/alias-to-public';
        if (!@symlink($insidePublic, $alias)) {
            fwrite(STDERR, 'SKIP symlink fixture (not permitted)' . PHP_EOL);
        } else {
            $check('symlink into public is rejected', static fn () => $expectError(
                SifException::class, 409, static fn () => new PrivateDocumentWriter($alias, publicRoot: $public)
            ));
        }
    }

    $check('worker entrypoint rejects public custody before SQL', static function () use ($root): void {
        $fixture = $root . '/entrypoint';
        foreach (['scripts', 'src', 'config', 'public', 'private'] as $part) {
            mkdir($fixture . '/' . $part, 0700, true);
        }
        $source = file_get_contents(dirname(__DIR__) . '/scripts/run-document-worker.php');
        if (!is_string($source)) {
            throw new RuntimeException('Worker source is missing');
        }
        file_put_contents($fixture . '/scripts/run-document-worker.php', $source);
        // Only the configuration and SQL factory are synthetic. The worker,
        // autoloader, writer and exception class are real. No PDO is opened.
        file_put_contents($fixture . '/config/load-runtime-secrets.php', "<?php\n");
        $autoload = '<?php require ' . var_export(dirname(__DIR__) . '/src/autoload.php', true) . ';';
        file_put_contents($fixture . '/src/autoload.php', $autoload);
        $factory = '<?php namespace Prisma\\Sif\\Database; final class ConnectionFactory {'
            . ' public static function make(array $config) { throw new \\RuntimeException("UC078_SQL_FACTORY_REACHED"); }}';
        // Define the sentinel before the real autoloader can load a factory.
        file_put_contents($fixture . '/factory.php', $factory);

        foreach (['public', 'private', 'missing'] as $storage) {
            $config = ['documents' => ['root' => $fixture . '/' . $storage]];
            file_put_contents($fixture . '/config/sif.php', '<?php return ' . var_export($config, true) . ';');
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, '-d', 'auto_prepend_file=' . $fixture . '/factory.php', $fixture . '/scripts/run-document-worker.php'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Could not start worker contract subprocess');
            }
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            $expected = match ($storage) {
                'public' => 'Private document root must be outside the HTTP document root',
                'missing' => 'Private document root is not configured or writable',
                default => 'UC078_SQL_FACTORY_REACHED',
            };
            if ($exit !== 1 || $stdout !== '' || !str_contains($stderr, $expected)
                || ($storage !== 'private' && str_contains($stderr, 'UC078_SQL_FACTORY_REACHED'))) {
                throw new RuntimeException('Worker did not enforce the expected pre-SQL boundary for ' . $storage);
            }
        }
    });

    $check('worker guard executes before database or rendering', static function (): void {
        $source = file_get_contents(dirname(__DIR__) . '/scripts/run-document-worker.php');
        if (!is_string($source)) {
            throw new RuntimeException('Worker source is missing');
        }
        $guard = strpos($source, '$storage = new PrivateDocumentWriter(');
        $db = strpos($source, 'ConnectionFactory::make(');
        $worker = strpos($source, 'new FiscalDocumentJobProcessor(');
        if ($guard === false || $db === false || $worker === false || !($guard < $db && $db < $worker)
            || !str_contains($source, "publicRoot: dirname(__DIR__) . '/public'")
            || !str_contains($source, "documentTypeFilter: 'PDF'")) {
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
