<?php
declare(strict_types=1);

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Service\ManualLinkedRuntime;

/** Co-located owner's request-scoped lease. Same SIF session and lock name as
 * ingress and the manifest root (MySQL named locks are reentrant per session).
 * Do not hold child WEB locks: UC006/FAC044 use their own native sessions. */
final class CourseStatusEditionLease
{
    private ?array $active=null;
    private bool $discarded=false;

    public function __construct(private PDO $sif,private PDO $web) {}

    private static function identity(PDO $db,string $schema):array
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
            throw new DomainException('CUR010 owner session unavailable',503);
        $row=$db->query('SELECT DATABASE(), CONNECTION_ID(), CURRENT_USER(), @@server_uuid')->fetch(PDO::FETCH_NUM);
        if (!is_array($row) || count($row)!==4 || $row[0]!==$schema
            || !ctype_digit((string)$row[1]) || (int)$row[1]<1 || trim((string)$row[2])==='' || trim((string)$row[3])==='')
            throw new DomainException('CUR010 owner identity unavailable',503);
        return [$row[0],(string)$row[1],(string)$row[2],(string)$row[3]];
    }

    private function identities():array
    {
        $s=self::identity($this->sif,'sif_dev');$w=self::identity($this->web,'web_dev');
        // Independent sessions, not independent MySQL accounts. The account
        // remains part of each frozen identity checked at every checkpoint.
        if ($this->sif===$this->web || ($s[3]===$w[3] && $s[1]===$w[1]))
            throw new DomainException('CUR010 independent owner sessions required',503);
        return [$s,$w];
    }

    private function scalar(string $sql,string $name):mixed
    {
        $q=$this->sif->prepare($sql);
        if (!$q || !$q->execute([$name])) throw new DomainException('CUR010 edition lock unavailable',503);
        return $q->fetchColumn();
    }

    public function withLease(PDO $sif,PDO $web,array $scope,Closure $run):array
    {
        if ($this->discarded || $this->active!==null || $sif!==$this->sif || $web!==$this->web
            || $sif->inTransaction() || $web->inTransaction() || !ManualLinkedRuntime::fenceEnabled()
            || array_keys($scope)!==['edition_id','request_id','actor']
            || !is_string($scope['edition_id']) || !is_string($scope['request_id'])
            || !preg_match('/^[a-f0-9]{32}$/D',$scope['request_id'])
            || !is_string($scope['actor']) || trim($scope['actor'])==='' || strlen($scope['actor'])>190)
            throw new DomainException('CUR010 qualified lease unavailable',503);
        if (getenv('SIF_ENV')!=='development') throw new DomainException('CUR010 DEV required',503);
        $name=Roots::editionLock($scope['edition_id']);
        $identities=$this->identities();
        // An existing lock on this connection is not ours to adopt or release.
        if ((string)$this->scalar('SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',$name)==='1')
            throw new DomainException('CUR010 borrowed lock refused',503);
        if ((string)$this->scalar('SELECT GET_LOCK(?, 0)',$name)!=='1')
            throw new DomainException('CUR010 edition busy; reconcile original request',409);
        $this->active=['scope'=>$scope,'name'=>$name,'identities'=>$identities];
        try {
            if (!$this->assertHeld($sif,$web,$scope)) throw new DomainException('CUR010 edition lease lost',409);
            $result=$run();
            // The individual owners checkpoint before durable effects. A lost
            // lease AFTER their returned result cannot imply rollback or retry.
            if (!$this->assertHeld($sif,$web,$scope)) {
                $this->discarded=true;
                error_log('CUR010 post-result lease uncertain; discard sessions');
            }
            if ($sif->inTransaction() || $web->inTransaction())
                throw new LogicException('CUR010 owner left transaction open');
            return $result;
        } finally {
            $this->active=null;
            foreach ([$web,$sif] as $db) {
                try {if ($db->inTransaction()) {$db->rollBack();$this->discarded=true;}}
                catch (Throwable) {$this->discarded=true;error_log('CUR010 owner rollback uncertain');}
            }
            try {
                if (self::identity($sif,'sif_dev')!==$identities[0]
                    || (string)$this->scalar('SELECT RELEASE_LOCK(?)',$name)!=='1'
                    || (string)$this->scalar('SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',$name)!=='0') {
                    $this->discarded=true;error_log('CUR010 owner lock cleanup uncertain; discard sessions');
                }
            } catch (Throwable) {$this->discarded=true;error_log('CUR010 owner lock cleanup uncertain; discard sessions');}
        }
    }

    /** Allowed during owner's SIF or WEB transactions; no other writes here. */
    public function assertHeld(PDO $sif,PDO $web,array $scope):bool
    {
        if ($this->discarded || $this->active===null || $this->sif!==$sif || $this->web!==$web
            || $scope!==$this->active['scope']) return false;
        try {
            $held=getenv('SIF_ENV')==='development' && ManualLinkedRuntime::fenceEnabled()
                && $this->identities()===$this->active['identities']
                && (string)$this->scalar('SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',$this->active['name'])==='1';
        } catch (Throwable) {$held=false;}
        // A temporary loss of evidence is not a new qualified lease.
        if (!$held) $this->discarded=true;
        return $held;
    }
}
