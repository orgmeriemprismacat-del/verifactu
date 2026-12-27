<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/** Rectified documents may carry real, previously committed funds, but
 * their unused face value is never a capacity for a new historical lot. */
final class ManualHistoricalRectifiedContext
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Rectified historical funds require exact original evidence');}

    private static function timestamp(mixed $value):\DateTimeImmutable
    {
        self::need(is_string($value)&&preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D',$value)===1);
        $time=new \DateTimeImmutable($value);
        self::need($time->format('Y-m-d H:i:s')===substr($value,0,19));
        return $time;
    }

    private static function rows(PDO $db,string $sql,array $args,bool $locked,int $limit=500):array
    {return ManualHistoricalFiscalEvidence::rows($db,$sql.($locked?' FOR UPDATE':''),$args,$limit);}

    /** Positive member lines only, matched to the immutable fiscal document.
     * An R created for a tax-only purpose is not implicitly a payable F1. */
    public static function lines(PDO $db,string $f,array $frozen,bool $locked):array
    {
        $rows=self::rows($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 501',[$f],$locked);
        $fs=$frozen['lines']??[];self::need(count($rows)===count($fs));$out=[];
        foreach($rows as $i=>$r){
            $l=$fs[$i];
            self::need(($l['source_type']??null)===$r['SOURCE_TYPE']
                &&(string)($l['source_id']??'')===(string)$r['SOURCE_ID']
                &&DecimalAmount::cents($l['total'])===DecimalAmount::cents($r['TOTAL']));
            if(DecimalAmount::cents($r['TOTAL'])<=0)continue;
            if(in_array($r['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)){
                $out[(int)$r['ID']]=['uuid_factura'=>$f,'id_insc'=>(int)$r['SOURCE_ID'],'net_cents'=>Money::cents($r['TOTAL'])];
            }else{
                $rels=self::rows($db,"SELECT SOURCE_TYPE,SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? AND ID_FACTURA_LINIA=? AND SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') LIMIT 2",[$f,$r['ID']],$locked,2);
                if(count($rels)!==1)continue;
                $rel=$rels[0];
                $members=array_values(array_filter($frozen['relations']??[],static fn($fr)=>in_array($fr['source_type']??null,['INSCRIPCIO','ENROLLMENT'],true)));
                // For a non-member line, native relation insertion cannot
                // prove which of several candidates it belongs to. Accept
                // the legacy relation only if both sides are unambiguous.
                $positive=array_filter($rows,static fn($row)=>DecimalAmount::cents($row['TOTAL'])>0);
                if(count($positive)===1&&count($members)===1&&($members[0]['source_type']??null)===$rel['SOURCE_TYPE']
                    &&(string)($members[0]['source_id']??'')===(string)$rel['SOURCE_ID'])
                    $out[(int)$r['ID']]=['uuid_factura'=>$f,'id_insc'=>(int)$rel['SOURCE_ID'],'net_cents'=>Money::cents($r['TOTAL'])];
            }
        }
        return $out;
    }

    /** All movements touching a correction must already belong to the
     * verified purchase graph or an exactly allocated independent receipt. */
    public static function observe(PDO $db,string $r,array $document,array $rectified,array $lots,?array $graph,array $ids,bool $locked):array
    {
        $alloc=self::rows($db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY UUID_PAYMENT,ID LIMIT 501',[$r],$locked);
        $moves=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_FACTURA=? OR SOURCE_UUID_FACTURA=? OR DESTINATION_UUID_FACTURA=? ORDER BY UUID_MOVEMENT LIMIT 501',[$r,$r,$r],$locked);
        $roots=[];foreach($lots as $l)if($l['UUID_FACTURA']===$r){
            self::need(!isset($roots[$l['UUID_MOVEMENT']])&&($l['FISCAL_SLICE_ID']??null)===null);
            $roots[$l['UUID_MOVEMENT']]=$l;
        }
        $used=[];$gross=[];$types=[];$seen=[];
        $lineMap=$roots===[]?[]:self::lines($db,$r,$document['frozen'],$locked);
        foreach($moves as $m){
            $u=$m['UUID_MOVEMENT'];$kind=$m['MOVEMENT_TYPE'];
            if(in_array($kind,['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)){
                $l=$roots[$u]??null;$line=$lineMap[(int)$m['ID_FACTURA_LINIA']]??null;
                self::need($l!==null&&$line!==null&&$m['UUID_FACTURA']===$r&&$line['id_insc']===(int)$m['ID_INSC_DESTI']
                    &&in_array($line['id_insc'],$ids,true)&&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null);
                foreach($m as $field=>$value)self::need(array_key_exists($field,$l)&&$l[$field]===$value);
                $p=$m['UUID_PAYMENT'];$n=Money::cents($m['IMPORT']);self::need($n>0);
                $seen[$u]=true;$gross[$p]=($gross[$p]??0)+$n;
                $types[$p]=$kind==='COMPENSATION_ALLOCATION'?'CREDIT_COMPENSATION':'CHARGE';
                $lid=(int)$m['ID_FACTURA_LINIA'];$used[$lid]=($used[$lid]??0)+$n;
                self::need($used[$lid]<=$line['net_cents']);
                continue;
            }
            $proof=match($kind){
                'INTERNAL_TRANSFER'=>$graph['transfers'][$u]??null,
                'CREDIT_CREATE'=>$graph['credit_exits'][$u]??null,
                'REFUND_EXIT'=>$graph['refunds'][$u]['movement']??null,
                'REVERSAL'=>$graph['reversals'][$m['REVERSES_UUID_MOVEMENT']]??null,
                default=>null};
            self::need($proof===$m);
        }
        self::need(count($seen)===count($roots));
        $assigned=[];
        foreach($alloc as $a){
            $p=$a['UUID_PAYMENT'];$n=Money::cents($a['IMPORT_ASSIGNAT']);$type=$a['TIPUS_ASSIGNACIO'];
            if($type==='INVOICE_REFUND')continue; // native refund evidence checked by the family reader
            self::need($n>0&&isset($gross[$p])&&($types[$p]==='CHARGE'
                ?in_array($type,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true):$type==='CREDIT_COMPENSATION'));
            $assigned[$p]=($assigned[$p]??0)+$n;
        }
        ksort($gross);ksort($assigned);self::need($gross===$assigned);
        if($roots===[])return ['invoice'=>null,'lines'=>[],'allocations'=>$alloc];
        $total=DecimalAmount::cents($document['total']);
        // Only positive, member-scoped capacity with an exact frozen cap.
        // Never net unrelated negative corrections into a positive receipt.
        self::need($total>0&&array_sum(array_column($lineMap,'net_cents'))===$total);
        return ['invoice'=>['net_cents'=>$total,'issue_order'=>$document['order'],'context_only'=>true,
            'recipient'=>SharedInstallmentCommercialCoverageRepository::billingIdentity($document['frozen']['billing'])],
            'lines'=>$lineMap,'allocations'=>$alloc];
    }

    /** Restore only absent allocation rows whose direct original fiscal
     * pointer predates every rectification. COMPENSATION is opt-in only
     * from the historical credit graph, never a new application of credit. */
    public static function assertOriginalAllocation(PDO $db,string $f,string $p,int $delta,bool $locked,string $kind='CHARGE'):void
    {
        self::need(($delta>0||($kind==='COMPENSATION'&&$delta===0))&&Links::uuid($f)&&Links::uuid($p)&&in_array($kind,['CHARGE','COMPENSATION'],true));
        $s=new InvoiceDocumentSnapshotRepository();$doc=$s->loadFrozen($db,$f);
        self::need($doc['invoice']['type']==='F1'&&in_array($doc['invoice']['invoice_status'],['ISSUED','RECTIFIED'],true));
        $children=self::rows($db,"SELECT r.UUID_FACTURA_RECTIFICATIVA,a.DATE_CREATED,a.FISCAL_ORDER
            FROM factura_rectificacio r LEFT JOIN factura_registres a
            ON a.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA AND a.TIPUS_REGISTRE='ALTA'
            WHERE r.UUID_FACTURA_RECTIFICADA=? ORDER BY a.FISCAL_ORDER LIMIT 501",[$f],$locked);
        self::need($children!==[]);$first=null;$seen=[];
        foreach($children as $child){
            $r=$child['UUID_FACTURA_RECTIFICATIVA'];
            self::need(Links::uuid($r)&&!isset($seen[$r])&&is_string($child['DATE_CREATED'])&&$child['DATE_CREATED']!==''
                &&(int)$child['FISCAL_ORDER']>$doc['record']['fiscal_order']);
            $seen[$r]=true;$rect=$s->loadFrozen($db,$r);
            self::need($rect['record']['fiscal_order']===(int)$child['FISCAL_ORDER']
                &&$rect['record']['created_at']===$child['DATE_CREATED']&&str_starts_with($rect['invoice']['type'],'R')
                &&in_array($rect['invoice']['invoice_status'],['ISSUED','RECTIFIED'],true));
            $date=$kind==='COMPENSATION'?self::timestamp($child['DATE_CREATED']):new \DateTimeImmutable($child['DATE_CREATED']);
            if($first===null||$date<$first)$first=$date;
        }
        $receipt=null;$issued=null;
        if($kind==='COMPENSATION'){
            $issued=self::timestamp($doc['record']['created_at']);
            self::need($issued<=$first);
            $r=self::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2',[$p],$locked,1);
            self::need(count($r)===1&&$r[0]['TIPUS_MOVIMENT']==='COMPENSATION'&&$r[0]['METODE']==='COMPENSACIO'&&$r[0]['ESTAT']==='CONFIRMED');
            $receipt=$r[0];
        }
        $lines=self::lines($db,$f,$doc['payload'],$locked);$caps=[];$byLine=[];$byPayment=[];
        foreach($lines as $id=>$line){
            $commercial=self::rows($db,'SELECT LINKED_AMOUNT FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=? LIMIT 2',[$id],$locked,1);
            $caps[$id]=$commercial===[]?$line['net_cents']:Money::cents($commercial[0]['LINKED_AMOUNT']);
            self::need($caps[$id]>0&&$caps[$id]<=$line['net_cents']);
        }
        $roots=self::rows($db,"SELECT m.*,p.TIPUS_MOVIMENT AS RECEIPT_KIND,p.ESTAT AS RECEIPT_STATUS,p.PAYLOAD_HASH AS RECEIPT_HASH
            FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.UUID_FACTURA=? AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')
            ORDER BY m.UUID_MOVEMENT LIMIT 501",[$f],$locked);
        if($kind==='COMPENSATION'){
            // Missing raw pointers are not capacity. Only an explicit native
            // consumer created before ANY correction can prove the original
            // fiscal scope. All consumers must agree; the full credit graph
            // and durable binding are checked by the historical terminal.
            $unbound=self::rows($db,"SELECT m.*,p.TIPUS_MOVIMENT AS RECEIPT_KIND,p.ESTAT AS RECEIPT_STATUS,p.PAYLOAD_HASH AS RECEIPT_HASH
                FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
                WHERE m.UUID_PAYMENT=? AND m.UUID_FACTURA IS NULL AND m.ID_FACTURA_LINIA IS NULL
                ORDER BY m.UUID_MOVEMENT LIMIT 101",[$p],$locked,100);
            foreach($unbound as $m){
                $edges=self::rows($db,'SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? ORDER BY ID LIMIT 501',[$m['UUID_MOVEMENT']],$locked);
                $consumers=[];$prior=false;$created=self::timestamp($m['CREATED_AT']??null);
                foreach($edges as $edge){
                    $found=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2',[$edge['UUID_MOVEMENT']],$locked,1);
                    self::need(count($found)===1);
                    $c=$found[0]+['RELATION_TYPE'=>$edge['RELATION_TYPE'],'SOURCE_FISCAL_LINE_ID'=>$edge['SOURCE_FISCAL_LINE_ID']??null,'CONSUMED_AMOUNT'=>$edge['IMPORT']];
                    $consumers[]=$c;
                    if(HistoricalCompensationFiscalAttribution::consumerInvoice($c)===$f){
                        $date=self::timestamp($c['CREATED_AT']??null);
                        self::need($date>=$created);
                        if($date<$first)$prior=true;
                    }
                }
                $scope=HistoricalCompensationFiscalAttribution::consumedScope($m,$consumers);
                if($scope!==$f)continue;
                self::need($prior&&$created>=$issued&&$created<$first);
                $candidate=array_keys(array_filter($lines,static fn($l)=>$l['id_insc']===(int)$m['ID_INSC_DESTI']));
                self::need(count($candidate)===1);
                $roots[]=array_replace($m,['UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$candidate[0]]);
            }
        }
        foreach($roots as $m){
            $id=(int)$m['ID_FACTURA_LINIA'];$n=Money::cents($m['IMPORT']);$key=$m['UUID_PAYMENT'];
            self::need(isset($caps[$id])&&$lines[$id]['id_insc']===(int)$m['ID_INSC_DESTI']
                &&$n>0&&$m['CURRENCY']==='EUR'&&$m['ID_INSC_ORIGEN']===null&&$m['REVERSES_UUID_MOVEMENT']===null
                &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null
                &&$m['RECEIPT_STATUS']==='CONFIRMED'&&preg_match('/^[a-f0-9]{64}$/D',(string)$m['RECEIPT_HASH'])===1
                &&$m['RECEIPT_KIND']===($m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'?'CHARGE':'COMPENSATION'));
            if($key===$p){
                self::need($m['RECEIPT_KIND']===$kind&&is_string($m['CREATED_AT'])&&$m['CREATED_AT']!=='');
                $created=$kind==='COMPENSATION'?self::timestamp($m['CREATED_AT']):new \DateTimeImmutable($m['CREATED_AT']);
                self::need($created<$first&&($kind==='CHARGE'?$m['UUID_CREDIT']===null:
                    ($created>=$issued&&Links::uuid($m['UUID_CREDIT'])
                        &&CreditCompensationReceiptIdentity::matches($receipt,$m['UUID_CREDIT']))));
            }
            $byLine[$id]=($byLine[$id]??0)+$n;$byPayment[$key]=($byPayment[$key]??0)+$n;
            self::need($byLine[$id]<=$caps[$id]);
        }
        self::need(array_sum($byLine)<=Money::cents($doc['payload']['totals']['total']));
        $allocated=self::rows($db,"SELECT a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.TIPUS_MOVIMENT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? ORDER BY a.UUID_PAYMENT,a.ID LIMIT 501",[$f],$locked);
        $assigned=[];
        foreach($allocated as $a){
            if($a['TIPUS_MOVIMENT']==='REFUND')continue;
            $key=$a['UUID_PAYMENT'];$n=Money::cents($a['IMPORT_ASSIGNAT']);
            self::need($n>0&&($a['TIPUS_MOVIMENT']==='CHARGE'?in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                :($a['TIPUS_MOVIMENT']==='COMPENSATION'&&$a['TIPUS_ASSIGNACIO']==='CREDIT_COMPENSATION')));
            $assigned[$key]=($assigned[$key]??0)+$n;
            self::need($assigned[$key]<=($byPayment[$key]??0));
        }
        self::need(($byPayment[$p]??0)-($assigned[$p]??0)===$delta);
    }
}
