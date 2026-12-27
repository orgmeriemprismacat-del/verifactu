<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;

/** Narrow, already-settled direct UC028 return history on the same F1.
 * This owner never restores a consumed lot or creates a new refund. */
final class RedsysCustodyReturnedPriorGraph
{
    private function __construct(private PDO $db,private string $invoice,private int $enrollment,
        private string $digest,private array $returns) {}

    public function digest():string {return $this->digest;}
    public function returnsFor(PDO $db,string $invoice,int $enrollment):array
    {
        self::need($db===$this->db&&$db->inTransaction()&&$invoice===$this->invoice&&$enrollment===$this->enrollment);
        return $this->returns;
    }

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044 consumed custody history requires reconciliation');}

    public static function net(array $roots,array $exits,array $edges):int
    {
        self::need($roots!==[]&&$exits!==[]&&count($roots)+count($exits)<=256&&count($edges)<=1024);
        $spent=[];$covered=[];$seen=[];
        foreach($edges as $edge){
            $r=$edge['root']??null;$e=$edge['exit']??null;$n=$edge['cents']??null;
            self::need(is_string($r)&&is_string($e)&&isset($roots[$r],$exits[$e])&&is_int($n)&&$n>0&&!isset($seen[$r][$e]));
            $seen[$r][$e]=true;
            $spent[$r]=($spent[$r]??0)+$n;$covered[$e]=($covered[$e]??0)+$n;
            self::need($spent[$r]<=$roots[$r]&&$covered[$e]<=$exits[$e]);
        }
        foreach($exits as $e=>$n)self::need(is_int($n)&&$n>0&&($covered[$e]??0)===$n);
        foreach($roots as $n)self::need(is_int($n)&&$n>0&&$n<=999999999999);
        $net=array_sum($roots)-array_sum($exits);
        self::need($net>=0&&$net<=999999999999);
        return $net;
    }

