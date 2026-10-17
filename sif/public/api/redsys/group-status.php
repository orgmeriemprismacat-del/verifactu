<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RedsysGroupPaymentStatusService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$body = file_get_contents('php://input');
if (!is_string($body) || strlen($body) > 4096) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid request body'], 400);
    return;
}
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $body, 'POST', '/api/redsys/group-status.php'
    );
    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role required');
    }

    $input = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($input)
        || !in_array(array_keys($input), [
            ['ds_order', 'idpag'],
            ['ds_order', 'idpag', 'uuid_intent'],
        ], true)
        || !is_string($input['ds_order'] ?? null)
        || (!is_int($input['idpag']) && !is_string($input['idpag']))) {
        throw SifException::validation('Invalid GRUP status input');
    }
    $idpagText = (string) $input['idpag'];
    if (!ctype_digit($idpagText) || (string) (int) $idpagText !== $idpagText
        || (int) $idpagText <= 0) {
        throw SifException::validation('Invalid group IDPAG');
    }

    $intentUuid = $input['uuid_intent'] ?? null;
    if ($intentUuid !== null && (!is_string($intentUuid)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $intentUuid) !== 1)) {
        throw SifException::validation('Invalid GRUP status intent UUID');
    }

    $service = new RedsysGroupPaymentStatusService(
        new RedsysPaymentIntentRepository(),
        new RedsysNotificationRepository(),
        new RedsysCallbackQueueRepository(new UuidGenerator())
    );
    JsonResponse::send([
        'ok' => true,
        'payment' => $service->status(
            $db, $input['ds_order'], (int) $idpagText, $intentUuid
        ),
    ]);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
