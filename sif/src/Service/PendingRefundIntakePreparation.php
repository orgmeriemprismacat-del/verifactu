<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Private producer of the two exact *unsigned* FAC044 V2 source documents.
 * It is not the independent commercial or accounting signer. Only the existing
 * signed publisher/consumer can admit a request. No money or case is written.
 */
final class PendingRefundIntakePreparation
{
    private static function requireValid(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 preparation requires verified receipt and available excess');
    }

    /** Read actual SIF/WEB scope under the existing FLOW and projection guard.
     * `decision` is a proposed independently reviewed commercial decision.
     * Bank owners are read from the existing approved accounting source, never
     * supplied by the operator or inferred from the payer.
     * Neither can become an approved intake without the two existing signatures.
     * The caller owns both transactions and must roll them back on return/error.
     */
    public static function prepare(PDO $sif,PDO $web,array $decision,array $protection,?int $issued=null):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $id=$decision['enrollment_id']??null;
        self::requireValid(is_int($id) && $id>0 && $id<=2147483647);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
        $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        if (($decision['kind']??null)==='PRICE_REDUCTION') {
            $protection=PendingRefundPriceReductionSource::read($sif,$web,$row,$decision['uuid_payment'],$protection);
        } else {
            self::requireValid(!isset($protection['reduction']));
        }
        $issued??=time();
        self::requireValid($issued<=time() && $issued>time()-900);

