<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceInventoryService;
use Prisma\Sif\Service\HistoricalInvoiceMaterialEvidenceVerifier;
use Prisma\Sif\Service\PrivateDocumentStore;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$legacyId = null;
$materialEvidenceFile = null;
$evidenceFile = null;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with((string) $arg, '--evidence-file=')) {
        $value = trim(substr((string) $arg, strlen('--evidence-file=')));
        if ($value === '') {
            fwrite(STDERR, "Invalid --evidence-file.\n");
            exit(1);
        }
        $evidenceFile = $value;
        continue;
    }

    if (str_starts_with((string) $arg, '--material-evidence-file=')) {
        $value = trim(substr((string) $arg, strlen('--material-evidence-file=')));
        if ($value === '') {
            fwrite(STDERR, "Invalid --material-evidence-file.\n");
            exit(1);
        }
        $materialEvidenceFile = $value;
        continue;
    }

    if (str_starts_with((string) $arg, '--legacy-id=')) {
        $value = substr((string) $arg, strlen('--legacy-id='));
        if (!ctype_digit($value) || (int) $value <= 0) {
            fwrite(STDERR, "Invalid --legacy-id.\n");
            exit(1);
        }
        $legacyId = (int) $value;
    }
}

try {
    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);

    $store = null;
    $documentRoot = trim((string) ($config['documents']['root'] ?? ''));
    if ($documentRoot !== '') {
        $store = new PrivateDocumentStore(
            $documentRoot,
            (int) ($config['documents']['max_bytes'] ?? 20971520)
        );
    }

    $runtimeEnvironment = strtolower(trim((string) ($config['env'] ?? 'local')));
    $normalizedEnvironment = match ($runtimeEnvironment) {
        'prod', 'production' => 'production',
        'preprod', 'preproduction' => 'preproduction',
        default => $runtimeEnvironment,
    };
    $materialEvidenceEnvironment = $normalizedEnvironment === 'production'
        ? 'production'
        : 'preproduction';

    if ($evidenceFile !== null
        && !in_array(
            $normalizedEnvironment,
            ['preproduction', 'production'],
            true
        )
    ) {
        throw SifException::conflict(
            'Final historical reconciliation evidence can only be published in preproduction or production'
        );
    }

    if ($evidenceFile !== null && $legacyId !== null) {
        throw SifException::conflict(
            'Final historical reconciliation evidence must cover the complete unfiltered legacy invoice lot'
        );
    }

    $materialEvidence = $materialEvidenceFile === null
        ? null
        : (new HistoricalInvoiceMaterialEvidenceVerifier())->load(
            $materialEvidenceFile,
            $materialEvidenceEnvironment
        );

    $result = (new HistoricalInvoiceInventoryService())->inventory(
        $sifDb,
        $legacyDb,
        $legacyId,
        $store,
        $materialEvidence
    );
    $result['schema'] = 'sif-historical-invoice-reconciliation-evidence/v1';
    $result['scope'] = 'historical_invoice_inventory';
    $result['environment'] = (string) ($config['env'] ?? 'local');
    $result['checked_at'] = (new DateTimeImmutable(
        'now',
        new DateTimeZone('Europe/Madrid')
    ))->format(DATE_ATOM);
    $result['production_authorized'] = false;

    $json = json_encode(
        $result,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    if ($evidenceFile !== null) {
        if (($result['fully_reconciled'] ?? false) !== true) {
            throw SifException::conflict(
                'Final historical reconciliation evidence requires fully_reconciled=true'
            );
        }
        writePrivateInventoryEvidenceFile($evidenceFile, $json);
    }

    echo $json;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'read_only' => true,
        'production_authorized' => false,
        'scope' => 'historical_invoice_inventory',
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}


function writePrivateInventoryEvidenceFile(string $path, string $contents): void
{
    $path = trim($path);
    if ($path === '') {
        throw SifException::validation(
            'Invalid historical reconciliation evidence path'
        );
    }

    $directory = realpath(dirname($path));
    if ($directory === false || !is_dir($directory)) {
        throw SifException::validation(
            'Historical reconciliation evidence directory does not exist'
        );
    }

    $sifRoot = realpath(dirname(__DIR__));
    if ($sifRoot !== false
        && ($directory === $sifRoot
            || str_starts_with($directory, $sifRoot . DIRECTORY_SEPARATOR))
    ) {
        throw SifException::validation(
            'Historical reconciliation evidence must be stored outside the SIF release tree'
        );
    }

    $target = $directory . DIRECTORY_SEPARATOR . basename($path);
    if (is_link($target)) {
        throw SifException::validation(
            'Historical reconciliation evidence target must not be a symlink'
        );
    }
    if (file_exists($target)) {
        throw SifException::conflict(
            'Historical reconciliation evidence target already exists'
        );
    }

    $temporary = $target . '.tmp.' . bin2hex(random_bytes(6));
    try {
        if (file_put_contents($temporary, $contents, LOCK_EX) === false) {
            throw SifException::unavailable(
                'Could not write historical reconciliation evidence'
            );
        }
        @chmod($temporary, 0600);
        if (!rename($temporary, $target)) {
            throw SifException::unavailable(
                'Could not publish historical reconciliation evidence'
            );
        }
        @chmod($target, 0600);
    } finally {
        @unlink($temporary);
    }
}
