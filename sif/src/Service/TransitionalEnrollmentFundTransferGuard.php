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
        if (self::existingBatchKeys($db,self::batchPrefix($payload['idempotency_key']))!==[]) {
            throw new \DomainException('REVIEW: operation key already used by batch');
        }

        if ($existing !== null) {
            if (str_starts_with((string)($existing['CORRELATION_ID']??''),'UC006|BATCH|')) {
                throw new \DomainException('REVIEW: operation key already used by batch');
            }
            $this->assertReplayAuthorization($db,$existing,$payload,$expected,null,$courseChangeContext);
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
        if (!$db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !class_exists(PendingRefundCases::class)) {
            throw new \LogicException('Transitional batch dependencies unavailable');
        }
        if (array_key_exists('source_invoice',$input) || array_key_exists('destination_invoice',$input)) {
            throw new \DomainException('REVIEW: invoice scoped batch not supported');
        }
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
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
        $prior=self::existingBatchKeys($db,$prefix);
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
            $this->assertReplayAuthorization($db,$anchor,$payload,$expected,$rootsByLot,$courseChangeContext);
        }
        if (!$replay) {
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$origin,$destination]);
            (new PendingRefundCases($db))->assertAvailableDebit($origin,$expected,
                function(PDO $lockedDb,int $id) use ($commercialEvidence,$destination,$expected,$rootsByLot,$payload,$courseChangeContext):array {
                    $view=$this->snapshot->read($lockedDb,$id,$commercialEvidence,$destination,
                        $courseChangeContext===null?'CONSENT_BOUND':'COURSE_CHANGE');
                    self::assertCourseChangeBinding($view, $payload, $courseChangeContext);
                    foreach ($expected as $lot=>$amount) {
                        if (($view['receipt_roots_by_lot'][$lot]??null)!==($rootsByLot[$lot]??null)) {
                            throw new \DomainException('REVIEW: receipt root changed');
                        }
                    }
                    return $view;
                });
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
                $this->assertPersistedPlan($db,(string)$result['uuid_movement'],$child['parts']);
                $results[]=$result+['receipt_root'=>$child['root']];
            }
            $complete=self::existingBatchKeys($db,$prefix);
            $complete[]=$payload['idempotency_key'];
            sort($complete,SORT_STRING);
            if ($complete!==$keys) throw new \DomainException('REVIEW: batch key set differs');
            if ($replay) self::sql($db,'ROLLBACK TO SAVEPOINT '.$savepoint);
            self::sql($db,'RELEASE SAVEPOINT '.$savepoint);
            return ['movements'=>$results,'amount'=>$payload['amount'],
                'idempotency_reused'=>$replay,'correlation_id'=>$payload['correlation_id']];
        } catch (\Throwable $e) {
            self::abortSavepoint($db, $savepoint, $e);
        }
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

    /** Explicit scoped contract. Only the original UC071 event, independent
     * signed fiscal scope, typed ownership evidence and actual issued documents
     * can authorize a NEW effect. No fiscal writer or generic API change. */
    public function transferScopedBatchAndPrepareProjectionInTransaction(PDO $db,PDO $web,array $approval,
        array $baseline,array $audit,callable $commercialEvidence,array $context,bool $replay=false):array
    {
        if (getenv('SIF_ENV')!=='development'||!$db->inTransaction()||!$web->inTransaction()||$db===$web)
            throw new \LogicException('Owning scoped DEV transactions required');
        $event=$approval['event'];$actor=$approval['actor'];$origin=$approval['origin'];$destination=$approval['destination'];
        $p=TransitionalCourseChangeFunds::approvedPartition($approval,$event,$actor,$origin,$destination);
        $proposal=$p['invoice_scope_proposal']??null;
        if (!is_array($proposal)||$baseline!==$p['baseline']||($audit['actor_id']??null)!==$actor)
            throw new \DomainException('REVIEW: missing scoped course change plan');
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($p['input']);
        $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,$payload);
        $key=$payload['idempotency_key'];
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        TransitionalCourseChangeEventBinding::assertLocked($db,$approval,$event,$actor,$origin,$destination,
            $context['academic_handoff']??false,$context['academic_ack']??false);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $anchor=$repo->findByIdempotencyKey($db,$key,true);
        $prior=self::existingBatchKeys($db,self::batchPrefix($key));
        $seal=TransitionalEnrollmentInvoiceScopeJournal::load($db,$key,true);
        $digest=TransitionalCourseChangeEventBinding::digest($approval);
        if ($replay) {
            if ($anchor===null||$seal===null||$seal['manifest']['proposal']!==$proposal
                ||$seal['manifest']['payload']!==$payload||$seal['manifest']['decision_event_uuid']!==$event
                ||$seal['manifest']['decision_sha256']!==$digest)
                throw new \DomainException('REVIEW: original scoped transfer evidence missing');
            $v=self::verifyDurableScopedBatchInTransaction($db,$key);
            $plan=$projector->prepareTransfer($db,$v['movement_uuids'],$baseline,$audit,true);
            return ['idempotency_reused'=>true,'projection'=>$plan];
        }
        if ($anchor!==null||$prior!==[]||$seal!==null)
            throw new \DomainException('REVIEW: do not repeat scoped transfer');
        $captured=$projector->capturePreEffectBaseline($db,$web,$ids);
        if ($captured!=$baseline) throw new \DomainException('REVIEW: changed scoped WEB baseline');
        $queue=new PendingRefundCases($db);
        // Only the original, version-one FAC044 case can coexist with
        // this debit. No unrelated or extra holds, no release of its reserve.
        $reservationProof=$p['reserve_parts']===[]?null:
            TransitionalCourseChangeSurplusEvidence::locked($db,$approval,$p,$actor,$origin,$destination);
        TransitionalCourseChangeFunds::assertRecoveryReservations($p,$approval['case_id']??null,$reservationProof,
            $queue->reservations($origin),$queue->reservations($destination));
        $queue->assertAvailableDebit($origin,$p['parts'],function(PDO $locked,int $id)use($commercialEvidence,$destination,$payload,$context,$p,$proposal):array {
            $source=$this->snapshot->read($locked,$id,$commercialEvidence,$destination,'COURSE_CHANGE');
            self::assertCourseChangeBinding($source,$payload,$context);
            $m=$proposal['manifest'];
            $actual=TransitionalEnrollmentInvoiceScopePlan::prepare($id,$destination,$m['source_invoice'],$m['destination_invoice'],
                $payload['idempotency_key'],$m['amount_cents'],$p['parts'],$source['receipt_attributions_by_lot']);
            if ($actual!==$proposal) throw new \DomainException('REVIEW: actual invoice receipt scope changed');
            TransitionalCourseChangeFunds::assertScopedSurplusAttribution($p,$source);
            return $source;
        });
        self::assertIssuedInvoicePair($db,$proposal,$p['invoice_destination_coverage'],$approval,
            TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin)['price_cents']);
        $sp='fund1986_scope_'.bin2hex(random_bytes(8));self::sql($db,'SAVEPOINT '.$sp);
        try {
            foreach ($contract['children'] as $childKey=>$child) {
                $result=$this->writer->transferScopedChildInTransaction($db,$proposal,$payload,(string)$childKey,$approval);
                if (($result['idempotency_reused']??null)!==false)
                    throw new \DomainException('REVIEW: unexpected scoped child replay');
            }
            $verified=self::verifyScopedBatchInTransaction($db,$proposal,$payload);
            $candidate=TransitionalEnrollmentInvoiceScopeJournal::auditCandidate($proposal,$payload,$verified,$event,$digest);
            $auditId=(new \Prisma\Sif\Repository\SifAuditEventRepository())->append($db,$candidate+$audit);
            $seal=TransitionalEnrollmentInvoiceScopeJournal::load($db,$key,true);
            if ($seal===null||$seal['event_uuid']!==$auditId||$seal['manifest']['movement_uuids']!==$verified['movement_uuids'])
                throw new \DomainException('REVIEW: scoped seal postcondition failed');
            $plan=$projector->prepareTransfer($db,$verified['movement_uuids'],$baseline,$audit);
            $after=$p['reserve_parts']===[]?null:
                TransitionalCourseChangeSurplusEvidence::locked($db,$approval,$p,$actor,$origin,$destination);
            TransitionalCourseChangeFunds::assertRecoveryReservations($p,$approval['case_id']??null,$after,
                $queue->reservations($origin),$queue->reservations($destination));
            self::sql($db,'RELEASE SAVEPOINT '.$sp);
            return ['idempotency_reused'=>false,'projection'=>$plan,'audit_event_uuid'=>$auditId];
        } catch (\Throwable $e) { self::abortSavepoint($db,$sp,$e); }
    }

    /** Existing issued SIF documents with exact enrollment lines, not newly
     * inferred/issued invoices. The signed scope remains the fiscal owner's
     * authorization; this check does not decide a rectification. */
    private static function assertIssuedInvoicePair(PDO $db,array $proposal,array $coverage,array $approval,int $originalPrice):void
    {
        $m=$proposal['manifest'];$repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $fees=TransitionalCourseChangeFiscalResolution::feePlan($approval);
        // Re-read the complete paid fiscal evidence at the actual NEW debit,
        // not only at preparation/signing. The replay path skips this gate.
        TransitionalCourseChangeFiscalResolution::assertLocked($db,$approval,
            ['invoice_destination_coverage'=>$coverage],$originalPrice);
        foreach (['source_invoice'=>'source_enrollment_id','destination_invoice'=>'target_enrollment_id'] as $field=>$id) {
            $q=$db->prepare('SELECT ESTAT_FACTURA,NUM_VISIBLE,DATA_EMISSIO,EMESA_ABANS_COBRAMENT,TIPUS_FACTURA,TIPUS_SERIE
                FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
            if (!$q->execute([$m[$field]])) throw new \RuntimeException('Invoice scope unavailable');
            $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1||!in_array($rows[0]['ESTAT_FACTURA'],$field==='source_invoice'?['ISSUED','RECTIFIED']:['ISSUED'],true)
                ||trim((string)$rows[0]['NUM_VISIBLE'])===''||trim((string)$rows[0]['DATA_EMISSIO'])==='')
                throw new \DomainException('REVIEW: issued invoice scope required');
            if ($coverage['mode']==='RECEIVED_ONLY') {
                // Receipt-only replacement may never be used to shorten a
                // full prior-invoice obligation. Both already issued F1
                // documents must actually be on-receipt invoices.
                if (!in_array($rows[0]['EMESA_ABANS_COBRAMENT'],[0,'0'],true)
                    ||$rows[0]['TIPUS_FACTURA']!=='F1'||$rows[0]['TIPUS_SERIE']!=='A')
                    throw new \DomainException('REVIEW: receipt-only invoice coverage differs from fiscal evidence');
                if ($field==='destination_invoice') {
                    $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
                        WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE');
                    if (!$q->execute([$m[$field]])||$q->fetchColumn()!==false)
                        throw new \DomainException('REVIEW: replacement receipt invoice is rectified');
                }
            }
            // The UC071-only reader above verified the two exact issued
            // components when fees exist. No shared repository rule changes.
            if ($fees!==null&&($field==='destination_invoice'||$fees['prior']>0)) continue;
            $line=$repo->findNetInvoiceLineForInscription($db,$m[$field],$m[$id]);
            if ((int)($line['ID']??0)<1||($field==='destination_invoice'
                &&self::cents($line['TOTAL']??'')!==$coverage['destination_line_cents']))
                throw new \DomainException('REVIEW: destination invoice line differs from approved coverage');
        }
    }

    /** Read-only candidate recovery for a scoped batch. The caller supplies
     * the original durable proposal and normalized payload (not browser data).
     * Locks FLOW before movements. No writer, repair, commit or WEB projection.
     * Successful verification remains REVIEW, not authorization or ACK.
     */
    public static function verifyScopedBatchInTransaction(PDO $db,array $proposal,array $payload):array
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
        $actual=self::existingBatchKeys($db,$prefix);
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
            $q=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::prepareRead($db,"SELECT UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,IMPORT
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
    public static function verifyDurableScopedBatchInTransaction(PDO $db,string $operationKey):array
    {
        $initial=TransitionalEnrollmentInvoiceScopeJournal::load($db,$operationKey,false);
        if ($initial===null) throw new \DomainException('REVIEW: missing original scope audit event');
        $body=$initial['manifest'];
        $verified=self::verifyScopedBatchInTransaction($db,$body['proposal'],$body['payload']);
        $locked=TransitionalEnrollmentInvoiceScopeJournal::load($db,$operationKey,true);
        if ($locked!==$initial||$verified['movement_uuids']!==$body['movement_uuids']
            ||$verified['scope_manifest_sha256']!==$body['proposal']['manifest_sha256'])
            throw new \DomainException('REVIEW: scope audit or persisted movement set changed');
        return ['status'=>'REVIEW','executable'=>false,'movement_uuids'=>$verified['movement_uuids'],
            'audit_event_uuid'=>$initial['event_uuid'],'manifest_sha256'=>$initial['sha256']];
    }

    /** Read-only multi-scope recovery. Reuse the canonical per-group owner
     * and compare exact original seals under the same SIF transaction. */
    public function verifyDurableMultiScopeInTransaction(PDO $db,array $original):array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning SIF transaction required for multi-scope verification');
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($original);
        $payload=$original['manifest']['payload'];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$payload['id_insc_origin'],$payload['id_insc_destination']]);
        $keys=array_keys($contracts);sort($keys,SORT_STRING);
        if ($this->existingBatchKeys($db,TransitionalEnrollmentMultiInvoiceScopePlan::prefix($payload['idempotency_key']))!==$keys)
            throw new \DomainException('REVIEW: incomplete or extra multi-scope anchors');
        $seals=[];
        foreach ($original['manifest']['groups'] as $key=>$group) {
            $proof=$this->verifyDurableScopedBatchInTransaction($db,$key);
            $seal=TransitionalEnrollmentInvoiceScopeJournal::load($db,$key,true);
            if ($seal===null||$proof['audit_event_uuid']!==$seal['event_uuid']
                ||$proof['manifest_sha256']!==$seal['sha256']
                ||$proof['movement_uuids']!==$seal['manifest']['movement_uuids'])
                throw new \DomainException('REVIEW: scope seal changed');
            $seals[$key]=$seal;
        }
        return TransitionalEnrollmentMultiInvoiceScopePlan::verifySeals($original,$seals);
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
        return 'FUND|1986|BATCH|'.hash('sha256',strtolower($key)).'|';
    }

    private static function existingBatchKeys(PDO $db,string $prefix):array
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
        $q = \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::prepareRead($db,"SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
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
