<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseStateManager.php';
require_once __DIR__.'/CourseCancellationBatchPlan.php';
require_once __DIR__.'/CourseCancellationPreviewView.php';
require_once __DIR__.'/Cur010CommandDiagnostics.php';

use Prisma\Sif\Service\CourseCancellationOperationSummary;

/**
 * Private coordinator for CUR010. The canonical owner supplies the durable
 * operation and its current lease; this class does not create another journal,
 * accept an approval from HTTP, or write WEB/SIF itself.
 */
interface CourseCancellationBatchOwner
{
    /** Read-only original impact reader, scoped to the authorized command. */
    public function previewSource(array $command): array;

    /**
     * Atomically locate or persist the root and frozen roster under the
     * canonical edition lease; validate optional fingerprint before any
     * effect on a new operation. On recovery never rebuild the roster.
     * Hold the owner lease for the entire callback; exception = unknown result.
     */
    public function withOperation(array $command,string $requestId,string $fingerprint,Closure $run): array;

    /** Fresh canonical, durable evidence, including verification of lease. */
    public function facts(array $manifest): array;

    /**
     * Perform ONE owner operation under the same lease and exact identities.
     * RECOVER/LOOKUP actions are lookup only: never repeat an unknown effect.
     * Reconcile child through original UC006 and FAC044, not a local writer.
     * No mail retry unless the shared owner has proved absence of acceptance.
     * No return ACK is trusted: the coordinator re-reads durable evidence.
     */
    public function step(array $manifest,array $action): void;
}

/** Preserve the independently read census if a later child/receipt lookup
 * fails. It is not authority to execute a step and carries no personal data. */
final class CourseCancellationFactsReadFailure extends RuntimeException
{
    public function __construct(public readonly array $outside,Throwable $cause)
    {parent::__construct('CUR010_FACTS_READ_FAILED',409,$cause);}
}

final class CourseCancellationBatchExecutor implements IntranetCourseCancellationPort
{
    public function __construct(private CourseCancellationBatchOwner $owner,private ?Closure $canonicalChildStep=null) {}

    /** Concrete composition of the two existing child commands. The
     * deployment-owned coordinator still supplies the real edition lease,
     * durable root/facts, approvals and notice/edition owners. No public
     * registration or control activation. */
    public static function withCanonicalChildren(CourseCancellationBatchOwner $owner,Usuari $user,
        Closure $readChild,Closure $assertEditionFence,Closure $batchPaymentMethods,?Closure $batchCommandContext=null,?Closure $batchFac044=null):self
    {
        require_once __DIR__.'/IntranetCancellationCommand.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        // Session values can be Text or the persisted legacy string. Resolve
        // safely rather than throwing Error before the cancellation starts.
        $display=static function(mixed $value):string {
            if (is_object($value)&&method_exists($value,'get')) $value=$value->get();
            return is_string($value)?trim($value):'';
        };
        $name=trim($display($user->getNom()).' '.$display($user->getCognom()));
        if ($batchCommandContext!==null&&$name==='') $name=$actor;
        return new self($owner,static function(array $manifest,array $action,array $facts,?Closure $recordReview=null)use($user,$readChild,$actor,$roles,$name,$assertEditionFence,$batchPaymentMethods,$batchCommandContext,$batchFac044):bool {
            if (($manifest['actor']??null)!==$actor) throw new DomainException('CUR010 actor differs',403);
            $id=$action['enrollment_id']??null;
            return self::canonicalChildStep($manifest,$action,$facts,
                static fn(string $phase,?string $ticket):array=>IntranetCancellationCommand::runCourseCancellationChild(
                    $user,$id,$phase,$ticket,$readChild,$assertEditionFence,$batchPaymentMethods,$batchCommandContext),
                static function()use($actor,$roles,$name,$manifest,$id,$readChild,$assertEditionFence,$batchFac044,$batchCommandContext):array {
                    // Same exact SIF persisted child and current lease just
                    // before calling the canonical FAC044 inbox. Its native
                    // ACL/projection owner continues to enforce its own gate.
                    $binding=IntranetCancellationCommand::batchBinding($readChild($id,$actor),$id,$actor);
                    if ($assertEditionFence($binding,$id,$actor)!==true) throw new DomainException('CUR010 fence lost',409);
                    if ($batchCommandContext!==null&&$batchFac044===null) throw new DomainException('CUR010_CHILD_OWNER_UNAVAILABLE',409);
                    $result=$batchFac044!==null?$batchFac044($id,$actor,$name)
                        :PendingRefundInbox::reconcileCourseCancellationChild($actor,$roles,$name,
                            $manifest['event_uuid'],$manifest['edition_id'],$id);
                    if ($assertEditionFence($binding,$id,$actor)!==true) throw new DomainException('CUR010 fence lost',409);
                    return $result;
                },$recordReview);
        });
    }

