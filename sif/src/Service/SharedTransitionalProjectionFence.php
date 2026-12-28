<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;

/**
 * Concrete implementation for the single privately provisioned #1986 owner.
 * Uses ONLY the existing CURS, UC014 and UC006 lock names, exact PDOs, and
 * the shared PREPARE/ACK barrier. Deployment must independently enforce
 * participation of legacy direct WEB/INTRA writers and workers; without that
 * authority a native lock is not an all-channel fence. The trusted coverage
 * check is mandatory and must not mutate either DB or acquire any lock.
 * Optional economic evidence capabilities may be implemented by the same
 * deployment-owned subclass; they do not belong in this mutex.
 */
class SharedTransitionalProjectionFence implements PendingRefundRuntimeFence
{
    private ?array $sessions=null;
    private ?PDO $sif=null;
    private ?PDO $web=null;
    private ?array $scope=null;
    private array $owned=[];
    private array $projectorOwned=[];
    private bool $active=false;
    private bool $lost=false;
    private bool $poisoned=false;

    /** FAC044 DEV uses the central WEB account under an explicit internal scope.
     * Outside that scope preserve the dedicated writer contract. Coverage is a
     * private server-owned check, not an operator/HTTP parameter or a flag. */
    public function __construct(private array $config,private array $writer,private \Closure $coverage)
    {}

    /** Only the fixed read-only deployment PHP file may supply this config. */
    final public static function fromPrivateConfiguration(array $base,array $private):self
    {
        if (array_diff(array_keys($private),['web_writer','all_channel_coverage','course_cancellation_protection','course_cancellation_receipt_approval','retention_protection','retention_receipt_approval'])!==[]
            || array_key_exists('course_cancellation_protection',$private)!==array_key_exists('course_cancellation_receipt_approval',$private)
            || (array_key_exists('course_cancellation_protection',$private)
                && (!($private['course_cancellation_protection'] instanceof \Closure)
                    || !($private['course_cancellation_receipt_approval'] instanceof \Closure)))
            || array_key_exists('retention_protection',$private)!==array_key_exists('retention_receipt_approval',$private)
            || (array_key_exists('retention_protection',$private)
                && (!($private['retention_protection'] instanceof \Closure)
                    || !($private['retention_receipt_approval'] instanceof \Closure)))
            || !($private['all_channel_coverage']??null) instanceof \Closure)
            throw new \LogicException('Shared projection owner configuration incomplete');
        $shared=self::sharedDev($base);
        $writer=$shared?($base['legacy_db']??[]):($private['web_writer']??[]);
        if (!is_array($writer) || count($writer)!==3 || !is_string($writer['dsn']??null) || $writer['dsn']===''
            || !is_string($writer['user']??null) || $writer['user']===''
            || !is_string($writer['password']??null) || $writer['password']===''
            || (!$shared && $writer['user']===($base['legacy_db']['user']??null)))
            throw new \LogicException('Shared projection writer not provisioned');
        if (isset($private['retention_protection']))
            return new NativeProtectedRefundProjectionOwner($base,$writer,$private['all_channel_coverage'],
                $private['course_cancellation_protection']??null,$private['course_cancellation_receipt_approval']??null,
                $private['retention_protection'],$private['retention_receipt_approval']);
        return new NativeCourseCancellationProjectionOwner($base,$writer,$private['all_channel_coverage'],
            $private['course_cancellation_protection']??null,$private['course_cancellation_receipt_approval']??null);
    }

    private static function sharedDev(array $config):bool
    {
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        return ($config['shared_dev_owner']??null)==='FAC044' && \SifDatabaseCredentialBoundary::sharedDevOwner($config);
    }

