<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\GroupSchoolDebtReadService;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '' || strlen($raw) > 2048) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid request body'], 400);
    return;
}

try {
    // This endpoint is deliberately read-only and restricted to isolated
    // DEV/TEST. Do NOT add a 'commit' action here or trust PAY/browser claims.
    if (getenv('SIF_GROUP_SCHOOL_DEBT_PREVIEW_ENABLED') !== '1'
        || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev','development','test'], true)) {
        throw SifException::conflict('School debt finance preview is disabled');
    }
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
        (string) (getenv('SIF_INTERNAL_GROUP_SCHOOL_DEBT_PREVIEW_SIGNED_PATH')
            ?: '/api/groups/school-debt-preview.php')
    );
    $allowed = array_values(array_unique(array_filter(array_map(
        static fn ($role): string => strtoupper(trim((string) $role)),
        (array) (($config['payment_link_revocation'] ?? [])['write_roles'] ?? [])
    ))));
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    if ($allowed === [] || array_intersect($allowed, $roles) === []
        || in_array('PAYMENT_CHANNEL', $roles, true)) {
        throw SifException::forbidden('Finance-only backoffice authority required');
    }

    $payload = json_decode($raw, true);
    if (!is_array($payload)
        || array_diff(array_keys($payload), ['action', 'uuid_operation', 'idpag']) !== []
        || ($payload['action'] ?? null) !== 'preview'
        || !is_string($payload['uuid_operation'] ?? null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',
            $payload['uuid_operation']) !== 1
        || !is_int($payload['idpag'] ?? null)
        || $payload['idpag'] < 1) {
        throw SifException::validation('Invalid original GRUP finance-preview identity');
    }
    $result = (new GroupSchoolDebtReadService())->inspect(
        $db, $payload['uuid_operation'], $payload['idpag']
    );
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
