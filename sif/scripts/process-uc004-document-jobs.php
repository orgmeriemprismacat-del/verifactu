<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\FiscalDocumentRendererFactoryInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PrivateDocumentWriter;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$documents = $config['documents'] ?? [];
$maxJobs = maxJobs(array_slice($argv, 1));

try {
    $root = trim((string) ($documents['root'] ?? ''));
    if ($root === '') {
        throw new RuntimeException('SIF_DOCUMENT_ROOT is required for the document worker');
    }

    $factoryClass = trim(
        (string) ($documents['uc004_renderer_factory_class'] ?? '')
    );
    if ($factoryClass === '' || !class_exists($factoryClass)) {
        throw new RuntimeException(
            'SIF_UC004_DOCUMENT_RENDERER_FACTORY_CLASS is not configured or autoloadable'
        );
    }
    if (!is_subclass_of($factoryClass, FiscalDocumentRendererFactoryInterface::class)) {
        throw new RuntimeException(
            'Configured UC-004 renderer factory does not implement the required contract'
        );
    }

    $factory = new $factoryClass();
    if (!$factory instanceof FiscalDocumentRendererFactoryInterface) {
        throw new RuntimeException('Configured UC-004 renderer factory is invalid');
    }

    $renderer = $factory->create($config);
    if (!$renderer instanceof FiscalDocumentRendererInterface) {
        throw new RuntimeException('UC-004 renderer factory returned an invalid renderer');
    }

    $db = ConnectionFactory::make($config);
    $processor = new FiscalDocumentJobProcessor(
        $db,
        new TransactionRunner($db),
        new DocumentJobRepository(),
        $renderer,
        new PrivateDocumentWriter(
            $root,
            (int) ($documents['max_bytes'] ?? 20971520)
        ),
        new DocumentRepository(),
        (int) ($documents['uc004_worker_base_retry_seconds'] ?? 60),
        (int) ($documents['uc004_worker_max_retry_seconds'] ?? 3600),
        (int) ($documents['uc004_worker_lease_seconds'] ?? 900)
    );

    $results = [];
    for ($index = 0; $index < $maxJobs; $index++) {
        $result = $processor->processNext();
        if ($result === null) {
            break;
        }
        $results[] = $result;
    }

    echo json_encode([
        'ok' => true,
        'processed' => count($results),
        'max_jobs' => $maxJobs,
        'results' => $results,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function maxJobs(array $args): int
{
    $max = 1;

    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (!str_starts_with($arg, '--max-jobs=')) {
            continue;
        }

        $value = substr($arg, strlen('--max-jobs='));
        if (!preg_match('/^\d+$/D', $value)) {
            usage();
        }

        $max = (int) $value;
    }

    if ($max < 1 || $max > 100) {
        usage();
    }

    return $max;
}

function usage(): never
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/process-uc004-document-jobs.php [--max-jobs=1..100]\n"
    );
    exit(1);
}
