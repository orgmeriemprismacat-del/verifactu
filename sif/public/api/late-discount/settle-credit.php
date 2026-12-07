<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountCreditSettlementHttpPolicy;
use Prisma\Sif\Service\LateDiscountDirectCreditSettlementService;
use Prisma\Sif\Service\LateDiscountFiscalRuntime;
use Prisma\Sif\Service\LateDiscountPayerContext;
use Prisma\Sif\Service\LateDiscountPayerRuntime;
use Prisma\Sif\Service\LateDiscountPostFiscalReconciliation;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);
    return;
}
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 canonical credit settlement is disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw) || strlen($raw)>4096) {
        throw SifException::validation('UC090 credit payload too large.');
    }
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if (!in_array(($config['env']??null), ['development', 'preproduction'], true)) {
        throw SifException::unavailable('UC090 credit requires DEV fiscal environment.');
    }
    $db=ConnectionFactory::make($config);
    if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 credit requires strict SIF DEV database.');
    }
    $internal=$config['internal_api']??[];
    $portalSecret=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if ($portalSecret!=='' && $portalSecret===(string)($internal['secret']??'')) {
        throw SifException::unavailable('UC090 staff/portal HMAC boundary unavailable.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/settle-credit.php');
    $p=LateDiscountCreditSettlementHttpPolicy::parse($raw);
    $roles=static fn(string $name):array=>array_values(array_unique(array_filter(
        array_map('trim',explode(',',(string)(getenv($name)?:'')))
    )));
    $creditRoles=$roles('SIF_UC090_CREDIT_SETTLEMENT_ROLES');
    $caseRoles=$roles('SIF_UC090_APPROVAL_ROLES');
    if ($creditRoles===[] || $caseRoles===[]) {
        throw SifException::unavailable('UC090 monetary and fiscal case-role policies are required.');
    }
    $context=(new LateDiscountPayerContext())->locate($db,$p['case_id']);
    $fiscal=LateDiscountFiscalRuntime::historical(
        $db,$config,$actor,$caseRoles,LateDiscountPayerContext::command($context));
    $service=new LateDiscountDirectCreditSettlementService($db,
        new LateDiscountPostFiscalReconciliation($db,$fiscal),$fiscal,
        LateDiscountPayerRuntime::storage(),$creditRoles);
    $result=match($p['action']) {
        'preview'=>$service->preview($actor,$p['case_id'],$p['holder_name']),
        'status'=>$service->status($actor,$p['case_id'],$p['request_id'],$p['holder_name']),
        'confirm'=>$service->confirm($actor,$p['case_id'],$p['request_id'],
            $p['holder_name'],$p['expected_fingerprint']),
    };
    unset($result['holder_nif_cif']);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (SifException $error) {
    $code=(int)$error->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'CREDIT_SETTLEMENT_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
} catch (InvalidArgumentException|JsonException) {
    JsonResponse::send(['ok'=>false,'status'=>'CREDIT_SETTLEMENT_INVALID'],422);
} catch (DomainException) {
    JsonResponse::send(['ok'=>false,'status'=>'CREDIT_SETTLEMENT_REVIEW_REQUIRED'],409);
} catch (Throwable) {
    // Includes unknown COMMIT acknowledgment. Reconcile SAME business request
    // before acting again; never claim an unconfirmed credit was created.
    JsonResponse::send(['ok'=>false,'status'=>'CREDIT_SETTLEMENT_ACK_UNKNOWN'],503);
}
