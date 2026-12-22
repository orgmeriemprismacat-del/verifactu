<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseStateCommand.php';
require_once __DIR__.'/CourseCancellationDurableOwner.php';
require_once __DIR__.'/CourseCancellationPayFacts.php';
require_once __DIR__.'/CourseCancellationQaDelivery.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Service\CourseCancellationIngressFence;

/** Private server-owned composition. Intentionally NOT registered in the
 * public bridge. No flag, authorization or credential comes from HTTP. */
final class CourseStatusRuntime
{
    public function __construct(private PDO $sif,private PDO $web,private object $intranet,private Usuari $operator,
        private SifInternalApiClient $client,private Closure $withEditionLease,private Closure $assertEditionLease,
        private ?Closure $deliverPending=null) {}

    public function run(array $server,string $body):array
    {
        $actor=IntranetCourseStateCommand::authorize($server);
        [$actual]=SifAuthenticatedActor::fromUser($this->operator);
        if ($actual!==$actor) throw new DomainException('CUR010 operator differs',403);
        $p=IntranetCourseStateCommand::parse($body);
        $e=$p['edition'];
        $scope=['edition_id'=>$e['any'].':'.$e['mes'].':'.$e['curs'],'request_id'=>$p['request_id']??null,'actor'=>$actor];
        $assert=$this->assertEditionLease;$sif=$this->sif;$web=$this->web;
        $owner=new CourseCancellationDurableOwner($sif,$web,$this->intranet,$this->operator,
            $this->withEditionLease,$assert,
            static fn(PDO $s, PDO $w,array $m):array=>CourseCancellationPayFacts::read($s,$w,$m,$assert),
            static function(array $m,array $action,array $facts):void {
                // A missing PAY fact is recovered only by fresh readback,
                // not by revoking a live link or retiring a bank receipt.
                if (!in_array($action['action'],['OWNER_LOOKUP_CHILD','OWNER_PREPARE_PAY_FENCE','OWNER_RECOVER_PAY_FENCE'],true))
                    throw new DomainException('CUR010 canonical step unavailable');
            },$this->deliverPending??(new CourseCancellationQaDelivery($this->intranet))->deliver(...),$this->deliverPending===null,$p['action']==='resume_cancellation');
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