    /** Caller holds the same FLOW/WEB baseline and excludes the new custody root.
     * Raw native roots only; historical synthetic splits, credits, reversals
     * and transfers require their own owner. */
    public static function read(PDO $db,array $scope,?string $newRoot):self
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development');
        $moves=RefundRegistrationSql::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,
            ID_INSC_ORIGEN,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT,CURRENCY,UUID_CREDIT,REVERSES_UUID_MOVEMENT,
            SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA FROM enrollment_fund_movement
            WHERE (UUID_FACTURA=? OR ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?) AND UUID_MOVEMENT<>?
            ORDER BY UUID_MOVEMENT LIMIT 257 FOR UPDATE",[$scope['invoice_uuid'],$scope['id'],$scope['id'],$newRoot??'']);
        self::need(count($moves)<=256);
        $invoice=$scope['invoice_uuid'];$id=$scope['id'];$line=$scope['line_id'];$idpag=$scope['idpag'];
        $roots=[];$exits=[];$entries=[];$payments=[];$returns=[];$edges=[];
        foreach($moves as $m){
            $lot=$m['UUID_MOVEMENT'];$pay=$m['UUID_PAYMENT'];$n=DecimalAmount::cents($m['IMPORT']);
            self::need(CourseReceiptOwnershipJournal::uuid($lot)&&CourseReceiptOwnershipJournal::uuid($pay)&&$n>0
                &&$pay!==$scope['payment_uuid']&&!isset($entries[$lot])&&!isset($payments[$pay])
                &&$m['UUID_FACTURA']===$invoice&&$m['CURRENCY']==='EUR'&&$m['UUID_CREDIT']===null
                &&$m['REVERSES_UUID_MOVEMENT']===null&&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null);
            self::need(RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$lot])===[]);
            $charge=$m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION';
            if($charge){
                self::need((int)$m['ID_FACTURA_LINIA']===$line&&(int)$m['ID_INSC_DESTI']===$id&&$m['ID_INSC_ORIGEN']===null);
                $roots[$lot]=$n;
                $coverage=(new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$pay);
                self::need($coverage['invoice_count']===1&&$coverage['lot_count']===1);
            }else{
                self::need($m['MOVEMENT_TYPE']==='REFUND_EXIT'&&$m['ID_FACTURA_LINIA']===null
                    &&(int)$m['ID_INSC_ORIGEN']===$id&&$m['ID_INSC_DESTI']===null
                    &&RefundRegistrationMonetaryLineage::assertCompletedRefund($db,$lot));
                $exits[$lot]=$n;$returns[$pay]=$n;
            }
            $p=RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT,IDPAG,TIPUS_MOVIMENT,ESTAT,IMPORT,PAYLOAD_HASH FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
            self::need(count($p)===1&&$p[0]['ESTAT']==='CONFIRMED'&&$p[0]['TIPUS_MOVIMENT']===($charge?'CHARGE':'REFUND')
                &&($charge?(int)$p[0]['IDPAG']===$idpag:($p[0]['IDPAG']===null||(int)$p[0]['IDPAG']===$idpag))
                &&DecimalAmount::cents($p[0]['IMPORT'])===$n);
            $a=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$pay]);
            self::need(count($a)===1&&$a[0]['UUID_FACTURA']===$invoice&&DecimalAmount::cents($a[0]['IMPORT_ASSIGNAT'])===$n
                &&in_array($a[0]['TIPUS_ASSIGNACIO'],$charge?['INVOICE_PAYMENT','INSTALLMENT_PAYMENT']:['INVOICE_REFUND'],true));
            self::need(RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$pay])===[['UUID_MOVEMENT'=>$lot]]);
            $entries[$lot]=['movement'=>$m,'payment'=>$p[0],'allocation'=>$a[0]];$payments[$pay]=true;
        }
        // Every edge touching any root/exit must belong to this verified graph.
        $byEdge=[];
        foreach($entries as $lot=>$entry){
            foreach(RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,IMPORT,ORDRE FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? OR UUID_SOURCE_MOVEMENT=? ORDER BY UUID_MOVEMENT,ORDRE LIMIT 1025 FOR UPDATE',[$lot,$lot]) as $edge){
                self::need($edge['RELATION_TYPE']==='CONSUMES'&&isset($roots[$edge['UUID_SOURCE_MOVEMENT']],$exits[$edge['UUID_MOVEMENT']]));
                $k=$edge['UUID_MOVEMENT'].'|'.$edge['UUID_SOURCE_MOVEMENT'].'|'.$edge['ORDRE'];
                if(isset($byEdge[$k]))self::need($byEdge[$k]===$edge);
                else $byEdge[$k]=$edge;
                self::need(count($byEdge)<=1024);
            }
        }
        ksort($byEdge,SORT_STRING);
        foreach($byEdge as $e)$edges[]=['root'=>$e['UUID_SOURCE_MOVEMENT'],'exit'=>$e['UUID_MOVEMENT'],'cents'=>DecimalAmount::cents($e['IMPORT'])];
        self::need(self::net($roots,$exits,$edges)===RedsysCustodyEnrollmentAssignment::paidBefore($scope));
        $allocs=RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? AND UUID_PAYMENT<>? ORDER BY UUID_PAYMENT LIMIT 257 FOR UPDATE',[$invoice,$scope['payment_uuid']]);
        $receipts=RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? AND UUID_PAYMENT<>? ORDER BY UUID_PAYMENT LIMIT 257 FOR UPDATE',[$idpag,$scope['payment_uuid']]);
        ksort($payments,SORT_STRING);ksort($entries,SORT_STRING);ksort($returns,SORT_STRING);
        self::need(array_keys($payments)===array_column($allocs,'UUID_PAYMENT')&&count($receipts)<=256);
        foreach($receipts as $r)self::need(isset($payments[$r['UUID_PAYMENT']]));
        foreach($entries as $e)if($e['payment']['TIPUS_MOVIMENT']==='CHARGE')self::need(in_array($e['payment']['UUID_PAYMENT'],array_column($receipts,'UUID_PAYMENT'),true));
        return new self($db,$invoice,$id,hash('sha256',json_encode(['schema'=>'FAC044_PRIOR_RETURN_GRAPH_V1','entries'=>$entries,'edges'=>$byEdge],JSON_THROW_ON_ERROR)),$returns);
    }
}
