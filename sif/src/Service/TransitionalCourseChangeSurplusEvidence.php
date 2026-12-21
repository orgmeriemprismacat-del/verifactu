<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Narrow read-only consumer of the original ordinary-change FAC044 case.
 * The owner already holds both FLOW locks. FAC044 remains the only writer.
 * Version one only: a later decision, settlement or note requires explicit
 * FAC044 reconciliation, never a reconstructed or replacement reservation.
 */
final class TransitionalCourseChangeSurplusEvidence
{
    public static function locked(PDO $sif,array $approval,array $partition,string $actor,int $origin,int $destination):array
    {
        if (getenv('SIF_ENV')!=='development'||!$sif->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV SIF transaction required');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $id=$approval['case_id']??null;$event=$approval['event']??null;
        if (!self::uuid($id)||!self::uuid($event)) throw new \DomainException('REVIEW: missing surplus identity');
        $rows=self::rows($sif,'SELECT c.case_id,c.origin_key,c.input_hash,c.display_json,c.state,c.version,
            c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents
            FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND c.origin_key=? AND a.actor_id=? AND (a.can_manage=1 OR a.can_decide=1)
            LIMIT 2 FOR UPDATE',[$id,hash('sha256','CANVI:'.$event,true),$actor]);
        if (count($rows)!==1) throw new \DomainException('REVIEW: original FAC044 case unavailable');
        $lots=self::rows($sif,'SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY lot_uuid LIMIT 257 FOR UPDATE',[$id]);
        $history=self::rows($sif,'SELECT version,actor_id,action_name,reason,allocation_json
            FROM pending_refund_event WHERE case_id=? ORDER BY version LIMIT 2 FOR UPDATE',[$id]);
        $settlements=self::rows($sif,'SELECT registration_id FROM pending_refund_settlement
            WHERE case_id=? LIMIT 1 FOR UPDATE',[$id]);
        if (!$sif->inTransaction()||$settlements!==[]) throw new \DomainException('REVIEW: surplus settlement requires reconciliation');
        return self::validate($approval,$partition,$actor,$origin,$destination,$rows[0],$lots,$history);
    }

    /** Normalize locked rows only; do not treat display fields as ownership. */
    public static function validate(array $approval,array $partition,string $actor,int $origin,int $destination,
        array $row,array $lots,array $history):array
    {
        $id=$approval['case_id']??null;$event=$approval['event']??null;
        $parts=$partition['reserve_parts']??null;$decision=$partition['decision']??null;
        if (!self::uuid($id)||!self::uuid($event)||!is_array($parts)||$parts===[]||count($parts)>256
            ||!is_bool($decision)||($approval['actor']??null)!==$actor||trim($actor)===''
            ||($approval['origin']??null)!==$origin||($approval['destination']??null)!==$destination
            ||$origin<=0||$destination<=0||$origin===$destination
            ||($row['case_id']??null)!==$id||($row['origin_key']??null)!==hash('sha256','CANVI:'.$event,true)
            ||!is_string($row['input_hash']??null)||strlen($row['input_hash'])!==32
            ||self::cents($row['version']??null)!==1
            ||($row['state']??null)!==($decision?'DECISION_REQUIRED':'AUTHORIZED'))
            throw new \DomainException('REVIEW: original surplus case changed');
        $display=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($display)||($display['origin']??null)!=='Canvi de curs'
            ||($display['enrollment_ids']??null)!==[$origin]
            ||($display['destination_enrollment_id']??null)!==$destination
            ||($display['kept_at_origin_cents']??null)!==0)
            throw new \DomainException('REVIEW: surplus case scope changed');
        $total=0;
        foreach ($parts as $lot=>$n) {
            if (!self::uuid($lot)||!is_int($n)||$n<=0||$n>999999999999-$total)
                throw new \DomainException('REVIEW: invalid approved surplus lot');
            $total+=$n;
        }
        if (self::cents($row['requested_cents']??null)!==$total
            ||self::cents($row['reserved_cents']??null)!==$total
            ||self::cents($row['confirmed_cents']??null)!==0
            ||self::cents($row['authorized_cents']??null)!==($decision?0:$total))
            throw new \DomainException('REVIEW: surplus case totals changed');
        $own=[];
        foreach ($lots as $lot) {
            $uuid=$lot['lot_uuid']??null;
            if (!self::uuid($uuid)||isset($own[$uuid])||self::cents($lot['enrollment_id']??null)!==$origin)
                throw new \DomainException('REVIEW: surplus lot scope changed');
            $own[$uuid]=self::cents($lot['reserved_cents']??null);
        }
        ksort($own,SORT_STRING);ksort($parts,SORT_STRING);
        if ($own!==$parts||count($history)!==1||self::cents($history[0]['version']??null)!==1
            ||($history[0]['actor_id']??null)!==$actor
            ||($history[0]['action_name']??null)!==($decision?'decision':'authorized')
            ||($history[0]['reason']??null)!==''||!array_key_exists('allocation_json',$history[0])
            ||$history[0]['allocation_json']!==null)
            throw new \DomainException('REVIEW: original surplus allocation or history changed');
        return ['case_id'=>$id,'version'=>1,'state'=>$row['state'],'input_sha256'=>bin2hex($row['input_hash']),
            'reserved_cents'=>$total,'lots'=>$own];
    }

    public static function digest(array $proof):string
    {
        ksort($proof,SORT_STRING);
        if (is_array($proof['lots']??null)) ksort($proof['lots'],SORT_STRING);
        return hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR));
    }

    private static function cents(mixed $v):int
    {
        if ((!is_int($v)&&!is_string($v))||!preg_match('/^(0|[1-9][0-9]{0,11})$/D',(string)$v))
            throw new \DomainException('REVIEW: invalid FAC044 persisted value');
        return (int)$v;
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
