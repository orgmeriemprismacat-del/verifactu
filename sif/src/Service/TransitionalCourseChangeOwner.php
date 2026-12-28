<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** Private DEV owner of the monetary phase for an already staged destination.
 * The server must supply disposable sessions, the independent durable approval
 * reader and the real cross-channel fence. No WEB mutation or academic finish.
 */
final class TransitionalCourseChangeOwner
{
    public function __construct(private TransitionalCourseChangeFunds $funds) {}

    /** The caller supplies the original key, never a browser preview. NEW and
     * RECOVER are distinct: a missing anchor during recovery never permits debit.
     * After any exception discard both sessions and reconcile the original key.
     */
    public function run(PDO $sif,PDO $web,string $mode,string $key,string $actor,int $origin,int $destination,
        \Closure $readOriginal,array $evidenceProviders,array $audit,\Closure $channelProof,?\Closure $finishMoodle=null,
        ?array $paymentNotice=null,array $payConfig=[],?PendingRefundRuntimeFence $lease=null,?array $newApproval=null,?\Closure $markAttempt=null):array
    {
        // Acquire the edition exclusion outside the native transactions and
        // enrollment mutexes. Preserve the existing durable approval owner.
        if (getenv('SIF_ENV')!=='development') throw new \LogicException('Invalid private course-change owner scope');
        foreach ([$sif,$web] as $db) {
            if ($db->inTransaction() || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
                throw new \LogicException('Dedicated strict DEV connections required');
        }
        return CourseCancellationIngressFence::withStagedCourseChange($sif,$web,$origin,$destination,
            function(array $scope)use($sif,$web,$mode,$key,$actor,$origin,$destination,$readOriginal,$evidenceProviders,
                $audit,$channelProof,$finishMoodle,$paymentNotice,$payConfig,$lease,$newApproval,$markAttempt):array {
                $guardedRead=static function(PDO $s,PDO $w,string $k,string $who)use($scope,$readOriginal,$origin,$destination):array {
                    $a=$readOriginal($s,$w,$k,$who);
                    CourseCancellationIngressFence::assertStagedCourseChangeApproval($s,$scope,$a,$origin,$destination);
                    return $a;
                };
                return $this->runLocked($sif,$web,$mode,$key,$actor,$origin,$destination,$guardedRead,$evidenceProviders,
                    $audit,$channelProof,$finishMoodle,$paymentNotice,$payConfig,$scope,$lease,$newApproval,$markAttempt);
            });
    }

    private function runLocked(PDO $sif,PDO $web,string $mode,string $key,string $actor,int $origin,int $destination,
        \Closure $readOriginal,array $evidenceProviders,array $audit,\Closure $channelProof,?\Closure $finishMoodle,
        ?array $paymentNotice,array $payConfig,array $editionScope,?PendingRefundRuntimeFence $lease,?array $newApproval,?\Closure $markAttempt):array
    {
        // Communications may only inspect a previously committed academic ACK.
        $resume=$mode==='RESUME_ACADEMIC';
        $contextOnly=$mode==='COMMUNICATION_CONTEXT';
        if ($paymentNotice!==null&&!$contextOnly) throw new \LogicException('PAY requires committed communication replay');
        if ($contextOnly) $mode='ACK_ACADEMIC';
        $locks=self::lockPlan($origin,$destination);
        $new=$mode==='NEW';
        if ($new&&($lease===null||$newApproval===null||$markAttempt===null))
            throw new \LogicException('UC071 NEW requires the shared projection owner and original intent');
        if (!$new&&($newApproval!==null||$markAttempt!==null)) throw new \LogicException('Only NEW may mark an attempt');
        if (getenv('SIF_ENV')!=='development'||$sif===$web||$sif->inTransaction()||$web->inTransaction()
            ||!in_array($mode,['NEW','RECOVER','ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC','RESUME_ACADEMIC','COMPLETE_NOTICE'],true)||trim($key)!==$key||$key===''||strlen($key)>160
            ||trim($actor)===''||($audit['actor_id']??null)!==$actor
            ||(in_array($mode,['FINISH_MOODLE','ACK_ACADEMIC','RESUME_ACADEMIC'],true)!==($finishMoodle!==null)))
            throw new \LogicException('Invalid private course-change owner scope');
        $sessions=[];
        foreach (['sif'=>$sif,'web'=>$web] as $kind=>$db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                ||self::scalar($db,'SELECT DATABASE()')!==$kind.'_dev')
                throw new \LogicException('Dedicated strict DEV connections required');
            $sessions[$kind]=(string)self::scalar($db,'SELECT CONNECTION_ID()');
            if (!preg_match('/^[1-9][0-9]*$/D',$sessions[$kind])) throw new \LogicException('Invalid session');
        }
        $held=[];$borrowed=[];$uncertain=null;$primary=null;$leaseAttempted=false;$leaseScope=null;
        try {
            foreach ($new?[]:$locks as [$kind,$name]) {
                $db=$kind==='sif'?$sif:$web;
                $owned=self::scalar($db,'SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',[$name]);
                if (in_array($owned,[1,'1'],true)&&$kind==='web'&&ManualLinkedRuntime::fenceEnabled()
                    &&isset($editionScope[$origin],$editionScope[$destination])) {
                    // withStagedCourseChange already holds the exact WEB pair.
                    $borrowed[]=[$kind,$name];continue;
                }
                if (!in_array($owned,[0,'0'],true))
                    throw new \RuntimeException('Course-change lock ownership uncertain');
                $uncertain=[$kind,$name];
                $acquired=self::scalar($db,'SELECT GET_LOCK(?,0)',[$name]);
                if (in_array($acquired,[0,'0'],true)) { $uncertain=null;throw new \DomainException('REVIEW: course change busy'); }
                if (!in_array($acquired,[1,'1'],true)) throw new \RuntimeException('Course-change lock acquisition uncertain');
                $held[]=$uncertain;$uncertain=null;
            }
            // The outer adapter releases edition locks; the native owner
            // merely verifies them at every existing session checkpoint.
            $sessionHeld=array_merge($held,$borrowed);
            foreach (array_unique(array_column($editionScope,'scope')) as $edition)
                $sessionHeld[]=['sif',EditionCancellationManifestRepository::editionLock($edition)];
            if (!$web->beginTransaction()) throw new \RuntimeException('WEB transaction unavailable');
            // Native fiscal producers must commit independently of the money
            // transaction. Hold the same edition/CURS/FLOW/WEB fences through
            // both checkpoints; ordinary approvals remain unaffected.
            // PREPARED and READY are independently committed on the original
            // operation UUID. Keep the session lease across both transactions.
            $native=$new&&array_key_exists('fiscal_issue_plan',$newApproval);
            if ($native) {
                $leaseScope=$newApproval['baseline']??null;
                $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
                if (!is_array($leaseScope)||SharedTransitionalProjectionFence::enrollmentIds($leaseScope)!==$ids)
                    throw new \DomainException('REVIEW: fiscal baseline unavailable');
                $sessionHeld=array_merge($sessionHeld,$locks);
            }
            $producer=($new&&!$native)?null:(new TransactionRunner($sif))->run(function(PDO $db)use($web,$mode,$key,$actor,$origin,$destination,
                $readOriginal,$payConfig,$channelProof,$sessions,$sessionHeld,$evidenceProviders,
                $native,$lease,$leaseScope,&$leaseAttempted,$newApproval,$editionScope):?array {
                if ($native) {
                    $leaseAttempted=true;
                    if (!$lease->acquire($db,$web,$leaseScope)||!$lease->held($db,$web,$leaseScope))
                        throw new \DomainException('REVIEW: fiscal lease unavailable');
                    CourseCancellationIngressFence::assertStagedCourseChangeApproval($db,$editionScope,$newApproval,$origin,$destination);
                }
                SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$origin,$destination]);
                $repo=new CourseChangeRepository(new UuidGenerator());$ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
                foreach($ids as $id)$repo->lockEnrollment($db,$id);
                $raw=$readOriginal($db,$web,$key,$actor);
                self::assertSessions($db,$web,$sessions,$sessionHeld);
                if ($native) {
                    if (TransitionalCourseChangeEventBinding::digest($raw)!==TransitionalCourseChangeEventBinding::digest($newApproval))
                        throw new \DomainException('REVIEW: fiscal intent changed');
                    TransitionalCourseChangePaidNoticeRuntime::assertOriginalDigest($web,[
                        'source_id'=>$origin,'source_idpag'=>$raw['baseline'][$origin]['idpag'],
                        'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$raw['request_input_hash']??null],$raw);
                }
                if(!array_key_exists('fiscal_issue_plan',$raw))return null;
                if(array_key_exists('event',$raw)||($raw['operation_key']??null)!==$key||($raw['actor']??null)!==$actor
                    ||($raw['origin']??null)!==$origin||($raw['destination']??null)!==$destination)
                    throw new \DomainException('REVIEW: original fiscal approval unavailable');
                $existing=$repo->findByIdempotencyKey($db,$key,true);
                $anchor=TransitionalCourseChangeScopedTransfer::hasAnchor($db,$key,true);
                self::assertDisposition($mode,$existing!==null,$anchor);
                if($mode==='NEW')return ['raw'=>$raw,'execute'=>TransitionalCourseChangeFiscalProducer::prepare($db,$web,$raw,$payConfig,$channelProof,$evidenceProviders)];
                TransitionalCourseChangeFiscalProducer::resolve($db,$raw);
                return ['raw'=>$raw,'execute'=>false];
            });
            if($producer!==null){
                if ($native) {
                    $guard=static function()use($lease,$sif,$web,$leaseScope,$sessions,$sessionHeld):void {
                        self::assertSessions($sif,$web,$sessions,$sessionHeld,false);
                        if (!$lease->held($sif,$web,$leaseScope)) throw new \DomainException('REVIEW: fiscal lease lost');
                    };
                    if ($producer['execute']) TransitionalCourseChangeFiscalProducer::execute(
                        $sif,$web,$producer['raw'],$payConfig,$channelProof,$guard);
                    $guard();
                    $newApproval=(new TransactionRunner($sif))->run(static function(PDO $db)use($producer,$actor,$origin,$destination):array {
                        $ready=TransitionalCourseChangeFiscalProducer::resolve($db,$producer['raw']);
                        TransitionalCourseChangeEventBinding::preflight($ready,$actor,$origin,$destination);
                        return $ready;
                    });
                    // Release WEB row locks before the independent attempt CAS.
                    // The same physical sessions retain the named locks.
                    if (!$web->rollBack()||!$web->beginTransaction()) throw new \RuntimeException('WEB restart failed');
                    $guard();
                }
                $originalRead=$readOriginal;
                $digest=TransitionalCourseChangeEventBinding::digest($producer['raw']);
                $readOriginal=static function(PDO $s,PDO $w,string $k,string $who)use($originalRead,$digest):array {
                    $raw=$originalRead($s,$w,$k,$who);
                    if(TransitionalCourseChangeEventBinding::digest($raw)!==$digest)
                        throw new \DomainException('REVIEW: fiscal approval changed');
                    return TransitionalCourseChangeFiscalProducer::resolve($s,$raw);
                };
            }
            $result=(new TransactionRunner($sif))->run(function(PDO $db) use ($web,$mode,$key,$actor,$origin,$destination,
                $readOriginal,$evidenceProviders,$audit,$channelProof,$sessions,$sessionHeld,$editionScope,$finishMoodle,$contextOnly,$resume,$paymentNotice,$payConfig,
                $new,$lease,$locks,$newApproval,$markAttempt,&$leaseAttempted,&$leaseScope):array {
                if ($new) {
                    // The shared lease owns the same native lock plan, not
                    // a nested acquisition on locks this owner already holds.
                    // Acquire NOWAIT before FLOW/enrollment writes; the
                    // independent original approval is reread under the locks.
                    $leaseScope=$newApproval['baseline']??null;
                    $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
                    if (!is_array($leaseScope)||SharedTransitionalProjectionFence::enrollmentIds($leaseScope)!==$ids)
                        throw new \DomainException('REVIEW: original projection baseline missing');
                    if (!$leaseAttempted) {
                        $leaseAttempted=true;
                        if (!$lease->acquire($db,$web,$leaseScope))
                            throw new \DomainException('REVIEW: shared all-channel lease unavailable');
                    }
                    if (!$lease->held($db,$web,$leaseScope)) throw new \DomainException('REVIEW: shared lease lost');
                    $sessionHeld=array_merge($sessionHeld,$locks); // check both scopes; each owner releases its own locks
                    // No attempt is consumed just because the writer lease
                    // is busy/unavailable. Mark on the independent command
                    // journal BEFORE locking its row on this WEB session.
                    // A lost CAS response still prevents any new effect.
                    CourseCancellationIngressFence::assertStagedCourseChangeApproval($db,$editionScope,$newApproval,$origin,$destination);
                    self::assertSessions($db,$web,$sessions,$sessionHeld);
                    if ($markAttempt()!==true||!$lease->held($db,$web,$leaseScope))
                        throw new \DomainException('REVIEW: original attempt not durably marked');
                }
                SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$origin,$destination]);
                $repo=new CourseChangeRepository(new UuidGenerator());
                $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
                foreach ($ids as $id) $repo->lockEnrollment($db,$id);
                $a=$readOriginal($db,$web,$key,$actor);
                if (!is_array($a)||array_key_exists('event',$a)||($a['operation_key']??null)!==$key
                    ||($a['actor']??null)!==$actor||($a['origin']??null)!==$origin||($a['destination']??null)!==$destination)
                    throw new \DomainException('REVIEW: original independent approval unavailable');
                self::assertSessions($db,$web,$sessions,$sessionHeld);
                if ($new&&(TransitionalCourseChangeEventBinding::digest($a)!==TransitionalCourseChangeEventBinding::digest($newApproval)
                    ||!$lease->held($db,$web,$leaseScope)))
                    throw new \DomainException('REVIEW: shared lease or original approval changed');
                $existing=$repo->findByIdempotencyKey($db,$key,true);
                $anchor=TransitionalCourseChangeScopedTransfer::hasAnchor($db,$key,isset($a['invoice_scope']));
                self::assertDisposition($mode,$existing!==null,$anchor);
                if ($contextOnly&&(($existing['STATUS']??null)!=='COMMUNICATION_PENDING'
                    ||TransitionalCourseChangeAcademicClosure::lockedPhase($web,$a+['event'=>$existing['UUID_EVENT']])!=='COMPLETE'))
                    throw new \DomainException('REVIEW: committed academic ACK required for communications');
                if ($mode==='NEW') {
                    $registration=TransitionalCourseChangeEventBinding::record($db,$web,$a,$actor,$origin,$destination);
                    if ($registration['reused']!==false) throw new \DomainException('REVIEW: unexpected event reuse');
                    $event=$registration['event'];
                    // Repeat the actual recipient-data preflight under the
                    // owner's locks. A changed scope rolls back this event
                    // before any transfer or reservation is committed.
                    TransitionalCourseChangePaidNoticeRuntime::assertOriginalDigest($web,[
                        'source_id'=>$origin,'source_idpag'=>$a['baseline'][$origin]['idpag'],
                        'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$a['request_input_hash']??null],$a);
                } else {
                    $event=$existing['UUID_EVENT'];
                }
                if ($mode==='COMPLETE_NOTICE') {
                    // Terminal mode cannot reach a monetary writer, channel proof or transport.
                    TransitionalCourseChangeFunds::approvedPartition($a+['event'=>$event],$event,$actor,$origin,$destination);
                    $result=TransitionalCourseChangeNoticeCompletion::advance($db,$web,$a+['event'=>$event]);
                    self::assertSessions($db,$web,$sessions,$sessionHeld);
                    if ($result['web_commit_required']) {
                        // SIF terminal already committed on entry.
                        if (!$web->commit()||$web->inTransaction()) throw new \RuntimeException('WEB terminal commit uncertain');
                    }
                    unset($result['web_commit_required']);
                    return $result;
                }
                if ($resume) {
                    $phase=TransitionalCourseChangeAcademicClosure::lockedPhase($web,$a+['event'=>$event]);
                    $mode=self::resumeMode($existing['STATUS']??null,$phase);
                }
                // The approval is reread from its private durable source under the same locks.
                $digest=TransitionalCourseChangeEventBinding::digest($a);
                $read=function(PDO $s,PDO $w,string $uuid,string $who) use ($readOriginal,$key,$actor,$event,$digest):array {
                    if ($uuid!==$event||$who!==$actor) throw new \DomainException('REVIEW: event scope changed');
                    $current=$readOriginal($s,$w,$key,$who);
                    if (!is_array($current)||array_key_exists('event',$current)
                        ||TransitionalCourseChangeEventBinding::digest($current)!==$digest)
                        throw new \DomainException('REVIEW: independent approval changed');
                    return $current+['event'=>$uuid];
                };
                $p=TransitionalCourseChangeFunds::approvedPartition($a+['event'=>$event],$event,$actor,$origin,$destination);
                if ($mode!=='NEW') {
                    // The economic checkpoint must already be committed before
                    // WEB closure. No SIF status change in CLOSE_WEB.
                    $closed=false;
                    if (in_array($mode,['CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC'],true)) {
                        if (!in_array($existing['STATUS']??null,$mode==='ACK_ACADEMIC'?['ACADEMIC_PENDING','COMMUNICATION_PENDING']:['ACADEMIC_PENDING'],true))
                            throw new \DomainException('REVIEW: committed academic checkpoint required');
                        $closed=TransitionalCourseChangeAcademicClosure::isClosed($web,$a+['event'=>$event]);
                        if (in_array($mode,['FINISH_MOODLE','ACK_ACADEMIC'],true)&&!$closed)
                            throw new \DomainException('REVIEW: committed WEB closure required before Moodle');
                    }
                    $verified=$this->funds->inspectCommittedTransfer($db,$web,$event,$actor,$origin,$destination,
                        $read,$evidenceProviders,$audit,$channelProof,in_array($mode,['ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC'],true),$closed,$mode==='ACK_ACADEMIC');
                    if ($resume&&$mode==='ACADEMIC'&&($verified['status']??null)==='PROJECTION_PENDING') {
                        // No academic change until the separate projector ACK is committed.
                        self::assertSessions($db,$web,$sessions,$sessionHeld);
                        return $verified+['event'=>$event];
                    }
                    if (in_array($mode,['ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC'],true)) {
                        $verified=TransitionalCourseChangeAcademicHandoff::acknowledge($db,$web,$a+['event'=>$event],
                            $p,$verified,$actor,$origin,$destination,$closed,$mode==='ACK_ACADEMIC');
                    }
                    if (in_array($mode,['CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC'],true)) {
                        if (($verified['academic_handoff_reused']??null)!==true)
                            throw new \DomainException('REVIEW: original committed handoff required');
                        $verified=TransitionalCourseChangeAcademicClosure::close($db,$web,$a+['event'=>$event],
                            $verified,$closed,$mode==='ACK_ACADEMIC');
                        if (in_array($mode,['FINISH_MOODLE','ACK_ACADEMIC'],true)) {
                            $verified=TransitionalCourseChangeMoodleCheckpoint::finish($db,$web,$a+['event'=>$event],
                                $verified,$finishMoodle,$mode==='ACK_ACADEMIC');
                        }
                        if ($mode==='ACK_ACADEMIC') {
                            $verified=TransitionalCourseChangeAcademicAck::record($db,$web,$a+['event'=>$event],$verified);
                            self::assertSessions($db,$web,$sessions,$sessionHeld);
                            // Release the destination only on a replay of a committed
                            // SIF ACK. A failed/uncertain first SIF commit leaves it fenced.
                            if (!$contextOnly && $verified['academic_ack_reused']===true) {
                                TransitionalCourseChangeAcademicAck::releaseDestination($db,$web,$a+['event'=>$event],$verified);
                                self::assertSessions($db,$web,$sessions,$sessionHeld);
                                if (!$web->commit()) throw new \RuntimeException('WEB destination release uncertain');
                                $verified['destination_released']=true;
                            }
                            if ($contextOnly) {
                                $context=TransitionalCourseChangeAcademicAck::communicationContext($a+['event'=>$event],$verified);
                                $result=['status'=>'COMMUNICATION_PENDING','notice_context'=>$context];
                                // Only the private worker requests a URL, after checking the
                                // approved student recipient. No token in the fiscal journal.
                                if ($paymentNotice!==null) $result['payment_url']=TransitionalCourseChangeDestinationLink::issueLocked(
                                    $db,$web,$context,$paymentNotice,$payConfig);
                                self::assertSessions($db,$web,$sessions,$sessionHeld);
                                return $result;
                            }
                            return $verified+['event'=>$event];
                        }
                        self::assertSessions($db,$web,$sessions,$sessionHeld);
                        // No SIF mutation in this path. If either commit/response
                        // is uncertain, repeat CLOSE_WEB with the original key.
                        if (!$web->commit()||$web->inTransaction())
                            throw new \RuntimeException('WEB academic commit uncertain');
                        return $verified+['event'=>$event];
                    }
                } else {
                    $effect=$p['reserve_parts']===[]
                        ?$this->funds->transferApproved($db,$web,$event,$actor,$origin,$destination,$read,$evidenceProviders,$audit,$channelProof)
                        :$this->funds->transferWithSurplus($db,$web,$event,$actor,$origin,$destination,$read,$evidenceProviders,$audit,$channelProof);
                    if (($effect['idempotency_reused']??null)!==false) throw new \DomainException('REVIEW: unexpected debit replay');
                    $plan=TransitionalCourseChangeFunds::assertRecoveryPlan($p,$effect['projection']);
                    $journal=(new TransitionalEnrollmentPaymentProjection())->load($db,$plan['operation']);
                    if ($journal===null||$journal['plan']!==$plan||$journal['acknowledged'])
                        throw new \DomainException('REVIEW: original PREPARE not verified');
                    $verified=['status'=>'PROJECTION_PENDING','projection'=>$plan,
                        'approval_scope'=>TransitionalCourseChangePaymentGate::scope($a+['event'=>$event],false),
                        'surplus_case_id'=>$p['reserve_parts']!==[]?$a['case_id']:null];
                }
                self::assertSessions($db,$web,$sessions,$sessionHeld);
                if ($new&&!$lease->held($db,$web,$leaseScope))
                    throw new \DomainException('REVIEW: shared lease lost before economic commit');
                return $verified+['event'=>$event];
            });
            if ($new&&!$lease->held($sif,$web,$leaseScope))
                throw new \RuntimeException('Course-change lease lost after economic commit; reconcile original key');
            // Other phases keep WEB read-only; CLOSE_WEB commits inside the SIF lock scope.
            if ($web->inTransaction()&&(!$web->rollBack()||$web->inTransaction())) throw new \RuntimeException('WEB cleanup uncertain');
            if ($new&&!$lease->held($sif,$web,$leaseScope))
                throw new \RuntimeException('Course-change lease lost during cleanup; reconcile original key');
            return $result;
        } catch (\Throwable $e) {
            $primary=$e;
            throw new \RuntimeException('Course-change outcome requires reconciliation of original key; discard sessions',0,$e);
        } finally {
            $cleanup=$uncertain!==null;
            if ($uncertain!==null) $held[]=$uncertain;
            foreach ([$web,$sif] as $db) {
                try { if ($db->inTransaction()&&(!$db->rollBack()||$db->inTransaction())) $cleanup=true; }
                catch (\Throwable) { $cleanup=true; }
            }
            if ($leaseAttempted&&!$cleanup) {
                try {if (!$lease->release($sif,$web)) $cleanup=true;}
                catch (\Throwable) {$cleanup=true;}
            }
            foreach (array_reverse($held) as [$kind,$name]) {
                try { if ((string)self::scalar($kind==='sif'?$sif:$web,'SELECT RELEASE_LOCK(?)',[$name])!=='1') $cleanup=true; }
                catch (\Throwable) { $cleanup=true; }
            }
            if ($cleanup) throw new \RuntimeException('Course-change cleanup uncertain; discard sessions and reconcile original key',0,$primary);
        }
    }

