<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;

/** Independent fiscal accounts for an individual USOC withdrawal. Entity
 * collections are intentionally absent from the enrollment fund ledger.
 * This reader is not refund ownership or an authorization to reserve funds. */
final class UsocIndividualWithdrawalQuotas
{
    private static function need(bool $ok):void
    {
        if(!$ok)throw SifException::conflict('USOC quota evidence requires reconciliation');
    }

    /** No masking an excess or a refunded amount as a zero/pending quota. */
    public static function summarize(int $studentTotal,int $studentPaid,int $entityTotal,int $entityPaid,bool $entityIssued,int $webPaid):array
    {
        self::need($studentTotal>0 && $entityTotal>0 && $studentPaid===$webPaid
            && $studentPaid>=0 && $studentPaid<=$studentTotal && $entityPaid>=0
            && $entityPaid<=$entityTotal && ($entityIssued||$entityPaid===0));
        return [
            ['payer_role'=>'ALUMNE','total_cents'=>$studentTotal,'paid_cents'=>$studentPaid,
                'pending_cents'=>$studentTotal-$studentPaid,'invoice_issued'=>true,'refund_authorized'=>false],
            ['payer_role'=>'ENTITAT','total_cents'=>$entityTotal,'paid_cents'=>$entityPaid,
                'pending_cents'=>$entityTotal-$entityPaid,'invoice_issued'=>$entityIssued,'refund_authorized'=>false],
        ];
    }

    public static function read(PDO $db,int $id,int $idpag,int $webPaid):array
    {
        self::need($db->inTransaction()&&$id>0&&$idpag>0);
        $repo=new UsocFinancingCaseRepository(new UuidGenerator());
        $case=$repo->findByInscriptionAndIdpag($db,$id,$idpag,true);
        self::need(is_array($case));
        $student=(string)$case['UUID_STUDENT_INVOICE'];$entity=trim((string)$case['UUID_ENTITY_INVOICE']);
        self::need(CourseReceiptOwnershipJournal::uuid($student)
            &&($entity===''||(CourseReceiptOwnershipJournal::uuid($entity)&&$entity!==$student)));
        $studentTotal=DecimalAmount::cents($case['STUDENT_AMOUNT']);
        $entityTotal=DecimalAmount::cents($case['ENTITY_AMOUNT']);
        $paid=[];$uuids=[$student];if($entity!=='')$uuids[]=$entity;
        sort($uuids,SORT_STRING);
        foreach($uuids as $uuid){
            $isEntity=$uuid===$entity;
            if(!$isEntity){
                $native=Uc004MultilineUsocQuota::student($db,$case);
                if($native!==null){
                    self::need($native['unchanged']&&in_array($native['status'],['PENDING','PARTIAL','PAID'],true));
                    $paid[$uuid]=$native['paid_cents'];continue;
                }
            }
            $invoice=InvoicePaymentLinkService::one($db,'SELECT TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            self::need($invoice!==null&&$invoice['TIPUS_FACTURA']==='F1'&&$invoice['TIPUS_SERIE']==='A'&&$invoice['ESTAT_FACTURA']==='ISSUED'
                &&DecimalAmount::cents($invoice['TOTAL'])===($isEntity?$entityTotal:$studentTotal)
                &&InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$uuid])===[]);
            $relations=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            self::need(count($relations)===1);
            $rel=$relations[0];
            self::need($isEntity?UsocEntityInvoiceLinkScope::matchesRelation($rel,$id,$idpag):
                ($rel['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$rel['SOURCE_ID']===(string)$id
                 &&(string)$rel['IDPAG']===(string)$idpag&&$rel['RELATION_TYPE']==='ORIGIN'
                 &&in_array($rel['VISIBLE_ALUMNE'],[1,'1',true],true)));
            $paid[$uuid]=0;
            $rows=InvoicePaymentLinkService::rows($db,"SELECT a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,p.IMPORT,p.ESTAT,p.TIPUS_MOVIMENT,
                (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
                FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
                WHERE a.UUID_FACTURA=? FOR UPDATE",[$uuid]);
            foreach($rows as $receipt){
                $amount=DecimalAmount::cents($receipt['IMPORT_ASSIGNAT']);
                self::need($receipt['ESTAT']==='CONFIRMED'&&$receipt['TIPUS_MOVIMENT']==='CHARGE'
                    &&$amount>0&&$amount===DecimalAmount::cents($receipt['IMPORT'])&&(int)$receipt['ALLOCATION_COUNT']===1
                    &&$paid[$uuid]<=999999999999-$amount);
                if($isEntity)self::need(InvoicePaymentLinkService::rows($db,
                    'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$receipt['UUID_PAYMENT']])===[]);
                $paid[$uuid]+=$amount;
            }
        }
        return self::summarize($studentTotal,$paid[$student],$entityTotal,$entity===''?0:$paid[$entity],$entity!=='',$webPaid);
    }
}
