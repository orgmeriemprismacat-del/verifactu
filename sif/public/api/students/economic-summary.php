<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Service\StudentEconomicQueryService;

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
    $signedPath = (string) (
        $internalApi['student_economic_signed_path']
        ?? '/api/students/economic-summary.php'
    );
    $authenticator = new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    );
    $authenticatedActor = $authenticator->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        $signedPath
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $enrollmentIds = $payload['enrollment_ids'] ?? null;
    if (!is_array($enrollmentIds)) {
        throw SifException::validation('Enrollment ids are required');
    }

    $readConfig = $config['student_economic_read'] ?? [];
    $scopeResolver = new InternalInvoiceScopeResolver(
        (array) ($readConfig['read_roles'] ?? []),
        []
    );
    $actor = $scopeResolver->resolve($authenticatedActor);

    $invoiceQuery = new InvoiceQueryService(
        $db,
        new InvoiceReadRepository(),
        new ResolvedInvoiceVisibilityPolicy()
    );
    $service = new StudentEconomicQueryService(
        $db,
        new StudentEconomicReadRepository(),
        $invoiceQuery
    );

    JsonResponse::send($service->view($actor, $enrollmentIds));
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
