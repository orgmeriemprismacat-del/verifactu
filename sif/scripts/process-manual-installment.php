<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\InstallmentEnrollmentFundAllocationService;
use Prisma\Sif\Service\InstallmentPaymentAuditTrail;
use Prisma\Sif\Service\InternalInstallmentPaymentGateway;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualInstallmentPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process manual installments with SIF_ENV=production.\n");
    exit(1);
}

[$selector, $input] = parseManualInstallmentArgs(array_slice($argv, 1));
if ($selector === null) {
    usage('process');
}

try {
    $sifDb = ConnectionFactory::make($config);
    $uuids = new UuidGenerator();
    $paymentService = new PaymentService(
        new TransactionRunner($sifDb),
        new PaymentPayloadValidator(),
        new PaymentRepository($uuids, new PaymentStatusCalculator())
    );
    $gateway = new InternalInstallmentPaymentGateway(
        new ManualInstallmentPaymentService(
            new ManualPaymentInvoiceRepository(),
            new ManualInstallmentPaymentPayloadBuilder(),
            $paymentService,
            new InstallmentEnrollmentFundAllocationService(
                new EnrollmentFundMovementRepository($uuids)
            )
        ),
        ['ADMIN_TOOL'],
        new InstallmentPaymentAuditTrail(
            new PaymentActionEventRepository($uuids),
            new OperationalEventRepository($uuids),
            new SifAuditEventRepository($uuids),
            (string) ($config['env'] ?? 'local')
        )
    );

    $user = trim((string) ($input['user'] ?? ''));
    if ($user === '') {
        throw SifException::validation('Manual installment CLI requires --user');
    }

    $requestId = strtolower($uuids->generate());
    $payload = ['input' => $input];
    if (($selector['type'] ?? '') === 'uuid') {
        $payload['uuid_factura'] = (string) ($selector['value'] ?? '');
    } else {
        $payload['num_visible'] = (string) ($selector['value'] ?? '');
    }

    $result = $gateway->register(
        $sifDb,
        [
            'actor_id' => $user,
            'roles' => ['ADMIN_TOOL'],
            'request_id' => $requestId,
            'actor_type' => 'HUMAN',
            'audit_source_channel' => 'CLI',
        ],
        $payload
    );
    $result['request_id'] = $requestId;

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

function parseManualInstallmentArgs(array $args): array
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
        'id_insc' => ['--id-insc=', '--id-inscripcio=', '--inscription-id='],
        'user' => ['--user=', '--usuari=', '--created-by='],
        'reference' => ['--reference=', '--referencia=', '--referencia-bancaria='],
        'ds_order' => ['--ds-order=', '--ds_order='],
        'operation_id' => ['--operation-id=', '--operation_id=', '--external-event-id=', '--receipt-id='],
        'bank' => ['--bank=', '--banc='],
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

    if (!is_int($value) && !is_float($value) && !is_string($value)) {
        throw SifException::validation('Invalid installment amount');
    }

    $raw = str_replace(',', '.', trim((string) $value));
    if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
        throw SifException::validation('Invalid installment amount');
    }

    [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
    $decimal = str_pad($decimal, 2, '0');
    $cents = ((int) $whole * 100) + (int) $decimal;
    if ($cents <= 0) {
        throw SifException::validation('Invalid installment amount');
    }

    return intdiv($cents, 100)
        . '.'
        . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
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
        "Usage: php sif/scripts/{$script}-manual-installment.php (--uuid-factura=UUID|--num-visible=NUM) AMOUNT MOVEMENT_DATE --id-insc=ID --user=USER [--reference=REF] [--ds-order=ORDER] [--operation-id=EVENT] [--bank=BANK] [--notes=TEXT]\n"
    );
    exit(1);
}