    /** Recover an already committed ordinary monetary effect end to end.
     * Each stage gets its own fresh dedicated DEV connections. The factory
     * is trusted server composition, not HTTP input. It must not reuse
     * connections, including after an uncertain result. No NEW path here:
     * missing original event/anchor is reconciliation, never another debit.
     * A shared projector ACK (including its already-ACKed fast path) is
     * followed by a fresh owner inspection of the original event/batch.
     */
    public function recoverProjection(string $key,string $actor,int $origin,int $destination,
        \Closure $openSessions,\Closure $readOriginal,array $evidenceProviders,array $audit,\Closure $channelProof,PendingRefundRuntimeFence $lease):array
    {
        $open=self::freshSessionFactory($openSessions);
        $pair=$open();
        $before=$this->run($pair['sif'],$pair['web'],'RECOVER',$key,$actor,$origin,$destination,
            $readOriginal,$evidenceProviders,$audit,$channelProof);
        if (($before['status']??null)==='MONETARY_ACKNOWLEDGED') return $before;
        if (($before['status']??null)!=='PROJECTION_PENDING')
            throw new \DomainException('REVIEW: original committed projection required');
        return $this->recoverPendingProjection($before,$key,$actor,$origin,$destination,
            $open,$readOriginal,$evidenceProviders,$audit,$channelProof,$lease);
    }

