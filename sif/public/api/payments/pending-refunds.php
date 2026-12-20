<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\RefundRegistrationWorkflow;
use Prisma\Sif\Service\RefundRegistrationConfiguration;

require dirname(__DIR__,3).'/src/autoload.php';
header('Cache-Control: no-store');
try {
    require_once dirname(__DIR__,3).'/config/load-runtime-secrets.php';
} catch (Throwable) {
    http_response_code(503);
    exit;
}
if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
    || !in_array($_SERVER['HTTP_HOST']??'', ['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true)
    || ($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    http_response_code(404);
    exit;
}
try {
    $base=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($base);
    $internal=$base['internal_api']??[];
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($raw)||strlen($raw)>16384) throw new DomainException();
    $identity=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/payments/pending-refunds.php');
    $cmd=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (in_array($cmd['action']??null,['notice_list','notice_ack'],true)) {
        $response=\Prisma\Sif\Service\PendingRefundInboxSync::run($db,$identity,$cmd);
        JsonResponse::send($response,200);
        return;
    }
    $actor=$identity['actor_id'];
    $service=new PendingRefundCases($db);
    $write=($cmd['action']??null)!=='list';
    if (!in_array($write?'FAC044_WRITE':'FAC044_READ',$identity['roles'],true)
        || ($write && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1')) {
        http_response_code(403);
        exit;
    }
    if (in_array($cmd['action']??null,['transfer_preview','transfer_confirm','transfer_status'],true)) {
        if (getenv('SIF_TRANSITIONAL_RESERVED_TRANSFER_DEV')!=='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            ||!in_array('FAC044_TRANSFER',$identity['roles'],true)) throw new DomainException();
        $file=dirname(__DIR__,3).'/private/reserved-transfer.php';
        if (!is_file($file)||is_link($file)) throw new RuntimeException();
        $private=require $file;
        $result=\Prisma\Sif\Service\ReservedTransferWorkflow::run($db,$base,$identity,$cmd,$private);
        JsonResponse::send(['ok'=>true,'transfer'=>$result],200);
        return;
    }
    $registration=in_array($cmd['action']??null,['preview_registration','confirm_registration'],true);
    if (!$registration && ($db->beginTransaction()!==true || !$db->inTransaction())) {
        throw new RuntimeException('FAC044 transaction start uncertain');
    }
    $receipt=in_array($cmd['action']??null,['review_receipt','link_receipt','receipt_part'],true);
    if ($receipt || $registration) {
        $config=RefundRegistrationConfiguration::fromEnvironment($base);
        $policy=$config['refund_registration']??[];
        $allowed=array_map('strtoupper',$policy['write_roles']??[]);
        $roles=array_diff($identity['roles'],['FAC044_WRITE','FAC044_READ']);
        if (getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($policy['enabled']??false)!==true || ($policy['transitional_only']??false)!==true
            || !method_exists(RefundRegistrationWorkflow::class,'verifiedTransitionalProjectionPlan')
            || ($cmd['action']!=='receipt_part' && (!method_exists(RefundRegistrationWorkflow::class,'verifiedTransitionalSettlementHandoff')
                || !method_exists(RefundRegistrationWorkflow::class,'prepareSettledTransitionalProjection')
                || !method_exists(RefundRegistrationWorkflow::class,'usesTransitionalProjectionConnection')
                || !class_exists(\Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::class)))
            || !array_intersect($roles,$allowed)) {
            throw new DomainException();
        }
        if ($registration) {
            if (getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')!=='1') throw new DomainException();
            $identity['roles']=array_values($roles);
            $bridge=new \Prisma\Sif\Service\PendingRefundRegistration($db,$config);
            $result=['ok'=>true,'review'=>$bridge->handle($identity,$cmd)];
        } elseif ($cmd['action']==='receipt_part') {
            $result=['ok'=>true,'part'=>$service->receiptPart($actor,$cmd['case_id'],$cmd['version'],$cmd['offset'],$config)];
        } else {
            $result=['ok'=>true,'review'=>$service->matchReceipt($actor,$cmd['name'],$cmd,$config,$cmd['action']==='link_receipt',$identity)];
        }
    } elseif ($write) {
        $service->transition($actor,$cmd['name'],$cmd['case_id'],$cmd['version'],$cmd['action'],$cmd['reason'],$cmd['selected']??[]);
        $result=['ok'=>true];
    } else {
        $result=['ok'=>true]+$service->page($actor,$cmd['after']??'',($cmd['view']??'')==='summary');
    }
    if (!$registration && (!$db->inTransaction() || $db->commit()!==true || $db->inTransaction())) {
        throw new RuntimeException('FAC044 commit uncertain; reconcile original action');
    }
    // The operation ID is only for a trusted post-commit orchestrator with
    // fresh WEB/SIF sessions and the shared fence. V5 receives no new fields.
    if (isset($result['review'])) {
        $result['review']=\Prisma\Sif\Service\PendingRefundRegistration::receiptResponse($result['review']);
    }
    JsonResponse::send($result,200);
} catch (Throwable $e) {
    try {
        if (isset($db) && $db->inTransaction() && ($db->rollBack()!==true || $db->inTransaction())) {
            throw new RuntimeException('FAC044 rollback uncertain');
        }
    } catch (Throwable $cleanup) {
        // Never send a success response or retry a mutation on this session.
        JsonResponse::send(['ok'=>false],503);
        return;
    }
    JsonResponse::send(['ok'=>false],$e instanceof DomainException ? 409 : 503);
}
