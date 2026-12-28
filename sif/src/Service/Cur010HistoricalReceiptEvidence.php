<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Historical receipt evidence for the authenticated CUR010 hold only.
 * Read the existing accounting/provider certificate at its physical origin,
 * then bind it to the actual residual lot. Never create an owner from WEB. */
final class Cur010HistoricalReceiptEvidence
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('CUR010_HISTORICAL_RECEIPT_REVIEW',409);}

    public static function ownership(PDO $sif,PDO $web,string $lot,array $root,array $source,?array $target=null):array
    {
        if($target!==null)return [];
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $id=$source['enrollment_id'];$origin=$root['root_enrollment_id']??null;
        $physical=$root['root_movement_uuid']??null;
        if(!is_int($origin)||$origin<=0||!CourseReceiptOwnershipJournal::uuid($physical)
            ||isset($root['historical_receipt_parts'])||isset($root['compensation_receipt_uuid']))return [];
        $p=InvoicePaymentLinkService::one($sif,'SELECT IDPAG,IMPORT,METODE,SOURCE_CHANNEL FROM payment_transaction
            WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT=\'CHARGE\' AND ESTAT=\'CONFIRMED\' FOR UPDATE',[$root['uuid_payment']]);
        if(!is_array($p)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$p['IDPAG']))return [];
        $originalIdpag=(int)$p['IDPAG'];
        if($origin===$id){
            if($physical!==$lot||$originalIdpag!==$source['idpag']||isset($root['incoming_transfer_uuid']))return [];
        }else{
            // Immutable transfer ancestry is supplied by the locked fund reader.
            // WEB identifies the historical course family, never the payer.
            if(($root['incoming_transfer_uuid']??null)!==$lot||$physical===$lot
                ||!CourseReceiptOwnershipJournal::uuid($root['current_invoice_uuid']??null))return [];
            $old=InvoicePaymentLinkService::one($web,"SELECT IDPAG,DNI,TIPUS_INSC,PAGAMENT,`INSC CURS` AS state
                FROM inscripcions WHERE ID=? FOR UPDATE",[$origin]);
            $current=InvoicePaymentLinkService::one($web,'SELECT DNI FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
            if(!is_array($old)||!is_array($current)||$old['state']!=='C'||$old['TIPUS_INSC']!=='I'
                ||DecimalAmount::cents($old['PAGAMENT'])!==0||(string)$old['IDPAG']!==(string)$originalIdpag
                ||trim((string)$old['DNI'])===''||$old['DNI']!==$current['DNI'])return [];
            if($originalIdpag===$source['idpag']&&!LegacyCourseChangeIdentity::matches($web,$id,$originalIdpag,true))return [];
        }
        $physicalSource=['enrollment_id'=>$origin,'idpag'=>$originalIdpag];
        $physicalRoot=$root;
        unset($physicalRoot['incoming_transfer_uuid'],$physicalRoot['current_invoice_uuid']);
        try {
            // The private accounting reader rechecks its actual persisted record,
            // coverage and validity. An absent accounting certificate is not TPV.
            $proof=AccountingReceiptOwnership::readPrivateCurrent($sif,$web,$physical,$physicalRoot,$physicalSource);
            if($proof===null){
                $reader=CourseTermsFundEvidence::verifiedReceiptReader(static function(PDO $s,PDO $w,array $scope):bool {
                    // Only a current, independently signed managed source.
                    // The canonical resolver verifies custody, history, expiry
                    // and revocation before exposing these exact anchors.
                    $managed=$scope['managed_approval']??null;
                    return is_array($managed)&&hash_equals((string)($managed['proof_reference_hash']??''),
                        hash('sha256',CourseReceiptOwnershipSource::reference($scope['uuid_payment'],$scope['root_enrollment_id'])));
                });
                $proof=$reader($sif,$web,$physical,$physicalRoot,$physicalSource);
            }
            if(!is_array($proof)||TransitionalEnrollmentCommercialEvidence::verifiedOwner($physical,$physicalRoot,$physicalSource,null,$proof)===null)return [];
            $proof['lot_uuid']=$lot;$proof['current_enrollment_id']=$id;$proof['current_idpag']=$source['idpag'];
            return TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof)!==null?$proof:[];
        }catch(\DomainException $e){return [];}
        catch(SifException $e){if(in_array($e->getCode(),[409,422],true))return [];throw $e;}
        finally{CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);}
    }

    /** Backfill only missing enrollment attribution of an already confirmed,
     * fully allocated physical receipt. No payment, fiscal document or cash
     * is created; the canonical reconciliation owns deterministic lot IDs. */
    public static function reconcileMissingLedger(PDO $sif,PDO $web,array $source,array $snapshot,string $request):void
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $id=$source['enrollment_id'];$paid=$source['payment_cents'];$root=$snapshot['fiscal_roots'][0]??[];
        $uuid=$root['uuid_factura']??null;
        self::need($paid>0&&CourseReceiptOwnershipJournal::uuid($uuid)
            &&($snapshot['invoice_count']??null)===1&&($snapshot['fund_source']??null)==='SIF_PAYMENT_ALLOCATION_FALLBACK'
            &&($snapshot['fund_attribution_review_required']??null)===false
            &&($root['enrollment_attribution']??null)==='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
            &&DecimalAmount::cents($root['net_paid'])===$paid
            &&DecimalAmount::cents($snapshot['available_funds'])===$paid);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
        self::need((new PendingRefundCases($sif))->reservations($id)===[]);
        $lines=InvoicePaymentLinkService::rows($sif,'SELECT ID,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$lines[0]['SOURCE_ID']===(string)$id);
        $rows=InvoicePaymentLinkService::rows($sif,"SELECT a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.IMPORT,p.IDPAG,p.ESTAT,p.TIPUS_MOVIMENT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? FOR UPDATE",[$uuid]);
        $total=0;$seen=[];
        foreach($rows as $row){
            $payment=$row['UUID_PAYMENT'];$amount=DecimalAmount::cents($row['IMPORT_ASSIGNAT']);
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&!isset($seen[$payment])&&$amount>0
                &&$row['ESTAT']==='CONFIRMED'&&$row['TIPUS_MOVIMENT']==='CHARGE'
                &&in_array($row['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                &&(string)$row['IDPAG']===(string)$source['idpag']&&DecimalAmount::cents($row['IMPORT'])===$amount);
            $alloc=InvoicePaymentLinkService::rows($sif,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
            self::need(array_column($alloc,'UUID_FACTURA')===[$uuid]);
            $existing=InvoicePaymentLinkService::rows($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
            self::need($existing===[]);$seen[$payment]=true;$total+=$amount;
        }
        self::need($total===$paid&&$rows!==[]);
        $result=(new EnrollmentCancellationFundReconciliationService($sif,new \Prisma\Sif\Repository\InvoiceReadRepository(),
            new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator())))
            ->reconcile($id,[$root],'CANCELLATION|'.$request);
        self::need(DecimalAmount::cents($result['available_funds'])===$paid);
    }

    /** Match current fiscal attribution, not the physical receipt's old invoice. */
    public static function currentInvoice(string $lot,array $root,int $id,bool $historical):?string
    {
        if(isset($root['compensation_receipt_uuid'])||isset($root['historical_receipt_parts']))return null;
        if(($root['root_enrollment_id']??null)===$id&&($root['root_movement_uuid']??null)===$lot
            &&!isset($root['incoming_transfer_uuid']))return CourseReceiptOwnershipJournal::uuid($root['uuid_factura']??null)?$root['uuid_factura']:null;
        if(!$historical||($root['incoming_transfer_uuid']??null)!==$lot
            ||!CourseReceiptOwnershipJournal::uuid($root['root_movement_uuid']??null)||!is_int($root['root_enrollment_id']??null)
            ||$root['root_enrollment_id']<=0||$root['root_movement_uuid']===$lot||$root['root_enrollment_id']===$id
            ||!CourseReceiptOwnershipJournal::uuid($root['current_invoice_uuid']??null))return null;
        return $root['current_invoice_uuid'];
    }

    /** Exact, fully attributed residuals from one independently verified owner.
     * The same evidence reader is reused at reservation time and FAC044 ACK. */
    public static function plan(PDO $sif,PDO $web,array $source,array $funds,string $invoice):array
    {
        $paid=$source['payment_cents'];$id=$source['enrollment_id'];
        $lots=$funds['eligible_lots']??[];$roots=$funds['receipt_attributions_by_lot']??[];
        self::need($paid>0&&($funds['ledger_cents']??null)===$paid&&($funds['receipts_verified']??null)===true
            &&array_sum($lots)===$paid&&$lots!==[]&&count($lots)<=200
            &&array_diff_key($lots,$roots)===[]&&array_diff_key($roots,$lots)===[]);
        $owner=null;$candidates=[];
        foreach($lots as $lot=>$amount){
            $root=$roots[$lot];
            self::need(self::currentInvoice($lot,$root,$id,true)===$invoice&&$root['remaining_cents']===$amount);
            $proof=self::ownership($sif,$web,$lot,$root,$source);
            $key=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof);
            self::need($key!==null&&($owner===null||hash_equals($owner,$key)));$owner=$key;
            $p=InvoicePaymentLinkService::one($sif,"SELECT IMPORT,DS_ORDER,REFERENCIA_BANCARIA,PROVIDER_REF
                FROM payment_transaction WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT='CHARGE' AND ESTAT='CONFIRMED' FOR UPDATE",[$root['uuid_payment']]);
            self::need(is_array($p));
            $ref=$p['DS_ORDER']?:($p['REFERENCIA_BANCARIA']?:($p['PROVIDER_REF']?:$root['uuid_payment']));
            $candidates[$lot]=$proof+['confirmed_charge_cents'=>DecimalAmount::cents($p['IMPORT']),'receipt_reference'=>$ref];
        }
        ksort($candidates,SORT_STRING);
        return ['owner_key'=>$owner,'candidates'=>$candidates];
    }
}
