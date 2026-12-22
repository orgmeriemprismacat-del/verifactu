<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InstallmentPaymentAuditTrail;
use Prisma\Sif\Service\InternalInstallmentPaymentGateway;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualInstallmentPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\Uc023WebPaymentProjectionRuntime;
use Prisma\Sif\Service\CourseCancellationIngressFence;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $authenticator = new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    );

    $actor = $authenticator->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['installment_payment_signed_path'] ?? '/api/payments/installment.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if ($action !== 'register') {
        throw SifException::validation('Unknown installment payment action');
    }

    $uuids = new UuidGenerator();

    $payments = new PaymentService(
        new TransactionRunner($db),
        new PaymentPayloadValidator(),
        new PaymentRepository(
            $uuids,
            new PaymentStatusCalculator()
        )
    );

    $gateway = new InternalInstallmentPaymentGateway(
        new ManualInstallmentPaymentService(
            new ManualPaymentInvoiceRepository(),
            new ManualInstallmentPaymentPayloadBuilder(),
            $payments
        ),
        (array) (($config['installment_payment'] ?? [])['write_roles'] ?? []),
        new InstallmentPaymentAuditTrail(
            new PaymentActionEventRepository($uuids),
            new OperationalEventRepository($uuids),
            new SifAuditEventRepository($uuids),
            (string) ($config['env'] ?? 'local')
        )
    );

    $postCommit=static function(array $result)use($db,$config,$payload):array {
        // UC-023 monetary COMMIT is already complete. Never convert an
        // acknowledged CHARGE into an error or repeat it for a WEB outage.
        if (($result['ok'] ?? null) === true) {
            $pending = [
                'status' => 'PENDING',
                'uuid_factura' => $result['uuid_factura'] ?? $payload['uuid_factura'] ?? null,
                'retry_payment' => false,
            ];
            try {
                // Even autoload/parse failure of a not-yet-integrated optional
                // WEB consumer must NOT reverse an acknowledged economic COMMIT.
                if (class_exists(Uc023WebPaymentProjectionRuntime::class)) {
                    $result['web_projection'] = (new Uc023WebPaymentProjectionRuntime())
                        ->afterCommit($db, $config, $payload, $result);
                } else {
                    $result['web_projection'] = $pending + [
                        'code' => 'UC023_WEB_PROJECTION_DEPENDENCY_NOT_INSTALLED',
                    ];
                }
            } catch (\Throwable) {
                $result['web_projection'] = $pending + [
                    'code' => 'UC023_WEB_FAMILY_PROJECTION_PENDING_OR_REVIEW',
                ];
            }
        }
        return $result;
    };
    $guard=getenv('SIF_ENV')==='development'
        ? static fn(string $invoice,callable $run)=>CourseCancellationIngressFence::withInvoiceDebt(
            $db,[$invoice],static fn()=>ConnectionFactory::makeLegacy($config),$run)
        : null;
    $result=$gateway->register($db,$actor,$payload,$guard,$postCommit);
    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
