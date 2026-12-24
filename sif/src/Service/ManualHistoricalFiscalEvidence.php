<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;

/** First uncovered receipt only. Never infer identity from a legacy total
 * or authorize already invoiced funds. Other receipts/operations need the
 * extended historical family route, not a speculative fresh F1. */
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
        $collection=ManualLinkedSettlementPolicy::request($collection);
        if($collection['mode']!=='EXISTING'||$db->inTransaction()!==($lockedIds!==null))
            throw SifException::conflict('Historical fiscal evidence requires existing receipt');
        $reader=new ManualLinkedSettlementReader();
        $obs=$lockedIds===null?$reader->read($web,$db,$anchor,$collection,true):
            ($lockedIds===[$anchor]?$reader->readLockedCourse($web,$db,$anchor,$collection):$reader->readLockedShared($web,$db,$anchor,$collection,$lockedIds));
        $scope=$obs['scope'];$r=$obs['plan']['receipt']??null;
        if(!is_array($r)||$r['attribution_state']!=='UNLINKED_ORIGINAL_LOTS'||$r['assigned']!=='0.00'
            ||$r['unlinked_lots_amount']!==$r['total']||$scope['paid']!==$r['total']
            ||($obs['related_invoice_ids']??null)!==[])
            throw SifException::conflict('Historical fiscal issuance requires one fully unlinked original receipt without prior invoice');
        $suffix=$lockedIds===null?'':' FOR UPDATE';$idpag=$scope['idpag'];$ids=$scope['member_ids'];
        $payments=self::rows($db,'SELECT * FROM payment_transaction WHERE IDPAG=? LIMIT 2'.$suffix,[$idpag],1);
        $payment=$payments[0]??null;
        if(!$payment||!Links::uuid($payment['UUID_PAYMENT']??null)
            ||$payment['ESTAT']!=='CONFIRMED'||$payment['TIPUS_MOVIMENT']!=='CHARGE'
            ||!in_array($payment['METODE'],['TRANSFERENCIA','REDSYS'],true)
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)$payment['PAYLOAD_HASH'])
            ||$payment['IMPORT']!==$r['total']||$payment['METODE']!==$r['method'])
            throw SifException::conflict('Only one original confirmed transfer or card receipt is supported');
        $uuid=$payment['UUID_PAYMENT'];
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $matches=[];foreach(['reference','ds_order','provider_ref'] as $field){
            $found=$repo->findByExternalReceipt($db,[$field=>$collection['reference']],$lockedIds!==null);
            if($found!==null)$matches[$found['UUID_PAYMENT']]=true;
        }
        if($collection['reference']===$uuid)$matches[$uuid]=true;
        if(array_keys($matches)!==[$uuid])throw SifException::conflict('Original historical receipt reference is ambiguous');
        if(self::rows($db,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 1'.$suffix,[$uuid],1)!==[]
            ||self::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE SOURCE_ID=? LIMIT 1'.$suffix,[$uuid],1)!==[])
            throw SifException::conflict('Historical receipt has fiscal or credit lineage');
        // A registered legacy receipt does not authorize retirement of an
        // open PAY attempt, or reinterpretation of an already staged graph.
        if(self::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? LIMIT 1'.$suffix,[$idpag],1)!==[])
            throw SifException::conflict('Historical TPV intent requires specialist reconciliation');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $lots=self::rows($db,"SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? OR ID_INSC_DESTI IN ($marks)
            OR ID_INSC_ORIGEN IN ($marks) ORDER BY UUID_MOVEMENT LIMIT 501".$suffix,[$uuid,...$ids,...$ids]);
        $webRows=self::rows($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA FROM inscripcions
            WHERE IDPAG=? ORDER BY ID LIMIT 501",[$idpag]);
        $paid=[];foreach($webRows as $row){
            if(!in_array(trim((string)$row['FACTURA_RELACIONADA']),['','0'],true))
                throw SifException::conflict('Legacy invoice reference prevents new F1');
            $paid[(int)$row['ID']]=$row['PAID'];
        }
        if(array_keys($paid)!==$ids)throw SifException::conflict('Historical WEB members changed');
        $plan=Links::plan($uuid,$payment['IMPORT'],$lots,$paid);
        foreach($plan as $lot){
            $u=$lot['uuid_movement'];
            if(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1'.$suffix,[$u,$u],1)!==[]
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1'.$suffix,[$u],1)!==[])
                throw SifException::conflict('Historical original lot consumed or reversed');
            if($scope['kind']!=='CURS'&&self::rows($db,'SELECT UUID_MOVEMENT FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT=? AND UUID_PAYMENT=? LIMIT 1'.$suffix,[$u,$uuid],1)===[])
                throw SifException::conflict('Historical shared ownership not proven');
        }
        return ['observation'=>$obs,'scope'=>$scope,'payment'=>$payment,'lots'=>$lots,'plan'=>$plan,'web_rows'=>$webRows];
    }
}
