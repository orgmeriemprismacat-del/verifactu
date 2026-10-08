<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceReconciliationEvidenceVerifier;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$args = [
    'evidence_file' => null,
    'material_evidence_file' => null,
];

foreach (array_slice($argv, 1) as $arg) {
    $arg = (string) $arg;
    if (str_starts_with($arg, '--evidence-file=')) {
        $args['evidence_file'] = trim(substr($arg, strlen('--evidence-file=')));
        continue;
    }
    if (str_starts_with($arg, '--material-evidence-file=')) {
        $args['material_evidence_file'] = trim(substr(
            $arg,
            strlen('--material-evidence-file=')
        ));
    }
}

foreach (['evidence_file', 'material_evidence_file'] as $required) {
    if (!is_string($args[$required]) || $args[$required] === '') {
        fwrite(
            STDERR,
            "Missing required --" . str_replace('_', '-', $required) . ".\n"
        );
        exit(1);
    }
}

try {
    $environment = normalizeEnvironment((string) ($config['env'] ?? ''));
    if (!in_array($environment, ['preproduction', 'production'], true)) {
        throw SifException::validation(
            'Final historical reconciliation verification requires preproduction or production environment'
        );
    }

    $result = (new HistoricalInvoiceReconciliationEvidenceVerifier())->verify(
        $args['evidence_file'],
        $args['material_evidence_file'],
        $environment
    );
    $result['scope'] = 'historical_invoice_reconciliation_verification';
    $result['production_authorized'] = false;

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    ), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'scope' => 'historical_invoice_reconciliation_verification',
        'production_authorized' => false,
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function normalizeEnvironment(string $value): string
{
    return match (strtolower(trim($value))) {
        'prod', 'production' => 'production',
        'preprod', 'preproduction' => 'preproduction',
        default => strtolower(trim($value)),
    };
}
