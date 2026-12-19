<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;

/** HTTP composition for FAC044; UC028 and the shared projector remain the
 * only monetary effect / WEB projection writers. No fallback fence. */
final class PendingRefundRuntimeOwner
{
    private function __construct(private PendingRefundRuntimeFence $fence,private array $base) {}

    /** Fixed deployment-owned private PHP contract; never a request path or
     * a file staged by the evidence intake. Disabled and missing are distinct. */
    public static function load(array $base): ?self
    {
        if (getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1') return null;
        if (getenv('SIF_ENV')!=='development') throw new \LogicException('DEV owner only');
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/config');
        $path=$directory.'/fac044-projection-owner.php';
        if (!is_file($path) || is_link($path) || (fileperms($path)&0022)!==0
            || is_writable($directory) || is_writable($path)) {
            throw new \RuntimeException('FAC044 shared owner not provisioned');
        }
        // This is trusted deployment PHP, not evidence data. The directory
        // and file must be kept read-only to the application runtime account.
        $fence=(static fn(string $path)=>require $path)($path);
        if (!$fence instanceof PendingRefundRuntimeFence) {
            throw new \RuntimeException('FAC044 shared fence contract missing');
        }
        return new self($fence,$base);
    }

    /** All mutations/recovery require current signed INTRA route assertions. */
    public static function assertRouteGrant(array $identity): void
    {
        $roles=$identity['roles']??[];
        if (!is_array($roles) || !in_array('FAC044_READ',$roles,true)
            || !in_array('FAC044_WRITE',$roles,true)) {
            throw new \DomainException('FAC044 route grant missing');
        }
    }

    /** Route assertions are not economic roles. Never propagate them as
     * an effective UC028 or settlement audit role. */
    public static function economicIdentity(array $identity): array
    {
        self::assertRouteGrant($identity);
        $identity['roles']=array_values(array_diff($identity['roles'],['FAC044_READ','FAC044_WRITE']));
        unset($identity['effective_role']);
        return $identity;
    }

    /** Strict opaque history event selector; no amount, digest, manifest,
     * registration, payment or operator accepted from the browser. */
    public static function recoveryCommand(array $cmd): array
    {
        if (count($cmd)!==3 || !in_array($cmd['action']??null,['recover_projection','recover_unlinked_registration'],true)
            || !is_string($cmd['case_id']??null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$cmd['case_id'])!==1
            || !is_int($cmd['version']??null) || $cmd['version']<1 || $cmd['version']>4294967295) {
            throw new \DomainException('Original settlement event required');
        }
        return [$cmd['case_id'],$cmd['version']];
    }

    private static function strict(PDO $db): void
    {
        if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Fresh strict FAC044 connection required');
        }
    }

    /** Rollback is only for a remaining transaction, never undo a durable
     * UC028/PREPARE. Attempt both cleanups even on failure. */
    private function finish(PDO $sif,PDO $web,bool &$leaseAttempted): bool
    {
        $error=null;
        foreach ([$sif,$web] as $db) {
            try {
                if ($db->inTransaction() && ($db->rollBack()!==true || $db->inTransaction())) {
                    throw new \RuntimeException('FAC044 transaction cleanup uncertain');
                }
            } catch (\Throwable $e) { $error??=$e; }
        }
        if ($leaseAttempted && $error===null) {
            $leaseAttempted=false; // Never repeat an uncertain release.
            try {
                if ($this->fence->release($sif,$web)!==true) {
                    throw new \RuntimeException('FAC044 lease release uncertain');
                }
            } catch (\Throwable $e) { $error??=$e; }
        }
        if ($error!==null) throw new \RuntimeException('FAC044 cleanup uncertain; review original return',0,$error);
        return true;
    }

    private function acquire(PDO $sif,PDO $web,array $scope,bool &$attempted): bool
    {
        if ($attempted) throw new \LogicException('FAC044 lease must not be reacquired');
        $attempted=true;
        return $this->fence->acquire($sif,$web,$scope)===true
            && $this->fence->held($sif,$web,$scope)===true;
    }

    private function openPair(PDO $original,?string $previousWebSession=null): array
    {
        self::strict($original);
        $sif=ConnectionFactory::make($this->base);
        $web=$this->fence->openWeb(true);
        self::strict($sif);
        self::strict($web);
        $now=PendingRefundRegistration::devSessionIdentity($sif,$web);
        // Original SIF connection is still open; IDs are local to its server.
        if ($sif===$original || $web===$original
            || (string)RefundRegistrationSql::column($original,'SELECT CONNECTION_ID()')===$now[0]
            || ($previousWebSession!==null && $previousWebSession===$now[1])) {
            throw new \LogicException('FAC044 recovery connection reused');
        }
        return [$sif,$web];
    }

