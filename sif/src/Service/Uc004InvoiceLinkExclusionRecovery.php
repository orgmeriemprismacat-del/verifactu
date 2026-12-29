<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal;

/** A source block excludes the original commercial URL; it is not itself
 * an invoice or a bank reservation. An exact INVOICE_COVERAGE block may
 * survive deletion of DEV test data. Preserve it, but never let the mere
 * existence/absence of that block authorize a link or release bank custody.
 * Only an exclusively owned, fully unpaid native original may recover. */
final class Uc004InvoiceLinkExclusionRecovery
{
    public static function assertReusable(PDO $db,array $scope):void
    {
        if(getenv('SIF_ENV')!=='development'||!InvoicePaymentLinkRuntime::enabled()||!$db->inTransaction())
            throw SifException::conflict('UC004 source exclusion recovery unavailable');
        $invoice=$scope['uuid_factura']??'';
        $members=self::members($scope);
        $f=InvoicePaymentLinkService::one($db,'SELECT TOTAL,TIPUS_FACTURA,EMESA_ABANS_COBRAMENT,ESTAT_FACTURA,ESTAT_COBRAMENT,IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$f||$f['TIPUS_FACTURA']!=='F1'||(int)$f['EMESA_ABANS_COBRAMENT']!==1||$f['ESTAT_FACTURA']!=='ISSUED'||$f['ESTAT_COBRAMENT']!=='PENDING'
            ||!GroupedUc004Coverage::isCandidateKey($f['IDEMPOTENCY_KEY'])||ManualLinkedSettlementPolicy::cents($f['TOTAL'])!==$scope['pending_cents'])
            throw SifException::conflict('UC004 source exclusion needs a fully unpaid native original');
        $targets=Uc004MultilineEconomicJournal::discover($db,$invoice);
        if($targets===null||count($targets)!==count($members))
            throw SifException::conflict('UC004 source exclusion requires original member targets');
        foreach($scope['members'] as $m){
            $t=$targets['M:'.$m['id_insc']]??null;
            if(($t['kind']??null)!=='MEMBER'||$t['idpag']!==$m['idpag']||$t['total']!==$m['pending_cents'])
                throw SifException::conflict('UC004 source exclusion differs from the original signed member');
        }
        // This is executed only inside the existing publication transaction,
        // after the full family FLOW/WEB and fiscal/journal checks. Do not
        // accept a prior card attempt even if its status is CANCELLED.
        self::assertAbsent($db,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice]);
        self::assertAbsent($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$invoice,$invoice]);
        // A missing root/link with surviving START/SETTLE evidence is an
        // unknown bank outcome, not a harmless orphan. Its scope was lost;
        // do not infer which enrollment it belonged to. No rows are removed.
        self::assertAbsent($db,"SELECT e.ID FROM invoice_payment_link_event e WHERE e.ACTION_CODE IN ('START','SETTLE') AND
            (NOT EXISTS (SELECT 1 FROM factura f WHERE BINARY f.UUID_FACTURA=BINARY e.UUID_FACTURA)
             OR NOT EXISTS (SELECT 1 FROM invoice_payment_link l WHERE BINARY l.UUID_FACTURA=BINARY e.UUID_FACTURA)) LIMIT 1 FOR UPDATE",[]);
        $foundBlock=false;
        foreach($members as $id=>$idpag){
            $claim=InvoicePaymentLinkService::rows($db,"SELECT UUID_FACTURA FROM invoice_before_payment_coverage WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 2 FOR UPDATE",[(string)$id]);
            if(count($claim)!==1||($claim[0]['UUID_FACTURA']??null)!==$invoice)
                throw SifException::conflict('UC004 source exclusion has no exclusive fiscal claim');
            // Look for both orphan and extant competing roots. A JOIN to
            // factura alone would conceal retained relations after deletion.
            self::assertAbsent($db,"SELECT UUID_FACTURA FROM fact_rels WHERE BINARY UUID_FACTURA<>BINARY ? AND
                (IDPAG=? OR (SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID=?)) LIMIT 1 FOR UPDATE",[$invoice,$idpag,(string)$id]);
            self::assertAbsent($db,"SELECT UUID_FACTURA FROM factura_linia WHERE BINARY UUID_FACTURA<>BINARY ? AND
                SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[$invoice,(string)$id]);
            self::assertAbsent($db,"SELECT UUID_FACTURA FROM commercial_course_invoice_coverage WHERE BINARY UUID_FACTURA<>BINARY ? AND SOURCE_TYPE='CURS' AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[$invoice,(string)$id]);
            self::assertAbsent($db,"SELECT UUID_OPERATION FROM commercial_operation WHERE
                ((UUID_FACTURA IS NOT NULL AND BINARY UUID_FACTURA<>BINARY ?) OR UUID_PAYMENT IS NOT NULL) AND
                ((SOURCE_TYPE='CURS' AND SOURCE_ID=?) OR (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID=?)
                 OR (SOURCE_TYPE='GRUP_INVOICE' AND SOURCE_ID=?) OR (SOURCE_TYPE='PACK_PAYMENT' AND SOURCE_ID LIKE CONCAT(?,'|PACK:%'))) LIMIT 1 FOR UPDATE",
                [$invoice,(string)$id,'ID_INSC:'.$id.'|IDPAG:'.$idpag,'IDPAG:'.$idpag,'IDPAG:'.$idpag]);
            self::assertAbsent($db,"SELECT UUID_FACTURA FROM invoice_payment_link WHERE BINARY UUID_FACTURA<>BINARY ? AND
                (JSON_CONTAINS(JSON_EXTRACT(SCOPE_JSON,'$.members'),JSON_OBJECT('id_insc',CAST(? AS UNSIGNED)))=1
                 OR JSON_CONTAINS(JSON_EXTRACT(SCOPE_JSON,'$.members'),JSON_OBJECT('idpag',CAST(? AS UNSIGNED)))=1
                 OR JSON_UNQUOTE(JSON_EXTRACT(SCOPE_JSON,'$.shared_idpag'))=?) LIMIT 1 FOR UPDATE",[$invoice,$id,$idpag,(string)$idpag]);
            self::assertAbsent($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=?
                OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?)
                OR (SOURCE_TYPE IN ('PACK','GRUP') AND SOURCE_ID=?)
                OR (SOURCE_TYPE='INVOICE_COLLECTION' AND (SOURCE_ID=?
                    OR JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON,'$.invoice_collection.members'),JSON_OBJECT('id_insc',CAST(? AS UNSIGNED)))=1
                    OR JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON,'$.invoice_collection.members'),JSON_OBJECT('idpag',CAST(? AS UNSIGNED)))=1
                    OR JSON_UNQUOTE(JSON_EXTRACT(SNAPSHOT_JSON,'$.invoice_collection.shared_idpag'))=?)) LIMIT 1 FOR UPDATE",
                [$idpag,(string)$id,(string)$idpag,$invoice,$id,$idpag,(string)$idpag]);
            self::assertAbsent($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag]);
            self::assertAbsent($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$id,$id]);
            // Every exclusion under the same IDPAG must have the exact expected
            // original shape, never WITHDRAWAL, COURSE_CHANGE, payer transfer etc.
            $shared=SharedInvoicePaymentLinkScope::isShared($scope);
            $blocks=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,REASON_CODE FROM payment_link_source_block WHERE IDPAG=? FOR UPDATE',[$idpag]);
            if($blocks!==[]&&$blocks!==[['SOURCE_TYPE'=>$shared?$scope['kind']:'CURS','SOURCE_ID'=>(string)($shared?$idpag:$id),'REASON_CODE'=>'INVOICE_COVERAGE']])
                throw SifException::conflict('UC004 source exclusion has another cancellation owner');
            if($blocks!==[])$foundBlock=true;
        }
        if(!$foundBlock)throw SifException::conflict('UC004 source exclusion disappeared during recovery');
        // The existing exclusion is deliberately NOT changed. The new link
        // still needs its normal INSERT/event and authoritative checkout proof.
    }

    /** Pure supported scope boundary, before any custody reads. */
    public static function members(array $scope):array
    {
        $invoice=$scope['uuid_factura']??null;$kind=$scope['kind']??null;
        if(!is_string($invoice)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$invoice)
            ||($scope['fiscal_document']??$invoice)!==$invoice||($scope['replacement_preflight_ready']??null)!==true
            ||($scope['bank_review_required']??null)!==false||!empty($scope['partial_coverage'])||!empty($scope['historical_lots'])
            ||!empty($scope['shared_prior_receipts'])||!is_int($scope['pending_cents']??null)||$scope['pending_cents']<=0
            ||(!in_array($kind,[Uc004MultilineInvoiceLinkScope::KIND,'PACK','GRUP'],true)))
            throw SifException::conflict('UC004 source exclusion is not a complete native original');
        $shared=SharedInvoicePaymentLinkScope::isShared($scope);
        if($shared&&(($scope['shared_native']??null)!==true||!is_array($scope['shared_invoices']??null)||count($scope['shared_invoices'])!==1
            ||($scope['shared_invoices'][0]['uuid_factura']??null)!==$invoice||($scope['shared_invoices'][0]['allocated_before']??null)!=='0.00'))
            throw SifException::conflict('UC004 shared exclusion requires one unpaid native original');
        if(!is_array($scope['members']??null)||!array_is_list($scope['members']))throw SifException::conflict('UC004 invalid original member scope');
        $out=[];$idpags=[];$total=0;
        foreach($scope['members'] as $m){
            $id=$m['id_insc']??null;$idpag=$m['idpag']??null;$pending=$m['pending_cents']??null;
            if(!is_int($id)||$id<1||isset($out[$id])||!is_int($idpag)||$idpag<1||!is_int($pending)||$pending<=0
                ||($m['bank_review_required']??null)!==false||isset($m['original_pending_cents'])||!empty($m['shared_paid_before_cents'])
                ||isset($m['corrected_net_cents'])||($shared?$idpag!==($scope['shared_idpag']??null):isset($idpags[$idpag]))
                ||$pending>$scope['pending_cents']-$total)
                throw SifException::conflict('UC004 source exclusion member is not fully pending');
            $out[$id]=$idpag;$idpags[$idpag]=true;$total+=$pending;
        }
        if($out===[]||$total!==$scope['pending_cents'])throw SifException::conflict('UC004 source exclusion has non-member or uncovered debt');
        ksort($out,SORT_NUMERIC);return $out;
    }
    private static function assertAbsent(PDO $db,string $sql,array $args):void
    {
        if(InvoicePaymentLinkService::rows($db,$sql,$args)!==[])
            throw SifException::conflict('UC004 source exclusion has competing fiscal or bank evidence');
    }
}
