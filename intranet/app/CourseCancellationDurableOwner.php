<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationBatchExecutor.php';
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/CourseCancellationImpactReader.php';
require_once __DIR__.'/CourseCancellationAcademicEffects.php';
require_once __DIR__.'/CourseCancellationNoticeHandoff.php';
require_once __DIR__.'/CourseCancellationChildFacts.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository;
use Prisma\Sif\Service\CourseCancellationEditionCommit;
use Prisma\Sif\Service\CourseCancellationNoticeOutbox;

/** Private co-located runtime composition, never constructed from HTTP.
 * No new credential, endpoint, transport or lock namespace. The deployment
 * owner must supply its real all-channel edition lease, canonical PAY and
 * economics evidence and authorized child steps. No default/boolean
 * readiness is accepted from a request. SIF/Web PDOs are provisioned by
 * the private owner, not the public Intranet connection factory. */
final class CourseCancellationDurableOwner implements CourseCancellationBatchOwner
{
    private ?array $active=null;
    private ?array $manifest=null;
    private bool $finalizing=false;
    private ?SifInternalApiClient $client=null;

    public function __construct(private PDO $sif,private PDO $web,private object $intranet,private object $operator,
        private Closure $withEditionLease,private Closure $assertEditionLease,private Closure $readCanonicalChildren,
        private Closure $stepCanonicalChild,private ?Closure $deliverPending=null,private bool $qaDelivery=false,private bool $resumeOnly=false,private ?CourseCancellationSpecialistBridge $specialists=null,
        private ?Closure $remoteReadiness=null,private ?Closure $remoteMethod=null) {}

    /** Wire the original signed UC006 and FAC044 commands to this owner. */
    public function executor(SifInternalApiClient $client):CourseCancellationBatchExecutor
    {
        if (!$this->operator instanceof Usuari) throw new DomainException('CUR010 authenticated operator required',403);
        $this->client=$client;
        return CourseCancellationBatchExecutor::withCanonicalChildren($this,$this->operator,$client,
            fn(array $binding,int $id,string $actor):bool=>$this->assertChildFence($binding,$id,$actor));
    }

    public function remoteExecutor(Closure $step):CourseCancellationBatchExecutor
    {
        return new CourseCancellationBatchExecutor($this,$step);
    }

    private function guard():bool
    {
        return $this->active!==null && getenv('SIF_ENV')==='development'
            && ($this->assertEditionLease)($this->sif,$this->web,$this->active)===true;
    }

    private function requireGuard():void
    {if (!$this->guard()) throw new DomainException('CUR010 actual edition lease unavailable',409);}

    private function identity(array $m):void
    {
        $this->requireGuard();
        if ($m!==$this->manifest || ($m['operation_id']??null)!==$this->active['request_id'])
            throw new DomainException('CUR010 manifest differs from active operation',409);
    }

    public function previewSource(array $command):array
    {
        $e=IntranetCourseStateManager::edition($command['edition']);
        return (new CourseCancellationImpactReader($this->web))->source((int)$e['any'],$e['mes'],$e['curs']);
    }

