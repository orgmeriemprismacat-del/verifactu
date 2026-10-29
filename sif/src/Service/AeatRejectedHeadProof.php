<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Aeat\{RecordFactory, XmlCodec};
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalQueueRepository;

/**
 * Read-only proof for the proposed, inactive UC030 rejected-head continuation.
 *
 * The caller owns authorization, effective FIFO selection and the transaction /
 * worker advisory lock. Inspect before selection and again in the claim
 * transaction. This class neither changes queue/record state nor sends to AEAT.
 * A receipt binds immutable evidence, not the successor's delivery lifecycle.
 * Initial review keeps the existing explicit locks. Receipt revalidation can
 * request a non-locking read for scheduling/metrics; transactional queue claim
 * already owns the queue lock and must not invert the fiscal writer lock order.
 */
final class AeatRejectedHeadProof
{
    public function inspect(
        PDO $db,
        array $head,
        int $successorQueueId,
        string $attemptUuid,
        array $context,
        bool $initialReview = false,
        bool $forUpdate = true
    ): array {
        $context = $this->context($context);
        $headId = $this->integer($head['ID'] ?? null, 'head queue ID');
        $attemptUuid = $this->uuid($attemptUuid, 'submission attempt UUID');
        if ($successorQueueId <= $headId) {
            throw SifException::conflict('UC030 successor must follow the rejected queue head');
        }

        // Never trust a stale caller copy for the terminal-state precondition.
        $head = $this->one($db, 'SELECT * FROM fiscal_queue WHERE ID = ? LIMIT 1',
            [$headId], 'Rejected queue head is unavailable', $forUpdate);
        if (($head['STATUS'] ?? null) !== 'DEAD_LETTER' || !$this->unlocked($head)) {
            throw SifException::conflict('UC030 continuation requires an unlocked DEAD_LETTER head');
        }
        $attemptCount = $this->integer($head['ATTEMPTS'] ?? null, 'head attempt count');
        $uuid = $this->uuid($head['UUID_FACTURA'] ?? null, 'head invoice UUID');
        $headPayload = $this->object($head['PAYLOAD_JSON'] ?? null, 'head queue payload');
        $attempt = $this->one($db,
            'SELECT * FROM aeat_submission_attempt WHERE UUID_ATTEMPT = ? AND FISCAL_QUEUE_ID = ? LIMIT 1',
            [$attemptUuid, $headId], 'Rejected submission attempt is unavailable', $forUpdate);
        $this->assertLatest($db, $headId, $attempt, $forUpdate);
        if (($attempt['STATUS'] ?? null) !== 'REJECTED'
            || $this->integer($attempt['ATTEMPT_NO'] ?? null, 'submission attempt number') !== $attemptCount
            || !is_string($attempt['FINISHED_AT'] ?? null) || trim($attempt['FINISHED_AT']) === ''
            || ($attempt['ENVIRONMENT'] ?? null) !== $context['submission_environment']
            || ($attempt['ENDPOINT_CODE'] ?? null) !== 'AEAT_WORKER'
        ) {
            throw SifException::conflict('UC030 requires a matching terminal rejected transport attempt');
        }
        $historicalRelease = $this->historicalRelease($attempt, $context['submission_environment']);
        $response = $this->object($attempt['RESPONSE_JSON'] ?? null, 'terminal AEAT response');
        AeatTerminalResponseConsistency::assertConsistent($attempt, $response);
        $evidence = $this->anchoredEvidence($attempt, $response);

        $headRecord = $this->one($db, 'SELECT * FROM factura_registres WHERE ID = ? LIMIT 1',
            [$this->integer($attempt['FACTURA_REGISTRE_ID'] ?? null, 'attempt record ID')],
            'Rejected fiscal registration is unavailable', $forUpdate);
        if (!in_array($headRecord['TIPUS_REGISTRE'] ?? null, ['ALTA', 'SUBSANACIO', 'ANULACIO'], true)
            || ($headRecord['ESTAT_AEAT'] ?? null) !== 'REJECTED') {
            throw SifException::conflict('UC030 continuation requires a rejected ALTA, SUBSANACIO or ANULACIO');
        }
        $this->assertRecord($headRecord, $headPayload, $uuid);
        $queue = new FiscalQueueRepository();
        // Reuse the canonical tuple and immutable-payload guards against the
        // exact attempt-linked row already read above. No second locking read
        // is needed by the read-only scheduling path.
        AeatReconciliationRecordGuard::assertTuple($head, $attempt, $headPayload, $headRecord);
        $queue->assertImmutablePayload($db, $head, new PayloadIdempotencyValidator());

        // Construct outside the content-validation catch: missing/tampered
        // bundled schemas are an infrastructure fault, not a fiscal conflict.
        $codec = new XmlCodec();
        $headXml = $this->xml($codec, $headPayload['aeat'] ?? null,
            $headRecord['TIPUS_REGISTRE'] === 'ANULACIO' ? 'RegistroAnulacion' : 'RegistroAlta');
        $requestHash = hash('sha256', $headXml);
        if (!hash_equals($this->sha($attempt['REQUEST_HASH'] ?? null, 'attempt request hash'), $requestHash)
            || !is_string($headRecord['XML_PAYLOAD'] ?? null)
            || !hash_equals($headXml, $headRecord['XML_PAYLOAD'])
            || !hash_equals($this->digest($response),
                $this->digest($this->object($headRecord['AEAT_RESPONSE_JSON'] ?? null, 'record AEAT response')))) {
            throw SifException::conflict('Rejected record XML or response differs from its anchored attempt');
        }

        $successor = $this->one($db, 'SELECT * FROM fiscal_queue WHERE ID = ? LIMIT 1',
            [$successorQueueId], 'UC030 successor queue entry is unavailable', $forUpdate);
        if (($successor['UUID_FACTURA'] ?? null) !== $uuid) {
            throw SifException::conflict('UC030 successor belongs to another invoice');
        }
        if ($initialReview && (($successor['STATUS'] ?? null) !== 'PENDING'
            || $this->integer($successor['ATTEMPTS'] ?? null, 'successor attempt count', true) !== 0
            || !$this->unlocked($successor))) {
            throw SifException::conflict('New UC030 review requires an untouched pending successor');
        }
        $successorPayload = $this->object($successor['PAYLOAD_JSON'] ?? null, 'successor queue payload');
        $successorOrder = $this->integer($successorPayload['fiscal_order'] ?? null, 'successor fiscal order');
        $headOrder = $this->integer($headRecord['FISCAL_ORDER'] ?? null, 'head fiscal order');
        if ($successorOrder <= $headOrder
            || ($successorPayload['record_type'] ?? null) !== 'ANULACIO'
            || ($successorPayload['cancellation_mode'] ?? null) !== 'RECHAZO_PREVIO') {
            throw SifException::conflict('UC030 successor must be a later RECHAZO_PREVIO cancellation');
        }
        $parent = $successorPayload['previous_record'] ?? null;
        if (!is_array($parent)
            || $this->integer($parent['id'] ?? null, 'successor predecessor ID') !== (int) $headRecord['ID']
            || $this->integer($parent['fiscal_order'] ?? null, 'successor predecessor order') !== $headOrder
            || ($parent['tipus_registre'] ?? null) !== $headRecord['TIPUS_REGISTRE']
            || ($parent['estat_aeat'] ?? null) !== 'REJECTED'
            || !hash_equals($this->sha($parent['hash'] ?? null, 'successor predecessor hash'), $headRecord['HASH_FACT'])) {
            throw SifException::conflict('UC030 successor does not reference this rejected fiscal record');
        }
        $successorRecord = $this->one($db,
            'SELECT * FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ? LIMIT 1',
            [$uuid, $successorOrder], 'UC030 successor fiscal registration is unavailable', $forUpdate);
        if (($successorRecord['TIPUS_REGISTRE'] ?? null) !== 'ANULACIO'
            || (int) $successorRecord['ID'] === (int) $headRecord['ID']) {
            throw SifException::conflict('UC030 successor registration is not a distinct cancellation');
        }
        $this->assertRecord($successorRecord, $successorPayload, $uuid);
        $queue->assertImmutablePayload($db, $successor, new PayloadIdempotencyValidator());
        if ($initialReview) {
            if (($successorRecord['ESTAT_AEAT'] ?? null) !== 'PENDING') {
                throw SifException::conflict('New UC030 review requires a pending successor fiscal result');
            }
            $statement = $db->prepare('SELECT ID FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = ? LIMIT 1'
                . ($forUpdate ? ' FOR UPDATE' : ''));
            if ($statement === false || $statement->execute([$successorQueueId]) !== true) {
                throw new \RuntimeException('UC030 successor attempt query failed');
            }
            if ($statement->fetchColumn() !== false) {
                throw SifException::conflict('New UC030 review cannot authorize an already attempted successor');
            }
        }
        $successorXml = $this->xml($codec, $successorPayload['aeat'] ?? null, 'RegistroAnulacion');
        if (($successorPayload['aeat']['record']['RechazoPrevio'] ?? null) !== 'S'
            || ($successorPayload['aeat']['record']['SinRegistroPrevio'] ?? null) !== 'N') {
            throw SifException::conflict('UC030 cancellation XML disagrees with its approved rejection mode');
        }

        $origin = $this->origin($db, $codec, $headRecord, $headPayload, $successorPayload, $uuid, $forUpdate);
        $approvalUuid = $this->uuid($successorPayload['uc074_classification_event_uuid'] ?? null,
            'successor UC074 approval UUID');
        $approval = $this->approval($db, $approvalUuid, $uuid, $headRecord, $attemptCount,
            $successor, $successorPayload, $context['source_environment'], $forUpdate);
        $execution = (new FiscalCancellationExecutionEvidence())->resolve($db, $approvalUuid, [
            'uuid_factura' => $uuid,
            'fiscal_order' => $successorOrder,
            'record_type' => 'ANULACIO',
            'hash' => $successorRecord['HASH_FACT'],
            'queue_idempotency_key' => $successor['IDEMPOTENCY_KEY'],
        ], $context['source_environment']);

        // Do not add successor STATUS/ATTEMPTS/AEAT projections/timestamps here.
        // An existing receipt remains meaningful after delivery or a later
        // rejection; each newly rejected successor needs its own review.
        return [
            'version' => 'UC030-REJECTED-HEAD-V1',
            'head_queue_id' => $headId,
            'successor_queue_id' => $successorQueueId,
            'attempt_uuid' => $attemptUuid,
            'source_environment' => $context['source_environment'],
            'submission_environment' => $context['submission_environment'],
            // Bind the rejected attempt's historical release. A later software
            // rollout must not invalidate an otherwise unchanged receipt.
            'release_id' => $historicalRelease,
            'invoice_uuid' => $uuid,
            'head' => $this->recordIdentity($headRecord, $headPayload) + [
                'queue_idempotency_key' => $this->queueKey($head),
                'request_xml_sha256' => $requestHash,
            ],
            'attempt' => [
                'id' => $this->integer($attempt['ID'] ?? null, 'attempt ID'),
                'number' => $attemptCount,
                'terminal_status' => 'REJECTED',
                'response_sha256' => $this->digest($response),
            ] + $evidence,
            'successor' => $this->recordIdentity($successorRecord, $successorPayload) + [
                'queue_idempotency_key' => $this->queueKey($successor),
                'request_xml_sha256' => hash('sha256', $successorXml),
                'request_fingerprint' => $successorPayload['request_hash'],
            ],
            'origin' => $origin,
            'approval' => $approval,
            'execution' => [
                'event_uuid' => $execution['UUID_EVENT'],
                'evidence_sha256' => $this->digest($execution),
            ],
        ];
    }

