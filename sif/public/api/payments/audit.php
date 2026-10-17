<?php
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionHistoryRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionHistoryService;
use Prisma\Sif\Service\PaymentAuditContextFactory;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405); return;
}
try {
    $raw = file_get_contents('php://input');
    if ($raw === false) { throw SifException::validation('Could not read body'); }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)))->authenticate(
            $_SERVER, $raw, 'POST', '/api/payments/audit.php');
    $events = new PaymentActionEventRepository(new UuidGenerator());
    $context = (new PaymentAuditContextFactory())->build($config, $actor, [], 'SEARCH', 'SIF_API');
    $payload = json_decode($raw, true);
    if (!is_array($payload) || !in_array($payload['action'] ?? 'search', ['search', 'export'], true)) {
        $events->append($db, array_merge($context, ['action' => 'VALIDATION_REJECTED',
            'result' => 'REJECTED', 'is_terminal' => true, 'reason_code' => 'UC086_INVALID_QUERY']));
        throw SifException::validation('Invalid audit query');
    }
    $service = new PaymentActionHistoryService($db, $events, new PaymentActionHistoryRepository());
    // No role inheritance from economic reads or writes. No config = no access.
    $readRoles = $config['payment_audit']['read_roles']
        ?? explode(',', (string) (getenv('SIF_PAYMENT_AUDIT_READ_ROLES') ?: ''));
    JsonResponse::send($service->read($actor, (array) $readRoles,
        array_intersect_key($payload, array_flip(['uuid_payment', 'correlation_id', 'limit', 'before_id'])),
        $context, ($payload['action'] ?? 'search') === 'export'));
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