    /** Called after HMAC, route and economic-role verification. The existing
     * canonical bridge validates the case ACL and exact UC028 approval. */
    public function registration(PDO $sif,array $config,array $identity,array $cmd): array
    {
        $identity=self::economicIdentity($identity);
        self::strict($sif);
        $web=$this->fence->openWeb(false);
        self::strict($web);
        PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;$freshAttempted=false;$freshScope=null;$fresh=null;$closed=false;
        $acquire=function(PDO $s,PDO $w,array $scope) use(&$attempted):bool {
            return $this->acquire($s,$w,$scope,$attempted);
        };
        $held=fn(PDO $s,PDO $w,array $scope):bool=>$this->fence->held($s,$w,$scope)===true;
        $finish=function(PDO $s,PDO $w) use($sif,$web,&$attempted,&$closed):bool {
            if ($s!==$sif || $w!==$web || $s->inTransaction()) {
                throw new \RuntimeException('Original FAC044 scope not committed');
            }
            $closed=true;
            return $this->finish($s,$w,$attempted);
        };
        try {
            if (!$web->beginTransaction() || !$web->inTransaction()) {
                throw new \RuntimeException('FAC044 baseline transaction unavailable');
            }
            if (($cmd['action']??null)==='preview_registration') {
                return PendingRefundRegistration::handleWithFencedBaseline($sif,$web,$config,$identity,$cmd,$acquire,$held);
            }
            try {
                $result=PendingRefundRegistration::confirmAndRecover($sif,$web,$config,$identity,$cmd,$acquire,$held,$finish,
                function() use($sif,&$fresh):array {
                    return $fresh=$this->openPair($sif);
                },
                function(PDO $s,PDO $w,array $manifest) use(&$freshAttempted,&$freshScope):bool {
                    $freshScope=$manifest;
                    return $this->acquire($s,$w,$manifest,$freshAttempted);
                });
                if ($freshAttempted && ($freshScope===null || $fresh===null
                    || !$this->fence->held($fresh[0],$fresh[1],$freshScope))) {
                    throw new \RuntimeException('FAC044 recovery lease lost after ACK');
                }
                return $result;
            } catch (\Throwable $e) {
                // A CONFIRM may have committed UC028 or PREPARE already.
                throw new \RuntimeException('FAC044 confirmation requires original-return review',0,$e);
            }
        } finally {
            try {
                if (!$closed) $this->finish($sif,$web,$attempted);
            } finally {
                if ($fresh!==null) $this->finish($fresh[0],$fresh[1],$freshAttempted);
            }
        }
    }

    /** Existing-case review can proceed without a WEB writer/fence because
     * it has no financial effect. Keep the approved source lease and the
     * FLOW/ACL locks through lookup. New reservations still need the owner. */
    public static function reviewDirectRequest(PDO $sif,array $identity,string $id):?array
    {
        $identity=self::economicIdentity($identity);
        self::strict($sif);
        return PendingRefundApprovedIntake::withCurrent($id,$identity['actor_id'],
            static function(PendingRefundApprovedIntake $intake,\Closure $checkpoint)use($sif,$identity):?array {
                if (!$sif->beginTransaction() || !$sif->inTransaction())
                    throw new \RuntimeException('FAC044 review transaction unavailable');
                try {
                    CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
                    $case=(new PendingRefundCases($sif))->existingDirectReceiptCase($intake->request(),$identity['actor_id']);
                    $checkpoint();
                    CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
                    return $case===null?null:['ok'=>true,'status'=>'REVIEW_EXISTING','case_id'=>$case];
                } finally {
                    if (!$sif->inTransaction() || !$sif->rollBack() || $sif->inTransaction())
                        throw new \RuntimeException('FAC044 review cleanup uncertain');
                }
            });
    }

