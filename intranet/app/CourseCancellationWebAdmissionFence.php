<?php
declare(strict_types=1);

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

/** WEB exclusion marker, NOT a new root or financial/academic journal.
 * The canonical SIF root remains the authority for release. The manually
 * qualified WEB triggers serialize native writers on the actual curs row.
 * Only the private CUR010 owner is granted INSERT/DELETE of the auxiliary marker. */
final class CourseCancellationWebAdmissionFence
{
    private bool $active=false;
    public function __construct(private PDO $sif,private PDO $web,private array $scope,private Closure $lease) {}

    private function edition():array
    {
        if (!is_string($this->scope['edition_id']??null) || !is_string($this->scope['request_id']??null)
            || !preg_match('/^[a-f0-9]{32}$/D',$this->scope['request_id']))
            throw new DomainException('CUR010 invalid admission scope',409);
        Roots::editionLock($this->scope['edition_id']);
        return explode(':',$this->scope['edition_id'],3);
    }

    private function leaseHeld():bool
    {return ($this->lease)($this->sif,$this->web,$this->scope)===true;}

    private function q(PDO $db,string $sql,array $args):PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new DomainException('CUR010 admission authority unavailable',503);
        return $q;
    }

    private function rootExists():bool
    {
        if (!$this->leaseHeld() || $this->sif->inTransaction()) throw new DomainException('CUR010 root lookup unavailable',503);
        $r=$this->q($this->sif,"SELECT PRODUCT_EDITION,ACTOR_ID FROM edition_lifecycle_event
            WHERE ACTION='CUR010_CANCEL_PREPARE' AND CORRELATION_ID=?",[$this->scope['request_id']])->fetchAll(PDO::FETCH_ASSOC);
        if (count($r)>1 || ($r!==[] && [$r[0]['PRODUCT_EDITION'],$r[0]['ACTOR_ID']]!==[$this->scope['edition_id'],$this->scope['actor']]))
            throw new DomainException('CUR010 original root differs',409);
        return $r!==[];
    }

    private function marker(bool $lock):?string
    {
        $args=$this->edition();
        $parent=$this->q($this->web,'SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?'.($lock?' FOR UPDATE':''),$args)->fetchAll(PDO::FETCH_COLUMN);
        if (count($parent)!==1) throw new DomainException('CUR010 WEB admission row missing or ambiguous',503);
        $r=$this->q($this->web,'SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=?'.($lock?' FOR UPDATE':''),$args)->fetchAll(PDO::FETCH_COLUMN);
        if (count($r)>1 || ($r!==[] && (!is_string($r[0]) || !preg_match('/^[a-f0-9]{32}$/D',$r[0]))))
            throw new DomainException('CUR010 WEB admission row ambiguous',503);
        return $r[0]??null;
    }

    /** Marker comes BEFORE the SIF root/census. Any native transaction that
     * passed the trigger first commits before this row can be exclusively
     * acquired; any later native transaction sees the committed exclusion. */
    private function change(bool $claim):void
    {
        if (!$this->leaseHeld() || $this->web->inTransaction() || !$this->web->beginTransaction())
            throw new DomainException('CUR010 WEB admission transaction unavailable',503);
        try {
            $marker=$this->marker(true);$request=$this->scope['request_id'];
            if ($marker!==null && $marker!==$request) throw new DomainException('CUR010 another admission request is pending',409);
            if (($claim && $marker===null) || (!$claim && $marker!==null)) {
                $next=$claim?$request:null;
                if ($this->q($this->web,$claim
                    ?'INSERT INTO intra_cur010_edition_admission (`ANY`,MES,CURS,REQUEST_ID) VALUES (?,?,?,?)'
                    :'DELETE FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=? AND REQUEST_ID=?',
                    [...$this->edition(),$request])->rowCount()!==1 || $this->marker(true)!==$next)
                    throw new DomainException('CUR010 WEB admission write unverified',409);
            }
            if (!$this->leaseHeld() || !$this->web->commit()) throw new DomainException('CUR010 WEB admission commit uncertain',503);
        } catch (Throwable $e) {
            if ($this->web->inTransaction()) $this->web->rollBack();
            throw $e;
        }
    }

    private function qualified():bool
    {
        try {
            return (string)$this->web->query('SELECT (cur010_aux_admission_guard_ready() AND cur010_aux_gift_admission_guard_ready() AND cur010_aux_group_payer_admission_guard_ready())')->fetchColumn()==='1';
        } catch (Throwable) {return false;}
    }

    public function held():bool
    {
        try {
            return $this->active && $this->leaseHeld()
                && $this->qualified()
                && $this->marker(false)===$this->scope['request_id'];
        } catch (Throwable) {return false;}
    }

    public function run(Closure $operation,bool $resumeOnly):array
    {
        if ($this->active || getenv('SIF_ENV')!=='development' || !$this->leaseHeld()
            || $this->sif->inTransaction() || $this->web->inTransaction()
            || $this->sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || $this->web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new DomainException('CUR010 WEB admission unavailable',503);
        // A marker without the qualified trigger set is not a fence. The
        // definer's read-only probe avoids granting TRIGGER to the PHP owner.
        if (!$this->qualified())
            throw new DomainException('CUR010 WEB admission triggers unavailable',503);
        $exists=$this->rootExists();
        if (!$exists) {
            if ($resumeOnly) {
                // A proven orphan before root allocation may be cleaned only
                // by the original request, without creating any operation.
                if ($this->marker(false)===$this->scope['request_id']) {
                    (new Roots())->assertIngressAvailable($this->sif,$this->scope['edition_id']);
                    $this->change(false);
                }
                throw new DomainException('CUR010 original root not found; no new operation created',409);
            }
            (new Roots())->assertIngressAvailable($this->sif,$this->scope['edition_id']);
        }
        $this->change(true);
        $this->active=true;
        try {
            if (!$this->held()) throw new DomainException('CUR010 admission marker unavailable',503);
            return $operation();
        } finally {
            $this->active=false;
            // Do not infer completion from an HTTP result. Only the original
            // SIF ledger can prove no root or all terminal ACKs. Unknown or
            // partial roots retain the marker across crashes/recovery.
            try {
                if ($this->leaseHeld() && !$this->sif->inTransaction() && !$this->web->inTransaction()) {
                    $this->rootExists();
                    (new Roots())->assertIngressAvailable($this->sif,$this->scope['edition_id']);
                    $this->change(false);
                }
            } catch (Throwable) {
                error_log('CUR010 WEB admission remains excluded until original reconciliation');
            }
        }
    }
}
