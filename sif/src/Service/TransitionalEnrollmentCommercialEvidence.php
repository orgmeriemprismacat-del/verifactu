<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/**
 * #1986 server-owned snapshot adapter for ordinary individual enrollments.
 * No declaration, fiscal recipient or DNI is sufficient ownership evidence.
 * Independent proof sources belong to the relevant authorized producers:
 * payer/mandate, approved commercial obligation and cancellation decision.
 * This adapter neither creates those proofs nor authorizes fiscal effects.
 * Caller must hold both owning transactions and the established CURS/WEB
 * locks before reading a snapshot. No HTTP or runtime construction yet.
 */
final class TransitionalEnrollmentCommercialEvidence
{
    public function __construct(private PDO $web,private \Closure $protectionEvidence,
        private \Closure $ownershipEvidence) {}

    /** Exact callback contract already consumed by #2181 and #2182. */
    public function __invoke(PDO $sif,int $enrollment,array $roots,?int $destination=null):array
    {
        if ($sif===$this->web||!$sif->inTransaction()||!$this->web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$this->web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$enrollment<=0||($destination!==null&&($destination<=0||$destination===$enrollment))) {
            throw new \LogicException('Locked separate SIF and WEB transactions required');
        }
        $ids=[$enrollment];if ($destination!==null) $ids[]=$destination;
        sort($ids,SORT_NUMERIC);$rows=[];
        foreach ($ids as $id) $rows[$id]=$this->readRow($id);
        $source=$rows[$enrollment];$target=$destination===null?null:$rows[$destination];
        $protection=($this->protectionEvidence)($sif,$this->web,$source);
        $protected=self::protectedAmount($source,is_array($protection)?$protection:[]);
        $verified=[];$ownerKeys=[];
        foreach ($roots as $lot=>$root) {
            $proof=($this->ownershipEvidence)($sif,$this->web,$lot,$root,$source,$target);
            $owner=self::verifiedOwner($lot,$root,$source,$target,is_array($proof)?$proof:[]);
            $verified[$lot]=$owner!==null;
            if ($owner!==null) $ownerKeys[$owner]=true;
        }
        if (!$sif->inTransaction()||!$this->web->inTransaction()) {
            throw new \LogicException('Evidence provider must not commit or close transactions');
        }
        // A transfer is between the same economic owner; do not aggregate
        // multiple unrelated owners merely because the enrollment is common.
        if ($destination!==null&&count($ownerKeys)>1) {
            $verified=array_fill_keys(array_keys($roots),false);
        }
        return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,
            'verified_lots'=>$verified,'verified_destination_enrollment_id'=>$destination];
    }

    /** Active obligation must match the independent quote; X/C need an
     * explicit approved retention/release decision, including explicit zero. */
    public static function protectedAmount(array $row,array $proof):?int
    {
        $state=$row['state']??null;$n=$proof['protected_cents']??null;
        if (($proof['enrollment_id']??null)!==($row['enrollment_id']??null)
            ||($proof['idpag']??null)!==($row['idpag']??null)
            ||($proof['state']??null)!==$state||($proof['approved']??null)!==true
            ||!self::reference($proof['evidence_ref']??null)||!self::amount($n)) return null;
        if (in_array($state,['0','1','M'],true)) {
            return ($proof['basis']??null)==='VERIFIED_ACTIVE_OBLIGATION'
                &&$n===($row['price_cents']??null)?$n:null;
        }
        if (in_array($state,['X','C'],true)) {
            return ($proof['basis']??null)==='VERIFIED_RETENTION_DECISION'?$n:null;
        }
        return null;
    }

    /**
     * Independent provider/accounting evidence is matched to the physical
     * root AND its current lot, current enrollment and intended destination.
     * The owner_key is a canonical opaque SHA-256, not a name or DNI.
     * For transfer require the same owner at destination and specific consent
     * for the whole candidate residual lot; partial/unbound proof is REVIEW.
     */
    public static function verifiedOwner(string $lot,array $root,array $source,?array $target,array $proof):?string
    {
        if (!self::uuid($lot)||!self::uuid($root['root_movement_uuid']??null)
            ||!self::uuid($root['uuid_payment']??null)||!self::uuid($root['uuid_factura']??null)
            ||!self::positiveId($root['line_id']??null)||!self::positiveId($root['root_enrollment_id']??null)
            ||!self::positiveId($source['enrollment_id']??null)||!self::positiveId($source['idpag']??null)
            ||!self::amount($root['remaining_cents']??null)||$root['remaining_cents']===0
            ||($proof['verified']??null)!==true
            ||!in_array($proof['evidence_source']??null,['PROVIDER_VERIFIED','ACCOUNTING_APPROVED'],true)
            ||!self::reference($proof['evidence_ref']??null)
            ||($proof['lot_uuid']??null)!==$lot
            ||($proof['root_movement_uuid']??null)!==$root['root_movement_uuid']
            ||($proof['uuid_payment']??null)!==$root['uuid_payment']
            ||($proof['uuid_factura']??null)!==$root['uuid_factura']
            ||($proof['line_id']??null)!==$root['line_id']
            ||($proof['root_enrollment_id']??null)!==$root['root_enrollment_id']
            ||($proof['current_enrollment_id']??null)!==$source['enrollment_id']
            ||($proof['current_idpag']??null)!==$source['idpag']) return null;
        $key=$proof['owner_key']??null;
        if (!is_string($key)||preg_match('/^[a-f0-9]{64}$/D',$key)!==1) return null;
        if ($target!==null) {
            if (!self::positiveId($target['enrollment_id']??null)||!self::positiveId($target['idpag']??null)
                ||($proof['destination_enrollment_id']??null)!==$target['enrollment_id']
                ||($proof['destination_idpag']??null)!==$target['idpag']
                ||($proof['destination_owner_key']??null)!==$key
                ||($proof['consent_verified']??null)!==true
                ||!self::reference($proof['consent_ref']??null)
                ||($proof['consent_lot_uuid']??null)!==$lot
                ||!self::amount($proof['consent_cents']??null)
                ||$proof['consent_cents']<$root['remaining_cents']) return null;
        } elseif (($proof['destination_enrollment_id']??null)!==null) return null;
        return $key;
    }

    private function readRow(int $id):array
    {
        $q=$this->web->prepare('SELECT ID,IDPAG,TIPUS_INSC,PAGAMENT,A_PAGAR,`INSC CURS`
            FROM inscripcions WHERE ID=? FOR UPDATE');
        if (!$q||!$q->execute([$id])) throw new \RuntimeException('WEB evidence unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||(string)$rows[0]['ID']!==(string)$id
            ||!in_array($rows[0]['TIPUS_INSC'],[null,''],true)
            ||!in_array((string)$rows[0]['INSC CURS'],['0','1','M','X','C'],true)) {
            throw new \DomainException('REVIEW: unsupported enrollment type or state');
        }
        $row=$rows[0];$raw=$row['IDPAG'];
        if ((!is_string($raw)&&!is_int($raw))||preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)!==1
            ||!self::positiveId((int)$raw)) throw new \DomainException('REVIEW: invalid WEB identity');
        $idpag=(int)$raw;
        $q=$this->web->prepare('SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2 FOR UPDATE');
        if (!$q||!$q->execute([$idpag])) throw new \RuntimeException('WEB scope unavailable');
        $members=$q->fetchAll(PDO::FETCH_COLUMN);
        if (count($members)!==1||(string)$members[0]!==(string)$id) {
            throw new \DomainException('REVIEW: shared payment identity');
        }
        return ['enrollment_id'=>$id,'idpag'=>$idpag,'state'=>(string)$row['INSC CURS'],
            'payment_cents'=>self::cents($row['PAGAMENT']),
            'price_cents'=>$row['A_PAGAR']===null?null:self::cents($row['A_PAGAR'])];
    }
    private static function positiveId(mixed $v):bool {return is_int($v)&&$v>0&&$v<=2147483647;}
    private static function amount(mixed $v):bool {return is_int($v)&&$v>=0&&$v<=999999999999;}
    private static function reference(mixed $v):bool {return is_string($v)&&trim($v)!==''&&strlen($v)<=160;}
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;}
    private static function cents(mixed $v):int
    {
        if ((!is_string($v)&&!is_int($v))||preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)!==1)
            throw new \DomainException('REVIEW: invalid WEB money precision');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
}
