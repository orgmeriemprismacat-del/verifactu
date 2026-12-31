<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeOriginalApproval as Approval;
use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime as Runtime;
use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;
use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Service\TransitionalCourseChangePreparationPacket as Preparation;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalPacket as UnpaidFiscal;
use Prisma\Sif\Service\TransitionalCourseChangePaidRenewal as PaidRenewal;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalEvent as UnpaidEvent;

// Private CLI only. Two independent public keys; no signing or DB writes.
if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development') {http_response_code(404);exit(1);}
require_once dirname(__DIR__).'/src/autoload.php';
/** Capture with disposable connections; never keep DB locks while the
 * configured independent authorities sign. */
function uc071Capture(array $config,int $id,string $key,string $actor,bool $preparation=false,
    bool $unpaidFiscal=false,?array $unpaidApproval=null,?array $historical=null,?array $paidHistorical=null,?array $nativeHistorical=null):array
{
    return Context::capture(ConnectionFactory::make($config),ConnectionFactory::makeLegacy($config),$id,$key,$actor,$preparation,$unpaidFiscal,$unpaidApproval,$historical,$paidHistorical,$nativeHistorical);
}

function uc071Producer(string $file='course-change-evidence-producer.php'):Closure
{
    if (!in_array($file,['course-change-evidence-producer.php','course-change-preparation-producer.php',
        'course-change-preparation-publisher.php','course-change-unpaid-fiscal-producer.php','course-change-native-preparation-producer.php',
        'course-change-native-final-producer.php','course-change-native-fiscal-producer.php'],true)) throw new DomainException('Invalid provider');
    $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__).'/private/config');
    $path=$directory.'/'.$file;
    if (!is_file($path)||is_link($path)||(fileperms($path)&0022)!==0||is_writable($directory)||is_writable($path))
        throw new RuntimeException('Independent producer not provisioned');
    $produce=(static fn(string $p)=>require $p)($path);
    if (!$produce instanceof Closure) throw new DomainException('Invalid independent producer');
    return $produce;
}

/** External native authority receives the already verified original, not
 * an instruction to manufacture positive channel/ownership proofs. */
function uc071NativeFinal(array $candidate,array $approval):array
{
    $record=uc071Producer('course-change-native-final-producer.php')([
        'candidate'=>$candidate,'original_approval'=>$approval]);
    if(!is_array($record))throw new DomainException('Independent native final approval unavailable');
    Runtime::assertFinalPacket($approval,$record);
    return $record;
}

/** Publish only after all external signatures and a fresh capture have
 * passed. If the second private store is unavailable, the original remains
 * immutable and the driver reports AWAITING_EVIDENCE, not a NEW attempt. */
function uc071PublishFinal(string $key,string $actor,array $approval,array $original,array $native):array
{
    Runtime::assertFinalPacket($approval,$native);
    $digest=Approval::publish($key,$actor,$original);
    if(!hash_equals(Binding::digest($approval),$digest))
        throw new DomainException('Original publication mismatch');
    Runtime::publishFinal($approval,$native);
    return ['status'=>'PUBLISHED','digest'=>$digest];
}

/** Renewal of an already published native plan, before or after its
 * irreversible fiscal checkpoints. Independent authorities must sign the
 * same original approval, after capturing the real journal read-only. */
function uc071RenewNativeFiscal(array $config,int $id,string $key,string $actor,array $original):array
{
    $a=$original['approval'];
    $packet=uc071Capture($config,$id,$key,$actor,false,false,null,null,null,$original);
    if($original['expires']>time()+120)
        return ['status'=>'CURRENT','digest'=>$packet['approval_sha256']];
    $record=uc071Producer('course-change-native-fiscal-producer.php')($packet);
    if(!is_array($record))throw new DomainException('Independent native fiscal renewal unavailable');
    Runtime::assertFinalPacket($a,$record);
    $latest=Runtime::historicalNativePlan($key);
    if($latest===null||Binding::digest($latest['approval'])!==Binding::digest($a))
        throw new DomainException('Original native fiscal plan unavailable');
    $fresh=uc071Capture($config,$id,$key,$actor,false,false,null,null,null,$latest);
    if($fresh['event']!==$packet['event']||Binding::digest($fresh)!==Binding::digest($packet))
        throw new DomainException('Native fiscal checkpoint changed during independent signing');
    return ['status'=>'PUBLISHED','digest'=>Runtime::renewNativeFiscal($a,$record)];
}

