<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\WithdrawnDebtPaymentLinkService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '' || strlen($raw) > 4096) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $raw, 'POST',
        (string) ($internal['withdrawn_debt_checkout_signed_path']
            ?? '/api/withdrawn-course-debt/checkout.php')
    );
    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role required');
    }
    $payload = json_decode($raw, true);
    if (!is_array($payload)
        || !in_array(($payload['action'] ?? null), ['preview', 'start'], true)
        || !is_string($payload['token'] ?? null)
        || preg_match('/^[a-f0-9]{64}$/D', $payload['token']) !== 1
    ) {
        throw SifException::validation('Invalid withdrawn-debt PAY link request');
    }
    $service = new WithdrawnDebtPaymentLinkService();
    if ($payload['action'] === 'preview') {
        $result = $service->preview($db, $payload['token']);
    } else {
        if (($payload['confirmed'] ?? null) !== true
            || !is_string($payload['billing_fingerprint'] ?? null)
            || !is_array($payload['payer'] ?? null)
        ) {
            throw SifException::validation('Confirmed existing invoice recipient and payer are required');
        }
        $web = ConnectionFactory::makeLegacy($config);
        $terminal = trim((string) getenv('REDSYS_TERMINAL'));
        $result = $service->start(
            $db, $web, $payload['token'],
            $payload['billing_fingerprint'],
            $payload['payer'],
            $terminal
        );
    }
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
