<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;

/** First original REGAL receipt. The fiscal purchase stays at face value. */
final class GiftFirstCardInstallment
{
    public static function enabled(): bool
    {
        return InvoicePaymentLinkRuntime::enabled()
            && ManualLinkedRuntime::devWriteEnabled('SPECIALIST')
            && getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED')==='1'
            && getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED')==='1'
            && getenv('SIF_UC047_WEB_WRITE_ENABLED')==='1';
    }

    public static function amount(array $snapshot): string
    {
        $total=CourseLegacyNoticePolicy::cents($snapshot['gift']['IMPORT']??null);
        $partial=array_key_exists('gift_first_charge',$snapshot);
        $amount=$partial?ManualLinkedSettlementPolicy::cents($snapshot['gift_first_charge']):$total;
        if($total<=0||$amount<=0||$amount>$total||($partial&&$amount===$total))
            throw SifException::conflict('Invalid frozen REGAL first installment');
        return ManualLinkedSettlementPolicy::money($amount);
    }

    public static function freeze(array $snapshot, mixed $amount, bool $authorized): array
    {
        if($amount===null)return $snapshot;
        $total=CourseLegacyNoticePolicy::cents(self::amount($snapshot));
        $requested=CourseLegacyNoticePolicy::cents($amount);
        if($requested<=0||$requested>$total)throw SifException::validation('Invalid REGAL charge amount');
        if($requested<$total){
            if(!$authorized)throw SifException::forbidden('REGAL first installment unavailable');
            $snapshot['gift_first_charge']=ManualLinkedSettlementPolicy::money($requested);
        }
        return $snapshot;
    }

    public static function signed(PDO $db,array $intent,array $snapshot): array
    {
        $order=$intent['DS_ORDER']??null;
        $amount=self::amount($snapshot);
        if(!isset($snapshot['gift_first_charge'])||!is_string($order)||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
            ||$intent['SOURCE_TYPE']!=='REGAL'||$intent['STATUS']!=='PENDING'||$intent['IDPAG']!==null
            ||$intent['CURRENCY']!=='EUR'||$intent['EXPECTED_AMOUNT']!==$amount
            ||(string)$intent['SOURCE_ID']!==(string)$snapshot['gift']['ID']
            ||!is_array($snapshot['fiscal_checkout_evidence']??null))
            throw SifException::conflict('REGAL first installment identity differs');
        GiftCheckoutFiscalEvidence::assertLinked($db,$snapshot,$snapshot['fiscal_checkout_evidence']);
        $lock=$db->inTransaction()?' FOR UPDATE':'';
        $proof=InvoicePaymentLinkService::one($db,'SELECT STATUS FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ?'.$lock,[$order]);
        $note=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ?'.$lock,[$order]);
        if(!$proof||$proof['STATUS']!=='CAPTURED'||!$note||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1
            ||$note['IDPAG']!==null||$note['IMPORT']!==$amount||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']
            ||(string)$note['CURRENCY_CODE']!=='978')
            throw SifException::conflict('REGAL first installment lacks signed receipt');
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        $date=(new ConfirmedRedsysReceiptDate())->fromNotification($note);
        if($date===null)throw SifException::conflict('REGAL first installment lacks bank date');
        return ['amount'=>$amount,'date'=>$date,'notification_id'=>$note['ID']];
    }