    /** Single private entry for resuming a committed paid change. Reuse the
     * existing locked dispatcher and projector; no NEW or communication send.
     * Each call advances at most one checkpoint, even if projection is pending.
     */
    public function resumeCommitted(string $key,string $actor,int $origin,int $destination,
        \Closure $openSessions,\Closure $readOriginal,array $evidenceProviders,array $audit,
        \Closure $channelProof,\Closure $finishMoodle,PendingRefundRuntimeFence $lease):array
    {
        $open=self::freshSessionFactory($openSessions);
        $pair=$open();
        $before=$this->run($pair['sif'],$pair['web'],'RESUME_ACADEMIC',$key,$actor,$origin,$destination,
            $readOriginal,$evidenceProviders,$audit,$channelProof,$finishMoodle);
        if (!self::needsProjection($before)) return $before;
        return $this->recoverPendingProjection($before,$key,$actor,$origin,$destination,
            $open,$readOriginal,$evidenceProviders,$audit,$channelProof,$lease);
    }

    /** First commit SIF terminal; only a fresh owner session may close WEB. */
    public function completeCommunications(string $key,string $actor,int $origin,int $destination,
        \Closure $openSessions,\Closure $readOriginal,array $audit):array
    {
        $open=self::freshSessionFactory($openSessions);
        $never=static function():never { throw new \LogicException('Terminal mode cannot authorize a channel effect'); };
        $pair=$open();
        $result=$this->run($pair['sif'],$pair['web'],'COMPLETE_NOTICE',$key,$actor,$origin,$destination,
            $readOriginal,[],$audit,$never);
        if (($result['status']??null)==='COMPLETE') return $result;
        if (($result['status']??null)!=='NOTICE_ACKNOWLEDGED')
            throw new \DomainException('REVIEW: unexpected notice terminal state');
        $pair=$open();
        $after=$this->run($pair['sif'],$pair['web'],'COMPLETE_NOTICE',$key,$actor,$origin,$destination,
            $readOriginal,[],$audit,$never);
        if (($after['status']??null)!=='COMPLETE'||($after['event']??null)!==$result['event']
            ||($after['target_id']??null)!==$destination)
            throw new \DomainException('REVIEW: original notice terminal state changed');
        return $after;
    }