    private function context(array $context): array
    {
        $source = $context['source_environment'] ?? null;
        $submission = $context['submission_environment'] ?? null;
        if (!is_string($source) || !in_array($source, ['local', 'test', 'development', 'preproduction', 'production'], true)
            || !is_string($submission) || !in_array($submission, ['preproduction', 'production'], true)) {
            throw SifException::unavailable('UC030 rejected-head proof context is not configured');
        }
        // The current release is a transport/worker concern. No mutable current
        // release value participates in this historical evidence proof.
        return ['source_environment' => $source, 'submission_environment' => $submission];
    }

    private function historicalRelease(array $attempt, string $submission): ?string
    {
        $release = $attempt['RELEASE_ID'] ?? null;
        if (($submission === 'preproduction' && $release !== null)
            || ($submission === 'production' && (!is_string($release)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D', $release) !== 1))) {
            throw SifException::conflict('UC030 rejected attempt has an inconsistent historical release');
        }
        return $release;
    }

    private function anchoredEvidence(array $attempt, array $response): array
    {
        $id = $attempt['EVIDENCE_ID'] ?? null;
        $hash = $this->sha($attempt['EVIDENCE_RESPONSE_SHA256'] ?? null, 'anchored response hash');
        if (!is_string($id) || preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{24}$/D', $id) !== 1
            || ($response['evidence_id'] ?? null) !== $id
            || $this->integer($attempt['EVIDENCE_HTTP_STATUS'] ?? null, 'anchored HTTP status') !== 200
            || ($response['evidence_http_status'] ?? null) !== 200) {
            throw SifException::conflict('UC030 terminal rejection has no anchored HTTP 200 evidence');
        }
        // Direct completion and UNCERTAIN evidence reconciliation use these
        // respective canonical projections. If both exist, both must agree.
        $found = false;
        foreach (['response_sha256', 'evidence_response_sha256'] as $key) {
            if (array_key_exists($key, $response)) {
                $found = true;
                if (!hash_equals($hash, $this->sha($response[$key], 'persisted response evidence hash'))) {
                    throw SifException::conflict('UC030 response evidence disagrees with its ledger anchor');
                }
            }
        }
        if (!$found) {
            throw SifException::conflict('UC030 terminal response has no evidence hash projection');
        }
        return ['evidence_id' => $id, 'evidence_response_sha256' => $hash, 'evidence_http_status' => 200];
    }

    private function assertRecord(array $record, array $queuedPayload, string $uuid): void
    {
        $this->integer($record['ID'] ?? null, 'fiscal record ID');
        $order = $this->integer($record['FISCAL_ORDER'] ?? null, 'fiscal record order');
        $hash = $this->sha($record['HASH_FACT'] ?? null, 'fiscal record hash');
        $previous = $record['HASH_FACT_ANT'] ?? null;
        if ($previous !== null) $this->sha($previous, 'previous chain hash');
        $payload = $this->object($record['PAYLOAD_JSON'] ?? null, 'frozen fiscal record payload');
        $type = $record['TIPUS_REGISTRE'] ?? null;
        if (($record['UUID_FACTURA'] ?? null) !== $uuid || ($payload['uuid_factura'] ?? null) !== $uuid
            || ($payload['fiscal_order'] ?? null) !== $order || ($order > 1 && $previous === null)
            || !in_array($type, ['ALTA', 'ANULACIO', 'SUBSANACIO'], true)
            || ($type !== 'ALTA' && ($payload['record_type'] ?? null) !== $type)
            || ($type === 'ALTA' && isset($payload['record_type']) && $payload['record_type'] !== 'ALTA')
            || !hash_equals($hash, (new HashCalculator())->calculate($payload, $previous))
            || !hash_equals($this->digest($payload), $this->digest($queuedPayload))) {
            throw SifException::conflict('UC030 queue and frozen registration identity or hash are inconsistent');
        }
    }

    private function origin(PDO $db, XmlCodec $codec, array $head, array $headPayload,
        array $successorPayload, string $uuid, bool $forUpdate): array
    {
        $source = $head;
        $sourcePayload = $headPayload;
        if ($head['TIPUS_REGISTRE'] === 'ANULACIO') {
            $source = $this->one($db,
                "SELECT * FROM factura_registres WHERE UUID_FACTURA = ?
                   AND TIPUS_REGISTRE IN ('ALTA', 'SUBSANACIO') AND FISCAL_ORDER < ?
                 ORDER BY FISCAL_ORDER DESC LIMIT 1",
                [$uuid, (int) $head['FISCAL_ORDER']], 'Rejected cancellation has no frozen ALTA origin', $forUpdate);
            $sourcePayload = $this->object($source['PAYLOAD_JSON'] ?? null, 'ALTA origin payload');
            $this->assertRecord($source, $sourcePayload, $uuid);
            if (!in_array($source['TIPUS_REGISTRE'] ?? null, ['ALTA', 'SUBSANACIO'], true)
                || (int) $source['FISCAL_ORDER'] >= (int) $head['FISCAL_ORDER']
                || !is_array($headPayload['aeat_original'] ?? null)
                || !hash_equals($this->digest($headPayload['aeat_original']),
                    $this->digest($sourcePayload['aeat'] ?? []))) {
                throw SifException::conflict('Rejected cancellation differs from its frozen ALTA origin');
            }
        }
        $sourceXml = $this->xml($codec, $sourcePayload['aeat'] ?? null, 'RegistroAlta');
        $number = $sourcePayload['num_visible'] ?? null;
        if (!is_string($number) || trim($number) === ''
            || ($headPayload['num_visible'] ?? null) !== $number
            || ($successorPayload['num_visible'] ?? null) !== $number) {
            throw SifException::conflict('UC030 fiscal snapshots have different frozen invoice numbers');
        }
        (new FiscalRecordUc074AeatOriginGuard())->assertOfficial(
            ['aeat_original' => $sourcePayload['aeat']], ['NUM_VISIBLE' => $number]);
        if (!is_array($successorPayload['aeat_original'] ?? null)
            || !hash_equals($this->digest($successorPayload['aeat_original']), $this->digest($sourcePayload['aeat']))) {
            throw SifException::conflict('UC030 successor has a different frozen ALTA origin');
        }
        $factory = new RecordFactory();
        if ($factory->identity($headPayload['aeat']) !== $factory->identity($sourcePayload['aeat'])
            || $factory->identity($successorPayload['aeat']) !== $factory->identity($sourcePayload['aeat'])) {
            throw SifException::conflict('UC030 fiscal snapshots identify different invoices');
        }
        return $this->recordIdentity($source, $sourcePayload) + ['request_xml_sha256' => hash('sha256', $sourceXml)];
    }

    private function approval(PDO $db, string $approvalUuid, string $uuid, array $head, int $attemptCount,
        array $successor, array $payload, string $environment, bool $forUpdate): array
    {
        $event = $this->one($db, 'SELECT * FROM sif_audit_event WHERE UUID_EVENT = ? LIMIT 1',
            [$approvalUuid], 'UC030 successor approval is unavailable', $forUpdate);
        if (($event['UUID_EVENT'] ?? null) !== $approvalUuid
            || ($event['ACTION'] ?? null) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || ($event['RESULT'] ?? null) !== 'SUCCEEDED' || ($event['RESOURCE_TYPE'] ?? null) !== 'FACTURA'
            || ($event['RESOURCE_ID'] ?? null) !== $uuid
            || ($event['SOURCE_ENVIRONMENT'] ?? null) !== strtoupper($environment)
            || ($event['SOURCE_CHANNEL'] ?? null) !== 'INTERNAL_API'
            || !in_array($event['ACTOR_TYPE'] ?? null, ['HUMAN', 'INTERNAL_USER'], true)
            || !is_string($event['ACTOR_ID'] ?? null) || trim($event['ACTOR_ID']) === ''
            || !is_string($event['ACTOR_ROLE'] ?? null) || trim($event['ACTOR_ROLE']) === '') {
            throw SifException::conflict('UC030 approval does not belong to this invoice and environment');
        }
        $data = $this->object($event['CHANGESET_JSON'] ?? null, 'UC074 approval evidence');
        $input = $data['approved_record_input'] ?? null;
        $classification = $data['classification'] ?? null;
        if (!is_array($input) || array_is_list($input) || !is_array($classification)
            || array_diff(array_keys($input), ['reason', 'detail', 'reference', 'cancellation_mode',
                'created_by', 'expected_source_fingerprint']) !== []
            || ($input['cancellation_mode'] ?? null) !== 'RECHAZO_PREVIO'
            || ($classification['decision'] ?? null) !== 'REGISTER_CANCELLATION'
            || ($classification['source_uc'] ?? null) !== 'UC-74'
            || ($classification['record_type'] ?? null) !== 'ANULACIO'
            || ($classification['record_mode'] ?? null) !== 'RECHAZO_PREVIO'
            || ($classification['reason_code'] ?? null) !== ($input['reason'] ?? null)
            || ($classification['source_fiscal_order'] ?? null) !== (int) $head['FISCAL_ORDER']
            || ($classification['previous_aeat_state'] ?? null) !== 'REJECTED'
            || ($classification['previous_queue_status'] ?? null) !== 'DEAD_LETTER'
            || ($classification['previous_queue_attempts'] ?? null) !== $attemptCount
            || !is_string($classification['policy_version'] ?? null) || trim($classification['policy_version']) === '') {
            throw SifException::conflict('UC030 approval has no recoverable command for this rejected head');
        }
        $business = array_intersect_key($input, array_flip(['reason', 'detail', 'reference', 'cancellation_mode']));
        try {
            (new FiscalRecordUc074ApiRequest())->parse(['action' => 'execute_record', 'record_type' => 'ANULACIO',
                'uuid_factura' => $uuid, 'classification_event_uuid' => $approvalUuid, 'input' => $business]);
        } catch (SifException) {
            throw SifException::conflict('UC030 approved cancellation command is malformed');
        }
        foreach (['reason', 'detail', 'reference', 'created_by'] as $key) {
            $value = $input[$key] ?? null;
            if (($value !== null && !is_string($value)) || ($payload[$key] ?? null) !== ($value === null ? null : trim($value))) {
                throw SifException::conflict('UC030 successor differs from its approved cancellation command');
            }
        }
        $sourceHash = $this->sha($data['source_fingerprint'] ?? null, 'UC074 source fingerprint');
        $requestHash = $this->sha($data['request_fingerprint'] ?? null, 'UC074 request fingerprint');
        $bound = $input + ['classification_event_uuid' => $approvalUuid];
        if (!hash_equals($requestHash, (new FiscalRecordUc074Fingerprint())->calculate('ANULACIO', $input))
            || (isset($input['expected_source_fingerprint']) && $input['expected_source_fingerprint'] !== $sourceHash)
            || !hash_equals($this->sha($payload['request_hash'] ?? null, 'successor request hash'),
                (new PayloadIdempotencyValidator())->calculateHash(['invoice' => $uuid, 'type' => 'ANULACIO', 'input' => $bound]))) {
            throw SifException::conflict('UC030 successor request does not match its frozen approval');
        }
        $numVisible = $payload['num_visible'] ?? null;
        if (!is_string($numVisible) || trim($numVisible) === '') {
            throw SifException::conflict('UC030 successor has no frozen invoice number');
        }
        $key = 'AEAT|' . (new FiscalRecordPayloadBuilder())->idempotencyKey('ANULACIO',
            ['NUM_VISIBLE' => $numVisible], ['reason' => $input['reason']], $input);
        if (!hash_equals($key, $this->queueKey($successor))) {
            throw SifException::conflict('UC030 successor queue key differs from its approved command');
        }
        $evidence = $data['approval_evidence'] ?? null;
        if (!is_array($evidence) || array_diff(array_keys($evidence), ['legal_basis', 'business_facts']) !== []) {
            throw SifException::conflict('UC030 cancellation approval human evidence is unavailable');
        }
        foreach (['legal_basis' => 2000, 'business_facts' => 4000] as $field => $maximum) {
            if (!is_string($evidence[$field] ?? null) || strlen(trim($evidence[$field])) < 12
                || strlen($evidence[$field]) > $maximum) {
                throw SifException::conflict('UC030 cancellation approval human evidence is incomplete');
            }
        }
        // Do not re-evaluate the historical policy/source against today's
        // mutable invoice. The writer already consumed this exact approval.
        return ['event_uuid' => $approvalUuid, 'source_fingerprint' => $sourceHash,
            'request_fingerprint' => $requestHash, 'evidence_sha256' => $this->digest($data),
            'actor_sha256' => $this->digest(array_intersect_key($event,
                array_flip(['ACTOR_TYPE', 'ACTOR_ID', 'ACTOR_ROLE', 'REQUEST_ID', 'CORRELATION_ID'])))];
    }

    private function recordIdentity(array $record, array $payload): array
    {
        return ['record_id' => (int) $record['ID'], 'fiscal_order' => (int) $record['FISCAL_ORDER'],
            'record_type' => $record['TIPUS_REGISTRE'], 'record_hash' => $record['HASH_FACT'],
            'previous_hash' => $record['HASH_FACT_ANT'] ?? null, 'payload_sha256' => $this->digest($payload)];
    }

    private function one(PDO $db, string $sql, array $parameters, string $missing, bool $forUpdate): array
    {
        $statement = $db->prepare($sql . ($forUpdate ? ' FOR UPDATE' : ''));
        if ($statement === false || $statement->execute($parameters) !== true) {
            throw new \RuntimeException('UC030 proof evidence query failed');
        }
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw SifException::conflict($missing);
        return $row;
    }

    /** Same canonical attempt guards with an explicit read/lock choice. */
    private function assertLatest(PDO $db, int $queueId, array $selected, bool $forUpdate): void
    {
        $statement = $db->prepare('SELECT ID, UUID_ATTEMPT, ATTEMPT_NO FROM aeat_submission_attempt
            WHERE FISCAL_QUEUE_ID = ? ORDER BY ATTEMPT_NO DESC, ID DESC LIMIT 2'
            . ($forUpdate ? ' FOR UPDATE' : ''));
        if ($statement === false || $statement->execute([$queueId]) !== true) {
            throw new \RuntimeException('UC030 latest attempt evidence query failed');
        }
        $latest = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($latest)) throw SifException::conflict('UC030 rejected head has no latest submission attempt');
        $runnerUp = $statement->fetch(PDO::FETCH_ASSOC);
        AeatLatestSubmissionAttemptGuard::assertUnambiguousMaximum($latest, is_array($runnerUp) ? $runnerUp : null);
        AeatLatestSubmissionAttemptGuard::assertIdentity($selected, $latest);
    }

    private function object(mixed $json, string $label): array
    {
        try {
            $value = is_string($json) ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException) {
            $value = null;
        }
        if (!is_array($value) || array_is_list($value)) throw SifException::conflict('Invalid UC030 ' . $label);
        return $value;
    }

    private function integer(mixed $value, string $label, bool $allowZero = false): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^(0|[1-9][0-9]*)$/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $allowZero ? 0 : 1]]) === false) {
            throw SifException::conflict('Invalid UC030 ' . $label);
        }
        return (int) $value;
    }

    private function uuid(mixed $value, string $label): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) !== 1) {
            throw SifException::conflict('Invalid UC030 ' . $label);
        }
        return $value;
    }

    private function sha(mixed $value, string $label): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw SifException::conflict('Invalid UC030 ' . $label);
        }
        return $value;
    }

    private function queueKey(array $row): string
    {
        $key = $row['IDEMPOTENCY_KEY'] ?? null;
        if (!is_string($key) || !str_starts_with($key, 'AEAT|') || strlen($key) <= 5 || strlen($key) > 255) {
            throw SifException::conflict('Invalid UC030 queue idempotency key');
        }
        return $key;
    }

    private function unlocked(array $row): bool
    {
        foreach (['LOCKED_AT', 'CLAIM_TOKEN', 'NEXT_RETRY_AT'] as $field) {
            if (!array_key_exists($field, $row) || $row[$field] !== null) return false;
        }
        return true;
    }

    private function digest(array $data): string
    {
        // The wrapper preserves all top-level trace fields when fingerprinting
        // evidence; the general idempotency helper otherwise excludes them.
        return (new PayloadIdempotencyValidator())->calculateHash(['evidence' => $data]);
    }

    private function xml(XmlCodec $codec, mixed $snapshot, string $type): string
    {
        if (!is_array($snapshot) || ($snapshot['type'] ?? null) !== $type
            || !is_array($snapshot['record'] ?? null) || !is_array($snapshot['header'] ?? null)
            || !is_string($snapshot['record']['Huella'] ?? null)) {
            throw SifException::conflict('UC030 frozen AEAT snapshot is incomplete');
        }
        try {
            return $codec->request($snapshot);
        } catch (\RuntimeException | \InvalidArgumentException | \TypeError) {
            throw SifException::conflict('UC030 frozen AEAT XML or hash is invalid');
        }
    }
}
