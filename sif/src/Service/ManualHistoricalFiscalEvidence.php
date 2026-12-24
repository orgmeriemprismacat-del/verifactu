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
        $route=ManualHistoricalReceiptFamily::route($uuid,$ev['family'],$ev['lines']);
        $plan=$route['uncovered'];
        if($plan===[])throw SifException::conflict('No uncovered original funds; assign existing invoice');
        if($route['requires_split']||$route['requires_enlargement'])
            throw SifException::conflict('Original historical lot requires fiscal slice reconciliation');
        if(!$route['prior_complete'])throw SifException::conflict('Existing invoice remains pending after original receipt routing');
        foreach($ev['family']['linked'] as $receipt=>$invoices)foreach($invoices as $f=>$linked)
            if($receipt!==$uuid&&($ev['family']['allocated'][$receipt][$f]??null)!==$linked['cents'])
                throw SifException::conflict('Reconcile linked original sibling lots before issuing new coverage');
        $new=0;$members=[];
        foreach($plan as $lot){
            if(isset($members[$lot['id_insc']]))throw SifException::conflict('Multiple immutable lots for same fiscal product require specialist review');
            $members[$lot['id_insc']]=true;$new+=ManualLinkedSettlementPolicy::cents($lot['amount']);
        }
        $prior=$ev['family']['fiscal_total'];
        if($new+ManualLinkedSettlementPolicy::cents($prior)>ManualLinkedSettlementPolicy::cents($scope['net']))
            throw SifException::conflict('Historical uncovered original funds exceed remaining fiscal purchase');
        if($scope['kind']==='CURS'&&(ManualLinkedSettlementPolicy::money($new)!==$ev['payment']['IMPORT']||$route['collection_before']!==$prior))
            throw SifException::conflict('Historical mixed course requires specialist review');
        return $ev+['plan'=>$plan,'new_amount'=>ManualLinkedSettlementPolicy::money($new),'fiscal_before'=>$prior,
            'existing_allocations'=>$ev['allocations'][$uuid]??[],'route'=>$route];
    }
}