    /** Incorporate an already-approved direct request. The browser only
     * supplies its opaque ID. No new economic approval or money movement. */
    public function directRequest(PDO $sif,array $identity,string $name,string $id):array
    {
        $identity=self::economicIdentity($identity);
        $actor=$identity['actor_id']??'';
        self::strict($sif);
        return PendingRefundApprovedIntake::withCurrent($id,$actor,function(PendingRefundApprovedIntake $intake,
            \Closure $checkpoint) use($sif,$actor,$name):array {
            $a=$intake->request();
            $web=$this->fence->openWeb(false);
            self::strict($web);
            $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
            $attempted=false;$scope=null;
            try {
                if (!$web->beginTransaction() || !$sif->beginTransaction()
                    || !$web->inTransaction() || !$sif->inTransaction()) {
                    throw new \RuntimeException('FAC044 intake transaction unavailable');
                }
                CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
                $caseId=(new PendingRefundCases($sif))->reserveApprovedDirectRequest($web,$a['enrollment_id'],$a['uuid_payment'],
                    $actor,$name,function(PDO $s, PDO $w,int $enrollment,string $payment,string $operator)
                        use($intake,$checkpoint,&$scope,&$attempted,$sif,$web):array {
                        if ($s!==$sif || $w!==$web || $operator!==$intake->request()['actor_id']
                            || $enrollment!==$intake->request()['enrollment_id'] || $payment!==$intake->request()['uuid_payment'])
                            throw new \LogicException('FAC044 intake scope changed');
                        $checkpoint();
                        // The canonical receiver already owns FLOW.
                        $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($w,$enrollment);
                        $intake->assertSource($row);
                        $scope=[$enrollment=>['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']]];
                        if (!$this->acquire($s,$w,$scope,$attempted)) throw new \DomainException('FAC044 all-channel fence unavailable');
                        return $intake->request();
                    },$intake->protection(...),$intake->receipt(...));
                $checkpoint();
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                if ($scope===null || !$sif->inTransaction() || !$web->inTransaction()
                    || !$this->fence->held($sif,$web,$scope)) throw new \RuntimeException('FAC044 intake lease lost');
                if (!$sif->commit() || $sif->inTransaction()) throw new \RuntimeException('FAC044 intake commit uncertain');
                try {
                    $checkpoint();
                    PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                } catch (\Throwable $e) {
                    throw new \RuntimeException('FAC044 intake committed; review original request',0,$e);
                }
                if (!$web->inTransaction() || !$this->fence->held($sif,$web,$scope))
                    throw new \RuntimeException('FAC044 intake lease lost after commit');
                return ['ok'=>true,'status'=>'INCORPORATED','case_id'=>$caseId];
            } finally {
                $this->finish($sif,$web,$attempted);
            }
        });
    }

    /** Both the existing receipt-link command and gap reconciliation use
     * the same owner. No extra registration, balance or bank command. */
    public function linkReceipt(PDO $sif,array $config,array $identity,array $cmd):array
    {
        $result=$this->settleExisting($sif,$config,$identity,$cmd['case_id'],
            static fn(PendingRefundCases $queue,array $economic,\Closure $before):array=>
                $queue->matchReceipt($economic['actor_id'],$cmd['name'],$cmd,$config,true,$economic,$before));
        if ($result===null) throw new \LogicException('Committed receipt required');
        return ['ok'=>true,'review'=>$result];
    }

    public function recoverUnlinked(PDO $sif,array $config,array $identity,string $name,array $cmd):array
    {
        if (($cmd['action']??null)!=='recover_unlinked_registration' || trim($name)==='' || mb_strlen($name)>200)
            throw new \DomainException('Original case required');
        [$caseId,$version]=self::recoveryCommand($cmd);
        $result=$this->settleExisting($sif,$config,$identity,$caseId,
            static function(PendingRefundCases $queue,array $economic,\Closure $before)use($caseId,$version,$name,$config):?array {
                $op=$queue->reconcileCurrentUnlinkedRegistration($caseId,$version,$economic,$name,$config,$before);
                return $op===null?null:['projection_operation'=>$op];
            });
        return ['ok'=>true,'status'=>$result===null?'NO_UNLINKED_REGISTRATION':'ACKNOWLEDGED'];
    }

    /** Bind the original stored UC028 baseline to live, locked WEB rows.
     * A new lease is for reconciliation of an existing durable effect, not
     * evidence that the historical lease was continuous. If WEB differs,
     * even if already reduced, a missing PREPARE is an integrity incident. */
    public static function assertGapBaseline(array $baseline,array $rows):void
    {
        if ($baseline===[] || array_keys($baseline)!==array_keys($rows))
            throw new \DomainException('FAC044 original recovery scope differs');
        foreach ($baseline as $id=>$scope) {
            $row=$rows[$id];
            if (!is_int($id) || $id<1 || !is_array($scope) || count($scope)!==2
                || !is_int($scope['idpag']??null) || $scope['idpag']<1
                || !is_int($scope['before_cents']??null) || $scope['before_cents']<0
                || ($row['enrollment_id']??null)!==$id
                || ($row['idpag']??null)!==$scope['idpag']
                || ($row['payment_cents']??null)!==$scope['before_cents'])
                throw new \DomainException('FAC044 original WEB baseline changed');
        }
    }

    /** Commit settlement + PREPARE with the real channel lease held, then
     * recover the exact committed operation on different strict sessions.
     * No retry or release of the original reserve on an uncertain outcome. */
    private function settleExisting(PDO $sif,array $config,array $identity,string $caseId,\Closure $settle):?array
    {
        $economic=self::economicIdentity($identity);
        $policy=$config['refund_registration']??[];
        $allowed=array_map('strtoupper',array_filter($policy['write_roles']??[],'is_string'));
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($policy['enabled']??null)!==true || ($policy['transitional_only']??null)!==true
            || !array_intersect($allowed,$economic['roles']))
            throw new \DomainException('FAC044 reconciliation unavailable');
        self::strict($sif);
        $web=$this->fence->openWeb(false);
        self::strict($web);
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;$scope=null;$result=null;
        try {
            if (!$sif->beginTransaction() || !$web->beginTransaction()
                || !$sif->inTransaction() || !$web->inTransaction())
                throw new \RuntimeException('FAC044 reconciliation transaction unavailable');
            $read=static function(array $baseline)use($sif,$web,$session):void {
                if (!$sif->inTransaction() || !$web->inTransaction())
                    throw new \RuntimeException('FAC044 reconciliation transaction lost');
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                $rows=[];
                foreach ($baseline as $enrollment=>$row)
                    $rows[$enrollment]=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment);
                self::assertGapBaseline($baseline,$rows);
            };
            $before=function(array $baseline)use($sif,$web,&$attempted,&$scope,$read):bool {
                $read($baseline);
                $scope=$baseline;
                if (!$this->acquire($sif,$web,$scope,$attempted)) return false;
                $read($scope);
                return $this->fence->held($sif,$web,$scope)===true;
            };
            $result=$settle(new PendingRefundCases($sif),$economic,$before);
            if ($result===null) {
                if ($attempted) throw new \LogicException('Unexpected empty settlement after acquiring lease');
                return null; // Finally rolls back; absence is never authorization to refund.
            }
            $operation=$result['projection_operation']??null;
            if (!is_string($operation) || !preg_match('/^[a-f0-9]{64}$/D',$operation))
                throw new \RuntimeException('FAC044 original projection not prepared');
            if ($attempted) {
                if ($scope===null) throw new \RuntimeException('FAC044 original recovery scope missing');
                $read($scope);
                if (!$this->fence->held($sif,$web,$scope))
                    throw new \RuntimeException('FAC044 reconciliation lease lost');
            }
            if (!$sif->inTransaction() || !$web->inTransaction() || !$sif->commit() || $sif->inTransaction())
                throw new \RuntimeException('FAC044 settlement commit uncertain; review original return');
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
            if (!$web->inTransaction() || ($attempted && !$this->fence->held($sif,$web,$scope)))
                throw new \RuntimeException('FAC044 settlement committed; projection requires recovery');
        } finally {
            $this->finish($sif,$web,$attempted);
        }
        $this->recover($sif,$config,$identity,$caseId,null,$operation,$session[1]);
        return $result;
    }

    /** Postcommit handoff, or manual recovery for the exact historical event.
     * No new registration, settlement or payment. */
    public function recover(PDO $original,array $config,array $identity,string $caseId,
        ?int $version,?string $operation=null,?string $previousWebSession=null): array
    {
        $identity=self::economicIdentity($identity);
        if (($version===null)===($operation===null)) throw new \LogicException('One recovery identity required');
        [$sif,$web]=$this->openPair($original,$previousWebSession);
        $attempted=false;$scope=null;
        $fence=function(PDO $s,PDO $w,array $manifest) use(&$attempted,&$scope):bool {
            $scope=$manifest;
            return $this->acquire($s,$w,$manifest,$attempted);
        };
        try {
            $result=$version!==null
                ? PendingRefundCases::recoverSettlement($sif,$web,$caseId,$version,$identity,$config,$fence)
                : PendingRefundCases::recoverCommittedProjection($sif,$web,$caseId,$operation,$identity,$config,$fence);
            if ($attempted && ($scope===null || !$this->fence->held($sif,$web,$scope)))
                throw new \RuntimeException('FAC044 recovery lease lost after ACK');
            if (($result['status']??null)!=='ACKNOWLEDGED') throw new \RuntimeException('Original projection not confirmed');
            return ['ok'=>true,'status'=>'ACKNOWLEDGED'];
        } finally {
            $this->finish($sif,$web,$attempted);
        }
    }
}
