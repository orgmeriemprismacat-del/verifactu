<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

/** Sequential CURS remainder by immutable UC004 member. Existing invoice must be completely
 * collected by its own terminal before a new F1 can cover the uncovered part.
 * No inferred historical attribution or simultaneous bank authorizations. */
final class PartialInvoiceLinkRemainder
{
    /** Member amounts, never the invoice-wide amount. Older single-member
     * custody snapshots omit paid_before_cents, which means zero. */
    public static function amounts(array $scope,int $id,int $idpag):?array
    {
        if(isset($scope['kind'])||!is_array($scope['members']??null))return null;
        $matches=array_values(array_filter($scope['members'],static fn(array $m):bool=>($m['id_insc']??null)===$id));
        if(count($matches)!==1)return null;
        $m=$matches[0];
        $pending=$m['pending_cents']??null;$original=$m['original_pending_cents']??null;
        $paid=$m['paid_before_cents']??0;
        if(($m['idpag']??null)!==$idpag||!is_int($pending)||!is_int($original)||!is_int($paid)
            ||$pending<0||$paid<0||$original<=$pending||$pending+$paid<=0
            ||$original>999999999999-$paid)return null;
        return ['covered'=>$paid+$pending,'contract'=>$paid+$original,'remainder'=>$original-$pending];
    }