    public static function needsProjection(array $checkpoint):bool
    {
        $status=$checkpoint['status']??null;
        if ($status==='PROJECTION_PENDING') return true;
        if (in_array($status,['ACADEMIC_PENDING','PAID_MOODLE_PENDING',
            'PAID_MOODLE_ACKNOWLEDGED','COMMUNICATION_PENDING'],true)) return false;
        throw new \DomainException('REVIEW: unexpected committed course change checkpoint');
    }

    private static function freshSessionFactory(\Closure $openSessions):\Closure
    {
        if (getenv('SIF_ENV')!=='development') throw new \LogicException('DEV recovery only');
        $used=[];
        return static function() use ($openSessions,&$used):array {
            $pair=$openSessions();
            if (!is_array($pair)||!($pair['sif']??null) instanceof PDO||!($pair['web']??null) instanceof PDO
                ||$pair['sif']===$pair['web'])
                throw new \LogicException('Separate fresh recovery sessions required');
            foreach (['sif','web'] as $kind) {
                $db=$pair[$kind];
                if (in_array($db,$used,true)||$db->inTransaction()
                    ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                    ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                    ||self::scalar($db,'SELECT DATABASE()')!==$kind.'_dev')
                    throw new \LogicException('Fresh dedicated strict DEV recovery sessions required');
                // Keep references until all stages finish, so object IDs cannot
                // be recycled and accidentally accepted as a fresh connection.
                $used[]=$db;
            }
            return $pair;
        };
    }

