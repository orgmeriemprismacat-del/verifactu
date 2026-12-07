<?php
declare(strict_types=1);

// Internal-only, HMAC-signed finance review; no public V1 token redemption.
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LegacyPaymentRecoveryPreviewService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$expectedHost = strtolower(trim((string) getenv('SIF_LEGACY_RECOVERY_EXPECTED_HOST')));
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
    || getenv('SIF_LEGACY_RECOVERY_PREVIEW_ENABLED') !== '1'
    || $expectedHost !== (getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')
    || !hash_equals($expectedHost, $host)) {
    JsonResponse::send(['ok' => false, 'error' => 'Recovery unavailable'], 503);
    return;
}
$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '' || strlen($raw) > 4096) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid request'], 400);
    return;
}
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    $api = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $sif, new InternalApiRequestRepository(),
        (string) ($api['key_id'] ?? ''), (string) ($api['secret'] ?? ''),
        (int) ($api['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST',
        (string) ($api['legacy_recovery_signed_path'] ?? '/api/payments/legacy-recovery-preview.php'));
    $context = (new \Prisma\Sif\Service\PaymentAuditContextFactory())->build(
        $config, $actor, [], 'VIEW', 'INTRANET', 'UC086_PAYMENT_REVIEW'
    );
    $context['changeset'] = ['scope' => 'PAYMENTS_LEGACY-RECOVERY-PREVIEW'];
    $result = (new \Prisma\Sif\Service\PaymentActionGateway(
        $sif, new \Prisma\Sif\Database\TransactionRunner($sif),
        new \Prisma\Sif\Repository\PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator())
    ))->run($context, function () use ($sif, $config, $actor, $raw, $api): array {
        $allowed = array_values(array_filter(array_map(
            static fn (mixed $v): string => strtoupper(trim((string) $v)),
            (array) ($api['legacy_recovery_read_roles'] ?? [])
        )));
        $actorRoles = array_values(array_filter(array_map(
            static fn (mixed $v): string => strtoupper(trim((string) $v)),
            (array) ($actor['roles'] ?? [])
        )));
        if ($allowed === [] || !array_intersect($allowed, $actorRoles)) {
            throw SifException::forbidden('Reconciliation role required');
        }
        $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) throw SifException::validation('Invalid JSON body');
        $legacy = ConnectionFactory::makeLegacy($config);
        $result = (new LegacyPaymentRecoveryPreviewService())->preview($legacy, $sif, $payload);
        return $result;
    });
    JsonResponse::send($result);
} catch (\Throwable $error) {
    error_log('LEGACY_RECOVERY_PREVIEW_ERROR:' . get_class($error));
    JsonResponse::send(['ok' => false, 'error' => 'Recovery review unavailable'], 503);
}
