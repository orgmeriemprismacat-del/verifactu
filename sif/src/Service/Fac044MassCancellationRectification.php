<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;

/** The confirmed CUR010 edition operation authorizes the ordinary full
 * cancellation of its exclusive, exempt course invoice. UC074/UC005 remain
 * the fiscal owners. Never create a receipt, return or fiscal evidence. */
final class Fac044MassCancellationRectification
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('FAC044: cal revisar la rectificativa de l’anul·lació');}

    public static function correctionRequest(string $request,string $uuid,int $total):array
    {
        self::need(preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)===1
            &&CourseReceiptOwnershipJournal::uuid($uuid)&&$total>0&&$total<=999999999999);
        $h=hash('sha256','FAC044-CUR010-FISCAL|'.$request.'|'.$uuid);
        $key=substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
        return ['action'=>'propose_case','operation_request_id'=>$key,'uuid_factura'=>$uuid,
            'cause'=>'RECTIFICATION','source_type'=>'INVOICE_REVIEW','source_id'=>$uuid,
            'business_facts'=>'Anul·lació íntegra de l’edició confirmada a CUR010, baixa '.$request,
            'legal_basis'=>'Operació deixada íntegrament sense efecte per anul·lació del curs; art. 80.Dos LIVA.',
            'details'=>['invoice_type'=>'R1','correction'=>['mode'=>'DIFERENCIES',
                'amount'=>'-'.RefundRegistrationSourceResolver::amount($total),
                'concept'=>'Rectificació íntegra per anul·lació del curs']]];
    }

    /** WEB lock spans preparation, canonical fiscal confirmation and refresh.
     * Each UC074/UC005 service owns its normal SIF transaction. The original
     * source fingerprint and exclusive original-document guard are checked
     * again at fiscal commit, even if a concurrent correction wins the race. */
    public static function run(PDO $sif,PDO $web,array $config,array $actor,string $request,int $id,string $ticket,
        EnrollmentCancellationRouteAuthority $authority,EnrollmentCancellationCaseRepository $cases,
        EnrollmentCancellationSnapshotService $snapshots,EnrollmentCancellationDecisionValidator $validator):void
    {
        self::need(!$sif->inTransaction()&&!$web->inTransaction()&&getenv('SIF_ENV')==='development');
        $operator=$actor['actor_id'];
        $name='intra-cancel-2008:'.$id;
        $q=$web->prepare('SELECT GET_LOCK(?,2)');$q->execute([$name]);
        self::need((int)$q->fetchColumn()===1);
        try {
            self::need($web->beginTransaction());
            $inspect=static function()use($sif,$web,$operator,$request,$id,$ticket,$authority,$cases,$snapshots):?array {
                return (new TransactionRunner($sif))->run(static function()use($sif,$web,$operator,$request,$id,$ticket,$authority,$cases,$snapshots):?array {
                    $cases->lockTransitionalScope($sif,$id,$request);
                    $case=$cases->findByRequestId($sif,$request,true);
                    self::need(is_array($case)&&$case['ACTOR_ID']===$operator&&(int)$case['ENROLLMENT_ID']===$id
                        &&$case['REASON_CODE']==='ADMIN_CANCELLATION');
                    if($case['STATE']!=='DECISION_REQUIRED')return null;
                    $draft=EnrollmentCancellationWebApproval::lockedIntent($web,$request,$id,$operator);
                    self::need(isset($draft['intent']['course_cancellation'])&&!isset($draft['intent']['final_ticket'])
                        &&hash_equals(hash('sha256',$request.$draft['input_hash'].$draft['source_hash']),$ticket)
                        &&$authority->canPrepare($operator)&&$authority->refundGrants($operator,true)!==[]);
                    EnrollmentCancellationWebApproval::assertCourseCancellation($sif,$draft,$request,$id,$operator);
                    $source=$draft['source'];$paid=$source['payment_cents'];$price=$source['price_cents'];
                    $choice=$draft['intent'];
                    self::need($choice['choice']==='REVIEW'&&$choice['hold']===$paid&&$choice['refund']===0&&$choice['keep']===0
                        &&is_int($paid)&&is_int($price)&&$paid>0&&$price>=$paid);
                    $snap=$snapshots->resolve($id);
                    self::need(($snap['fund_source']??null)==='ENROLLMENT_FUND_LEDGER'
                        &&($snap['fund_attribution_review_required']??null)===false&&($snap['invoice_count']??null)===1);
                    $root=$snap['fiscal_roots'][0]??[];
                    // A fiscal commit may have succeeded before the previous
                    // response/refresh. Let UC006 refresh and validate the
                    // actual document instead of proposing a second one.
                    if(($root['rectifications']??[])!==[])return ['existing_rectification'=>true];
                    self::need(hash_equals($case['SNAPSHOT_HASH'],hash('sha256',json_encode($snap,
                        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))));
                    $raw=(new TransitionalEnrollmentFundSnapshot())->read($sif,$id,static fn()=>[
                        'web_cents'=>$paid,'protected_cents'=>null,'verified_lots'=>[]]);
                    $scope=Fac044OriginalTpvReturn::candidateForSnapshot($sif,$id,$raw);
                    self::need(Fac044NativeDisposition::receiptScope($scope,$id)
                        &&($root['uuid_factura']??null)===$scope['uuid_factura']
                        &&($root['enrollment_attribution']??null)==='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
                        &&$raw['ledger_cents']===$paid&&array_sum($raw['eligible_lots'])===$paid
                        &&(new PendingRefundCases($sif))->reservations($id)===[]);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
                    $fiscal=Fac044NativeDisposition::fiscal($sif,$scope);
                    self::need($fiscal['rectification']===null&&in_array($fiscal['total_cents'],[$paid,$price],true));
                    $q=$sif->prepare('SELECT IVA_REGIM,IVA_PCT,IVA_IMPORT FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
                    $q->execute([$scope['uuid_factura']]);$r=$q->fetch(PDO::FETCH_ASSOC);
                    // The single exempt course line is unambiguous. Mixed,
                    // taxed, previously rectified or shared invoices review.
                    self::need(is_array($r)&&$r['IVA_REGIM']==='EXEMPT'
                        &&DecimalAmount::cents($r['IVA_PCT'])===0&&DecimalAmount::cents($r['IVA_IMPORT'])===0);
                    return self::correctionRequest($request,$scope['uuid_factura'],$fiscal['total_cents']);
                });
            };
            $input=$inspect();
            if($input===null)return;
            if(isset($input['existing_rectification'])){
                $fresh=(new EnrollmentCancellationPreviewService($sif,$cases,$snapshots,$validator))
                    ->preview($request,$id,'ADMIN_CANCELLATION',$operator,$actor['roles']);
                self::need(($fresh['state']??null)==='DECISION_REQUIRED');
                return;
            }
            $fiscalActor=(new InternalFiscalCorrectionScopeResolver((array)($config['fiscal_correction']['write_roles']??[])))->resolve($actor);
            // Do not widen UC074 or UC005 permissions, even for an edition operator.
            (new InternalRectificationScopeResolver((array)($config['rectification']['write_roles']??[])))->resolve($actor);
            $runtime=FiscalCorrectionCaseRuntime::make($sif,$config,true);
            $proposal=$runtime->propose($fiscalActor,$input);
            self::need(($proposal['proposal']['decision']??null)==='RECTIFICATION'
                &&($proposal['proposal']['display']['invoice_type']??null)==='R1'
                &&($proposal['proposal']['display']['difference']??null)===$input['details']['correction']['amount']);
            self::need($inspect()===$input);
            $result=$runtime->confirm($fiscalActor,['action'=>'confirm_case','case_uuid'=>$proposal['case_uuid'],
                'proposal_fingerprint'=>$proposal['proposal_fingerprint'],'confirmed'=>true]);
            self::need(($result['state']??null)==='COMPLETED');
            // No academic or monetary ACK until standard UC006 reads the actual
            // canonical rectification and refreshes the same cancellation case.
            $fresh=(new EnrollmentCancellationPreviewService($sif,$cases,$snapshots,$validator))
                ->preview($request,$id,'ADMIN_CANCELLATION',$operator,$actor['roles']);
            self::need(($fresh['state']??null)==='DECISION_REQUIRED');
        } finally {
            try{if($web->inTransaction())$web->rollBack();}
            finally{$web->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]);}
        }
    }
}
