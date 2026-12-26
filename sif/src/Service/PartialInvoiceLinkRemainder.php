<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

/** Sequential ordinary CURS remainder. Existing invoice must be completely
 * collected by its own terminal before a new F1 can cover the uncovered part.
 * No inferred historical attribution or simultaneous bank authorizations. */
final class PartialInvoiceLinkRemainder
{
    public static function amounts(array $scope,int $id,int $idpag):?array
    {
        if(isset($scope['kind'])||count($scope['members']??[])!==1)return null;
        $m=$scope['members'][0];
        $covered=$m['pending_cents']??null;$contract=$m['original_pending_cents']??null;
        if(($m['id_insc']??null)!==$id||($m['idpag']??null)!==$idpag
            ||!is_int($covered)||!is_int($contract)||$covered<=0||$contract<=$covered
            ||($scope['pending_cents']??null)!==$covered)return null;
        return ['covered'=>$covered,'contract'=>$contract,'remainder'=>$contract-$covered];
    }

    /** Evidence of the exact settled link and member. Caller owns the
     * enrollment mutex; projection uses a fresh committed SIF snapshot. */
    public static function settled(PDO $db,string $invoice,int $id,?int $idpag=null,bool $requireProcessed=true):?array
    {
        if(getenv('SIF_ENV')!=='development')return null;
        $suffix=$db->inTransaction()?' FOR UPDATE':'';
        $row=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?'.$suffix,[$invoice]);
        if(!$row)return null;
        $scope=json_decode($row['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
        $idpag??=$scope['members'][0]['idpag']??0;
        $a=self::amounts($scope,$id,$idpag);
        if($a===null)return null;
        if($row['STATE']!=='SETTLED'||($scope['uuid_factura']??null)!==$invoice)
            throw SifException::conflict('Pay the covered invoice before the uncovered remainder');
        $members=GroupedUc004Coverage::readAll($db,$invoice,$db->inTransaction(),false,true);
        $m=$members[$id]??null;
        if(count($members)!==1||!$m||isset($m['ORIGINAL_TOTAL'])||(int)$m['IDPAG']!==$idpag
            ||(int)$m['ID']!==$scope['members'][0]['line_id']||$m['TOTAL']!==InvoicePaymentLinkService::money($a['covered'])
            ||GroupedUc004Coverage::paidByMember($db,$invoice,$members,$db->inTransaction())[$id]!==$a['covered'])
            throw SifException::conflict('Partial fiscal capacity changed');
        $receipt=InvoicePaymentLinkService::one($db,"SELECT p.UUID_PAYMENT,i.SNAPSHOT_JSON
            FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
            JOIN redsys_payment_intent i ON i.DS_ORDER=p.DS_ORDER
            JOIN redsys_notifications n ON n.DS_ORDER=i.DS_ORDER
            WHERE p.UUID_PAYMENT=? AND p.DS_ORDER=? AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.IDPAG IS NULL AND p.IMPORT=? AND a.UUID_FACTURA=? AND a.IMPORT_ASSIGNAT=p.IMPORT
            AND i.SOURCE_TYPE='INVOICE_COLLECTION' AND i.SOURCE_ID=? AND i.STATUS='PENDING'
            AND i.EXPECTED_AMOUNT=p.IMPORT AND n.STATUS='VALIDATED' AND n.SIGNATURE_VALID=1 AND n.IMPORT=p.IMPORT".$suffix,
            [$row['UUID_PAYMENT'],$row['DS_ORDER'],InvoicePaymentLinkService::money($a['covered']),$invoice,$invoice]);
        $frozen=$receipt?json_decode($receipt['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR):null;
        if(!$receipt||(new PayloadIdempotencyValidator())->calculateHash($frozen['invoice_collection']??[])!==(new PayloadIdempotencyValidator())->calculateHash($scope)||($frozen['public_id']??null)!==$row['PUBLIC_ID']
            ||($frozen['link_version']??null)!==(int)$row['VERSION_NO'])
            throw SifException::conflict('Partial invoice settlement proof unavailable');
        // An approval contradicted by a later signed envelope must never
        // open the second collection route.
        (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$row['DS_ORDER']);
        if($requireProcessed&&!InvoicePaymentLinkService::one($db,"SELECT q.UUID_INTENT FROM redsys_callback_queue q JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            WHERE i.DS_ORDER=? AND q.STATUS='PROCESSED' AND q.UUID_PAYMENT=? AND q.UUID_FACTURA=?".$suffix,
            [$row['DS_ORDER'],$row['UUID_PAYMENT'],$invoice]))throw SifException::conflict('Wait for covered invoice projection');
        return $a+['invoice'=>$invoice,'payment'=>$row['UUID_PAYMENT'],'idpag'=>$idpag];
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
        $funds=InvoicePaymentLinkService::rows($db,"SELECT m.UUID_PAYMENT,m.UUID_FACTURA,m.IMPORT,m.MOVEMENT_TYPE,m.CURRENCY,
            p.ESTAT,p.TIPUS_MOVIMENT,p.IDPAG,p.IMPORT AS RECEIPT_AMOUNT,a.IMPORT_ASSIGNAT
            FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=m.UUID_FACTURA
            WHERE m.ID_INSC_DESTI=? OR m.ID_INSC_ORIGEN=?",[$id,$id]);
        if(count($funds)!==2)throw SifException::conflict('Residual projection requires two exact receipt lots');
        $seen=[];
        foreach($funds as $f){
            $old=$f['UUID_FACTURA']===$a['invoice'];
            $expected=InvoicePaymentLinkService::money($old?$a['covered']:$a['remainder']);
            if(isset($seen[$f['UUID_FACTURA']])||(!$old&&$f['UUID_FACTURA']!==$newInvoice)
                ||($old?($f['UUID_PAYMENT']!==$a['payment']||$f['IDPAG']!==null):(int)$f['IDPAG']!==$idpag)
                ||$f['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$f['CURRENCY']!=='EUR'||$f['ESTAT']!=='CONFIRMED'
                ||$f['TIPUS_MOVIMENT']!=='CHARGE'||$f['IMPORT']!==$expected||$f['RECEIPT_AMOUNT']!==$expected||$f['IMPORT_ASSIGNAT']!==$expected)
                throw SifException::conflict('Residual projection funds disagree');
            $seen[$f['UUID_FACTURA']]=true;
        }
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
        return $a;
    }
}
