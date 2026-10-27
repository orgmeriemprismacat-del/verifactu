<?php

declare(strict_types=1);

/**
 * UC-111 internal status check after an uncertain WEB -> PAY staging call.
 * POST/HMAC only; OFF by default. Audit request claims are the only writes.
 * Does not approve a degree, stage again, send mail or grant any balance.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NovicePromotionStageRecoveryReader;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED'],405);
    return;
}
if (getenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED') !== '1') {
    JsonResponse::send(['ok'=>false,'error'=>'UC111_RECOVERY_DISABLED'],503);
    return;
}

try {
    if (($_SERVER['CONTENT_TYPE'] ?? null) !== 'application/json') {
        throw SifException::validation('UC111 recovery requires JSON.');
    }
    $length = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (!is_string($length) || !ctype_digit($length)
        || (int)$length < 1 || (int)$length > 512) {
        throw SifException::validation('Invalid UC111 recovery body size.');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $raw = file_get_contents('php://input', false, null, 0, 513);
    if (!is_string($raw) || strlen($raw) !== (int)$length) {
        throw SifException::validation('Incomplete UC111 recovery request.');
    }
    $path = '/api/novice-promotion/recovery.php';
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,new InternalApiRequestRepository(),
        (string)($internal['key_id'] ?? ''),
        (string)($internal['secret'] ?? ''),
        (int)($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER,$raw,'POST',$path);
    // Exactly the explicit WEB staging authority, never generic INTRANET or secretary.
    $permitted = array_values(array_filter(array_map(
        static fn(string $v): string => strtoupper(trim($v)),
        explode(',',(string)getenv('SIF_NOVICE_ENROLLMENT_STAGE_ROLES'))
    )));
    $roles = array_map(
        static fn(mixed $v): string => strtoupper(trim((string)$v)),
        (array)($actor['roles'] ?? [])
    );
    if ($permitted === [] || array_intersect($permitted,$roles) === []) {
        throw SifException::forbidden('UC111 recovery role denied.');
    }
    $payload = json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)
        || count($payload) !== 3
        || array_keys($payload) !== ['action','source','id_insc']
        || ($payload['action'] ?? null) !== 'lookup_jasom_stage'
        || ($payload['source'] ?? null) !== 'WEB_SERVER_CANONICAL') {
        throw SifException::validation('Invalid UC111 recovery action.');
    }
    $id = NovicePromotionStageRecoveryReader::enrollmentId($payload['id_insc']);
    $result = (new NovicePromotionStageRecoveryReader())->lookup($db,$id);
    JsonResponse::send(['ok'=>true,'recovery'=>$result]);
} catch (Throwable $exception) {
    $status=(int)$exception->getCode();
    if (!in_array($status,[401,403,409,422,503],true)) $status=503;
    // No enrollment numbers, personal data, SQL, hashes or HMAC secrets.
    JsonResponse::send(['ok'=>false,'error'=>'UC111_RECOVERY_UNAVAILABLE'],$status);
}