    final public function openWeb(bool $projectionWriter):PDO
    {
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            || ($this->config['env']??null)!=='development')
            throw new \LogicException('Shared DEV projection fence disabled');
        $config=$this->config;
        if ($projectionWriter && self::sharedDev($config)) {
            // No private DB override; the original central WEB bundle stays intact.
            $config['legacy_db_profile']='shared_projection';
        } elseif ($projectionWriter) {
            if (empty($this->writer['dsn']) || empty($this->writer['user']) || empty($this->writer['password'])
                || ($this->writer['user']??null)===($config['legacy_db']['user']??null))
                throw new \LogicException('Dedicated WEB projection writer required');
            ConnectionFactory::assertDedicatedWebWriter($config,$this->writer);
            $config['legacy_db']=$this->writer;
            $config['legacy_db_profile']='shared_projection';
        }
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        \SifDatabaseCredentialBoundary::assertSafe($config);
        $web=ConnectionFactory::makeLegacy($config);
        self::strict($web);
        if ($web->inTransaction() || self::scalar($web,'SELECT DATABASE()')!=='web_dev')
            throw new \LogicException('Dedicated WEB DEV session required');
        return $web;
    }

    /** Baseline or immutable PREPARE, never a browser enrollment list. */
    public static function enrollmentIds(array $scope):array
    {
        if (array_key_exists('schema',$scope)) {
            if (TransitionalEnrollmentPaymentProjection::normalizeStored($scope)!==$scope)
                throw new \DomainException('Noncanonical projection scope');
            return array_filter($scope['rows'],static fn(array $r):bool=>isset($r['shared_family']))
                ?RefundRegistrationSharedFamily::lockIds($scope['rows'],true):array_column($scope['rows'],'enrollment_id');
        }
        if ($scope===[] || count($scope)>200) throw new \DomainException('Missing projection baseline');
        $rows=[];$ids=[];
        foreach ($scope as $id=>$row) {
            TransitionalProjectionIngress::lockName(is_int($id)?$id:0);
            if (!is_array($row) || count($row)!==(isset($row['shared_family'])?3:2) || !is_int($row['idpag']??null)
                || $row['idpag']<1 || $row['idpag']>2147483647
                || !is_int($row['before_cents']??null) || $row['before_cents']<0 || $row['before_cents']>999999999999)
                throw new \DomainException('Invalid projection baseline');
            $rows[]=['enrollment_id'=>$id]+$row;$ids[]=$id;
        }
        TransitionalEnrollmentPaymentProjection::assertFamilyRows($rows,true);
        sort($ids,SORT_NUMERIC);
        return array_filter($scope,static fn(array $r):bool=>isset($r['shared_family']))
            ?RefundRegistrationSharedFamily::lockIds($scope):$ids;
    }

    final public function acquire(PDO $sif,PDO $web,array $scope):bool
    {
        if ($this->sessions!==null || $this->poisoned) throw new \LogicException('Lease cannot be reacquired');
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            || !$sif->inTransaction() || !$web->inTransaction()) return false;
        $ids=self::enrollmentIds($scope);
        self::strict($sif);self::strict($web);
        $this->sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $this->sif=$sif;$this->web=$web;$this->scope=$scope;
        // The shared recovery projector already owns these CURS locks and
        // will release them after ACK. Never increment their reentrant count.
        $recovery=isset($scope['schema']);
        foreach ($ids as $id) {
            $name=TransitionalProjectionIngress::lockName($id);
            if ($recovery) {
                if (self::owner($sif,$name)!==$this->sessions[0]) return false;
                $this->projectorOwned[]=$name;
            } elseif (!$this->take($sif,$name,0)) return false;
        }
        // Existing course-change/terms/cancellation lock order. NOWAIT is
        // essential: the caller may already hold FLOW/WEB row locks.
        foreach ($ids as $id) if (!$this->take($sif,'sif:uc014:course:'.$id,0)) return false;
        foreach ($ids as $id) if (!$this->take($web,'intra-cancel-2008:'.$id,1)) return false;
        $this->active=true;
        return $this->held($sif,$web,$scope);
    }

    final public function held(PDO $sif,PDO $web,array $scope):bool
    {
        if (!$this->active || $this->lost || $this->poisoned
            || $sif!==$this->sif || $web!==$this->web || $scope!==$this->scope) return false;
        try {
            $tx=[$sif->inTransaction(),$web->inTransaction()];
            if($tx===[true,true]){
                $rows=isset($scope['schema'])?$scope['rows']:$scope;
                foreach($rows as $id=>$row)if(isset($row['shared_family'])){
                    $member=$row['enrollment_id']??$id;
                    $family=RefundRegistrationSharedFamily::web($web,$member,$row['idpag'],$row['shared_family']);
                    CourseCancellationSpecialistLease::assertIdlePay($sif,$family);
                }
            }
            if (!$this->nativeHeld($sif,$web,$tx[0]||$tx[1])
                || ($this->coverage)($sif,$web,$scope)!==true
                || [$sif->inTransaction(),$web->inTransaction()]!==$tx
                || !$this->nativeHeld($sif,$web,$tx[0]||$tx[1])) {
                $this->lost=true;return false;
            }
            return true;
        } catch (\Throwable $e) { $this->lost=true;throw $e; }
    }

    private function nativeHeld(PDO $sif,PDO $web,bool $projecting):bool
    {
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            || PendingRefundRegistration::devSessionIdentity($sif,$web)!==$this->sessions)
            return false;
        foreach ($this->owned as [$db,$name,$index])
            if (self::owner($db,$name)!==$this->sessions[$index]) return false;
        // During the two commits the projector's own checkpoint also checks
        // these locks (including after ACK COMMIT, before projector cleanup).
        // Outside its transactions the additional owned locks remain held
        // until the runtime owner explicitly releases this invocation.
        if ($projecting) foreach ($this->projectorOwned as $name)
            if (self::owner($sif,$name)!==$this->sessions[0]) return false;
        return true;
    }

    private function take(PDO $db,string $name,int $index):bool
    {
        if (self::owner($db,$name)!==null) return false; // never borrow or nest
        // Record uncertainty before requesting the lock. A lost response
        // never permits attempting another acquisition on this session.
        $this->poisoned=true;
        $this->owned[]=[$db,$name,$index];
        $got=self::scalar($db,'SELECT GET_LOCK(?,0)',[$name]);
        if (in_array($got,[0,'0'],true)) {
            array_pop($this->owned);$this->poisoned=false;return false;
        }
        if (!in_array($got,[1,'1'],true) || self::owner($db,$name)!==$this->sessions[$index])
            throw new \RuntimeException('Shared lease acquisition uncertain');
        $this->poisoned=false;
        return true;
    }

    final public function release(PDO $sif,PDO $web):bool
    {
        if ($this->sessions===null) return !$this->poisoned;
        if ($sif!==$this->sif || $web!==$this->web || $sif->inTransaction() || $web->inTransaction()
            || PendingRefundRegistration::devSessionIdentity($sif,$web)!==$this->sessions)
            return false;
        $this->active=false;
        $clean=!$this->poisoned;
        foreach (array_reverse($this->owned) as [$db,$name,$index]) {
            try {
                if (self::owner($db,$name)!==$this->sessions[$index]
                    || !in_array(self::scalar($db,'SELECT RELEASE_LOCK(?)',[$name]),[1,'1'],true)
                    || self::owner($db,$name)===$this->sessions[$index]) $clean=false;
            } catch (\Throwable) { $clean=false; }
        }
        $this->owned=[];$this->projectorOwned=[];$this->scope=null;
        $this->sif=$this->web=null;$this->sessions=null;
        $this->lost=false;$this->poisoned=!$clean;
        return $clean;
    }

    private static function strict(PDO $db):void
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
            throw new \LogicException('Strict disposable DEV lease connection required');
    }

    private static function owner(PDO $db,string $name):?string
    {
        $value=self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name]);
        if ($value===null) return null;
        if ((!is_string($value)&&!is_int($value))||preg_match('/^[1-9][0-9]*$/D',(string)$value)!==1)
            throw new \RuntimeException('Shared lease ownership uncertain');
        return (string)$value;
    }

    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('Shared lease query unavailable');
        $value=$q->fetchColumn();
        if ($value===false) throw new \RuntimeException('Shared lease result unavailable');
        return $value;
    }
}
