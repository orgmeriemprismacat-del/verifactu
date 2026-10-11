<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DashboardMetricsRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DashboardAuthorizationPolicy;
use Prisma\Sif\Service\DashboardNotificationService;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

try {
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || strlen($rawBody) > 65536) {
        throw SifException::validation('Invalid request size');
    }

    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internal['dashboard_signed_path'] ?? '/api/dashboard/index.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid dashboard request JSON');
    }
    $dashboard = $config['dashboard'] ?? [];
    $policy = new DashboardAuthorizationPolicy();
    $service = new DashboardNotificationService(
        $db,
        $policy,
        (array) ($dashboard['read_roles'] ?? []),
        (array) ($dashboard['publish_roles'] ?? []),
        (string) ($config['env'] ?? 'unknown')
    );
    $action = strtolower(trim((string) ($payload['action'] ?? '')));

    if ($action === 'summary') {
        $policy->assertAllowed($actor, (array) ($dashboard['read_roles'] ?? []));
        JsonResponse::send(['ok' => true, 'data' => (new DashboardMetricsRepository())->snapshot($db)]);
        return;
    }
    if ($action === 'notifications') {
        JsonResponse::send($service->feed($actor, (int) ($payload['limit'] ?? 50)));
        return;
    }
    if ($action === 'mark_read') {
        JsonResponse::send($service->markRead($actor, (string) ($payload['uuid_notification'] ?? '')));
        return;
    }
    if ($action === 'publish') {
        $notification = $payload['notification'] ?? null;
        if (!is_array($notification)) {
            throw SifException::validation('Missing dashboard notification');
        }
        JsonResponse::send($service->publish($actor, $notification));
        return;
    }
    throw SifException::validation('Unknown dashboard action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
