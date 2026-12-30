<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\RefundRegistrationWorkflow;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Service\PendingRefundRuntimeOwner;
use Prisma\Sif\Service\StudentConsultationSectionAcl;
use Prisma\Sif\Service\StudentWalletSummary;
use Prisma\Sif\Service\SensitiveDiscountPaymentFence;
use Prisma\Sif\Exception\SifException;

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
$wallet=false;$walletStage='INPUT';$walletRef='-';
try {
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($raw)||strlen($raw)>16384) throw new DomainException();
    // Only classify a possible read for diagnostics here; no authority or
    // change of configuration is derived from the unauthenticated body.
    $candidate=json_decode($raw,true,8);
    $wallet=is_array($candidate)&&($candidate['action']??null)==='wallet_summary';
    unset($candidate);
    if ($wallet) {
        $requestId=$_SERVER['HTTP_X_SIF_REQUEST_ID']??'';
        $walletRef=is_string($requestId)&&preg_match('/^[a-f0-9-]{36}$/Di',$requestId)
            ?substr(hash('sha256',$requestId),0,16):'-';
    }
    $walletStage='CONFIG';
    $sifSharedDevOwner='FAC044';
    $base=require dirname(__DIR__,3).'/config/sif.php';
    $walletStage='SIF_DB';
    $db=ConnectionFactory::make($base);
    $internal=$base['internal_api']??[];
    $walletStage='HMAC';
    $identity=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/payments/pending-refunds.php');
    $walletStage='INPUT';
    $cmd=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (in_array($cmd['action']??null,['notice_list','notice_ack'],true)) {
        $response=\Prisma\Sif\Service\PendingRefundInboxSync::run($db,$identity,$cmd);
        JsonResponse::send($response,200);
        return;
    }
    if (($cmd['action']??null)==='wallet_summary') {
        if (count($cmd)!==3 || !is_int($cmd['enrollment_id']??null)
            || $cmd['enrollment_id']<1 || $cmd['enrollment_id']>2147483647
            || !is_string($cmd['dni']??null) || trim($cmd['dni'])==='' || strlen($cmd['dni'])>150)
            throw new DomainException();
        if (!in_array('FAC044_READ',$identity['roles'],true)) {
            JsonResponse::send(['ok'=>false],403);
            return;
        }
        $walletStage='AUTHORIZATION';
        try {
            $readActor=StudentConsultationSectionAcl::walletReadActor($identity);
            StudentConsultationSectionAcl::readResolver($base,$db,$readActor,StudentConsultationSectionAcl::REFUNDS_ROUTE)
                ->resolveFull($readActor);
        } catch (SifException $error) {
            $status=$error->getCode()===403?403:503;
            $reason=in_array($error->getMessage(),[
                'STUDENT_READ_ENVIRONMENT','STUDENT_READ_PAY_REQUEST','STUDENT_READ_NORMALIZED_RBAC',
                'STUDENT_READ_SIF_SCHEMA','STUDENT_READ_CONTEXT','STUDENT_READ_INTRA_CONFIG',
                'STUDENT_READ_INTRA_CONNECTION','STUDENT_READ_INTRA_SCHEMA','STUDENT_READ_INTRA_READ_ONLY',
                'STUDENT_READ_INTRA_ACL_QUERY'],true)?$error->getMessage():'ACL';
            error_log('SIF_STUDENT_WALLET_READ_FAIL stage=AUTHORIZATION status='.$status.' reason='.$reason.' ref='.$walletRef);
            JsonResponse::send(['ok'=>false],$status);
            return;
        }
        $id=$cmd['enrollment_id'];
        // A missing gate, incompatible historical evidence or unavailable
        // cross-channel owner never translates to an available balance of zero.
        $walletStage='OWNER';
        $loadingOwner=false;
        try {
            if (getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1') {
                $result=StudentWalletSummary::review($id,'OWNER_DISABLED');
            } elseif (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()) {
                $result=StudentWalletSummary::review($id,'FENCE_DISABLED');
            } else {
                $loadingOwner=true;
                $owner=PendingRefundRuntimeOwner::load($base);
                $loadingOwner=false;
                $result=$owner===null?StudentWalletSummary::review($id,'OWNER_DISABLED')
                    :$owner->walletSummary($db,$identity,$id,$cmd['dni']);
                if (($result['status']??null)==='REVIEW') $result['reason']='EVIDENCE_UNRECONCILED';
            }
        } catch (DomainException $e) {
            $result=StudentWalletSummary::review($id,'EVIDENCE_UNRECONCILED');
        } catch (Throwable $e) {
            // Deployment readiness is distinct from a financial conclusion.
            // Unknown runtime failures still return 503; nothing returns zero.
            $configReview=$loadingOwner?StudentWalletSummary::ownerConfigurationReview($e):null;
            if ($configReview!==null) {
                $result=StudentWalletSummary::review($id,$configReview);
            } else {
                error_log('SIF_STUDENT_WALLET_READ_FAIL stage=OWNER reason='.
                    ($e instanceof SifException && $e->getMessage()==='Cross-channel fence not qualified; retry original operation'
                        ?'FENCE_NOT_QUALIFIED':match($e->getMessage()) {
                            'FAC044 shared owner not provisioned','FAC044 shared fence contract missing'=>'SHARED_OWNER_CONFIG',
                            'FAC044 withdrawal owner not provisioned','FAC044 independent transfer evidence unavailable','FAC044 wallet protection unavailable'=>'SOURCE_EVIDENCE_CONFIG',
                            default=>'OWNER_CONFIGURATION_OR_RUNTIME',
                        }).' class='.get_class($e).' ref='.$walletRef);
                throw $e;
            }
        }
        if (($result['status']??null)==='REVIEW') {
            error_log('SIF_STUDENT_WALLET_READ_REVIEW reason='.$result['reason'].' ref='.$walletRef);
        }
        JsonResponse::send($result,200);
        return;
    }
    $actor=$identity['actor_id'];
    $service=new PendingRefundCases($db);
    $write=!in_array($cmd['action']??null,['list','specialist_invoice_scope'],true);
    if (!in_array($write?'FAC044_WRITE':'FAC044_READ',$identity['roles'],true)
        || ($write && (!in_array('FAC044_READ',$identity['roles'],true)
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'))) {
        http_response_code(403);
        exit;
    }
    if (($cmd['action']??null)==='specialist_invoice_scope') {
        JsonResponse::send(['ok'=>true,'scope'=>\Prisma\Sif\Service\Fac044SpecialistDocuments::invoice($db,$actor,$cmd)],200);
        return;
    }
    if (\Prisma\Sif\Service\Uc004MultilinePendingRefund::handles($cmd['action']??null)) {
        JsonResponse::send(\Prisma\Sif\Service\Uc004MultilinePendingRefund::handle($db,$base,$identity,$cmd),200);
        return;
    }
    if (\Prisma\Sif\Service\UsocEntityPendingRefund::handles($cmd['action']??null)) {
        JsonResponse::send((new \Prisma\Sif\Service\UsocEntityPendingRefund($db,$base))->handle($identity,$cmd),200);
        return;
    }
    $registration=in_array($cmd['action']??null,['preview_registration','confirm_registration'],true);
    $transferRecovery=($cmd['action']??null)==='recover_transfer_projection';
    $recover=in_array($cmd['action']??null,['recover_projection','recover_unlinked_registration'],true)||$transferRecovery;
    $link=($cmd['action']??null)==='link_receipt';
    $operator=in_array($cmd['action']??null,['preview_operator_request','create_operator_request'],true);
    $direct=in_array($cmd['action']??null,['preview_direct_request','create_direct_request','list_direct_requests'],true);
    $protectedRetention=in_array($cmd['action']??null,['retain_protected','split_protected'],true);
    $courseCancellation=($cmd['action']??null)==='reconcile_course_cancellation_child';
    $withdrawalTransfer=in_array($cmd['action']??null,['preview_reserved_withdrawal_transfer','confirm_reserved_withdrawal_transfer'],true);
    $walletTransfer=in_array($cmd['action']??null,['preview_wallet_transfer','confirm_wallet_transfer','recover_wallet_transfer','draft_wallet_transfer'],true);
    $usocInvoice=\Prisma\Sif\Service\Fac044UsocEntityInvoice::handles($cmd['action']??null);
    $walletMulti=\Prisma\Sif\Service\StudentWalletMultiOriginTransfer::handles($cmd['action']??null);
    $giftStage=in_array($cmd['action']??null,['draft_gift_course_change','preview_gift_course_change','confirm_gift_course_change','recover_gift_course_change'],true);
    $giftRight=in_array($cmd['action']??null,['draft_gift_right_transfer','preview_gift_right_transfer','confirm_gift_right_transfer','recover_gift_right_transfer'],true);
    $owner=null;
    if (!$registration && !$recover && !$direct && !$operator && !$link && !$protectedRetention && !$courseCancellation && !$withdrawalTransfer && !$walletTransfer && !$walletMulti && !$usocInvoice && !$giftRight && !$giftStage && ($db->beginTransaction()!==true || !$db->inTransaction())) {
        throw new RuntimeException('FAC044 transaction start uncertain');
    }
    $receipt=in_array($cmd['action']??null,['review_receipt','link_receipt','receipt_part','specialist_receipt_part'],true);
    if ($walletTransfer || $walletMulti || $usocInvoice || $giftRight || $giftStage) {
        $query=$base['student_economics']??[];
        (new \Prisma\Sif\Service\InternalStudentEconomicScopeResolver(
            (array)($query['full_read_roles']??[]),(array)($query['minimal_read_roles']??[])))->resolveFull($identity);
        $owner=PendingRefundRuntimeOwner::load($base);
        if ($owner===null) throw new DomainException();
        $result=$usocInvoice?$owner->usocEntityInvoice($db,$identity,$cmd):($walletMulti?$owner->walletMultiOriginTransfer($db,$identity,$cmd):($giftStage?$owner->giftCourseChange($db,$identity,$cmd):($giftRight?$owner->giftRightTransfer($db,$identity,$cmd):$owner->walletTransfer($db,$identity,$cmd))));
    } elseif ($withdrawalTransfer) {
        $owner=PendingRefundRuntimeOwner::load($base);
        if ($owner===null) throw new DomainException();
        $result=$owner->withdrawalTransfer($db,$identity,$cmd);
    } elseif ($courseCancellation) {
        $owner=PendingRefundRuntimeOwner::load($base);
        if ($owner===null) throw new DomainException();
        $result=$owner->reconcileCourseCancellationChild($db,$identity,$cmd,
            RefundRegistrationConfiguration::fromEnvironment($base));
    } elseif ($protectedRetention) {
        if (getenv('SIF_PENDING_REFUNDS_RETENTION_DEV')!=='1') throw new DomainException();
        $owner=PendingRefundRuntimeOwner::load($base);
        if ($owner===null) throw new DomainException();
        $result=$owner->retainProtected($db,$identity,$cmd);
    } elseif ($operator) {
        $owner=PendingRefundRuntimeOwner::load($base);
        if($owner===null)throw new DomainException('FAC044_OPERATOR_FENCE_UNAVAILABLE');
        $result=$owner->operatorRequest($db,$identity,$cmd);
    } elseif ($direct) {
        // FAC044 accreditation is an intake, not an actual UC028 operation.
        // The signed current Apartats i rols grant and exact economic case
        // concession are authoritative. No extra UC028 role list or flag.
        if (getenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1') throw new DomainException();
        $selected=array_key_exists('selected',$cmd)?PendingRefundRuntimeOwner::directSelection($cmd['selected']):null;
        $extra=$selected===null?0:1;
        if ($cmd['action']==='list_direct_requests') {
            if (count($cmd)!==2+$extra || !is_string($cmd['after']??null)
                || ($cmd['after']!=='' && !\Prisma\Sif\Service\CourseReceiptOwnershipJournal::uuid($cmd['after'])))
                throw new DomainException();
            $result=PendingRefundRuntimeOwner::listDirectRequests($db,$identity,$cmd['after'],$selected);
        } else {
            $create=$cmd['action']==='create_direct_request';
            if (count($cmd)!==($create?4:3)+$extra || !is_string($cmd['request_id']??null) || !is_string($cmd['name']??null)
                || trim($cmd['name'])==='' || mb_strlen($cmd['name'])>200
                || ($create && !\Prisma\Sif\Service\CourseReceiptOwnershipJournal::sha($cmd['review_token']??null)))
                throw new DomainException();
            if (!$create) {
                $result=PendingRefundRuntimeOwner::previewDirectRequest($db,$identity,$cmd['request_id'],$selected);
            } else {
                $result=PendingRefundRuntimeOwner::reviewDirectRequest($db,$identity,$cmd['request_id'],$selected);
                if ($result===null) {
                    $owner=PendingRefundRuntimeOwner::load($base);
                    if ($owner===null) throw new DomainException();
                    $result=$owner->directRequest($db,$identity,$cmd['name'],$cmd['request_id'],$cmd['review_token'],$selected);
                }
            }
        }
    } elseif ($transferRecovery) {
        if (getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1') throw new DomainException();
        $owner=PendingRefundRuntimeOwner::load($base);
        if ($owner===null) throw new DomainException();
        $result=$owner->recoverTransfer($db,$identity,$cmd);
    } elseif ($receipt || $registration || $recover) {
        $config=RefundRegistrationConfiguration::fromEnvironment($base);
        $policy=$config['refund_registration']??[];
        $allowed=array_map('strtoupper',$policy['write_roles']??[]);
        $roles=array_diff($identity['roles'],['FAC044_WRITE','FAC044_READ']);
        if (getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($policy['enabled']??false)!==true || ($policy['transitional_only']??false)!==true
            || !method_exists(RefundRegistrationWorkflow::class,'verifiedTransitionalProjectionPlan')
            || (!in_array($cmd['action'],['receipt_part','specialist_receipt_part'],true) && (!method_exists(RefundRegistrationWorkflow::class,'verifiedTransitionalSettlementHandoff')
                || !method_exists(RefundRegistrationWorkflow::class,'prepareSettledTransitionalProjection')
                || !method_exists(RefundRegistrationWorkflow::class,'usesTransitionalProjectionConnection')
                || !class_exists(\Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::class)))
            || !array_intersect($roles,$allowed)) {
            throw new DomainException();
        }
        // Load the deployment-owned fence only for paths that can use it.
        // Enabled but not provisioned fails closed, before monetary mutation.
        if ($registration || $recover || $link) {
            $owner=PendingRefundRuntimeOwner::load($base);
        }
        if ($recover) {
            if ($owner===null) throw new DomainException();
            if ($cmd['action']==='recover_unlinked_registration') {
                $name=$cmd['name']??null;
                if (!is_string($name) || count($cmd)!==4) throw new DomainException();
                unset($cmd['name']);
                $result=$owner->recoverUnlinked($db,$config,$identity,$name,$cmd);
            } else {
                [$caseId,$version]=PendingRefundRuntimeOwner::recoveryCommand($cmd);
                $result=$owner->recover($db,$config,$identity,$caseId,$version);
            }
        } elseif ($link) {
            if ($owner===null) throw new DomainException();
            $result=$owner->linkReceipt($db,$config,$identity,$cmd);
        } elseif ($registration) {
            if (getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')!=='1') throw new DomainException();
            if ($owner!==null) {
                $result=['ok'=>true,'review'=>$owner->registration($db,$config,$identity,$cmd)];
            } else {
                if ($cmd['action']==='confirm_registration') throw new DomainException();
                $identity['roles']=array_values($roles);
                $bridge=new \Prisma\Sif\Service\PendingRefundRegistration($db,$config);
                $result=['ok'=>true,'review'=>$bridge->handle($identity,$cmd)];
            }
        } elseif ($cmd['action']==='specialist_receipt_part') {
            if(count($cmd)!==4||!is_string($cmd['case_id']??null)||!is_int($cmd['version']??null)||!is_int($cmd['offset']??null))throw new DomainException();
            $result=['ok'=>true,'part'=>\Prisma\Sif\Service\Fac044SpecialistDocuments::receiptPart($db,$identity,$cmd['case_id'],$cmd['version'],$cmd['offset'],$config)];
        } elseif ($cmd['action']==='receipt_part') {
            $result=['ok'=>true,'part'=>$service->receiptPart($actor,$cmd['case_id'],$cmd['version'],$cmd['offset'],$config)];
        } else {
            $result=['ok'=>true,'review'=>$service->matchReceipt($actor,$cmd['name'],$cmd,$config,false,PendingRefundRuntimeOwner::economicIdentity($identity))];
            // Consultation can verify an existing receipt with the owner OFF,
            // but must not issue an actionable link approval without it.
            if (getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1')
                $result['review']['preview_only']=true;
        }
    } elseif ($write) {
        $service->transition($actor,$cmd['name'],$cmd['case_id'],$cmd['version'],$cmd['action'],$cmd['reason'],$cmd['selected']??[],
            $cmd['change_discount_percent']??null);
        $result=['ok'=>true];
    } else {
        $summary=($cmd['view']??'')==='summary';
        $result=['ok'=>true]+$service->page($actor,$cmd['after']??'',$summary);
        if (!$summary && in_array('FAC044_WRITE',$identity['roles'],true) && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1') {
            $usoc=\Prisma\Sif\Service\UsocEntityPendingRefund::available($base)?new \Prisma\Sif\Service\UsocEntityPendingRefund($db,$base):null;
            $multi=\Prisma\Sif\Service\Uc004MultilinePendingRefund::available($base);
            if($multi){
                try {
                    $policy=RefundRegistrationConfiguration::fromEnvironment($base)['refund_registration']??[];
                    $multi=($policy['enabled']??false)===true&&($policy['transitional_only']??false)===true
                        &&array_intersect(array_diff($identity['roles'],['FAC044_READ','FAC044_WRITE']),array_map('strtoupper',$policy['write_roles']??[]))!==[];
                }catch(Throwable){$multi=false;}
            }
            foreach ($result['cases'] as &$case) {
                if (($case['usoc_entity_account']??false)===true && $usoc!==null) {
                    $refund=in_array($case['state'],['AUTHORIZED','PARTIAL'],true);
                    $case['entity_terminal_available']=$usoc->canOperate($identity,$refund);
                }
                if (($case['uc004_entity_account']??false)===true) $case['entity_terminal_available']=$multi;
            }
            unset($case);
        }
        if (!$summary) {
            $legacyRetention=PendingRefundRuntimeOwner::retentionAvailable($base);
            $nativeRetention=PendingRefundRuntimeOwner::retentionAvailable($base,true);
            foreach ($result['cases'] as &$case) {
                $native=($case['native_disposition_candidate']??false)===true;
                if (($native?$nativeRetention:$legacyRetention)&&PendingRefundRuntimeOwner::canOfferRetention($case)) {
                    $case['retention_preview_only']=false;
                    $case['protected_split_available']=($case['confirmed_cents']??null)===0 && ($case['reserved_cents']??0)>1
                        && is_array($case['decision_lots']??null) && count($case['decision_lots'])>0 && count($case['decision_lots'])<=100;
                }
            }
            unset($case);
        }
    }
    if (!$registration && !$recover && !$direct && !$operator && !$link && !$protectedRetention && !$courseCancellation && !$withdrawalTransfer && !$walletTransfer && !$walletMulti && !$usocInvoice && !$giftRight && !$giftStage && (!$db->inTransaction() || $db->commit()!==true || $db->inTransaction())) {
        throw new RuntimeException('FAC044 commit uncertain; reconcile original action');
    }
    // Never expose internal operation/registration discovery in history recovery.
    if (isset($result['review'])) {
        $result['review']=\Prisma\Sif\Service\PendingRefundRegistration::receiptResponse($result['review']);
    }
    JsonResponse::send($result,200);
} catch (Throwable $e) {
    if ($wallet) {
        $errno=0;$cause=$e;
        while (!$cause instanceof PDOException && $cause->getPrevious()!==null) $cause=$cause->getPrevious();
        if ($cause instanceof PDOException) $errno=(int)($cause->errorInfo[1]??0);
        error_log('SIF_STUDENT_WALLET_READ_FAIL stage='.$walletStage.' ref='.$walletRef
            .' class='.get_class($e).' mysql_errno='.$errno);
    }
    try {
        if (isset($db) && $db->inTransaction() && ($db->rollBack()!==true || $db->inTransaction())) {
            throw new RuntimeException('FAC044 rollback uncertain');
        }
    } catch (Throwable $cleanup) {
        // Never send a success response or retry a mutation on this session.
        JsonResponse::send(['ok'=>false],503);
        return;
    }
    // This bounded UC006 conflict is an unmet phase, not owner downtime.
    if ($e instanceof SifException && $e->getCode()===409
        && $e->getMessage()===\Prisma\Sif\Service\EnrollmentCancellationReservation::ACADEMIC_PENDING) {
        JsonResponse::send(['ok'=>false,'error_code'=>$e->getMessage()],409);return;
    }
    if(($operator??false)&&$e instanceof DomainException){
        $code=in_array($e->getMessage(),['FAC044_OPERATOR_RECEIPT_NOT_FOUND','FAC044_OPERATOR_RECEIPT_SCOPE',
            'FAC044_OPERATOR_BALANCE_REVIEW','FAC044_OPERATOR_AMOUNT_UNAVAILABLE','FAC044_OPERATOR_PREVIEW_CHANGED',
            'FAC044_OPERATOR_FENCE_UNAVAILABLE'],true)?$e->getMessage():'FAC044_OPERATOR_REVIEW';
        JsonResponse::send(['ok'=>false,'error_code'=>$code],409);return;
    }
    JsonResponse::send(['ok'=>false],$e instanceof DomainException ? 409 : 503);
}
