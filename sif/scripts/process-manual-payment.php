<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\ManualCliMoneyAmount;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process manual payments with SIF_ENV=production.\n");
    exit(1);
}

[$selector, $input] = parseManualPaymentArgs(array_slice($argv, 1));
if ($selector === null) {
    usage('process');
}

try {
    $sifDb = ConnectionFactory::make($config);
    $paymentService = new PaymentService(
        new TransactionRunner($sifDb),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
    $service = new ManualPaymentService(
        new ManualPaymentInvoiceRepository(),
        new ManualPaymentPayloadBuilder(),
        $paymentService
    );

    // CLI execution is an authenticated PROCESS identity supplied by this script,
    // not derived from bank reference, notes or arbitrary operator input.
    $auditContext = (new PaymentAuditContextFactory())->build(
        $config,
        [
            'request_id' => (new UuidGenerator())->generate(),
            'actor_id' => 'sif-cli-manual-payment',
            'roles' => ['SYSTEM'],
            'effective_role' => 'SYSTEM',
        ],
        [], 'CREATE', 'SIF_API', 'UC086_CLI_MANUAL_PAYMENT'
    );
    // The generic context factory defaults unknown labels to SIF_API; this
    // producer explicitly sets its trusted CLI channel before persistence.
    $auditContext['source_channel'] = 'CLI';
    $auditContext['changeset'] = [
        'audit_scope' => 'CLI_MANUAL_PAYMENT',
        'invoice_selector_type' => (string) ($selector['type'] ?? ''),
    ];
    $gateway = new PaymentActionGateway(
        $sifDb,
        new TransactionRunner($sifDb),
        new PaymentActionEventRepository(new UuidGenerator())
    );
    $result = $gateway->run(
        $auditContext,
        static function (\PDO $transactionDb) use ($service, $selector, $input): array {
            if (($selector['type'] ?? '') === 'uuid') {
                return $service->registerByUuidInTransaction(
                    $transactionDb, (string) ($selector['value'] ?? ''), $input
                );
            }
            return $service->registerByNumVisibleInTransaction(
                $transactionDb, (string) ($selector['value'] ?? ''), $input
            );
        }
    );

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

function parseManualPaymentArgs(array $args): array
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
        'reference' => ['--reference=', '--referencia=', '--referencia-bancaria='],
        'bank' => ['--bank=', '--banc='],
        'method' => ['--method=', '--metode='],
        'notes' => ['--notes=', '--obs=', '--observations='],
        'allocation_type' => ['--allocation-type='],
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

    // Reject sub-cents, scientific notation and float casts before entering SIF.
    return ManualCliMoneyAmount::normalize($value);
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
        "Usage: php sif/scripts/{$script}-manual-payment.php (--uuid-factura=UUID|--num-visible=NUM) AMOUNT MOVEMENT_DATE [--reference=REF] [--bank=BANK] [--method=TRANSFERENCIA|MANUAL] [--notes=TEXT]\n"
    );
    exit(1);
}