    /** Dispatch a single canonical step. Only fresh owner facts may move
     * the coordinator forward; an HTTP 200 or COMPLETE result is not ACK. */
    public static function canonicalChildStep(array $manifest,array $action,array $facts,Closure $baixa,Closure $fac044,?Closure $recordReview=null):bool
    {
        $kind=$action['action']??null;
        if (!in_array($kind,['OWNER_PREPARE_CANONICAL_HANDOFF','OWNER_RECOVER_HANDOFF','OWNER_RECONCILE_CHILD'],true))
            return false;
        $plan=CourseCancellationBatchPlan::next($manifest,$facts);
        if ($plan['action']!=='CHILDREN_PENDING' || !in_array($action,$plan['pending'],true))
            throw new DomainException('CUR010 child action differs from verified plan',409);
        $id=$action['enrollment_id']??null;
        $row=is_int($id)?($facts['children'][$id]??null):null;
        if (!is_array($row) || ($row['pay']??null)!=='VERIFIED' || ($row['enrollment_id']??null)!==$id
            || ($row['child_key']??null)!==CourseCancellationPreview::childKey($manifest['operation_id'],$id))
            throw new DomainException('CUR010 child fence unavailable',409);
        if ($kind==='OWNER_PREPARE_CANONICAL_HANDOFF') {
            if (($row['handoff']??null)!=='NOT_STARTED') throw new DomainException('CUR010 handoff history differs',409);
            $baixa('prepare',null);
            return true;
        }
        if ($kind==='OWNER_RECOVER_HANDOFF') {
            $baixa('resume',null);
            return true;
        }
        if (($row['handoff']??null)!=='VERIFIED') throw new DomainException('CUR010 handoff unverified',409);
        if (($row['academic']??null)==='COMMITTED') {
            if (!in_array($row['reservation']??null,['RESERVED','FISCAL_ONLY','ENTITLEMENT_ONLY','NO_CASE_VERIFIED'],true)) $fac044();
            return true;
        }
        $status=$baixa('resume',null);
        $phase=$status['phase']??null;
        if ($phase==='REVIEW' && $recordReview!==null) {
            // A review is an observed refusal, not an uncertain transport or
            // a successful ACK. The independent children can still progress.
            $recordReview($id,$status['course_review_reason']??'CUR010_UC006_ECONOMIC_REVIEW');
        }
        if ($phase==='COMPLETE') return true; // re-read the canonical ACK
        if (!in_array($phase,['READY','APPROVED','APPLYING','ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW','FINALIZING'],true)
            || !is_string($status['ticket']??null) || !preg_match('/^[a-f0-9]{64}$/D',$status['ticket']))
            return true; // paid/fiscal REVIEW: independent approval required
        $baixa('confirm',$status['ticket']);
        return true;
    }

    public function preview(array $command): array
    {
        $plan=CourseCancellationPreview::build($this->owner->previewSource($command));
        self::assertEdition($command,$plan['edition']['key'],
            ['1'=>'ACTIU','P'=>'PENDENT'][$plan['edition']['state']]??'');
        return ['status'=>'PREVIEW_ONLY','execution_allowed'=>false,
            'fingerprint'=>$plan['fingerprint'],'html'=>renderCourseCancellationPreview($plan)];
    }

