<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseStateManager.php';
require_once __DIR__.'/CourseCancellationBatchPlan.php';
require_once __DIR__.'/CourseCancellationPreviewView.php';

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

final class CourseCancellationBatchExecutor implements IntranetCourseCancellationPort
{
    public function __construct(private CourseCancellationBatchOwner $owner) {}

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
        $seen=[];
        for ($i=0;$i<128;$i++) {
            $facts=$this->owner->facts($manifest);
            $plan=CourseCancellationBatchPlan::next($manifest,$facts);
            if ($plan['action']==='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE')
                return ['status'=>$plan['action'],'academic'=>'COMMITTED','communications'=>'ACKNOWLEDGED',
                    'economic'=>'SEPARATE_DECISIONS','request_id'=>$manifest['operation_id'],'http_status'=>200];
            $candidate=$plan['action']==='CHILDREN_PENDING'?($plan['pending'][0]??[]):$plan;
            $action=$candidate['action']??'REVIEW';
            if (!str_starts_with($action,'OWNER_'))
                return ['status'=>$action,'http_status'=>409,'execution_allowed'=>false];
            // Never execute the same action for the same child twice in one
            // invocation, even if an owner returns inconsistent evidence.
            $key=$action.':'.($candidate['enrollment_id']??'-');
            if (isset($seen[$key]))
                return ['status'=>'OWNER_ACK_PENDING','http_status'=>409,'pending'=>$candidate];
            $seen[$key]=true;
            try {
                $this->owner->step($manifest,$candidate);
            } catch (Throwable $e) {
                // Transport/commit failure is not proof of no effect. Stop,
                // re-enter through the root lookup, do not continue to mail.
                return ['status'=>'OWNER_RESULT_UNKNOWN','http_status'=>409,'pending'=>$candidate];
            }
        }
        return ['status'=>'OWNER_CONTINUATION_REQUIRED','http_status'=>409];
    }
}
