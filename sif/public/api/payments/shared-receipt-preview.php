<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\ManualSharedReceiptPreviewService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$raw = file_get_contents('php://input');
if (!is_string($raw)) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read JSON'], 400);
    return;
}
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $raw, 'POST',
        (string) (getenv('SIF_INTERNAL_SHARED_PREVIEW_SIGNED_PATH') ?: '/api/payments/shared-receipt-preview.php')
    );
    $context = (new \Prisma\Sif\Service\PaymentAuditContextFactory())->build(
        $config, $actor, [], 'VIEW', 'INTRANET', 'UC086_PAYMENT_REVIEW'
    );
    $context['changeset'] = ['scope' => 'PAYMENTS_SHARED-RECEIPT-PREVIEW'];
    $result = (new \Prisma\Sif\Service\PaymentActionGateway(
        $db, new \Prisma\Sif\Database\TransactionRunner($db),
        new \Prisma\Sif\Repository\PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator())
    ))->run($context, function () use ($db, $config, $actor, $raw, $internal): array {
        $roles = array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            (array) ($actor['roles'] ?? [])
        );
        $allowed = (array) (($config['payments'] ?? [])['reconcile_roles'] ?? []);
        $allowed = array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            $allowed
        );
        if ($allowed === [] || array_intersect($roles, $allowed) === []) {
            throw SifException::forbidden('Shared receipt preview is not authorized');
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)
            || ($payload['action'] ?? null) !== 'preview'
            || !is_string($payload['uuid_factura'] ?? null)
            || array_diff(array_keys($payload), ['action', 'uuid_factura']) !== []) {
            throw SifException::validation('Invalid shared receipt preview payload');
        }
        return (new ManualSharedReceiptPreviewService())->preview($db, $payload['uuid_factura']);
    });
    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
