<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;

/** A settled installment version is released only by its original immutable
 * intent, signed receipt, fiscal allocation, member lots and custody events.
 * Rotation/archive additionally requires a successful worker ACK. */
final class InvoiceCollectionSettledVersion
{
    public static function hasMarker(array $intent):bool
    {
        return array_key_exists(InvoiceCollectionInstallmentPolicy::KEY,json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR));
    }

    public static function isInstallmentLink(PDO $db,array $link):bool
    {
        if($link['STATE']!=='SETTLED'||!is_string($link['DS_ORDER']))return false;
        $intent=InvoicePaymentLinkService::one($db,'SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE BINARY DS_ORDER=BINARY ?',[$link['DS_ORDER']]);
        return $intent!==null&&self::hasMarker($intent);
    }

    public static function proof(PDO $db,array $intent,bool $requireProcessed=false):?array
    {
        if(!self::hasMarker($intent))return null;
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $scope=$snapshot['invoice_collection'];$parts=InvoiceCollectionInstallmentPolicy::members($snapshot);
        $invoice=$scope['uuid_factura'];$order=$intent['DS_ORDER'];$amount=InvoicePaymentLinkService::expectedAmount($snapshot);
        $version=$snapshot['link_version']??null;
        $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$link||!is_int($version)||$version<1||$version>(int)$link['VERSION_NO']||$link['PUBLIC_ID']!==($snapshot['public_id']??null)
            ||$intent['SOURCE_TYPE']!==InvoicePaymentLinkService::SOURCE||$intent['SOURCE_ID']!==$invoice||$intent['IDPAG']!==null
            ||$intent['CURRENCY']!=='EUR'||$intent['STATUS']!=='PENDING'||$intent['EXPECTED_AMOUNT']!==$amount
            ||!preg_match('/^[0-9]{12}$/D',$order))return null;
        $archived=$version<(int)$link['VERSION_NO'];
        if(!$archived&&($link['STATE']!=='SETTLED'||$link['DS_ORDER']!==$order
            ||(new PayloadIdempotencyValidator())->calculateHash($scope)!==(new PayloadIdempotencyValidator())->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR))))return null;
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]);
        if(!$p||(!$archived&&$p['UUID_PAYMENT']!==$link['UUID_PAYMENT'])||$p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'
            ||$p['PROVIDER_REF']!==$order||$p['METODE']!=='REDSYS'||$p['SOURCE_CHANNEL']!=='REDSYS'||$p['IMPORT']!==$amount
            ||(SharedInvoicePaymentLinkScope::isShared($scope)?(int)$p['IDPAG']!==$scope['shared_idpag']:$p['IDPAG']!==null))return null;
        $receipt=$p['UUID_PAYMENT'];
        $claims=InvoicePaymentLinkService::rows($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) ORDER BY RECEIPT_KEY FOR UPDATE',['DS_ORDER|'.$order,'PROVIDER_REF|'.$order]);
        if(count($claims)!==2||array_unique(array_column($claims,'UUID_PAYMENT'))!==[$receipt])return null;
        $note=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]);
        if(!$note||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1||$note['IDPAG']!==null||$note['IMPORT']!==$amount
            ||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978'
            ||!InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]))return null;
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$receipt]);
        if(count($alloc)!==1||$alloc[0]['UUID_FACTURA']!==$invoice||$alloc[0]['IMPORT_ASSIGNAT']!==$amount||$alloc[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT')return null;
        $lots=InvoicePaymentLinkService::rows($db,'SELECT ID_INSC_DESTI,ID_INSC_ORIGEN,ID_FACTURA_LINIA,IMPORT,UUID_FACTURA,MOVEMENT_TYPE,CURRENCY FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$receipt]);
        $actual=[];$lines=array_column($scope['members'],'line_id','id_insc');
        foreach($lots as $lot){
            $id=(int)$lot['ID_INSC_DESTI'];
            if(!isset($parts[$id])||(int)$lot['ID_FACTURA_LINIA']!==$lines[$id]||$lot['ID_INSC_ORIGEN']!==null||$lot['UUID_FACTURA']!==$invoice||$lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$lot['CURRENCY']!=='EUR')return null;
            $actual[$id]=($actual[$id]??0)+ManualLinkedSettlementPolicy::cents($lot['IMPORT']);
        }
        ksort($actual);ksort($parts);
        if($actual!==$parts)return null;
        $events=InvoicePaymentLinkService::rows($db,"SELECT ACTION_CODE,ACTOR_ID FROM invoice_payment_link_event WHERE UUID_FACTURA=? AND VERSION_NO=? AND ACTION_CODE IN ('START','SETTLE') ORDER BY ID FOR UPDATE",[$invoice,$version]);
        if($events!==[['ACTION_CODE'=>'START','ACTOR_ID'=>'INVOICE_LINK'],['ACTION_CODE'=>'SETTLE','ACTOR_ID'=>'REDSYS_WORKER']])return null;
        if($archived||$requireProcessed){
            $job=InvoicePaymentLinkService::one($db,'SELECT STATUS,UUID_PAYMENT,UUID_FACTURA,NOTIFICATION_ID FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]);
            if(!$job||$job['STATUS']!=='PROCESSED'||$job['UUID_PAYMENT']!==$receipt||$job['UUID_FACTURA']!==$invoice||(string)$job['NOTIFICATION_ID']!==(string)$note['ID'])return null;
        }
        return ['snapshot'=>$snapshot,'uuid_payment'=>$receipt];
    }

    public static function assertRotatable(PDO $db,array $link,array $scope):void
    {
        $intent=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$link['DS_ORDER']]);
        $proof=$intent?self::proof($db,$intent,true):null;
        if(!$proof||!$scope['replacement_preflight_ready']||!empty($scope['installment_excluded'])||$link['UUID_PAYMENT']!==$proof['uuid_payment'])
            throw SifException::conflict('Previous invoice installment has not been fully reconciled');
        InvoiceCollectionInstallmentPolicy::assertRemaining($proof['snapshot'],InvoicePaymentLinkService::canonical($scope));
    }
}
