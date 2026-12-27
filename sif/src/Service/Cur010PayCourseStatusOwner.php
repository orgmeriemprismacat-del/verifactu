<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Closure;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

/** PAY owns the original edition mutex, manifest, WEB admission and SIF
 * transactions. The signed remote port invokes only the existing INTRA owners. */
final class Cur010PayCourseStatusOwner
{
    public static function gate():void
    {
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_AEAT_ENABLED')!=='0'
            || getenv('SIF_FISCAL_QR_ENABLED')!=='0' || !ManualLinkedRuntime::fenceEnabled())
            throw new \RuntimeException('CUR010_PAY_GATE',503);
    }
    public static function run(PDO $sif,PDO $web,object $operator,array $p,array $internal,array $config):array
    {
        self::gate();
        [$actor,$roles]=\SifAuthenticatedActor::fromUser($operator);
        $scope=['edition_id'=>implode(':',$p['edition']),'request_id'=>$p['request_id'],'actor'=>$actor];
        \Cur010RemoteProtocol::scope($scope);
        $lease=new \CourseStatusEditionLease($sif,$web);
        $held=fn():bool=>$lease->assertHeld($sif,$web,$scope);
        $remote=new Cur010PayRemotePort($sif,\Prisma\Sif\Database\ConnectionFactory::make($config),$scope,$roles,$internal,$held);
        return $lease->withLease($sif,$web,$scope,function()use($sif,$web,$operator,$p,$scope,$actor,$roles,$lease,$held,$remote,$config):array {
            // Callback preflight proves the current INTRA authorization and
            // execution flag, not merely a flag claimed by the command body.
            $gates=$remote->call('readiness');
            \Cur010RemotePaidGate::bind(($gates['paid']??null)===true);
            $assert=$lease->assertHeld(...);
            $withLease=static function(PDO $s,PDO $w,array $bound,Closure $run)use($sif,$web,$scope,$held):array {
                if ($s!==$sif||$w!==$web||$bound!==$scope||!$held()) throw new \DomainException('CUR010 edition lease lost',409);
                return $run();
            };
            $cancel=$p['to']==='ANUL·LAT';
            if ($cancel) {
                $admission=new \CourseCancellationWebAdmissionFence($sif,$web,$scope,$assert);
                $original=$withLease;$ownerAssert=$assert;$resume=$p['action']==='resume_cancellation';
                $withLease=static fn(PDO $s,PDO $w,array $b,Closure $run):array=>$original($s,$w,$b,
                    static fn():array=>$admission->run($run,$resume));
                $assert=static fn(PDO $s,PDO $w,array $b):bool=>$ownerAssert($s,$w,$b)===true&&$admission->held();
            }
            $specialists=null;
            if (($gates['specialists']??false)===true && \CourseCancellationNativeProducer::installed($sif,$web)
                && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
                && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1') {
                $specialists=new \CourseCancellationSpecialistBridge(array_map(
                    static fn(string $product)=>new \CourseCancellationNativeProducer($product,$actor,$roles,
                        static fn():bool=>($remote->call('readiness')['specialists']??false)===true,
                        static fn(array $b,string $course,string $user):array=>$remote->call('withdraw',
                            ['binding'=>$b,'course'=>$course,'username'=>$user])),\CourseCancellationSpecialistBridge::OWNERS));
            }
            $delivery=new \CourseCancellationQaDelivery($remote,$remote->transport(...),static fn():array=>$remote->call('readiness'));
            $owner=new \CourseCancellationDurableOwner($sif,$web,$remote,$operator,$withLease,$assert,
                static fn(PDO $s,PDO $w,array $m):array=>\CourseCancellationPayFacts::read($s,$w,$m,$assert),
                static function(array $m,array $action,array $facts):void {
                    if (!in_array($action['action'],['OWNER_LOOKUP_CHILD','OWNER_PREPARE_PAY_FENCE','OWNER_RECOVER_PAY_FENCE'],true))
                        throw new \DomainException('CUR010 canonical step unavailable');
                },$delivery->deliver(...),true,$p['action']==='resume_cancellation',$specialists,
                static fn():array=>$remote->call('readiness'),
                static fn(int $id):?string=>$remote->call('payment_method',['id'=>$id])['method']??null);
            $executor=$owner->remoteExecutor(static function(array $m,array $action,array $facts)use($owner,$remote,$actor):bool {
                $id=$action['enrollment_id']??null;
                if (!is_int($id)) return false;
                $child=null;
                foreach ($m['children'] as $entry) if ($entry['enrollment_id']===$id) $child=$entry;
                if ($child===null) throw new \DomainException('CUR010 child absent',409);
                $requests=Roots::childRequests($m);
                $b=['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
                    'edition_id'=>$m['edition_id'],'child_key'=>$child['child_key'],'baixa_request'=>$requests[$id]];
                $call=static function(string $phase,?string $ticket)use($owner,$remote,$actor,$b,$id):array {
                    if (!$owner->assertChildFence($b,$id,$actor)) throw new \DomainException('CUR010 child lease lost',409);
                    $r=$remote->call('child',['binding'=>$b,'id'=>$id,'phase'=>$phase,'ticket'=>$ticket]);
                    if (!$owner->assertChildFence($b,$id,$actor)) throw new \DomainException('CUR010 child lease lost',409);
                    return $r;
                };
                return \CourseCancellationBatchExecutor::canonicalChildStep($m,$action,$facts,$call,
                    static fn():array=>$call('fac044',null));
            });
            $ready=static function(PDO $db,array $command)use($sif,$web,$scope,$assert):bool {
                return $db===$web && ($command['request_id']??null)===$scope['request_id']
                    && ($command['actor']??null)===$scope['actor'] && implode(':',$command['edition'])===$scope['edition_id']
                    && $assert($sif,$web,$scope)===true;
            };
            $manager=\IntranetCourseStateManager::withPaymentOwner($web,$remote,$operator,
                static fn(array $request):array=>['ok'=>true,'_http_status'=>200,'read_only'=>true,
                    'result'=>(new AcademicNoticePaymentRead())->prepare($web,$sif,$request,$config,$actor)],
                $remote->transport(...),$ready,$executor);
            $confirm=static fn():array=>$manager->confirm($actor,$p['edition'],$p['from'],$p['to'],$p['reason'],$p['request_id'],$p['fingerprint']);
            if ($cancel) return $confirm();
            return CourseCancellationIngressFence::withEditions($sif,[$scope['edition_id']],$confirm);
        });
    }
}
