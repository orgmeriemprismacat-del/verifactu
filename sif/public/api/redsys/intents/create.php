<?php

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RedsysGenericIntentSourceGuard;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$phase = 'BOOTSTRAP';
try {
    $bootstrap = dirname(__DIR__, 4) . '/src/autoload.php';
    $configPath = dirname(__DIR__, 4) . '/config/sif.php';
    if (!is_file($bootstrap) || !is_file($configPath)) {
        throw new \RuntimeException('REDSYS_INTENT_DEPENDENCY_UNAVAILABLE');
    }
    require $bootstrap;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

    $config = require $configPath;
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['redsys_intent_signed_path'] ?? '/api/redsys/intents/create.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['redsys']['intent_create_roles'] ?? [])
    )));
    if ($allowedRoles === [] || array_intersect($roles, $allowedRoles) === []) {
        throw SifException::forbidden('Redsys payment intent role is not authorized');
    }

    // Actor identity is authoritative from the signed request, never from JSON.
    $payload['created_by'] = (string) ($actor['actor_id'] ?? '');

    // Authorised internal actors must still use channel-specific economic
    // preflight. A signed caller cannot create an extra CURS/GRUP/REGAL/USOC
    // DS_ORDER through this generic fallback.
    $sourceInput = $payload['source_type'] ?? '';
    if (!is_string($sourceInput)) {
        throw SifException::validation('Invalid Redsys source type');
    }
    $sourceType = strtoupper(trim($sourceInput));
    // Never trust a browser/body renewal marker. Only a signed PAY confirmation.
    unset($payload['fresh_checkout']);
    if ($sourceType === 'PACK' && in_array('PAYMENT_CHANNEL',$roles,true)
        && \Prisma\Sif\Service\RedsysLocalCheckoutRetry::enabled()) {
        $payload['fresh_checkout'] = true;
        $payload['ds_order'] = (new \Prisma\Sif\Service\RedsysDsOrderGenerator())->generate();
    }
    (new RedsysGenericIntentSourceGuard())->assertAllowed($sourceType);

    // UC-015 / DEC-PAY-BILLING-CONFIRM: an authenticated internal caller
    // is not allowed to skip fiscal confirmation by using the generic
    // Redsys intent endpoint directly. Historical callbacks/replays never
    // pass this new-intent entry point.
    if ($sourceType === 'PACK'
        && !filter_var(getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
        throw SifException::conflict('PACK fiscal confirmation is required before bank intent');
    }

    $service = new RedsysPaymentIntentService(
        new RedsysPaymentIntentRepository(),
        new UuidGenerator()
    );

    $access = $payload['payment_access'] ?? null;
    unset($payload['payment_access']);
    $checkoutReader = null;
    // Only the signed PAYMENT_CHANNEL PACK route uses this qualified
    // reader; preserve all other actor/source/host policies.
    if ($sourceType === 'PACK' && in_array('PAYMENT_CHANNEL',$roles,true)
        && (getenv('SIF_ENV') === 'development'
            || ConnectionFactory::productionPaymentReaderEnabled('PACK'))
        && getenv('PRISMA_UC130_ENABLED') !== '1'
        && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
        \Prisma\Sif\Service\RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload['idpag']??null);
        $phase = 'CONNECT_WEB_DB';
        $checkoutReader = ConnectionFactory::makePayCheckoutWebReader($config, $actor, 'PACK', 'intent');
    }
    $phase = 'CREATE_SIF_INTENT';
    if ($sourceType === 'PACK' && in_array('PAYMENT_CHANNEL',$roles,true)
        && getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED')==='1') {
        $idpag=\Prisma\Sif\Service\RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload['idpag']??null);
        $intent=\Prisma\Sif\Service\GroupedPaymentAccessOtpService::withCheckoutProof(
            $db,$checkoutReader??ConnectionFactory::makeLegacy($config),'PACK',$idpag,$access,
            static fn() => (new RedsysPackPaymentIntentService($service))->create($db,$payload,$checkoutReader));
    } else {
        $intent = $sourceType === 'PACK'
            ? (new RedsysPackPaymentIntentService($service))->create($db, $payload, $checkoutReader)
            : $service->create($db, $payload);
    }

    if ($sourceType === 'PACK') {
        \Prisma\Sif\Service\RedsysDeferredLaunchEgress::assertLegacyResponse($db,$intent);
    }
    JsonResponse::send([
        'ok' => true,
        'intent' => $intent,
    ]);
} catch (\Throwable $exception) {
    // Preserve intentional 4xx validation/auth/role errors, but never return
    // PDO, bootstrap, host, secret or stack messages in 5xx responses.
    // Native fallback also works if autoload or JsonResponse is unavailable.
    $clientError = $exception instanceof SifException
        && $exception->getCode() >= 400 && $exception->getCode() < 500;
    if ($clientError && class_exists(JsonResponse::class, false)) {
        JsonResponse::fromThrowable($exception);
        return;
    }
    $status = $clientError ? $exception->getCode()
        : ($exception instanceof SifException
            && $exception->getCode() >= 500 && $exception->getCode() < 600
            ? $exception->getCode() : 500);
    if ($status >= 500 && ($sourceType ?? null) === 'PACK') {
        $reason = $exception instanceof SifException
            ? \Prisma\Sif\Service\CourseIntentDiagnosticReason::fromMessage($exception->getMessage())
            : ($exception instanceof \PDOException ? 'DATABASE_FAILURE' : 'INTERNAL_FAILURE');
        error_log('UC015_SIF_PACK_INTENT_FAILED phase=' . $phase . ' reason=' . $reason . ' status=' . $status);
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $clientError ? $exception->getMessage() : 'REDSYS_INTENT_CREATE_FAILED',
    ], JSON_INVALID_UTF8_SUBSTITUTE);
}
