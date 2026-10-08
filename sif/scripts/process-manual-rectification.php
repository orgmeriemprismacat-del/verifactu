<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
if (!in_array($environment, ['local', 'development', 'test'], true)) {
    fwrite(
        STDERR,
        "Refusing direct manual rectification outside LOCAL/DEVELOPMENT/TEST; "
        . "preproduction and production must use UC-074 -> UC-005.\n"
    );
    exit(1);
}
if (!filter_var(
    getenv('SIF_UNSAFE_MANUAL_RECTIFICATION_CLI_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
)) {
    fwrite(
        STDERR,
        "Direct manual rectification CLI is disabled. "
        . "Set SIF_UNSAFE_MANUAL_RECTIFICATION_CLI_ENABLED=1 only in an isolated "
        . "LOCAL/DEVELOPMENT/TEST environment.\n"
    );
    exit(1);
}

[$selector, $input] = parseManualRectificationArgs(array_slice($argv, 1));
if ($selector === null) {
    usage('process');
}

try {
    $sifDb = ConnectionFactory::make($config);
    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator())
    );
    $service = new ManualRectificationService(
        new ManualPaymentInvoiceRepository(),
        new RectificationRepository(),
        new ManualRectificationPayloadBuilder(),
        $invoiceService
    );

    if (($selector['type'] ?? '') === 'uuid') {
        $result = $service->issueByUuid($sifDb, (string) ($selector['value'] ?? ''), $input);
    } else {
        $result = $service->issueByNumVisible($sifDb, (string) ($selector['value'] ?? ''), $input);
    }

    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function parseManualRectificationArgs(array $args): array
{
    $selector = null;
    $positionals = [];

    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--uuid-factura=')) {
            $selector = ['type' => 'uuid', 'value' => substr($arg, strlen('--uuid-factura='))];
            continue;
        }

        if (str_starts_with($arg, '--uuid=')) {
            $selector = ['type' => 'uuid', 'value' => substr($arg, strlen('--uuid='))];
            continue;
        }

        if (str_starts_with($arg, '--num-visible=')) {
            $selector = ['type' => 'num_visible', 'value' => substr($arg, strlen('--num-visible='))];
            continue;
        }

        if (str_starts_with($arg, '--num-fact=')) {
            $selector = ['type' => 'num_visible', 'value' => substr($arg, strlen('--num-fact='))];
            continue;
        }

        if (!str_starts_with($arg, '--')) {
            $positionals[] = $arg;
        }
    }

    $input = [
        'amount' => amount($positionals[0] ?? null),
    ];

    foreach ([
        'reason' => ['--reason=', '--motiu='],
        'mode' => ['--mode=', '--mode-rectificacio='],
        'type' => ['--type=', '--tipus-factura='],
        'concept' => ['--concept=', '--concepte='],
        'detail' => ['--detail=', '--details=', '--detall='],
        'created_by' => ['--created-by=', '--user=', '--usuari='],
        'reference' => ['--reference=', '--referencia='],
    ] as $key => $prefixes) {
        $value = optionValue($args, $prefixes);
        if ($value !== null) {
            $input[$key] = $value;
        }
    }

    if (!isset($input['reason'], $input['mode'])) {
        usage('process');
    }

    return [$selector, $input];
}

function amount(mixed $value): string
{
    if ($value === null || $value === '') {
        usage('process');
    }

    $text = str_replace(',', '.', trim((string) $value));
    if (preg_match('/^-?\\d{1,10}(?:\\.\\d{1,2})?$/D', $text) !== 1) {
        throw SifException::validation('Invalid rectification amount');
    }

    $negative = str_starts_with($text, '-');
    if ($negative) {
        $text = substr($text, 1);
    }
    [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');
    $whole = ltrim($whole, '0');
    if ($whole === '') {
        $whole = '0';
    }
    $normalized = $whole . '.' . str_pad($decimals, 2, '0');
    if ($normalized === '0.00') {
        throw SifException::validation('Invalid rectification amount');
    }

    return ($negative ? '-' : '') . $normalized;
}

function optionValue(array $args, array $prefixes): ?string
{
    foreach ($args as $arg) {
        foreach ($prefixes as $prefix) {
            if (str_starts_with((string) $arg, $prefix)) {
                $value = trim(substr((string) $arg, strlen($prefix)));

                return $value === '' ? null : $value;
            }
        }
    }

    return null;
}

function usage(string $script): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-manual-rectification.php (--uuid-factura=UUID|--num-visible=NUM) AMOUNT --reason=REASON --mode=DIFERENCIES|SUBSTITUCIO [--type=R1] [--concept=TEXT] [--detail=TEXT] [--created-by=USER] [--reference=REF]\n"
    );
    exit(1);
}
