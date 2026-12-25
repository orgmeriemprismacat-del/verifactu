<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseStateCommand.php';
require_once __DIR__.'/CourseCancellationDurableOwner.php';
require_once __DIR__.'/CourseCancellationPayFacts.php';
require_once __DIR__.'/CourseCancellationQaDelivery.php';
require_once __DIR__.'/CourseCancellationWebAdmissionFence.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Service\CourseCancellationIngressFence;
use Prisma\Sif\Service\ManualLinkedRuntime;

/** Private server-owned composition. The execution bridge remains OFF until
 * a qualified private factory is provisioned. No credential comes from HTTP. */
final class CourseStatusRuntime
{
    public function __construct(private PDO $sif,private PDO $web,private object $intranet,private Usuari $operator,
        private SifInternalApiClient $client,private Closure $withEditionLease,private Closure $assertEditionLease,
        private ?Closure $deliverPending=null,private ?CourseCancellationSpecialistBridge $specialists=null) {}

    public function run(array $server,string $body):array
    {
        $actor=IntranetCourseStateCommand::authorize($server);
        $p=IntranetCourseStateCommand::parse($body);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        return $this->execute($actor,$p);
    }

    /** Authenticate before constructing any private writer. This is the only
     * factory entry: a posted actor, factory name or capability is never used. */
    public static function dispatch(array $server,string $body,Closure $factory):array
    {
        $actor=IntranetCourseStateCommand::authorize($server);
        $p=IntranetCourseStateCommand::parse($body);
        if ($p['action']==='preview_cancellation') throw new RuntimeException('COURSE_STATUS_PREVIEW_ONLY_ROUTE',422);
        $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        $runtime=$factory($user);
        if (!$runtime instanceof self) throw new RuntimeException('COURSE_STATUS_RUNTIME_UNAVAILABLE',503);
        return $runtime->execute($actor,$p);
    }

    private function execute(string $actor,array $p):array
    {
        [$actual]=SifAuthenticatedActor::fromUser($this->operator);
        if ($actual!==$actor) throw new DomainException('CUR010 operator differs',403);
        if (getenv('SIF_ENV')!=='development' || $this->sif===$this->web || !ManualLinkedRuntime::fenceEnabled()) throw new RuntimeException('CUR010 runtime scope unavailable',503);
        foreach ([[$this->sif,'sif_dev'],[$this->web,'web_dev']] as [$db,$schema]) {
            if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
                || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                || $db->query('SELECT DATABASE()')->fetchColumn()!==$schema)
                throw new RuntimeException('CUR010 runtime database unavailable',503);
        }
        $e=$p['edition'];
        $scope=['edition_id'=>$e['any'].':'.$e['mes'].':'.$e['curs'],'request_id'=>$p['request_id']??null,'actor'=>$actor];
        $assert=$this->assertEditionLease;$sif=$this->sif;$web=$this->web;
        $withLease=$this->withEditionLease;
        if ($p['to']==='ANUL·LAT' && $p['action']!=='preview_cancellation') {
            $admission=new CourseCancellationWebAdmissionFence($sif,$web,$scope,$assert);
            $ownerLease=$withLease;$ownerAssert=$assert;
            $resumeOnly=$p['action']==='resume_cancellation';
            $withLease=static function(PDO $s, PDO $w,array $bound,Closure $run)use($ownerLease,$admission,$resumeOnly):array {
                return $ownerLease($s,$w,$bound,static fn():array=>$admission->run($run,$resumeOnly));
            };
            $assert=static fn(PDO $s,PDO $w,array $bound):bool=>$ownerAssert($s,$w,$bound)===true && $admission->held();
        }
        $owner=new CourseCancellationDurableOwner($sif,$web,$this->intranet,$this->operator,
            $withLease,$assert,
            static fn(PDO $s, PDO $w,array $m):array=>CourseCancellationPayFacts::read($s,$w,$m,$assert),
            static function(array $m,array $action,array $facts):void {
                // A missing PAY fact is recovered only by fresh readback,
                // not by revoking a live link or retiring a bank receipt.
                if (!in_array($action['action'],['OWNER_LOOKUP_CHILD','OWNER_PREPARE_PAY_FENCE','OWNER_RECOVER_PAY_FENCE'],true))
                    throw new DomainException('CUR010 canonical step unavailable');
            },$this->deliverPending??(new CourseCancellationQaDelivery($this->intranet))->deliver(...),$this->deliverPending===null,$p['action']==='resume_cancellation',$this->specialists);
        $ready=static function(PDO $db,array $command)use($sif,$web,$scope,$assert):bool {
            if ($db!==$web || ($command['request_id']??null)!==$scope['request_id'] || ($command['actor']??null)!==$scope['actor']
                || implode(':',$command['edition'])!==$scope['edition_id'] || $assert($sif,$web,$scope)!==true) return false;
            $q=$sif->prepare('SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)');
            return $q && $q->execute([Roots::editionLock($scope['edition_id'])]) && (string)$q->fetchColumn()==='1';
        };
        $manager=IntranetCourseStateManager::withSignedPaymentClient($web,$this->intranet,$this->operator,$this->client,$ready,$owner->executor($this->client));
        if ($p['action']==='preview_cancellation') return $manager->previewCancellation($actor,$e,$p['from']);
        $confirm=static fn():array=>$manager->confirm($actor,$e,$p['from'],$p['to'],$p['reason'],$p['request_id'],$p['fingerprint']);
        // Batch owns its original durable root. Ordinary changes share the
        // edition ingress lock; do not acquire a second root for them.
        if ($p['to']==='ANUL·LAT') return $confirm();
        return ($this->withEditionLease)($sif,$web,$scope,
            static fn():array=>CourseCancellationIngressFence::withEditions($sif,[$scope['edition_id']],$confirm));
    }
}