/** Re-read the immutable first publication before asking for signatures.
 * If still current, reuse its exact signed bytes; if expired, ask only
 * for a renewal of that plan. No newly selected fiscal scope or case ID. */
function uc071OriginalCandidate(array $packet,Closure $produce,Closure $assert,string $key,string $actor):array
{
    $original=Approval::historicalForPublication($key,$actor);$intake=$packet;
    if ($original!==null) {
        $assert($packet,$original['approval']);
        if ($original['expires']>time()+120) return $original;
        // The independent producer receives the immutable plan explicitly.
        // Old signatures are not sufficient for publication or execution.
        $intake['original_approval']=$original['approval'];
        $intake['original_approval_sha256']=Binding::digest($original['approval']);
    }
    $record=$produce($intake);
    $a=uc071VerifyOriginal($record,$key,$actor);
    $assert($packet,$a);
    if ($original!==null&&!hash_equals(Binding::digest($original['approval']),Binding::digest($a)))
        throw new DomainException('Independent publication renewal changed original approval');
    return ['record'=>$record,'approval'=>$a];
}

function uc071VerifyOriginal(mixed $record,string $key,string $actor):array
{
    $one=getenv('SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY');
    $two=getenv('SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY');
    if (!is_array($record)||count($record)!==3||!is_string($record['json']??null)
        ||!is_string($record['commercial']??null)||!is_string($record['ownership']??null)
        ||!is_string($one)||!is_string($two)) throw new DomainException('Independent original approval unavailable');
    return Approval::verify($record['json'],$record['commercial'],$record['ownership'],$one,$two,$key,$actor,time());
}

/** All invocation modes share the same exact capture, signer verification
 * and immutable publisher. A source change while the services are signing
 * must not publish the stale candidate. The executor still repeats all
 * checks under its own transactions. */
function uc071Generate(array $config,Closure $produce,int $id,string $key,string $actor):array
{
    $nativeHistorical=Runtime::historicalNativePlan($key);
    if($nativeHistorical!==null)return uc071RenewNativeFiscal($config,$id,$key,$actor,$nativeHistorical);
    $packet=uc071Capture($config,$id,$key,$actor);
    if ($packet['preparation_phase']!=='PAID_DESTINATION_STAGED'||($packet['origin']['payment_cents']??0)<=0)
        throw new DomainException('Evidence not ready');
    $wait=Fiscal::pendingCaptureStatus($packet);
    if ($wait!==null) return ['status'=>$wait];
    if ($packet['status']!=='INDEPENDENT_APPROVAL_REQUIRED') throw new DomainException('Evidence not ready');
    if(($packet['native_fiscal_intent']??null)===true) {
        $record=uc071Producer('course-change-native-fiscal-producer.php')($packet);
        if(!is_array($record))throw new DomainException('Independent native fiscal plan unavailable');
        $fresh=uc071Capture($config,$id,$key,$actor);
        if(Binding::digest($fresh)!==Binding::digest($packet))
            throw new DomainException('Native fiscal candidate changed during independent signing');
        return ['status'=>'PUBLISHED','digest'=>Runtime::publishNativeFiscal($fresh,$record)];
    }
    $original=uc071OriginalCandidate($packet,$produce,Context::assertSignedCandidate(...),$key,$actor);
    $record=$original['record'];$a=$original['approval'];
    if (($original['expires']??0)>time()+120&&Runtime::finalIsCurrent($a))
        return ['status'=>'CURRENT','digest'=>Binding::digest($a)];
    Context::assertSignedCandidate($packet,$a);
    $native=uc071NativeFinal($packet,$a);
    $fresh=uc071Capture($config,$id,$key,$actor);
    Context::assertSignedCandidate($fresh,$a);
    if (Prisma\Sif\Service\TransitionalCourseChangeEventBinding::digest($fresh)!==
        Prisma\Sif\Service\TransitionalCourseChangeEventBinding::digest($packet))
        throw new DomainException('Evidence changed during independent signing');
    return uc071PublishFinal($key,$actor,$a,$record,$native);
}

