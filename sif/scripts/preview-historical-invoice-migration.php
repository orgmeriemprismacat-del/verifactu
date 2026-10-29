<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\HistoricalInvoicePreviewSummary;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
if (in_array($environment, ['prod', 'production'], true)) {
    fwrite(STDERR, "Refusing to preview historical invoice migrations with SIF_ENV=production.\n");
    exit(1);
}

$payloadFile = payloadFile(array_slice($argv, 1), 'preview');

try {
    $input = readPayloadFile($payloadFile);
    $payload = (new HistoricalInvoicePayloadBuilder())->build($input);

    echo json_encode([
        'ok' => true,
        'dry_run' => true,
        'ready_for_import' => false,
        // Never output input paths, NIFs, billing contact data or identifiers.
        'payload_summary' => HistoricalInvoicePreviewSummary::fromPayload($payload),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    // Errors can contain private paths or evidence values: emit only a code.
    echo json_encode([
        'ok' => false,
        'dry_run' => true,
        'ready_for_import' => false,
        'error_code' => 'HISTORICAL_PREVIEW_REJECTED',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}

function payloadFile(array $args, string $script): string
{
    $paths = [];
    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--payload-file=')) {
            $paths[] = trim(substr($arg, strlen('--payload-file=')));
        } elseif ($arg !== '' && !str_starts_with($arg, '--')) {
            $paths[] = trim($arg);
        } else {
            usage($script);
        }
    }
    if (count($paths) !== 1 || $paths[0] === '') {
        usage($script);
    }
    return $paths[0];
}

function readPayloadFile(string $payloadFile): array
{
    $resolved = realpath($payloadFile);
    $checkout = realpath(dirname(__DIR__, 2));
    $public = realpath(dirname(__DIR__) . '/public');
    if ($resolved === false || !is_file($resolved) || !is_readable($resolved)
        || is_link($payloadFile) || filesize($resolved) === false
        || filesize($resolved) > 8 * 1024 * 1024
        || ($checkout !== false && str_starts_with($resolved, $checkout . DIRECTORY_SEPARATOR))
        || ($public !== false && str_starts_with($resolved, $public . DIRECTORY_SEPARATOR))) {
        throw SifException::validation('Private historical preview source file required');
    }
    $json = file_get_contents($resolved);
    if ($json === false) {
        throw SifException::validation('Could not read historical preview source');
    }
    $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('Invalid historical invoice preview input');
    }
    return $payload;
}

function usage(string $script): never
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-historical-invoice-migration.php --payload-file=/private/payload.json\n"
    );
    exit(1);
}
