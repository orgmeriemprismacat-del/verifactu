<?php

declare(strict_types=1);

// Read-only UC-011 GESTIO-to-SIF target preview. Supply a private JSON bundle
// with four arrays: legacy, sif, claims and relations. No DB or fiscal writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceTargetReconciliationIndex;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
if ($argc !== 2 || !is_string($argv[1]) || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php sif/scripts/preview-uc011-target-reconciliation.php /private/uc011-target.json\n");
    exit(2);
}

try {
    $source = realpath($argv[1]);
    $publicDir = realpath(dirname(__DIR__) . '/public');
    if ($source === false || !is_file($source) || !is_readable($source)
        || ($publicDir !== false && str_starts_with($source, $publicDir . DIRECTORY_SEPARATOR))
        || filesize($source) === false || filesize($source) > 64 * 1024 * 1024
    ) {
        throw new RuntimeException('Invalid private input');
    }
    $raw = file_get_contents($source);
    if ($raw === false) {
        throw new RuntimeException('Input read failed');
    }
    $bundle = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($bundle)) {
        throw new RuntimeException('Invalid JSON object');
    }
    foreach (['legacy', 'sif', 'claims', 'relations'] as $key) {
        if (!isset($bundle[$key]) || !is_array($bundle[$key]) || !array_is_list($bundle[$key])) {
            throw new RuntimeException('Invalid JSON collection');
        }
    }
    $result = (new HistoricalInvoiceTargetReconciliationIndex())->inspect(
        $bundle['legacy'], $bundle['sif'], $bundle['claims'], $bundle['relations']
    );
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    // Never reveal source rows, customer data, local paths or raw error messages.
    echo json_encode([
        'ok' => false,
        'read_only' => true,
        'ready_for_import' => false,
        'error_code' => 'UC011_TARGET_PREVIEW_REJECTED',
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