    private function recoverPendingProjection(array $before,string $key,string $actor,int $origin,int $destination,
        \Closure $open,\Closure $readOriginal,array $evidenceProviders,array $audit,\Closure $channelProof,PendingRefundRuntimeFence $lease):array
    {
        $event=$before['event'];
        $read=static function(PDO $s,PDO $w,string $uuid,string $who) use ($readOriginal,$key,$actor,$event):array {
            if ($uuid!==$event||$who!==$actor)
                throw new \DomainException('REVIEW: original recovery event changed');
            $a=$readOriginal($s,$w,$key,$who);
            if (!is_array($a)||array_key_exists('event',$a)||($a['operation_key']??null)!==$key)
                throw new \DomainException('REVIEW: original recovery approval unavailable');
            return TransitionalCourseChangeFiscalProducer::resolve($s,$a)+['event'=>$uuid];
        };
        $pair=$open();
        // Recovery uses the shared owner's dedicated PAGAMENT writer; the
        // earlier academic writer is not reused for a monetary projection.
        $projectionWeb=$lease->openWeb(true);
        if ($projectionWeb===$pair['web']||$projectionWeb===$pair['sif'])
            throw new \LogicException('Independent projection WEB writer required');
        $ack=CourseCancellationIngressFence::withStagedCourseChange($pair['sif'],$projectionWeb,$origin,$destination,
            static function(array $scope)use($pair,$projectionWeb,$origin,$destination,$before,$audit,$read,$channelProof,$lease):array {
                $guardedRead=static function(PDO $s,PDO $w,string $uuid,string $who)use($scope,$read,$origin,$destination):array {
                    $a=$read($s,$w,$uuid,$who);
                    CourseCancellationIngressFence::assertStagedCourseChangeApproval($s,$scope,$a,$origin,$destination);
                    return $a;
                };
                return TransitionalCourseChangeFunds::recoverCommittedProjection($pair['sif'],$projectionWeb,
                    $before,$audit,$guardedRead,$channelProof,$lease);
            });
        $pair=$open();
        $after=$this->run($pair['sif'],$pair['web'],'RECOVER',$key,$actor,$origin,$destination,
            $readOriginal,$evidenceProviders,$audit,$channelProof);
        self::assertProjectionRecovery($before,$ack,$after);
        return $after;
    }

