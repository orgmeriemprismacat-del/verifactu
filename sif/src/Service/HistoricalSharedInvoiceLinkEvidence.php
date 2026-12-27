<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;

/** A previously completed shared PAY collection is evidence for its own
 * fiscal lots, not a second candidate for historical attribution or ACK. */
final class HistoricalSharedInvoiceLinkEvidence
{
    public static function scope(array $family,array $snapshot,array $invoices):array
    {
        $s=$snapshot['invoice_collection']??[];
        if(!is_array($s)||!SharedInvoicePaymentLinkScope::isShared($s)||$s['kind']!==$family['kind']
            ||($s['shared_idpag']??null)!==$family['idpag']||!is_array($s['members']??null)||array_column($s['members'],'id_insc')!==$family['member_ids']
            ||!isset($invoices[$s['uuid_factura']??'']))throw SifException::conflict('Earlier invoice link has another commercial scope');
        RedsysInvoiceCollectionHandler::plan($s);
        foreach($s['shared_invoices']??[] as $f)if(!isset($invoices[$f['uuid_factura']]))
            throw SifException::conflict('Earlier invoice link contains another fiscal document');
        return $s;
    }

    /** Only an original, single-enrollment ordinary link qualifies. Its
     * NULL IDPAG is intentional; the frozen plan provides the ownership. */
    public static function ordinaryScope(array $family,array $snapshot,array $invoices):array
    {
        $s=$snapshot['invoice_collection']??null;
        if(!is_array($s)||array_key_exists('kind',$s)||$family['kind']!=='CURS'
            ||count($family['member_ids'])!==1||!is_array($s['members']??null)||!array_is_list($s['members'])||count($s['members'])!==1
            ||!isset($invoices[$s['uuid_factura']??''])
            ||($s['fiscal_document']??$s['uuid_factura'])!==$s['uuid_factura']
            ||($s['members'][0]['idpag']??null)!==$family['idpag']
            ||($s['members'][0]['id_insc']??null)!==$family['member_ids'][0])
            throw SifException::conflict('Earlier ordinary link belongs to another fiscal family');
        RedsysInvoiceCollectionHandler::plan($s);
        return $s;
    }

