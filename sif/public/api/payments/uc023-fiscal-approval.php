<?php
declare(strict_types=1);

// UC-023 fiscal proposal and signed operator acceptance. HARD 503 persists.
// Neither an env flag nor the presence of this file may authorize first F1.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE',
    'fiscal_approval_recorded'=>false,'creates_invoice'=>false,
    'creates_payment'=>false],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
return;

require dirname(__DIR__,3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\Uc023FiscalApprovalRecorder;

if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);
    return;
}
try {
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw) || strlen($raw)>8192
        || strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]))
            !== 'application/json') {
        throw SifException::validation('Invalid UC023 fiscal acceptance content');
    }
    $config=require dirname(__DIR__,3) . '/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $auth=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator(
        $sif,new InternalApiRequestRepository(),
        (string)($auth['key_id']??''),(string)($auth['secret']??''),
        (int)($auth['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$raw,'POST','/api/payments/uc023-fiscal-approval.php');
    $input=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($input) || !array_is_list(array_keys($input)) === false) {
        // The exact expected key set below is authoritative. Never cast
        // a list into a fiscal acceptance object.
    }
    if (!is_array($input) || !is_string($input['action']??null)) {
        throw SifException::validation('Invalid UC023 approval request');
    }
    $action=$input['action'];
    if (!in_array($action,['PREVIEW','CONFIRM'],true)) {
        throw SifException::validation('Unknown UC023 fiscal action');
    }
    $keys=['action','id_insc','idpag','amount','billing_mode'];
    if ($input['billing_mode']??null==='SAVED_ENTITY') {
        $keys[]='billing_entity_id';
        $keys[]='billing_province';
    } elseif (($input['billing_mode']??null)==='ORIGINAL') {
        $keys[]='billing_province';
    } elseif (($input['billing_mode']??null)==='CUSTOM') {
        $keys[]='billing_custom';
    } else {
        throw SifException::validation('Unsupported UC023 fiscal billing mode');
    }
    if ($action==='CONFIRM') {
        array_push($keys,'confirmed_fiscal_snapshot','expected_fingerprint','request_id');
    }
    if (array_keys($input)!==$keys) {
        throw SifException::validation('UC023 fiscal request has unknown or missing fields');
    }
    $web=ConnectionFactory::makeLegacy($config);
    $intranet=ConnectionFactory::makeLegacyIntranet($config);
    $writer=new Uc023FiscalApprovalRecorder();
    if ($action==='PREVIEW') {
        $result=$writer->preview($sif,$web,$intranet,$input,$actor);
    } else {
        if (!is_string($input['expected_fingerprint'])
            || !is_string($input['request_id'])) {
            throw SifException::validation('UC023 confirmation key missing');
        }
        $result=$writer->confirm(
            $sif,$web,$intranet,$input,$actor,
            $input['expected_fingerprint'],$input['request_id']
        );
    }
    JsonResponse::send($result,200);
} catch (\Throwable $e) {
    JsonResponse::fromThrowable($e);
}