    private static function assertEdition(array $command,string $edition,string $from): void
    {
        $e=$command['edition'];
        if ($edition!==$e['any'].':'.$e['mes'].':'.$e['curs']
            || $from!==$command['from'] || $command['to']!=='ANUL·LAT')
            throw new DomainException('CUR010_OPERATION_SCOPE_REVIEW',409);
    }

    public function confirm(array $command,string $requestId,string $fingerprint): array
    {
        if (getenv('SIF_ENV')!=='development') throw new DomainException('CUR010_DEV_REQUIRED',503);
        IntranetCourseStateManager::requestId($requestId);
        if ($fingerprint!=='' && !preg_match('/^[a-f0-9]{64}$/D',$fingerprint))
            throw new DomainException('CUR010_FINGERPRINT_REVIEW',422);
        return $this->owner->withOperation($command,$requestId,$fingerprint,
            function(array $manifest) use($command,$requestId):array {
                self::assertEdition($command,$manifest['edition_id']??'',$manifest['previous_state']??'');
                if (($manifest['operation_id']??null)!==$requestId || ($manifest['actor']??null)!==$command['actor']
                    || ($manifest['reason']??null)!=='CURS ANUL·LAT' || ($manifest['target_state']??null)!=='ANUL·LAT')
                    throw new DomainException('CUR010_OPERATION_SCOPE_REVIEW',409);
                return $this->advance($manifest);
            });
    }

