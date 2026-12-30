<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\InstallmentPaymentAuditTrail;
use Prisma\Sif\Service\InternalInstallmentPaymentGateway;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualInstallmentPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\ManualInstallmentCliArguments;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process manual installments with SIF_ENV=production.\n");
    exit(1);
}

if (count($argv) < 2) {
    usage('process');
}

try {
    // Reject conflicting targets/options before opening any database connection.
    [$selector, $input] = ManualInstallmentCliArguments::parse(array_slice($argv, 1));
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
            $paymentService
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

function usage(string $script): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-manual-installment.php (--uuid-factura=UUID|--num-visible=NUM) AMOUNT MOVEMENT_DATE --id-insc=ID --user=USER [--reference=REF] [--ds-order=ORDER] [--operation-id=EVENT] [--bank=BANK] [--notes=TEXT]\n"
    );
    exit(1);
}
