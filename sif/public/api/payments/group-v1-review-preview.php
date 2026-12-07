<?php
declare(strict_types=1);

/**
 * P1 historical GRUP V1 receipt / SIF cross-check for authorized DEV staff.
 * No business writes; no bank settlement conclusion; no historical F1 emission.
 */
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\GroupV1ReviewEvidence;
use Prisma\Sif\Service\GroupV1SifReadOnlyPreviewService;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
    || getenv('SIF_GROUP_V1_REVIEW_PREVIEW_ENABLED') !== '1'
    || $host !== (getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')) {
    JsonResponse::send(['ok' => false, 'error' => 'Review unavailable'], 503);
    return;
}
$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '' || strlen($raw) > 2048) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid request'], 400);
    return;
}
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    GroupV1SifReadOnlyPreviewService::assertDevelopmentConfiguration($config);
    $sif = ConnectionFactory::make($config);
    GroupV1SifReadOnlyPreviewService::assertDevelopmentDatabase($sif);
    $api = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $sif, new InternalApiRequestRepository(),
        (string) ($api['key_id'] ?? ''), (string) ($api['secret'] ?? ''),
        (int) ($api['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST',
        '/api/payments/group-v1-review-preview.php');
    $context = (new \Prisma\Sif\Service\PaymentAuditContextFactory())->build(
        $config, $actor, [], 'VIEW', 'INTRANET', 'UC086_PAYMENT_REVIEW'
    );
    $context['changeset'] = ['scope' => 'PAYMENTS_GROUP-V1-REVIEW-PREVIEW'];
    $result = (new \Prisma\Sif\Service\PaymentActionGateway(
        $sif, new \Prisma\Sif\Database\TransactionRunner($sif),
        new \Prisma\Sif\Repository\PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator())
    ))->run($context, function () use ($sif, $config, $actor, $raw, $api): array {
        $allowed = array_values(array_filter(array_map(
            static fn (mixed $v): string => strtoupper(trim((string) $v)),
            (array) ($api['legacy_recovery_read_roles'] ?? [])
        )));
        $granted = array_values(array_filter(array_map(
            static fn (mixed $v): string => strtoupper(trim((string) $v)),
            (array) ($actor['roles'] ?? [])
        )));
        if ($allowed === [] || !array_intersect($allowed, $granted)) {
            throw SifException::forbidden('Historical finance review role required');
        }
        $request = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($request) || count($request) !== 2
            || !array_key_exists('ds_order', $request)
            || !array_key_exists('payload_sha256', $request)
            || !is_string($request['ds_order'])
            || !is_string($request['payload_sha256'])) {
            throw SifException::validation('Invalid review reference');
        }
        $receipt = GroupV1ReviewEvidence::load(
            trim((string) getenv('SIF_GROUP_LEGACY_REVIEW_DIR')),
            $request['ds_order'], $request['payload_sha256']
        );
        $signed = GroupV1ReviewEvidence::reverify(
            $receipt,
            trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_KEY')),
            trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_MERCHANT_CODE')),
            trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_TERMINAL'))
        );
        $result = (new GroupV1SifReadOnlyPreviewService())->inspect($sif, $signed);
        return ['ok' => true, 'dry_run' => true,
            'signed_order_sha256' => hash('sha256', $signed['order']),
            'signed_payload_sha256' => $signed['payload_hash'],
            'review' => $result];
    });
    JsonResponse::send($result);
} catch (\Throwable $error) {
    error_log('GROUP_V1_SIF_PREVIEW_ERROR:' . get_class($error));
    JsonResponse::send(['ok' => false, 'status' => 'REVIEW_REQUIRED',
        'ready_for_write' => false, 'error' => 'Review unavailable'], 503);
}
