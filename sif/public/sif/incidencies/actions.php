<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Service\IncidentCommandReceipt;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $panelConfig = $config['panel'] ?? [];
    $session = new IncidentPanelSession((string) ($panelConfig['session_name'] ?? 'SIFPANELSESSID'));
    $session->start();
    $actor = $session->actor();
    $session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    if (!is_string($payload['action'] ?? null)) throw SifException::validation('Invalid incident action');

    if (strtolower(trim((string) ($payload['action'] ?? ''))) === 'logout') {
        $session->destroy();
        JsonResponse::send(['ok' => true]);
        return;
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $atomic = getenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED') === '1';
    $commandRoute = in_array($action, ['command_prepare', 'command_status', 'command_cancel'], true);
    if (($atomic && !IncidentCommandReceipt::enabled()) || ($commandRoute && !$atomic)) {
        throw SifException::unavailable('Atomic incident recovery is disabled in this environment');
    }
    $db = ConnectionFactory::make($config);
    $incidentConfig = $config['incidents'] ?? [];
    $receipt = $atomic ? new IncidentCommandReceipt($db, (array) ($incidentConfig['manage_roles'] ?? [])) : null;
    if ($commandRoute) {
        if ($action === 'command_status') {
            if (isset($payload['command']) && !is_array($payload['command'])) throw SifException::validation('Invalid expected command');
            JsonResponse::send($receipt->status($actor, $payload['command'] ?? null));
        } elseif ($action === 'command_cancel') {
            if (!is_string($payload['command_id'] ?? null) || !is_string($payload['reason_code'] ?? null)) throw SifException::validation('Invalid cancellation identity');
            JsonResponse::send($receipt->cancel($actor, $payload['command_id'], $payload['reason_code']));
        } else {
            if (!is_array($payload['command'] ?? null)) throw SifException::validation('Invalid prepared command');
            JsonResponse::send($receipt->prepare($actor, $payload['command']));
        }
        return;
    }
    $service = new IncidentLifecycleService(
        $db,
        new TransactionRunner($db),
        new IncidentRepository(),
        new IncidentActionRepository(),
        (array) ($incidentConfig['read_roles'] ?? []),
        (array) ($incidentConfig['manage_roles'] ?? []),
        null,
        $receipt,
        true,
        (array) ($incidentConfig['read_actor_ids'] ?? [])
    );

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if ($action === 'summary') {
        JsonResponse::send($service->summary($actor));
        return;
    }
    if ($action === 'list') {
        $filters = $payload['filters'] ?? [];
        if (!is_array($filters)) {
            throw SifException::validation('Invalid incident filters');
        }
        $configuredMax = max(1, min(200, (int) ($incidentConfig['max_results'] ?? 100)));
        $requested = (int) ($payload['limit'] ?? $configuredMax);
        JsonResponse::send($service->list($actor, $filters, max(1, min($configuredMax, $requested))));
        return;
    }
    if ($action === 'view') {
        JsonResponse::send($service->view($actor, (int) ($payload['incident_id'] ?? 0)));
        return;
    }

    if ($action === 'open') {
        JsonResponse::send($service->open($actor, $payload));
        return;
    }

    $incidentId = (int) ($payload['incident_id'] ?? 0);
    if ($incidentId < 1) {
        throw SifException::validation('Invalid incident id');
    }

    if ($action === 'assign') {
        JsonResponse::send($service->assign($actor, $incidentId, $payload));
        return;
    }
    if ($action === 'evidence') {
        JsonResponse::send($service->addEvidence($actor, $incidentId, $payload));
        return;
    }
    if ($action === 'resolve') {
        JsonResponse::send($service->resolve($actor, $incidentId, $payload));
        return;
    }
    if ($action === 'dismiss') {
        JsonResponse::send($service->dismiss($actor, $incidentId, $payload));
        return;
    }
    if ($action === 'reopen') {
        JsonResponse::send($service->reopen($actor, $incidentId, $payload));
        return;
    }

    throw SifException::validation('Unknown incident panel action');
} catch (\Throwable $exception) {
    // Keep operational/SQL details inside the service boundary. Only explicit
    // application denials are safe to return through this session endpoint.
    if ($exception instanceof SifException
        && in_array($exception->getCode(), [400, 401, 403, 404, 409, 422], true)) {
        JsonResponse::fromThrowable($exception);
    } else {
        JsonResponse::send(['ok' => false, 'error' => 'Incident service unavailable'], 503);
    }
}
