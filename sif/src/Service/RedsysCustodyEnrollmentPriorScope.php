<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Domain\UuidGenerator;

/** FAC044 attribution to one frozen existing F1 in a dedicated multi-F1
 * enrollment. Earlier invoices must be fully paid; existing transfers must
 * form an exact native provenance graph. Fiscal balances and available funds
 * are independently conserved across external transfers, completed returns and backed credit exits.
 * No new fiscal allocation on older documents. */
final class RedsysCustodyEnrollmentPriorScope
{
    public const SCHEMA='FAC044_CUSTODY_PRIOR_MULTI_F1_V1';
    public const EXTERNAL_SCHEMA='FAC044_CUSTODY_PRIOR_MULTI_F1_EXTERNAL_V2';

    public static function supported(mixed $schema):bool
    {return in_array($schema,[self::SCHEMA,self::EXTERNAL_SCHEMA],true);}
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044 custody invoice/transfer scope requires reconciliation');}
    private static function rows(PDO $db,string $sql,array $args=[]):array
    {return RefundRegistrationSql::rows($db,$sql,$args);}
    private static function one(PDO $db,string $sql,array $args=[]):array
    {$r=self::rows($db,$sql,$args);self::need(count($r)===1);return $r[0];}

    private static function invoices(PDO $db,int $id):array
    {
        $r=self::rows($db,"SELECT f.UUID_FACTURA FROM factura f WHERE f.TIPUS_FACTURA='F1'
            AND (EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO'
                AND r.SOURCE_ID=? AND (r.RELATION_TYPE='ORIGIN' OR r.RELATION_TYPE IS NULL))
                OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?))
            ORDER BY f.UUID_FACTURA LIMIT 65 FOR UPDATE",[(string)$id,(string)$id]);
        self::need(count($r)>0&&count($r)<=64);
        return array_column($r,'UUID_FACTURA');
    }

    /** Existing V1 remains unchanged. Only select new route for a scope
     * previously blocked by multiple F1 or a native transfer history. */
    public static function needed(PDO $db,array $s):bool
    {
        if(count(self::invoices($db,$s['id']))>1)return true;
        if(self::rows($db,"SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND p.IDPAG IS NULL
            AND EXISTS (SELECT 1 FROM enrollment_fund_movement x WHERE x.UUID_PAYMENT=m.UUID_PAYMENT AND x.ID_INSC_DESTI<>m.ID_INSC_DESTI)
            LIMIT 1 FOR UPDATE",[$s['id']])!==[])return true;
        return self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE MOVEMENT_TYPE IN ('INTERNAL_TRANSFER','CREDIT_CREATE','COMPENSATION_ALLOCATION')
            AND (ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?) LIMIT 1 FOR UPDATE",[$s['id'],$s['id']])!==[];
    }

    public static function assertBalances(array $totals,array $paid,string $target,int $contract,int $baseline,int $receipt,?int $fiscalBalance=null,int $verifiedIngress=0):void
    {
        self::need($contract>0&&$baseline>0&&$receipt>0&&$receipt<=$contract-$baseline
            &&isset($totals[$target])&&array_diff_key($totals,$paid)===[]&&array_diff_key($paid,$totals)===[]);
        $fiscalBalance??=$baseline;
        // Native incoming transfers may raise WEB availability without
        // allocating a payment to this invoice. The two independent caps
        // below remain mandatory; no foreign funds are assigned here.
        self::need($verifiedIngress>=0&&$fiscalBalance>=0&&$fiscalBalance<=$contract
            &&max(0,$baseline-$fiscalBalance)<=$verifiedIngress);
        $sum=0;$settled=0;
        foreach($totals as $id=>$n){
            $p=$paid[$id];
            self::need(is_int($n)&&$n>0&&$n<=$contract-$sum&&is_int($p)&&$p>=0&&$p<=$n
                &&($id===$target?$receipt<=$n-$p:$p===$n));
            $sum+=$n;$settled+=$p;
        }
        self::need($sum===$contract&&$settled===$fiscalBalance);
    }

    /** Read the exact scope under the existing CURS/FLOW/WEB/receipt locks.
     * Exclude the new root only during recovery, after proving its identity
     * and ensuring there is no intervening consumption. */
    public static function read(PDO $db,array $s,?string $newRoot=null,?array $billing=null):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development');
        $id=$s['id'];$idpag=$s['idpag'];$target=$s['invoice_uuid'];$payment=$s['payment_uuid'];
        $baseline=RedsysCustodyEnrollmentAssignment::paidBefore($s);
        $ids=self::invoices($db,$id);
        self::need(in_array($target,$ids,true)&&$baseline>0);
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN']],true);
        self::need(count($claims)===1&&$claims[0]['UUID_FACTURA']===$target);
        $docs=[];$totals=[];$paid=[];$lineMap=[];$holder=null;$snapshotRepo=new InvoiceDocumentSnapshotRepository();
        foreach($ids as $uuid){
            self::need(CourseReceiptOwnershipJournal::uuid($uuid));
            $f=self::one($db,'SELECT UUID_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA,TOTAL,EMESA_ABANS_COBRAMENT,
                BILLING_NOM_RAO,BILLING_NIF_CIF,BILLING_ADRECA,BILLING_CP,BILLING_POBLACIO,BILLING_PROVINCIA,BILLING_PAIS,BILLING_EMAIL
                FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            self::need($f['TIPUS_FACTURA']==='F1'&&$f['TIPUS_SERIE']==='A'&&$f['ESTAT_FACTURA']==='ISSUED'
                &&($uuid!==$target||(int)$f['EMESA_ABANS_COBRAMENT']===1)
                &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$uuid])===[]);
            InvoicePaymentReservationGuard::assertAvailable($db,$uuid);
            $rel=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG,DS_ORDER FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$uuid]);
            self::need($rel['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$rel['SOURCE_ID']===(string)$id
                &&$rel['RELATION_TYPE']==='ORIGIN'&&(string)$rel['IDPAG']===(string)$idpag&&($uuid!==$target||$rel['DS_ORDER']===null));
            $total=DecimalAmount::cents($f['TOTAL']);self::need($total>0&&$total<=$s['contract_cents']);
            $lines=self::rows($db,'SELECT ID,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE FOR UPDATE',[$uuid]);
            $line=RedsysCustodyEnrollmentAssignment::productLine($lines,$id,$total);
            $frozen=$snapshotRepo->loadFrozen($db,$uuid);
            $fr=$frozen['payload']['relations']??null;
            self::need(is_array($fr)&&count($fr)===1&&is_array($fr[0]));
            $fr=array_change_key_case($fr[0],CASE_UPPER);
            self::need(($fr['SOURCE_TYPE']??null)==='INSCRIPCIO'&&(string)($fr['SOURCE_ID']??'')===(string)$id
                &&($fr['RELATION_TYPE']??null)==='ORIGIN'&&(string)($fr['IDPAG']??'')===(string)$idpag
                &&DecimalAmount::cents($frozen['payload']['totals']['total']??'')===$total
                &&CourseReceiptOwnershipJournal::sha($frozen['record']['hash']??null));
            $recipient=[];
            foreach(['BILLING_NOM_RAO'=>'name','BILLING_NIF_CIF'=>'nif','BILLING_ADRECA'=>'address','BILLING_CP'=>'cp',
                'BILLING_POBLACIO'=>'city','BILLING_PROVINCIA'=>'province','BILLING_PAIS'=>'country','BILLING_EMAIL'=>'email'] as $column=>$key){
                $normalize=static fn($v)=>$key==='nif'?strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)$v))):trim((string)$v);
                $recipient[$key]=$normalize($f[$column]);
                if($billing!==null)self::need(is_string($billing[$key]??null)&&$normalize($billing[$key])===$recipient[$key]);
            }
            self::need($recipient['nif']!==''&&($holder===null||$holder===$recipient));$holder=$recipient;
            $docs[$uuid]=['header'=>$f,'hash'=>$frozen['record']['hash'],'line'=>$line,'relation'=>$rel];
            $totals[$uuid]=$total;$paid[$uuid]=0;$lineMap[$uuid]=$line;
        }
        $moves=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE (ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?)
            AND MOVEMENT_TYPE<>\'REVERSAL\' AND UUID_MOVEMENT<>? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$id,$id,$newRoot??'']);
        self::need(count($moves)<=500);
        $roots=[];$groups=[];$hasTransfer=false;$hasReturn=false;$hasCredit=false;$hasCompensation=false;
        foreach($moves as $m){
            if($m['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'){$hasTransfer=true;continue;}
            if($m['MOVEMENT_TYPE']==='REFUND_EXIT'){$hasReturn=true;continue;}
            if($m['MOVEMENT_TYPE']==='CREDIT_CREATE'){$hasCredit=true;continue;}
            $root=$m['UUID_MOVEMENT'];$p=$m['UUID_PAYMENT'];$uuid=$m['UUID_FACTURA'];
            $comp=$m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION';$hasCompensation=$hasCompensation||$comp;
            self::need(($m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'||$comp)&&CourseReceiptOwnershipJournal::uuid($root)
                &&CourseReceiptOwnershipJournal::uuid($p)&&$p!==$payment&&isset($lineMap[$uuid])&&(int)$m['ID_FACTURA_LINIA']===$lineMap[$uuid]
                &&(int)$m['ID_INSC_DESTI']===$id&&$m['ID_INSC_ORIGEN']===null&&($comp?CourseReceiptOwnershipJournal::uuid($m['UUID_CREDIT']):$m['UUID_CREDIT']===null)
                &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null&&$m['REVERSES_UUID_MOVEMENT']===null
                &&$m['CURRENCY']==='EUR'&&!isset($roots[$root]));
            $n=DecimalAmount::cents($m['IMPORT']);self::need($n>0&&$n<=999999999999-array_sum($paid));
            self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$root])===[]);
            self::need(!LateDiscountFamilyReservedLotFence::isReserved($db,$root));
            $roots[$root]=$m;$groups[$p][$root]=$m;$paid[$uuid]+=$n;
        }
        // A transfer affects the enrollment's available balance, not the
        // paid balance of a fiscal document. A fully settled refund
        // affects both. Verify the entire native graph, including descendants
        // outside the IDPAG, BEFORE calculating new fiscal capacity.
        $graph=ManualHistoricalConsumptionGraph::observe($db,$moves,[$id],true)['graph'];
        $refunds=[];$schema=self::SCHEMA;
        if($graph!==null){
            self::need(($hasTransfer||$hasReturn||$hasCredit||$hasCompensation)&&array_keys($graph['roots'])===array_keys($roots));
            ManualHistoricalConsumptionGraph::originalPaid($graph,[$id=>DecimalAmount::format($baseline)]);
            $refunds=ManualHistoricalConsumptionGraph::refundPayments($graph,$idpag,[$id],$ids);
            foreach($refunds as $p=>$e){
                self::need(!isset($groups[$p])&&$p!==$payment);
                foreach($e['allocations'] as $a){
                    $uuid=$a['UUID_FACTURA'];$n=DecimalAmount::cents($a['IMPORT_ASSIGNAT']);
                    self::need(isset($paid[$uuid])&&$n>0&&$n<=$paid[$uuid]);
                    $paid[$uuid]-=$n;
                }
            }
            if($refunds!==[]||$hasCredit||$hasCompensation||array_sum($paid)!==$baseline)$schema=self::EXTERNAL_SCHEMA;
        }else self::need(!$hasTransfer&&!$hasReturn&&!$hasCredit);
        self::assertBalances($totals,$paid,$target,$s['contract_cents'],$baseline,$s['amount_cents'],
            $schema===self::EXTERNAL_SCHEMA?array_sum($paid):null,
            $graph===null?0:ManualHistoricalConsumptionGraph::externalIngressCents($graph,[$id=>DecimalAmount::format($baseline)]));
        $paymentProof=[];$assigned=[];
        foreach($refunds as $p=>$e){
            // refundPayments() has verified the full receipt, its allocations
            // and every exit. The historical writer is NOT called again.
            foreach($e['allocations'] as $a){
                $uuid=$a['UUID_FACTURA'];
                self::need(!isset($assigned[$uuid][$p]));
                $assigned[$uuid][$p]=DecimalAmount::cents($a['IMPORT_ASSIGNAT']);
            }
            $paymentProof[$p]=['receipt'=>$e['payment'],'allocations'=>$e['allocations']];
        }
        foreach($groups as $p=>$group){
            $r=self::one($db,'SELECT UUID_PAYMENT,IDPAG,TIPUS_MOVIMENT,ESTAT,IMPORT,PAYLOAD_HASH FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$p]);
            $comp=$r['TIPUS_MOVIMENT']==='COMPENSATION';
            self::need(($r['IDPAG']===null||(int)$r['IDPAG']===$idpag)&&($r['TIPUS_MOVIMENT']==='CHARGE'||$comp)&&$r['ESTAT']==='CONFIRMED'
                &&CourseReceiptOwnershipJournal::sha($r['PAYLOAD_HASH']??null));
            $expected=[];
            foreach($group as $u=>$m){
                self::need($comp?ManualHistoricalConsumptionGraph::isProvenCompensation($u,$m,$graph['credit_proof'][$m['UUID_CREDIT']]??[])
                    :$m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION');
                $expected[$m['UUID_FACTURA']]=($expected[$m['UUID_FACTURA']]??0)+DecimalAmount::cents($m['IMPORT']);
            }
            // A confirmed bank/TPV receipt may already cover independent
            // purchases. Only a genuinely shared (NULL IDPAG), fully
            // attributed receipt may contribute its local existing lots;
            // other invoice amounts never enter this assignment.
            $raw=self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$p]);
            if(!$comp&&$r['IDPAG']===null&&array_column($raw,'UUID_MOVEMENT')!==array_keys($group)){
                $mixed=RefundRegistrationMonetaryLineage::partitionHistoricalCashReceipt(
                    RefundRegistrationMonetaryLineage::inspectExternalHistoricalCashReceipt($db,$p),array_values($group),[$id],$ids);
                $actual=[];
                foreach($mixed['local_allocations'] as $a){
                    $uuid=$a['UUID_FACTURA'];self::need(!isset($actual[$uuid]));
                    $actual[$uuid]=DecimalAmount::cents($a['IMPORT_ASSIGNAT']);$assigned[$uuid][$p]=$actual[$uuid];
                }
                ksort($actual);ksort($expected);self::need($actual===$expected);
                $paymentProof[$p]=['receipt'=>$r,'allocations'=>$mixed['local_allocations'],'mixed_receipt'=>$mixed];
                $schema=self::EXTERNAL_SCHEMA;
                continue;
            }
            $a=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 257 FOR UPDATE',[$p]);
            $actual=[];
            foreach($a as $entry){$uuid=$entry['UUID_FACTURA'];self::need(isset($expected[$uuid])&&!isset($actual[$uuid])
                    &&in_array($entry['TIPUS_ASSIGNACIO'],$comp?['CREDIT_COMPENSATION']:['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true));
                $actual[$uuid]=DecimalAmount::cents($entry['IMPORT_ASSIGNAT']);$assigned[$uuid][$p]=$actual[$uuid];}
            ksort($expected);ksort($actual);
            self::need($actual===$expected&&array_sum($actual)===DecimalAmount::cents($r['IMPORT']));
            self::need(array_column($raw,'UUID_MOVEMENT')===array_keys($group));
            if(!$comp){
                $proof=(new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$p);
                self::need($proof['invoice_count']===count($actual)&&$proof['lot_count']===count($group));
            }
            $paymentProof[$p]=['receipt'=>$r,'allocations'=>$a];
        }
        foreach($ids as $uuid){
            $rows=self::rows($db,'SELECT UUID_PAYMENT,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_FACTURA=? AND UUID_PAYMENT<>?
                ORDER BY UUID_PAYMENT,ID LIMIT 257 FOR UPDATE',[$uuid,$payment]);$actual=[];
            foreach($rows as $a){self::need(!isset($actual[$a['UUID_PAYMENT']]));$actual[$a['UUID_PAYMENT']]=DecimalAmount::cents($a['IMPORT_ASSIGNAT']);}
            $expect=$assigned[$uuid]??[];ksort($expect);self::need($actual===$expect);
        }
        foreach(self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? AND UUID_PAYMENT<>? ORDER BY UUID_PAYMENT LIMIT 501 FOR UPDATE',[$idpag,$payment]) as $p)
            self::need(isset($paymentProof[$p['UUID_PAYMENT']]));
        if($newRoot!==null){
            $m=self::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$newRoot]);
            self::need($m['UUID_PAYMENT']===$payment&&$m['UUID_FACTURA']===$target&&(int)$m['ID_FACTURA_LINIA']===$lineMap[$target]
                &&(int)$m['ID_INSC_DESTI']===$id&&$m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$m['CURRENCY']==='EUR'
                &&DecimalAmount::cents($m['IMPORT'])===$s['amount_cents']
                &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$newRoot,$newRoot])===[]
                &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$newRoot])===[]);
        }
        $balance=DecimalAmount::cents((new EnrollmentFundMovementRepository(new UuidGenerator()))->availableAmountForInscription($db,$id,true));
        self::need($balance===$baseline+($newRoot!==null?$s['amount_cents']:0));
        return ['schema'=>$schema,'line_id'=>$lineMap[$target],'invoice_hash'=>$docs[$target]['hash'],
            'prior_sha256'=>TransitionalCourseChangeEventBinding::digest(['documents'=>$docs,'roots'=>$roots,'payments'=>$paymentProof,'transfer_graph'=>$graph])];
    }
}
