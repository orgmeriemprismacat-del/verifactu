<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

/**
 * AL012 ordinary confirmed refund (DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01).
 * Only the operator's locked WEB intent can request the actual UC074/UC005
 * issuer. No second fiscal engine, automatic bank return or academic ACK.
 */
final class Fac044IndividualCancellationRectification
{
    private static function need(bool $ok, string $reason='FAC044_OPERATOR_AUTO_RECTIFICATION_REVIEW'):void
    { if (!$ok) throw new \DomainException($reason); }

    /** The returned part is corrected; the retained part stays protected.
     * A paid-only invoice of a partial instalment follows exactly the same
     * rule: the only invoiced amount is the confirmed payment. A pre-issued
     * invoice with unpaid coverage still needs separate fiscal classification.
     * Do not infer the cancellation of a different/unpaid commercial debt. */
    public static function amount(array $intent,int $price,int $original):?int
    {
        $paid=$intent['paid']??null;$refund=$intent['refund']??null;
        $keep=$intent['keep']??null;
        if(!is_int($paid)||!is_int($refund)||!is_int($keep)||$paid<=0||$paid>$price||$original!==$paid
            ||$refund<=0||$refund>$paid||$keep!==$paid-$refund||($intent['hold']??null)!==0)return null;
        return match($intent['choice']??null){
            'REFUND_TOTAL'=>$refund===$paid?$refund:null,
            'REFUND_PARTIAL'=>$refund<$paid?$refund:null,
            default=>null,
        };
    }

