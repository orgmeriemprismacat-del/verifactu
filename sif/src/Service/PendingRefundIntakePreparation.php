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
        return self::prepareInternal($sif,$web,$decision,$protection,$issued,false);
    }

    /** INTRA operator action, no external document or certificate. The caller
     * acquired FLOW, the shared fence and current route ACL. All amounts,
     * receipts, price and fiscal roots are calculated from the live sources. */
    public static function operatorPlan(PDO $sif,PDO $web,array $cmd,string $actor,string $name,array $grants):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $id=$cmd['enrollment_id'];$payment=$cmd['payment'];$kind=$cmd['kind'];$other=$cmd['duplicate_of'];
        $cents=$cmd['cents'];
        self::requireValid(CourseReceiptOwnershipJournal::uuid($payment)&&is_int($id)&&$id>0
            &&is_int($cents)&&$cents>0&&in_array($kind,['EXCESS','DUPLICATE','PRICE_REDUCTION'],true)
            &&(($kind==='DUPLICATE'&&CourseReceiptOwnershipJournal::uuid($other)&&$other!==$payment)
                ||($kind!=='DUPLICATE'&&$other===null)));
        $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        self::requireValid(in_array($row['state'],['0','1','M'],true)&&is_int($row['price_cents']));
        $q=$web->prepare("SELECT ID FROM inscripcions WHERE ID=? AND TIPUS_DESC<>4
            AND COALESCE(USOC_PAYMENT_MODEL,'')='' AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=?) FOR UPDATE");
        $q->execute([$id,$id]);self::requireValid(count($q->fetchAll(PDO::FETCH_COLUMN))===1);
        $request=self::operatorIdentity('request',$id,$payment);
        $case=self::operatorIdentity('case',$id,$payment);
        // The signed session action and stable live enrollment constitute the
        // commercial input. No fictitious certificate, manual waiver or price change.
        $protection=['enrollment_id'=>$id,'idpag'=>$row['idpag'],'state'=>$row['state'],
            'protected_cents'=>$row['price_cents'],'approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION',
            'evidence_ref'=>'INTRA-FAC044:'.$request];
        $q=$sif->prepare("SELECT a.APPROVAL_ID,a.SOURCE_REF,l.REQUEST_ID FROM uc090_postpayment_commercial_approval a
            JOIN uc090_grant_intake_link l ON l.APPROVAL_ID=a.APPROVAL_ID WHERE a.ID_INSC=? AND a.UUID_PAYMENT=?
            AND a.STATUS='PENDING_FISCAL_REVIEW' AND l.STATUS='BOUND_PENDING_FISCAL' LIMIT 2 FOR UPDATE");
        $q->execute([$id,$payment]);$reductions=$q->fetchAll(PDO::FETCH_ASSOC);
        if($kind==='PRICE_REDUCTION'){
            self::requireValid(count($reductions)===1);
            $a=$reductions[0];
            $protection=PendingRefundPriceReductionSource::read($sif,$web,$row,$payment,
                ['intake_request_id'=>$a['REQUEST_ID'],'approval_id'=>$a['APPROVAL_ID'],'source_ref'=>$a['SOURCE_REF']]);
        }else self::requireValid($reductions===[]);
        $commercial=new TransitionalEnrollmentCommercialEvidence($web,
            static fn(PDO $s,PDO $w,array $actual):array=>$actual===$row?$protection:[],
            static fn():array=>[]);
        $reader=new TransitionalEnrollmentFundSnapshot();
        $snapshot=$reader->read($sif,$id,$commercial);
        try{$scope=Fac044OriginalTpvReturn::read($sif,$id,$snapshot,$payment,true);}
        catch(\DomainException $e){throw new \DomainException('FAC044_OPERATOR_RECEIPT_SCOPE',0,$e);}
        $snapshot['original_tpv_scope']=$scope;
        $held=(new PendingRefundCases($sif))->reservations($id);
        $view=PendingRefundCases::availabilityForLots($snapshot,$held,$scope);
        if($view['status']!=='CALCULATED')throw new \DomainException('FAC044_OPERATOR_BALANCE_REVIEW');
        if($view['available_cents']<$cents)throw new \DomainException('FAC044_OPERATOR_AMOUNT_UNAVAILABLE');
        $parts=[];$left=$cents;
        foreach($scope['lots'] as $lot){
            $take=min($left,$view['available_by_lot'][$lot]??0);
            if($take>0){$parts[$lot]=$take;$left-=$take;}
        }
        self::requireValid($left===0);
        $scopes=[];
        foreach($snapshot['receipt_attributions_by_lot'] as $lot=>$root){
            $receipt=Fac044OriginalTpvReturn::lockedReceipt($sif,$root['uuid_payment']);
            $scopes[$lot]=['uuid_payment'=>$root['uuid_payment'],
                'receipt_reference'=>$receipt['DS_ORDER']?:$receipt['REFERENCIA_BANCARIA'],
                'confirmed_charge_cents'=>\Prisma\Sif\Domain\DecimalAmount::cents($receipt['IMPORT'])];
        }
        $decision=['request_id'=>$request,'case_id'=>$case,'kind'=>$kind,'intent'=>$cmd['intent']??'DECIDE_LATER',
            'enrollment_id'=>$id,'uuid_payment'=>$payment,'duplicate_of'=>$other,'lots'=>$parts,
            'display'=>['reference'=>$request,'reason'=>$cmd['reason'],'requester'=>$name],'grants'=>$grants];
        $decision['display']=self::liveDisplay($sif,$web,$decision,$snapshot,$scopes,false);
        $inventory=$kind==='DUPLICATE'?$reader->inspectInvoiceReceipts($sif,$id):[];
        return self::documents($decision,$row,$protection,$snapshot,$held,$inventory,$scopes,time(),$scope,$actor);
    }

    private static function operatorIdentity(string $purpose,int $id,string $payment):string
    {
        $h=hash('sha256','FAC044-INTRA-V1|'.$purpose.'|'.$id.'|'.$payment);
        return substr($h,0,8).'-'.substr($h,8,4).'-8'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    /** Native UC090 owner: only an effective, independently journalled reduction.
     * The grant roster is supplied by the private evidence owner, not WEB. */
    public static function prepareNativeReduction(PDO $sif,PDO $web,string $approval,array $grants,?int $issued=null):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        self::requireValid(preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$approval)===1);
        $q=$sif->prepare("SELECT a.APPROVAL_ID,a.SOURCE_REF,a.UUID_PAYMENT,a.ID_INSC,l.REQUEST_ID
            FROM uc090_postpayment_commercial_approval a JOIN uc090_grant_intake_link l
            ON l.APPROVAL_ID=a.APPROVAL_ID WHERE a.APPROVAL_ID=? AND a.STATUS='PENDING_FISCAL_REVIEW'
            AND l.STATUS='BOUND_PENDING_FISCAL' LIMIT 2");
        $q->execute([$approval]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)===1 && $rows[0]['APPROVAL_ID']===$approval);
        $a=$rows[0];$id=(int)$a['ID_INSC'];$payment=$a['UUID_PAYMENT'];
        self::requireValid($id>0 && CourseReceiptOwnershipJournal::uuid($payment));
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$id]);
        // The canonical UC090 reader locks and reconstructs the original
        // approval/intake/coverage. Do not treat this selector as evidence.
        $q=$web->prepare("SELECT TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL FROM inscripcions
            WHERE ID=? LIMIT 2 FOR UPDATE");
        $q->execute([$id]);$scope=$q->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($scope)===1 && $scope[0]['TIPUS_INSC']==='I'
            && isset($scope[0]['TIPUS_DESC']) && (string)$scope[0]['TIPUS_DESC']!=='4'
            && trim((string)$scope[0]['USOC_PAYMENT_MODEL'])==='');
        $q=$web->prepare('SELECT USAT FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE');
        $q->execute([$id]);self::requireValid($q->fetchColumn()===false);
        $ref=['intake_request_id'=>$a['REQUEST_ID'],'approval_id'=>$approval,'source_ref'=>$a['SOURCE_REF']];
        $decision=['request_id'=>self::nativeIdentity('request',$id,$payment,$approval),
            'case_id'=>self::nativeIdentity('case',$id,$payment,''),'kind'=>'PRICE_REDUCTION',
            'intent'=>'DECIDE_LATER','enrollment_id'=>$id,'uuid_payment'=>$payment,'duplicate_of'=>null,
            'lots'=>[],'display'=>[],'grants'=>self::nativeGrants($grants)];
        return self::prepareInternal($sif,$web,$decision,$ref,$issued,true);
    }

    /** Committed native UC090 candidates, keyset paging. No decision or grant
     * is inferred by discovery. Occupied direct origins remain excluded even
     * when the original case is closed. */
    public static function nativeReductionCandidates(PDO $sif,string $after=''):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
        self::requireValid($after==='' || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$after)===1);
        $q=$sif->prepare("SELECT a.APPROVAL_ID FROM uc090_postpayment_commercial_approval a
            JOIN uc090_grant_intake_link l ON l.APPROVAL_ID=a.APPROVAL_ID
            WHERE a.STATUS='PENDING_FISCAL_REVIEW' AND l.STATUS='BOUND_PENDING_FISCAL'
            AND BINARY a.APPROVAL_ID>BINARY ? AND NOT EXISTS
              (SELECT 1 FROM pending_refund_case c WHERE c.origin_key=UNHEX(SHA2(CONCAT(
                'DIRECT_REFUND:',a.ID_INSC,':',a.UUID_PAYMENT),256)))
            ORDER BY BINARY a.APPROVAL_ID LIMIT 101");
        $q->execute([$after]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) self::requireValid(is_string($id) && preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$id)===1);
        $more=count($ids)>100;$ids=array_slice($ids,0,100);
        return ['approvals'=>$ids,'next_after'=>$more?end($ids):null];
    }

    public static function nativeIdentity(string $purpose,int $id,string $payment,string $approval):string
    {
        self::requireValid(in_array($purpose,['request','case'],true) && $id>0
            && CourseReceiptOwnershipJournal::uuid($payment));
        $h=hash('sha256',json_encode(['FAC044-UC090-V1',$purpose,$id,$payment,$approval],JSON_THROW_ON_ERROR));
        // Deterministic UUIDv8: independent of the run/renewal time.
        return substr($h,0,8).'-'.substr($h,8,4).'-8'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public static function nativeGrants(array $grants):array
    {
        self::requireValid(array_is_list($grants) && count($grants)>=2 && count($grants)<=100);
        $out=[];$decider=false;
        foreach ($grants as $g) {
            $id=$g['actor_id']??null;
            self::requireValid(is_array($g) && count($g)===3 && is_string($id) && trim($id)===$id
                && $id!=='' && strlen($id)<=100 && !isset($out[$id])
                && is_bool($g['manage']??null) && is_bool($g['decide']??null) && ($g['manage']||$g['decide']));
            if ($id==='svc-fac044-intake') self::requireValid($g['manage'] && !$g['decide']);
            elseif ($g['decide']) $decider=true;
            $out[$id]=['actor_id'=>$id,'manage'=>$g['manage'],'decide'=>$g['decide']];
        }
        self::requireValid(isset($out['svc-fac044-intake']) && $decider);
        ksort($out,SORT_STRING);return array_values($out);
    }

    /** Only an unambiguous single original CHARGE/line may be auto-selected.
     * Multiple payers, transfers, other holds or partial attribution require their owners. */
    public static function nativeReductionLots(array $snapshot,array $held,array $protection,string $payment,?array $originalTpv=null):array
    {
        $view=PendingRefundCases::availabilityForLots($snapshot,$held,$originalTpv);
        $roots=$snapshot['receipt_attributions_by_lot']??[];
        $r=$protection['reduction']??[];
        self::requireValid($held===[] && $view['status']==='CALCULATED' && $roots!==[]
            && is_int($r['reduction_cents']??null) && ($r['payment']??null)===$payment);
        $needed=min($view['available_cents'],$r['reduction_cents']);
        self::requireValid($needed>0);
        ksort($roots,SORT_STRING);$out=[];$left=$needed;
        foreach ($roots as $lot=>$root) {
            self::requireValid(($root['uuid_payment']??null)===$payment
                && ($root['uuid_factura']??null)===($r['invoice']??null)
                && ($root['line_id']??null)===($r['line_id']??null)
                && ($root['root_movement_uuid']??null)===$lot && !isset($root['incoming_transfer_uuid']) && !isset($root['compensation_receipt_uuid']));
            $take=min($left,$view['available_by_lot'][$lot]??0);
            if ($take>0) {$out[$lot]=$take;$left-=$take;}
        }
        self::requireValid($left===0);
        return $out;
    }

    /** Presentation is derived from the same locked individual, charge and
     * selected fiscal root as the proposed authorization. A refund reserve is
     * not the amount of the original receipt. Do not copy identity or fiscal
     * numbers from the commercial input (reason and approval stay its own). */
    private static function liveDisplay(PDO $sif,PDO $web,array $decision,array $snapshot,array $scopes,bool $native):array
    {
        $id=$decision['enrollment_id'];$p=$decision['uuid_payment'];
        self::requireValid(is_array($decision['display']??null) && is_array($decision['lots']??null)
            && $decision['lots']!==[]);
        $q=$web->prepare('SELECT NOM,COGNOMS,DNI,CURS,`ANY`,MES,Grup FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE');
        $q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);self::requireValid(count($rows)===1);$person=$rows[0];
        $code=$person['ANY'].$person['CURS'].$person['MES'];
        // A unique edition can be identified without a classroom; when
        // there are several rows retain the exact historical group discriminator.
        $q=$web->prepare('SELECT NOM_CURS FROM curs WHERE ID_CURS=? LIMIT 2 FOR SHARE');
        $q->execute([$code]);$courses=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($courses)>1) {
            $q=$web->prepare('SELECT c.NOM_CURS FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA
                WHERE c.ID_CURS=? AND a.AULA=? LIMIT 2 FOR SHARE');
            $q->execute([$code,$person['Grup']]);$courses=$q->fetchAll(PDO::FETCH_ASSOC);
        }
        self::requireValid(count($courses)===1);
        $q=$sif->prepare("SELECT UUID_PAYMENT,DS_ORDER,METODE,DATA_MOVIMENT,IMPORT,REFERENCIA_BANCARIA
            FROM payment_transaction WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT='CHARGE' AND ESTAT='CONFIRMED' LIMIT 2 FOR UPDATE");
        $q->execute([$p]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);self::requireValid(count($rows)===1);$charge=$rows[0];
        $gross=\Prisma\Sif\Domain\DecimalAmount::cents($charge['IMPORT']);
        self::requireValid($gross>0);
        $invoiceId=null;$reference=null;
        foreach ($decision['lots'] as $lot=>$amount) {
            $root=$snapshot['receipt_attributions_by_lot'][$lot]??[];
            $scope=$scopes[$lot]??[];
            self::requireValid(($root['uuid_payment']??null)===$p
                && ($scope['uuid_payment']??null)===$p && ($scope['confirmed_charge_cents']??null)===$gross
                && CourseReceiptOwnershipJournal::uuid($root['uuid_factura']??null));
            $invoiceId??=$root['uuid_factura'];
            self::requireValid($invoiceId===$root['uuid_factura']);
            $receipt=$scope['receipt_reference']??($charge['REFERENCIA_BANCARIA']?:$p);
            self::requireValid(is_string($receipt)&&trim($receipt)!=='');
            $reference??=$receipt;
            self::requireValid($reference===$receipt);
        }
        $q=$sif->prepare('SELECT NUM_VISIBLE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR SHARE');
        $q->execute([$invoiceId]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)===1);$invoice=$rows[0];
        $display=$decision['display'];
        if ($native) {
            $display['reference']=$decision['request_id'];
            $display['reason']='Reducció de preu acreditada (UC090)';
        }
        $display['student']=trim($person['NOM'].' '.$person['COGNOMS']);
        $display['dni']=$person['DNI'];
        $display['course']=$courses[0]['NOM_CURS'];
        $display['course_code']=$code;
        $display['session_label']=trim((string)$person['Grup']);
        $display['enrollment_ids']=[$id];
        $display['charges']=[['reference'=>$reference,'owner'=>isset($snapshot['original_tpv_scope'])?'Cobrament original identificat':'Titular econòmic acreditat',
            'method'=>$charge['METODE'],'cents'=>$gross,'date'=>$charge['DATA_MOVIMENT']]];
        $display['invoices']=[['number'=>$invoice['NUM_VISIBLE'],'type'=>$invoice['TIPUS_FACTURA'],'related'=>null,
            'cents'=>\Prisma\Sif\Domain\DecimalAmount::cents($invoice['TOTAL'])]];
        return $display;
    }

    private static function prepareInternal(PDO $sif,PDO $web,array $decision,array $protection,?int $issued,bool $native):array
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
            if ($bank===null) {
                try{return $redsys($s,$w,$lot,$root,$source);}
                catch(\Prisma\Sif\Exception\SifException $e){
                    // An unavailable personal-owner service cannot itself
                    // authorize a debit. Only the subsequent exact capture
                    // read may admit an original-TPV-only request.
                    if($e->getCode()===503)return [];
                    throw $e;
                }
            }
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
        // Test the receipt-only contract before opening any optional personal
        // owner certificate store. The protection still comes from its
        // actual commercial source, never from a browser or a made-up value.
        $receiptOnly=new TransitionalEnrollmentCommercialEvidence($web,
            static fn(PDO $s,PDO $w,array $actual):array=>$actual===$row?$protection:[],
            static fn():array=>[]);
        $snapshot=$reader->read($sif,$id,$receiptOnly);
        $originalTpv=Fac044OriginalTpvReturn::candidate($sif,$id,$snapshot,$decision['uuid_payment']);
        if($originalTpv!==null){
            $snapshot['original_tpv_scope']=$originalTpv;
            $charge=Fac044OriginalTpvReturn::lockedReceipt($sif,$decision['uuid_payment']);
            foreach($originalTpv['lots'] as $lot)$scopes[$lot]=[
                'uuid_payment'=>$originalTpv['uuid_payment'],'receipt_reference'=>$originalTpv['ds_order']??$charge['REFERENCIA_BANCARIA'],
                'confirmed_charge_cents'=>$originalTpv['confirmed_charge_cents']];
        }else $snapshot=$reader->read($sif,$id,$commercial);
        $held=(new PendingRefundCases($sif))->reservations($id);
        $inventory=($decision['kind']??null)==='DUPLICATE'?$reader->inspectInvoiceReceipts($sif,$id):[];
        if ($native) {
            $decision['lots']=self::nativeReductionLots($snapshot,$held,$protection,$decision['uuid_payment'],$originalTpv);
        }
        $decision['display']=self::liveDisplay($sif,$web,$decision,$snapshot,$scopes,$native);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
        return self::documents($decision,$row,$protection,$snapshot,$held,$inventory,$scopes,$issued,$originalTpv);
    }

    /** Pure calculation over canonical reads. Derive invoice/line and actual
     * per-lot maximum, never trust them from an operator's input. Require the
     * exact selected original lots and independently protected obligation.
     * The returned document is intentionally unsigned. */
    public static function documents(array $decision,array $row,array $protection,array $snapshot,
        array $held,array $inventory,array $scopes,int $now,?array $originalTpv=null,?string $operator=null):array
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
        $view=PendingRefundCases::availabilityForLots($snapshot,$held,$originalTpv);
        self::requireValid($view['status']==='CALCULATED');
        $roots=$snapshot['receipt_attributions_by_lot']??[];
        self::requireValid(is_array($roots) && array_diff_key($roots,$scopes)===[] && array_diff_key($scopes,$roots)===[]);
        if($originalTpv!==null) self::requireValid(Fac044OriginalTpvReturn::matches($snapshot,$originalTpv));
        else foreach ($roots as $lot=>$root) {
            self::requireValid(is_array($scopes[$lot])
                && TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$row,null,$scopes[$lot])!==null);
        }
        $invoice=null;$line=null;$requested=0;$eligible=0;$parts=[];
        foreach ($decision['lots'] as $lot=>$cents) {
            $root=$roots[$lot]??[];
            self::requireValid(is_int($cents) && $cents>0
                && $cents<=($view['available_by_lot'][$lot]??0)
                && ($root['uuid_payment']??null)===$decision['uuid_payment']
                && !isset($root['incoming_transfer_uuid']) && !isset($root['compensation_receipt_uuid'])
                && $cents<= $view['available_cents']-$requested);
            $invoice??=$root['uuid_factura'];$line??=$root['line_id'];
            self::requireValid($invoice===$root['uuid_factura'] && $line===$root['line_id']);
            $requested+=$cents;
            $parts[$lot]=['enrollment_id'=>$decision['enrollment_id'],'cents'=>$cents];
        }
        foreach ($roots as $lot=>$root) {
            if (($root['uuid_payment']??null)===$decision['uuid_payment'] && ($root['uuid_factura']??null)===$invoice
                && ($root['line_id']??null)===$line && !isset($root['incoming_transfer_uuid']) && !isset($root['compensation_receipt_uuid']))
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
                    && ($root['line_id']??null)===$line && !isset($root['incoming_transfer_uuid']) && !isset($root['compensation_receipt_uuid'])) {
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
        if($originalTpv!==null) $approval['original_tpv_scope']=$originalTpv;
        $approval+=['request_verified'=>true,'uuid_factura'=>$invoice,'line_id'=>$line,
            'eligible_cents'=>$eligible,'requested_cents'=>$requested];
        if ($decision['kind']==='PRICE_REDUCTION') {
            $approval['reduction_ref']=$protection['evidence_ref']??null;
            PendingRefundPriceReductionSource::assertRequest($approval,$protection);
        }
        $actor=$operator;
        foreach ($approval['grants'] as $grant) {
            if ($actor===null && is_array($grant) && ($grant['manage']??null)===true && is_string($grant['actor_id']??null)) {
                $actor=$grant['actor_id'];break;
            }
        }
        self::requireValid(is_string($actor) && $actor!=='');
        $normalized=PendingRefundDirectRequest::normalize($approval+['actor_id'=>$actor],$decision['enrollment_id'],
            $decision['uuid_payment'],$actor);
        PendingRefundDirectRequest::assertSources($normalized,$snapshot,$inventory,$originalTpv);
        if($operator!==null){
            self::requireValid($originalTpv!==null&&Fac044OriginalTpvReturn::selectedScope($originalTpv));
            return ['approval'=>$approval+['actor_id'=>$operator],'source'=>$row,'protection'=>$protection,'scope'=>$originalTpv];
        }
        $request=json_encode(['schema'=>$originalTpv!==null?'FAC044_DIRECT_SOURCE_V3':'FAC044_DIRECT_SOURCE_V2','issued'=>$now,'expires'=>$now+900,
            'approval'=>$approval,'source'=>$row,'protection'=>$protection],JSON_THROW_ON_ERROR);
        $ownership=json_encode(['issued'=>$now,'expires'=>$now+900,'request_sha256'=>hash('sha256',$request),
            'receipts'=>$originalTpv!==null?[]:$scopes],JSON_THROW_ON_ERROR);
        return ['status'=>'UNSIGNED_FOR_INDEPENDENT_REVIEW','request_id'=>$decision['request_id'],
            'pair'=>['request'=>$request,'ownership'=>$ownership,'request_signature'=>null,'ownership_signature'=>$originalTpv!==null?'':null]];
    }
}
