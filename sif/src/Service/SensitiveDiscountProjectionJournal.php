<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Durable, fail-closed handoff from the UC-116 REVIEW outbox to a future
 * commercial projector. Does not touch WEB or set REVIEW/DONE.
 *
 * The caller must obtain the proposal from SensitiveDiscountProjectionPreflight
 * using authoritative backend data. Authorisation and live quote verification
 * are explicitly injected; neither is inferred from a user-supplied request.
 *
 * Work kind PRICE_PROJECTION reuses UC-116 discount_evidence_work (migration
 * 000116 from #972). It has a unique work kind/evidence constraint: no second
 * projection is silently opened for a different request ID or quotation.
 */
final class SensitiveDiscountProjectionJournal
{
    private array $statuses = [];

    /**
     * @param list<string> $pendingOperationStatuses Configured, verified SIF statuses.
     * @param \Closure(string,array,array,array):bool $authorizeCase actor, case, operation, proposal
     * @param \Closure(\PDO,array,array,array):bool $assertFreshQuote db, case, operation, proposal
     */
    public function __construct(
        array $pendingOperationStatuses,
        private \Closure $authorizeCase,
        private \Closure $assertFreshQuote
    ) {
        if ($pendingOperationStatuses === []) {
            throw SifException::unavailable('UC020b journal operation statuses are not configured.');
        }
        foreach ($pendingOperationStatuses as $status) {
            if (!is_string($status) || preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D', $status) !== 1) {
                throw SifException::validation('Invalid UC020b journal status policy.');
            }
            $this->statuses[$status] = true;
        }
    }

    /**
     * @return array{request_id:string,uuid_validation:string,status:string,
     * idempotency_reused:bool,requires_reconfirmation:true,
     * web_applied:false,payment_enabled:false}
     */
    public function prepare(\PDO $db, string $actor, string $requestId, array $proposal, bool $requireExisting = false): array
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC020b projection journal owns its transaction.');
        }
        $this->validateInput($actor, $requestId, $proposal);
        $validation = $proposal['uuid_validation'];
        $operationId = $proposal['uuid_operation'];

        if ($db->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin projection journal transaction.');
        }
        try {
            SensitiveDiscountPaymentFence::lockProjection($db,$operationId);
            // Locks ordered FLOW -> OPERATION -> CASE -> REVIEW -> PROJECTION, matching
            // the case-registration/binder order. A pending WEB payment must
            // remain fenced independently throughout the later cross-DB flow.
            $operation = $this->one($db, 'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, CURRENCY, STATUS, PRODUCT_CODE, PRODUCT_EDITION,
                GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT, UUID_INTENT, UUID_FACTURA, UUID_PAYMENT
                FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE', [$operationId]);
            if ($operation === null || $operation['UUID_OPERATION'] !== $operationId
                || $operation['SOURCE_TYPE'] !== 'INSCRIPCIO'
                || $operation['CURRENCY'] !== 'EUR'
                || !isset($this->statuses[(string)$operation['STATUS']])
                || !preg_match('/^[1-9][0-9]*$/D', (string)($operation['SOURCE_ID'] ?? ''))
                || (int)$operation['SOURCE_ID'] !== $proposal['id_insc']
                || !$this->empty($operation['UUID_INTENT'] ?? null)
                || !$this->empty($operation['UUID_FACTURA'] ?? null)
                || !$this->empty($operation['UUID_PAYMENT'] ?? null)) {
                throw SifException::conflict('UC020b projection operation is not pending and unfiscalized.');
            }
            $case = $this->one($db, 'SELECT UUID_VALIDATION, UUID_OPERATION, SUBJECT_PARTY_KEY,
                DISCOUNT_TYPE, STATUS, RULE_VERSION, VALIDATED_BY, VALIDATED_AT,
                RESULT_DISCOUNT_AMOUNT, RULE_SNAPSHOT_JSON
                FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE', [$validation]);
            if ($case === null || $case['UUID_VALIDATION'] !== $validation
                || $case['UUID_OPERATION'] !== $operationId
                || $case['STATUS'] !== $proposal['decision']
                || !in_array((string)$case['DISCOUNT_TYPE'], ['5', '6', '7', '8'], true)
                || trim((string)($case['VALIDATED_BY'] ?? '')) === ''
                || trim((string)($case['VALIDATED_AT'] ?? '')) === '') {
                throw SifException::conflict('UC020b projection case is not resolved for this operation.');
            }
            if (($this->authorizeCase)($actor, $case, $operation, $proposal) !== true) {
                throw SifException::forbidden('UC020b case-specific projection authority denied.');
            }
            $this->assertRule($case);
            $reviewRows = $this->all($db,
                "SELECT REQUEST_ID, UUID_EVIDENCE, UUID_VALIDATION, STATUS, PAYLOAD_JSON, PAYLOAD_HASH
                 FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",
                [$validation]);
            if (count($reviewRows) !== 1) {
                throw SifException::conflict('UC020b missing or ambiguous UC116 review journal.');
            }
            $review = $reviewRows[0];
            if ($review['STATUS'] !== 'PENDING_PROJECTION' || $review['UUID_VALIDATION'] !== $validation) {
                throw SifException::conflict('UC020b review was already projected or reclassified.');
            }
            $this->assertReview($case, $review);
            $evidence = $this->one($db,
                'SELECT * FROM discount_evidence WHERE UUID_EVIDENCE=? FOR UPDATE', [$review['UUID_EVIDENCE']]);
            if ($evidence === null || $evidence['UUID_EVIDENCE'] !== $review['UUID_EVIDENCE']) {
                throw SifException::conflict('UC020b reviewed evidence is missing.');
            }
            $reviewPayload = json_decode((string)$review['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
            DiscountEvidenceReviewedCustody::assertReviewed($db, $case, $evidence, $reviewPayload['content_hash']);
            $this->assertAmountsAndFingerprint($case, $operation, $review, $proposal);
            if (($this->assertFreshQuote)($db, $case, $operation, $proposal) !== true) {
                throw SifException::unavailable('UC020b fresh authoritative quote is not verified.');
            }

            // A schema-bound digest is durable even when MySQL JSON reorders
            // keys on storage. The payload contains no raw documentary cause.
            $needsReconfirmation=$proposal['needs_reconfirmation'];
            $initialStatus=$needsReconfirmation?SensitiveDiscountProjectionPayload::WAITING:SensitiveDiscountProjectionPayload::READY;
            $payload=$needsReconfirmation
                ? SensitiveDiscountProjectionPayload::pending($proposal['proposal_fingerprint'],(string)$review['PAYLOAD_HASH'],$actor)
                : SensitiveDiscountProjectionPayload::reviewed($proposal['proposal_fingerprint'],(string)$review['PAYLOAD_HASH'],$actor,(string)$case['VALIDATED_AT']);
            $encoding=SensitiveDiscountProjectionPayload::encode($payload,$initialStatus);
            $json = $encoding['json'];
            $payloadHash = $encoding['hash'];
            $existing = $this->one($db,
                'SELECT REQUEST_ID, WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE,
                    ACTOR_ID, PAYLOAD_HASH, STATUS
                 FROM discount_evidence_work WHERE REQUEST_ID=? FOR UPDATE', [$requestId]);
            if ($existing !== null) {
                $state = (string)($existing['STATUS'] ?? '');
                if ($existing['WORK_KIND'] !== 'PRICE_PROJECTION'
                    || $existing['UUID_VALIDATION'] !== $validation
                    || $existing['UUID_EVIDENCE'] !== $review['UUID_EVIDENCE']
                    || $existing['ACTOR_ID'] !== $actor
                    || !in_array($state, ['WAITING_RECONFIRMATION', 'READY_FOR_WEB'], true)) {
                    throw SifException::conflict('UC020b projection request ID replay has a different binding.');
                }
                // READY_FOR_WEB includes a confirmed receipt hash/time. Its
                // payload necessarily differs from the original preflight
                // payload, but the immutable request/review binding must not.
                $full = $this->one($db,
                    'SELECT PAYLOAD_JSON, PAYLOAD_HASH FROM discount_evidence_work
                     WHERE REQUEST_ID=? FOR UPDATE', [$requestId]);
                if ($full === null || ($existing['PAYLOAD_HASH'] ?? '') !== ($full['PAYLOAD_HASH'] ?? '')) {
                    throw SifException::conflict('UC020b projection journal mutated while locked.');
                }
                $decoded = SensitiveDiscountProjectionPayload::decodeVerified(
                    $full['PAYLOAD_JSON'] ?? null, $full['PAYLOAD_HASH'] ?? null, $state
                );
                if (($decoded['schema'] ?? null) !== $payload['schema']
                    || ($decoded['proposal_sha256'] ?? null) !== $payload['proposal_sha256']
                    || ($decoded['review_sha256'] ?? null) !== $payload['review_sha256']
                    || ($decoded['actor_sha256'] ?? null) !== $payload['actor_sha256']) {
                    throw SifException::conflict('UC020b projection replay binding changed.');
                }
                SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b journal replay commit outcome is uncertain.');
                return self::result($requestId, $validation, $state, true,$needsReconfirmation);
            }
            if ($requireExisting) {
                throw SifException::conflict('UC020b signed confirmation requires an existing projection request.');
            }
            $duplicate = $this->all($db,
                "SELECT REQUEST_ID FROM discount_evidence_work
                 WHERE WORK_KIND='PRICE_PROJECTION' AND UUID_EVIDENCE=? LIMIT 2 FOR UPDATE",
                [$review['UUID_EVIDENCE']]);
            if ($duplicate !== []) {
                throw SifException::conflict('UC020b projection already exists for this reviewed evidence.');
            }
            $insert = $db->prepare('INSERT INTO discount_evidence_work
                (REQUEST_ID, WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, ACTOR_ID,
                    PAYLOAD_HASH, PAYLOAD_JSON, STATUS)
                VALUES (?,\'PRICE_PROJECTION\',?,?,?,?,?,\''.$initialStatus.'\')');
            if ($insert === false) throw SifException::unavailable('UC020b projection journal insert not available.');
            if ($insert->execute([$requestId, $validation, $review['UUID_EVIDENCE'], $actor, $payloadHash, $json]) !== true) {
                throw SifException::unavailable('UC020b projection journal insert execution failed.');
            }
            if ($insert->rowCount() !== 1) {
                throw SifException::conflict('UC020b projection journal insert did not persist.');
            }
            SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b journal commit outcome is uncertain.');
            return self::result($requestId, $validation, $initialStatus, false,$needsReconfirmation);
        } catch (\Throwable $error) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);
            throw $error;
        }
    }

    private function validateInput(string $actor, string $requestId, array $p): void
    {
        $keys = array_keys($p);
        sort($keys);
        $expected = ['uuid_validation', 'uuid_operation', 'id_insc', 'decision',
            'expected_valid_desc', 'new_discount_type', 'proposed_net',
            'quote_revision', 'proposal_fingerprint', 'needs_reconfirmation',
            'price_applied', 'payment_enabled'];
        sort($expected);
        if ($keys !== $expected || trim($actor) === '' || strlen($actor) > 100
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId) !== 1
            || !self::uuid($p['uuid_validation']) || !self::uuid($p['uuid_operation'])
            || !is_int($p['id_insc']) || $p['id_insc'] < 1 || $p['id_insc'] > 2147483647
            || !in_array($p['decision'], ['APPROVED', 'REJECTED'], true)
            || !is_int($p['expected_valid_desc'])
            || !is_int($p['new_discount_type'])
            || !is_string($p['proposed_net'])
            || !is_string($p['quote_revision'])
            || preg_match('/^[A-Za-z0-9_.:-]{2,80}$/D', $p['quote_revision']) !== 1
            || !is_string($p['proposal_fingerprint'])
            || preg_match('/^[a-f0-9]{64}$/D', $p['proposal_fingerprint']) !== 1
            || !is_bool($p['needs_reconfirmation'])
            || $p['price_applied'] !== false || $p['payment_enabled'] !== false) {
            throw SifException::validation('UC020b projection request is not an exact trusted proposal.');
        }
    }

    private function assertAmountsAndFingerprint(array $case, array $op, array $review, array $proposal): void
    {
        try {
            $gross = DecimalAmount::cents($op['GROSS_AMOUNT']);
            $frozenDiscount = DecimalAmount::cents($op['DISCOUNT_AMOUNT']);
            $frozenNet = DecimalAmount::cents($op['NET_AMOUNT']);
            $net = DecimalAmount::cents($proposal['proposed_net']);
        } catch (\InvalidArgumentException $e) {
            throw SifException::conflict('UC020b projected price must use exact cents.');
        }
        if ($gross <= 0 || $frozenDiscount < 0 || $frozenNet < 0
            || $gross !== $frozenDiscount + $frozenNet || $net <= 0 || $net > $gross) {
            throw SifException::conflict('UC020b operation and proposed net cannot reconcile.');
        }
        if ($case['STATUS'] === 'APPROVED') {
            try { $approved = DecimalAmount::cents($case['RESULT_DISCOUNT_AMOUNT']); }
            catch (\InvalidArgumentException $e) { $approved = -1; }
            if ($approved <= 0 || $approved !== $frozenDiscount || $net !== $frozenNet
                || $proposal['new_discount_type'] !== (int)$case['DISCOUNT_TYPE']
                || $proposal['expected_valid_desc'] !== 1) {
                throw SifException::conflict('UC020b approved price has no matching bound decision.');
            }
            $offer = 'SENSITIVE';
        } else {
            if ($case['RESULT_DISCOUNT_AMOUNT'] !== null
                || $proposal['expected_valid_desc'] !== 2
                || !in_array($proposal['new_discount_type'], [0, 1], true)
                || ($proposal['new_discount_type'] === 0 && $net !== $gross)
                || ($proposal['new_discount_type'] === 1 && $net >= $gross)) {
                throw SifException::conflict('UC020b rejected case lacks a safe AP/ordinary offer.');
            }
            $offer = $proposal['new_discount_type'] === 1 ? 'AP' : 'ORDINARY';
        }
        $expected = hash('sha256', implode('|', [
            $proposal['uuid_validation'], $proposal['uuid_operation'],
            $proposal['id_insc'], $proposal['decision'], $proposal['quote_revision'],
            $offer, DecimalAmount::format($net), $review['PAYLOAD_HASH'],
        ]));
        if (!hash_equals($expected, $proposal['proposal_fingerprint'])) {
            throw SifException::conflict('UC020b projection fingerprint differs from the review/quote.');
        }
    }

    private function assertRule(array $case): void
    {
        try { $rule = json_decode((string)$case['RULE_SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { $rule = null; }
        if (!is_array($rule)
            || ($rule['kind'] ?? null) !== 'SENSITIVE_DOCUMENTARY_PENDING'
            || ($rule['discount_type'] ?? null) !== $case['DISCOUNT_TYPE']
            || ($rule['rule_version'] ?? null) !== $case['RULE_VERSION']
            || ($rule['price_applied'] ?? null) !== 'NO'
            || ($rule['public_text'] ?? null) !== 'Descompte aplicat'
            || preg_match('/^[a-f0-9]{64}$/D', (string)($rule['request_actor_sha256'] ?? '')) !== 1) {
            throw SifException::conflict('UC020b projection case lacks an approved pending rule snapshot.');
        }
    }

    private function assertReview(array $case, array $review): void
    {
        try { $p = json_decode((string)$review['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { $p = null; }
        if (!is_array($p)
            || ($p['validation'] ?? null) !== $case['UUID_VALIDATION']
            || ($p['operation'] ?? null) !== $case['UUID_OPERATION']
            || ($p['subject'] ?? null) !== $case['SUBJECT_PARTY_KEY']
            || ($p['decision'] ?? null) !== $case['STATUS']
            || ($p['actor'] ?? null) !== $case['VALIDATED_BY']
            || preg_match('/^[a-f0-9]{64}$/D', (string)($p['content_hash'] ?? '')) !== 1) {
            throw SifException::conflict('UC020b review payload does not match the case.');
        }
        $canonical = json_encode([
            'actor'=>$p['actor'], 'validation'=>$p['validation'],
            'operation'=>$p['operation'], 'subject'=>$p['subject'],
            'decision'=>$p['decision'], 'content_hash'=>$p['content_hash'],
        ], JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$review['PAYLOAD_HASH'], hash('sha256',$canonical))) {
            throw SifException::conflict('UC020b persisted review hash changed.');
        }
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $s = $db->prepare($sql);
        if ($s === false) throw SifException::unavailable('UC020b projection database query unavailable.');
        if ($s->execute($params) !== true) {
            throw SifException::unavailable('UC020b projection journal SELECT execution failed.');
        }
        $row = $s->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string,mixed>> */
    private function all(\PDO $db, string $sql, array $params): array
    {
        $s = $db->prepare($sql);
        if ($s === false) throw SifException::unavailable('UC020b projection journal read unavailable.');
        if ($s->execute($params) !== true) {
            throw SifException::unavailable('UC020b projection journal SELECT execution failed.');
        }
        $rows = $s->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('UC020b projection journal fetchAll failed.');
        }
        return $rows;
    }

    private static function result(string $requestId, string $validation, string $status, bool $reused,bool $requiresReconfirmation=true): array
    {
        return [
            'request_id'=>$requestId,
            'uuid_validation'=>$validation,
            'status'=>$status,
            'idempotency_reused'=>$reused,
            'requires_reconfirmation'=>$requiresReconfirmation,
            'web_applied'=>false,
            'payment_enabled'=>false,
        ];
    }

    private static function empty(mixed $v): bool { return $v === null || $v === ''; }
    private static function uuid(string $v): bool
    {
        return preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $v) === 1;
    }
}