    private function advance(array $manifest): array
    {
        // The budget bounds synchronous requests; recovery uses the same root.
        $seen=[];$lastFacts=[];$reviews=[];
        for ($i=0;$i<128;$i++) {
            try {$facts=$this->owner->facts($manifest);$lastFacts=$facts;}
            catch (Throwable $e) {
                return self::uncertain($manifest,$lastFacts,$e,'OWNER_FACTS');
            }
            $plan=CourseCancellationBatchPlan::next($manifest,$facts);
            if ($plan['action']==='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE')
                return ['status'=>$plan['action'],'academic'=>'COMMITTED','communications'=>'ACKNOWLEDGED',
                    'economic'=>'SEPARATE_DECISIONS','request_id'=>$manifest['operation_id'],'http_status'=>200,
                    'summary'=>self::summary($manifest,$facts)];
            // Test delivery is a successful DEV transport outcome, never the
            // natural ACK that releases the root or permits reopening.
            if ($plan['action']==='OWNER_RECOVER_NOTICES' && self::allTestDelivered($facts))
                return array_replace(self::progress($manifest,$facts,'ACADEMIC_COMPLETED_TEST_NOTICES'),['http_status'=>200]);
            $candidates=$plan['action']==='CHILDREN_PENDING'?$plan['pending']:[$plan];
            $candidate=null;$key=null;$specialist=false;
            foreach ($candidates as $possible) {
                $action=$possible['action']??'REVIEW';
                if (in_array($action,['OWNER_LOOKUP_CHILD','OWNER_RECOVER_PAY_FENCE'],true)&&isset($facts['child_fact_diagnostics'][$possible['enrollment_id']])) continue;
                if ($action==='SPECIALIST_REVIEW_REQUIRED') {$specialist=true;continue;}
                if (!str_starts_with($action,'OWNER_'))
                    return self::progress($manifest,$facts,$action);
                // Independent children can progress even if a different
                // child has no new evidence. Never repeat an action locally.
                $k=$action.':'.($possible['enrollment_id']??'-');
                if ($action==='OWNER_ADVANCE_SPECIALIST') $k.=':'.($possible['phase']??'UNKNOWN');
                if ($this->canonicalChildStep!==null && $action==='OWNER_RECONCILE_CHILD')
                    $k.=(($facts['children'][$possible['enrollment_id']]['academic']??null)==='COMMITTED'?':FAC044':':UC006');
                if ($action==='OWNER_RECOVER_NOTICES') $k.=':'.hash('sha256',json_encode($facts['messages']??[],JSON_THROW_ON_ERROR));
                if (!isset($seen[$k])) {$candidate=$possible;$key=$k;break;}
            }
            if ($candidate===null) {
                $reply=self::progress($manifest,$facts,$specialist?'SPECIALIST_REVIEW_REQUIRED':'OWNER_ACK_PENDING',$candidates);
                return self::withPendingReviewDiagnostic($reply,$manifest,$candidates,($facts['child_fact_diagnostics']??[])+$reviews);
            }
            $seen[$key]=true;
            try {
                $recordReview=static function(int $id,string $reason)use(&$reviews,$manifest,$candidate):void {
                    if ($id!==($candidate['enrollment_id']??null) || $id<=0) return;
                    $error=new DomainException($reason,409);
                    $reason=Cur010CommandDiagnostics::classify($error);
                    $ref=Cur010CommandDiagnostics::log($error,$manifest['operation_id'],'UC006_FISCAL_REVIEW',409,$id,$candidate['action']);
                    $reviews[$id]=['reference'=>$ref,'stage'=>'UC006_FISCAL_REVIEW','reason'=>$reason,
                        'enrollment_id'=>$id,'action'=>$candidate['action']];
                };
                if ($this->canonicalChildStep===null || ($this->canonicalChildStep)($manifest,$candidate,$facts,$recordReview)!==true)
                    $this->owner->step($manifest,$candidate);
            } catch (Throwable $e) {
                // Transport/commit failure is not proof of no effect. Stop,
                // re-enter through the root lookup, do not continue to mail.
                $safe=in_array($e->getMessage(),['CUR010_ECONOMIC_API_UNAVAILABLE','CUR010_PAY_GATE','CUR010_PAY_ACL',
                    'CUR010_PAY_CONNECTION','CUR010_LEASE_LOST','CUR010_ADMISSION_LOST','CUR010_ROSTER_CHANGED',
                    'CUR010_SPECIALIST_LEASE_LOST','CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE','CUR010_CHILD_OWNER_UNAVAILABLE','CUR010_CHILD_BINDING_UNVERIFIED'],true)
                    ?$e->getMessage():'OWNER_EXCEPTION';
                error_log('CUR010 owner step failed action='.$candidate['action'].' reason='.$safe.' class='.get_class($e));
                return self::uncertain($manifest,$facts,$e,'OWNER_STEP',[$candidate]);
            }
        }
        try {return self::progress($manifest,$this->owner->facts($manifest),'OWNER_CONTINUATION_REQUIRED');}
        catch (Throwable $e) {
            return self::uncertain($manifest,$lastFacts,$e,'OWNER_CONTINUATION');
        }
    }
    /** The diagnostics only concern still-pending children, never completed
     * ones. No additional HTTP or journal mutations. */
    public static function withPendingReviewDiagnostic(array $reply,array $manifest,array $pending,array $reviews):array
    {
        if (($manifest['actor']??null)!=='meriem_developer') return $reply;
        $selected=[];
        foreach ($pending as $candidate) {
            $id=$candidate['enrollment_id']??null;
            if (is_int($id) && isset($reviews[$id])) $selected[$id]=$reviews[$id];
        }
        if ($selected!==[]) {
            $reply['developer_diagnostic']=reset($selected);
            if (count($selected)>1) $reply['developer_diagnostics']=array_values($selected);
        }
        return $reply;
    }