    public static function assertReceipt(PDO $db,string $invoice,array $row,array $intent,bool $ack=true): void
    {
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $proof=self::signed($db,$intent,$snapshot);
        $op=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,UUID_INTENT,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=?',[$snapshot['operation']['uuid']]);
        if(!$op||$op['UUID_FACTURA']!==$invoice||$op['UUID_INTENT']!==$intent['UUID_INTENT']
            ||$op['NET_AMOUNT']!==$snapshot['gift']['IMPORT']||$row['IMPORT']!==$proof['amount']
            ||$row['METODE']!=='REDSYS'||$row['SOURCE_CHANNEL']!=='REDSYS'||$row['ESTAT']!=='CONFIRMED'||$row['TIPUS_MOVIMENT']!=='CHARGE'||$row['IDPAG']!==null
            ||substr($row['DATA_MOVIMENT'],0,19)!==$proof['date']||$row['DS_ORDER']!==$intent['DS_ORDER'])
            throw SifException::conflict('REGAL first receipt owner differs');
        $f=InvoicePaymentLinkService::one($db,"SELECT TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=?",[$invoice]);
        $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?',[$row['UUID_PAYMENT']]);
        if(!$f||$f['TOTAL']!==$op['NET_AMOUNT']||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'||$f['ESTAT_FACTURA']!=='ISSUED'
            ||count($alloc)!==1||$alloc[0]['UUID_FACTURA']!==$invoice||$alloc[0]['IMPORT_ASSIGNAT']!==$row['IMPORT']
            ||$alloc[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT')
            throw SifException::conflict('REGAL first receipt allocation differs');
        if($ack){
            $job=InvoicePaymentLinkService::one($db,'SELECT STATUS,UUID_FACTURA,UUID_PAYMENT,NOTIFICATION_ID FROM redsys_callback_queue WHERE UUID_INTENT=?',[$intent['UUID_INTENT']]);
            if(!$job||$job['STATUS']!=='PROCESSED'||$job['UUID_FACTURA']!==$invoice||$job['UUID_PAYMENT']!==$row['UUID_PAYMENT']
                ||(string)$job['NOTIFICATION_ID']!==(string)$proof['notification_id'])
                throw SifException::conflict('REGAL first receipt awaiting worker acknowledgment');
        }
    }

    /** Partition the historical bank attempts by their exact commercial
     * pointer. A CANCELLED row is only a candidate, never proof of non-payment. */
    public static function partitionHistory(array $history,?string $intent):array
    {
        if($intent===null&&$history===[])return ['current'=>null,'retired'=>[]];
        if($intent===null)throw SifException::conflict('REGAL original intent missing');
        $current=null;$retired=[];$seen=[];
        foreach($history as $row){
            $uuid=$row['UUID_INTENT']??null;
            if(!is_string($uuid)||isset($seen[$uuid]))throw SifException::conflict('REGAL bank history ambiguous');
            $seen[$uuid]=true;
            if($uuid===$intent){
                if(($row['STATUS']??null)!=='PENDING')throw SifException::conflict('REGAL original receipt not settleable');
                $current=$row;
            }else{
                if(($row['STATUS']??null)!=='CANCELLED')throw SifException::conflict('REGAL prior intent unresolved');
                $retired[]=$row;
            }
        }
        if($current===null)throw SifException::conflict('REGAL original intent missing');
        return ['current'=>$current,'retired'=>$retired];
    }

    public static function assertOriginalHistory(PDO $db,int $id,string $invoice,?string $intent,bool $locked): void
    {
        $own=!$db->inTransaction();
        if($locked&&$own)throw SifException::conflict('REGAL original history must be locked');
        if($own&&!$db->beginTransaction())throw SifException::unavailable('REGAL history read unavailable');
        try{
            // Lock all the original intents and bank evidence even on preview,
            // then release the read transaction; execution repeats the proof.
            if($intent===null){
                $op=InvoicePaymentLinkService::one($db,"SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND UUID_FACTURA=? AND OPERATION_TYPE='GIFT_PURCHASE' AND UUID_INTENT IS NULL FOR UPDATE",[(string)$id,$invoice]);
                if(!$op)throw SifException::conflict('REGAL original fiscal owner missing');
                (new SignedDeniedGiftIntentRetirement())->assertAllRetired($db,$id,$op['UUID_OPERATION']);
                return;
            }
            $h=self::partitionHistory(SignedDeniedGiftIntentRetirement::history($db,$id,true),$intent);
            if($h['current']===null)return;
            $current=$h['current'];
            $snapshot=json_decode($current['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $operation=$snapshot['operation']['uuid']??null;
            if(!is_string($operation)||$operation==='')throw SifException::conflict('REGAL purchase owner missing');
            foreach($h['retired'] as $r)(new SignedDeniedGiftIntentRetirement())->assertRetiredEvidence($db,$r,$id,$operation);
            $row=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$current['DS_ORDER']]);
            if(!$row)throw SifException::conflict('REGAL original receipt not recorded');
            self::assertReceipt($db,$invoice,$row,$current);
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }
}