    /** Evidence of a settled invoice-wide receipt AND its individual lots.
     * Caller holds the enrollment mutex; projection reads committed SIF. */
    public static function settled(PDO $db,string $invoice,int $id,?int $idpag=null,bool $requireProcessed=true):?array
    {
        if(getenv('SIF_ENV')!=='development')return null;
        $suffix=$db->inTransaction()?' FOR UPDATE':'';
        // Never introduce a new schema dependency for a legacy claim with no
        // actual invoice-collection order.
        if(!InvoicePaymentLinkService::one($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE SOURCE_TYPE='INVOICE_COLLECTION' AND SOURCE_ID=? LIMIT 1".$suffix,[$invoice]))return null;
        $row=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?'.$suffix,[$invoice]);
        if(!$row)return null;
        $scope=json_decode($row['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
        $member=null;foreach($scope['members']??[] as $m)if(($m['id_insc']??null)===$id)$member=$m;
        $idpag??=$member['idpag']??0;
        $a=self::amounts($scope,$id,$idpag);
        if($a===null)return null;
        if($row['STATE']!=='SETTLED'||($scope['uuid_factura']??null)!==$invoice)
            throw SifException::conflict('Pay the covered invoice before the uncovered remainder');
        $plan=RedsysInvoiceCollectionHandler::plan($scope);
        $members=GroupedUc004Coverage::readAll($db,$invoice,$db->inTransaction(),false,true);
        $memberPaid=GroupedUc004Coverage::paidByMember($db,$invoice,$members,$db->inTransaction());
        $m=$members[$id]??null;
        if(array_keys($members)!==array_column($scope['members'],'id_insc')||!$m||(int)$m['IDPAG']!==$idpag
            ||(int)$m['ID']!==$member['line_id']||$m['TOTAL']!==InvoicePaymentLinkService::money($a['covered'])
            ||$memberPaid[$id]!==$a['covered']
            ||(isset($m['ORIGINAL_TOTAL'])&&$m['ORIGINAL_TOTAL']!==$m['TOTAL']))
            throw SifException::conflict('Partial fiscal capacity changed');
        $receipt=InvoicePaymentLinkService::one($db,"SELECT p.UUID_PAYMENT,i.SNAPSHOT_JSON
            FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
            JOIN redsys_payment_intent i ON i.DS_ORDER=p.DS_ORDER
            JOIN redsys_notifications n ON n.DS_ORDER=i.DS_ORDER
            WHERE p.UUID_PAYMENT=? AND p.DS_ORDER=? AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.IDPAG IS NULL AND p.IMPORT=? AND a.UUID_FACTURA=? AND a.IMPORT_ASSIGNAT=p.IMPORT
            AND i.SOURCE_TYPE='INVOICE_COLLECTION' AND i.SOURCE_ID=? AND i.STATUS='PENDING'
            AND i.EXPECTED_AMOUNT=p.IMPORT AND n.STATUS='VALIDATED' AND n.SIGNATURE_VALID=1 AND n.IMPORT=p.IMPORT".$suffix,
            [$row['UUID_PAYMENT'],$row['DS_ORDER'],InvoicePaymentLinkService::money($scope['pending_cents']),$invoice,$invoice]);
        $frozen=$receipt?json_decode($receipt['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR):null;
        if(!$receipt||(new PayloadIdempotencyValidator())->calculateHash($frozen['invoice_collection']??[])!==(new PayloadIdempotencyValidator())->calculateHash($scope)||($frozen['public_id']??null)!==$row['PUBLIC_ID']
            ||($frozen['link_version']??null)!==(int)$row['VERSION_NO'])
            throw SifException::conflict('Partial invoice settlement proof unavailable');
        $lots=InvoicePaymentLinkService::rows($db,"SELECT ID_INSC_DESTI,ID_FACTURA_LINIA,IMPORT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND UUID_FACTURA=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION'".$suffix,[$row['UUID_PAYMENT'],$invoice]);
        self::assertReceiptLots($plan,$members,$lots);
        (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$row['DS_ORDER']);
        if($requireProcessed&&!InvoicePaymentLinkService::one($db,"SELECT q.UUID_INTENT FROM redsys_callback_queue q JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            WHERE i.DS_ORDER=? AND q.STATUS='PROCESSED' AND q.UUID_PAYMENT=? AND q.UUID_FACTURA=?".$suffix,
            [$row['DS_ORDER'],$row['UUID_PAYMENT'],$invoice]))throw SifException::conflict('Wait for covered invoice projection');
        if(!empty($scope['historical_lots'])){
            $source=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::source($db);
            if($source==='enrollment_fund_movement')throw SifException::conflict('Historical fiscal binding unavailable');
            foreach($scope['historical_lots'] as $movement=>$proof){
                $raw=InvoicePaymentLinkService::one($db,'SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$movement]);
                $bound=InvoicePaymentLinkService::one($db,'SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT FROM '.$source.' WHERE UUID_MOVEMENT=?',[$movement]);
                if(!$raw||$raw['UUID_PAYMENT']!==$proof['payment']||$raw['IMPORT']!==$proof['amount']
                    ||!isset($members[$proof['id_insc']])||(int)$members[$proof['id_insc']]['ID']!==$proof['line_id'])
                    throw SifException::conflict('Historic settlement lot changed');
                InvoicePaymentLinkScope::assertHistoricalLot($raw,$bound,$invoice,$proof['id_insc'],$proof['line_id']);
            }
        }
        $corrections=[];$effective=$invoice;
        if(isset($m['ORIGINAL_TOTAL'])){
            $original=GroupedUc004Coverage::readAll($db,$invoice,$db->inTransaction(),true,true);
            $state=GroupedUc004Coverage::correctionState($db,$invoice,$original,$db->inTransaction());
            $corrections=self::unchangedCorrectionChain($state['history'],$id,$m['ORIGINAL_TOTAL'],$invoice,$m['FISCAL_DOCUMENT']);
            $effective=$m['FISCAL_DOCUMENT'];
        }
        $frozenDocument=$scope['fiscal_document']??$invoice;
        if($frozenDocument!==$invoice&&$frozenDocument!==$effective)
            throw SifException::conflict('Original settlement document not in verified correction chain');
        return $a+['corrections'=>$corrections,'invoice'=>$invoice,'effective_document'=>$effective,'payment'=>$row['UUID_PAYMENT'],'idpag'=>$idpag,'member_pending'=>$member['pending_cents'],'grouped'=>count($members)>1];
    }

    /** The fiscal replacement does not move cash or recreate a member debt.
     * The grouped reader already verified each signed ALTA and UC069 confirmation.
     * Accept only an unchanged member through the entire chronological history. */
    public static function unchangedCorrectionChain(array $history,int $id,string $original,string $root,string $effective):array
    {
        $document=$root;$corrections=[];$terminal=false;
        if($history===[])throw SifException::conflict('Missing corrected fiscal history');
        foreach($history as $uuid=>$proof){
            if($terminal||!is_string($uuid)||$uuid===$root
                ||($proof['schema']??null)!=='UC004_MEMBER_CORRECTION_V1'
                ||($proof['original']??null)!==$root
                ||!in_array($proof['mode']??null,['DIFERENCIES','SUBSTITUCIO'],true)
                ||($proof['before'][$id]??null)!==$original||($proof['after'][$id]??null)!==$original)
                throw SifException::conflict('Corrected residual member requires reconciliation');
            $corrections[]=$uuid;
            if($proof['mode']==='SUBSTITUCIO'){$terminal=true;$document=$uuid;}
        }
        if($effective!==$document)throw SifException::conflict('Corrected residual fiscal identity changed');
        return $corrections;
    }

    public static function assertReceiptLots(array $plan,array $members,array $lots):void
    {
        $expected=[];foreach($plan as $part)$expected[$part['id_insc']]=$part['amount'];
        $actual=[];
        foreach($lots as $lot){
            $id=(int)$lot['ID_INSC_DESTI'];
            if(!isset($expected[$id])||isset($actual[$id])||(int)$lot['ID_FACTURA_LINIA']!==(int)$members[$id]['ID'])
                throw SifException::conflict('Invoice receipt has foreign or duplicate member lot');
            $actual[$id]=$lot['IMPORT'];
        }
        ksort($expected);ksort($actual);
        if($actual!==$expected)throw SifException::conflict('Invoice receipt member amounts differ');
    }

    public static function forClaim(PDO $db,int $id,int $requested,?int $contract=null,?int $paid=null,?int $idpag=null):?array
    {
        if(getenv('SIF_ENV')!=='development')return null;
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN']],$db->inTransaction());
        if(count($claims)!==1)return null;
        $a=self::settled($db,$claims[0]['UUID_FACTURA'],$id,$idpag);
        if($a===null)return null;
        if($requested!==$a['remainder']||($contract!==null&&$contract!==$a['contract'])||($paid!==null&&$paid!==$a['covered']))
            throw SifException::conflict('Only the exact uncovered balance may be paid');
        return $a;
    }

    /** Native CURS legacy projection cannot sum by IDPAG alone: the first
     * receipt has invoice identity only. Count both exact attributed lots. */
    public static function projectedTotal(PDO $db,int $id,int $idpag,string $newInvoice,int $contract):?int
    {
        if(getenv('SIF_ENV')!=='development')return null;
        $roots=InvoicePaymentLinkService::rows($db,"SELECT DISTINCT i.SOURCE_ID FROM redsys_payment_intent i
            JOIN fact_rels r ON r.UUID_FACTURA=i.SOURCE_ID
            WHERE i.SOURCE_TYPE='INVOICE_COLLECTION' AND r.SOURCE_TYPE='INSCRIPCIO' AND r.RELATION_TYPE='ORIGIN'
            AND r.SOURCE_ID=? AND i.SOURCE_ID<>?",[(string)$id,$newInvoice]);
        if(!$roots)return null;
        if(count($roots)!==1)throw SifException::conflict('Multiple invoice collection families');
        $a=self::settled($db,$roots[0]['SOURCE_ID'],$id,$idpag);
        if($a===null)throw SifException::conflict('Unqualified invoice collection and course receipt');
        if($contract!==$a['contract'])throw SifException::conflict('Residual projection contract changed');
        // paidByMember already proves ALL historic root lots, including
        // receipts shared with other members. Never count the whole invoice.
        $source=InvoicePaymentLinkScope::projectionFundSource($db,$a['invoice']);
        $funds=InvoicePaymentLinkService::rows($db,"SELECT m.UUID_PAYMENT,m.UUID_FACTURA,m.IMPORT,m.MOVEMENT_TYPE,m.CURRENCY,
            p.ESTAT,p.TIPUS_MOVIMENT,p.IDPAG,p.IMPORT AS RECEIPT_AMOUNT,a.IMPORT_ASSIGNAT
            FROM ".$source." m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=m.UUID_FACTURA
            WHERE (m.ID_INSC_DESTI=? OR m.ID_INSC_ORIGEN=?) AND (m.UUID_FACTURA IS NULL OR m.UUID_FACTURA<>?)",[$id,$id,$a['invoice']]);
        $all=InvoicePaymentLinkService::rows($db,"SELECT UUID_MOVEMENT FROM ".$source." WHERE (ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?) AND (UUID_FACTURA IS NULL OR UUID_FACTURA<>?)",[$id,$id,$a['invoice']]);
        if(count($funds)!==1||count($all)!==1)throw SifException::conflict('Residual projection requires the exact new receipt lot');
        $f=$funds[0];$expected=InvoicePaymentLinkService::money($a['remainder']);
        if($f['UUID_FACTURA']!==$newInvoice||(int)$f['IDPAG']!==$idpag
            ||$f['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$f['CURRENCY']!=='EUR'||$f['ESTAT']!=='CONFIRMED'
            ||$f['TIPUS_MOVIMENT']!=='CHARGE'||$f['IMPORT']!==$expected||$f['RECEIPT_AMOUNT']!==$expected||$f['IMPORT_ASSIGNAT']!==$expected)
            throw SifException::conflict('Residual projection funds disagree');
        return $contract;
    }

    /** No new issue based on untrusted amounts: require same signed native
     * intent and entire remainder, and re-check the preceding collected F1. */
    public static function forIssue(PDO $db,array $payload):?array
    {
        $p=$payload['payment']??[];$r=$payload['relations']??[];
        if(count($r)!==1||($r[0]['source_type']??null)!=='INSCRIPCIO'||($p['method']??null)!=='REDSYS'
            ||($payload['source_channel']??null)!=='REDSYS')return null;
        $id=(int)$r[0]['source_id'];$idpag=(int)($p['idpag']??0);
        if(getenv('SIF_ENV')!=='development'||(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,$r,true)===[])return null;
        $order=$p['ds_order']??'';
        $intent=InvoicePaymentLinkService::one($db,"SELECT * FROM redsys_payment_intent WHERE DS_ORDER=? AND SOURCE_TYPE='CURS' AND STATUS='PENDING' FOR UPDATE",[$order]);
        if(!$intent||(int)$intent['SOURCE_ID']!==$id||(int)$intent['IDPAG']!==$idpag)return null;
        $f=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $c=static function(mixed $v):int {
            if(!is_string($v)||!preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$v,$m))throw SifException::conflict('Invalid residual amount');
            return (int)$m[1]*100+(int)$m[2];
        };
        $requested=$c($p['amount']??null);
        $a=self::forClaim($db,$id,$requested,$c($f['payment']['contract_total']??null),$c($f['payment']['paid_before']??null),$idpag);
        if($a===null)return null;
        if($intent['EXPECTED_AMOUNT']!==$p['amount']||($payload['totals']['total']??null)!==$p['amount']
            ||($f['payment']['before_payment_invoice_uuid']??null)!==null||($payload['course_receipt_existing_allocations']??[])!==[])
            throw SifException::conflict('Residual issuance does not match frozen native receipt');
        if($a['effective_document']!==$a['invoice']) {
            // Validate the effective recipient again inside atomic issuance.
            // Neither the old recipient nor a new payer can override it.
            (new CourseInstallmentBillingContinuityGuard())->check($db,$id,$idpag,$payload['billing']??[]);
        }
        return $a;
    }
}