    public static function operationKey(string $request):string
    {
        self::need(preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)===1);
        $h=hash('sha256','FAC044-AL012-FISCAL|'.$request);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public static function correctionRequest(string $request,string $uuid,array $draft,int $original):array
    {
        $intent=$draft['intent'];$price=$draft['source']['price_cents'];
        $amount=self::amount($intent,$price,$original);
        self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&$amount!==null&&$amount<=999999999999
            &&preg_match('/^[a-f0-9]{64}$/D',$draft['input_hash']??'')===1
            &&preg_match('/^[a-f0-9]{64}$/D',$draft['source_hash']??'')===1);
        $full=$intent['choice']==='REFUND_TOTAL';
        return ['action'=>'propose_case','operation_request_id'=>self::operationKey($request),
            'uuid_factura'=>$uuid,'cause'=>'RECTIFICATION','source_type'=>'INVOICE_REVIEW','source_id'=>$uuid,
            'business_facts'=>'Baixa individual confirmada AL012 '.$request.' · '.$intent['choice']
                .' · SHA-256 decisió '.$draft['input_hash'].' · font '.$draft['source_hash'],
            'legal_basis'=>$full?'Operació deixada íntegrament sense efecte per devolució total acordada; criteri AL012, art. 80.Dos LIVA.'
                :'Reducció de l’import de l’operació acordada per devolució parcial; criteri AL012, art. 80.Dos LIVA.',
            'details'=>['invoice_type'=>'R1','correction'=>['mode'=>'DIFERENCIES',
                'amount'=>'-'.RefundRegistrationSourceResolver::amount($amount),
                'concept'=>$full?'Rectificació íntegra per baixa de curs':'Rectificació parcial per baixa de curs']]];
    }

    /** A previous attempt cannot silently justify a different decision, even
     * if the document has already been issued but the reply was lost. */
    public static function sameIntent(array $case,array $input):bool
    {
        $expected=$input;unset($expected['action']);
        return ($case['operation_request_id']??null)===$input['operation_request_id']
            &&($case['uuid_factura']??null)===$input['uuid_factura']
            &&is_array($case['request']??null)
            &&EnrollmentCancellationPreviewService::sameSnapshot($case['request'],$expected);
    }

    private static function previous(PDO $sif,string $actor,string $request):?array
    {
        return (new FiscalCorrectionCaseRepository($sif))->findByRequest($actor,self::operationKey($request),TransitionalBusinessRuntime::auditEnvironment());
    }

    /** Authenticated status only: no fiscal case details or evidence ID leave PAY. */
    public static function intentLocked(PDO $sif,string $actor,string $request):bool
    { return self::previous($sif,$actor,$request)!==null; }

    private const AUTHORITY_FAILURES=[
        'AL012_FISCAL_UC074_ROLES_CONFIG'=>503,'AL012_FISCAL_UC005_ROLES_CONFIG'=>503,
        'AL012_FISCAL_UC074_PERMISSION'=>403,'AL012_FISCAL_UC005_PERMISSION'=>403,
        'AL012_FISCAL_UC074_GATE'=>403,'AL012_FISCAL_UC005_GATE'=>403,
    ];

    /** Closed transport contract, not arbitrary exception or SQL text. */
    public static function authorityFailure(\Throwable $failure):?string
    {
        $reason=$failure->getMessage();
        return $failure instanceof \Prisma\Sif\Exception\SifException
            &&(self::AUTHORITY_FAILURES[$reason]??null)===$failure->getCode()?$reason:null;
    }

    /** Same configured owners as UC074/UC005. No added roles, ACL or effect.
     * An already issued document still follows canonical reconciliation;
     * only an unexecuted proposal needs the live UC005 issue gate here. */
    private static function fiscalAuthority(array $config,array $actor,bool $requireIssueGate):array
    {
        // The approved DEV-only UC005 role reuse can itself reject a gate
        // or a role. Preserve its real owner in the AL012 diagnostic.
        if(($config['fiscal_correction']['enabled']??false)!==true
            ||($config['fiscal_correction']['workflow_enabled']??false)!==true)
            throw \Prisma\Sif\Exception\SifException::forbidden('AL012_FISCAL_UC074_GATE');
        $shared=($config['env']??null)==='development'&&(array)($config['fiscal_correction']['write_roles']??[])===[];
        if($shared&&($config['rectification']['enabled']??false)!==true)
            throw \Prisma\Sif\Exception\SifException::forbidden('AL012_FISCAL_UC005_GATE');
        try {
            $fiscalActor=InternalFiscalCorrectionScopeResolver::resolveForRectification($config,$actor);
        } catch (\Prisma\Sif\Exception\SifException $failure) {
            if($failure->getCode()!==403)throw $failure;
            throw \Prisma\Sif\Exception\SifException::forbidden($shared?'AL012_FISCAL_UC005_PERMISSION':'AL012_FISCAL_UC074_PERMISSION');
        } catch (\RuntimeException $failure) {
            if($shared&&$failure->getMessage()==='Rectification internal write roles are not configured')
                throw \Prisma\Sif\Exception\SifException::unavailable('AL012_FISCAL_UC005_ROLES_CONFIG');
            if(!in_array($failure->getMessage(),['Fiscal correction classification write roles are not configured',
                'Fiscal correction classification role exceeds audit storage limit'],true))throw $failure;
            throw \Prisma\Sif\Exception\SifException::unavailable('AL012_FISCAL_UC074_ROLES_CONFIG');
        }
        try {
            (new InternalRectificationScopeResolver((array)($config['rectification']['write_roles']??[])))->resolve($actor);
        } catch (\Prisma\Sif\Exception\SifException $failure) {
            if($failure->getCode()!==403)throw $failure;
            throw \Prisma\Sif\Exception\SifException::forbidden('AL012_FISCAL_UC005_PERMISSION');
        } catch (\RuntimeException $failure) {
            if($failure->getMessage()!=='Rectification internal write roles are not configured')throw $failure;
            throw \Prisma\Sif\Exception\SifException::unavailable('AL012_FISCAL_UC005_ROLES_CONFIG');
        }
        if($requireIssueGate&&($config['rectification']['enabled']??false)!==true)
            throw \Prisma\Sif\Exception\SifException::forbidden('AL012_FISCAL_UC005_GATE');
        return $fiscalActor;
    }

    /** Read-only capability for a new automatic issue, not an invoice
     * eligibility certificate. The confirmation repeats the real checks. */
    public static function authorityPreflight(array $config,array $actor):string
    {
        try {self::fiscalAuthority($config,$actor,true);return 'READY';}
        catch(\Prisma\Sif\Exception\SifException $failure){
            $reason=self::authorityFailure($failure);
            if($reason===null)throw $failure;
            return $reason;
        }
    }

    /** Only an original ordinary, single-line exempt invoice can enter
     * the automatic AL012 issue path. Keep this check identical for
     * presentation and confirmation; the remaining ownership, scope and
     * balance guards are independently repeated under the UC006 lock. */
    public static function documentShape(?array $doc,array $lines,int $id,int $expected):string
    {
        if($doc===null||$id<=0||$expected<=0||($doc['ESTAT_FACTURA']??null)!=='ISSUED'
            ||!is_string($doc['TIPUS_FACTURA']??null)||!is_string($doc['SOURCE_CHANNEL']??null)
            ||$doc['SOURCE_CHANNEL']===''||!is_string($doc['IVA_REGIM']??null))return 'UNVERIFIED';
        try{
            if(DecimalAmount::cents($doc['TOTAL']??null)!==$expected)return 'UNVERIFIED';
            $vat=DecimalAmount::cents($doc['IVA_IMPORT']??null);
            $rate=DecimalAmount::cents($doc['IVA_PCT']??null);
            if($lines===[])return 'UNVERIFIED';
            if($doc['TIPUS_FACTURA']!=='F1'||$doc['SOURCE_CHANNEL']==='MIGRACIO'
                ||$doc['IVA_REGIM']!=='EXEMPT'||$vat!==0||$rate!==0||count($lines)!==1)return 'MANUAL_REVIEW';
            $line=$lines[0];
            if(($line['SOURCE_TYPE']??null)!=='INSCRIPCIO'||(string)($line['SOURCE_ID']??'')!==(string)$id)
                return 'MANUAL_REVIEW';
            return DecimalAmount::cents($line['TOTAL']??null)===$expected?'READY':'UNVERIFIED';
        }catch(\InvalidArgumentException){return 'UNVERIFIED';}
    }

    /** Read actual SIF rows, not a guessed invoice type from amounts in the
     * cancellation summary. No snapshot/hash change, issue or fiscal grant.
     * Status on an old preparation may be stale: never certify changed rows. */
    public static function documentPreflight(PDO $sif,array $snapshot):?string
    {
        $root=$snapshot['fiscal_roots'][0]??[];
        if(($snapshot['invoice_count']??null)!==1
            ||($snapshot['related_invoice_count']??null)!==1
            ||($root['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
            ||($root['rectifications']??null)!==[]
            ||($root['estat_factura']??null)!=='ISSUED')return null;
        $uuid=$root['uuid_factura']??null;$id=$snapshot['enrollment_id']??null;
        if(!CourseReceiptOwnershipJournal::uuid($uuid)||!is_int($id))return 'UNVERIFIED';
        try{
            $expected=DecimalAmount::cents($root['total']??null);
            if($expected<=0||($snapshot['fund_source']??null)!=='ENROLLMENT_FUND_LEDGER'
                ||($snapshot['fund_attribution_review_required']??null)!==false
                ||DecimalAmount::cents($root['net_paid']??null)!==$expected
                ||DecimalAmount::cents($snapshot['available_funds']??null)!==$expected
                ||DecimalAmount::cents($snapshot['net_paid_allocated']??null)!==$expected)return null;
        }catch(\InvalidArgumentException){return 'UNVERIFIED';}
        $reader=new InvoiceReadRepository();
        return self::documentShape($reader->findByUuid($sif,$uuid),$reader->findLines($sif,$uuid),$id,$expected);
    }

    /** Recheck under UC006's own lock, not just before the fiscal commit. */
    public static function assertAppliedBinding(PDO $sif,string $actor,string $request,array $draft,array $root,?string $rectifying):void
    {
        $case=self::previous($sif,$actor,$request);
        if($case===null)return;
        $amount=self::amount($draft['intent'],$draft['source']['price_cents'],DecimalAmount::cents($root['total']));
        self::need($amount!==null,'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED');
        $input=self::correctionRequest($request,$root['uuid_factura'],$draft,DecimalAmount::cents($root['total']));
        self::need(self::sameIntent($case,$input)&&($case['state']??null)==='COMPLETED'
            &&is_string($rectifying)&&($case['result']['uuid_factura']??null)===$rectifying
            &&($case['result']['executor_uc']??null)==='UC-005',
            'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED');
    }

    public static function run(PDO $sif,PDO $web,array $config,array $actor,string $request,int $id,string $ticket,
        EnrollmentCancellationRouteAuthority $authority,EnrollmentCancellationCaseRepository $cases,
        EnrollmentCancellationSnapshotService $snapshots,EnrollmentCancellationDecisionValidator $validator):void
    {
        self::need(!$sif->inTransaction()&&!$web->inTransaction()
            && ($config['env']??null)===getenv('SIF_ENV')
            && (getenv('SIF_ENV')==='development'||TransitionalBusinessRuntime::paidIndividualPre()));
        $operator=$actor['actor_id'];
        $lock='intra-cancel-2008:'.$id;
        $q=$web->prepare('SELECT GET_LOCK(?,2)');$q->execute([$lock]);
        self::need((int)$q->fetchColumn()===1);
        try{
            self::need($web->beginTransaction());
            $inspect=static function()use($sif,$web,$operator,$request,$id,$ticket,$authority,$cases,$snapshots):?array{
                return (new TransactionRunner($sif))->run(static function()use($sif,$web,$operator,$request,$id,$ticket,$authority,$cases,$snapshots):?array{
                    TransitionalBusinessRuntime::assertIndividualEvidence($sif,$web);
                    $cases->lockTransitionalScope($sif,$id,$request);
                    $case=$cases->findByRequestId($sif,$request,true);
                    self::need(is_array($case)&&$case['ACTOR_ID']===$operator&&(int)$case['ENROLLMENT_ID']===$id
                        &&$case['REASON_CODE']==='ADMIN_CANCELLATION');
                    if($case['STATE']!=='DECISION_REQUIRED')return null;
                    $draft=EnrollmentCancellationWebApproval::lockedIntent($web,$request,$id,$operator);
                    self::need(!array_key_exists('course_cancellation',$draft['intent'])&&!array_key_exists('final_ticket',$draft['intent'])
                        &&hash_equals(hash('sha256',$request.$draft['input_hash'].$draft['source_hash']),$ticket)
                        &&$authority->canPrepare($operator));
                    $source=$draft['source'];$intent=$draft['intent'];$paid=$source['payment_cents'];$price=$source['price_cents'];
                    $snap=$snapshots->resolve($id);
                    $root=$snap['fiscal_roots'][0]??[];$uuid=$root['uuid_factura']??null;
                    $previous=self::previous($sif,$operator,$request);
                    if(($snap['invoice_count']??null)!==1||!CourseReceiptOwnershipJournal::uuid($uuid)
                        ||($root['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT'){
                        self::need($previous===null,'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED');
                        return null;
                    }
                    $rel=$root['rectifications']??[];
                    // Any existing manual fiscal correction stays in the old
                    // review path, including complex and zero-money cases.
                    if($previous===null&&($rel!==[]||!in_array($intent['choice'],['REFUND_TOTAL','REFUND_PARTIAL'],true)))return null;
                    $total=DecimalAmount::cents($root['total']);
                    if(self::amount($intent,$price,$total)===null){
                        self::need($previous===null,'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED');
                        return null;
                    }
                    $input=self::correctionRequest($request,$uuid,$draft,$total);
                    if($previous!==null)self::need(self::sameIntent($previous,$input),'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED');
                    if($rel!==[]){
                        // Recover ONLY the original AL012 UC074 case. Its
                        // canonical confirmation reconciles an uncertain prior commit.
                        self::need($previous!==null&&count($rel)===1&&($rel[0]['MODE_RECTIFICACIO']??null)==='DIFERENCIES'
                            &&CourseReceiptOwnershipJournal::uuid($rel[0]['UUID_FACTURA_RECTIFICATIVA']??null),
                            'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED');
                        return ['input'=>$input,'existing'=>$rel[0]['UUID_FACTURA_RECTIFICATIVA']];
                    }
                    self::need(hash_equals($case['SNAPSHOT_HASH'],hash('sha256',json_encode($snap,
                        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))),
                        'FAC044_OPERATOR_SNAPSHOT_CHANGED');
                    self::need(($snap['fund_source']??null)==='ENROLLMENT_FUND_LEDGER'
                        &&($snap['fund_attribution_review_required']??null)===false
                        &&($snap['related_invoice_count']??null)===1&&($root['estat_factura']??null)==='ISSUED'
                        &&DecimalAmount::cents($root['net_paid'])===$paid
                        &&DecimalAmount::cents($snap['available_funds'])===$paid
                        &&DecimalAmount::cents($snap['net_paid_allocated'])===$paid
                        &&(new PendingRefundCases($sif))->reservations($id)===[]);
                    $raw=(new TransitionalEnrollmentFundSnapshot())->read($sif,$id,static fn()=>[
                        'web_cents'=>$paid,'protected_cents'=>null,'verified_lots'=>[]]);
                    $scope=Fac044OriginalTpvReturn::candidateForSnapshot($sif,$id,$raw);
                    self::need(Fac044NativeDisposition::receiptScope($scope,$id)&&$scope['uuid_factura']===$uuid
                        &&$raw['ledger_cents']===$paid&&array_sum($raw['eligible_lots'])===$paid
                        &&$authority->refundGrants($operator,false)!==[]);
                    // An empty active reservation does not prove that the
                    // original receipt is free of a closed direct FAC044 case.
                    // Check the actual refund owner before any fiscal commit.
                    try {
                        (new PendingRefundCases($sif))->assertIndividualCancellationReceiptAvailable($id,$raw,$scope);
                    } catch (\DomainException $failure) {
                        throw new \DomainException($failure->getMessage()==='Existing FAC044 receipt case requires review'
                            ?'FAC044_OPERATOR_RECEIPT_OCCUPIED':'FAC044_OPERATOR_FUNDS_REVIEW',0,$failure);
                    }
                    // V5 must be able to record the real source identity and
                    // receipt. The WEB source digest does not include every
                    // mail/display field (e.g. NOM/COGNOMS). Reuse its actual
                    // locked builder now, then again with the issued document
                    // during reservation. Never insert a provisional V5 case.
                    try {
                        $candidates=EnrollmentCancellationApprovalProducer::directCandidates($sif,$scope,$raw);
                        $packet=EnrollmentCancellationApprovalContext::packet($request,$operator,$id,$draft,
                            $snap,$case['SNAPSHOT_HASH'],$candidates,[],$scope);
                        EnrollmentCancellationApprovalProducer::display($sif,$web,$draft,$snap,$packet);
                    } catch (\DomainException $failure) {
                        throw new \DomainException('FAC044_OPERATOR_REFUND_DISPLAY_REVIEW',0,$failure);
                    }
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
                    $fiscal=Fac044NativeDisposition::fiscalForEnrollment($sif,$uuid,$id);
                    self::need($fiscal['rectification']===null&&$fiscal['total_cents']===$total);
                    // fiscalForEnrollment has already locked this root and its line.
                    $reader=new InvoiceReadRepository();
                    self::need(self::documentShape($reader->findByUuid($sif,$uuid),$reader->findLines($sif,$uuid),$id,$total)==='READY');
                    return ['input'=>$input,'existing'=>null];
                });
            };
            $plan=$inspect();if($plan===null)return;
            $input=$plan['input'];
            $previous=self::previous($sif,$operator,$request);
            // Check the existing issue gate before creating a durable case:
            // a disabled UC005 must not freeze a new, unexecuted decision.
            $unexecuted=$plan['existing']===null&&($previous===null
                ||in_array($previous['state']??null,['PROPOSED','REVIEW_REQUIRED'],true));
            $fiscalActor=self::fiscalAuthority($config,$actor,$unexecuted);
            $runtime=FiscalCorrectionCaseRuntime::make($sif,$config,true);
            // Revalidate an unexecuted proposal with the same case UUID.
            // If a document exists or execution may have started, the stable
            // case proceeds only through canonical confirmation/reconciliation.
            $proposal=$plan['existing']===null&&$previous!==null
                ?$runtime->renewUnexecutedIndividualCancellation($fiscalActor,$input,$previous['case_uuid'])
                :$runtime->propose($fiscalActor,$input);
            self::need(($proposal['proposal']['decision']??null)==='RECTIFICATION'
                &&($proposal['proposal']['available']??null)===true
                &&($proposal['proposal']['target_uc']??null)==='UC-005'
                &&($proposal['proposal']['display']['mode']??null)==='DIFERENCIES'
                &&($proposal['proposal']['display']['invoice_type']??null)==='R1'
                &&($proposal['proposal']['display']['difference']??null)===$input['details']['correction']['amount']);
            self::need($inspect()===$plan);
            $result=$runtime->confirm($fiscalActor,['action'=>'confirm_case','case_uuid'=>$proposal['case_uuid'],
                'proposal_fingerprint'=>$proposal['proposal_fingerprint'],'confirmed'=>true]);
            self::need(($result['state']??null)==='COMPLETED'
                &&CourseReceiptOwnershipJournal::uuid($result['result']['uuid_factura']??null)
                &&($plan['existing']===null||$plan['existing']===$result['result']['uuid_factura']));
            $fresh=(new EnrollmentCancellationPreviewService($sif,$cases,$snapshots,$validator))
                ->preview($request,$id,'ADMIN_CANCELLATION',$operator,$actor['roles']);
            self::need(($fresh['state']??null)==='DECISION_REQUIRED');
        }finally{
            try{if($web->inTransaction())$web->rollBack();}
            finally{$web->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
        }
    }
}
