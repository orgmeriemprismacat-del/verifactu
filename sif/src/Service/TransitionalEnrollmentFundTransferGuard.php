<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/**
 * Candidate internal adapter for #1986. No route, no fiscal operation.
 * Caller owns the SIF transaction, CURS/WEB locks, independent commercial
 * evidence and fiscal decision. FAC044 is the sole pending-reservation owner.
 * Pass the exact verified plan to the existing writer and recheck persisted links.
 */
final class TransitionalEnrollmentFundTransferGuard
{
    public function __construct(
        private EnrollmentFundTransferService $writer,
        private TransitionalEnrollmentFundSnapshot $snapshot
    ) {}

    public function transferInTransaction(PDO $db, array $input, array $parts, callable $commercialEvidence,
        ?array $courseChangeContext = null): array
    {
        if (!$db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !class_exists(PendingRefundCases::class)) {
            throw new \LogicException('Transitional transfer dependencies unavailable');
        }
        // Current payload builder does not carry invoice scopes. Do not silently
        // discard them; scoped fiscal transfers need the verified shared contract.
        if (array_key_exists('source_invoice', $input) || array_key_exists('destination_invoice', $input)) {
            throw new \DomainException('REVIEW: invoice scoped transfer not supported here');
        }
        $payload = (new EnrollmentFundTransferPayloadBuilder())->build($input);
        if (str_starts_with(strtoupper($payload['idempotency_key']),'FAC044|TRANSFER|')) throw new \DomainException('REVIEW: reserved transfer requires FAC044 owner');
        if (str_starts_with(strtoupper($payload['idempotency_key']),'UC006|MULTISCOPE|'))
            throw new \DomainException('REVIEW: multi-invoice writer not authorized');
        $expected = self::normalizeParts($parts);
        if (self::total($expected) !== self::cents($payload['amount'])) {
            throw new \DomainException('REVIEW: transfer differs from approved lot plan');
        }
        $origin = $payload['id_insc_origin'];
        $destination = $payload['id_insc_destination'];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db, [$origin, $destination]);
        $repo = new EnrollmentFundMovementRepository(new UuidGenerator());
        // Match the batch path: lock the shared anchor before the child namespace.
        $existing = $repo->findByIdempotencyKey($db, $payload['idempotency_key'], true);
        if ($this->existingBatchKeys($db,self::batchPrefix($payload['idempotency_key']))!==[]) {
            throw new \DomainException('REVIEW: operation key already used by batch');
        }

