<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\StudentEconomyReadRepository;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\StudentEconomyQueryService;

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
    $signedPath = (string) (
        $internalApi['student_economy_signed_path']
        ?? '/api/students/economy.php'
    );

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
        $signedPath
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if ($action !== 'view') {
        throw SifException::validation('Unknown student economy action');
    }

    $idInscRaw = $payload['id_insc'] ?? null;
    if (filter_var($idInscRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        throw SifException::validation('Invalid enrollment id');
    }

    $economyConfig = $config['student_economy'] ?? [];
    $readRoles = (array) (
        $economyConfig['read_roles']
        ?? ($config['invoice_query']['full_read_roles'] ?? [])
    );
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];

    $service = new StudentEconomyQueryService(
        $legacyDb,
        $sifDb,
        new StudentEconomyReadRepository(),
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        (string) ($issuer['nif'] ?? ''),
        $readRoles
    );

    JsonResponse::send($service->view($actor, (int) $idInscRaw));
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
