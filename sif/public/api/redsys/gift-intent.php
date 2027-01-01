<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysGiftPaymentIntentService;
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
        (string) ($internalApi['redsys_gift_intent_signed_path'] ?? '/api/redsys/gift-intent.php')
    );

    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role is required');
    }

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    // A signed PAY request is not sufficient: the purchaser must have
    // confirmed the immutable fiscal recipient before Redsys intent creation.
    if (!is_array($payload['billing_confirmation'] ?? null)) {
        throw SifException::validation('Gift billing confirmation is required');
    }
    if (!filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
        || !filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
        throw SifException::conflict('Gift SIF cutover and legacy drain must be confirmed');
    }
    // Authenticated and source-qualified only; preserve legacy routing outside
    // the already admitted production REGAL circuit.
    $legacyDb = ConnectionFactory::productionPaymentReaderEnabled('REGAL')
        ? ConnectionFactory::makePayCheckoutWebReader($config, $actor, 'REGAL', 'intent')
        : ConnectionFactory::makeLegacy($config);
    $service = new RedsysGiftPaymentIntentService(
        new LegacyGiftSnapshotRepository(),
        new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ),
        new RedsysDsOrderGenerator()
    );

    $intent = $service->create($sifDb, $legacyDb, [
            'gift_id' => $payload['gift_id'] ?? null,
            'terminal' => $payload['terminal'] ?? null,
            'charge_amount' => $payload['charge_amount'] ?? null,
            'billing_confirmation' => $payload['billing_confirmation'],
            // Server-owned: HMAC request ID was claimed; never read this marker from JSON.
            'fresh_checkout' => true,
            'created_by' => (string) ($actor['actor_id'] ?? 'pay-prisma-cat'),
        ], [
            // Only server-authenticated context, never a browser-provided evidence field.
            'actor' => $actor,
            'path' => (string) ($internalApi['redsys_gift_intent_signed_path'] ?? '/api/redsys/gift-intent.php'),
            'raw_body' => $rawBody,
        ]);
    \Prisma\Sif\Service\RedsysDeferredLaunchEgress::assertLegacyResponse($sifDb,$intent);
    JsonResponse::send(['ok'=>true,'intent'=>$intent]);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}

