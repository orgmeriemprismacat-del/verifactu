<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 adapter only. UC028 owns its journal, idempotency, payment transaction and source verification. */
final class PendingRefundRegistration
{
    /** The server orchestrator supplies the existing UC028 baseline provider only
     * with an independently owned WEB transaction and all-channel fence.
     * HTTP does not construct an unverified provider or open WEB credentials here.
     */
    public function __construct(private PDO $db,private array $config,
        private ?RefundRegistrationBaselineProvider $projectionBaseline=null) {}

    /** Compose UC028's real baseline provider on the server owner's locked
     * WEB session. The owner must independently enforce the all-channel
     * fence across UC028 COMMIT and FAC044 settlement/PREPARE, and release
     * its read-only WEB transaction before using fresh sessions for recover.
     * The separate held check must attest the original continuous lease for
     * the exact baseline scope, NOT acquire a new lease after losing it.
     * The authenticated owner must also enforce current INTRA apartats/rols
     * WRITE + READ and the economic case ACL; those are not a channel fence.
     * This method neither creates credentials nor claims that fence exists.
     */
    public static function handleWithFencedBaseline(PDO $sif,PDO $web,array $config,
        array $identity,array $cmd,\Closure $allChannelFence,\Closure $assertChannelFenceHeld): array
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true
            || !self::supportsFencedAction($cmd['action']??null)
            || $sif===$web || $sif->inTransaction() || !$web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Authorized DEV SIF and locked WEB sessions required');
        }
        if (!class_exists(RefundRegistrationProjectionBaseline::class)
            || !class_exists(TransitionalEnrollmentPaymentProjection::class)
            || !method_exists(TransitionalEnrollmentPaymentProjection::class,'capturePreEffectBaseline')) {
            throw new \LogicException('Missing shared UC028 projection dependencies');
        }
        $owner=self::fencedSessionIdentity($sif,$web);
        $scope=null;
        $ownerCheckpoint=static function() use($sif,$web,$owner,&$scope,$assertChannelFenceHeld):void {
            self::assertChannelFenceCheckpoint($sif,$web,$owner,$scope,$assertChannelFenceHeld);
        };
        $guardedFence=static function(PDO $s,PDO $w,array $rows) use
            ($sif,$web,$allChannelFence,$ownerCheckpoint,&$scope):bool {
            if ($s!==$sif || $w!==$web || !$s->inTransaction() || !$w->inTransaction()
                || $rows===[] || ($scope!==null && $scope!==$rows)) {
                throw new \LogicException('Refund baseline owner or scope changed');
            }
            $ownerCheckpoint();
            return self::withOwnerRecheck(
                static function() use($s,$w,$rows,$allChannelFence,&$scope):bool {
                    if ($scope===null) {
                        if ($allChannelFence($s,$w,$rows)!==true) return false;
                        $scope=$rows;
                    }
                    return true;
                },
                static function() use($s,$ownerCheckpoint):void {
                    $ownerCheckpoint();
                    if (!$s->inTransaction()) throw new \LogicException('Refund baseline SIF transaction lost');
                }
            );
        };
        $bridge=new self($sif,$config,new RefundRegistrationProjectionBaseline($web,$guardedFence));
        return self::withOwnerRecheck(
            static function() use($bridge,$identity,$cmd,$sif,$ownerCheckpoint):array {
                $result=$bridge->handleInternal($identity,$cmd,$ownerCheckpoint);
                if ($sif->inTransaction()) {
                    throw new \RuntimeException('Review original refund outcome; SIF transaction remains');
                }
                return $result;
            },
            $ownerCheckpoint
        );
    }

    /** Private owner composition for a previously approved confirmation.
     * Hold the original fence through both SIF commits/PREPARE; then the
     * owner explicitly finishes its read-only WEB scope and releases that
     * lease. Only then obtain *fresh* connections and use the exact UC028
     * registration and operation to recover the shared projection and ACK.
     * The owner supplies real authorization, cleanup and both fences.
     * No HTTP exposure, credentials, retry loop or second monetary effect.
     * On any exception the owner discards its sessions and reconciles the
     * original receipt (possibly already committed), never creates another.
     */
    public static function confirmAndRecover(PDO $sif,PDO $web,array $config,array $identity,
        array $cmd,\Closure $allChannelFence,\Closure $assertChannelFenceHeld,
        \Closure $finishOriginalScope,\Closure $openFreshSessions,\Closure $recoveryFence,?\Closure $recoveryHeld=null):array
    {
        if (($cmd['action']??null)!=='confirm_registration') {
            throw new \LogicException('Original approved FAC044 confirmation required');
        }
        $original=self::devSessionIdentity($sif,$web);
        $result=self::handleWithFencedBaseline($sif,$web,$config,$identity,$cmd,$allChannelFence,$assertChannelFenceHeld);
        $operation=$result['projection_operation']??null;
        $linked=($result['registered']??null)===true && is_string($operation)
            && preg_match('/^[a-f0-9]{64}$/D',$operation)===1;
        if (!$linked && $result!==['link_required'=>true]) {
            throw new \RuntimeException('FAC044 confirmation uncertain; reconcile original receipt');
        }
        // A link-only result is not a PREPARE; return it without a fresh REFUND.
        // On a registered result PREPARE is already durable.
        if ($finishOriginalScope($sif,$web)!==true || $sif->inTransaction() || $web->inTransaction()) {
            throw new \RuntimeException('FAC044 original scope cleanup uncertain; reconcile original receipt');
        }
        self::assertDevSessionIdentity($sif,$web,$original);
        if (!$linked) return $result;
        [$freshSif,$freshWeb]=self::assertFreshRecoverySessions($sif,$web,$original,$openFreshSessions());
        $ack=PendingRefundCases::recoverRegistration($freshSif,$freshWeb,$cmd['case_id'],$cmd['registration'],
            $identity,$config,$recoveryFence,$operation,$recoveryHeld);
        if (($ack['status']??null)!=='ACKNOWLEDGED' || ($ack['operation']??null)!==$operation) {
            throw new \RuntimeException('FAC044 projection uncertain; recover original settlement');
        }
        return $result+['projection_status'=>'ACKNOWLEDGED'];
    }

    /** The recovery owner must not recycle a physical connection from either
     * completed stage. The canonical recoverer checks strict PDO and gates.
     */
    private static function assertFreshRecoverySessions(PDO $sif,PDO $web,array $original,mixed $sessions):array
    {
        if (!is_array($sessions) || !array_is_list($sessions) || count($sessions)!==2
            || !$sessions[0] instanceof PDO || !$sessions[1] instanceof PDO
            || in_array($sessions[0],[$sif,$web],true) || in_array($sessions[1],[$sif,$web],true)
            || $sif->inTransaction() || $web->inTransaction()
            || $sessions[0]->inTransaction() || $sessions[1]->inTransaction()) {
            throw new \LogicException('Fresh disposable FAC044 recovery sessions required');
        }
        $fresh=self::devSessionIdentity($sessions[0],$sessions[1]);
        // Connection identifiers are local to each physical database server.
        if ($fresh[0]===$original[0] || $fresh[1]===$original[1]) {
            throw new \LogicException('FAC044 recovery connection reused');
        }
        return $sessions;
    }

    /** Keep checking the same fence after UC028 COMMIT and before/after
     * settlement PREPARE. A completed or link-only replay may have no capture
     * and cannot create a fresh monetary effect through this boundary.
     */
    private static function assertChannelFenceCheckpoint(PDO $sif,PDO $web,array $owner,
        ?array $scope,\Closure $assertHeld):void
    {
        self::assertFencedSessionIdentity($sif,$web,$owner);
        if ($scope===null) return;
        $sifActive=$sif->inTransaction();
        self::withOwnerRecheck(
            static function() use($sif,$web,$scope,$assertHeld):void {
                if ($assertHeld($sif,$web,$scope)!==true) {
                    throw new \RuntimeException('FAC044 original channel fence lost; reconcile original receipt');
                }
            },
            static function() use($sif,$web,$owner,$sifActive):void {
                self::assertFencedSessionIdentity($sif,$web,$owner);
                if ($sif->inTransaction()!==$sifActive) {
                    throw new \LogicException('Refund owner SIF transaction changed at fence checkpoint');
                }
            }
        );
    }

    /** Both steps of the same private UC028 workflow require the owner. */
    public static function supportsFencedAction(mixed $action):bool
    {
        return in_array($action,['preview_registration','confirm_registration'],true);
    }

    /** Always recheck, including on failure. Never let a failing final
     * check erase the original error or turn an uncertain outcome into a
     * business rejection that could be retried as a fresh REFUND.
     */
    private static function withOwnerRecheck(\Closure $work,\Closure $checkpoint):mixed
    {
        $primary=null;
        try {
            return $work();
        } catch (\Throwable $e) {
            $primary=$e;
            throw $e;
        } finally {
            try {
                $checkpoint();
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    'FAC044 owner checkpoint uncertain; discard sessions and reconcile original receipt',
                    0,$primary??$e);
            }
        }
    }

    /** FAC044 private server entry points share the same physical DEV target
     * and session identity checks. Metadata only, not a channel fence.
     * Both connections must already belong to the caller.
     */
    public static function devSessionIdentity(PDO $sif,PDO $web):array
    {
        if (getenv('SIF_ENV')!=='development' || $sif===$web
            || $sif->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || RefundRegistrationSql::column($sif,'SELECT DATABASE()')!=='sif_dev'
            || RefundRegistrationSql::column($web,'SELECT DATABASE()')!=='web_dev') {
            throw new \LogicException('Refund owner physical DEV context lost');
        }
        return [self::sessionId($sif),self::sessionId($web)];
    }

    public static function assertDevSessionIdentity(PDO $sif,PDO $web,array $expected):void
    {
        if (self::devSessionIdentity($sif,$web)!==$expected) {
            throw new \LogicException('Refund owner session replaced; reconcile original receipt');
        }
    }

    /** WEB is read-only and stays locked; SIF legitimately commits twice. */
    private static function fencedSessionIdentity(PDO $sif,PDO $web):array
    {
        if (!$web->inTransaction()) throw new \LogicException('Refund owner WEB transaction lost');
        return self::devSessionIdentity($sif,$web);
    }

    private static function assertFencedSessionIdentity(PDO $sif,PDO $web,array $expected):void
    {
        if (!$web->inTransaction()) throw new \LogicException('Refund owner WEB transaction lost');
        self::assertDevSessionIdentity($sif,$web,$expected);
    }

    public function handle(array $identity,array $cmd): array
    {
        return $this->handleInternal($identity,$cmd,null);
    }

    private function handleInternal(array $identity,array $cmd,?\Closure $ownerCheckpoint): array
    {
        if ($this->db->inTransaction() || !class_exists(RefundRegistrationPendingReservation::class)
            || !method_exists(RefundRegistrationNotificationService::class,'internalOnly')
            || ($this->config['refund_registration']['transitional_only']??false)!==true
            || !in_array($cmd['action'],['preview_registration','confirm_registration'],true)
            || isset($cmd['evidence_id']) || isset($cmd['reason'])
            || !preg_match('/^[a-f0-9]{64}$/D',$cmd['digest']??'')
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$cmd['case_id'])
            || trim($cmd['name'])==='') throw new \DomainException();
        $key='fac044:'.$cmd['case_id'];
        if (getenv('SIF_ENV')!=='development'
            || $this->db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($this->db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Dedicated strict DEV refund session required');
        }
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($this->db,'development');
        return self::withCaseLock($this->db,$key,function(\Closure $caseCheckpoint) use($identity,$cmd,$ownerCheckpoint):array {
            $checkpoint=static function() use($caseCheckpoint,$ownerCheckpoint):void {
                $caseCheckpoint();
                if ($ownerCheckpoint!==null) $ownerCheckpoint();
            };
            $checkpoint();
            return $this->process($identity,$cmd,$checkpoint);
        });
    }

    /** Same FAC044 advisory lock across the UC028 and settlement commits.
     * Never borrow a lock already owned by this connection (GET_LOCK is
     * reentrant). Treat a lost acquisition response as uncertain, not busy.
     * The owner must discard the session after any uncertain result.
     */
    private static function withCaseLock(PDO $db,string $key,\Closure $work):array
    {
        $session=self::sessionId($db);
        if (self::lockOwner($db,$key)===$session) {
            throw new \RuntimeException('FAC044 preexisting lock; discard session');
        }
        $attempted=false;$acquired=false;$primary=null;
        try {
            $attempted=true;
            $result=RefundRegistrationSql::column($db,'SELECT GET_LOCK(?, 5)',[$key]);
            if (in_array($result,[0,'0'],true)) {
                $attempted=false;
                throw new \DomainException('FAC044 case busy');
            }
            if (!in_array($result,[1,'1'],true)) {
                throw new \RuntimeException('FAC044 lock acquisition uncertain');
            }
            $acquired=true;
            self::assertCaseLock($db,$key,$session);
            $result=$work(static fn()=>self::assertCaseLock($db,$key,$session));
            self::assertCaseLock($db,$key,$session);
            if ($db->inTransaction()) {
                throw new \RuntimeException('FAC044 unexpected open transaction');
            }
            return $result;
        } catch (\Throwable $e) {
            $primary=$e;
            throw $e;
        } finally {
            if ($attempted) self::finish($db,$key,$primary,$session,$acquired);
        }
    }

    private static function sessionId(PDO $db):string
    {
        $id=RefundRegistrationSql::column($db,'SELECT CONNECTION_ID()');
        if ((!is_string($id)&&!is_int($id)) || preg_match('/^[1-9][0-9]*$/D',(string)$id)!==1) {
            throw new \RuntimeException('FAC044 session identity uncertain');
        }
        return (string)$id;
    }

    /** NULL means unowned. FALSE is a failed/missing result, not absence. */
    private static function lockOwner(PDO $db,string $key):?string
    {
        $id=RefundRegistrationSql::column($db,'SELECT IS_USED_LOCK(?)',[$key]);
        if ($id===null) return null;
        if ((!is_string($id)&&!is_int($id)) || preg_match('/^[1-9][0-9]*$/D',(string)$id)!==1) {
            throw new \RuntimeException('FAC044 lock owner uncertain');
        }
        return (string)$id;
    }

    private static function assertCaseLock(PDO $db,string $key,string $session):void
    {
        if (self::sessionId($db)!==$session || self::lockOwner($db,$key)!==$session) {
            throw new \RuntimeException('FAC044 lock or session lost; reconcile original receipt');
        }
    }

    private static function begin(PDO $db): void
    {
        if ($db->inTransaction() || $db->beginTransaction()!==true || !$db->inTransaction()) {
            throw new \RuntimeException('FAC044 transaction start uncertain');
        }
    }

    private static function commit(PDO $db): void
    {
        if (!$db->inTransaction() || $db->commit()!==true || $db->inTransaction()) {
            throw new \RuntimeException('FAC044 commit uncertain; reconcile original receipt');
        }
    }

    private static function rollback(PDO $db): void
    {
        if (!$db->inTransaction() || $db->rollBack()!==true || $db->inTransaction()) {
            throw new \RuntimeException('FAC044 rollback uncertain');
        }
    }

    /** Always try rollback and release independently, but never touch a
     * borrowed or replacement session's lock. An uncertain acquisition
     * always requires reconciliation even if cleanup is successful.
     */
    private static function finish(PDO $db,string $key,?\Throwable $primary,string $session,bool $acquired):void
    {
        $cleanup=null;
        try {
            if (self::sessionId($db)!==$session) throw new \RuntimeException('FAC044 session changed');
            if ($db->inTransaction()) self::rollback($db);
        } catch (\Throwable $e) {
            $cleanup=$e;
        }
        try {
            if (self::sessionId($db)!==$session) throw new \RuntimeException('FAC044 session changed');
            $owner=self::lockOwner($db,$key);
            if ($owner===$session) {
                if (!in_array(RefundRegistrationSql::column($db,'SELECT RELEASE_LOCK(?)',[$key]),[1,'1'],true)
                    || self::sessionId($db)!==$session || self::lockOwner($db,$key)===$session) {
                    throw new \RuntimeException('FAC044 lock release uncertain');
                }
            } elseif ($acquired) {
                throw new \RuntimeException('FAC044 acquired lock no longer owned');
            }
        } catch (\Throwable $e) {
            $cleanup??=$e;
        }
        if (!$acquired || $cleanup!==null) {
            throw new \RuntimeException('FAC044 cleanup or acquisition uncertain; discard session and reconcile original receipt',0,$primary??$cleanup);
        }
    }

    /** Existing V5 response shape. Internal PREPARE identities never cross HTTP. */
    public static function receiptResponse(array $result): array
    {
        if (($result['preview_only']??false)===true) {
            return array_intersect_key($result,array_flip(['preview_only','remaining','beneficiary','receipt_total_cents','entity_refund_cents','other_member_refund_cents','receipt_cases']));
        }
        return array_intersect_key($result,array_flip([
            'registered','link_required','registration','preview_hash','remaining','beneficiary','receipt_total_cents','entity_refund_cents','other_member_refund_cents','receipt_cases',
        ]));
    }

    /** Only the case and server-computed digest cross the UC028 preview boundary. */
    public static function previewRequest(array $cmd): array
    {
        return RefundRegistrationRequest::normalize(['action'=>'preview_pending_refund',
            'pending_case_id'=>$cmd['case_id'],'source_sha256'=>$cmd['digest']]+(array_key_exists('observation',$cmd)?['observation'=>PendingRefundCases::returnObservation($cmd['observation'])]:[]));
    }

    /** Match the original UC028 approval, not a browser-supplied payment identity. */
    public static function assertCompletedConfirmation(array $case,array $cmd,string $actor): void
    {
        if (($case['state']??null)!=='COMPLETED'
            || ($case['case_id']??null)!==($cmd['registration']??null)
            || ($case['actor_id']??null)!==$actor
            || ($case['input']['decision_ref']??null)!=='FAC044:'.$cmd['case_id']
            || ($case['input']['reason_code']??null)!=='FAC044_VERIFIED_RETURN'
            || (array_key_exists('observation',$cmd)&&($case['input']['reason']??null)!==PendingRefundCases::verifiedReturnReason(PendingRefundCases::returnObservation($cmd['observation'])))
            || !is_string($case['preview_hash']??null) || !is_string($cmd['preview_hash']??null)
            || !hash_equals($case['preview_hash'],$cmd['preview_hash'])
            || !is_int($case['reservation_proof']['version']??null)
            || $case['reservation_proof']['version']!==($cmd['version']??null)) {
            throw new \DomainException('Original confirmation required');
        }
    }

    /** A private confirmation ticket must be obtainable through the very
     * same fenced entry as confirmation. Check the real baseline under the
     * FLOW and WEB locks; UC028 captures it again before writing the REFUND.
     * Never turn this preflight into effect proof. HTTP remains preview-only.
     */
    private function preflightFencedPreview(array $proof,\Closure $checkpoint):void
    {
        if ($this->projectionBaseline===null) return;
        $plan=(new RefundRegistrationSourceResolver())->plan(RefundRegistrationSourceResolver::subset($proof,false));
        RefundRegistrationProjectionBaseline::normalize(
            $this->projectionBaseline->capture($this->db,$plan['parts']),$plan['parts']);
        $checkpoint();
    }

    private function process(array $identity,array $cmd,\Closure $checkpoint): array
    {
        $cases=new PendingRefundCases($this->db);
        $actor=$identity['actor_id'];
        $decision='FAC044:'.$cmd['case_id'];
        $workflow=new RefundRegistrationWorkflow($this->db,$this->config,null,null,$this->projectionBaseline);
        self::begin($this->db);
        if(($cmd['action']??null)==='confirm_registration'&&is_string($cmd['registration']??null)&&preg_match('/^[a-f0-9]{64}$/D',$cmd['registration'])){
            $hint=(new RefundRegistrationJournal())->load($this->db,$cmd['registration'],false);
            if(isset($hint['evidence']['allocations'])){
                $scope=RefundRegistrationReservationScope::selectors($hint['evidence']['allocations'])['cases'];
                if($scope!==[]){
                    if(!isset($scope[$cmd['case_id']]))throw new \DomainException();
                    RefundRegistrationReservationScope::lockFlows($this->db,array_keys($scope),$actor);
                }
            }
        }
        $row=$cases->receiptContext($actor,$cmd,false);
        // Only a previously confirmed proposal may bypass the open-state check.
        // Never submit a second UC028 confirmation on the recovery path.
        if ($cmd['action']==='confirm_registration') {
            foreach (['registration','preview_hash'] as $field) {
                if (!is_string($cmd[$field]??null) || !preg_match('/^[a-f0-9]{64}$/D',$cmd[$field]))
                    throw new \DomainException();
            }
            $journal=new RefundRegistrationJournal();
            $completed=$journal->load($this->db,$cmd['registration']);
            if (($completed['state']??null)==='COMPLETED') {
                self::assertCompletedConfirmation($completed,$cmd,$actor);
                if (!hash_equals($completed['evidence_hash'],$journal->hash($completed['evidence'])))
                    throw new \DomainException();
                PendingRefundCases::verifyReceiptFields($completed['evidence'],$cmd);
                $linked=RefundRegistrationSql::one($this->db,'SELECT case_id FROM pending_refund_settlement
                    WHERE registration_id=? AND case_id=? FOR UPDATE',[$cmd['registration'],$cmd['case_id']]);
                if ($linked===null) {
                    self::rollback($this->db);
                    return ['link_required'=>true];
                }
                if ($linked['case_id']!==$cmd['case_id']) throw new \DomainException();
                $linkedResult=$cases->matchReceipt($actor,$cmd['name'],$cmd,$this->config,true,$identity);
                $operation=$linkedResult['projection_operation'];
                $checkpoint();
                self::commit($this->db);
                $checkpoint();
                return ['registered'=>true,'projection_operation'=>$operation];
            }
        }
        PendingRefundCases::assertOpenReceiptContext($row,$cmd);
        $cases->assertPriorSettlementAcknowledged($cmd['case_id'],$row);
        // If a previous commit lost its response, use the existing link-only path first.
        if ($cases->unlinkedRegistrationCandidates($cmd['case_id'],$actor)!==[]) {
            self::rollback($this->db);
            return ['link_required'=>true];
        }
        $preview=$cmd['action']==='preview_registration';
        if ($preview) {
            // UC028 owns the evidence lookup and revalidates the ACL and reserved lots.
            self::commit($this->db);
            $checkpoint();
            $result=$workflow->run($identity,self::previewRequest($cmd));
            $checkpoint();
            if (($result['state']??null)!=='PREVIEWED' || isset($result['lock_release_state'])) {
                throw new \DomainException();
            }
            $cmd['registration']=$result['case_id'];
            $cmd['preview_hash']=$result['preview_hash'];
            self::begin($this->db);
            $hint=(new RefundRegistrationJournal())->load($this->db,$cmd['registration'],false);
            $scope=RefundRegistrationReservationScope::selectors($hint['evidence']['allocations']??[])['cases'];
            if($scope!==[])RefundRegistrationReservationScope::lockFlows($this->db,array_keys($scope),$actor);
            $row=$cases->receiptContext($actor,$cmd);
        }
        foreach (['registration','preview_hash'] as $field) {
            if (!preg_match('/^[a-f0-9]{64}$/D',$cmd[$field]??'')) throw new \DomainException();
        }
        $journal=new RefundRegistrationJournal();
        $proposal=$journal->load($this->db,$cmd['registration']);
        if (($proposal['state']??null)!=='PREVIEWED' || $proposal['actor_id']!==$actor
            || ($proposal['input']['decision_ref']??null)!==$decision
            || ($proposal['input']['reason_code']??null)!=='FAC044_VERIFIED_RETURN'
            || $proposal['expires_at']<time()
            || !hash_equals($proposal['preview_hash'],$cmd['preview_hash'])
            || ($proposal['input']['reason']??null)!==PendingRefundCases::verifiedReturnReason(PendingRefundCases::returnObservation($cmd['observation']??null))) throw new \DomainException();
        $proof=(new RefundRegistrationEvidenceSource($this->config))->load($proposal['input']['evidence_id']);
        if (!hash_equals($proposal['evidence_hash'],$journal->hash($proof))) throw new \DomainException();
        PendingRefundCases::verifyReceiptFields($proof,$cmd);
        if ($preview) $this->preflightFencedPreview($proof,$checkpoint);
        self::commit($this->db);
        if ($preview) {
            $total=RefundRegistrationSourceResolver::cents($proof['amount']);
            $entity=$total-RefundRegistrationSourceResolver::memberCents($proof);
            $other=RefundRegistrationSourceResolver::memberCents($proof)-$cmd['cents'];
            $mixed=$entity+$other>0?['receipt_total_cents'=>$total,'entity_refund_cents'=>$entity,'other_member_refund_cents'=>$other]:[];
            if(isset($proposal['receipt_cases']))$mixed['receipt_cases']=$proposal['receipt_cases'];
            // The public bridge lacks the shared owner. Preserve verification
            // and existing-receipt recovery without issuing a confirmation ticket.
            if ($this->projectionBaseline===null) {
                return ['preview_only'=>true,'remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents']-$cmd['cents'],
                    'beneficiary'=>$proof['beneficiary']['name']]+$mixed;
            }
            return ['registration'=>$cmd['registration'],'preview_hash'=>$cmd['preview_hash'],
                'remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents']-$cmd['cents'],'beneficiary'=>$proof['beneficiary']['name']]+$mixed;
        }
        $checkpoint();
        $result=$workflow->run($identity,['action'=>'confirm_refund','case_id'=>$cmd['registration'],
            'preview_hash'=>$cmd['preview_hash']]);
        // A confirmed UC028 may already have committed. If ownership was
        // lost, leave its original receipt for link-only reconciliation;
        // never start a fresh settlement on a replacement session.
        $checkpoint();
        if (($result['state']??null)!=='COMPLETED' || $result['case_id']!==$cmd['registration']
            || ($result['notification']['state']??null)!==RefundRegistrationNotificationService::INTERNAL_HANDOFF
            || isset($result['lock_release_state'])) throw new \DomainException();
        self::begin($this->db);
        // Use the same server recovery boundary after UC028 COMMIT. If a
        // concurrent link won, verify its existing PREPARE instead of
        // consuming the reserve a second time.
        $operation=$cases->reconcileUnlinkedRegistration($cmd['case_id'],$cmd['registration'],
            $identity,$cmd['name'],$this->config);
        $checkpoint();
        self::commit($this->db);
        $checkpoint();
        return ['registered'=>true,'projection_operation'=>$operation];
    }
}
