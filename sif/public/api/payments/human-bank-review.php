<?php

// UC023 staged internal API, intentionally CLOSED until joint UI/SIF release.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','message'=>'UC023 human review integration is not enabled.']);
return;

// Below this hard gate is the audited future POST pathway. Do not remove
// the gate until authorized acceptance and explicit deployment approval.
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\ManualBankHumanReviewActionGateway;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);
    return;
}
$raw = file_get_contents('php://input');
if (!is_string($raw) || strlen($raw) > 16384) {
    JsonResponse::send(['ok'=>false,'error'=>'Invalid body'],400);
    return;
}
try {
    $config = require dirname(__DIR__,3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER,$raw,'POST','/api/payments/human-bank-review.php');

    $data = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw SifException::validation('Invalid human-bank review request');
    }
    $result = (new ManualBankHumanReviewActionGateway())->record($db,$actor,$data);
    JsonResponse::send($result);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