/** Produces the exact existing INTRA publisher intake. No locks remain
 * held across external signing or transmission; the WEB consumer checks
 * the independently signed scope again under its own owner locks. */
function uc071Prepare(array $config,Closure $produce,int $id,string $key,string $actor):?array
{
    $packet=uc071Capture($config,$id,$key,$actor,true);
    $request=Preparation::request($packet);
    // The native no-document route needs the independently signed three-role
    // PREPARE packet, not this single-key INTRA fiscal intake. Its fresh
    // candidate is exported by prepare-context. Never overwrite an existing
    // signed unpaid notice in the INTRA evidence store during renewal.
    if(($packet['intent']['amounts']['paid']??null)===0&&Preparation::unpaidPlan($packet)[0]==='NO_DOCUMENT') return null;
    $record=$produce($packet);
    $pem=getenv('SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
    if (!is_array($record)||!is_string($pem)) throw new DomainException('Independent preparation unavailable');
    $approval=Preparation::verify($request,$record,$pem,time());
    Preparation::assertCandidate($packet,$approval);
    $fresh=uc071Capture($config,$id,$key,$actor,true);
    Preparation::assertCandidate($fresh,$approval);
    if (Binding::digest($fresh)!==Binding::digest($packet))
        throw new DomainException('Preparation changed during independent signing');
    // Recheck freshness after recapture, before private transport.
    Preparation::verify($request,$record,$pem,time());
    return ['request'=>$request,'record'=>$record];
}

/** Native evidence is generated by the three independent authorities for
 * all supported preparations. Capture/recapture do not hold DB locks
 * during signing; exact candidate verification owns publication. */
function uc071GenerateNative(array $config,int $id,string $key,string $actor):string
{
    $packet=uc071Capture($config,$id,$key,$actor,true);
    Preparation::request($packet);
    $record=uc071Producer('course-change-native-preparation-producer.php')($packet);
    if(!is_array($record))throw new DomainException('Independent native preparation unavailable');
    $fresh=uc071Capture($config,$id,$key,$actor,true);
    if(Binding::digest($fresh)!==Binding::digest($packet))
        throw new DomainException('Native preparation changed during independent signing');
    if(($fresh['intent']['amounts']['paid']??null)===0&&Preparation::unpaidPlan($fresh)[0]==='NO_DOCUMENT')
        return Runtime::publishNoDocumentPreparation($fresh,$record);
    return Runtime::publishPreparation($fresh,$record);
}

/** Staged zero-paid fiscal plan. Two independent existing authorities sign
 * actual document references; recapture verifies the real UC004/005/074
 * records and absence of receipts before publishing the immutable proof. */
function uc071GenerateUnpaidFiscal(array $config,Closure $produce,int $id,string $key,string $actor):array
{
    $packet=uc071Capture($config,$id,$key,$actor,false,true);
    $wait=Fiscal::pendingCaptureStatus($packet);
    if ($wait!==null) return ['status'=>$wait];
    if ($packet['status']!=='INDEPENDENT_APPROVAL_REQUIRED'||!is_array($packet['unpaid_fiscal_candidate']??null)
        ||!is_array($packet['verified_fiscal']??null)) throw new DomainException('Unpaid fiscal documents not ready');
    $original=uc071OriginalCandidate($packet,$produce,UnpaidFiscal::assertFinal(...),$key,$actor);
    $record=$original['record'];$a=$original['approval'];
    if (($original['expires']??0)>time()+120&&Runtime::finalIsCurrent($a))
        return ['status'=>'CURRENT','digest'=>Binding::digest($a)];
    UnpaidFiscal::assertFinal($packet,$a);
    $native=uc071NativeFinal($packet,$a);
    $fresh=uc071Capture($config,$id,$key,$actor,false,true,$a);
    if (!is_array($fresh['verified_fiscal']??null)) throw new DomainException('Unpaid fiscal documents not verified');
    if (Binding::digest($fresh)!==Binding::digest($packet))
        throw new DomainException('Unpaid fiscal scope changed during independent signing');
    uc071VerifyOriginal($record,$key,$actor);
    return uc071PublishFinal($key,$actor,$a,$record,$native);
}

/** Routing hint only, not a financial or academic authorization. The
 * renewal capture repeats the lookup under all existing owner locks. */
function uc071HasCommittedUnpaidEvent(array $config,int $id,string $key,string $actor):bool
{
    $sif=ConnectionFactory::make($config);
    if ($sif->inTransaction()||$sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
        throw new DomainException('Private DEV event lookup required');
    $row=(new CourseChangeRepository(new UuidGenerator()))->findByIdempotencyKey($sif,$key,false);
    if ($row===null) return false;
    if ((int)$row['SOURCE_ENROLLMENT_ID']!==$id||$row['ACTOR_ID']!==$actor||!UnpaidEvent::isUnpaid($row))
        throw new DomainException('Unexpected event scope');
    return true;
}

/** Expiry during Moodle/communications recovery cannot create a new event
 * or repeat fiscal effects. Only the exact committed approval may be renewed
 * by the original independent producer. Recheck real checkpoints after I/O. */
function uc071RenewUnpaidFiscal(array $config,Closure $produce,int $id,string $key,string $actor):array
{
    $original=Approval::historicalUnpaidForRenewal($key,$actor);
    $packet=uc071Capture($config,$id,$key,$actor,false,true,null,$original);
    UnpaidFiscal::assertRenewalCandidate($packet,$original['approval']);
    $originalCurrent=$original['expires']>time()+120;
    if ($originalCurrent&&Runtime::finalIsCurrent($original['approval']))
        return ['status'=>'CURRENT','digest'=>$packet['original_approval_sha256']];
    $record=$originalCurrent?null:$produce($packet);
    $a=$original['approval'];
    if (!$originalCurrent) {
        $one=getenv('SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY');
        $two=getenv('SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY');
        if (!is_array($record)||count($record)!==3||!is_string($record['json']??null)
            ||!is_string($record['commercial']??null)||!is_string($record['ownership']??null)
            ||!is_string($one)||!is_string($two)) throw new DomainException('Independent renewal unavailable');
        $a=Approval::verify($record['json'],$record['commercial'],$record['ownership'],$one,$two,$key,$actor,time());
    }
    UnpaidFiscal::assertRenewalCandidate($packet,$a);
    $native=uc071NativeFinal($packet,$a);
    $latest=Approval::historicalUnpaidForRenewal($key,$actor);
    $fresh=uc071Capture($config,$id,$key,$actor,false,true,null,$latest);
    UnpaidFiscal::assertRenewalCandidate($fresh,$a);
    if ($fresh['event']!==$packet['event']||Binding::digest($fresh)!==Binding::digest($packet))
        throw new DomainException('Unpaid fiscal renewal changed during independent signing');
    if ($originalCurrent) {
        // The historical proof is a renewal candidate only. It must still
        // be current at publication and bound to the committed event.
        if ($latest['expires']<=time()) throw new DomainException('Original approval expired during renewal');
        Runtime::publishFinal($a,$native);
        return ['status'=>'PUBLISHED','digest'=>$packet['original_approval_sha256']];
    }
    Approval::verify($record['json'],$record['commercial'],$record['ownership'],$one,$two,$key,$actor,time());
    return uc071PublishFinal($key,$actor,$a,$record,$native);
}

/** The existing paid producer must independently re-sign the exact original
 * immutable approval in the renewal packet. No new ownership, payment,
 * authorizations or fiscal effects are generated by this CLI command. */
function uc071RenewPaid(array $config,Closure $produce,int $id,string $key,string $actor):array
{
    $nativeHistorical=Runtime::historicalNativePlan($key);
    if($nativeHistorical!==null)return uc071RenewNativeFiscal($config,$id,$key,$actor,$nativeHistorical);
    $original=Approval::historicalPaidForRenewal($key,$actor);
    $packet=uc071Capture($config,$id,$key,$actor,false,false,null,null,$original);
    PaidRenewal::assertRenewalCandidate($packet,$original['approval']);
    $originalCurrent=$original['expires']>time()+120;
    if ($originalCurrent&&Runtime::finalIsCurrent($original['approval']))
        return ['status'=>'CURRENT','digest'=>$packet['original_approval_sha256']];
    $record=$originalCurrent?null:$produce($packet);
    $a=$original['approval'];
    if (!$originalCurrent) {
        $one=getenv('SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY');
        $two=getenv('SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY');
        if (!is_array($record)||count($record)!==3||!is_string($record['json']??null)
            ||!is_string($record['commercial']??null)||!is_string($record['ownership']??null)
            ||!is_string($one)||!is_string($two)) throw new DomainException('Independent renewal unavailable');
        $a=Approval::verify($record['json'],$record['commercial'],$record['ownership'],$one,$two,$key,$actor,time());
    }
    PaidRenewal::assertRenewalCandidate($packet,$a);
    $native=uc071NativeFinal($packet,$a);
    $latest=Approval::historicalPaidForRenewal($key,$actor);
    $fresh=uc071Capture($config,$id,$key,$actor,false,false,null,null,$latest);
    PaidRenewal::assertRenewalCandidate($fresh,$a);
    // Binding::digest excludes the top-level assigned event, so compare
    // its actual identity explicitly too.
    if ($fresh['event']!==$packet['event']||Binding::digest($fresh)!==Binding::digest($packet))
        throw new DomainException('Paid renewal changed during independent signing');
    if ($originalCurrent) {
        // The historical proof is a renewal candidate only. It must still
        // be current at publication and bound to the committed event.
        if ($latest['expires']<=time()) throw new DomainException('Original approval expired during renewal');
        Runtime::publishFinal($a,$native);
        return ['status'=>'PUBLISHED','digest'=>$packet['original_approval_sha256']];
    }
    Approval::verify($record['json'],$record['commercial'],$record['ownership'],$one,$two,$key,$actor,time());
    return uc071PublishFinal($key,$actor,$a,$record,$native);
}

try {
    if ($argc===2&&$argv[1]==='publish') {
        $raw=stream_get_contents(STDIN,2100001);
        if (!is_string($raw)||strlen($raw)>2100000) throw new DomainException('Invalid intake');
        $packet=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($packet)||count($packet)!==3||!is_string($packet['operation_key']??null)
            ||!is_string($packet['actor']??null)||trim($packet['actor'])===''||strlen($packet['actor'])>120
            ||!is_array($packet['record']??null)) throw new DomainException('Invalid scope');
        $digest=Approval::publish($packet['operation_key'],$packet['actor'],$packet['record']);
        fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
    } elseif ($argc===5&&in_array($argv[1],['context','generate','prepare','prepare-context','prepare-native','unpaid-fiscal-context','generate-unpaid-fiscal','renew-unpaid-fiscal','renew-paid'],true)) {
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$argv[2])
            ||!Context::workIdentity((int)$argv[2],$argv[3],$argv[4])) throw new DomainException('Invalid scope');
        $config=require dirname(__DIR__).'/config/sif.php';
        if (in_array($argv[1],['context','prepare-context','unpaid-fiscal-context'],true)) {
            $packet=uc071Capture($config,(int)$argv[2],$argv[3],$argv[4],$argv[1]==='prepare-context',$argv[1]==='unpaid-fiscal-context');
            if($argv[1]==='prepare-context') Preparation::request($packet);
            fwrite(STDOUT,json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL);
        } elseif ($argv[1]==='prepare-native') {
            $digest=uc071GenerateNative($config,(int)$argv[2],$argv[3],$argv[4]);
            fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
        } elseif ($argv[1]==='prepare') {
            $packet=uc071Prepare($config,static fn(array $p)=>uc071Producer('course-change-preparation-producer.php')($p),(int)$argv[2],$argv[3],$argv[4]);
            if ($packet===null) {
                $digest=uc071GenerateNative($config,(int)$argv[2],$argv[3],$argv[4]);
                fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);exit(0);
            }
            fwrite(STDOUT,json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL);
        } elseif ($argv[1]==='renew-paid') {
            $result=uc071RenewPaid($config,static fn(array $p)=>uc071Producer()($p),(int)$argv[2],$argv[3],$argv[4]);
            fwrite(STDOUT,$result['status']." ".$result['digest'].PHP_EOL);
        } elseif ($argv[1]==='renew-unpaid-fiscal') {
            $result=uc071RenewUnpaidFiscal($config,uc071Producer('course-change-unpaid-fiscal-producer.php'),
                (int)$argv[2],$argv[3],$argv[4]);
            fwrite(STDOUT,$result['status']." ".$result['digest'].PHP_EOL);
        } elseif ($argv[1]==='generate-unpaid-fiscal') {
            $result=uc071GenerateUnpaidFiscal($config,
                static fn(array $p)=>uc071Producer('course-change-unpaid-fiscal-producer.php')($p),(int)$argv[2],$argv[3],$argv[4]);
            fwrite(STDOUT,$result['status'].(isset($result['digest'])?" ".$result['digest']:'').PHP_EOL);
        } else {
            $result=uc071Generate($config,static fn(array $p)=>uc071Producer()($p),(int)$argv[2],$argv[3],$argv[4]);
            fwrite(STDOUT,$result['status'].(isset($result['digest'])?" ".$result['digest']:'').PHP_EOL);
        }
    } elseif (in_array($argc,[3,4],true)&&in_array($argv[1],['generate-pending','prepare-pending','prepare-legacy-pending','generate-unpaid-fiscal-pending','renew-unpaid-fiscal-pending','renew-paid-pending'],true)) {
        // Private scheduler entry, NOT a new economic worker or a public
        // list. One bounded page per invocation; continue with next_after,
        // then rescan from zero on a later schedule to retry transient REVIEW.
        if (!preg_match('/^[1-9][0-9]{0,2}$/D',$argv[2])
            ||(int)$argv[2]>100||($argc===4&&!preg_match('/^(0|[1-9][0-9]{0,9})$/D',$argv[3]))
            ||(int)($argv[3]??0)>2147483647) throw new DomainException('Invalid page');
        $config=require dirname(__DIR__).'/config/sif.php';
        $preparation=in_array($argv[1],['prepare-pending','prepare-legacy-pending'],true);
        $nativePreparation=$argv[1]==='prepare-pending';
        $renewal=$argv[1]==='renew-unpaid-fiscal-pending';
        $paidRenewal=$argv[1]==='renew-paid-pending';
        $unpaidFiscal=$renewal||$argv[1]==='generate-unpaid-fiscal-pending';
        // Document waits are observable even when no signer is provisioned.
        // Load the private producer lazily, only on an actual signing path.
        $produce=$preparation?static fn(array $p)=>uc071Producer('course-change-preparation-producer.php')($p):
            ($unpaidFiscal?static fn(array $p)=>uc071Producer('course-change-unpaid-fiscal-producer.php')($p):
                static fn(array $p)=>uc071Producer()($p));
        // Deployment-owned transport invokes the existing private INTRA
        // publisher. It must return that publisher's verified digest.
        $publish=$preparation?static fn(array $p)=>uc071Producer('course-change-preparation-publisher.php')($p):null;
        $page=Context::pending(ConnectionFactory::makeLegacy($config),(int)($argv[3]??0),(int)$argv[2],$preparation,$unpaidFiscal,$renewal,$paidRenewal);
        $published=0;$review=0;$current=0;$skipped=0;
        $waiting=['AWAITING_RECTIFICATION_AND_DESTINATION'=>0,'AWAITING_RECTIFICATION'=>0,
            'AWAITING_DESTINATION_INVOICE'=>0];
        foreach ($page['work'] as $work) {
            try {
                if ($unpaidFiscal) {
                    $committed=uc071HasCommittedUnpaidEvent($config,$work['id'],$work['key'],$work['actor']);
                    if ($renewal!==$committed) {++$skipped;continue;}
                }
                if ($paidRenewal) {
                    $result=uc071RenewPaid($config,$produce,$work['id'],$work['key'],$work['actor']);
                    if ($result['status']==='CURRENT') {++$current;continue;}
                } elseif ($renewal) {
                    $result=uc071RenewUnpaidFiscal($config,$produce,$work['id'],$work['key'],$work['actor']);
                    if ($result['status']==='CURRENT') {++$current;continue;}
                } elseif ($nativePreparation) {
                    uc071GenerateNative($config,$work['id'],$work['key'],$work['actor']);
                } elseif ($preparation) {
                    $intake=uc071Prepare($config,$produce,$work['id'],$work['key'],$work['actor']);
                    if ($intake===null) {
                        uc071GenerateNative($config,$work['id'],$work['key'],$work['actor']);
                        ++$published;continue;
                    }
                    $pem=getenv('SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
                    if (!is_string($pem)) throw new DomainException('Missing preparation key');
                    $approval=Preparation::verify($intake['request'],$intake['record'],$pem,time());
                    $received=$publish($intake);
                    if (!is_string($received)||!hash_equals(Binding::digest($approval),$received))
                        throw new DomainException('INTRA publication not acknowledged');
                } else {
                    $result=$unpaidFiscal
                        ?uc071GenerateUnpaidFiscal($config,$produce,$work['id'],$work['key'],$work['actor'])
                        :uc071Generate($config,$produce,$work['id'],$work['key'],$work['actor']);
                    if (isset($waiting[$result['status']])) {++$waiting[$result['status']];continue;}
                    if ($result['status']==='CURRENT') {++$current;continue;}
                    if ($result['status']!=='PUBLISHED') throw new DomainException('Unknown evidence result');
                }
                ++$published;
            } catch (Throwable $e) {
                // A failed task retains its original key and intent. Every
                // subsequent task gets fresh DB sessions; never retry a
                // monetary attempt or disclose evidence in worker logs.
                ++$review;
            }
        }
        fwrite(STDOUT,json_encode(['selected'=>count($page['work']),'published'=>$published,'review'=>$review,'current'=>$current,'skipped'=>$skipped,
            'waiting_fiscal'=>$waiting,'next_after'=>$page['next_after'],'full_page'=>$page['full_page']],JSON_THROW_ON_ERROR).PHP_EOL);
        if ($review>0) exit(2);
    } elseif ($argc===3&&in_array($argv[1],['withdraw-native-preparation','withdraw-native-final'],true)) {
        Runtime::withdrawNative($argv[2],$argv[1]==='withdraw-native-preparation');
        fwrite(STDOUT,"WITHDRAWN".PHP_EOL);
    } elseif ($argc===3&&$argv[1]==='withdraw') {
        Approval::withdraw($argv[2]);
        fwrite(STDOUT,"WITHDRAWN".PHP_EOL);
    } else throw new DomainException('Invalid command');
} catch (Throwable $e) {fwrite(STDERR,"REVIEW: publication refused".PHP_EOL);exit(1);}
