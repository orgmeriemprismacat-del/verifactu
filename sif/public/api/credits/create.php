<?php

declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\CreditCreationWorkflow;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST'); throw new \RuntimeException('POST required', 405);
    }
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') {
        throw new \RuntimeException('JSON required', 415);
    }
    $body = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($body) || strlen($body) > 16384) throw new \RuntimeException('Credit request too large', 413);
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config); $auth = $config['internal_api'];
    $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(), (string) $auth['key_id'],
        (string) $auth['secret'], (int) $auth['max_clock_skew_seconds']))->authenticate($_SERVER, $body, 'POST', '/api/credits/create.php');
    try { $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR); }
    catch (\JsonException) { throw SifException::validation('Invalid credit JSON'); }
    if (!is_array($payload) || array_is_list($payload)) throw SifException::validation('Credit object required');
    $result = (new CreditCreationWorkflow($db, $config))->run($actor, $payload);
    unset($result['payment_audit_changeset']);
    if(($result['uc004_projection_required']??false)===true){
        try{
            (new \Prisma\Sif\Service\Uc004MultilineWebProjection())->sync($db,ConnectionFactory::makeLegacy($config),$result['uuid_factura']);
            $result['projection_status']='APPLIED';
        }catch(\Throwable $e){
            error_log('SIF_UC004_CREDIT_PROJECTION_PENDING');
            $result['projection_status']='PENDING_RECOVERY';
        }
    }
    JsonResponse::send($result);
} catch (\Throwable $e) {
    $code = (int) $e->getCode();
    $status = in_array($code, [400,401,403,404,405,409,413,415,422,429,503], true) ? $code : 503;
    JsonResponse::send(['ok' => false, 'error' => $status === 503 ? 'Credit workflow unavailable; consult case status before retrying' : $e->getMessage()], $status);
}