    /** Compare original intent, shared ACK and final owner inspection.
     * A matching operation ID alone does not establish approval or case
     * identity. Never report completion or advance the academic phase here.
     */
    public static function assertProjectionRecovery(array $before,array $ack,array $after):void
    {
        if (($before['status']??null)!=='PROJECTION_PENDING'
            ||($ack['status']??null)!=='MONETARY_ACKNOWLEDGED'
            ||($after['status']??null)!=='MONETARY_ACKNOWLEDGED'
            ||!is_array($before['projection']??null)
            ||!is_string($before['projection']['operation']??null)
            ||($ack['operation']??null)!==$before['projection']['operation']
            ||($after['projection']??null)!==$before['projection']
            ||!is_string($before['event']??null)
            ||($after['event']??null)!==$before['event']
            ||!is_array($before['approval_scope']??null)
            ||($after['approval_scope']??null)!==$before['approval_scope']
            ||!array_key_exists('surplus_case_id',$before)
            ||!array_key_exists('surplus_case_id',$ack)
            ||!array_key_exists('surplus_case_id',$after)
            ||$ack['surplus_case_id']!==$before['surplus_case_id']
            ||$after['surplus_case_id']!==$before['surplus_case_id'])
            throw new \DomainException('REVIEW: projection recovery identity or ACK changed');
    }