        if ($existing !== null) {
            if (str_starts_with((string)($existing['CORRELATION_ID']??''),'UC006|BATCH|')) {
                throw new \DomainException('REVIEW: operation key already used by batch');
            }
            $this->assertReplayAuthorization($db,$existing,$payload,$expected,null,$courseChangeContext);
            self::assertPersistedTransferPayload($existing, $payload);
            // Validate the persisted lot plan before any legacy replay can try to
            // reconstruct provenance. An already committed result is not a new debit.
            $this->assertPersistedPlan($db, (string)$existing['UUID_MOVEMENT'], $expected);
        } else {
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$origin,$destination]);
            (new PendingRefundCases($db))->assertAvailableDebit($origin, $expected,
                function (PDO $lockedDb, int $id) use ($commercialEvidence,$destination,$expected,$payload,$courseChangeContext): array {
                    $view = $this->snapshot->read($lockedDb, $id, $commercialEvidence, $destination,
                        $courseChangeContext===null?'CONSENT_BOUND':'COURSE_CHANGE');
                    self::assertCourseChangeBinding($view, $payload, $courseChangeContext);
                    self::assertSingleRootPlan($expected, $view['receipt_roots_by_lot'] ?? []);
                    return $view;
                }
            );
        }

        // If the existing writer cannot persist the exact approved plan, undo its
        // candidate write even if the outer caller catches our exception.
        // Savepoint is local to this operation, not a second transaction.
        $savepoint = 'fund1986_'.bin2hex(random_bytes(8));
        self::sql($db, 'SAVEPOINT '.$savepoint);
        try {
            $result = $this->writer->transferInTransaction($db, $input, $expected);
            $persisted=$repo->findByIdempotencyKey($db,$payload['idempotency_key'],true);
            if ($persisted===null || str_starts_with((string)($persisted['CORRELATION_ID']??''),'UC006|BATCH|')) {
                throw new \DomainException('REVIEW: single transfer identity collides with batch');
            }
            self::assertSingleTransferIdentity($persisted, $result, $existing !== null);
            self::assertPersistedTransferPayload($persisted, $payload);
            $this->assertPersistedPlan($db, (string)$result['uuid_movement'], $expected);
            if (($result['idempotency_reused'] ?? null) === true) {
                // Replay is a read of an existing result, not a chance to backfill
                // other legacy provenance rows during this transition.
                self::sql($db, 'ROLLBACK TO SAVEPOINT '.$savepoint);
            }
            self::sql($db, 'RELEASE SAVEPOINT '.$savepoint);
            return $result;
        } catch (\Throwable $e) {
            self::abortSavepoint($db, $savepoint, $e);
        }
    }

    /** The expected context is supplied only by the private operation owner. */
    public static function assertCourseChangeBinding(array $view, array $payload, ?array $context): void
    {
        if (array_key_exists('ownership_review_only', $view))
            throw new \DomainException('REVIEW: read-only ownership evidence cannot authorize transfer');
        if ($context === null && !array_key_exists('course_change_authorization', $view)) return;
        $a = $view['course_change_authorization'] ?? null;
        if ($context === null || !is_array($a) || ($a['operation'] ?? null) !== 'COURSE_CHANGE'
            || ($a['source_enrollment_id'] ?? null) !== ($payload['id_insc_origin'] ?? null)
            || ($a['destination_enrollment_id'] ?? null) !== ($payload['id_insc_destination'] ?? null)
            || ($a['uuid_operation'] ?? null) !== ($payload['uuid_operation'] ?? null)) {
            throw new \DomainException('REVIEW: course change authorization does not bind transfer');
        }
        foreach (['uuid_event','uuid_operation','authorization_ref','source_enrollment_id',
            'destination_enrollment_id','source_idpag','destination_idpag'] as $field) {
            if (!isset($context[$field], $a[$field]) || $context[$field] !== $a[$field])
                throw new \DomainException('REVIEW: course change authorization context differs');
        }
    }

    /**
     * Replay must bind to the original durable UC071 approval, independently
     * of the current remaining lots or current WEB payment. The anchor key
     * is shared with the event: omitting the context cannot bypass this check.
     * The owner still verifies academic state and PAY; no new debit is authorized.
     */
    private function assertReplayAuthorization(PDO $db,array $movement,array $payload,array $parts,
        ?array $rootsByLot,?array $context):void
    {
        $events=new \Prisma\Sif\Repository\CourseChangeRepository(new UuidGenerator());
        $row=$events->findByIdempotencyKey($db,$payload['idempotency_key'],true);
        $approval=self::assertReplayApproval($row,$movement,$payload,$parts,$rootsByLot,$context);
        if ($approval===null) return;
        // Recheck the locked event and its immutable phase history. Never call
        // the availability reader on an already consumed receipt.
        TransitionalCourseChangeEventBinding::assertLocked($db,$approval,$approval['event'],$approval['actor'],
            $payload['id_insc_origin'],$payload['id_insc_destination'],
            $context['academic_handoff']??false,$context['academic_ack']??false);
    }

    /** Pure comparison used by both replay paths; no PDO or availability. */
    public static function assertReplayApproval(?array $row,array $movement,array $payload,array $parts,
        ?array $rootsByLot,?array $context):?array
    {
        $courseEvent=$row!==null && (($row['ECONOMIC_ACTION']??null)==='TRANSITIONAL_FUNDS'
            || ($row['REASON']??null)==='TRANSITIONAL_2007'
            || str_starts_with((string)($row['CORRELATION_ID']??''),'UC071|TRANSITIONAL|'));
        if (!$courseEvent && $context===null) return null;
        if (!$courseEvent || $context===null || !is_array($context['original_approval']??null))
            throw new \DomainException('REVIEW: original course change authorization required on replay');
        $approval=$context['original_approval'];
        $origin=$payload['id_insc_origin'];$destination=$payload['id_insc_destination'];
        $event=$approval['event']??null;$actor=$approval['actor']??null;
        $academic=$context['academic_handoff']??false;$ack=$context['academic_ack']??false;
        if (!is_string($event)||!is_string($actor)||!is_bool($academic)||!is_bool($ack)||($ack&&!$academic))
            throw new \DomainException('REVIEW: invalid original course change replay context');
        $plan=TransitionalCourseChangeFunds::approvedPartition($approval,$event,$actor,$origin,$destination);
        $expected=(new EnrollmentFundTransferPayloadBuilder())->build($plan['input']);
        if ($event===$expected['uuid_operation'])
            throw new \DomainException('REVIEW: event and monetary operation must remain distinct');
        foreach (['idempotency_key','id_insc_origin','id_insc_destination','uuid_operation','amount'] as $field) {
            if (($payload[$field]??null)!==$expected[$field])
                throw new \DomainException('REVIEW: replay differs from original approved transfer');
        }
        if (($movement['IDEMPOTENCY_KEY']??null)!==$expected['idempotency_key']
            ||($movement['UUID_OPERATION']??null)!==$expected['uuid_operation']
            ||($movement['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'
            ||(string)($movement['ID_INSC_ORIGEN']??'')!==(string)$origin
            ||(string)($movement['ID_INSC_DESTI']??'')!==(string)$destination)
            throw new \DomainException('REVIEW: committed movement differs from original authorization');
        $originalContext=['operation'=>'COURSE_CHANGE','uuid_event'=>$event,
            'uuid_operation'=>$expected['uuid_operation'],
            'authorization_ref'=>'uc071:'.TransitionalCourseChangeEventBinding::digest($approval),
            'source_enrollment_id'=>$origin,'destination_enrollment_id'=>$destination,
            'source_idpag'=>$plan['baseline'][$origin]['idpag'],
            'destination_idpag'=>$plan['baseline'][$destination]['idpag']];
        self::assertCourseChangeBinding(['course_change_authorization'=>$originalContext],$payload,$context);
        TransitionalCourseChangeEventBinding::assertRow($row,$approval,$event,$actor,$origin,$destination,$academic,$ack);
        self::assertSamePlan($plan['parts'],$parts);
        if ($rootsByLot===null) {
            self::assertSingleRootPlan($parts,$plan['roots']);
        } else {
            $originalRoots=$plan['roots'];ksort($originalRoots,SORT_STRING);ksort($rootsByLot,SORT_STRING);
            if ($rootsByLot!==$originalRoots) throw new \DomainException('REVIEW: original receipt roots differ');
        }
        return $approval;
    }

    /**
     * Atomic operation over multiple verified receipt roots. Caller holds the
     * established CURS/WEB locks and an owning SIF transaction; projection and
     * fiscal decision are the caller's responsibility. The whole plan must be
     * validated before writing any child (WEB still shows the pre-commit total).
     */
    public function transferBatchInTransaction(PDO $db, array $input, array $parts,
        array $rootsByLot, callable $commercialEvidence, ?array $courseChangeContext = null): array
    {
        return $this->transferBatchInternal($db,$input,$parts,$rootsByLot,$commercialEvidence,$courseChangeContext,null);
    }

    private function transferBatchInternal(PDO $db,array $input,array $parts,array $rootsByLot,
        callable $commercialEvidence,?array $courseChangeContext,?array $ownContext):array
    {
        if (!$db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !class_exists(PendingRefundCases::class)) {
            throw new \LogicException('Transitional batch dependencies unavailable');
        }
        if (array_key_exists('source_invoice',$input) || array_key_exists('destination_invoice',$input)) {
            throw new \DomainException('REVIEW: invoice scoped batch not supported');
        }
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        if (str_starts_with(strtoupper($payload['idempotency_key']),'FAC044|TRANSFER|')!==($ownContext!==null)
            ||($ownContext!==null&&$courseChangeContext!==null))
            throw new \DomainException('REVIEW: reserved transfer requires the FAC044 owner');
        if (str_starts_with(strtoupper($payload['idempotency_key']),'UC006|MULTISCOPE|'))
            throw new \DomainException('REVIEW: multi-invoice writer not authorized');
        $expected=self::normalizeParts($parts);
        if (self::total($expected)!==self::cents($payload['amount'])) {
            throw new \DomainException('REVIEW: batch total differs from approved plan');
        }
        $children=self::batchChildren($payload,$expected,$rootsByLot);
        $prefix=self::batchPrefix($payload['idempotency_key']);
        $origin=$payload['id_insc_origin'];
        $destination=$payload['id_insc_destination'];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$origin,$destination]);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        // First child uses the original key, so competing manifests and the
        // single-transfer path contend on the existing unique DB identity.
        $anchor=$repo->findByIdempotencyKey($db,$payload['idempotency_key'],true);
        $prior=$this->existingBatchKeys($db,$prefix);
        $keys=array_map('strval',array_keys($children));
        $expectedManifest=$children[$payload['idempotency_key']]['input']['correlation_id'];
        if ($anchor!==null) {
            if (($anchor['CORRELATION_ID']??null)!==$expectedManifest) {
                throw new \DomainException('REVIEW: operation key belongs to a different manifest or single transfer');
            }
            $prior[]=$payload['idempotency_key'];
        }
        sort($prior,SORT_STRING);
        sort($keys,SORT_STRING);
        $replay=$anchor!==null;
        if (($replay && $prior!==$keys) || (!$replay && $prior!==[])) {
            throw new \DomainException('REVIEW: partial or changed batch identity');
        }
        if ($replay) {
            if ($ownContext!==null) throw new \DomainException('REVIEW: use the original FAC044 transfer event');
            $this->assertReplayAuthorization($db,$anchor,$payload,$expected,$rootsByLot,$courseChangeContext);
        }
        $reservationBefore=null;
        if (!$replay) {
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$origin,$destination]);
            $queue=new PendingRefundCases($db);
            $read=function(PDO $lockedDb,int $id) use ($commercialEvidence,$destination,$expected,$rootsByLot,$payload,$courseChangeContext):array {
                    $view=$this->snapshot->read($lockedDb,$id,$commercialEvidence,$destination,
                        $courseChangeContext===null?'CONSENT_BOUND':'COURSE_CHANGE');
                    self::assertCourseChangeBinding($view, $payload, $courseChangeContext);
                    foreach ($expected as $lot=>$amount) {
                        if (($view['receipt_roots_by_lot'][$lot]??null)!==($rootsByLot[$lot]??null)) {
                            throw new \DomainException('REVIEW: receipt root changed');
                        }
                    }
                    return $view;
                };
            if ($ownContext===null) $queue->assertAvailableDebit($origin,$expected,$read);
            else {
                if ($queue->lockedOwnTransferReservation($ownContext['case_id'],$ownContext['version'],
                    $ownContext['actor_id'],$origin)!==$ownContext)
                    throw new \DomainException('REVIEW: changed FAC044 reservation');
                $held=$queue->reservations($origin);$source=$read($db,$origin);
                $availability=PendingRefundCases::availabilityForLots($source,$held);
                if ($availability['status']!=='CALCULATED') throw new \DomainException('REVIEW: unreconciled reserved money');
                TransitionalMassCancellationFundPlan::reservationPartition($source['eligible_lots'],$held,
                    $ownContext['own'],$expected,'TRANSFER',false);
                $reservationBefore=['gross'=>$source['eligible_lots'],'held'=>$held];
            }
        }

        $savepoint='fund1986_batch_'.bin2hex(random_bytes(8));
        self::sql($db,'SAVEPOINT '.$savepoint);
        try {
            $results=[];
            foreach ($children as $key=>$child) {
                $key=(string)$key;
                if ($replay) {
                    $row=$repo->findByIdempotencyKey($db,$key,true);
                    if ($row===null || ($row['CORRELATION_ID']??null)!==$expectedManifest) {
                        throw new \DomainException('REVIEW: missing or changed batch child');
                    }
                    self::assertPersistedTransferPayload($row,(new EnrollmentFundTransferPayloadBuilder())->build($child['input']));
                    $this->assertPersistedPlan($db,(string)$row['UUID_MOVEMENT'],$child['parts']);
                }
                $result=$this->writer->transferInTransaction($db,$child['input'],$child['parts']);
                if (($result['idempotency_reused']??null)!==$replay) {
                    throw new \DomainException('REVIEW: inconsistent batch replay');
                }
                $persisted=$repo->findByIdempotencyKey($db,$key,true);
                if ($persisted===null || ($persisted['CORRELATION_ID']??null)!==$expectedManifest
                    || ($persisted['UUID_MOVEMENT']??null)!==$result['uuid_movement']) {
                    throw new \DomainException('REVIEW: batch child postcondition failed');
                }
                self::assertPersistedTransferPayload($persisted,(new EnrollmentFundTransferPayloadBuilder())->build($child['input']));
                $this->assertPersistedPlan($db,(string)$result['uuid_movement'],$child['parts']);
                $results[]=$result+['receipt_root'=>$child['root']];
            }
            $complete=$this->existingBatchKeys($db,$prefix);
            $complete[]=$payload['idempotency_key'];
            sort($complete,SORT_STRING);
            if ($complete!==$keys) throw new \DomainException('REVIEW: batch key set differs');
            if ($replay) self::sql($db,'ROLLBACK TO SAVEPOINT '.$savepoint);
            self::sql($db,'RELEASE SAVEPOINT '.$savepoint);
            return ['movements'=>$results,'amount'=>$payload['amount'],
                'idempotency_reused'=>$replay,'correlation_id'=>$payload['correlation_id']]+($reservationBefore!==null?['reservation_before'=>$reservationBefore]:[]);
        } catch (\Throwable $e) {
            self::abortSavepoint($db, $savepoint, $e);
        }
    }

    /** Private owner entry for an ordinary, consent-bound reserved transfer.
     * No HTTP input selects the authorization or all-channel fence provider.
     * A separate fiscal authority must explicitly approve the unscoped effect.
     * The same SIF savepoint encloses exact movements, PREPARE and FAC044 CAS. */
    public function transferReservedBatchAndPrepareProjectionInTransaction(PDO $db,PDO $web,
        array $input,array $parts,array $rootsByLot,TransitionalEnrollmentCommercialEvidence $commercialEvidence,
        string $caseId,int $version,string $actor,string $actorName,string $approvalRef,array $audit,
        \Closure $readAuthorization,\Closure $allChannelFence,\Closure $assertFenceHeld):array
    {
        if (getenv('SIF_TRANSITIONAL_RESERVED_TRANSFER_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1')
            throw new \LogicException('Reserved transfer disabled');
        CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
        $commercialEvidence->assertBoundWeb($web);
        if (!TransitionalReservedTransferDecision::uuid($caseId)||$version<1||$version>=4294967295
            ||trim($actor)===''||trim($actorName)===''||trim($approvalRef)===''||strlen($approvalRef)>160
            ||($audit['actor_id']??null)!==$actor
            ||array_key_exists('source_invoice',$input)||array_key_exists('destination_invoice',$input))
            throw new \DomainException('REVIEW: invalid reserved transfer approval');
        // Case and version determine the one durable command. No client key
        // may alias a generic transfer, or a retry with a different case.
        $key='FAC044|TRANSFER|'.$caseId.'|'.$version;
        if (isset($input['idempotency_key'])&&$input['idempotency_key']!==$key)
            throw new \DomainException('REVIEW: wrong reserved transfer key');
        $input['idempotency_key']=$key;
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        $parts=self::normalizeParts($parts);ksort($rootsByLot,SORT_STRING);
        $children=self::batchChildren($payload,$parts,$rootsByLot);
        $origin=$payload['id_insc_origin'];$destination=$payload['id_insc_destination'];
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        $command=['case_id'=>$caseId,'version'=>$version,'actor_id'=>$actor,'approval_ref'=>$approvalRef,
            'payload'=>$payload,'parts'=>$parts,'roots'=>$rootsByLot];
        $commandHash=hash('sha256',json_encode($command,JSON_THROW_ON_ERROR));
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $queue=new PendingRefundCases($db);$projection=new TransitionalEnrollmentPaymentProjection();
        $old=$queue->ownTransferReplay($caseId,$version,$actor,$commandHash);
        if ($old!==null) {
            // Replay verifies the original children under FLOW, never invokes
            // receipt/protection callbacks or reconstructs current availability.
            $event=$old['event'];$moves=[];$repo=new EnrollmentFundMovementRepository(new UuidGenerator());
            $keys=$this->existingBatchKeys($db,self::batchPrefix($key));$keys[]=$key;sort($keys,SORT_STRING);
            $expectedKeys=array_keys($children);sort($expectedKeys,SORT_STRING);
            if ($keys!==$expectedKeys) throw new \DomainException('REVIEW: changed reserved transfer child set');
            foreach ($children as $childKey=>$child) {
                $row=$repo->findByIdempotencyKey($db,(string)$childKey,true);
                if ($row===null||($row['CORRELATION_ID']??null)!==$child['input']['correlation_id']
                    ||(int)$row['ID_INSC_ORIGEN']!==$origin||(int)$row['ID_INSC_DESTI']!==$destination
                    ||self::cents($row['IMPORT'])!==self::cents($child['input']['amount'])
                    ||($row['CURRENCY']??null)!=='EUR'||(int)($row['ORDRE']??0)!==$child['input']['order']
                    ||($row['UUID_OPERATION']??null)!==$child['input']['uuid_operation']
                    ||($row['NOTES']??null)!==$child['input']['notes'])
                    throw new \DomainException('REVIEW: changed reserved transfer movement');
                $this->assertPersistedPlan($db,(string)$row['UUID_MOVEMENT'],$child['parts']);
                $moves[]=$row['UUID_MOVEMENT'];
            }
            sort($moves,SORT_STRING);
            if ($moves!==$event['projection']['movements']||$event['selected']!==$parts
                ||$event['origin']!==$origin||$event['destination']!==$destination||$event['approval_ref']!==$approvalRef)
                throw new \DomainException('REVIEW: original reservation disposition changed');
            return ['status'=>$old['acknowledged']?'ACKNOWLEDGED':'PROJECTION_PENDING','idempotency_reused'=>true,
                'case_id'=>$caseId,'event_version'=>$version+1,'projection'=>$event['projection'],
                'remaining_by_lot'=>$event['remaining']];
        }
        $savepoint='fund1986_reserved_'.bin2hex(random_bytes(8));self::sql($db,'SAVEPOINT '.$savepoint);
        try {
            $projection->assertNoPending($db,$ids);
            $scope=$queue->lockedOwnTransferReservation($caseId,$version,$actor,$origin);
            $baseline=$projection->capturePreEffectBaseline($db,$web,$ids);
            $authorizationScope=$command+['baseline'=>$baseline,'own_reservation'=>$scope['own']];
            $authorizationHash=hash('sha256',json_encode($authorizationScope,JSON_THROW_ON_ERROR));
            // These are mandatory independent readers; not labels accepted from
            // the UI. Consent remains in the typed commercial evidence below.
            $proof=$readAuthorization($db,$web,$authorizationScope);
            if (!is_array($proof)||($proof['approved']??null)!==true||($proof['scope_sha256']??null)!==$authorizationHash
                ||($proof['approval_ref']??null)!==$approvalRef||($proof['fiscal_resolved']??null)!==true
                ||($proof['requires_invoice_scope']??null)!==false||$allChannelFence($db,$web,$authorizationScope)!==true)
                throw new \DomainException('REVIEW: missing reserved transfer fiscal/operative authority');
            if ($assertFenceHeld($db,$web,$authorizationScope)!==true)
                throw new \DomainException('REVIEW: reserved transfer fence not held');
            CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
            if ($queue->lockedOwnTransferReservation($caseId,$version,$actor,$origin)!==$scope
                ||$projection->capturePreEffectBaseline($db,$web,$ids)!==$baseline)
                throw new \DomainException('REVIEW: reserved transfer baseline changed');
            $result=$this->transferBatchInternal($db,$input,$parts,$rootsByLot,$commercialEvidence,null,$scope);
            $plan=$projection->prepareTransfer($db,array_column($result['movements'],'uuid_movement'),$baseline,$audit,false);
            $event=TransitionalReservedTransferDecision::allocation($caseId,$version,$actor,$commandHash,$approvalRef,
                $origin,$destination,$scope['own'],$parts,$plan,$authorizationHash);
            $queue->consumeOwnTransferReservation($scope,$event,$result['reservation_before']['gross'],
                $result['reservation_before']['held'],$actorName);
            if ($assertFenceHeld($db,$web,$authorizationScope)!==true)
                throw new \DomainException('REVIEW: continuous reserved transfer fence lost');
            CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
            self::sql($db,'RELEASE SAVEPOINT '.$savepoint);
            unset($result['reservation_before']);
            return $result+['status'=>'PROJECTION_PENDING','case_id'=>$caseId,'event_version'=>$version+1,
                'projection'=>$plan,'remaining_by_lot'=>$event['remaining']];
        } catch (\Throwable $e) { self::abortSavepoint($db,$savepoint,$e); }
    }

    /** Candidate only: the monetary write and projection intent share the
     * owning transaction and an outer savepoint. No consumer is wired.
     * The baseline is captured by the trusted producer before mutation. */
    public function transferBatchAndPrepareProjectionInTransaction(PDO $db,array $input,array $parts,
        array $rootsByLot,callable $commercialEvidence,array $baseline,array $audit,?PDO $lockedWeb=null, ?array $courseChangeContext=null):array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning SIF transaction required');
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        $ids=[$payload['id_insc_origin'],$payload['id_insc_destination']];
        sort($ids,SORT_NUMERIC);
        $provided=array_keys($baseline);sort($provided,SORT_NUMERIC);
        if ($provided!==$ids) throw new \DomainException('REVIEW: baseline scope differs');
        if ($courseChangeContext !== null) {
            foreach (['source'=>'id_insc_origin','destination'=>'id_insc_destination'] as $side=>$field) {
                $id=$payload[$field];
                if (($courseChangeContext[$side.'_enrollment_id']??null)!==$id
                    || !is_int($courseChangeContext[$side.'_idpag']??null)
                    || $courseChangeContext[$side.'_idpag']<=0
                    || ($baseline[$id]['idpag']??null)!==$courseChangeContext[$side.'_idpag']) {
                    throw new \DomainException('REVIEW: course change baseline scope differs');
                }
            }
        }
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $projection=new TransitionalEnrollmentPaymentProjection();
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        if ($repo->findByIdempotencyKey($db,$payload['idempotency_key'],true)===null) {
            if ($lockedWeb!==null) {
                // Optional stronger handoff: independently reread both WEB rows
                // in the caller's owning transaction before any SIF mutation.
                $captured=$projection->capturePreEffectBaseline($db,$lockedWeb,$ids);
                foreach ($captured as $id=>$row) {
                    if (($baseline[$id]['idpag']??null)!==$row['idpag']
                        ||($baseline[$id]['before_cents']??null)!==$row['before_cents'])
                        throw new \DomainException('REVIEW: supplied baseline differs from locked WEB');
                }
                $baseline=$captured;
            } else {
                $projection->assertNoPending($db,$ids);
                $projection->assertBaselineLedger($db,$baseline);
            }
        }
        $savepoint='fund1986_project_'.bin2hex(random_bytes(8));
        self::sql($db,'SAVEPOINT '.$savepoint);
        try {
            $result=$this->transferBatchInTransaction($db,$input,$parts,$rootsByLot,$commercialEvidence,$courseChangeContext);
            $p=$projection->prepareTransfer($db,array_column($result['movements'],'uuid_movement'),
                $baseline,$audit,$result['idempotency_reused']);
            self::sql($db,'RELEASE SAVEPOINT '.$savepoint);
            return $result+['projection'=>$p];
        } catch (\Throwable $e) {
            self::abortSavepoint($db, $savepoint, $e);
        }
    }

    /** Read-only candidate recovery for a scoped batch. The caller supplies
     * the original durable proposal and normalized payload (not browser data).
     * Locks FLOW before movements. No writer, repair, commit or WEB projection.
     * Successful verification remains REVIEW, not authorization or ACK.
     */
    public function verifyScopedBatchInTransaction(PDO $db,array $proposal,array $payload):array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning SIF transaction required for scoped verification');
        $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,$payload);
        $children=$contract['children'];
        $key=$payload['idempotency_key'];
        $prefix=self::batchPrefix($key);
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$payload['id_insc_origin'],$payload['id_insc_destination']]);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        // Lock anchor first, including absent anchor. Do not select only the
        // expected keys: a stray child under the namespace is a conflict.
        $anchor=$repo->findByIdempotencyKey($db,$key,true);
        $actual=$this->existingBatchKeys($db,$prefix);
        if ($anchor===null) throw new \DomainException('REVIEW: missing scoped batch anchor');
        $actual[]=$anchor['IDEMPOTENCY_KEY'];
        $expected=array_map('strval',array_keys($children));
        sort($actual,SORT_STRING);sort($expected,SORT_STRING);
        if ($actual!==$expected) throw new \DomainException('REVIEW: incomplete or extra scoped batch keys');
        $records=[];
        foreach ($children as $childKey=>$child) {
            $row=$childKey===$key?$anchor:$repo->findByIdempotencyKey($db,(string)$childKey,true);
            if ($row===null||($row['IDEMPOTENCY_KEY']??null)!==$childKey)
                throw new \DomainException('REVIEW: missing scoped batch child');
            $uuid=$row['UUID_MOVEMENT'];
            if (!is_string($uuid)||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$uuid)!==1)
                throw new \DomainException('REVIEW: invalid scoped movement identity');
            $q=$db->prepare("SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE");
            if (!$q||!$q->execute([$uuid])) throw new \RuntimeException('Scoped reversal check unavailable');
            $reversed=$q->fetchColumn()!==false;
            // Do not JOIN away orphan provenance or collapse duplicate edges.
            $q=$db->prepare("SELECT UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,IMPORT
                FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=?
                AND RELATION_TYPE='CONSUMES' ORDER BY ID LIMIT 257 FOR UPDATE");
            if (!$q||!$q->execute([$uuid])) throw new \RuntimeException('Scoped provenance unavailable');
            $records[]=['movement'=>$row,'consumes'=>$q->fetchAll(PDO::FETCH_ASSOC),'reversed'=>$reversed];
        }
        $result=TransitionalEnrollmentInvoiceScopePlan::verifyPersistedBatch($proposal,$payload,$records);
        if (!$db->inTransaction()) throw new \LogicException('Scoped verification lost owning transaction');
        return $result;
    }

    /** Candidate durable recovery: discover original audit body, take the
     * existing FLOW/anchor/child locks, and reread the same audit record.
     * Never regenerate the manifest from residuals or append a missing seal.
     * The decision reference is not independently authorized by this reader.
     */
    public function verifyDurableScopedBatchInTransaction(PDO $db,string $operationKey):array
    {
        $initial=TransitionalEnrollmentInvoiceScopeJournal::load($db,$operationKey,false);
        if ($initial===null) throw new \DomainException('REVIEW: missing original scope audit event');
        $body=$initial['manifest'];
        $verified=$this->verifyScopedBatchInTransaction($db,$body['proposal'],$body['payload']);
        $locked=TransitionalEnrollmentInvoiceScopeJournal::load($db,$operationKey,true);
        if ($locked!==$initial||$verified['movement_uuids']!==$body['movement_uuids']
            ||$verified['scope_manifest_sha256']!==$body['proposal']['manifest_sha256'])
            throw new \DomainException('REVIEW: scope audit or persisted movement set changed');
        return ['status'=>'REVIEW','executable'=>false,'movement_uuids'=>$verified['movement_uuids'],
            'audit_event_uuid'=>$initial['event_uuid'],'manifest_sha256'=>$initial['sha256']];
    }

    /** Locked multi-scope read. The original complete manifest must come
     * from the private fiscal operation owner, never from current residuals.
     * All pair journals must bind the same original fiscal decision reference
     * and digest; this proves persistence, NOT the validity of that decision.
     * No partial/extra group, reversal, new writer or projection is allowed. */
    public function verifyDurableMultiScopedBatchInTransaction(PDO $db,array $original,
        string $decisionEvent,string $decisionDigest):array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning SIF transaction required for multi-scope verification');
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($original);
        $manifest=$original['manifest'];$payload=$manifest['payload'];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$payload['id_insc_origin'],$payload['id_insc_destination']]);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        if ($repo->findByIdempotencyKey($db,$payload['idempotency_key'],true)!==null)
            throw new \DomainException('REVIEW: multi-scope parent collided with direct movement');
        $prefix=TransitionalEnrollmentMultiInvoiceScopePlan::prefix($payload['idempotency_key']);
        $groupKeys=$this->existingBatchKeys($db,$prefix);$expected=array_keys($contracts);sort($expected,SORT_STRING);
        if ($groupKeys!==$expected) throw new \DomainException('REVIEW: incomplete or extra invoice scope groups');
        $seen=[];$moves=[];$journals=[];
        foreach ($manifest['groups'] as $key=>$group) {
            $verified=$this->verifyDurableScopedBatchInTransaction($db,$key);
            $state=TransitionalEnrollmentInvoiceScopeJournal::load($db,$key,true);
            $body=$state['manifest']??null;
            if (!is_array($body)||$body['proposal']!==$group['proposal']||$body['payload']!==$group['payload']
                ||$body['decision_event_uuid']!==$decisionEvent||$body['decision_sha256']!==$decisionDigest
                ||$verified['audit_event_uuid']!==$state['event_uuid']||$verified['manifest_sha256']!==$state['sha256']
                ||$verified['movement_uuids']!==$body['movement_uuids'])
                throw new \DomainException('REVIEW: original multi-scope group/fiscal decision differs');
            foreach ($verified['movement_uuids'] as $move) {
                if (isset($seen[$move])) throw new \DomainException('REVIEW: repeated multi-scope movement');
                $seen[$move]=true;$moves[]=$move;
            }
            $journals[$key]=$state['event_uuid'];
        }
        if ($this->existingBatchKeys($db,$prefix)!==$groupKeys||!$db->inTransaction())
            throw new \DomainException('REVIEW: multi-scope membership changed');
        return ['status'=>'REVIEW','executable'=>false,'movement_uuids'=>$moves,'group_events'=>$journals,
            'manifest_sha256'=>$original['sha256']];
    }

    /** Deterministic manifest: changed roots, parts or payload cannot reuse a batch key. */
    public static function batchChildren(array $payload,array $parts,array $rootsByLot):array
    {
        $parts=self::normalizeParts($parts);
        if (array_diff_key($rootsByLot,$parts)!==[] || array_diff_key($parts,$rootsByLot)!==[]
            || self::total($parts)!==self::cents($payload['amount'])) {
            throw new \DomainException('REVIEW: incomplete batch manifest');
        }
        $groups=[];
        foreach ($parts as $lot=>$amount) {
            $root=$rootsByLot[$lot];
            if (!is_string($root) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$root)!==1) {
                throw new \DomainException('REVIEW: invalid receipt root');
            }
            $groups[$root][$lot]=$amount;
        }
        ksort($groups,SORT_STRING);
        if (count($groups)>100 || count($parts)>256) {
            throw new \DomainException('REVIEW: batch exceeds bounded plan');
        }
        $manifest=hash('sha256',json_encode([$payload,$groups],JSON_THROW_ON_ERROR));
        $prefix=self::batchPrefix($payload['idempotency_key']);
        $children=[];
        $index=0;
        foreach ($groups as $root=>$group) {
            $key=$index===0 ? $payload['idempotency_key'] : $prefix.(string)$index;
            ++$index;
            $n=self::total($group);
            if (isset($children[$key])) throw new \DomainException('REVIEW: child key collision');
            $children[$key]=['root'=>$root,'parts'=>$group,'input'=>[
                'idempotency_key'=>$key,'source_enrollment_id'=>$payload['id_insc_origin'],
                'target_enrollment_id'=>$payload['id_insc_destination'],
                'amount'=>intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT),
                'order'=>$payload['order'],'uuid_operation'=>$payload['uuid_operation'],
                'correlation_id'=>'UC006|BATCH|'.$manifest,'notes'=>$payload['notes'],
            ]];
        }
        return $children;
    }

    private static function batchPrefix(string $key):string
    {
        if (str_starts_with(strtoupper($key),'FUND|1986|BATCH|')) {
            throw new \DomainException('REVIEW: reserved batch child key namespace');
        }
        if (str_starts_with(strtoupper($key),'FAC044|TRANSFER|')) {
            if (preg_match('/^FAC044\|TRANSFER\|[a-f0-9-]{36}\|[1-9][0-9]{0,9}$/D',$key)!==1)
                throw new \DomainException('REVIEW: invalid FAC044 anchor key');
            return $key.'|CHILD|';
        }
        return 'FUND|1986|BATCH|'.hash('sha256',strtolower($key)).'|';
    }

    private function existingBatchKeys(PDO $db,string $prefix):array
    {
        $q=$db->prepare('SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement
            WHERE IDEMPOTENCY_KEY LIKE ? ORDER BY IDEMPOTENCY_KEY LIMIT 101 FOR UPDATE');
        if (!$q || !$q->execute([$prefix.'%'])) throw new \RuntimeException('Batch identity unavailable');
        $keys=$q->fetchAll(PDO::FETCH_COLUMN);
        sort($keys,SORT_STRING);
        return $keys;
    }

    private function assertPersistedPlan(PDO $db, string $movement, array $expected): void
    {
        $q = $db->prepare("SELECT m.MOVEMENT_TYPE,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA
            FROM enrollment_fund_movement m WHERE m.UUID_MOVEMENT=?
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
            FOR UPDATE");
        if (!$q || !$q->execute([$movement])) throw new \RuntimeException('Transfer identity unavailable');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'
            || $rows[0]['SOURCE_UUID_FACTURA']!==null || $rows[0]['DESTINATION_UUID_FACTURA']!==null) {
            throw new \DomainException('REVIEW: transfer reversed, scoped or missing');
        }
        $q = $db->prepare("SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
            WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ID FOR UPDATE");
        if (!$q || !$q->execute([$movement])) throw new \RuntimeException('Transfer provenance unavailable');
        $actual = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (string)$row['UUID_SOURCE_MOVEMENT'];
            if (isset($actual[$id])) throw new \DomainException('REVIEW: duplicate consumed lot');
            $actual[$id] = self::cents($row['IMPORT']);
        }
        self::assertSamePlan($expected, $actual);
    }

    /** Strict shared-command metadata; the legacy repository compares only economic fields. */
    public static function assertPersistedTransferPayload(array $movement,array $payload):void
    {
        foreach (['CORRELATION_ID'=>'correlation_id','NOTES'=>'notes','UUID_OPERATION'=>'uuid_operation']
            as $stored=>$approved) {
            if (!array_key_exists($stored,$movement)||!array_key_exists($approved,$payload)
                ||$movement[$stored]!==$payload[$approved])
                throw new \DomainException('REVIEW: persisted transfer metadata differs from approved command');
        }
    }

    /** A single write/replay must return the exact persisted movement identity. */
    public static function assertSingleTransferIdentity(array $persisted, array $result, bool $replay): void
    {
        $uuid = $persisted['UUID_MOVEMENT'] ?? null;
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
            || ($result['uuid_movement'] ?? null) !== $uuid
            || ($result['idempotency_reused'] ?? null) !== $replay) {
            throw new \DomainException('REVIEW: single transfer postcondition failed');
        }
    }

    /** Separate movements are required for different physical receipt roots. */
    public static function assertSingleRootPlan(array $parts, array $rootsByLot): void
    {
        $root = null;
        foreach (self::normalizeParts($parts) as $lot => $cents) {
            $candidate = $rootsByLot[$lot] ?? null;
            if (!is_string($candidate)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$candidate)!==1
                || ($root !== null && $root !== $candidate)) {
                throw new \DomainException('REVIEW: split transfer by verified receipt root');
            }
            $root = $candidate;
        }
    }

    public static function assertSamePlan(array $expected, array $actual): void
    {
        if (self::normalizeParts($expected) !== self::normalizeParts($actual)) {
            throw new \DomainException('REVIEW: writer consumed a different lot plan');
        }
    }

    private static function normalizeParts(array $parts): array
    {
        if ($parts === []) throw new \DomainException('REVIEW: empty transfer plan');
        foreach ($parts as $id=>$amount) {
            if (!is_string($id) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)!==1
                || !is_int($amount) || $amount<=0) {
                throw new \DomainException('REVIEW: invalid transfer lot');
            }
        }
        ksort($parts,SORT_STRING);
        self::total($parts);
        return $parts;
    }

    private static function total(array $parts): int
    {
        $sum=0;
        foreach ($parts as $amount) {
            if ($amount > PHP_INT_MAX-$sum) throw new \DomainException('REVIEW: transfer amount overflow');
            $sum += $amount;
        }
        return $sum;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)!==1) {
            throw new \DomainException('REVIEW: invalid transfer amount');
        }
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    /** Preserve the operation failure; cleanup failure requires the owner to abort. */
    public static function rethrowAfterSavepointCleanup(\Throwable $original, callable $cleanup): never
    {
        try {
            $cleanup();
        } catch (\Throwable $cleanupFailure) {
            throw new \Prisma\Sif\Exception\OwningTransactionRollbackRequired($original, $cleanupFailure);
        }
        throw $original;
    }

    private static function abortSavepoint(PDO $db, string $savepoint, \Throwable $original): never
    {
        try {
            self::rethrowAfterSavepointCleanup($original, static function () use ($db, $savepoint): void {
                self::sql($db, 'ROLLBACK TO SAVEPOINT '.$savepoint);
                self::sql($db, 'RELEASE SAVEPOINT '.$savepoint);
            });
        } catch (\Prisma\Sif\Exception\OwningTransactionRollbackRequired $failure) {
            \Prisma\Sif\Database\TransactionRollbackState::mark($db, $failure);
            throw $failure;
        }
    }

    private static function sql(PDO $db,string $sql): void
    {
        if (!$db->inTransaction() || $db->exec($sql)===false) {
            throw new \RuntimeException('Transfer savepoint unavailable; rollback owning transaction');
        }
    }
}

