<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;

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

$phase = 'BOOTSTRAP';
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $sifDb = ConnectionFactory::make($config);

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
        (string) (
            $internalApi['redsys_group_intent_signed_path']
                ?? '/api/redsys/group-intent.php'
        )
    );

    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role is required');
    }

    // The endpoint must respect the same cutover gate as the web checkout.
    // An authenticated client alone must not activate the new fiscal circuit.
    if (!filter_var(
        getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    )) {
        throw SifException::conflict('Redsys group cutover is not enabled');
    }

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $intentService = new RedsysPaymentIntentService(
        new RedsysPaymentIntentRepository(),
        new UuidGenerator()
    );
    // Mandatory for the online GRUP endpoint: a signed internal API call alone
    // cannot bypass the human confirmation step.
    if (!is_array($payload['billing_confirmation'] ?? null)) {
        throw SifException::validation('GRUP billing confirmation is required');
    }

    $service = new RedsysGroupPaymentIntentService(
        new LegacyGroupSnapshotRepository(),
        new LegacyGroupInvoicePayloadBuilder(),
        new GroupInvoiceCommercialStager(new UuidGenerator()),
        $intentService,
        new RedsysDsOrderGenerator()
    );

    $idpag = \Prisma\Sif\Service\RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload['idpag']??null);
    $phase = 'CONNECT_WEB_DB';
    $legacyDb = ConnectionFactory::makePayCheckoutWebReader($config, $actor, 'GRUP', 'intent');
    $phase = 'CREATE_SIF_INTENT';
    $intent = \Prisma\Sif\Service\GroupedPaymentAccessOtpService::withCheckoutProof(
        $sifDb,$legacyDb,'GRUP',$idpag,$payload['payment_access']??null,
        static fn() => $service->create($sifDb, $legacyDb, [
            'idpag' => $payload['idpag'] ?? null,
            'requested_amount' => $payload['requested_amount'] ?? null,
            'terminal' => $payload['terminal'] ?? null,
            'billing_confirmation' => $payload['billing_confirmation'],
            // Server-owned: HMAC request ID was claimed; never read this marker from JSON.
            'fresh_checkout' => true,
            'created_by' => (string) ($actor['actor_id'] ?? 'pay-prisma-cat'),
        ]));
    \Prisma\Sif\Service\RedsysDeferredLaunchEgress::assertLegacyResponse($sifDb,$intent);
    JsonResponse::send(['ok'=>true,'intent'=>$intent]);
} catch (\Throwable $exception) {
    $status = $exception instanceof SifException ? $exception->getCode() : 500;
    if ($status >= 400 && $status < 500) {
        JsonResponse::fromThrowable($exception);
        return;
    }
    if ($status < 500 || $status >= 600) $status = 500;
    $reason = $exception instanceof SifException
        ? \Prisma\Sif\Service\CourseIntentDiagnosticReason::fromMessage($exception->getMessage())
        : ($exception instanceof \PDOException ? 'DATABASE_FAILURE' : 'INTERNAL_FAILURE');
    error_log('UC016_SIF_GROUP_INTENT_FAILED phase=' . $phase . ' reason=' . $reason . ' status=' . $status);
    JsonResponse::send(['ok'=>false,'error'=>'REDSYS_GROUP_INTENT_UNAVAILABLE'], $status);
}
