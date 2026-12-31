<?php
declare(strict_types=1);

/**
 * UC071 private native composition. This file owns the wiring, not commercial
 * approval or the all-channel fence. The PREPARE and SIF stages reuse the real
 * WEB and HMAC owners; no database credentials or signed proof are copied here.
 * In particular, do not manufacture unpaidFence, unpaidGuard, sourceFence,
 * stageFence or assertLease from a preview or a local mutex.
 */
return [
    'prepare'=>static function(int $id,string $dni,array $edition,Closure $readApproval):array {
        if (getenv('SIF_ENV')!=='development'||($_SERVER['REQUEST_METHOD']??'')!=='POST')
            throw new LogicException('Private DEV course-change preparation required');
        require_once dirname(__DIR__).'/app/IntranetPaidCourseChangePreparation.php';
        return (new IntranetPaidCourseChangePreparation())->prepare($id,$dni,$edition,$readApproval);
    },
    'dispatchSif'=>static function(Usuari $user,array $request):array {
        if (getenv('SIF_ENV')!=='development'||($_SERVER['REQUEST_METHOD']??'')!=='POST'
            ||!is_string($request['actor']??null)||trim($request['actor'])===''
            ||!is_string($request['operation_key']??null)||preg_match('/^cc2007:[a-f0-9]{48}$/D',$request['operation_key'])!==1
            ||!is_string($request['input_hash']??null)||preg_match('/^[a-f0-9]{64}$/D',$request['input_hash'])!==1
            ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)($request['source_id']??''))
            ||(int)$request['source_id']>2147483647)
            throw new DomainException('Private DEV course-change request unavailable');
        require_once dirname(__DIR__).'/app/IntranetStudentConsultationAccess.php';
        require_once dirname(__DIR__).'/app/IntranetPaymentLinkAuthorization.php';
        require_once dirname(__DIR__).'/app/SifInternalApiClient.php';
        [$sessionUser,$actor]=IntranetStudentConsultationAccess::open(true);
        if ($actor!==$request['actor']) throw new DomainException('Original course-change actor required');
        $roles=IntranetPaymentLinkAuthorization::signedRolesFor($sessionUser);
        // Caller must release its original WEB command lock before this RPC.
        return (new SifInternalApiClient())->advanceTransitionalCourseChange($actor,$roles,
            (int)$request['source_id'],$request['operation_key'],$request['input_hash']);
    },
];
