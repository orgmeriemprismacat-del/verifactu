<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process manual refunds with SIF_ENV=production.\n");
    exit(1);
}

[$selector, $input] = parseManualRefundArgs(array_slice($argv, 1));
if ($selector === null) {
    usage('process');
}

try {
    // Real manual refund scripts must never create an unowned REFUND payment
    // with no ledger REFUND_EXIT, even when the invoice selector is valid.
    if (!isset($input['source_enrollment_id'])
        || trim((string) $input['source_enrollment_id']) === ''
    ) {
        throw SifException::validation(
            'Manual refund requires --source-enrollment-id for money provenance'
        );
    }
    $sifDb = ConnectionFactory::make($config);
    $paymentService = new PaymentService(
        new TransactionRunner($sifDb),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
    $service = new ManualRefundService(
        new ManualPaymentInvoiceRepository(),
        new ManualRefundPayloadBuilder(),
        $paymentService
    );

    $auditContext = (new \Prisma\Sif\Service\PaymentAuditContextFactory())->forCli(
        $config, 'process-manual-refund', 'LINK_REFUND', 'UC086_REFUND_CLI'
    );
    $service = new \Prisma\Sif\Service\ManualRefundActionService(
        new \Prisma\Sif\Service\PaymentActionGateway(
            $sifDb, new TransactionRunner($sifDb),
            new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator())
        ), $service
    );
    if (($selector['type'] ?? '') === 'uuid') {
        $result = $service->registerByUuid(
            $auditContext,
            (string) ($selector['value'] ?? ''),
            $input
        );
    } else {
        $result = $service->registerByNumVisible(
            $auditContext,
            (string) ($selector['value'] ?? ''),
            $input
        );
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

function parseManualRefundArgs(array $args): array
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
        'movement_date' => movementDate($positionals[1] ?? null),
    ];

    foreach ([
        'idempotency_key' => ['--idempotency-key='],
        'reference' => ['--reference=', '--referencia=', '--referencia-bancaria='],
        'bank' => ['--bank=', '--banc='],
        'method' => ['--method=', '--metode='],
        'notes' => ['--notes=', '--obs=', '--observations='],
        'allocation_type' => ['--allocation-type='],
        'source_enrollment_id' => ['--source-enrollment-id=', '--id-insc-origin=', '--id-insc-origen='],
        'correlation_id' => ['--correlation-id='],
        'uuid_operation' => ['--uuid-operation='],
    ] as $key => $prefixes) {
        $value = optionValue($args, $prefixes);
        if ($value !== null) {
            $input[$key] = $value;
        }
    }

    return [$selector, $input];
}

function amount(mixed $value): string
{
    if ($value === null || $value === '') {
        usage('process');
    }

    // Preserve the *literal* user amount. The exact DECIMAL(12,2) policy
    // belongs to ManualRefundPayloadBuilder, before any write or preview.
    // Never cast to float: "10.005" must be rejected, not rounded.
    return trim((string) $value);
}

function movementDate(mixed $value): string
{
    if ($value === null || trim((string) $value) === '') {
        usage('process');
    }

    return trim((string) $value);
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
        "Usage: php sif/scripts/{$script}-manual-refund.php (--uuid-factura=UUID|--num-visible=NUM) AMOUNT MOVEMENT_DATE [--reference=REF] [--bank=BANK] [--idempotency-key=KEY] [--method=TRANSFERENCIA|MANUAL] [--notes=TEXT] --source-enrollment-id=ID [--correlation-id=ID] [--uuid-operation=UUID]\n"
    );
    exit(1);
}