    public function withOperation(array $command,string $requestId,string $fingerprint,Closure $run):array
    {
        if ($this->active!==null || $this->sif->inTransaction() || $this->web->inTransaction() || getenv('SIF_ENV')!=='development')
            throw new DomainException('CUR010 runtime unavailable',503);
        [$actor]=SifAuthenticatedActor::fromUser($this->operator);
        if (($command['actor']??null)!==$actor) throw new DomainException('CUR010 authenticated actor differs',403);
        $e=IntranetCourseStateManager::edition($command['edition']);
        IntranetCourseStateManager::requestId($requestId);
        $scope=['edition_id'=>$e['any'].':'.$e['mes'].':'.$e['curs'],'request_id'=>$requestId,'actor'=>$command['actor']];
        // The owner retains this exact lease across the root allocation,
        // external signed calls, WEB commit and SIF ACK. No per-child lock
        // is retained here; native commands can acquire their own locks.
        return ($this->withEditionLease)($this->sif,$this->web,$scope,function()use($scope,$command,$requestId,$fingerprint,$run):array {
            $this->active=$scope;
            try {
                $this->requireGuard();
                return (new EditionCancellationManifestRepository())->withRoot($this->sif,$requestId,$scope['edition_id'],$scope['actor'],
                    $command['from'],$fingerprint,
                    function(string $uuid)use($command,$requestId):array {
                        $source=$this->previewSource($command);
                        $candidate=CourseCancellationBatchPlan::freezeConfirmed($command,$requestId,$uuid,$source);
                        // Only the fresh-root builder: don't strand an edition
                        // with ordinary children already withdrawn and a missing
                        // specialist. The admission fence cleans proven orphans.
                        if (CourseCancellationSpecialistBridge::missingOwners($candidate['manifest'],$this->specialists)!==[])
                            throw new DomainException('CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE',409);
                        // Ordinary UC006 also needs its native FAC044 owner.
                        // Refuse a fresh root before any academic write if
                        // the original actor lacks either circuit.
                        $ordinary=array_filter($candidate['manifest']['children'],
                            static fn(array $child):bool=>($child['commercial_owner']??'ORDINARY')==='ORDINARY');
                        if ($ordinary!==[]) {
                            if ($this->remoteReadiness!==null) {
                                $gates=($this->remoteReadiness)();
                                if (($gates['ordinary']??false)!==true) throw new DomainException('CUR010_CHILD_OWNER_UNAVAILABLE',409);
                                $paidEnabled=($gates['paid']??false)===true;
                            } else {
                                require_once __DIR__.'/IntranetCancellationCommand.php';
                                require_once __DIR__.'/PendingRefundInbox.php';
                                [$actor,$roles]=SifAuthenticatedActor::fromUser($this->operator);
                                if (!IntranetCancellationCommand::enabled() || !PendingRefundInbox::writable($actor,$roles)
                                    || getenv('SIF_PENDING_REFUNDS_DEV')!=='1' || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
                                    || getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1')
                                    throw new DomainException('CUR010_CHILD_OWNER_UNAVAILABLE',409);
                                $paidEnabled=getenv('INTRA_CANCELLATION_2008_PAID')==='1';
                            }
                            // The paid UC006 gate is independent. A paid
                            // child must not strand the rest of the roster.
                            $byId=array_column($source['enrollments'],null,'id');
                            foreach ($ordinary as $child) {
                                if (($byId[$child['enrollment_id']]['web_paid_cents']??0)>0 && !$paidEnabled)
                                    throw new DomainException('CUR010_CHILD_OWNER_UNAVAILABLE',409);
                            }
                        }
                        return $candidate;
                    },
                    fn(PDO $db,string $edition,string $request):bool=>$db===$this->sif && $edition===$scope['edition_id']
                        && $request===$requestId && $this->guard(),
                    function(array $root)use($run):array {$this->manifest=$root['manifest'];return $run($this->manifest);},
                    function(array $root):array {
                        $this->identity($root['manifest']);
                        return CourseCancellationBatchPlan::terminalEvidence($root['manifest'],$this->facts($root['manifest']));
                    },$this->resumeOnly);
            } finally {$this->manifest=null;$this->active=null;$this->finalizing=false;}
        });
    }

    /** Bridge for the native signed #2008 and FAC044 calls. A binding for
     * another child, actor or root never borrows the active edition lease. */
    public function assertChildFence(array $binding,int $id,string $actor):bool
    {
        if (!$this->guard() || $this->manifest===null || $actor!==$this->active['actor']) return false;
        $m=$this->manifest;
        $requests=EditionCancellationManifestRepository::childRequests($m);
        return isset($requests[$id]) && $binding===['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],
            'manifest_digest'=>$m['digest'],'edition_id'=>$m['edition_id'],'child_key'=>CourseCancellationPreview::childKey($m['operation_id'],$id),
            'baixa_request'=>$requests[$id]];
    }

    public function facts(array $manifest):array
    {
        $this->identity($manifest);
        $children=($this->readCanonicalChildren)($this->sif,$this->web,$manifest);
        // Existing canonical child owner must return exact authoritative
        // roster/receipt/PAY evidence, never a request body or a stale result.
        if (!is_array($children) || !is_array($children['children']??null) || ($children['manifest_digest']??null)!==$manifest['digest']
            || ($children['operation_id']??null)!==$manifest['operation_id'] || ($children['event_uuid']??null)!==$manifest['event_uuid'])
            throw new DomainException('CUR010 canonical children scope differs');
        $children=CourseCancellationChildFacts::read($this->sif,$this->web,$manifest,$children,fn()=> $this->guard(),
            function(int $id):?string {
                // Notice method evidence is not needed to authorize the
                // academic finalizer. Do not call a signed HTTP reader
                // while holding WEB row locks; re-resolve after commit.
                if ($this->finalizing) return null;
                if ($this->remoteMethod!==null) {
                    try {return ($this->remoteMethod)($id);}
                    catch (RuntimeException) {return null;}
                }
                [$actor,$roles]=SifAuthenticatedActor::fromUser($this->operator);
                $client=$this->client??new SifInternalApiClient();
                try {
                    $e=IntranetEnrollmentPaymentReader::methodEvidence($id,
                        fn(string $method):array=>$client->searchEnrollmentPaymentMethods($actor,$roles,$method,0,[$id]));
                } catch (RuntimeException) {return null;}
                if ($e['review']!==[] || $e['matched']===[] || array_diff($e['matched'],['TPV','Transferència'])!==[]) return null;
                return implode(' i ',array_map(static fn(string $method):string=>$method==='TPV'?'targeta de dèbit o crèdit':'transferència bancària',$e['matched']));
            },$this->specialists);
        $edition=(new CourseCancellationEditionCommit())->facts($this->sif,$manifest);
        if ($edition['edition_commit']==='COMMITTED') {
            if (CourseCancellationAcademicEffects::committedSnapshot($this->web,$manifest)!==$edition['web_snapshot'])
                throw new DomainException('CUR010 committed edition snapshot changed');
            $mail=(new CourseCancellationNoticeOutbox())->facts($this->sif,$manifest,fn()=> $this->guard());
        } else {
            $mail=['notifications'=>'NOT_STARTED'];
        }
        // Only this in-process writer may interpret its PREPARE as ready
        // to stage. After a lost invocation, it is UNKNOWN, not NOT_STARTED.
        if ($this->finalizing && $edition['edition_commit']==='UNKNOWN') $edition=['edition_commit'=>'NOT_STARTED','edition_commit_ref'=>null];
        $this->requireGuard();
        return array_replace($children,$edition,$mail,['edition_fence'=>'VERIFIED']);
    }

    public function step(array $manifest,array $action):void
    {
        $this->identity($manifest);
        $facts=$this->facts($manifest);$next=CourseCancellationBatchPlan::next($manifest,$facts);
        if ($next['action']==='CHILDREN_PENDING'? !in_array($action,$next['pending'],true):$next!==$action)
            throw new DomainException('CUR010 owner step differs from fresh evidence',409);
        $kind=$action['action'];
        if ($kind==='OWNER_ADVANCE_SPECIALIST') {
            if ($this->specialists===null) throw new DomainException('CUR010 native specialist unavailable',503);
            $child=null;
            foreach ($manifest['children'] as $entry) if ($entry['enrollment_id']===$action['enrollment_id']) $child=$entry;
            if ($child===null) throw new DomainException('CUR010 native specialist child missing',409);
            $this->specialists->step($this->sif,$this->web,$manifest,$child,$action,fn()=> $this->guard());
        } elseif ($kind==='OWNER_FINALIZE_ACADEMIC_EDITION') {
            (new CourseCancellationEditionCommit())->run($this->sif,$this->web,$manifest,fn()=> $this->guard(),
                function(PDO $web,array $m):void {
                    $this->finalizing=true;
                    try {CourseCancellationAcademicEffects::stageFromManifest($web,$m,fn()=>$this->facts($m));}
                    finally {$this->finalizing=false;}
                },static fn(PDO $web,array $m):array=>CourseCancellationAcademicEffects::committedSnapshot($web,$m));
        } elseif ($kind==='OWNER_RECOVER_EDITION_COMMIT') {
            // No repeat of a PREPARE with unknown WEB COMMIT outcome.
            return;
        } elseif ($kind==='OWNER_STAGE_SHARED_NOTICES') {
            $prepared=CourseCancellationNoticeHandoff::prepareFromWeb($this->web,$manifest,$facts,$this->intranet,$this->operator,
                fn()=> $this->guard());
            (new CourseCancellationNoticeOutbox())->stage($this->sif,$manifest,
                CourseCancellationNoticeHandoff::outboxPlan($manifest,$prepared),fn()=> $this->guard());
        } elseif ($kind==='OWNER_RECOVER_NOTICES') {
            // The delivery owner, if privately provisioned, consumes only
            // persisted PENDING intents with private claims. No transport
            // by default, no retries from this coordinator.
            if ($this->deliverPending!==null) {
                $next=(new CourseCancellationNoticeOutbox())->nextPending($this->sif,$manifest,fn()=> $this->guard(),$this->qaDelivery);
                if ($next!==null) {
                    $current=array_replace($facts,$next['facts']);
                    $pending=CourseCancellationNoticeHandoff::pendingEnvelope($this->web,$manifest,$current,$next['seal'],
                        $next['intent']['key'],$this->intranet,$this->operator,fn()=> $this->guard());
                    if ($pending['intent']!==$next['intent']) throw new DomainException('CUR010 delivery identity differs');
                    // The configured private transport must claim/complete
                    // this one exact intent via the original outbox service.
                    // No default transport or SMTP invocation is registered.
                    ($this->deliverPending)($this->sif,$this->web,$manifest,$pending,fn()=> $this->guard());
                }
            }
        } elseif (in_array($kind,['OWNER_LOOKUP_CHILD','OWNER_PREPARE_PAY_FENCE','OWNER_RECOVER_PAY_FENCE',
            'OWNER_PREPARE_CANONICAL_HANDOFF','OWNER_RECOVER_HANDOFF','OWNER_RECONCILE_CHILD'],true)) {
            ($this->stepCanonicalChild)($manifest,$action,$facts);
        } else throw new DomainException('CUR010 unknown or unprovisioned owner step',409);
        $this->requireGuard();
    }
}