    /** Select one phase from committed owner state, never from a browser
     * request or a stale response. Each invocation commits at most one
     * checkpoint; a missing economic ACK returns PROJECTION_PENDING.
     */
    public static function resumeMode(mixed $sifStatus,mixed $webPhase):string
    {
        if ($sifStatus==='ECONOMIC_PENDING'&&$webPhase==='PAID_DESTINATION_STAGED')
            return 'ACADEMIC';
        if ($sifStatus==='ACADEMIC_PENDING') {
            if ($webPhase==='PAID_DESTINATION_STAGED') return 'CLOSE_WEB';
            if ($webPhase==='PAID_MOODLE_PENDING') return 'FINISH_MOODLE';
            if ($webPhase==='PAID_MOODLE_ACKNOWLEDGED') return 'ACK_ACADEMIC';
        }
        if ($sifStatus==='COMMUNICATION_PENDING'&&in_array($webPhase,['PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true))
            return 'ACK_ACADEMIC';
        throw new \DomainException('REVIEW: inconsistent committed course change checkpoints');
    }

    public static function assertDisposition(string $mode,bool $event,bool $anchor):void
    {
        if (($mode==='NEW'&&!$event&&!$anchor)||(in_array($mode,['RECOVER','ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC','RESUME_ACADEMIC','COMPLETE_NOTICE'],true)&&$event&&$anchor)) return;
        throw new \DomainException('REVIEW: inconsistent or already used course-change identity; reconcile before retry');
    }

    /** Existing lock names only. Acquire with NOWAIT semantics to avoid waiting
     * across the legacy and SIF lock orders; release in reverse on exit. */
    public static function lockPlan(int $origin,int $destination):array
    {
        if ($origin<=0||$destination<=0||$origin===$destination||max($origin,$destination)>2147483647)
            throw new \DomainException('REVIEW: invalid course-change lock scope');
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);$locks=[];
        foreach ($ids as $id) $locks[]=['sif','SIF.CURS.'.substr(hash('sha256',(string)$id),0,40)];
        foreach ($ids as $id) $locks[]=['sif','sif:uc014:course:'.$id];
        foreach ($ids as $id) $locks[]=['web','intra-cancel-2008:'.$id];
        return $locks;
    }

    private static function assertSessions(PDO $sif,PDO $web,array $sessions,array $held,bool $sifTransaction=true):void
    {
        foreach (['sif'=>$sif,'web'=>$web] as $kind=>$db) {
            if ($db->inTransaction()!==($kind==='web'||$sifTransaction)||(string)self::scalar($db,'SELECT CONNECTION_ID()')!==$sessions[$kind])
                throw new \RuntimeException('Course-change session or transaction lost');
        }
        foreach ($held as [$kind,$name]) {
            if ((string)self::scalar($kind==='sif'?$sif:$web,'SELECT IS_USED_LOCK(?)',[$name])!==$sessions[$kind])
                throw new \RuntimeException('Course-change lock lost');
        }
    }

    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('Course-change session query unavailable');
        $value=$q->fetchColumn();$q->closeCursor();return $value;
    }
}

