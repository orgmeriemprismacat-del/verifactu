<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Closure;

/** Shared CLI and authenticated native preparation. The reserved IDPAG,
 * original link revocation and staged admission marker are owned by the
 * existing WEB and SIF services. A signed PREPARE packet is not a fiscal
 * approval or a grant to move money. */
final class TransitionalCourseChangeNativePreparation
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: native course change preparation not qualified');}

    private static function rows(PDO $db,string $sql,array $args=[]):array
    {
        $q=$db->prepare($sql);
        self::need($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args=[]):?array
    {
        $rows=self::rows($db,$sql,$args);
        self::need(count($rows)<=1);
        return $rows[0]??null;
    }

    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    {
        $q=$db->prepare($sql);self::need($q!==false&&$q->execute($args));
        return $q->fetchColumn();
    }

    /** Compare the independently approved scope to the durable reviewed
     * request. Never take amounts or a stage/checkout decision from HTTP. */
    public static function assertIntent(array $a,array $request):void
    {
        $intent=TransitionalCourseChangeEvidenceContext::intent($request,$a['origin'],$a['operation_key'],$a['actor']);
        $m=$intent['amounts'];$i=$intent['input'];$d=$i['draft'];$t=$i['target'];
        self::need(($a['request_input_hash']??null)===$request['input_hash']
            &&($a['source_idpag']??null)===(int)$request['source_idpag']
            &&($a['target_edition']??null)===[$t['year'],$t['month'],$t['course']]
            &&($a['paid_cents']??null)===$m['paid']
            &&($a['source_price_cents']??null)===$d['expected'][2]
            &&($a['destination_price_cents']??null)===$m['price']+$m['fee']
            &&($a['destination_notes']??null)===($d['notes']??null));
        self::need(!array_key_exists('source_unfunded_invoices',$a)||TransitionalCourseChangeFiscalResolution::isPartialMixed($a));
        if($m['fee']>0){
            self::need(($m['paid']===0
                    ?in_array($a['fiscal_plan']??null,['MANUAL_UNPAID_NEW','MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true)
                    :(($a['fiscal_plan']??null)==='MANUAL_REPLACEMENT'
                        ||(TransitionalCourseChangeFiscalResolution::isPartialMulti($a)&&TransitionalCourseChangeFiscalResolution::partialMultiAmounts($m)
                            &&($a['fiscal_action']??null)==='NONE'&&($a['fiscal_resolved']??null)===false
                            &&($a['requires_invoice_scope']??null)===true&&!array_key_exists('manual_fiscal_resolution',$a)
                            &&$m['paid']<=$a['source_price_cents']&&(!TransitionalCourseChangeFiscalResolution::isPartialMixed($a)||$m['paid']<$a['source_price_cents'])
                            &&TransitionalCourseChangeFiscalResolution::partialMultiOriginals($a)!==[])
                        ||(!array_key_exists('fiscal_plan',$a)&&($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE'
                            &&($a['fiscal_resolved']??null)===false&&($a['requires_invoice_scope']??null)===true
                            &&TransitionalCourseChangeDriver::nativeFeeAmounts($m))))
                &&($a['fee_prior_cents']??null)===($m['fee_prior']??null)
                &&($a['fee_increment_cents']??null)===($m['fee_increment']??null));
        }else{
            self::need(!array_key_exists('fee_prior_cents',$a)&&!array_key_exists('fee_increment_cents',$a)
                &&($m['paid']>0||in_array($a['fiscal_plan']??null,['MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true)
                    ||TransitionalCourseChangeNativeUnpaid::noDocumentApproval($a)));
        }
    }

    /** Hold the original command and real edition/collection locks. Every
     * operation advances one persisted phase; a failed/uncertain commit is
     * never retried in the same invocation. */
    public static function advance(PDO $sif,PDO $web,TransitionalCourseChangeApprovedRuntime $runtime):array
    {
        $ob=$runtime->preparationObligation();$a=$runtime->approval();
        if(TransitionalCourseChangeNativeUnpaid::noDocumentApproval($a))
            return TransitionalCourseChangeNativeUnpaid::advance($sif,$web,$runtime);
        self::need(!$web->inTransaction()&&!$sif->inTransaction()&&$sif!==$web
            &&self::scalar($web,"SELECT DATABASE()='web_dev' AND @@autocommit=1")==1
            &&self::scalar($sif,"SELECT DATABASE()='sif_dev' AND @@autocommit=1")==1);
        TransitionalCourseChangeNativeAdapters::loadPreparation($runtime);
        $scope=\IntranetPaidCourseChangePreparation::scope($a,$a['actor'],$a['origin'],$a['target_edition']);
        $id=$a['origin'];$command='intra-cc-command-2007:'.$id;
        self::need(self::scalar($web,'SELECT GET_LOCK(?,0)',[$command])==1);
        try {
            $request=self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$id]);
            self::need($request!==null);self::assertIntent($a,$request);
            // The durable staged marker must be recognized by every actual
            // writer, including callbacks/crons. A PREPARE signature alone
            // cannot replace the independent deployed FAC044 inventory.
            self::need(Cur010PhpAdmissionReadiness::fac044Qualified($web));
            $job=static fn():?array=>self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=?',[$id]);
            $initial=$job();$phase=$initial['phase']??null;
            self::need(in_array($phase,[null,'PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED'],true));
            return CourseCancellationIngressFence::withCourseChangePreparation($sif,$web,$a,
                static function(Closure $fence)use($runtime,$a,$ob,$scope,$sif,$web,$command,$request,$id,$job,$phase):array{
                    $check=static function()use($fence,$runtime,$a,$web,$command,$request,$id):void{
                        self::need(self::scalar($web,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$command])==1
                            &&$runtime->approval()===$a
                            &&self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$id])===$request);
                        $fence();
                    };
                    $dni=self::scalar($web,'SELECT DNI FROM inscripcions WHERE ID=? AND IDPAG=?',[$id,$a['source_idpag']]);
                    self::need(is_string($dni)&&$dni!=='');
                    $server=self::scalar($web,'SELECT @@server_uuid');
                    self::need(is_string($server)&&$server!=='');
                    $read=static function(\mysqli $db,int $origin,string $actor,array $edition)use($a,$check,$server):array{
                        $check();
                        $q=$db->query('SELECT @@server_uuid AS server,DATABASE() AS db');
                        $identity=$q->fetch_assoc();$q->free();
                        self::need($identity['server']===$server&&$identity['db']==='web_dev'
                            &&$origin===$a['origin']&&$actor===$a['actor']&&$edition===$a['target_edition']);
                        return $a;
                    };
                    $sourceFence=static function(array $current,Closure $run)use($scope,$check):array{
                        self::need($current===$scope);$check();$r=$run();$check();return $r;
                    };
                    // Read back the real SIF owner receipt, not the result of
                    // an estimate or a local flag. Same SIF session owns the
                    // collection mutex, including during block().
                    $preview=static function(array $current)use($scope,$check,$sif):array{
                        self::need($current===$scope);$check();
                        $receipt=self::one($sif,"SELECT REASON_CODE,ACTOR_ID FROM payment_link_source_block
                            WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? AND IDPAG=?",
                            [(string)$scope['origin'],$scope['source_idpag']]);
                        return ['link_blocked'=>$receipt!==null&&$receipt['REASON_CODE']==='COURSE_CHANGE'
                            &&$receipt['ACTOR_ID']===$scope['actor']];
                    };
                    $block=static function(array $current,bool $replay)use($scope,$check,$sif,$web,$preview):array{
                        self::need($current===$scope&&!$replay);$check();
                        $r=(new PaymentLinkSourceBlockService())->block($sif,$web,[
                            'source_type'=>'CURS','source_id'=>(string)$scope['origin'],'idpag'=>$scope['source_idpag'],
                            'reason_code'=>'COURSE_CHANGE','actor_id'=>$scope['actor']]);
                        self::need(($r['ok']??null)===true&&($r['blocked']??null)===true&&$preview($current)['link_blocked']);
                        return $r;
                    };
                    $lease=static function(array $reservation)use($scope,$job,$web,$runtime,$ob,$check,$preview):array{
                        $check();self::need($runtime->preparationObligation()===$ob);
                        $current=$job();self::need($current!==null
                            &&\IntranetPaidCourseChangePreparation::stageReservation($scope,$current)===$reservation);
                        $staged=$current['phase']==='PAID_DESTINATION_STAGED';
                        $rows=self::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2',[$reservation['reserved_idpag']]);
                        self::need($staged?(count($rows)===1&&(int)$rows[0]['ID']===(int)$current['target_id']):$rows===[]);
                        // Before commit: the unpublished IDPAG is held by the
                        // original WEB transaction. After commit: the exact
                        // persistent marker excludes all non-pair admissions.
                        if($staged){
                            self::need($current['paid_stage']!==null);
                            $markers=self::rows($web,"SELECT source_id,target_id FROM intra_course_change_2007
                                WHERE target_id=? AND phase='PAID_DESTINATION_STAGED'",[(int)$current['target_id']]);
                            self::need(count($markers)===1);
                            CrossChannelEnrollmentLease::assertStagedAdmission($markers,[$scope['origin'],(int)$current['target_id']]);
                        }
                        $qualified=Cur010PhpAdmissionReadiness::fac044Qualified($web);
                        $proof=['reservation'=>$reservation,'evidence_ref'=>$ob['evidence_ref'],
                            'source_revoked'=>$preview($scope)['link_blocked'],
                            'reserved_idpag_fenced'=>$qualified&&$ob['destination_admission_fenced'],
                            'all_writers_excluded'=>$qualified&&$ob['bank_outcomes_reconciled']
                                &&$ob['manual_and_bank_writers_excluded']&&$ob['late_callback_writers_excluded']&&$ob['origin_sessions_safe'],
                            'hold_until_ack'=>$qualified&&$ob['destination_admission_fenced']];
                        \IntranetPaidCourseChangePreparation::assertStageLease($reservation,$proof);
                        return $proof;
                    };
                    $stageFence=static fn(array $reservation,Closure $run):array=>$run($lease($reservation));
                    $assertLease=static fn(array $reservation,array $original):bool=>$lease($reservation)===$original;
                    $check();
                    return (new \IntranetPaidCourseChangePreparation())->nativePhase($runtime,$phase,$id,$dni,$a['target_edition'],
                        $read,$sourceFence,$block,$stageFence,$assertLease,$preview);
                });
        }finally{
            self::need(self::scalar($web,'SELECT RELEASE_LOCK(?)',[$command])==1);
        }
    }
}
