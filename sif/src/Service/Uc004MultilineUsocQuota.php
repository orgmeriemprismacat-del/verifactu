<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Existing USOC financing case is the authority for the two distinct
 * quotas. A generic E:<line> is never an entity financing quota. */
final class Uc004MultilineUsocQuota
{
    /** Null for the historic dedicated student invoice. For V7 calculate only
     * the paid/refunded part of the one identified student, never the header. */
    public static function student(PDO $db,array $case):?array
    {
        $uuid=$case['UUID_STUDENT_INVOICE']??null;
        if(!is_string($uuid)||$uuid==='')throw SifException::conflict('USOC student financing invoice unavailable');
        if(Journal::discover($db,$uuid)===null)return null;
        return self::state(Journal::snapshot($db,$uuid),$case);
    }

    /** Pure boundary also used by the customer account and withdrawal readers. */
    public static function state(array $a,array $case):array
    {
        $id=(int)($case['ID_INSC']??0);$idpag=(int)($case['IDPAG']??0);$target='M:'.$id;
        $total=Uc004MultilineEconomicPlan::cents($case['STUDENT_AMOUNT']??null);
        $entity=Uc004MultilineEconomicPlan::cents($case['ENTITY_AMOUNT']??null);
        if($id<=0||$idpag<=0||$total<=0||$entity<=0||$a['uuid']!==($case['UUID_STUDENT_INVOICE']??null)
            ||$a['uuid']===($case['UUID_ENTITY_INVOICE']??null)||($a['targets'][$target]['idpag']??null)!==$idpag
            ||($a['targets'][$target]['total']??null)!==$total)
            throw SifException::conflict('UC004 USOC case does not bind the exact student quota');
        $charged=0;$returned=0;
        foreach($a['state']['roots'] as $slices){
            $charged+=$slices[$target]['charged']??0;
            $returned+=$slices[$target]['returned']??0;
        }
        $paid=$a['state']['paid'][$target];
        if($charged-$returned!==$paid||$paid<0||$paid>$total)
            throw SifException::conflict('UC004 USOC student quota receipts do not reconcile');
        return ['total'=>GroupedUc004Coverage::money($total),'paid_cents'=>$paid,
            // A reduced quota cannot authorize a fresh entity F1 for the
            // original contract. Keep existing entity authorization separate.
            'unchanged'=>$a['state']['balances'][$target]['total']===$total,
            'status'=>(new PaymentStatusCalculator())->calculate(GroupedUc004Coverage::money($total),
                GroupedUc004Coverage::money($charged),GroupedUc004Coverage::money($returned))];
    }
}
