<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use DomainException;

/**
 * #2008 private producer: compose the exact administrative approval
 * from the locked intention and two independently signed source proofs.
 * The product is NOT an approval until the separate authority signs it.
 * No signing key, fiscal document, monetary mutation or permission grant here.
 */
final class EnrollmentCancellationApprovalProducer
{
    private static function guard(bool $valid,string $reason='REVIEW: invalid cancellation accreditation input'):void
    {
        if (!$valid) throw new DomainException($reason);
    }

    private static function keys(array $value,array $keys):bool
    {
        return count($value)===count($keys) && array_diff($keys,array_keys($value))===[];
    }

    private static function ref(mixed $v):bool
    {
        return is_string($v) && trim($v)===$v && $v!=='' && strlen($v)<=160
            && !preg_match('/[\\x00-\\x1f\\x7f]/',$v);
    }

    /** The authority explicitly supplies fiscal references, retained/released
     * amount, allocation and real grants. None of those is inferred from a
     * requested refund, an unsigned receipt candidate, or the current payer. */
    public static function assemble(array $packet,array $pair,array $selection,string $actorName,
        \Closure $authority,\Closure $display):array
    {
        self::guard(($packet['schema']??null)==='CANCELLATION_APPROVAL_CONTEXT/1'
            && ($packet['status']??null)==='INDEPENDENT_APPROVAL_REQUIRED'
            && self::keys($pair,['quote','quote_signature','owners','owners_signature'])
            && self::keys($selection,['context','accredited_by','fiscal','disposition','parts','grants'])
            && is_array($selection['context']) && is_array($packet['context']??null)
            && EnrollmentCancellationPreviewService::sameSnapshot($selection['context'],$packet['context'])
            && self::ref($actorName) && is_array($packet['draft_decision']??null));
        foreach ($pair as $value) self::guard(is_string($value));
        $context=$packet['context'];
        $decision=$packet['draft_decision'];
        $source=array_intersect_key($context,array_flip(['enrollment_id','idpag','state','price_cents','payment_cents']));
        $signed=TransitionalEnrollmentSignedEvidence::forCancellation(
            $pair['quote'],$pair['quote_signature'],$pair['owners'],$pair['owners_signature']);
        $proof=$signed->approvalInputs($context);
        self::guard(TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$proof['quote'])!==null
            && $decision['paid']===$source['payment_cents']
            && $decision['request_id']===$context['request_id']
            && $decision['enrollment_id']===$context['enrollment_id']);
        $paid=$source['payment_cents'];
        $review=PendingRefundCases::cancellationDecision($decision['choice'],$paid,$decision['refund']);
        self::guard($decision['hold']===($review? $paid:0) && $decision['keep']===($review?0:$paid-$decision['refund']));
        $fiscal=$selection['fiscal'];
        $parts=$selection['parts']; $grants=$selection['grants'];
        self::guard(is_array($fiscal) && is_array($parts) && is_array($grants)
            && array_diff(array_keys($fiscal),['request_id','fiscal_action','uuid_original','uuid_rectifying_invoice',
                'classification_event_uuid','coverage','rectification_amounts'])===[]
            && ($fiscal['request_id']??null)===$context['request_id']
            && in_array($fiscal['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
            && self::ref($fiscal['uuid_original']??null) && self::ref($fiscal['classification_event_uuid']??null)
            && array_key_exists('uuid_rectifying_invoice',$fiscal)
            && ($fiscal['fiscal_action']==='NO_FISCAL_EFFECT' ? $fiscal['uuid_rectifying_invoice']===null
                : self::ref($fiscal['uuid_rectifying_invoice'])));
        // Validate document identity against the locked packet now; the
        // owner revalidates UC-074 and all document lines before reservation.
        $docs=[];
        foreach ($packet['documents']??[] as $doc) {
            $id=$doc['uuid_factura']??null;
            self::guard(self::ref($id) && !isset($docs[$id]));
            $docs[$id]=$doc;
        }
        self::guard(isset($docs[$fiscal['uuid_original']]) &&
            ($fiscal['uuid_rectifying_invoice']===null || isset($docs[$fiscal['uuid_rectifying_invoice']])));
        $owner=null;$release=null;$noFunds=null;$receiptScope=null;
        if ($paid===0) {
            self::guard($decision['choice']==='NO_PAYMENT' && $parts===[] && $grants===[]
                && $selection['disposition']===null && $packet['candidate_receipt_scopes']===[]
                && $packet['unresolved_lots']===[] && count($proof['owners'])===2
                && ($proof['owners']['no_funds']??null)===true && self::ref($proof['owners']['evidence_ref']??null)
                && !isset($fiscal['coverage']) && !isset($fiscal['rectification_amounts']));
            $noFunds=$proof['owners']['evidence_ref'];
        } else {
            $candidates=$packet['candidate_receipt_scopes']??null;
            self::guard(is_array($candidates) && $candidates!==[] && $packet['unresolved_lots']===[]);
            $total=0;
            if($proof['owners']===[]){
                $receiptScope=$packet['direct_receipt_scope']??null;
                self::guard(is_array($receiptScope)&&Fac044OriginalTpvReturn::validScope($receiptScope)
                    &&$receiptScope['enrollment_id']===$source['enrollment_id']&&array_keys($candidates)===$receiptScope['lots']);
                foreach($candidates as $scope){
                    self::guard($scope['uuid_payment']===$receiptScope['uuid_payment']&&is_int($scope['remaining_cents'])&&$scope['remaining_cents']>0);
                    $total+=$scope['remaining_cents'];
                }
            }else{
            self::guard(self::keys($proof['owners'],array_keys($candidates)));
            foreach ($candidates as $lot=>$scope) {
                $receipt=$proof['owners'][$lot];
                self::guard(is_array($scope) && is_array($receipt) && ($receipt['verified']??null)===true);
                // Require the precise independently signed anchors including
                // the current managed certificate, not a local replacement.
                foreach ($scope as $field=>$value) {
                    self::guard(array_key_exists($field,$receipt)
                        && EnrollmentCancellationPreviewService::sameSnapshot([$value],[$receipt[$field]]));
                }
                $key=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$scope,$source,null,$receipt);
                self::guard($key!==null && ($owner===null || $owner===$key)
                    && $scope['remaining_cents']<=$paid-$total);
                $owner=$key;
                $total+=$scope['remaining_cents'];
            }
            }
            self::guard($total===$paid && ($owner!==null||$receiptScope!==null));
            $reserved=0;
            foreach ($parts as $lot=>$cents) {
                self::guard(isset($candidates[$lot]) && is_int($cents) && $cents>0
                    && $cents<=$candidates[$lot]['remaining_cents'] && $cents<=$paid-$reserved);
                $reserved+=$cents;
            }
            self::guard($reserved===$decision['refund']+$decision['hold'] && ($reserved>0 || $parts===[]));
            $disposition=$selection['disposition'];
            self::guard(is_array($disposition) && self::keys($disposition,['basis','evidence_ref','obligation_ref',
                'released_cents','protected_cents']) && self::ref($disposition['evidence_ref']??null)
                && $disposition['obligation_ref']===$proof['quote']['evidence_ref']);
            $fiscalContext=array_intersect_key($fiscal,array_flip(['uuid_original','uuid_rectifying_invoice','classification_event_uuid']));
            $releaseContext=array_intersect_key($context,array_flip(['request_id','actor_id','input_hash','source_hash','snapshot_hash']))+$fiscalContext;
            $release=$disposition+['approved'=>true]+$source+$releaseContext;
            // Bind the exact fiscal coverage and rectification amounts; no
            // calculation of them from refund cents or debt.
            if (array_key_exists('coverage',$fiscal)) {
                $coverage=$fiscal['coverage'];
                self::guard(is_array($coverage) && array_is_list($coverage));
                foreach ($coverage as $entry) self::guard(is_array($entry) && count($entry)===3
                    && is_string($entry[0]??null) && is_string($entry[1]??null) && isset($docs[$entry[0]],$docs[$entry[1]]));
                usort($coverage,static fn(array $a,array $b):int=>strcmp($a[0],$b[0]));
                $release['fiscal_coverage_hash']=hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR));
            }
            if (array_key_exists('rectification_amounts',$fiscal)) {
                $amounts=$fiscal['rectification_amounts'];
                self::guard(is_array($amounts) && array_is_list($amounts));
                foreach ($amounts as $entry) self::guard(is_array($entry) && is_string($entry[0]??null));
                usort($amounts,static fn(array $a,array $b):int=>strcmp($a[0],$b[0]));
                $release['rectification_amounts_hash']=hash('sha256',json_encode($amounts,JSON_THROW_ON_ERROR));
            }
            $protected=EnrollmentCancellationWebApproval::approvedProtection($source,$proof['quote'],$release,$releaseContext,$fiscal['fiscal_action']);
            self::guard($protected!==null && $decision['keep']>=min($paid,$protected)
                && ($fiscal['fiscal_action']!=='NO_FISCAL_EFFECT'||$decision['choice']==='KEEP'));
            $coverage=EnrollmentCancellationExecutionService::paidFiscalCoverage($fiscal,$release);
            EnrollmentCancellationExecutionService::approvedRectificationAmounts($fiscal,$release,$coverage);
        }
        ksort($parts,SORT_STRING);
        $plan=['approved'=>true,'actor_id'=>$context['actor_id'],'accredited_by'=>$selection['accredited_by'],
            'idpag'=>$source['idpag'],'state'=>$source['state'],'price_cents'=>$source['price_cents'],
            'owner_key'=>$owner,'decision'=>$decision,'fiscal'=>$fiscal,'release'=>$release,
            'parts'=>$parts,'grants'=>$grants];
        $routes=EnrollmentCancellationRouteAuthority::requiredRoutes($plan);
        self::guard($routes!==null && $authority($plan)===true);
        $manage=$decide=false;
        foreach ($grants as $grant) {$manage=$manage||$grant['manage'];$decide=$decide||$grant['decide'];}
        self::guard(($decision['refund']===0||$manage) && ($decision['hold']===0||$decide)
            && ($decision['refund']+$decision['hold']>0||$grants===[]));
        if($receiptScope!==null)$plan['direct_receipt_scope']=$receiptScope;
        if ($noFunds!==null) $plan['no_funds_ref']=$noFunds;
        $plan['display']=$decision['refund']+$decision['hold']>0?$display():[];
        self::guard(is_array($plan['display']));
        $issued=time(); $expires=min($proof['expires'],$issued+900);
        self::guard($expires>$issued);
        $approval=json_encode(['context'=>$context,'proof'=>['actor_name'=>$actorName,
            'evidence_pair_sha256'=>$proof['evidence_pair_sha256'],'plan'=>$plan],
            'issued'=>$issued,'expires'=>$expires],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        // Preserve the exact bytes for detached external signing.
        return $pair+['approval'=>$approval];
    }

    /** A current INTRANET cancellation action owns the ordinary commercial
     * decision. The exact persisted intention, receipt and fiscal execution
     * are read under UC006's WEB + FLOW locks, not supplied by the browser. */
    public static function operatorQuote(array $source,string $request):array
    {
        return ['enrollment_id'=>$source['enrollment_id'],'idpag'=>$source['idpag'],'state'=>$source['state'],
            'protected_cents'=>$source['price_cents'],'approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION',
            'evidence_ref'=>'INTRA-BAIXA:'.$request];
    }

    /** The native path may reserve only the amount released by an issued
     * rectification of the exclusive original. Classification and linkage
     * are checked separately against the real UC074/UC005 records. */
    public static function operatorRectificationBalance(array $root,array $doc,int $paid,int $price,int $keep):array
    {
        self::guard(in_array($root['estat_factura']??null,['ISSUED','RECTIFIED'],true)
            && ($doc['ESTAT_FACTURA']??null)==='ISSUED','FAC044_OPERATOR_FISCAL_SCOPE');
        $originalTotal=self::cents($root['total']);
        $reduction=-self::cents((string)$doc['TOTAL']);
        self::guard($reduction>0&&$reduction<=$originalTotal&&in_array($originalTotal,[$paid,$price],true),
            'FAC044_OPERATOR_FISCAL_SCOPE');
        $protected=$originalTotal-$reduction;
        self::guard($keep>=min($paid,$protected),'FAC044_OPERATOR_FISCAL_AMOUNT');
        return ['reduction'=>$reduction,'protected'=>$protected];
    }

    public static function operatorPlan(PDO $sif,PDO $web,string $request,int $id,string $actor,string $ticket,
        EnrollmentCancellationRouteAuthority $authority,\Prisma\Sif\Repository\EnrollmentCancellationCaseRepository $cases,
        EnrollmentCancellationSnapshotService $snapshots,bool $courseCancellation=false):array
    {
        if ($courseCancellation) CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        else TransitionalBusinessRuntime::assertIndividualEvidence($sif,$web);
        self::guard($authority->canPrepare($actor));
        $draft=EnrollmentCancellationWebApproval::lockedIntent($web,$request,$id,$actor);
        self::guard(!array_key_exists('final_ticket',$draft['intent'])
            &&array_key_exists('course_cancellation',$draft['intent'])===$courseCancellation
            &&hash_equals(hash('sha256',$request.$draft['input_hash'].$draft['source_hash']),$ticket));
        if($courseCancellation) EnrollmentCancellationWebApproval::assertCourseCancellation($sif,$draft,$request,$id,$actor);
        $case=$cases->findByRequestId($sif,$request,true);
        $source=$draft['source'];$paid=$source['payment_cents'];$price=$source['price_cents'];
        $snapshot=$snapshots->resolve($id);
        $hash=hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
        self::guard(is_array($case)&&$case['ACTOR_ID']===$actor&&(int)$case['ENROLLMENT_ID']===$id
            &&in_array($case['STATE'],['DECISION_REQUIRED','ECONOMIC_FISCAL_APPLIED'],true)
            &&is_int($price)&&is_int($paid)&&$paid>=0&&$paid<=$price);
        self::guard(hash_equals($case['SNAPSHOT_HASH'],$hash),'FAC044_OPERATOR_SNAPSHOT_CHANGED');
        if ($paid===0&&$courseCancellation) {
            $scope=Fac044MassCancellationRectification::unpaidFiscalRoot($sif,$web,$draft,$snapshot,$id);
            $original=$scope['uuid_original'];$rectifying=$scope['uuid_rectifying_invoice'];
            self::guard($rectifying!==null);
            $invoices=new \Prisma\Sif\Repository\InvoiceReadRepository();
            $doc=$invoices->findByUuid($sif,$rectifying);self::guard(is_array($doc));
            $fiscal=['request_id'=>$request,'fiscal_action'=>'RECTIFICATION_COMPLETED','uuid_original'=>$original,
                'uuid_rectifying_invoice'=>$rectifying,'classification_event_uuid'=>self::classificationEvent($sif,$original,$rectifying,$doc)];
            $packet=EnrollmentCancellationApprovalContext::packet($request,$actor,$id,$draft,$snapshot,$hash,[],[]);
            // Reference to the actual locked no-funds proof and authenticated
            // original operator; no external receipt, balance or approval invented.
            $ref='CUR010-NO-FUNDS:'.hash('sha256',json_encode([$request,$actor,$draft['source_hash'],$hash,$fiscal],JSON_THROW_ON_ERROR));
            $plan=['approved'=>true,'actor_id'=>$actor,'accredited_by'=>$actor,'idpag'=>$source['idpag'],
                'state'=>$source['state'],'price_cents'=>$price,'owner_key'=>null,'decision'=>$packet['draft_decision'],
                'fiscal'=>$fiscal,'release'=>null,'parts'=>[],'grants'=>[],'no_funds_ref'=>$ref,'display'=>[]];
            self::guard($authority($plan));
            return $plan;
        }
        self::guard($paid>0&&($snapshot['fund_source']??null)==='ENROLLMENT_FUND_LEDGER'
            &&($snapshot['fund_attribution_review_required']??null)===false
            &&($snapshot['invoice_count']??null)===1,'FAC044_OPERATOR_FUNDS_REVIEW');
        $funds=(new TransitionalEnrollmentFundSnapshot())->read($sif,$id,static fn()=>[
            'web_cents'=>$paid,'protected_cents'=>null,'verified_lots'=>[]]);
        $scope=Fac044OriginalTpvReturn::candidateForSnapshot($sif,$id,$funds);
        if($courseCancellation&&!Fac044NativeDisposition::receiptScope($scope,$id))$scope=null;
        self::guard(($funds['ledger_cents']??null)===$paid&&array_sum($funds['eligible_lots']??[])===$paid,
            'FAC044_OPERATOR_FUNDS_REVIEW');
        $root=$snapshot['fiscal_roots'][0]??[];
        $original=$root['uuid_factura']??null;
        self::guard(CourseReceiptOwnershipJournal::uuid($original)
            &&($root['enrollment_attribution']??null)==='EXCLUSIVE_OR_SINGLE_ENROLLMENT','FAC044_OPERATOR_RECEIPT_SCOPE');
        $historical=null;
        if($scope===null){
            self::guard($courseCancellation&&$draft['intent']['choice']==='REVIEW','FAC044_OPERATOR_RECEIPT_SCOPE');
            $historical=Cur010HistoricalReceiptEvidence::plan($sif,$web,$source,$funds,$original);
        }else self::guard($scope['uuid_factura']===$original,'FAC044_OPERATOR_RECEIPT_SCOPE');
        $invoices=new \Prisma\Sif\Repository\InvoiceReadRepository();
        $rel=$root['rectifications']??[];
        $intent=$draft['intent'];$keep=$intent['keep'];$want=$intent['refund']+$intent['hold'];
        self::guard(is_int($keep)&&is_int($want)&&$keep>=0&&$want>=0&&$keep+$want===$paid);
        $originalTotal=self::cents($root['total']);
        $rectifying=null;$reduction=0;$protected=$price;
        if($rel===[]){
            self::guard($intent['choice']==='KEEP'&&$want===0,'FAC044_OPERATOR_RECTIFICATION_REQUIRED');
            self::guard(($root['estat_factura']??null)==='ISSUED','FAC044_OPERATOR_FISCAL_SCOPE');
            $action='NO_FISCAL_EFFECT';
        }else{
            self::guard(count($rel)===1&&($rel[0]['MODE_RECTIFICACIO']??null)==='DIFERENCIES',
                'FAC044_OPERATOR_FISCAL_SCOPE');
            $rectifying=$rel[0]['UUID_FACTURA_RECTIFICATIVA'];
            $doc=$invoices->findByUuid($sif,$rectifying);
            self::guard(is_array($doc),'FAC044_OPERATOR_FISCAL_SCOPE');
            // The actually issued fiscal difference determines the remaining
            // obligation; the operator can retain more, never return beyond it.
            ['reduction'=>$reduction,'protected'=>$protected]=self::operatorRectificationBalance($root,$doc,$paid,$price,$keep);
            // The new individual partial-return decision preserves precisely
            // the retained part under the original invoice; do not silently
            // convert it to a free balance. Historical applied cases and
            // CUR010's full rectification remain unchanged.
            if(!$courseCancellation&&$case['STATE']==='DECISION_REQUIRED'&&$intent['choice']==='REFUND_PARTIAL')
                self::guard($protected===$keep,'FAC044_OPERATOR_RETENTION_MISMATCH');
            $action='RECTIFICATION_COMPLETED';
        }
        if(!$courseCancellation) Fac044IndividualCancellationRectification::assertAppliedBinding(
            $sif,$actor,$request,$draft,$root,$rectifying);
        $fiscal=['request_id'=>$request,'fiscal_action'=>$action,'uuid_original'=>$original,
            'uuid_rectifying_invoice'=>$rectifying,'classification_event_uuid'=>self::classificationEvent($sif,$original,$rectifying,$doc??null)];
        $candidates=$historical['candidates']??[];$parts=[];$left=$want;
        if($scope!==null)$candidates=self::directCandidates($sif,$scope,$funds);
        foreach($candidates as $lot=>$candidate){
            $take=min($left,$candidate['remaining_cents']);if($take>0){$parts[$lot]=$take;$left-=$take;}
        }
        self::guard($left===0,'FAC044_OPERATOR_FUNDS_REVIEW');
        $packet=EnrollmentCancellationApprovalContext::packet($request,$actor,$id,$draft,$snapshot,$hash,$candidates,[],$scope);
        $context=$packet['context'];
        $release=['basis'=>$protected===0?'APPROVED_CANCELLATION_RELEASE':'APPROVED_CANCELLATION_RETENTION',
            'evidence_ref'=>'INTRA-BAIXA-RELEASE:'.$request,'obligation_ref'=>'INTRA-BAIXA:'.$request,
            'released_cents'=>$price-$protected,'protected_cents'=>$protected,'approved'=>true]+$source
            +array_intersect_key($context,array_flip(['request_id','actor_id','input_hash','source_hash','snapshot_hash']))
            +array_intersect_key($fiscal,array_flip(['uuid_original','uuid_rectifying_invoice','classification_event_uuid']));
        if($rectifying!==null&&$reduction!==$originalTotal){
            $fiscal['rectification_amounts']=[[$original,$reduction]];
            $release['rectification_amounts_hash']=hash('sha256',json_encode($fiscal['rectification_amounts'],JSON_THROW_ON_ERROR));
        }
        $plan=['approved'=>true,'actor_id'=>$actor,'accredited_by'=>$actor,'idpag'=>$source['idpag'],
            'state'=>$source['state'],'price_cents'=>$price,'owner_key'=>$historical['owner_key']??null,'decision'=>$packet['draft_decision'],
            'fiscal'=>$fiscal,'release'=>$release,'parts'=>$parts,'grants'=>$want>0?$authority->refundGrants($actor,$courseCancellation):[],
            'display'=>$want>0?self::display($sif,$web,$draft,$snapshot,$packet):[]];
        if($scope!==null)$plan['direct_receipt_scope']=$scope;
        if($historical!==null)$plan['historical_receipts']=true;
        self::guard($authority($plan));
        self::guard(EnrollmentCancellationWebApproval::approvedProtection($source,self::operatorQuote($source,$request),
            $release,$release,$action)===$protected);
        return $plan;
    }

    private static function classificationEvent(PDO $sif,string $original,?string $rectifying,?array $doc):string
    {
        // Select the real fiscal decision of the issued rectification, not a
        // classification inferred from its type or a newly fabricated event.
        $invoices=new \Prisma\Sif\Repository\InvoiceReadRepository();
        $decisions=new \Prisma\Sif\Repository\FiscalCorrectionDecisionRepository();
        $q=$sif->prepare("SELECT UUID_EVENT FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'
            AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND RESULT IN ('SUCCEEDED','REUSED')
            ORDER BY ID DESC LIMIT 100");
        $q->execute([$original]);$events=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $event){
            $approved=$decisions->findApprovedByUuid($sif,$event);
            try{
                if($rectifying===null){
                    (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($approved,$original);
                }else{
                    $execution=$invoices->findRectificationExecutionByDecisionEvent($sif,$event);
                    if(($execution['RESOURCE_ID']??null)!==$rectifying)continue;
                    (new CancellationRectificationEvidenceGuard())->assertApproved($approved,$original,$doc,'DIFERENCIES');
                }
                $events[]=$event;
            }catch(\Prisma\Sif\Exception\SifException){}
        }
        self::guard(count($events)===1,'FAC044_OPERATOR_CLASSIFICATION_REQUIRED');
        return $events[0];
    }

    /** Verify the cited immutable UC-074 decisions prior to handing a plan
     * to the signing authority, using the existing guards; the execution
     * owner repeats all fiscal and monetary checks before any reservation. */
    public static function checkFiscal(PDO $sif,array $fiscal):void
    {
        self::guard($sif->inTransaction());
        $invoices=new \Prisma\Sif\Repository\InvoiceReadRepository();
        $decisions=new \Prisma\Sif\Repository\FiscalCorrectionDecisionRepository();
        $coverage=$fiscal['coverage']??[[$fiscal['uuid_original'],$fiscal['uuid_rectifying_invoice'],$fiscal['classification_event_uuid']]];
        self::guard(is_array($coverage) && array_is_list($coverage) && count($coverage)>0 && count($coverage)<=49);
        foreach ($coverage as $entry) {
            self::guard(is_array($entry) && array_is_list($entry) && count($entry)===3);
            [$original,$rectifying,$event]=$entry;
            self::guard(self::ref($original) && self::ref($event));
            $approved=$decisions->findApprovedByUuid($sif,$event);
            if ($fiscal['fiscal_action']==='NO_FISCAL_EFFECT') {
                self::guard($rectifying===null && count($coverage)===1);
                (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($approved,$original);
                continue;
            }
            self::guard(self::ref($rectifying));
            $relations=array_values(array_filter($invoices->findRectifications($sif,$original),
                static fn(array $r):bool=>($r['UUID_FACTURA_RECTIFICADA']??null)===$original
                    && ($r['UUID_FACTURA_RECTIFICATIVA']??null)===$rectifying));
            self::guard(count($relations)===1 && ($relations[0]['MODE_RECTIFICACIO']??null)==='DIFERENCIES');
            $invoice=$invoices->findByUuid($sif,$rectifying);
            self::guard(is_array($invoice));
            (new CancellationRectificationEvidenceGuard())->assertApproved($approved,$original,$invoice,$relations[0]['MODE_RECTIFICACIO']);
        }
    }

    /** The same locked receipt projection for AL012's pre-issue check
     * and the final V5 handoff. No new receipt or ownership evidence. */
    public static function directCandidates(PDO $sif,array $scope,array $funds):array
    {
        $charge=Fac044OriginalTpvReturn::lockedReceipt($sif,$scope['uuid_payment']);
        $candidates=[];
        foreach($scope['lots'] as $lot)$candidates[$lot]=['uuid_payment'=>$scope['uuid_payment'],
            'confirmed_charge_cents'=>$scope['confirmed_charge_cents'],'remaining_cents'=>$funds['eligible_lots'][$lot],
            'receipt_reference'=>$scope['ds_order']??$charge['REFERENCIA_BANCARIA']];
        return $candidates;
    }

    /** V5 display derives from the locked enrollment + its actual documents
     * and certified physical receipts. No identity derived from the invoice
     * recipient, no browser-provided labels and no available balance. */
    public static function display(PDO $sif,PDO $web,array $draft,array $snapshot,array $packet):array
    {
        self::guard($sif->inTransaction() && $web->inTransaction());
        $id=$draft['source']['enrollment_id'];
        $q=$web->prepare('SELECT NOM,COGNOMS,DNI,`ANY`,CURS,MES,Grup,CORREU FROM inscripcions WHERE ID=? FOR UPDATE');
        $q->execute([$id]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::guard(count($rows)===1);
        $r=$rows[0];$mail=$draft['intent']['mail'];
        self::guard(hash_equals($mail['student_hash'],hash('sha256',json_encode([$r['NOM'],$r['COGNOMS'],$r['CORREU'],$r['Grup']],JSON_THROW_ON_ERROR))));
        $code=$r['ANY'].$r['CURS'].$r['MES'];
        $q=$web->prepare('SELECT c.NOM_CURS AS TITOL,c.DATAI FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA WHERE c.ID_CURS=? AND a.AULA=? LIMIT 2');
        $q->execute([$code,$r['Grup']]);$course=$q->fetchAll(PDO::FETCH_ASSOC);
        self::guard(count($course)===1 && $course[0]['TITOL']===$mail['course']['TITOL'] && $course[0]['DATAI']===$mail['course']['DATAI']);
        $invoices=[];$numbers=[];
        foreach ($snapshot['invoices'] as $doc) {
            self::guard(self::ref($doc['num_visible']??null));
            $numbers[$doc['uuid_factura']]=$doc['num_visible'];
        }
        $invoiceReader=new \Prisma\Sif\Repository\InvoiceReadRepository();
        foreach ($snapshot['invoices'] as $doc) {
            $related=$doc['rectifies'][0]['UUID_FACTURA_RECTIFICADA']??null;
            $invoice=$invoiceReader->findByUuid($sif,$doc['uuid_factura']);
            self::guard(is_array($invoice) && self::ref($invoice['TIPUS_FACTURA']??null));
            $invoices[]=['number'=>$numbers[$doc['uuid_factura']],'type'=>$invoice['TIPUS_FACTURA'],
                'related'=>$related===null?null:($numbers[$related]??null),
                'cents'=>self::cents($doc['total'])];
        }
        $charges=[];
        foreach ($packet['candidate_receipt_scopes'] as $scope) {
            $payment=$scope['uuid_payment'];
            if (isset($charges[$payment])) continue;
            $q=$sif->prepare("SELECT METODE,DATA_MOVIMENT,IMPORT FROM payment_transaction
                WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE' FOR UPDATE");
            $q->execute([$payment]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            self::guard(count($rows)===1 && self::cents((string)$rows[0]['IMPORT'])===$scope['confirmed_charge_cents']
                && self::ref($rows[0]['METODE']??null) && self::ref($scope['receipt_reference']??null));
            $charges[$payment]=['reference'=>$scope['receipt_reference'],'owner'=>isset($packet['direct_receipt_scope'])?'Cobrament original identificat':'Titular econòmic acreditat',
                'method'=>$rows[0]['METODE'],'cents'=>$scope['confirmed_charge_cents'],'date'=>(string)$rows[0]['DATA_MOVIMENT']];
        }
        $student=trim($r['NOM'].' '.$r['COGNOMS']);
        self::guard($student!=='' && trim($r['DNI'])!=='' && trim($code)!=='' && trim($course[0]['TITOL'])!=='');
        return ['student'=>$student,'dni'=>$r['DNI'],'course'=>$course[0]['TITOL'],'course_code'=>$code,
            'invoices'=>$invoices,'charges'=>array_values($charges),'reason'=>$draft['intent']['reason']];
    }

    private static function cents(string $value):int
    {
        self::guard(preg_match('/^-?(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D',$value)===1);
        $negative=$value[0]==='-';
        [$euros,$cents]=explode('.',ltrim($value,'-'));
        return ((int)$euros*100+(int)$cents)*($negative?-1:1);
    }
}
