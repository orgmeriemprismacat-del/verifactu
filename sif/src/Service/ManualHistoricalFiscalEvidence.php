<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Only the uncovered original funds of a reconciled receipt family.
 * Never infer identity from a legacy total or authorize invoiced funds twice. */
final class ManualHistoricalFiscalEvidence
{
    public static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Historical fiscal evidence unavailable');
        $r=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($r)>$limit)throw SifException::conflict('Historical evidence limit exceeded');
        return $r;
    }

    public static function observe(PDO $db,PDO $web,int $anchor,array $collection,?array $lockedIds=null):array
    {
        $ev=ManualHistoricalReceiptFamily::read($db,$web,$anchor,$collection,$lockedIds);
        $scope=$ev['scope'];$uuid=$ev['payment']['UUID_PAYMENT'];
        $plan=$ev['family']['unlinked'][$uuid]??[];
        if($plan===[])throw SifException::conflict('No unlinked original funds for fiscal issue');
        // An existing pending F1 must be collected first. Never issue the
        // same commercial slice again, even if its receipt is not allocated.
        foreach($ev['family']['coverage'] as $c)if($c['allocated_before']!==$c['covered_amount'])
            throw SifException::conflict('Collect existing fiscal invoice before issuing another');
        foreach($ev['family']['linked'] as $receipt=>$invoices)foreach($invoices as $f=>$linked)
            if(($ev['family']['allocated'][$receipt][$f]??null)!==$linked['cents'])
                throw SifException::conflict('Reconcile linked original lots before issuing new coverage');
        $new=0;$members=[];
        foreach($plan as $lot){
            if(isset($members[$lot['id_insc']]))throw SifException::conflict('Multiple immutable lots for same fiscal product require specialist review');
            $members[$lot['id_insc']]=true;$new+=ManualLinkedSettlementPolicy::cents($lot['amount']);
        }
        $prior=$ev['family']['fiscal_total'];
        if($new+ManualLinkedSettlementPolicy::cents($prior)>ManualLinkedSettlementPolicy::cents($scope['net']))
            throw SifException::conflict('Historical uncovered original funds exceed remaining fiscal purchase');
        if($scope['kind']==='CURS'&&(ManualLinkedSettlementPolicy::money($new)!==$ev['payment']['IMPORT']))
            throw SifException::conflict('Historical mixed course requires specialist review');
        return $ev+['plan'=>$plan,'new_amount'=>ManualLinkedSettlementPolicy::money($new),'fiscal_before'=>$prior,
            'existing_allocations'=>$ev['allocations'][$uuid]??[]];
    }
}
