<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Http\Uc116EnrollmentFailureDiagnostic;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountEvidenceServices;
use Prisma\Sif\Service\DiscountSectionIntranetAcl;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    header('Allow: POST');JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);return;
}
$temp=null;
$uc116ManagePhase='REQUEST_BODY';
try {
    // Bounded before allocation and authentication; never accept multipart or a URL.
    $raw=file_get_contents('php://input',false,null,0,3000001);
    if(!is_string($raw)||strlen($raw)>3000000)throw SifException::validation('UC116 request is too large.');
    $uc116ManagePhase='SIF_RUNTIME';
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $uc116ManagePhase='SIF_DATABASE';
    $db=ConnectionFactory::make($config);$auth=$config['internal_api']??[];
    $uc116ManagePhase='HMAC_AUTHENTICATION';
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),(string)($auth['key_id']??''),(string)($auth['secret']??''),(int)($auth['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/discount-evidence/manage.php');
    $uc116ManagePhase='PAYLOAD_VALIDATION';
    try {$p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}
    catch(JsonException $e){throw SifException::validation('Invalid UC116 JSON body.');}
    if(!is_array($p))
        throw SifException::validation('Invalid UC116 case identifier.');
    $action=$p['action']??null;
    if(!in_array($action,['submit','preview','download','resolve','review-state','resolve-without-evidence','prepare-enrollment','payment-access'],true))throw SifException::validation('Unknown UC116 action.');
    // This endpoint also serves the existing non-INTRA custody clients. Only
    // the explicitly asserted staff channel uses the independent apartats check.
    $intranetDiscountAuthorization = DiscountSectionIntranetAcl::hasAssertion($actor)
        ? DiscountSectionIntranetAcl::authorize($config, $actor, 'uc116', $action) : null;
    $uc116ManagePhase='UC116_POLICY';
    $policy=require dirname(__DIR__,3).'/config/discount-evidence.php';
    if(in_array($action,['prepare-enrollment','payment-access'],true)){
        if(!$intranetDiscountAuthorization instanceof DiscountSectionIntranetAcl||!is_int($p['id_insc']??null)||$p['id_insc']<1)
            throw SifException::forbidden('UC116 staff enrollment action is not authorized.');
        $uc116ManagePhase='UC020B_WEB_CONNECTION';
        $web=ConnectionFactory::makeLegacy($config);
        $uc116ManagePhase='UC020B_PROJECTION_POLICY';
        $projectionPolicy=require dirname(__DIR__,3).'/config/uc020b-projection.php';
        if($action==='prepare-enrollment'){
            $uc116ManagePhase='UC020B_INTAKE_POLICY';
            $intakePolicy=require dirname(__DIR__,3).'/config/uc020b-intake.php';
            $uc116ManagePhase='UC020B_CASE_PREPARATION';
            $preparer=new \Prisma\Sif\Service\SensitiveDiscountSecretaryPreparationService($intakePolicy,
                static fn(array $signed,int $id):bool=>$intranetDiscountAuthorization instanceof DiscountSectionIntranetAcl,
                $intranetDiscountAuthorization);
            $result=$preparer->prepare($db,$web,$actor,$p['id_insc'],$policy['roles_by_action'],$projectionPolicy);
        }else{
            $uc116ManagePhase='UC020B_PAYMENT_ACCESS';
            $s=$db->prepare("SELECT v.UUID_VALIDATION,w.REQUEST_ID FROM commercial_operation o JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION JOIN discount_evidence_work w ON w.UUID_VALIDATION=v.UUID_VALIDATION AND w.WORK_KIND='PRICE_PROJECTION' WHERE o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=? AND v.DISCOUNT_TYPE IN ('5','6','7','8') AND w.STATUS='DONE' LIMIT 2");
            if($s===false||$s->execute([(string)$p['id_insc']])!==true)throw SifException::unavailable('UC116 payment access source unavailable.');
            $rows=$s->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1)throw SifException::conflict('UC116 payment access requires a completed review.');
            (new \Prisma\Sif\Service\SensitiveDiscountProjectionCaseAuthority($projectionPolicy['roles_by_action'],$projectionPolicy['grant_codes_by_action'],$intranetDiscountAuthorization))
                ->assertAllowed($db,$actor['actor_id'],$actor['roles'],$rows[0]['UUID_VALIDATION'],$rows[0]['REQUEST_ID'],'reconcile-notification');
            $result=(new \Prisma\Sif\Service\DiscountValidationPaymentAccess())->create($db,$web,$p['id_insc']);
        }
        JsonResponse::send(['ok'=>true,'result'=>$result]);return;
    }
    if(!is_string($p['uuid_validation']??null)||!preg_match('/^[0-9a-f-]{36}$/D',$p['uuid_validation']))
        throw SifException::validation('Invalid UC116 case identifier.');
    $uc116ManagePhase='PRIVATE_STORAGE_POLICY';
    $administrative=in_array($action,['review-state','resolve-without-evidence'],true);
    $services=$administrative?null:new DiscountEvidenceServices($db,$policy,$actor['roles'],$intranetDiscountAuthorization);
    $uc116ManagePhase='CASE_LOOKUP';
    $s=$db->prepare('SELECT UUID_OPERATION,SUBJECT_PARTY_KEY FROM discount_validation WHERE UUID_VALIDATION=?');
    $s->execute([$p['uuid_validation']]);$owner=$s->fetch(PDO::FETCH_ASSOC);
    if(!is_array($owner))throw SifException::forbidden('UC116 case is not authorized.');
    $v=$p['uuid_validation'];$o=$owner['UUID_OPERATION'];$subject=$owner['SUBJECT_PARTY_KEY'];$a=$actor['actor_id'];$roles=$actor['roles'];
    if($administrative){
        $gate=DiscountEvidenceServices::administrativeGate($db,$policy,$roles,$intranetDiscountAuthorization);
        if($action==='review-state'){
            $result=$gate->administrativeState($db,$a,$roles,$v,$o,$subject);
        }else{
            if(($p['decision']??null)!=='REJECTED'||!is_string($p['reason']??null)||!is_string($p['evidence_state_hash']??null)||!is_string($p['request_id']??null))
                throw SifException::validation('UC116 explicit administrative denial required.');
            $result=(new \Prisma\Sif\Service\DiscountEvidenceResolutionService($gate))->rejectWithoutEvidence($db,$a,$roles,$v,$o,$subject,$p['request_id'],$p['reason'],$p['evidence_state_hash'],new DateTimeImmutable('now',new DateTimeZone('UTC')));
        }
    }elseif($action==='submit') {
        $uc116ManagePhase='SUBMIT_AUTHORITY';
        $services->access->assertAllowed($a,$v,$o,$subject,'SUBMIT_EVIDENCE',$roles);
        $uc116ManagePhase='CONTENT_VALIDATION';
        $encoded=$p['content_base64']??null;
        $bytes=is_string($encoded)?base64_decode($encoded,true):false;
        if(!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>$policy['max_bytes'])throw SifException::validation('Invalid UC116 document body.');
        // Construction already checked private root mode and separation from HTTP.
        $uc116ManagePhase='PRIVATE_STAGING';
        $temp=tempnam(realpath($policy['private_root']),'.uc116-input-');
        if(!is_string($temp)||!chmod($temp,0600)||file_put_contents($temp,$bytes)!==strlen($bytes))throw SifException::unavailable('UC116 staging failed.');
        $request=$p['request_id']??null;
        if(!is_string($request))throw SifException::validation('UC116 submission id is required.');
        $uc116ManagePhase='EVIDENCE_PERSISTENCE';
        $result=$services->submission->submit($db,$v,$o,$subject,$a,$temp,$request);
    }elseif($action==='download') {
        $uc116ManagePhase='EVIDENCE_DOWNLOAD';
        $result=$services->content->read($db,$a,$roles,$v,$o,$subject);
        $result['content_base64']=base64_encode($result['bytes']);unset($result['bytes']);
    }elseif($action==='resolve') {
        $uc116ManagePhase='EVIDENCE_RESOLUTION';
        if(!is_string($p['request_id']??null)||!is_string($p['decision']??null)||!is_string($p['content_hash']??null))throw SifException::validation('UC116 manual decision is required.');
        $result=$services->resolution->resolve($db,$a,$roles,$v,$o,$subject,$p['request_id'],$p['decision'],$p['content_hash'],new DateTimeImmutable('now',new DateTimeZone('UTC')));
    }else {
        $uc116ManagePhase='EVIDENCE_PREVIEW';
        $result=$services->gate->preview($db,$a,$roles,$v,$o,$subject);
    }
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(Throwable $e) {
    // Do not echo filesystem errors, SQL internals, input bytes or private values.
    $status=$e->getCode();$status=is_int($status)&&in_array($status,[401,403,409,422,503],true)?$status:503;
    // Private PAY-DEV log only; the public error contract does not disclose
    // whether a validation or a filesystem operation was attempted.
    if (strtolower((string)($_SERVER['HTTP_HOST']??'')) === (getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')) {
        $reference=Uc116EnrollmentFailureDiagnostic::reference();
        $reason=Uc116EnrollmentFailureDiagnostic::reason($e);
        error_log('UC116_CUSTODY_FAILURE ref='.$reference.' phase='.$uc116ManagePhase
            .' reason='.$reason.' http='.$status);
        header('X-Prisma-UC116-Custody-Reference: '.$reference);
    }
    // These four bounded codes are returned only after the usual HMAC and
    // case-authorization checks. No raw exception text or document metadata.
    $errorBody=['ok'=>false,'error'=>'UC116_REQUEST_REJECTED'];
    if($status===409){
        $errorBody['code']=match($e->getMessage()){
            'UC116 case already resolved.' => 'UC116_CASE_RESOLVED',
            'UC116 evidence unavailable for review.' => 'UC116_DOCUMENT_ABSENT',
            'UC-116 private proof verification is inconsistent.' => 'UC116_DOCUMENT_INTEGRITY',
            default => 'UC116_DOCUMENT_CONFLICT',
        };
    }
    JsonResponse::send($errorBody,$status);
}finally {if(is_string($temp)&&is_file($temp))unlink($temp);}
