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

    public static function terminal(PDO $db,array $family,array $intent,array $invoices,array $payments,array $lots,array $allocations):array
    {
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $s=self::scope($family,$snapshot,$invoices);
        $order=$intent['DS_ORDER'];
        if($intent['SOURCE_TYPE']!==InvoicePaymentLinkService::SOURCE||$intent['SOURCE_ID']!==$s['uuid_factura']
            ||$intent['IDPAG']!==null||$intent['CURRENCY']!=='EUR'||$intent['EXPECTED_AMOUNT']!==InvoicePaymentLinkService::money($s['pending_cents']))
            throw SifException::conflict('Earlier shared invoice link intent differs');
        if($intent['STATUS']==='CANCELLED'){
            InvoicePaymentLinkRecovery::assertRetired($db,$intent);
            return ['retired'=>true,'uuid_operation'=>$s['uuid_operation'],'uuid_intent'=>$intent['UUID_INTENT']];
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
            ||$p['METODE']!=='REDSYS'||$p['DS_ORDER']!==$order||(int)$p['IDPAG']!==$s['shared_idpag']||$p['IMPORT']!==$intent['EXPECTED_AMOUNT'])
            throw SifException::conflict('Earlier shared invoice link is not terminal');
        $note=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE ID=?'.$suffix,[$job['NOTIFICATION_ID']]);
        $signed=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ?'.$suffix,[$order]);
        if(!$note||!$signed||$note['DS_ORDER']!==$order||$note['IDPAG']!==null||$note['IMPORT']!==$p['IMPORT']
            ||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1
            ||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978')
            throw SifException::conflict('Earlier shared invoice link signed proof differs');
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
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
