<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * UC-020b post-DONE SIF outbox producer; never sends SMTP or grants payment.
 * A consumer must supply trusted, current authorization and an expressly
 * approved public template. The WEB recipient is re-read from WEB itself.
 * The durable receipt is verified against the SIF DONE payload before enqueue.
 */
final class SensitiveDiscountNeutralNotificationOutboxService
{
    /**
     * @param \Closure(string,array,array):bool $authorizeCase authenticated actor / SIF case / operation
     * @param \Closure(string,string,array):bool $templateApproved template code / version / case
     */
    public function __construct(
        private NotificationOutboxRepository $outbox,
        private SensitiveDiscountNeutralNotificationPlan $plan,
        private SensitiveDiscountWebReceiptVerifier $receiptVerifier,
        private \Closure $authorizeCase,
        private \Closure $templateApproved
    ) {}

    /** @return array{uuid_notification:string,status:string,idempotency_reused:bool,delivery_performed:false,payment_enabled:false} */
    public function enqueue(\PDO $sif, \PDO $web, string $actor, string $requestId): array
    {
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('UC020b notification writer owns its SIF transaction.');
        }
        if (trim($actor) === '' || strlen($actor) > 100
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId) !== 1) {
            throw SifException::validation('UC020b notification identity is invalid.');
        }

        // Resolve IDs without locking, then lock OPERATION -> CASE -> REVIEW ->
        // PRICE_PROJECTION to match the projection finalizer and avoid inversion.
        $owner = $this->one($sif,
            "SELECT UUID_VALIDATION FROM discount_evidence_work WHERE REQUEST_ID=? AND WORK_KIND='PRICE_PROJECTION'",
            [$requestId]);
        $validation = (string)($owner['UUID_VALIDATION'] ?? '');
        if (!self::uuid($validation)) {
            throw SifException::conflict('UC020b committed projection request missing.');
        }
        $parent = $this->one($sif,
            'SELECT UUID_OPERATION FROM discount_validation WHERE UUID_VALIDATION=?', [$validation]);
        $operationId = (string)($parent['UUID_OPERATION'] ?? '');
        if (!self::uuid($operationId)) {
            throw SifException::conflict('UC020b committed projection operation missing.');
        }
        if ($sif->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin notification transaction.');
        }
        try {
            $operation = $this->one($sif,
                'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, PRODUCT_CODE, PRODUCT_EDITION, NET_AMOUNT '
                . 'FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE', [$operationId]);
            $case = $this->one($sif,
                'SELECT UUID_VALIDATION, UUID_OPERATION, DISCOUNT_TYPE, STATUS, VALIDATED_BY, VALIDATED_AT, SUBJECT_PARTY_KEY, RULE_VERSION, RULE_SNAPSHOT_JSON '
                . 'FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE', [$validation]);
            if ($operation === null || $case === null
                || ($operation['UUID_OPERATION'] ?? null) !== $operationId
                || ($operation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || ($case['UUID_VALIDATION'] ?? null) !== $validation
                || ($case['UUID_OPERATION'] ?? null) !== $operationId
                || !in_array($case['STATUS'] ?? null, ['APPROVED','REJECTED'], true)
                || !in_array((string)($case['DISCOUNT_TYPE'] ?? ''), ['5','6','7','8'], true)
                || trim((string)($case['VALIDATED_BY'] ?? '')) === ''
                || trim((string)($case['VALIDATED_AT'] ?? '')) === '') {
                throw SifException::conflict('UC020b notification lacks a completed documentary case.');
            }
            if (($this->authorizeCase)($actor,$case,$operation) !== true) {
                throw SifException::forbidden('UC020b notification case access denied.');
            }
            $reviews = $this->rows($sif,
                "SELECT WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, STATUS, PAYLOAD_HASH, PAYLOAD_JSON "
                . "FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",
                [$validation]);
            $projection = $this->one($sif,
                "SELECT REQUEST_ID, WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, STATUS, ACTOR_ID, PAYLOAD_HASH, PAYLOAD_JSON "
                . "FROM discount_evidence_work WHERE REQUEST_ID=? AND WORK_KIND='PRICE_PROJECTION' FOR UPDATE",
                [$requestId]);
            if (count($reviews) !== 1 || !is_array($reviews[0]) || $projection === null
                || ($reviews[0]['STATUS'] ?? null) !== 'DONE'
                || ($projection['STATUS'] ?? null) !== SensitiveDiscountProjectionPayload::DONE
                || ($projection['UUID_VALIDATION'] ?? null) !== $validation
                || ($projection['UUID_EVIDENCE'] ?? null) !== ($reviews[0]['UUID_EVIDENCE'] ?? null)
                || ($projection['REQUEST_ID'] ?? null) !== $requestId) {
                throw SifException::conflict('UC020b notification requires exactly two DONE SIF journals.');
            }
            try {
                $review = json_decode((string)($reviews[0]['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) { $review = null; }
            if (!is_array($review)
                || ($review['validation'] ?? null) !== $validation
                || ($review['operation'] ?? null) !== $operationId
                || ($review['subject'] ?? null) !== (string)($case['SUBJECT_PARTY_KEY'] ?? '')
                || ($review['actor'] ?? null) !== (string)$case['VALIDATED_BY']
                || ($review['decision'] ?? null) !== $case['STATUS']
                || !self::sha($review['content_hash'] ?? null)) {
                throw SifException::conflict('UC020b notification REVIEW binding invalid.');
            }
            $canonical = json_encode([
                'actor'=>$review['actor'], 'validation'=>$validation, 'operation'=>$operationId,
                'subject'=>$review['subject'], 'decision'=>$review['decision'],
                'content_hash'=>$review['content_hash'],
            ], JSON_THROW_ON_ERROR);
            if (!self::sha($reviews[0]['PAYLOAD_HASH'] ?? null)
                || !hash_equals((string)$reviews[0]['PAYLOAD_HASH'], hash('sha256',$canonical))) {
                throw SifException::conflict('UC020b notification REVIEW payload changed.');
            }
            $payload = SensitiveDiscountProjectionPayload::decodeVerified(
                $projection['PAYLOAD_JSON'] ?? null, $projection['PAYLOAD_HASH'] ?? null,
                SensitiveDiscountProjectionPayload::DONE
            );
            if ($payload['review_sha256'] !== $reviews[0]['PAYLOAD_HASH']
                || $payload['actor_sha256'] !== hash('sha256',(string)$projection['ACTOR_ID'])) {
                throw SifException::conflict('UC020b notification projection differs from its reviewer.');
            }
            if (($this->templateApproved)('COURSE_PRICE_UPDATED_ALUMNE', $this->plan->version(), $case) !== true) {
                throw SifException::unavailable('UC020b public notification template policy not approved.');
            }

            // The verifier uses its own WEB read transaction and independent
            // checksum; no receipt, identity or email comes from POST.
            $receipt = $this->receiptVerifier->verify($web, $case, $operation, $payload);
            $idInsc = (int)$operation['SOURCE_ID'];
            $students = $this->rows($web,
                'SELECT ID, CORREU, TIPUS_DESC, VALID_DESC, A_PAGAR, CURS, MES FROM inscripcions WHERE ID=? LIMIT 2',
                [$idInsc]);
            if (count($students) !== 1 || !is_array($students[0])
                || (int)($students[0]['ID'] ?? 0) !== $idInsc
                || (int)($students[0]['TIPUS_DESC'] ?? -1) !== $receipt['discount_type']
                || (int)($students[0]['VALID_DESC'] ?? -1) !== $receipt['valid_desc']
                || (string)($students[0]['CURS'] ?? '') !== (string)$operation['PRODUCT_CODE']
                || (string)($students[0]['MES'] ?? '') !== (string)$operation['PRODUCT_EDITION']) {
                throw SifException::conflict('UC020b WEB student recipient changed after receipt verification.');
            }
            // These are exact DECIMAL strings, never float arithmetic.
            try {
                $webAmount = \Prisma\Sif\Domain\DecimalAmount::cents($students[0]['A_PAGAR'] ?? null);
                $receiptAmount = \Prisma\Sif\Domain\DecimalAmount::cents($receipt['net']);
            } catch (\InvalidArgumentException $error) {
                throw SifException::conflict('UC020b notification price is not exact.');
            }
            if ($webAmount !== $receiptAmount || $webAmount <= 0) {
                throw SifException::conflict('UC020b notification price differs from durable receipt.');
            }
            $message = $this->plan->build(
                $case, $operation, $reviews[0], $projection, $receipt,
                (string)($students[0]['CORREU'] ?? '')
            );
            $enqueued = $this->outbox->enqueue($sif, $message);
            SensitiveDiscountCommitAcknowledgement::commit($sif, 'UC020b notification outbox commit requires reconciliation.');
            return [
                'request_id'=>$requestId,'uuid_validation'=>$validation,
                'uuid_notification'=>(string)$enqueued['uuid_notification'],
                'status'=>(string)$enqueued['status'],
                'idempotency_reused'=>(bool)$enqueued['idempotency_reused'],
                'delivery_performed'=>false,
                'payment_enabled'=>false,
            ];
        } catch (\Throwable $error) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($sif);
            throw $error;
        }
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute($params) !== true) {
            throw SifException::unavailable('UC020b outbox lookup unavailable.');
        }
        try { $row = $stmt->fetch(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b outbox row fetch unavailable.'); }
        if ($row !== false && !is_array($row)) throw SifException::unavailable('UC020b outbox row fetch unavailable.');
        return $row === false ? null : $row;
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute($params) !== true) {
            throw SifException::unavailable('UC020b outbox query unavailable.');
        }
        try { $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b outbox rows fetch unavailable.'); }
        if (!is_array($rows)) throw SifException::unavailable('UC020b outbox rows fetch unavailable.');
        return $rows;
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v) === 1;
    }

    private static function sha(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v) === 1;
    }
}
