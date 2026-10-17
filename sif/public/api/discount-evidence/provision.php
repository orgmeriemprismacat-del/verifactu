<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DiscountEvidenceCaseProvisioningService;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);
    return;
}
try {
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength < 1 || $contentLength > 4096) {
        throw SifException::validation('Invalid UC116 provision body.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096 || strlen($raw) !== $contentLength) {
        throw SifException::validation('Invalid UC116 provision body.');
    }
    $config = require dirname(__DIR__,3) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($sif, new InternalApiRequestRepository(),
        (string)($auth['key_id'] ?? ''), (string)($auth['secret'] ?? ''),
        (int)($auth['max_clock_skew_seconds'] ?? 300))
    )->authenticate($_SERVER, $raw, 'POST', '/api/discount-evidence/provision.php');
    $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || ($payload['action'] ?? '') !== 'provision'
        || !is_int($payload['id_insc'] ?? null)
        || $payload['id_insc'] < 1) {
        throw SifException::validation('Invalid UC116 provision request.');
    }
    // No implicit producer grant or permission. Dedicated role configured by operator.
    $role = trim((string)(getenv('SIF_UC116_WEB_SUBMIT_ROLE') ?: ''));
    $ttl = (string)(getenv('SIF_UC116_WEB_GRANT_SECONDS') ?: '');
    if ($role === '' || !ctype_digit($ttl)) {
        throw SifException::unavailable('UC116 producer is not configured.');
    }
    $web = ConnectionFactory::makeLegacy($config);
    $result = (new DiscountEvidenceCaseProvisioningService(new UuidGenerator()))->provision(
        $sif, $web, $payload['id_insc'],
        (string)$actor['actor_id'], (array)$actor['roles'], $role, (int)$ttl
    );
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (\Throwable $e) {
    // No exception details, PII, path, SQL, document bytes or token in response.
    $code = (int)$e->getCode();
    JsonResponse::send(['ok'=>false,'error'=>'UC116_PROVISION_REJECTED'],
        in_array($code,[401,403,409,422,503],true) ? $code : 503);
}