        self::requireValid(in_array($row['state'],['0','1','M'],true)
            && TransitionalEnrollmentCommercialEvidence::protectedAmount($row,$protection)!==null);
        $scopes=[];
        // Capture the canonical private approval scope from the *existing*
        // receipt reader after its immutable certificate/coverage checks. The
        // affirmative callback is local to this unsigned export, never passed
        // to an executor or retained as evidence of independent approval.
        $redsys=CourseTermsFundEvidence::verifiedReceiptReader(static function(PDO $s,PDO $w,array $scope) use(&$scopes):bool {
            $lot=$scope['lot_uuid'];
            if (isset($scopes[$lot]) && $scopes[$lot]!==$scope) return false;
            $scopes[$lot]=$scope;
            return true;
        });
        $ownership=static function(PDO $s,PDO $w,string $lot,array $root,array $source,?array $target)
            use($redsys,&$scopes):array {
            if ($target!==null) return [];
            // Reuse #2210's persisted accounting source for the private draft.
            // Verify its exact current file with the same secure custody reader
            // as other FAC044 evidence, before independent signing. It is not
            // accepted as a final approval or made available to a writer.
            $bank=AccountingReceiptOwnership::readPrivateCurrent($s,$w,$lot,$root,$source);
            if ($bank===null) return $redsys($s,$w,$lot,$root,$source);
            if ($bank===[] || !is_string($bank['owner_key']??null) || !is_string($bank['evidence_ref']??null)) return [];
            // FAC044 uses its stricter claim/reference and physical allocation
            // contract. A migrated record without bank attribution stays REVIEW.
            $scope=PendingRefundBankReceiptEvidence::scope($s,$lot,$root,$source,$bank['owner_key'],$bank['evidence_ref']);
            $scopes[$lot]=$scope;
            return $scope;
        };
        $commercial=new TransitionalEnrollmentCommercialEvidence($web,
            static fn(PDO $s,PDO $w,array $actual):array=>$actual===$row?$protection:[], $ownership);
        $reader=new TransitionalEnrollmentFundSnapshot();
        $snapshot=$reader->read($sif,$id,$commercial);
        $held=(new PendingRefundCases($sif))->reservations($id);
        $inventory=($decision['kind']??null)==='DUPLICATE'?$reader->inspectInvoiceReceipts($sif,$id):[];
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
        return self::documents($decision,$row,$protection,$snapshot,$held,$inventory,$scopes,$issued);
    }

    /** Pure calculation over canonical reads. Derive invoice/line and actual
     * per-lot maximum, never trust them from an operator's input. Require the
     * exact selected original lots and independently protected obligation.
     * The returned document is intentionally unsigned. */
    public static function documents(array $decision,array $row,array $protection,array $snapshot,
        array $held,array $inventory,array $scopes,int $now):array
    {
        $keys=['request_id','case_id','kind','intent','enrollment_id','uuid_payment','duplicate_of','lots','display','grants'];
        self::requireValid(count($decision)===count($keys) && array_diff($keys,array_keys($decision))===[]
            && is_array($decision['lots']) && $decision['lots']!==[] && count($decision['lots'])<=200
            && is_array($decision['grants']) && is_array($decision['display'])
            && ($row['enrollment_id']??null)===$decision['enrollment_id']
            && in_array($row['state']??null,['0','1','M'],true)
            && ($snapshot['web_cents']??null)===($row['payment_cents']??null)
            && TransitionalEnrollmentCommercialEvidence::protectedAmount($row,$protection)!==null
            && ($snapshot['protected_cents']??null)===TransitionalEnrollmentCommercialEvidence::protectedAmount($row,$protection));
        // Reject incomplete presentation data before asking an independent
        // source to sign; the persisted case still validates it at admission.
        $display=$decision['display'];
        foreach (['reference','student','dni','course','course_code'] as $field)
            self::requireValid(is_string($display[$field]??null) && trim($display[$field])!=='');
        foreach (['session_label','requester','reason','notes','payer','beneficiary'] as $field)
            if (isset($display[$field])) self::requireValid(is_string($display[$field])
                && mb_strlen($display[$field])<=($field==='notes'?1500:1000));
        foreach (['charges'=>['reference','owner','method'],'invoices'=>['number','type']] as $group=>$fields) {
            self::requireValid(is_array($display[$group]??null) && array_is_list($display[$group]));
            foreach ($display[$group] as $entry) {
                self::requireValid(is_array($entry) && is_int($entry['cents']??null));
                foreach ($fields as $field) self::requireValid(is_string($entry[$field]??null));
            }
        }
        $view=PendingRefundCases::availabilityForLots($snapshot,$held);
        self::requireValid($view['status']==='CALCULATED');
        $roots=$snapshot['receipt_attributions_by_lot']??[];
        self::requireValid(is_array($roots) && array_diff_key($roots,$scopes)===[] && array_diff_key($scopes,$roots)===[]);
        foreach ($roots as $lot=>$root) {
            self::requireValid(is_array($scopes[$lot])
                && TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$row,null,$scopes[$lot])!==null);
        }
        $invoice=null;$line=null;$requested=0;$eligible=0;$parts=[];
        foreach ($decision['lots'] as $lot=>$cents) {
            $root=$roots[$lot]??[];
            self::requireValid(is_int($cents) && $cents>0
                && $cents<=($view['available_by_lot'][$lot]??0)
                && ($root['uuid_payment']??null)===$decision['uuid_payment']
                && !isset($root['incoming_transfer_uuid'])
                && $cents<= $view['available_cents']-$requested);
            $invoice??=$root['uuid_factura'];$line??=$root['line_id'];
            self::requireValid($invoice===$root['uuid_factura'] && $line===$root['line_id']);
            $requested+=$cents;
            $parts[$lot]=['enrollment_id'=>$decision['enrollment_id'],'cents'=>$cents];
        }
        foreach ($roots as $lot=>$root) {
            if (($root['uuid_payment']??null)===$decision['uuid_payment'] && ($root['uuid_factura']??null)===$invoice
                && ($root['line_id']??null)===$line && !isset($root['incoming_transfer_uuid']))
                $eligible=min($view['available_cents'],$eligible+($view['available_by_lot'][$lot]??0));
        }
        // A duplicate must have another *currently held and verified* original
        // CHARGE on the same enrollment/invoice line, not merely two historical
        // transactions (which could be legitimate instalments or already returned).
        // The independent commercial signer still determines actual duplicity.
        if ($decision['kind']==='DUPLICATE') {
            $other=0;
            foreach ($roots as $lot=>$root) {
                if (($root['uuid_payment']??null)===$decision['duplicate_of'] && ($root['uuid_factura']??null)===$invoice
                    && ($root['line_id']??null)===$line && !isset($root['incoming_transfer_uuid'])) {
                    $other+=max(0,($root['remaining_cents']??0)-($held[$lot]??0));
                }
            }
            $eligible=min($eligible,$other);
        }
        if ($decision['kind']==='PRICE_REDUCTION') {
            self::requireValid(is_int($protection['reduction']['reduction_cents']??null));
            $eligible=min($eligible,$protection['reduction']['reduction_cents']);
        }
        self::requireValid($requested>0 && $requested<=$eligible);
        ksort($parts,SORT_STRING);ksort($scopes,SORT_STRING);
        $approval=$decision;
        $approval['lots']=$parts;
        $approval+=['request_verified'=>true,'uuid_factura'=>$invoice,'line_id'=>$line,
            'eligible_cents'=>$eligible,'requested_cents'=>$requested];
        if ($decision['kind']==='PRICE_REDUCTION') {
            $approval['reduction_ref']=$protection['evidence_ref']??null;
            PendingRefundPriceReductionSource::assertRequest($approval,$protection);
        }
        $actor=null;
        foreach ($approval['grants'] as $grant) {
            if (is_array($grant) && ($grant['manage']??null)===true && is_string($grant['actor_id']??null)) {
                $actor=$grant['actor_id'];break;
            }
        }
        self::requireValid(is_string($actor) && $actor!=='');
        $normalized=PendingRefundDirectRequest::normalize($approval+['actor_id'=>$actor],$decision['enrollment_id'],
            $decision['uuid_payment'],$actor);
        PendingRefundDirectRequest::assertSources($normalized,$snapshot,$inventory);
        $request=json_encode(['schema'=>'FAC044_DIRECT_SOURCE_V2','issued'=>$now,'expires'=>$now+900,
            'approval'=>$approval,'source'=>$row,'protection'=>$protection],JSON_THROW_ON_ERROR);
        $ownership=json_encode(['issued'=>$now,'expires'=>$now+900,'request_sha256'=>hash('sha256',$request),
            'receipts'=>$scopes],JSON_THROW_ON_ERROR);
        return ['status'=>'UNSIGNED_FOR_INDEPENDENT_REVIEW','request_id'=>$decision['request_id'],
            'pair'=>['request'=>$request,'ownership'=>$ownership,'request_signature'=>null,'ownership_signature'=>null]];
    }
}
