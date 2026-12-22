<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Post-commit metadata only, for an invoice/payment pair already proved
 * by an authenticated command status. It never authorizes PDF bytes or
 * confuses a receipt notice with primary fiscal invoice email. */
final class ManualLinkedInvoiceResultReadModel
{
    public static function read(PDO $db,string $invoice,string $payment,string $template):array
    {
        $base=['document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null,
            'receipt_notice_status'=>'PENDING_OR_REVIEW','receipt_notice_recipient'=>null];
        if(!self::uuid($invoice)||!self::uuid($payment)
            ||!in_array($template,['MANUAL_INSTALLMENT_RECEIPT','MANUAL_COURSE_RECEIPT'],true))return $base;
        try{
            $rows=self::rows($db,"SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents
                WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1",[$invoice]);
            $base=array_replace($base,self::document($rows[0]??null,$invoice));
        }catch(\Throwable){
            // A temporarily missing PDF read does not invalidate fiscal/money commit.
        }
        try{
            $key='NOTIFY|'.$template.'|PAYMENT:'.$payment;
            $rows=self::rows($db,'SELECT IDEMPOTENCY_KEY,TEMPLATE_CODE,TEMPLATE_VERSION,UUID_FACTURA,UUID_PAYMENT,
                RECIPIENT_TYPE,CORRELATION_ID,STATUS FROM notification_outbox WHERE IDEMPOTENCY_KEY=? LIMIT 2',[$key]);
            $base=array_replace($base,self::notice($rows,$invoice,$payment,$template));
        }catch(\Throwable){
            // No SMTP or outbox enqueue from this status query.
        }
        return $base;
    }

    public static function document(?array $row,string $invoice):array
    {
        $base=['document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null];
        if($row===null)return ['document_status'=>'PENDING','pdf_document_id'=>null];
        if(($row['UUID_FACTURA']??null)!==$invoice||($row['TIPUS']??null)!=='PDF'
            ||!is_string($row['ESTAT']??null))return $base;
        $state=$row['ESTAT'];
        if(!in_array($state,['READY','ARCHIVED','PENDING','FAILED','ERROR','PROCESSING','REVIEW'],true))return $base;
        $id=(string)($row['ID']??'');
        if(in_array($state,['READY','ARCHIVED'],true)){
            if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||(int)$id>2147483647)return $base;
            return ['document_status'=>$state,'pdf_document_id'=>(int)$id];
        }
        return ['document_status'=>$state,'pdf_document_id'=>null];
    }

    public static function notice(array $rows,string $invoice,string $payment,string $template):array
    {
        $base=['receipt_notice_status'=>'PENDING_OR_REVIEW','receipt_notice_recipient'=>null];
        if(count($rows)!==1)return $base;
        $r=$rows[0];$state=$r['STATUS']??null;
        if(($r['IDEMPOTENCY_KEY']??null)!=='NOTIFY|'.$template.'|PAYMENT:'.$payment
            ||($r['TEMPLATE_CODE']??null)!==$template||($r['TEMPLATE_VERSION']??null)!=='v1'
            ||($r['UUID_FACTURA']??null)!==$invoice||($r['UUID_PAYMENT']??null)!==$payment
            ||($r['RECIPIENT_TYPE']??null)!=='ALUMNE'||($r['CORRELATION_ID']??null)!=='MANUAL|'.$payment
            ||!in_array($state,['PENDING','SENDING','SENT','FAILED','CANCELLED','REVIEW'],true))return $base;
        return ['receipt_notice_status'=>$state,'receipt_notice_recipient'=>'ALUMNE'];
    }

    private static function uuid(string $id):bool
    {return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)===1;}
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw new \RuntimeException('Postcommit metadata unavailable');
        try{return $s->fetchAll(PDO::FETCH_ASSOC);}finally{$s->closeCursor();}
    }
}
