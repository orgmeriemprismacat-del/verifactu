<?php

declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    // Never leak hosting paths, PDO DSNs or PHP bootstrap errors to PAY.
    // Both files are server-private; do not expose their existence/details.
    $bootstrap = dirname(__DIR__, 3) . '/src/autoload.php';
    $configPath = dirname(__DIR__, 3) . '/config/sif.php';
    if (!is_file($bootstrap) || !is_file($configPath)) {
        throw new \RuntimeException('REDSYS_COURSE_STATUS_DEPENDENCY_UNAVAILABLE');
    }
    @require $bootstrap;

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
        return;
    }

    $rawBody = file_get_contents('php://input');
    if (!is_string($rawBody) || strlen($rawBody) > 4096) {
        JsonResponse::send(['ok' => false, 'error' => 'Invalid request body'], 400);
        return;
    }

    $config = @require $configPath;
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
        (string) ($internalApi['redsys_course_status_signed_path'] ?? '/api/redsys/course-status.php')
    );

    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role is required');
    }

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $dsOrder = RedsysCoursePaymentStatusService::assertLiteralOrder($payload['ds_order'] ?? null);
    $idpag = RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload['idpag'] ?? null);

    $service = new RedsysCoursePaymentStatusService(
        new RedsysPaymentIntentRepository(),
        new RedsysNotificationRepository(),
        new RedsysCallbackQueueRepository(new UuidGenerator())
    );

    JsonResponse::send([
        'ok' => true,
        'payment' => \Prisma\Sif\Service\RedsysReturnOutcome::decorate($db, $service->status($db, $dsOrder, $idpag)),
    ]);
} catch (\Throwable $exception) {
    // Preserve only deliberate client-side auth/validation codes. No raw
    // database, bootstrap, transport or stack messages in 5xx responses.
    // This native fallback works even if the autoloader itself failed.
    $isClientError = $exception instanceof SifException
        && $exception->getCode() >= 400 && $exception->getCode() < 500;
    if ($isClientError && class_exists(JsonResponse::class, false)) {
        JsonResponse::fromThrowable($exception);
        return;
    }
    $httpStatus = $isClientError ? $exception->getCode()
        : ($exception instanceof SifException
            && $exception->getCode() >= 500 && $exception->getCode() < 600
            ? $exception->getCode() : 500);
    http_response_code($httpStatus);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $isClientError ? $exception->getMessage() : 'REDSYS_COURSE_STATUS_UNAVAILABLE',
    ], JSON_INVALID_UTF8_SUBSTITUTE);
}
