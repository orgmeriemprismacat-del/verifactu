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

    /** Exclusive unpaid F1: use the same UC006 fiscal guard, never a
     * receipt candidate. Both sessions and the original intent are locked. */
    public static function unpaidFiscalRoot(PDO $sif,PDO $web,array $draft,array $snap,int $id):array
    {
        $source=$draft['source'];$intent=$draft['intent'];$price=$source['price_cents'];
        self::need($sif->inTransaction()&&$web->inTransaction()&&$source['enrollment_id']===$id
            &&$source['payment_cents']===0&&is_int($price)&&$intent['choice']==='NO_PAYMENT'
            &&$intent['paid']===0&&$intent['refund']===0&&$intent['keep']===0&&$intent['hold']===0);
        $q=$web->prepare('SELECT `DATA PAG` FROM inscripcions WHERE ID=? FOR UPDATE');
        $q->execute([$id]);$dates=$q->fetchAll(PDO::FETCH_COLUMN);
        self::need(count($dates)===1&&in_array((string)$dates[0],['','0000-00-00','0000-00-00 00:00:00'],true));
        $root=$snap['fiscal_roots'][0]??[];$uuid=$root['uuid_factura']??null;$rel=$root['rectifications']??[];
        self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&count($rel)<=1
            &&($root['enrollment_attribution']??null)==='EXCLUSIVE_OR_SINGLE_ENROLLMENT');
        $rect=$rel===[]?null:($rel[0]['UUID_FACTURA_RECTIFICATIVA']??null);
        self::need($rel===[]||CourseReceiptOwnershipJournal::uuid($rect));
        if ($rect!==null) {
            $q=$sif->prepare('SELECT ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
            $q->execute([$rect]);self::need($q->fetchAll(PDO::FETCH_COLUMN)===['ISSUED']);
        }
        $action=$rect===null?'NO_FISCAL_EFFECT':'RECTIFICATION_COMPLETED';
        self::need(EnrollmentCancellationReservation::unpaidScope($sif,$snap,$id,
            ['uuid_original'=>$uuid,'uuid_rectifying_invoice'=>$rect,'fiscal_action'=>$action],$price)
            &&(new PendingRefundCases($sif))->reservations($id)===[]);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
        $q=$sif->prepare('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE');
        $q->execute([$id,$id]);self::need($q->fetchColumn()===false);
        $q=$sif->prepare('SELECT TIPUS_FACTURA,ESTAT_FACTURA,SOURCE_CHANNEL,TOTAL,IVA_REGIM,IVA_PCT,IVA_IMPORT FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
        $q->execute([$uuid]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($rows)===1);$r=$rows[0];$total=DecimalAmount::cents($r['TOTAL']);
        self::need($r['TIPUS_FACTURA']==='F1'&&in_array($r['ESTAT_FACTURA'],$rect===null?['ISSUED']:['ISSUED','RECTIFIED'],true)
            &&$r['SOURCE_CHANNEL']!=='MIGRACIO'&&$r['IVA_REGIM']==='EXEMPT'
            &&DecimalAmount::cents($r['IVA_PCT'])===0&&DecimalAmount::cents($r['IVA_IMPORT'])===0
            &&$total===DecimalAmount::cents($root['total'])&&$total>0&&$total<=$price);
        $q=$sif->prepare('SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE');
        $q->execute([$uuid]);$lines=$q->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$lines[0]['SOURCE_ID']===(string)$id
            &&DecimalAmount::cents($lines[0]['TOTAL'])===$total);
        return ['uuid_original'=>$uuid,'uuid_rectifying_invoice'=>$rect,'total_cents'=>$total];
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
                        &&$authority->canPrepare($operator));
                    EnrollmentCancellationWebApproval::assertCourseCancellation($sif,$draft,$request,$id,$operator);
                    $source=$draft['source'];$paid=$source['payment_cents'];$price=$source['price_cents'];
                    $choice=$draft['intent'];
                    self::need(is_int($paid)&&is_int($price)&&$paid>=0&&$price>=$paid);
                    $snap=$snapshots->resolve($id);
                    if ($paid===0) {
                        $fiscal=self::unpaidFiscalRoot($sif,$web,$draft,$snap,$id);
                        if ($fiscal['uuid_rectifying_invoice']!==null) return ['existing_rectification'=>true];
                        self::need(hash_equals($case['SNAPSHOT_HASH'],hash('sha256',json_encode($snap,
                            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))));
                        return self::correctionRequest($request,$fiscal['uuid_original'],$fiscal['total_cents']);
                    }
                    self::need($choice['choice']==='REVIEW'&&$choice['hold']===$paid&&$choice['refund']===0&&$choice['keep']===0
                        &&$authority->refundGrants($operator,true)!==[]);
                    if(($snap['fund_source']??null)==='SIF_PAYMENT_ALLOCATION_FALLBACK'){
                        self::need(hash_equals($case['SNAPSHOT_HASH'],hash('sha256',json_encode($snap,
                            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))));
                        Cur010HistoricalReceiptEvidence::reconcileMissingLedger($sif,$web,$source,$snap,$request);
                        return ['ledger_reconciled'=>true];
                    }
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
                    if(!Fac044NativeDisposition::receiptScope($scope,$id))$scope=null;
                    $uuid=$root['uuid_factura']??null;
                    self::need(CourseReceiptOwnershipJournal::uuid($uuid)
                        &&($root['enrollment_attribution']??null)==='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
                        &&$raw['ledger_cents']===$paid&&array_sum($raw['eligible_lots'])===$paid
                        &&DecimalAmount::cents($root['net_paid'])===$paid
                        &&(new PendingRefundCases($sif))->reservations($id)===[]);
                    if($scope===null){
                        Cur010HistoricalReceiptEvidence::plan($sif,$web,$source,$raw,$uuid);
                    }else self::need(Fac044NativeDisposition::receiptScope($scope,$id)&&$scope['uuid_factura']===$uuid);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
                    $fiscal=Fac044NativeDisposition::fiscalForEnrollment($sif,$uuid,$id);
                    self::need($fiscal['rectification']===null&&in_array($fiscal['total_cents'],[$paid,$price],true));
                    $q=$sif->prepare('SELECT IVA_REGIM,IVA_PCT,IVA_IMPORT FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
                    $q->execute([$uuid]);$r=$q->fetch(PDO::FETCH_ASSOC);
                    // The single exempt course line is unambiguous. Mixed,
                    // taxed, previously rectified or shared invoices review.
                    self::need(is_array($r)&&$r['IVA_REGIM']==='EXEMPT'
                        &&DecimalAmount::cents($r['IVA_PCT'])===0&&DecimalAmount::cents($r['IVA_IMPORT'])===0);
                    return self::correctionRequest($request,$uuid,$fiscal['total_cents']);
                });
            };
            $input=$inspect();
            if($input===null)return;
            if(isset($input['ledger_reconciled'])){
                $fresh=(new EnrollmentCancellationPreviewService($sif,$cases,$snapshots,$validator))
                    ->preview($request,$id,'ADMIN_CANCELLATION',$operator,$actor['roles']);
                self::need(($fresh['state']??null)==='DECISION_REQUIRED');
                $input=$inspect();
                self::need($input!==null&&!isset($input['ledger_reconciled']));
            }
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