    public static function assertOrdinaryLots(array $s,array $receipt,array $lots,array $alloc):void
    {
        $plan=RedsysInvoiceCollectionHandler::plan($s);
        $m=$s['members'][0];$p=$receipt['UUID_PAYMENT'];$order=$receipt['DS_ORDER'];
        $owned=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']===$p));
        $lot=$owned[0]??[];
        if($receipt['IDPAG']!==null||$receipt['SOURCE_CHANNEL']!=='REDSYS'
            ||$receipt['IDEMPOTENCY_KEY']!=='PAYMENT|REDSYS|INVOICE:'.$order
            ||!InvoicePaymentReservationGuard::matchesMultiAllocation($plan,$alloc)
            ||count($owned)!==1||($lot['UUID_FACTURA']??null)!==$s['uuid_factura']
            ||(int)($lot['ID_FACTURA_LINIA']??0)!==$m['line_id']||(int)($lot['ID_INSC_DESTI']??0)!==$m['id_insc']
            ||($lot['FISCAL_SLICE_ID']??null)!==null||($lot['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
            ||($lot['IMPORT']??null)!==$receipt['IMPORT'])
            throw SifException::conflict('Earlier ordinary link original lot differs');
    }

    /** Per-line, per-member proof, not a sum per IDPAG. */
    public static function assertLots(array $s,array $receipt,array $lots,array $alloc):void
    {
        $plan=RedsysInvoiceCollectionHandler::plan($s);
        if(!InvoicePaymentReservationGuard::matchesMultiAllocation($plan,$alloc))
            throw SifException::conflict('Earlier shared link fiscal allocations differ');
        $expected=[];$actual=[];
        if(isset($s['shared_lines'])){
            foreach($s['shared_lines'] as $r){
                $n=ManualLinkedSettlementPolicy::cents($r['total'])-ManualLinkedSettlementPolicy::cents($r['paid_before']);
                if($n>0)$expected[$r['uuid_factura'].'|'.$r['invoice_line_id'].'|'.$r['id_insc']]=$n;
            }
        }else foreach($s['members'] as $m)if($m['pending_cents']>0)
            $expected[$s['uuid_factura'].'|'.$m['line_id'].'|'.$m['id_insc']]=$m['pending_cents'];
        foreach($lots as $lot){
            if($lot['UUID_PAYMENT']!==$receipt['UUID_PAYMENT'])continue;
            $key=$lot['UUID_FACTURA'].'|'.$lot['ID_FACTURA_LINIA'].'|'.$lot['ID_INSC_DESTI'];
            if(!isset($expected[$key])||isset($actual[$key])||($lot['UUID_OPERATION']??null)!==$s['uuid_operation']
                ||($lot['FISCAL_SLICE_ID']??null)!==null||($lot['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION')
                throw SifException::conflict('Earlier shared link lot identity differs');
            $actual[$key]=ManualLinkedSettlementPolicy::cents($lot['IMPORT']);
        }
        ksort($expected);ksort($actual);
        if($actual!==$expected||array_sum($actual)!==ManualLinkedSettlementPolicy::cents($receipt['IMPORT']))
            throw SifException::conflict('Earlier shared link original lots do not conserve receipt');
    }

    private static function assertRetired(PDO $db,array $intent,string $invoice):void
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('Historical retirement proof unavailable');
        try{
            if(!InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]))
                throw SifException::conflict('Historical retirement invoice missing');
            $locked=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]);
            if($locked!==$intent)throw SifException::conflict('Earlier retirement changed');
            InvoicePaymentLinkRecovery::assertRetired($db,$locked);
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    public static function terminal(PDO $db,array $family,array $intent,array $invoices,array $payments,array $lots,array $allocations):array
    {
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $ordinary=$family['kind']==='CURS';
        $s=$ordinary?self::ordinaryScope($family,$snapshot,$invoices):self::scope($family,$snapshot,$invoices);
        $order=$intent['DS_ORDER'];
        if($intent['SOURCE_TYPE']!==InvoicePaymentLinkService::SOURCE||$intent['SOURCE_ID']!==$s['uuid_factura']
            ||$intent['IDPAG']!==null||$intent['CURRENCY']!=='EUR'||$intent['EXPECTED_AMOUNT']!==InvoicePaymentLinkService::money($s['pending_cents']))
            throw SifException::conflict('Earlier shared invoice link intent differs');
        if($intent['STATUS']==='CANCELLED'){
            // An ordinary or shared cancelled attempt is context only.
            // Preview takes short-lived row locks and never changes the
            // retirement; execution rechecks under its existing transaction.
            self::assertRetired($db,$intent,$s['uuid_factura']);
            return ['retired'=>true,'uuid_operation'=>$ordinary?null:$s['uuid_operation'],'uuid_intent'=>$intent['UUID_INTENT']];
        }
        if($intent['STATUS']!=='PENDING')throw SifException::conflict('Earlier shared invoice link not settleable');
        $suffix=$db->inTransaction()?' FOR UPDATE':'';
        $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?'.$suffix,[$s['uuid_factura']]);
        $job=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_callback_queue WHERE UUID_INTENT=?'.$suffix,[$intent['UUID_INTENT']]);
        $p=$payments[$link['UUID_PAYMENT']??'']??null;
        $hash=new PayloadIdempotencyValidator();
        if(!$link||!$job||!$p||$link['STATE']!=='SETTLED'||$link['DS_ORDER']!==$order||$link['PUBLIC_ID']!==($snapshot['public_id']??null)
            ||(int)$link['VERSION_NO']!==($snapshot['link_version']??null)||$hash->calculateHash($s)!==$hash->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR))
            ||$job['STATUS']!=='PROCESSED'||$job['UUID_PAYMENT']!==$p['UUID_PAYMENT']||$job['UUID_FACTURA']!==$s['uuid_factura']
            ||$p['METODE']!=='REDSYS'||$p['DS_ORDER']!==$order||($ordinary?$p['IDPAG']!==null:(int)$p['IDPAG']!==$s['shared_idpag'])||$p['IMPORT']!==$intent['EXPECTED_AMOUNT'])
            throw SifException::conflict('Earlier shared invoice link is not terminal');
        $note=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE ID=?'.$suffix,[$job['NOTIFICATION_ID']]);
        $signed=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ?'.$suffix,[$order]);
        if(!$note||!$signed||$note['DS_ORDER']!==$order||$note['IDPAG']!==null||$note['IMPORT']!==$p['IMPORT']
            ||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1
            ||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978')
            throw SifException::conflict('Earlier shared invoice link signed proof differs');
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        if($ordinary){
            self::assertOrdinaryLots($s,$p,$lots,$allocations[$p['UUID_PAYMENT']]??[]);
            $nativeLots=InvoicePaymentLinkService::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=?'.$suffix,[$p['UUID_PAYMENT']]);
            self::assertOrdinaryLots($s,$p,$nativeLots,$allocations[$p['UUID_PAYMENT']]??[]);
            $m=$s['members'][0];
            if($nativeLots[0]['IDEMPOTENCY_KEY']!=='FUND|PAYMENT:'.$p['UUID_PAYMENT'].'|INV:'.$s['uuid_factura'].'|INSC:'.$m['id_insc'])
                throw SifException::conflict('Earlier ordinary link lot origin differs');
            $date=(new ConfirmedRedsysReceiptDate())->fromNotification($note)??(string)($note['CREATED_AT']??'');
            if($date===''||substr($p['DATA_MOVIMENT'],0,19)!==substr($date,0,19))
                throw SifException::conflict('Earlier ordinary link date differs');
            return ['retired'=>false,'uuid_operation'=>null,'uuid_intent'=>$intent['UUID_INTENT'],'uuid_payment'=>$p['UUID_PAYMENT']];
        }
        self::assertLots($s,$p,$lots,$allocations[$p['UUID_PAYMENT']]??[]);
        $native=SharedInvoicePaymentLinkScope::settlement($s,$snapshot['shared_declared_payer']??null,$order);
        $payer=$native['payer'];
        foreach($lots as $lot)if($lot['UUID_PAYMENT']===$p['UUID_PAYMENT']){
            $owner=InvoicePaymentLinkService::one($db,'SELECT * FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT=? AND UUID_PAYMENT=?'.$suffix,[$lot['UUID_MOVEMENT'],$p['UUID_PAYMENT']]);
            if(!$owner||$owner['SOURCE_TYPE']!==$s['kind']||$owner['PAYER_TYPE']!==$payer['type']||$owner['PAYER_REF']!==$payer['ref']
                ||$owner['FUND_OWNER_TYPE']!==$payer['type']||$owner['FUND_OWNER_REF']!==$payer['ref']||$owner['OWNERSHIP_BASIS']!=='DIRECT'
                ||$owner['EVIDENCE_REF']!=='PAY_CHECKOUT_DECLARED|SHA256:'.hash('sha256',$order.'|'.$payer['ref']))
                throw SifException::conflict('Earlier shared link declared payer ownership differs');
        }
        return ['retired'=>false,'uuid_operation'=>$s['uuid_operation'],'uuid_intent'=>$intent['UUID_INTENT'],'uuid_payment'=>$p['UUID_PAYMENT']];
    }
}

