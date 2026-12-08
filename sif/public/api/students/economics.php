<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Service\StudentEconomicReadGateway;
use Prisma\Sif\Service\StudentEconomicReadService;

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
    $queryConfig = $config['student_economics'] ?? [];
    if (($queryConfig['enabled'] ?? false) !== true) {
        throw SifException::unavailable('Student economic read is disabled');
    }

    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);

    $internalApi = $config['internal_api'] ?? [];
    $signedPath = (string) (
        $internalApi['student_economics_signed_path']
        ?? '/api/students/economics.php'
    );
    $authenticator = new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    );

    $actor = $authenticator->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        $signedPath
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $idInsc = $payload['id_insc'] ?? null;
    if (!is_numeric($idInsc) || (int) $idInsc <= 0) {
        throw SifException::validation('Invalid enrollment id');
    }

    $correlationId = trim((string) ($payload['correlation_id'] ?? ''));
    if (mb_strlen($correlationId, 'UTF-8') > 120) {
        throw SifException::validation('Correlation ID is too long');
    }

    $uuidGenerator = new UuidGenerator();
    $gateway = new StudentEconomicReadGateway(
        new InternalStudentEconomicScopeResolver(
            (array) ($queryConfig['full_read_roles'] ?? []),
            (array) ($queryConfig['minimal_read_roles'] ?? [])
        ),
        new StudentEconomicReadService(
            $legacyDb,
            $sifDb,
            new StudentEconomicReadRepository(
                (int) ($queryConfig['max_enrollments'] ?? 200)
            ),
            new InvoiceQueryService(
                $sifDb,
                new InvoiceReadRepository(),
                new ResolvedInvoiceVisibilityPolicy()
            ),
            new SifAuditEventRepository($uuidGenerator),
            new PaymentActionEventRepository($uuidGenerator)
        ),
        (string) ($config['env'] ?? 'local')
    );

    JsonResponse::send(
        $gateway->view(
            $actor,
            (int) $idInsc,
            $correlationId === '' ? null : $correlationId
        )
    );
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
