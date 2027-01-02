<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** Private DEV worker for the same operator-confirmed request. No HTTP entry,
 * no new shared money implementation. A durable NEW attempt is never reset
 * after an uncertain result. All later calls use the original owner replay. */
final class TransitionalCourseChangeDriver
{
    public function __construct(private TransitionalCourseChangeOwner $owner) {}

    private static function check(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: original course-change request requires reconciliation');
    }

    /** Compare the independently approved plan to the confirmed operator
     * request. A matching commercial estimate alone is never authorization. */
    public static function assertIntent(array $request,array $job,array $a):void
    {
        $i=json_decode((string)($request['reviewed_input']??''),true,16,JSON_THROW_ON_ERROR);
        $p=json_decode((string)($request['reviewed_amounts']??''),true,16,JSON_THROW_ON_ERROR);
        $origin=(int)$request['source_id'];$dest=(int)$job['target_id'];
        self::check(is_array($i)&&is_array($p)&&$origin>0&&$dest>0&&$origin!==$dest
            &&($a['origin']??null)===$origin&&($a['destination']??null)===$dest
            &&($a['actor']??null)===$request['actor']&&$job['actor']===$request['actor']
            &&($a['operation_key']??null)===$request['operation_key']
            &&($a['request_input_hash']??null)===$request['input_hash']
            &&is_string($request['input_hash'])&&preg_match('/^[a-f0-9]{64}$/D',$request['input_hash'])===1
            &&($a['baseline'][$origin]['idpag']??null)===(int)$request['source_idpag']
            &&(int)$job['old_idpag']===(int)$request['source_idpag']
            &&($a['baseline'][$dest]['idpag']??null)===(int)$job['new_idpag']
            &&($a['target_edition']??null)===[$i['target']['year'],$i['target']['month'],$i['target']['course']]
            &&($a['academic']['reason']??null)===$i['draft']['reason']);
        // Recompute the immutable request hash rather than trusting a pair of
        // edited JSON documents. Preserve the same ordered target and draft.
        $draft=$i['draft'];ksort($draft,SORT_STRING);
        $input=['target'=>['year'=>$i['target']['year'],'month'=>$i['target']['month'],'course'=>$i['target']['course']],'draft'=>$draft];
        $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$request['actor'],$origin,(int)$request['source_idpag'],$input],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        self::check(hash_equals($request['input_hash'],$hash));
        foreach (['price','fee','paid','refund','treatment'] as $field)
            self::check(array_key_exists($field,$p)&&array_key_exists($field,$a['amounts']??[])
                &&$p[$field]===$a['amounts'][$field]);
        $fees=TransitionalCourseChangeFiscalResolution::feePlan($a);
        if ($fees!==null) self::check(($p['fee_prior']??null)===$fees['prior']
            &&($p['fee_increment']??null)===$fees['increment']
            &&$p['destination_paid']===min($p['paid'],$fees['total'])
            &&$p['reserved_at_origin']===max(0,$p['paid']-$fees['total']));
        else self::check($p['fee']===0&&!array_key_exists('fee_prior',$p)&&!array_key_exists('fee_increment',$p));
        self::check($p['paid']>0&&$p['price']>0
            &&$p['paid']===$i['draft']['paid']&&$p['price']===$i['draft']['price']&&$p['fee']===$i['draft']['fee']
            &&$p['destination_paid']+$p['reserved_at_origin']===$p['paid']
            &&$p['due']===$p['price']+$p['fee']-$p['paid']
            &&($a['notice_data_sha256']??null)!==null);
        TransitionalCourseChangeAcademicClosure::assertStageProof($a,$job);
        TransitionalCourseChangeApprovedEvidence::assertEnvelope($a,$i['draft']['expected'][2]);
    }

    /** Native fiscal replacements cover the new course, not retained excess.
     * Hold the entire surplus on the original receipts through FAC044.
     * Native management fees are limited to a first, fully funded fee.
     * An independent V4 fiscal plan still has to verify its separate line. */
    public static function nativeAmountSplit(array $reviewed):array
    {
        $split=PendingRefundCourseChange::split($reviewed);
        $paid=$reviewed['paid'];$price=$reviewed['price'];
        $fee=$reviewed['fee'];$total=$price+$fee;
        self::check($paid>0&&$price>0&&($fee===0
                ?(!array_key_exists('fee_prior',$reviewed)&&!array_key_exists('fee_increment',$reviewed))
                :self::nativeFeeAmounts($reviewed))
            &&$split['kept']===0&&$split['reserved']===max(0,$paid-$total)
            &&($reviewed['destination_paid']??null)===min($paid,$total)
            &&($reviewed['reserved_at_origin']??null)===$split['reserved']);
        return ['transfer'=>min($paid,$total),'reserve'=>$split['reserved']];
    }

    /** No new collection or prior-fee history is inferred from this plan. */
    public static function nativeFeeAmounts(array $m):bool
    {
        return is_int($m['price']??null)&&$m['price']>0
            &&is_int($m['fee']??null)&&$m['fee']>0
            &&($m['fee_prior']??null)===0&&($m['fee_increment']??null)===$m['fee']
            &&is_int($m['paid']??null)&&$m['paid']>=$m['price']+$m['fee']
            &&$m['price']+$m['fee']<=9999999999&&$m['paid']<=9999999999;
    }

    public static function assertNativeAmounts(array $reviewed,array $parts,array $reserve=[]):void
    {
        $expected=self::nativeAmountSplit($reviewed);
        self::check($parts!==[]&&count($parts+$reserve)<=256);
        foreach (['transfer'=>$parts,'reserve'=>$reserve] as $kind=>$lots) {
            $remaining=$expected[$kind];
            foreach ($lots as $amount) {
                self::check(is_int($amount)&&$amount>0&&$amount<=$remaining);
                $remaining-=$amount;
            }
            self::check($remaining===0);
        }
    }

    /** Pure decision tested independently of transport. A missing event after
     * an attempt is REVIEW, never a new debit. */
    public static function nextMode(bool $attempted,?string $eventStatus,string $phase):string
    {
        if (!$attempted&&$eventStatus===null&&$phase==='PAID_DESTINATION_STAGED') return 'NEW';
        if ($attempted&&$eventStatus==='COMPLETED'&&in_array($phase,['PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)) return 'TERMINAL';
        if ($attempted&&$eventStatus==='COMMUNICATION_PENDING'&&$phase==='PAID_MOODLE_ACKNOWLEDGED') return 'NOTICE';
        if ($attempted&&in_array($eventStatus,['ECONOMIC_PENDING','ACADEMIC_PENDING'],true)
            &&in_array($phase,['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'],true)) return 'RECOVER';
        throw new \DomainException('REVIEW: no new attempt after uncertain outcome');
    }

    /** Absence of live channel evidence blocks new effects, never an
     * independently verified, already-accepted terminal receipt. */
    public static function executionMode(string $mode,bool $noticeAccepted,bool $hasChannelProof):string
    {
        self::check(in_array($mode,['NEW','RECOVER','NOTICE','TERMINAL'],true));
        if ($mode==='TERMINAL'||($mode==='NOTICE'&&$noticeAccepted)) return 'TERMINAL';
        return $hasChannelProof?$mode:'AWAITING_EVIDENCE';
    }

    /** Only monotonic, positively acknowledged stages may drive another
     * independent owner call. A timeout, exception, unknown or unchanged
     * checkpoint is never an automatic retry of any economic effect.
     */
    public static function canContinue(?array $previous,array $current):bool
    {
        $rank=['PROJECTION_PENDING'=>1,'MONETARY_ACKNOWLEDGED'=>2,'ACADEMIC_PENDING'=>3,
            'PAID_MOODLE_PENDING'=>4,'PAID_MOODLE_ACKNOWLEDGED'=>5,'COMMUNICATION_PENDING'=>6];
        $status=$current['status']??null;$event=$current['event']??null;
        if (!is_string($status)||!isset($rank[$status])
            ||!is_string($event)||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$event)!==1)
            return false;
        if ($previous===null) return true;
        $before=$previous['status']??null;
        return ($previous['event']??null)===$event&&is_string($before)&&isset($rank[$before])
            &&$rank[$status]>$rank[$before];
    }

    private static function one(PDO $db,string $sql,array $args):?array
    {
        $q=$db->prepare($sql);self::check($q->execute($args));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);self::check(count($rows)<=1);
        return $rows[0]??null;
    }

    /** Private CLI starts only the independently approved request. Keep
     * the journal lock, intent checks, lease and one-shot CAS in advance(). */
    public function startApproved(PDO $journal,TransitionalCourseChangeApprovedRuntime $runtime,
        \Closure $openSessions,array $audit,PendingRefundRuntimeFence $lease):array
    {
        self::check(PHP_SAPI==='cli');
        $a=$runtime->approval();
        self::check(is_string($a['operation_key']??null)&&$a['operation_key']!==''
            &&is_int($a['origin']??null)&&($a['actor']??null)===($audit['actor_id']??null));
        return $this->advance($journal,$a['origin'],$openSessions,$runtime->originalReader(),
            $runtime->providers(),$audit,$runtime->channelReader(),null,null,$runtime->fiscalRuntimeConfig(),$lease,$a['operation_key']);
    }

    /** Authenticated recovery of a previously committed native V2 plan.
     * Fiscal NEW remains exclusively private CLI; no HTTP argument can
     * cause invocation of the fiscal issuer or consume the attempt marker. */
    public function advanceApprovedRecovery(PDO $journal,int $origin,TransitionalCourseChangeApprovedRuntime $runtime,
        \Closure $openSessions,array $audit,\Closure $finishMoodle,\Closure $deliverNotice,
        array $payConfig=[],?PendingRefundRuntimeFence $lease=null):array
    {
        $a=$runtime->approval();
        self::check(array_key_exists('fiscal_issue_plan',$a)&&$a['origin']===$origin
            &&$a['actor']===($audit['actor_id']??null));
        $seen=new \WeakMap();$seen[$journal]=true;
        $open=static function()use($openSessions,$seen):array {
            $pair=$openSessions();
            foreach(['sif','web'] as $side) {
                $db=$pair[$side]??null;
                self::check($db instanceof PDO&&!isset($seen[$db]));$seen[$db]=true;
            }
            return $pair;
        };
        $started=hrtime(true);$previous=null;
        for($step=0;$step<7;++$step) {
            $out=$this->advance($journal,$origin,$open,$runtime->originalReader(),$runtime->providers(),
                $audit,$runtime->channelReader(),$finishMoodle,$deliverNotice,$payConfig,$lease,null,true);
            if(!self::canContinue($previous,$out)||hrtime(true)-$started>=3000000000)return $out;
            $previous=$out;
        }
        return $out;
    }

    public function advanceSigned(PDO $journal,int $origin,\Closure $openSessions,
        array $audit,?\Closure $channelProof,\Closure $finishMoodle,
        \Closure $deliverNotice,array $payConfig=[],?PendingRefundRuntimeFence $lease=null):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$origin>0&&!$journal->inTransaction()
            &&$journal->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$journal->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()==1);
        $r=self::one($journal,'SELECT operation_key,actor FROM intra_course_change_request_2007 WHERE source_id=?',[$origin]);
        self::check($r!==null&&is_string($r['operation_key'])&&is_string($r['actor'])&&($audit['actor_id']??null)===$r['actor']);
        return TransitionalCourseChangeOriginalApproval::withCurrent($r['operation_key'],$r['actor'],
            function(\Closure $read)use($journal,$origin,$openSessions,$r,$audit,$channelProof,$finishMoodle,$deliverNotice,$payConfig,$lease):array {
                $providers=TransitionalCourseChangeApprovedEvidence::providers($read,$r['operation_key'],$r['actor']);
                // The original confirmation can finish all available
                // checkpoints; it must not require six manual clicks just
                // because each checkpoint has a separate durable commit.
                // Keep the original publisher lease across the progression,
                // reopen the dedicated sessions per stage, and stop early
                // to leave time for the signed HTTP response. Existing
                // resume remains the only recovery after any exception.
                $seen=new \WeakMap();$seen[$journal]=true;
                $open=static function()use($openSessions,$seen):array {
                    $pair=$openSessions();
                    foreach (['sif','web'] as $side) {
                        $db=$pair[$side]??null;
                        self::check($db instanceof PDO&&!isset($seen[$db]));
                        $seen[$db]=true;
                    }
                    return $pair;
                };
                $started=hrtime(true);$previous=null;
                for ($step=0;$step<7;++$step) {
                    $out=$this->advance($journal,$origin,$open,$read,
                        $providers,$audit,$channelProof,$finishMoodle,$deliverNotice,$payConfig,$lease);
                    if (!self::canContinue($previous,$out)||hrtime(true)-$started>=3000000000) return $out;
                    $previous=$out;
                }
                return $out;
            });
    }

    /**
     * The journal connection is independent from every owner session. Open
     * sessions must be dedicated nonpersistent DEV connections. The notices
     * callback is the private WEB adapter (recipient and transport evidence);
     * its return never authorizes COMPLETE: owner verifies the receipt table.
     */
    private function advance(PDO $journal,int $origin,\Closure $openSessions,\Closure $readOriginal,
        array $evidenceProviders,array $audit,?\Closure $channelProof,?\Closure $finishMoodle,
        ?\Closure $deliverNotice,array $payConfig=[],?PendingRefundRuntimeFence $lease=null,
        ?string $startKey=null,bool $recoveryOnly=false):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$origin>0&&!$journal->inTransaction()
            &&$journal->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&in_array($journal->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            &&$journal->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()==1);
        TransitionalCourseChangeNoticeCompletion::assertStorage($journal);
        $lock='intra-cc-command-2007:'.$origin;
        $owned=self::one($journal,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$lock]);
        self::check((int)($owned['ok']??1)===0);
        $held=self::one($journal,'SELECT GET_LOCK(?,0) AS ok',[$lock]);
        self::check((int)($held['ok']??0)===1);
        $used=[$journal];
        $open=static function()use($openSessions,&$used):array {
            $pair=$openSessions();
            foreach (['sif','web'] as $kind) {
                $db=$pair[$kind]??null;
                self::check($db instanceof PDO&&!in_array($db,$used,true)&&!$db->inTransaction()
                    &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
                    &&in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                    &&$db->query('SELECT DATABASE()')->fetchColumn()===$kind.'_dev');
                $used[]=$db;
            }
            return $pair;
        };
        try {
            $request=self::one($journal,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$origin]);
            $job=self::one($journal,'SELECT * FROM intra_course_change_2007 WHERE source_id=?',[$origin]);
            self::check($request!==null&&$job!==null&&is_string($request['operation_key']??null)
                &&($audit['actor_id']??null)===$request['actor']
                &&(int)$job['target_id']>0&&$job['paid_preparation']!==null&&$job['paid_stage']!==null
                &&array_key_exists('sif_attempted_at',$request));
            $key=$request['operation_key'];$actor=$request['actor'];$dest=(int)$job['target_id'];
            $read=static function(PDO $sif,PDO $web,string $k,string $who)use($readOriginal,$request,$origin,$key,$actor,$dest):array {
                self::check($k===$key&&$who===$actor&&$sif->inTransaction()&&$web->inTransaction());
                $fresh=self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=? FOR UPDATE',[$origin]);
                $job=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
                self::check($fresh!==null&&$job!==null&&$fresh['operation_key']===$key
                    &&$fresh['input_hash']===$request['input_hash']&&(int)$job['target_id']===$dest);
                $a=$readOriginal($sif,$web,$k,$who);
                self::check(is_array($a)&&!array_key_exists('event',$a));
                self::assertIntent($fresh,$job,$a);
                $input=json_decode($fresh['reviewed_input'],true,16,JSON_THROW_ON_ERROR);
                if (isset($input['draft']['source_event_scope'])) {
                    self::check(is_string($input['draft']['source_event_scope'])&&$a['amounts']['fee']===0
                        &&$input['draft']['price']===$input['draft']['expected'][0]
                        &&($a['academic']['source_state']??null)==='0'&&($a['academic']['source_perenne']??null)==='0');
                    CourseCancellationIngressFence::courseChangeSourceEvent($web,$a['source_edition'],$input['draft']['source_event_scope']);
                }
                if (isset($input['draft']['event_scope'])) {
                    self::check(is_string($input['draft']['event_scope'])&&$a['amounts']['fee']===0);
                    CourseCancellationIngressFence::courseChangeEvent($web,$a['target_edition'],$input['draft']['event_scope']);
                }
                if (array_key_exists('fiscal_issue_plan',$a)&&$fresh['sif_attempted_at']===null) {
                    self::check($job['phase']==='PAID_DESTINATION_STAGED'&&$request['sif_attempted_at']===null);
                    self::assertNativeAmounts(json_decode($fresh['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR),$a['parts']??[],$a['reserve_parts']??[]);
                }
                return $a;
            };
            $pair=$open();
            $event=(new CourseChangeRepository(new UuidGenerator()))->findByIdempotencyKey($pair['sif'],$key);
            $mode=self::nextMode($request['sif_attempted_at']!==null,$event['STATUS']??null,$job['phase']);
            if($recoveryOnly&&$mode==='NEW') return ['status'=>'AWAITING_EVIDENCE'];
            if ($startKey!==null) {
                self::check($mode==='NEW'&&hash_equals($startKey,$key));
            } else {
                self::check($finishMoodle!==null&&$deliverNotice!==null);
            }
            $accepted=false;
            if ($mode==='NOTICE') {
                // Transport has already accepted the batch. Do not replay financial
                // projections or issue PAY again just because a later payment arrived.
                $notice=self::one($journal,'SELECT event_id,scope_sha256,manifest,revision,progress
                    FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=?',[$event['UUID_EVENT']]);
                $accepted=TransitionalCourseChangeNoticeCompletion::acceptedCandidate($event['UUID_EVENT'],$notice);
            }
            $mode=self::executionMode($mode,$accepted,$channelProof!==null&&$lease!==null);
            if ($mode==='TERMINAL')
                return $this->owner->completeCommunications($key,$actor,$origin,$dest,$open,$read,$audit);
            if ($mode==='AWAITING_EVIDENCE') return ['status'=>'AWAITING_EVIDENCE'];
            self::check($channelProof!==null&&$lease!==null);
            if ($mode==='NEW') {
                // Reject already known invalid signed intent before consuming
                // the one-shot NEW marker; owner repeats under its full locks.
                self::check($pair['sif']->beginTransaction()&&$pair['web']->beginTransaction());
                try {
                    $approval=$read($pair['sif'],$pair['web'],$key,$actor);
                    if (array_key_exists('fiscal_issue_plan',$approval)) {
                        // Only the private packet supplies the fiscal authorities and config.
                        self::check($startKey!==null&&($payConfig['env']??null)==='development');
                        TransitionalCourseChangeFiscalProducer::plan($approval);
                    } else {
                        $partition=TransitionalCourseChangeEventBinding::preflight($approval,$actor,$origin,$dest);
                        TransitionalCourseChangeFiscalResolution::assertNewFeePolicy($approval);
                        $reviewed=json_decode((string)$request['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
                        self::check(array_sum($partition['parts'])===$reviewed['destination_paid']
                            &&array_sum($partition['reserve_parts'])===$reviewed['reserved_at_origin']);
                        // Verify committed manual documents before the one-shot
                        // attempt marker. Missing fiscal evidence remains a
                        // recoverable preparation, never a spent debit attempt.
                        if ($approval['requires_invoice_scope']) {
                            $scope=TransitionalCourseChangeAcademicClosure::preparedScope($approval,$job);
                            TransitionalCourseChangeFiscalResolution::assertLocked($pair['sif'],$approval,$partition,$scope['source_price_cents']);
                        }
                    }
                    TransitionalCourseChangePaidNoticeRuntime::assertOriginalDigest($pair['web'],$request,$approval);
                }
                finally {
                    if ($pair['web']->inTransaction()) self::check($pair['web']->rollBack());
                    if ($pair['sif']->inTransaction()) self::check($pair['sif']->rollBack());
                }
                $pair=$open();
                $marked=false;
                $markAttempt=static function()use($journal,$lock,$origin,$key,$request,&$marked):bool {
                    if ($marked||$journal->inTransaction()) return false;
                    $owned=self::one($journal,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$lock]);
                    self::check((int)($owned['ok']??0)===1);
                    $q=$journal->prepare('UPDATE intra_course_change_request_2007 SET sif_attempted_at=NOW()
                        WHERE source_id=? AND operation_key=? AND input_hash=? AND sif_attempted_at IS NULL');
                    self::check($q->execute([$origin,$key,$request['input_hash']])&&$q->rowCount()===1);
                    $marked=true;return true;
                };
                if (array_key_exists('fiscal_issue_plan',$approval)) {
                    $proof=$channelProof;
                    $channelProof=static function(PDO $sif,PDO $web,array $scope)use($proof,$journal,$lock):array {
                        $owned=self::one($journal,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$lock]);
                        self::check(!$journal->inTransaction()&&(int)($owned['ok']??0)===1);
                        return $proof($sif,$web,$scope);
                    };
                }
                // The one-shot monetary CAS follows any native READY checkpoint.
                return $this->owner->run($pair['sif'],$pair['web'],'NEW',$key,$actor,$origin,$dest,
                    $read,$evidenceProviders,$audit,$channelProof,null,null,$payConfig,$lease,$approval,$markAttempt);
            }
            if ($mode==='RECOVER') return $this->owner->resumeCommitted($key,$actor,$origin,$dest,$open,
                $read,$evidenceProviders,$audit,$channelProof,$finishMoodle,$lease);
            if ($mode==='NOTICE') {
                // A fresh committed ACK replay, no token returned to HTTP.
                $context=$this->owner->run($pair['sif'],$pair['web'],'COMMUNICATION_CONTEXT',$key,$actor,$origin,$dest,
                    $read,$evidenceProviders,$audit,$channelProof,$finishMoodle);
                self::check(($context['status']??null)==='COMMUNICATION_PENDING'
                    &&($context['notice_context']['event']??null)===$event['UUID_EVENT']);
                // The private adapter must reconcile recipient, PAY and receipt.
                // Its failure leaves communication pending. No new monetary request.
                $c=$context['notice_context'];
                $resolvePay=function(string $event,int $destination,int $idpag,string $email,int $due)use(
                    $open,$c,$key,$actor,$origin,$dest,$read,$evidenceProviders,$audit,$channelProof,$finishMoodle,$payConfig):string {
                    self::check($event===$c['event']&&$destination===$dest&&$idpag===$c['destination_idpag']
                        &&$due===$c['price_cents']+$c['fee_cents']-$c['destination_paid_cents']&&$due>0
                        &&filter_var($email,FILTER_VALIDATE_EMAIL)!==false);
                    $p=$open();
                    $payment=['event'=>$event,'destination'=>$dest,'idpag'=>$idpag,'due_cents'=>$due,
                        'recipient_sha256'=>hash('sha256',strtolower(trim($email)))];
                    $r=$this->owner->run($p['sif'],$p['web'],'COMMUNICATION_CONTEXT',$key,$actor,$origin,$dest,
                        $read,$evidenceProviders,$audit,$channelProof,$finishMoodle,$payment,$payConfig);
                    self::check(($r['status']??null)==='COMMUNICATION_PENDING'
                        &&($r['notice_context']??null)===$c&&is_string($r['payment_url']??null));
                    return $r['payment_url'];
                };
                $deliverNotice($c,$request,$resolvePay);
            }
            return $this->owner->completeCommunications($key,$actor,$origin,$dest,$open,$read,$audit);
        } finally {
            $released=self::one($journal,'SELECT RELEASE_LOCK(?) AS ok',[$lock]);
            self::check((int)($released['ok']??0)===1);
        }
    }
}
