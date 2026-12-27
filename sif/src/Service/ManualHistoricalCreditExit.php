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

    public static function observe(PDO $db,array $exits,array $roots,array $ids):array
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('Historical credit observation unavailable');
        try{
            $result=[];$groups=[];$payments=[];$originalInvoices=[];$ids=array_map('intval',$ids);
            $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
            foreach($roots as $r){$payments[$r['UUID_PAYMENT']]=true;$originalInvoices[$r['UUID_FACTURA']]=true;}
            foreach($exits as $u=>$m){
                self::need(Links::uuid($m['UUID_CREDIT']??null));
                $groups[$m['UUID_CREDIT']][$u]=$m;
            }
            self::need(count($groups)<=64);
            foreach($groups as $creditId=>$group){
                $rows=$q('SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$creditId]);
                self::need(count($rows)===1);
                $c=$rows[0];$holder=$c['HOLDER_ID']??null;
                if($holder===null||$holder==='')$holder=$c['HOLDER_NIF_CIF']??null;
                // Legacy billing-party credits require the signed native
                // cancellation/course change ownership binding. No inference.
                self::need(is_string($c['HOLDER_TYPE']??null)&&$c['HOLDER_TYPE']!==''&&$c['HOLDER_TYPE']!=='BILLING_PARTY'
                    &&is_scalar($holder)&&(string)$holder!==''&&Links::uuid($c['UUID_FACTURA_ORIGEN']??null));
                $proof=(new RefundRegistrationMonetaryLineage($db,[
                    'owner_type'=>$c['HOLDER_TYPE'],'owner_ref'=>(string)$holder,'origin_payment_uuids'=>array_keys($payments)
                ]))->verifyCredit($c,true);
                $native=$proof['credits'][$creditId]??null;
                self::need(is_array($native)&&$native['credit']===$c&&$native['refunds']===[]);
                $backing=[];
                foreach($native['backing'] as $m)$backing[$m['UUID_MOVEMENT']]=$m;
                ksort($backing);ksort($group);self::need($backing===$group);
                $applications=[];$gross=0;
                foreach($native['applications'] as $p){
                    $pay=$p['UUID_PAYMENT'];$n=Money::cents($p['IMPORT']);
                    self::need(Links::uuid($pay)&&!isset($applications[$pay])&&$n>0
                        &&$p['TIPUS_MOVIMENT']==='COMPENSATION'&&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='COMPENSACIO'
                        &&CreditCompensationReceiptIdentity::matches($p,$creditId));
                    $allocations=$q('SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$pay]);
                    $moves=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$pay]);
                    self::need($allocations!==[]&&$moves!==[]&&count($moves)<=64&&count($allocations)<=64);
                    $byInvoice=[];$allocated=[];
                    foreach($moves as $m){
                        $u=$m['UUID_MOVEMENT'];$f=$m['UUID_FACTURA'];$amount=Money::cents($m['IMPORT']);
                        self::need(Links::uuid($u)&&Links::uuid($f)&&!isset($originalInvoices[$f])&&$amount>0
                            &&$m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'&&$m['UUID_CREDIT']===$creditId
                            &&$m['UUID_PAYMENT']===$pay&&$m['CURRENCY']==='EUR'&&$m['ID_INSC_ORIGEN']===null
                            &&(int)$m['ID_INSC_DESTI']>0&&!in_array((int)$m['ID_INSC_DESTI'],$ids,true)
                            &&(int)$m['ID_FACTURA_LINIA']>0&&$m['REVERSES_UUID_MOVEMENT']===null
                            &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null);
                        foreach($backing as $b)self::need((int)$m['ID']>(int)$b['ID']);
                        $line=$q('SELECT ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$m['ID_FACTURA_LINIA']]);
                        self::need(count($line)===1&&$line[0]['UUID_FACTURA']===$f&&$line[0]['SOURCE_TYPE']==='INSCRIPCIO'
                            &&(string)$line[0]['SOURCE_ID']===(string)$m['ID_INSC_DESTI']);
                        self::need($q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])===[]
                            &&$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? OR UUID_SOURCE_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u,$u])===[]);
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
                self::assertBalance($original,$remaining,$gross,$c['ESTAT']);
                // Detect orphan/hidden credit-linked movements independent of
                // the native payment application's provider reference.
                $all=$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_CREDIT=? ORDER BY UUID_MOVEMENT FOR UPDATE',[$creditId]);
                $expected=array_keys($backing);
                foreach($applications as $app)foreach($app['movements'] as $m)$expected[]=$m['UUID_MOVEMENT'];
                sort($expected,SORT_STRING);self::need($expected===array_column($all,'UUID_MOVEMENT'));
                ksort($applications);$result[$creditId]=['credit'=>$c,'backing'=>$backing,'applications'=>$applications,'native_lineage'=>$proof];
            }
            ksort($result);return $result;
        }finally{if($own&&$db->inTransaction()&&!$db->rollBack())throw SifException::unavailable('Historical credit observation not closed');}
    }

    /** Original invoice context is admissible only when every credit and
     * every non-receipt movement is in the already verified native graph.
     * This does not open a new credit, assign it to another invoice, or
     * establish a right to spend a remaining balance. */
    public static function assertInvoiceContext(string $invoice,array $credits,array $movements,?array $graph):void
    {
        $proof=$graph['credit_proof']??[];$exits=$graph['credit_exits']??[];$expected=[];$actual=[];
        foreach($proof as $uuid=>$entry){
            if(($entry['credit']['UUID_FACTURA_ORIGEN']??null)===$invoice){
                self::need(($entry['credit']['UUID_FACTURA_RECTIFICATIVA']??null)===null);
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

    public static function assertBalance(int $original,int $remaining,int $applied,string $status):void
    {
        // Expirations, write-offs and cash redemption have distinct owners.
        self::need($original>0&&$remaining>=0&&$applied>=0&&$applied<=$original
            &&$remaining===$original-$applied&&$status===($remaining>0?'ACTIVE':'USED'));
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

