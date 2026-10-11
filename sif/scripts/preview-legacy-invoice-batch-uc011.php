<?php

declare(strict_types=1);

/**
 * Offline source-index audit. No database connection, no fiscal emission.
 * Run with a protected JSON containing \`invoices\` and \`links\` arrays.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyBatchIndex;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

if ($argc !== 2 || !is_string($argv[1]) || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php sif/scripts/preview-legacy-invoice-batch-uc011.php /private/source.json\n");
    exit(2);
}

try {
    if (!is_file($argv[1]) || !is_readable($argv[1])) {
        throw new RuntimeException('Input file is not readable');
    }
    $bundle = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($bundle) || !is_array($bundle['invoices'] ?? null)
        || !array_is_list($bundle['invoices'])
        || !is_array($bundle['links'] ?? null) || !array_is_list($bundle['links'])
    ) {
        throw new RuntimeException('Expected JSON object with invoices and links lists');
    }

    foreach (array_merge($bundle['invoices'], $bundle['links']) as $row) {
        if (!is_array($row)) {
            throw new RuntimeException('Each source row must be an object');
        }
    }

    $result = (new HistoricalInvoiceLegacyBatchIndex())->inspect(
        $bundle['invoices'], $bundle['links']
    );
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    // Never print raw customer rows, payloads or potentially sensitive file paths.
    echo json_encode([
        'ok' => false,
        'read_only' => true,
        'ready_for_import' => false,
        'error_code' => 'BATCH_INPUT_REJECTED',
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