    /** Never expose exception messages/SQL or change the recovery policy.
     * Developer needs the correlated failure even if the last facts are empty. */
    private static function uncertain(array $m,array $facts,Throwable $error,string $stage,array $pending=[]):array
    {
        $outside=$error instanceof CourseCancellationFactsReadFailure?$error->outside:null;
        if ($error instanceof CourseCancellationFactsReadFailure) $error=$error->getPrevious();
        $action=$pending[0]['action']??null;$child=$pending[0]['enrollment_id']??null;
        $ref=Cur010CommandDiagnostics::log($error,$m['operation_id'],$stage,409,is_int($child)?$child:null,is_string($action)?$action:null);
        $reply=self::progress($m,$facts,'OWNER_RESULT_UNKNOWN',$pending);
        if ($outside!==null) {
            unset($reply['roster_extra_count'],$reply['roster_extra_ids']);
            if ($outside!==[]) {
                $reply['roster_extra_count']=count($outside);
                if (($m['actor']??null)==='meriem_developer') $reply['roster_extra_ids']=$outside;
            }
        }
        if (($m['actor']??null)==='meriem_developer') {
            $diagnostic=['reference'=>$ref,'stage'=>$stage,'reason'=>Cur010CommandDiagnostics::classify($error)];
            $source=Cur010CommandDiagnostics::source($error);
            if ($source!==null) $diagnostic['source']=$source;
            if (is_int($child)&&$child>0) $diagnostic['enrollment_id']=$child;
            if ($error instanceof Cur010Uc006PayFailure||$error instanceof Cur010RootPayFailure) {
                $diagnostic['pay_action']=$error->payAction;$diagnostic['pay_http']=$error->payHttp;
            }
            if (is_string($action)&&preg_match('/^[A-Z_]{1,64}$/D',$action)) $diagnostic['action']=$action;
            $reply['developer_diagnostic']=$diagnostic;
        }
        return $reply;
    }

    public static function allTestDelivered(array $facts):bool
    {
        $messages=$facts['messages']??null;
        return ($facts['edition_commit']??null)==='COMMITTED' && ($facts['notifications']??null)==='STAGED'
            && is_array($messages) && $messages!==[] && array_unique(array_values($messages))===['QA'];
    }

    private static function summary(array $m,array $facts):?array
    {
        if (is_array($facts['summary']??null)) return $facts['summary'];
        return class_exists(CourseCancellationOperationSummary::class)?CourseCancellationOperationSummary::fromFacts($m,$facts):null;
    }

    private static function progress(array $m,array $facts,string $status,array $pending=[]):array
    {
        $completed=0;
        foreach ($facts['children']??[] as $child)
            if (($child['academic']??null)==='COMMITTED'
                && in_array($child['reservation']??null,['RESERVED','FISCAL_ONLY','ENTITLEMENT_ONLY','NO_CASE_VERIFIED'],true)) $completed++;
        $notices=['accepted'=>0,'qa'=>0,'pending'=>0,'review'=>0];
        foreach ($facts['messages']??[] as $message) {
            $key=match($message){'ACCEPTED'=>'accepted','QA'=>'qa','PENDING'=>'pending',default=>'review'};
            $notices[$key]++;
        }
        $reply=['status'=>$status,'http_status'=>409,'execution_allowed'=>false,
            'request_id'=>$m['operation_id'],'academic'=>$facts['edition_commit']??'UNKNOWN',
            'economic'=>'SEPARATE_DECISIONS','communications'=>$facts['notifications']??'UNKNOWN',
            'summary'=>$facts===[]?null:self::summary($m,$facts),
            'notice_counts'=>$facts===[]?null:$notices,'children_total'=>count($m['children']),'children_verified'=>$facts===[]?null:$completed,'pending'=>$pending];
        $reviews=$facts['child_fact_diagnostics']??[];
        if ($reviews!==[]) {
            $reply['child_fact_review_count']=count($reviews);
            if (($m['actor']??null)==='meriem_developer') {
                $reply['developer_diagnostic']=reset($reviews);
                if (count($reviews)>1) $reply['developer_diagnostics']=array_values($reviews);
            }
        }
        $outside=$facts['roster_extra_pending']??[];
        if ($outside!==[]) {
            $reply['roster_extra_count']=count($outside);
            if (($m['actor']??null)==='meriem_developer') $reply['roster_extra_ids']=$outside;
        }
        return $reply;
    }

}
