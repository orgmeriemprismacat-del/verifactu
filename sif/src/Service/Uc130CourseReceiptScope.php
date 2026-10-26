<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Shared-IDPAG is historical routing only. Confirm each sibling receipt's
 * immutable UC130 scope and exact enrollment funding before excluding it. */
final class Uc130CourseReceiptScope
{
    public static function belongsToSibling(\PDO $db, array $payment, array $trustedContext, int $currentId, int $idpag): bool
    {
        if (($payment['SOURCE_TYPE'] ?? null)==='CURS' && (string)($payment['SOURCE_ID'] ?? '')===(string)$currentId) return false;
        $handoff=$trustedContext['uc130_handoff'] ?? null;
        $scope=$trustedContext['uc130_commercial_snapshot'] ?? null;
        if (!is_array($handoff) || !is_array($scope)) return false;
        if (!is_string($handoff['handoff_id'] ?? null) || !preg_match('/^[a-f0-9-]{36}$/D',$handoff['handoff_id'])
            || !is_string($handoff['payload_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$handoff['payload_hash'])
            || !in_array($currentId,$handoff['enrollment_ids'] ?? [],true)) {
            throw SifException::conflict('Shared IDPAG has no valid immutable UC130 source proof');
        }
        $id=$payment['SOURCE_ID'] ?? null;
        if (($payment['SOURCE_TYPE'] ?? null)!=='CURS' || (!is_string($id) && !is_int($id))
            || !preg_match('/^[1-9][0-9]*$/D',(string)$id)
            || (int)$id===$currentId || (int)($payment['IDPAG'] ?? 0)!==$idpag || ($payment['ESTAT'] ?? null)!=='CONFIRMED'
            || ($payment['TIPUS_MOVIMENT'] ?? null)!=='CHARGE' || strtoupper((string)($payment['METODE'] ?? ''))!=='REDSYS') {
            throw SifException::conflict('Shared IDPAG has a receipt outside its confirmed UC130 scope');
        }
        $q=$db->prepare("SELECT IDPAG,SOURCE_TYPE,SOURCE_ID,SNAPSHOT_JSON,EXPECTED_AMOUNT,CURRENCY FROM redsys_payment_intent WHERE DS_ORDER=? AND STATUS IN ('PENDING','CONFIRMED')");
        $q->execute([(string)($payment['DS_ORDER'] ?? '')]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw SifException::conflict('Shared IDPAG receipt has no unique settled owner intent');
        $row=$rows[0];
        try{$frozen=json_decode($row['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);}catch(\Throwable){throw SifException::conflict('Shared IDPAG receipt snapshot is corrupt');}
        if(!is_array($frozen) || (int)$row['IDPAG']!==$idpag || $row['SOURCE_TYPE']!=='CURS' || (string)$row['SOURCE_ID']!==(string)$id
            || (int)($frozen['inscription']['ID'] ?? 0)!==(int)$id || (int)($frozen['inscription']['IDPAG'] ?? 0)!==$idpag) {
            throw SifException::conflict('Shared IDPAG receipt source is inconsistent');
        }
        $priorHandoff=$frozen['uc130_handoff'] ?? null;
        if(!is_array($priorHandoff) || !is_string($priorHandoff['handoff_id'] ?? null)
            || !preg_match('/^[a-f0-9-]{36}$/D',$priorHandoff['handoff_id'])
            || !is_string($priorHandoff['payload_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$priorHandoff['payload_hash'])
            || !in_array((int)$id,$priorHandoff['enrollment_ids'] ?? [],true)) {
            throw SifException::conflict('Shared IDPAG sibling receipt has no immutable UC130 handoff proof');
        }
        foreach(['group_id','commercial_version','company_reference'] as $key) {
            if(($frozen['uc130_commercial_snapshot'][$key] ?? null)!==($scope[$key] ?? null)) {
                throw SifException::conflict('Shared IDPAG receipt belongs to another commercial group or version');
            }
        }
        if(Uc130CourseCheckoutContext::hash($frozen['confirmed_billing'] ?? null)!==Uc130CourseCheckoutContext::hash($trustedContext['confirmed_billing'] ?? null)
            || Uc130CourseCheckoutContext::hash($frozen['uc130_commercial_snapshot']['recipient'] ?? null)!==Uc130CourseCheckoutContext::hash($scope['recipient'] ?? null)
            || ($frozen['uc130_commercial_snapshot']['enrollment_ids'] ?? null)!==[(int)$id]) {
            throw SifException::conflict('Shared IDPAG receipt has a different fiscal recipient or enrollment');
        }
        $amount=self::cents($payment['IMPORT'] ?? null);
        $line=$frozen['uc130_commercial_snapshot']['lines'][0] ?? null;
        $contract=self::cents($frozen['payment']['contract_total'] ?? null);
        if ($row['CURRENCY']!=='EUR' || self::cents($row['EXPECTED_AMOUNT'])!==$amount
            || self::cents($frozen['payment']['amount'] ?? null)!==$amount
            || !is_array($line) || ($line['id_insc'] ?? null)!==(int)$id
            || ($line['origin_idpag_reference'] ?? null)!==(string)$idpag
            || ($line['commercial_cents'] ?? null)!==$contract
            || ($frozen['uc130_commercial_snapshot']['total_cents'] ?? null)!==$contract
            || self::cents($frozen['inscription']['A_PAGAR'] ?? null)!==$contract) {
            throw SifException::conflict('Shared IDPAG sibling contract/receipt amount is inconsistent');
        }
        $q=$db->prepare("SELECT ID_INSC_ORIGEN,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE");
        $q->execute([(string)($payment['UUID_PAYMENT'] ?? '')]);$sum=0;
        foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $allocation) {
            if((int)($allocation['ID_INSC_DESTI'] ?? 0)!==(int)$id || ($allocation['ID_INSC_ORIGEN'] ?? null)!==null
                || $allocation['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION') {
                throw SifException::conflict('Shared IDPAG sibling receipt funding is not exclusive');
            }
            $sum+=self::cents($allocation['IMPORT']);
        }
        if($amount<=0 || $sum!==$amount) throw SifException::conflict('Shared IDPAG sibling receipt is not fully attributed');
        return true;
    }

    /** Exact local money boundary; no float conversions. */
    private static function cents(mixed $amount): int
    {
        if((!is_string($amount)&&!is_int($amount)) || !preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D',(string)$amount,$m)) {
            throw SifException::conflict('Invalid shared receipt decimal');
        }
        return (int)$m[1]*100+(int)str_pad($m[2] ?? '',2,'0');
    }
}
