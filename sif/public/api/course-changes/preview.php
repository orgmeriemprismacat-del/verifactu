<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\CourseChangeCommandService;
use Prisma\Sif\Service\CourseChangeEconomicPlanner;
use Prisma\Sif\Service\CourseChangeImpactClassifier;
use Prisma\Sif\Service\CourseChangePreviewService;
use Prisma\Sif\Service\InternalApiAuthenticator;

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
        (string) ($internalApi['course_change_signed_path'] ?? '/api/course-changes/preview.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $configCourse = $config['course_change'] ?? [];
    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $previewRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($configCourse['preview_roles'] ?? [])
    )));
    if ($previewRoles === [] || array_intersect($roles, $previewRoles) === []) {
        throw SifException::forbidden('Course change preview role is not authorized');
    }

    $service = new CourseChangeCommandService(
        $db,
        new CourseChangePreviewService(
            $db,
            new InvoiceReadRepository(),
            new CourseChangeImpactClassifier(),
            new EnrollmentFundMovementRepository(new UuidGenerator())
        ),
        new CourseChangeEconomicPlanner(),
        new CourseChangeRepository(new UuidGenerator()),
        new NotificationOutboxRepository(new UuidGenerator()),
        (array) ($configCourse['write_roles'] ?? [])
    );

    JsonResponse::send($service->preview($actor, $payload));
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
