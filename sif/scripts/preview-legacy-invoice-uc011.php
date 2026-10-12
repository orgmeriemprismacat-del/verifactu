<?php

declare(strict_types=1);

/**
 * Offline preview for reconciled legacy invoice input.
 *
 * Usage: php sif/scripts/preview-legacy-invoice-uc011.php /private/path/bundle.json
 * The bundle must have invoice, links and evidence keys. Never upload real
 * identity documents to GitHub or place this JSON under an HTTP public root.
 *
 * No DB connection, no imports, no AEAT communication. Output deliberately
 * excludes names, NIFs, addresses, document paths, amounts and line text.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyPayloadAdapter;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

if ($argc !== 2 || !is_string($argv[1]) || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php sif/scripts/preview-legacy-invoice-uc011.php /private/path/bundle.json\n");
    exit(2);
}

try {
    $source = $argv[1];
    if (!is_file($source) || !is_readable($source)) {
        throw new RuntimeException('Input JSON file is not readable');
    }

    $bundle = json_decode(
        (string) file_get_contents($source),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    if (!is_array($bundle)
        || !is_array($bundle['invoice'] ?? null)
        || !is_array($bundle['links'] ?? null)
        || !is_array($bundle['evidence'] ?? null)
    ) {
        throw new RuntimeException('Invalid historical invoice bundle structure');
    }

    $result = (new HistoricalInvoiceLegacyPayloadAdapter())->prepare(
        $bundle['invoice'],
        $bundle['links'],
        $bundle['evidence']
    );
    $payload = $result['payload'];
    $metadata = $result['source'];

    $summary = [
        'ok' => true,
        'dry_run' => true,
        'read_only' => true,
        'ready_for_import' => false,
        'legacy_invoice_id' => $metadata['legacy_invoice_id'],
        'legacy_entity' => $metadata['legacy_entity'],
        'legacy_relation_count' => count($metadata['legacy_relation_ids']),
        'verified_inscription_count' => $metadata['explicit_inscription_count'],
        'num_visible' => $payload['num_visible'],
        'invoice_status' => $payload['invoice_status'],
        'aeat_status' => $payload['aeat_status'],
        'payment_status' => $payload['payment_status'],
        'legacy_e_fact' => $payload['legacy_e_fact'],
        'emesa_abans_cobrament' => $payload['emesa_abans_cobrament'],
        'reconciliation_required' => true,
        'invoice_imported' => false,
        'fiscal_record_created' => false,
        'aeat_queue_created' => false,
        'db_write' => false,
    ];
    echo json_encode(
        $summary,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    // Do not print raw bundles or fiscal data on errors.
    echo json_encode([
        'ok' => false,
        'dry_run' => true,
        'ready_for_import' => false,
        'error_class' => get_class($error),
        'error' => $error->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
