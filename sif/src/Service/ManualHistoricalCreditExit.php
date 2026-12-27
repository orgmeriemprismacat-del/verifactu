<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/** Read-only interoperability with native UC006/UC028 credit backing.
 * Supports an already created, wholly backed credit with exact terminal
 * external compensation applications. Never spends or reopens the credit. */
final class ManualHistoricalCreditExit
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Historical monetary credit requires its specialist owner');}

    public static function observe(PDO $db,array $exits,array $roots,array $ids,array $incoming=[],bool $externalContext=false,?string $recoverCompensation=null):array
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('Historical credit observation unavailable');
        try{
            $result=[];$groups=[];$payments=[];$originalInvoices=[];$ids=array_map('intval',$ids);
            $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
            foreach($roots as $r){$payments[$r['UUID_PAYMENT']]=true;if(in_array((int)$r['ID_INSC_DESTI'],$ids,true))$originalInvoices[$r['UUID_FACTURA']]=true;}
            foreach($exits as $u=>$m){
                self::need(Links::uuid($m['UUID_CREDIT']??null));
                $groups[$m['UUID_CREDIT']][$u]=$m;
            }
            foreach($incoming as $u=>$m){
                self::need(Links::uuid($m['UUID_CREDIT']??null)&&$m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION');
                $groups[$m['UUID_CREDIT']]??=[];
            }
            self::need(count($groups)<=64);
            foreach($groups as $creditId=>$group){
                $rows=$q('SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$creditId]);
                self::need(count($rows)===1);
                $c=$rows[0];
                // Economic evidence only. This does not resolve or grant
                // holder authority; the native signed refund owner still does.
                self::need(Links::uuid($c['UUID_FACTURA_ORIGEN']??null));
                $holder=$c['HOLDER_ID']??null;
                if($holder===null||$holder==='')$holder=$c['HOLDER_NIF_CIF']??null;
                if(!$externalContext&&$group!==[]&&$incoming===[]&&($c['HOLDER_TYPE']??null)!=='BILLING_PARTY'
                    &&is_string($c['HOLDER_TYPE']??null)&&$c['HOLDER_TYPE']!==''&&is_scalar($holder)&&(string)$holder!=='')
                    (new RefundRegistrationMonetaryLineage($db,[
                        'owner_type'=>$c['HOLDER_TYPE'],'owner_ref'=>(string)$holder,'origin_payment_uuids'=>array_keys($payments)
                    ]))->verifyCredit($c,true);
                // Preserve the typed-owner check AND the full native
                // historical observation, including all ancestors.
                $proof=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$c,$recoverCompensation);
                $native=$proof['credits'][$creditId]??null;
                self::need(is_array($native)&&$native['credit']===$c);
                $cash=$proof['historical_redemptions'][$creditId]??[];$redeemed=0;
                self::need(count($cash)===count($native['refunds']));
                foreach($cash as $debit)$redeemed+=Money::cents($debit['record']['amount']);
                $backing=[];
                foreach($native['backing'] as $m)$backing[$m['UUID_MOVEMENT']]=$m;
                ksort($backing);ksort($group);
                if($group!==[])self::need($backing===$group);
                $applications=[];$gross=0;$external=[];$expectedIncoming=[];
                foreach($native['applications'] as $p){
                    $pay=$p['UUID_PAYMENT'];$n=Money::cents($p['IMPORT']);
                    self::need(Links::uuid($pay)&&!isset($applications[$pay])&&$n>0
                        &&$p['TIPUS_MOVIMENT']==='COMPENSATION'&&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='COMPENSACIO'
                        &&CreditCompensationReceiptIdentity::matches($p,$creditId));
                    $allocations=$q('SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$pay]);
                    $moves=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$pay]);
                    if($recoverCompensation!==null)
                        $allocations=HistoricalCompensationFiscalAttribution::allocationRecovery($db,$p,$moves,$allocations,$recoverCompensation)['rows'];
                    self::need($allocations!==[]&&$moves!==[]&&count($moves)<=64&&count($allocations)<=64);
                    if(HistoricalCompensationFiscalAttribution::needsProjection($moves))
                        $moves=HistoricalCompensationFiscalAttribution::read($db,$p,$moves,$allocations)['movements'];
                    $byInvoice=[];$allocated=[];
                    foreach($moves as $m){
                        $u=$m['UUID_MOVEMENT'];$f=$m['UUID_FACTURA'];$amount=Money::cents($m['IMPORT']);
                        self::need(Links::uuid($u)&&Links::uuid($f)&&$amount>0
                            &&$m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'&&$m['UUID_CREDIT']===$creditId
                            &&$m['UUID_PAYMENT']===$pay&&$m['CURRENCY']==='EUR'&&$m['ID_INSC_ORIGEN']===null
                            &&(int)$m['ID_INSC_DESTI']>0
                            &&(int)$m['ID_FACTURA_LINIA']>0&&$m['REVERSES_UUID_MOVEMENT']===null
                            &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null);
                        foreach($backing as $b)self::need((int)$m['ID']>(int)$b['ID']);
                        $line=$q('SELECT ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$m['ID_FACTURA_LINIA']]);
                        self::need(count($line)===1&&$line[0]['UUID_FACTURA']===$f&&$line[0]['SOURCE_TYPE']==='INSCRIPCIO'
                            &&(string)$line[0]['SOURCE_ID']===(string)$m['ID_INSC_DESTI']);
                        self::need($q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])===[]
                            &&$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])===[]);
                        if(in_array((int)$m['ID_INSC_DESTI'],$ids,true)){
                            self::need(($incoming[$u]??null)===$m);
                            $expectedIncoming[$u]=$m;
                        }else{
                            self::need(!isset($originalInvoices[$f]));
                            $h=self::externalHistory($db,$m,$recoverCompensation);if($h['edges']!==[])$external[$u]=$h;
                        }
                        $byInvoice[$f]=($byInvoice[$f]??0)+$amount;
                    }
                    foreach($allocations as $a){
                        $f=$a['UUID_FACTURA'];$amount=Money::cents($a['IMPORT_ASSIGNAT']);
                        self::need($a['TIPUS_ASSIGNACIO']==='CREDIT_COMPENSATION'&&$amount>0&&isset($byInvoice[$f]));
                        $allocated[$f]=($allocated[$f]??0)+$amount;
                    }
                    ksort($allocated);ksort($byInvoice);
                    self::need($allocated===$byInvoice&&array_sum($allocated)===$n);
                    $gross+=$n;$applications[$pay]=['payment'=>$p,'allocations'=>$allocations,'movements'=>$moves];
                }
                $original=Money::cents($c['IMPORT_ORIGINAL']);$remaining=Money::cents($c['IMPORT_DISPONIBLE']);
                self::assertBalance($original,$remaining,$gross,$c['ESTAT'],$redeemed);
                // Detect orphan/hidden credit-linked movements independent of
                // the native payment application's provider reference.
                $all=$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_CREDIT=? ORDER BY UUID_MOVEMENT FOR UPDATE',[$creditId]);
                $expected=array_keys($backing);
                foreach($applications as $app)foreach($app['movements'] as $m)$expected[]=$m['UUID_MOVEMENT'];
                sort($expected,SORT_STRING);self::need($expected===array_column($all,'UUID_MOVEMENT'));
                foreach($incoming as $u=>$m)if($m['UUID_CREDIT']===$creditId)self::need(isset($expectedIncoming[$u]));
                ksort($applications);ksort($external);
                $result[$creditId]=['credit'=>$c,'backing'=>$backing,'applications'=>$applications,'native_lineage'=>$proof];
                if($external!==[])$result[$creditId]['external_history']=$external;
                if($cash!==[])$result[$creditId]['redemptions']=$cash;
            }
            ksort($result);return $result;
        }finally{if($own&&$db->inTransaction()&&!$db->rollBack())throw SifException::unavailable('Historical credit observation not closed');}
    }

    /** Follow existing descendants of an application beyond this IDPAG.
     * Each consumer is independently validated by its native economic owner.
     * No consumer is imported as a new root of the current purchase. */
    private static function externalHistory(PDO $db,array $root,?string $recoverCompensation=null):array
    {
        $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
        $queue=[$root];$seen=[];$edges=[];$proofs=[];
        while($queue!==[]){
            $source=array_shift($queue);$u=$source['UUID_MOVEMENT'];
            if(isset($seen[$u]))continue;
            self::need(count($seen)<500);$seen[$u]=$source;
            $cons=$q("SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? ORDER BY ID LIMIT 501 FOR UPDATE",[$u]);
            $total=0;$consumers=[];
            foreach($cons as $e){
                $n=Money::cents($e['IMPORT']);
                self::need($e['RELATION_TYPE']==='CONSUMES'&&$n>0&&!isset($consumers[$e['UUID_MOVEMENT']])
                    &&($e['SOURCE_FISCAL_LINE_ID']??null)===null);
                $consumers[$e['UUID_MOVEMENT']]=true;$total+=$n;
                self::need($total<=Money::cents($source['IMPORT']));
                $rows=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$e['UUID_MOVEMENT']]);
                self::need(count($rows)===1);
                $m=$rows[0];$v=$m['UUID_MOVEMENT'];
                self::need((int)$m['ID']>(int)$source['ID']&&(int)$m['ID_INSC_ORIGEN']===(int)$source['ID_INSC_DESTI']
                    &&$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$v])===[]);
                if($m['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'){
                    $proofs[$v]=RefundRegistrationMonetaryLineage::inspectHistoricalAllocation($db,$m,$recoverCompensation);
                    $queue[]=$m;
                }elseif($m['MOVEMENT_TYPE']==='REFUND_EXIT'){
                    self::need(RefundRegistrationMonetaryLineage::assertCompletedRefund($db,$v));
                    $proofs[$v]=$m;
                }elseif($m['MOVEMENT_TYPE']==='CREDIT_CREATE'){
                    $creditRows=$q('SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$m['UUID_CREDIT']]);
                    self::need(count($creditRows)===1);
                    $proof=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$creditRows[0],$recoverCompensation);
                    $native=$proof['credits'][$m['UUID_CREDIT']]??null;
                    self::need(is_array($native)&&in_array($m,$native['backing'],true));
                    $proofs[$v]=$proof;
                    // All child applications must occur after all its native
                    // backing movements; native inspection reconciles them.
                    foreach($proof['historical_applications'][$m['UUID_CREDIT']]??[] as $app)
                        foreach($app['movements'] as $child){
                            self::need((int)$child['ID']>(int)$m['ID']);
                            $queue[]=$child;self::need(count($queue)+count($seen)<=1000);
                        }
                }else throw SifException::conflict('External credit application successor requires its specialist owner');
                $edges[(string)$e['ID']]=$e;
                self::need(count($edges)<=2000);
            }
        }
        ksort($seen);ksort($proofs);ksort($edges,SORT_NUMERIC);
        return ['movements'=>$seen,'edges'=>array_values($edges),'native_proofs'=>$proofs];
    }

    /** Original invoice context is admissible only when every credit and
     * every non-receipt movement is in the already verified native graph.
     * This does not open a new credit, assign it to another invoice, or
     * establish a right to spend a remaining balance. */
    public static function assertInvoiceContext(string $invoice,array $credits,array $movements,?array $graph,array $rectifications=[]):void
    {
        $proof=$graph['credit_proof']??[];$exits=$graph['credit_exits']??[];$expected=[];$actual=[];
        foreach($proof as $uuid=>$entry){
            if(($entry['credit']['UUID_FACTURA_ORIGEN']??null)===$invoice){
                $correction=$entry['credit']['UUID_FACTURA_RECTIFICATIVA']??null;
                self::need($correction===null||in_array($correction,$rectifications,true));
                $expected[$uuid]=$entry['credit'];
            }
        }
        foreach($credits as $c){
            $uuid=$c['UUID_CREDIT']??null;
            self::need(Links::uuid($uuid)&&isset($expected[$uuid])&&!isset($actual[$uuid])&&$expected[$uuid]===$c);
            $actual[$uuid]=$c;
        }
        ksort($expected);ksort($actual);self::need($actual===$expected);
        $seen=[];
        foreach($movements as $m){
            $u=$m['UUID_MOVEMENT']??null;$c=$m['UUID_CREDIT']??null;
            self::need(Links::uuid($u)&&!isset($seen[$u])&&isset($actual[$c],$exits[$u])
                &&($m['MOVEMENT_TYPE']??null)==='CREDIT_CREATE'&&($m['UUID_FACTURA']??null)===$invoice
                &&($m['UUID_PAYMENT']??null)===null&&$exits[$u]['UUID_CREDIT']===$c);
            self::assertExit($u,$exits[$u],$proof[$c]);
            $seen[$u]=true;
        }
        foreach($actual as $uuid=>$credit)foreach($proof[$uuid]['backing'] as $u=>$m)
            self::need(isset($seen[$u]));
    }

    public static function assertBalance(int $original,int $remaining,int $applied,string $status,int $redeemed=0):void
    {
        // Expirations and write-offs remain distinct; cash redemptions
        // count only after the native UC028 completed-case verifier.
        self::need($original>0&&$remaining>=0&&$applied>=0&&$applied<=$original&&$redeemed>=0&&$redeemed<=$original-$applied
            &&$remaining===$original-$applied-$redeemed&&$status===($remaining>0?'ACTIVE':'USED'));
    }

    public static function assertExit(string $u,array $m,array $evidence):void
    {
        $c=$evidence['credit']??[];
        self::need(Links::uuid($u)&&$m['UUID_MOVEMENT']===$u&&$m['MOVEMENT_TYPE']==='CREDIT_CREATE'
            &&Links::uuid($m['UUID_CREDIT'])&&($c['UUID_CREDIT']??null)===$m['UUID_CREDIT']
            &&Links::uuid($m['UUID_FACTURA'])&&($c['UUID_FACTURA_ORIGEN']??null)===$m['UUID_FACTURA']
            &&($evidence['backing'][$u]??null)===$m&&$m['UUID_PAYMENT']===null
            &&$m['ID_FACTURA_LINIA']===null&&$m['ID_INSC_DESTI']===null&&(int)$m['ID_INSC_ORIGEN']>0
            &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null
            &&$m['REVERSES_UUID_MOVEMENT']===null&&$m['CURRENCY']==='EUR'&&(int)$m['ID']>0&&Money::cents($m['IMPORT'])>0);
    }
}

