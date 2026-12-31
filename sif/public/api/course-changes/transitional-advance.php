<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\TransitionalCourseChangeWebWriter;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder;
use Prisma\Sif\Service\EnrollmentFundTransferService;
use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot;
use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard;
use Prisma\Sif\Service\TransitionalCourseChangeFunds;
use Prisma\Sif\Service\TransitionalCourseChangeOwner;
use Prisma\Sif\Service\TransitionalCourseChangeDriver;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalOwner;
use Prisma\Sif\Service\TransitionalCourseChangeProjectionLease;
use Prisma\Sif\Service\TransitionalCourseChangeMoodleRuntime;
use Prisma\Sif\Service\TransitionalCourseChangePaidNoticeRuntime;
use Prisma\Sif\Service\PaymentAuditContextFactory;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);return;
}
try {
    $root=dirname(__DIR__,3);$config=require $root.'/config/sif.php';
    // Never fall through to the definitive/credit course-change endpoint.
    if (getenv('SIF_ENV')!=='development'||getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')!=='1') {
        JsonResponse::send(['ok'=>false,'error'=>'Not available'],404);return;
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw)||strlen($raw)>4096) throw new DomainException('Invalid input');
    $auth=ConnectionFactory::make($config);$internal=$config['internal_api']??[];
    if ($auth->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new LogicException('DEV required');
    $actor=(new InternalApiAuthenticator($auth,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/course-changes/transitional-advance.php');
    $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['course_change']['write_roles']??[]));
    if ($allowed===[]||array_intersect($actor['roles']??[],$allowed)===[]) {
        JsonResponse::send(['ok'=>false,'error'=>'Forbidden'],403);return;
    }
    $p=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($p)||count($p)!==3||!is_int($p['origin']??null)||$p['origin']<1||$p['origin']>2147483647
        ||!is_string($p['operation_key']??null)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$p['operation_key'])
        ||!is_string($p['input_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['input_hash']))
        throw new DomainException('Invalid original request identity');
    // The common SIF legacy account is readonly. No fallback to it, UC019
    // credentials, or other writer accounts. Dedicated DEV course-change
    // credentials must be provisioned with the reviewed minimum grants.
    $openWeb=static fn():PDO=>TransitionalCourseChangeWebWriter::open($config);
    $journal=ConnectionFactory::makeLegacy($config);
    if ($journal->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
        throw new LogicException('WEB DEV required');
    $q=$journal->prepare('SELECT operation_key,input_hash,actor,reviewed_amounts FROM intra_course_change_request_2007 WHERE source_id=?');
    if (!$q->execute([$p['origin']])) throw new RuntimeException('Request unavailable');
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows)!==1||!hash_equals($rows[0]['operation_key'],$p['operation_key'])
        ||!hash_equals($rows[0]['input_hash'],$p['input_hash'])||$rows[0]['actor']!==$actor['actor_id'])
        throw new DomainException('Original request unavailable');

    // Deployment-specific actual evidence and transports. No dummy fallback,
    // unsigned browser parameters, production DB, or general engine edits.
    $path=$root.'/private/course-change-worker.php';
    $providers=[];
    if (file_exists($path)||is_link($path)) {
        if (!is_file($path)||is_link($path)||realpath($path)!==$path||!is_readable($path)||(fileperms($path)&0022)!==0)
            throw new LogicException('Invalid private worker path');
        $providers=require $path;
        if (!is_array($providers)) throw new LogicException('Worker dependencies unavailable');
    }
    // Use the existing read owner to select preparation; the native INTRA
    // writer owns the WEB DML. Do not demand SIF's fiscal writer before a
    // destination exists, and never accept a browser-selected phase.
    $phaseQuery=$journal->prepare('SELECT phase,paid_preparation FROM intra_course_change_2007 WHERE source_id=?');
    if(!$phaseQuery->execute([$p['origin']])) throw new RuntimeException('Preparation checkpoint unavailable');
    $jobs=$phaseQuery->fetchAll(PDO::FETCH_ASSOC);
    if(count($jobs)>1) throw new DomainException('Ambiguous preparation');
    $phase=$jobs[0]['phase']??null;
    $amounts=json_decode($rows[0]['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
    $nativeUnpaid=($amounts['paid']??null)===0&&($amounts['fee']??null)===0
        &&$jobs!==[]&&$jobs[0]['paid_preparation']===null
        &&in_array($phase,['PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true);
    if(in_array($phase,[null,'PAID_PREPARED','PAID_PAY_BLOCKED'],true)||$nativeUnpaid) {
        $prepare=$providers['prepareOperation']??null;
        $result=$prepare instanceof Closure?$prepare($p,$actor,$config):['status'=>'AWAITING_EVIDENCE'];
        if(($result['status']??null)==='AWAITING_EVIDENCE') {
            JsonResponse::send(['ok'=>false,'status'=>'AWAITING_EVIDENCE'],409);return;
        }
        JsonResponse::send(['ok'=>true,'status'=>(string)($result['status']??'REVIEW')],200);return;
    }
    // Final fiscal/academic execution retains its original dedicated owner.
    $journal=$openWeb();
    $channelProof=$providers['channelProof']??null;
    if ($channelProof!==null&&!$channelProof instanceof Closure)
        throw new LogicException('Worker dependency unavailable');
    $withPaidOperation=$providers['withPaidOperation']??null;
    if ($withPaidOperation!==null&&!$withPaidOperation instanceof Closure)
        throw new LogicException('Worker dependency unavailable');
    $deliverNotice=static fn(array $context,array $request,Closure $resolvePay):array=>
        TransitionalCourseChangePaidNoticeRuntime::deliver($journal,$openWeb(),$context,$request,$resolvePay);
    $open=static fn():array=>['sif'=>ConnectionFactory::make($config),'web'=>$openWeb()];
    $audit=(new PaymentAuditContextFactory())->build($config,$actor,[], 'REALLOCATE','INTRANET','UC071_COURSE_CHANGE_TRANSITIONAL');
    if (($amounts['paid']??null)===0) {
        $advanceUnpaid=static fn(?Closure $proof):array=>(new TransitionalCourseChangeUnpaidFiscalOwner())->advanceSigned(
            $journal,$p['origin'],$open,$audit,$proof,TransitionalCourseChangeMoodleRuntime::finish(...),
            $deliverNotice,(array)($providers['payConfig']??$config));
        $withUnpaidOperation=$providers['withUnpaidOperation']??null;
        $result=$withUnpaidOperation instanceof Closure&&$channelProof===null
            ?$withUnpaidOperation($p,$actor,$config,$advanceUnpaid):$advanceUnpaid($channelProof);
    } else {
        $prepared=json_decode((string)($jobs[0]['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        // Durable routing hint only. The driver rechecks the signed V2
        // scope and original attempt under its command/owner locks.
        $nativeFiscal=($prepared['scope']['schema']??null)==='PAID_COURSE_CHANGE_PREPARATION_V2';
        $advancePaid=static function(?Closure $proof,?\Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime $native=null)use($journal,$p,$open,$audit,$deliverNotice,$providers,$config,$auth,$nativeFiscal):array {
            if($nativeFiscal&&$native===null)return ['status'=>'AWAITING_EVIDENCE'];
            // Shared #1986 owner. No synthetic lease or new money service.
            $lease=null;
            if ($proof!==null) {
                try {$lease=TransitionalCourseChangeProjectionLease::load($config);}
                catch (RuntimeException|LogicException $e) {
                    error_log('TRANSITIONAL_COURSE_CHANGE_PROJECTION_OWNER '.get_class($e));
                }
            }
            $guard=new TransitionalEnrollmentFundTransferGuard(
                new EnrollmentFundTransferService(new TransactionRunner($auth),new EnrollmentFundMovementRepository(new UuidGenerator()),
                    new EnrollmentFundTransferPayloadBuilder()),new TransitionalEnrollmentFundSnapshot());
            $driver=new TransitionalCourseChangeDriver(new TransitionalCourseChangeOwner(new TransitionalCourseChangeFunds($guard)));
            if($native!==null)
                return $driver->advanceApprovedRecovery($journal,$p['origin'],$native,$open,$audit,
                    TransitionalCourseChangeMoodleRuntime::finish(...),$deliverNotice,(array)($providers['payConfig']??$config),$lease);
            return $driver->advanceSigned($journal,$p['origin'],$open,$audit,
                $proof,TransitionalCourseChangeMoodleRuntime::finish(...),$deliverNotice,(array)($providers['payConfig']??$config),$lease);
        };
        // A deployment-specific existing channelProof may still be used;
        // the canonical worker keeps its independent packet lease over every
        // paid effect instead of returning an unlocked boolean.
        $result=$withPaidOperation instanceof Closure&&$channelProof===null
            ?$withPaidOperation($p,$actor,$config,$advancePaid):$advancePaid($channelProof);
    }
    if (($result['status']??null)==='AWAITING_EVIDENCE') {
        JsonResponse::send(['ok'=>false,'status'=>'AWAITING_EVIDENCE'],409);return;
    }
    // Do not return private approvals, lots, contact, notices or capabilities.
    JsonResponse::send(['ok'=>true,'status'=>(string)($result['status']??'REVIEW')],200);
} catch (Throwable $e) {
    error_log('TRANSITIONAL_COURSE_CHANGE_ADVANCE '.get_class($e));
    JsonResponse::send(['ok'=>false,'status'=>'REVIEW'],409);
}

