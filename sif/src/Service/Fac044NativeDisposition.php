<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;

/** Ordinary, single-root disposition using persisted receipts and native
 * fiscal documents. The authenticated FAC044 command is the decision;
 * the evidence below is NOT a personal ownership certificate. */
final class Fac044NativeDisposition
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044: revisa la reserva i la cobertura fiscal de les matrícules');}

    public static function receiptScope(mixed $scope,int $id):bool
    {
        return is_array($scope)&&Fac044OriginalTpvReturn::validScope($scope)
            &&!Fac044OriginalTpvReturn::selectedScope($scope)
            &&($scope['enrollment_id']??null)===$id&&is_array($scope['lots']??null)
            &&count($scope['lots'])===1;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::need($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Source document must be exclusive and its real UC074 correction, if
     * any, must already have been executed. Never invent fiscal coverage. */
    public static function fiscal(PDO $db,array $scope):array
    {
        self::need($db->inTransaction()&&self::receiptScope($scope,$scope['enrollment_id']??0));
        $uuid=$scope['uuid_factura'];$id=$scope['enrollment_id'];
        $reader=new InvoiceReadRepository();
        $docs=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        $doc=count($docs)===1?$docs[0]:null;
        self::need(is_array($doc)&&($doc['TIPUS_FACTURA']??null)==='F1'
            &&in_array($doc['ESTAT_FACTURA']??null,['ISSUED','RECTIFIED'],true)
            &&($doc['SOURCE_CHANNEL']??null)!=='MIGRACIO');
        $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$uuid]);
        self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'
            &&(string)$lines[0]['SOURCE_ID']===(string)$id
            &&DecimalAmount::cents($lines[0]['TOTAL'])===DecimalAmount::cents($doc['TOTAL']));
        $total=DecimalAmount::cents($doc['TOTAL']);$net=$total;$rect=null;
        $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$uuid]);
        self::need(count($links)<=1 && $total>0);
        if($links!==[]){
            self::need($links[0]['MODE_RECTIFICACIO']==='DIFERENCIES');
            $rect=$links[0]['UUID_FACTURA_RECTIFICATIVA'];
            $rects=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$rect]);
            $r=count($rects)===1?$rects[0]:null;
            self::need(is_array($r)&&($r['ESTAT_FACTURA']??null)==='ISSUED');
            $delta=DecimalAmount::cents($r['TOTAL']);self::need($delta<0&&-$delta<=$total);
            $events=self::rows($db,"SELECT UUID_EVENT FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'
                AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND RESULT IN ('SUCCEEDED','REUSED') ORDER BY ID DESC LIMIT 100",[$uuid]);
            $valid=[];$decisions=new FiscalCorrectionDecisionRepository();
            foreach($events as $event){
                $e=$event['UUID_EVENT'];$exec=$reader->findRectificationExecutionByDecisionEvent($db,$e);
                if(($exec['RESOURCE_ID']??null)!==$rect)continue;
                try{(new CancellationRectificationEvidenceGuard())->assertApproved($decisions->findApprovedByUuid($db,$e),$uuid,$r,'DIFERENCIES');$valid[]=$e;}
                catch(\Prisma\Sif\Exception\SifException){}
            }
            self::need(count($valid)===1);
            $net+=$delta;
        }else self::need($doc['ESTAT_FACTURA']==='ISSUED');
        return ['uuid'=>$uuid,'net_cents'=>$net,'total_cents'=>$total,'rectification'=>$rect,
            'billing_nif'=>(string)($doc['BILLING_NIF_CIF']??'')];
    }

    public static function snapshot(PDO $db,array $row,array $scope,array $fiscal):array
    {
        self::need(in_array($row['state']??null,['X','C'],true)&&self::receiptScope($scope,$row['enrollment_id']));
        $raw=(new TransitionalEnrollmentFundSnapshot())->read($db,$row['enrollment_id'],static fn()=>[
            'web_cents'=>$row['payment_cents'],'protected_cents'=>$fiscal['net_cents'],'verified_lots'=>[]]);
        $current=Fac044OriginalTpvReturn::candidateForSnapshot($db,$row['enrollment_id'],$raw);
        self::need($current!==null&&Fac044OriginalTpvReturn::sameScope($current,$scope));
        $raw['original_tpv_scope']=$current;
        self::need($raw['ledger_cents']===$row['payment_cents']&&Fac044OriginalTpvReturn::matches($raw,$current));
        return $raw;
    }

    /** Same student and same fiscal recipient, one existing destination
     * invoice with capacity. No assignment to third parties or implied mandate.
     * The preview token binds the resulting exact fiscal selection. */
    public static function destination(PDO $db,int $id,array $baseline,array $sourceFiscal,string $dni,int $amount):string
    {
        self::need($dni!==''&&$sourceFiscal['billing_nif']===$dni&&$amount>0);
        $candidates=StudentWalletDirectTransfer::destinationCandidates($db,$id,$baseline);
        $eligible=array_filter($candidates,static fn(int $n):bool=>$n>=$amount);
        self::need(count($eligible)===1);
        $invoice=array_key_first($eligible);
        $docs=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        $doc=count($docs)===1?$docs[0]:null;
        self::need(is_array($doc)&&($doc['TIPUS_FACTURA']??null)==='F1'
            &&($doc['BILLING_NIF_CIF']??null)===$dni);
        StudentWalletFiscalHandoff::assertDestinationSet($db,$id,$baseline,[$invoice]);
        return $invoice;
    }

    /** Internal typed plan, derived only from the locked case/receipt/docs.
     * It is sealed by the existing scoped transfer event on confirmation. */
    public static function transferDecision(array $scope,string $invoice):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($invoice)&&count($scope['parts']??[])===1
            &&CourseReceiptOwnershipJournal::uuid($scope['case_id']??null)
            &&is_int($scope['case_version']??null)&&$scope['case_version']>0);
        $destinations=array_fill_keys(array_keys($scope['parts']),$invoice);
        $ref='INTRA-FAC044:'.$scope['case_id'].':'.$scope['case_version'];
        return ['schema'=>($scope['edition']??null)===null?'FAC044_RESERVED_TRANSFER_EXECUTION_V2':'FAC044_COURSE_CANCELLATION_SCOPED_EXECUTION_V1','approved'=>true,'fiscal_resolved'=>true,
            'requires_invoice_scope'=>true,'scope'=>$scope,'approval_ref'=>$ref,'executable'=>true,
            'destinations'=>$destinations,'decision_sha256'=>TransitionalCourseChangeEventBinding::digest([$ref,$scope,$destinations])];
    }
}
