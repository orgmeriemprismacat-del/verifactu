<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Service\PrismaStudentCourseCheckoutService;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Service\UsocCommercialStager;
use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;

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
    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['redsys_taller_intent_signed_path'] ?? '/api/redsys/taller-intent.php')
    );

    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role is required');
    }

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $intentService = new RedsysPaymentIntentService(
        new RedsysPaymentIntentRepository(),
        new UuidGenerator()
    );
    $service = new RedsysCoursePaymentIntentService(
        new LegacyCourseSnapshotRepository(),
        $intentService,
        new RedsysDsOrderGenerator(),
        new PrismaStudentCourseCheckoutService(
            new LegacyPrismaStudentHistoryRepository(),
            new PrismaStudentDiscountPolicy(),
            $intentService,
            new UuidGenerator()
        ),
        new LegacyPrismaStudentPriceSnapshotResolver(),
        usocPrices: new LegacyUsocPriceSnapshotResolver(),
        usocPayloads: new LegacyUsocInvoicePayloadBuilder(),
        usocCommercialStager: new UsocCommercialStager(new UuidGenerator())
    );

    JsonResponse::send([
        'ok' => true,
        'intent' => $service->createForPayCheckout($sifDb, $legacyDb, [
            'idpag' => $payload['idpag'] ?? null,
            'requested_amount' => $payload['requested_amount'] ?? null,
            'terminal' => $payload['terminal'] ?? null,
            'billing_confirmation' => $payload['billing_confirmation'] ?? null,
            'product_variant' => 'TALLER',
            'created_by' => (string) ($actor['actor_id'] ?? 'pay-prisma-cat'),
        ], (int) ($config['redsys']['course_intent_ttl_seconds'] ?? 1800)),
    ]);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
