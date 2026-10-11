<?php

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Service\RedsysSignatureValidator;

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $merchantCode = trim((string) ($config['redsys']['merchant_code'] ?? ''));
    if ($merchantCode === '') {
        throw new \RuntimeException('SIF_REDSYS_MERCHANT_CODE_NOT_CONFIGURED');
    }
    $validator = new RedsysSignatureValidator(
        (string) ($config['redsys']['merchant_key'] ?? ''),
        $merchantCode
    );
    $service = new RedsysCallbackService(
        new RedsysPaymentIntentRepository(),
        new RedsysNotificationRepository(),
        new RedsysCallbackQueueRepository(new UuidGenerator()),
        new IncidentRepository()
    );
    $payload = $validator->decodeAndVerify($_POST);

    JsonResponse::send($service->receiveCallback($db, $payload, true));
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
