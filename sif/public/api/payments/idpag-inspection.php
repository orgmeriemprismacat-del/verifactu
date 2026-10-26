<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\IdpagInspectionRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\IdpagInspectionService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$web = null;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Method not allowed', 405);
    }
    if (getenv('SIF_IDPAG_INSPECTION_ENABLED') !== '1') {
        throw SifException::unavailable('IDPAG inspection is not enabled');
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw) > 16384) throw SifException::validation('Invalid inspection request');
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(), (string) ($auth['key_id'] ?? ''),
        (string) ($auth['secret'] ?? ''), (int) ($auth['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/payments/idpag-inspection.php');
    $events = new PaymentActionEventRepository(new UuidGenerator());
    $factory = new PaymentAuditContextFactory();
    $reject = static function (string $reason, string $action) use ($db, $events, $factory, $config, $actor): void {
        $context = $factory->build($config, $actor, [], $action, 'RECONCILIATION', $reason);
        $events->append($db, $context + ['result' => 'REJECTED', 'is_terminal' => true]);
    };
    $allowed = array_values(array_filter(array_map('trim', explode(',', (string) getenv('SIF_IDPAG_INSPECTION_READ_ROLES')))));
    $allowed = array_map('strtoupper', $allowed);
    $granted = array_values(array_intersect($allowed, array_map('strtoupper', $actor['roles'] ?? [])));
    if ($granted === []) {
        $reject('UC025A_ACCESS_DENIED', 'ACCESS_DENIED');
        throw SifException::forbidden('IDPAG inspection role is not authorized');
    }
    $actor['effective_role'] = $granted[0];
    $payload = json_decode($raw, true);
    if (!is_array($payload) || !in_array($payload['action'] ?? null, ['search_idpag_candidates', 'inspect_idpag'], true)) {
        $reject('UC025A_INVALID_REQUEST', 'VALIDATION_REJECTED');
        throw SifException::validation('Invalid IDPAG inspection action');
    }
    try {
        $context = $factory->build($config, $actor,
            ['correlation_id' => $payload['correlation_id'] ?? $actor['request_id']],
            $payload['action'] === 'inspect_idpag' ? 'VIEW' : 'SEARCH', 'RECONCILIATION');
    } catch (SifException $error) {
        $reject('UC025A_INVALID_METADATA', 'VALIDATION_REJECTED');
        throw $error;
    }
    $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
    $result = $gateway->run($context, static function (PDO $sif) use (&$web, $payload, $config): array {
        // Connect inside the audited attempt so source outages have a terminal.
        $web = ConnectionFactory::makeLegacy($config);
        $web->exec('SET TRANSACTION READ ONLY');
        $web->beginTransaction();
        try {
            $result = (new IdpagInspectionService(new IdpagInspectionRepository()))->inspect($web, $sif, $payload);
        } finally {
            if ($web->inTransaction()) $web->rollBack(); // Read-only snapshot, no write to commit.
        }
        // No personal data or raw external receipts in the action ledger.
        $result['payment_audit_changeset'] = [
            'operation' => $payload['action'], 'diagnostic_only' => true,
            'classification' => $result['classification'],
        ];
        return $result;
    });
    unset($result['payment_audit_changeset']);
    JsonResponse::send($result);
} catch (Throwable $error) {
    if ($web instanceof PDO && $web->inTransaction()) $web->rollBack();
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 409, 422, 503], true) ? $code : 503;
    JsonResponse::send(['ok' => false, 'error' => $status >= 500 ? 'IDPAG inspection unavailable' : $error->getMessage()], $status);
}
