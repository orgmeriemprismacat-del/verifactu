<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Explicit operator-reviewed correction of an unattempted internal UC-018 notice. */
final class GiftHistoricalNotificationRecoveryService
{
    public const CANCEL_REASON = 'UC018_HISTORICAL_RECIPIENT_SUPERSEDED';
    private const AUDIT_ACTION = 'UC018_HISTORICAL_RECIPIENT_RECOVERY';

    public function __construct(
        private NotificationOutboxRepository $outbox,
        private SifAuditEventRepository $audit
    ) {
    }

    public static function addresses(string $code): ?array
    {
        return match ($code) {
            'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY', 'GIFT_REDEEM_SECRETARY_CONFIRMATION' =>
                ['inscripcions@prisma.cat', 'inscripcions@formacio.prisma.cat'],
            'GIFT_REDEEM_RESGUARD_PRIMARY', 'GIFT_REDEEM_RESGUARD_SECONDARY' =>
                ['resguard.secretaria@prisma.cat', 'resguard.secretaria@formacio.prisma.cat'],
            default => null,
        };
    }

    private static function replacementKey(string $key): string
    {
        return $key . '|RCPT2';
    }

    /** Read-only replay: never create a replacement from the normal WEB/PAY path. */
    public function replacementForReplay(\PDO $db, array $original): array
    {
        $message = $this->replacementMessage($original);
        if (($original['STATUS'] ?? null) !== 'CANCELLED'
            || ($original['CANCEL_REASON'] ?? null) !== self::CANCEL_REASON) {
            throw SifException::conflict('Historical notice is not superseded');
        }
        $replacement = $this->outbox->findByIdempotencyKey($db, $message['idempotency_key']);
        if ($replacement === null) {
            throw SifException::conflict('Historical replacement missing; review required');
        }

        $actualPayload = json_decode((string) $replacement['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $expectedPayload = $message['payload'];
        if (!is_array($actualPayload)) {
            throw SifException::conflict('Invalid historical replacement payload');
        }
        ksort($actualPayload);
        ksort($expectedPayload);
        if ($actualPayload !== $expectedPayload
            || $replacement['TEMPLATE_CODE'] !== $message['template_code']
            || $replacement['TEMPLATE_VERSION'] !== $message['template_version']
            || $replacement['RECIPIENT_TYPE'] !== 'EMAIL'
            || $replacement['RECIPIENT_HASH'] !== $message['recipient_hash']
            || $replacement['CORRELATION_ID'] !== $message['correlation_id']
            || ($replacement['UUID_FACTURA'] ?? null) !== null
            || ($replacement['UUID_PAYMENT'] ?? null) !== null) {
            throw SifException::conflict('Historical replacement identity mismatch');
        }
        $events = $this->rows($db, 'SELECT CHANGESET_JSON, RESOURCE_TYPE, CORRELATION_ID, REASON_CODE
            FROM sif_audit_event WHERE ACTION = ? AND RESOURCE_ID = ? AND RESULT = ?', [
                self::AUDIT_ACTION, $original['UUID_NOTIFICATION'], 'SUCCEEDED',
            ]);
        if (count($events) !== 1) {
            throw SifException::conflict('Historical replacement audit missing or ambiguous');
        }
        $evidence = json_decode((string) $events[0]['CHANGESET_JSON'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($evidence)
            || $events[0]['RESOURCE_TYPE'] !== 'NOTIFICATION_OUTBOX'
            || $events[0]['CORRELATION_ID'] !== $message['correlation_id']
            || $events[0]['REASON_CODE'] !== self::CANCEL_REASON
            || !is_string($evidence['reviewer'] ?? null)
            || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $evidence['reviewer'])
            || !is_string($evidence['review_evidence_sha256'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $evidence['review_evidence_sha256'])
            || ($evidence['replacement_uuid'] ?? null) !== $replacement['UUID_NOTIFICATION']
            || ($evidence['old_hash'] ?? null) !== $original['RECIPIENT_HASH']
            || ($evidence['new_hash'] ?? null) !== $message['recipient_hash']) {
            throw SifException::conflict('Historical replacement audit identity mismatch');
        }
        return [
            'uuid_notification' => (string) $replacement['UUID_NOTIFICATION'],
            'status' => (string) $replacement['STATUS'],
            'idempotency_reused' => true,
        ];
    }

    public function recover(
        \PDO $db,
        \PDO $legacyDb,
        string $uuid,
        string $reviewer,
        string $evidenceSha256,
        string $environment,
        bool $apply = false
    ): array {
        if (!self::isUuid($uuid)
            || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $reviewer)
            || !preg_match('/^[a-f0-9]{64}$/D', $evidenceSha256)
            || !in_array($environment, ['development', 'test', 'preproduction'], true)
            || $db->inTransaction() || $legacyDb->inTransaction()) {
            throw SifException::validation('Invalid historical recipient recovery request');
        }

        try {
            if (!$db->beginTransaction()) {
                throw SifException::unavailable('Recovery transaction not acknowledged');
            }
            $rows = $this->rows($db, 'SELECT * FROM notification_outbox
                WHERE UUID_NOTIFICATION = ? FOR UPDATE', [$uuid]);
            if (count($rows) !== 1) {
                throw SifException::conflict('Historical notification not uniquely identified');
            }
            $original = $rows[0];
            $message = $this->replacementMessage($original);
            // The original lock serializes recovery against every delivery claim.
            $attempts = $this->rows($db, 'SELECT UUID_DELIVERY_ATTEMPT
                FROM notification_delivery_attempt WHERE UUID_NOTIFICATION = ? FOR UPDATE', [$uuid]);
            if ($attempts !== []) {
                throw SifException::conflict('Historical notification has delivery attempts; manual review required');
            }
            if ($original['STATUS'] === 'CANCELLED'
                && ($original['CANCEL_REASON'] ?? null) === self::CANCEL_REASON) {
                $result = $this->replacementForReplay($db, $original);
                $this->rollback($db);
                return $result + ['original_uuid' => $uuid, 'applied' => false];
            }
            if ($original['STATUS'] !== 'PENDING'
                || ($original['SENT_AT'] ?? null) !== null
                || ($original['CANCELLED_AT'] ?? null) !== null
                || ($original['CANCEL_REASON'] ?? null) !== null
                || $this->outbox->findByIdempotencyKey($db, $message['idempotency_key']) !== null) {
                throw SifException::conflict('Historical notice not eligible for recovery');
            }

            // Revalidate the authoritative consumed right and enrollment without
            // invoking the redemption orchestrator or changing either database.
            $p = $message['payload'];
            $business = $this->rows($db, "SELECT origin.SOURCE_ID AS GIFT_ID, e.CODE_HASH
                FROM commercial_entitlement e
                JOIN commercial_operation dest ON dest.UUID_OPERATION = e.CONSUMED_UUID_OPERATION
                JOIN commercial_operation origin ON origin.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
                JOIN payment_transaction pay ON pay.UUID_PAYMENT = origin.UUID_PAYMENT
                WHERE e.UUID_ENTITLEMENT = ? AND e.ENTITLEMENT_TYPE = 'GIFT' AND e.STATUS = 'CONSUMED'
                  AND dest.UUID_OPERATION = ? AND dest.OPERATION_TYPE = 'ENROLLMENT'
                  AND dest.SOURCE_TYPE = 'INSCRIPCIO' AND dest.SOURCE_ID = ?
                  AND dest.STATUS = 'COMPLETED' AND dest.CLASSIFICATION = 'NON_BILLABLE'
                  AND dest.CLASSIFICATION_REASON = 'GIFT_REDEMPTION'
                  AND origin.SOURCE_TYPE = 'REGAL' AND origin.OPERATION_TYPE = 'GIFT_PURCHASE'
                  AND origin.STATUS IN ('PAID', 'INVOICED', 'COMPLETED') AND origin.UUID_FACTURA IS NOT NULL
                  AND pay.TIPUS_MOVIMENT = 'CHARGE' AND pay.ESTAT = 'CONFIRMED' AND pay.IMPORT = e.FACE_VALUE
                FOR UPDATE", [$p['uuid_entitlement'], $p['uuid_operation'], (string) $p['enrollment_id']]);
            if (count($business) !== 1 || !ctype_digit((string) $business[0]['GIFT_ID'])
                || (int) $business[0]['GIFT_ID'] < 1) {
                throw SifException::conflict('Consumed gift enrollment evidence unavailable');
            }
            // Check every gift linked to this enrollment, not only the expected
            // ID. A duplicate USAT relationship or mismatching SIF code hash
            // must never be treated as an authoritative historical link.
            $legacy = $this->rows($legacyDb, 'SELECT g.ID AS GIFT_ID,
                SHA2(TRIM(g.CODI), 256) AS CODE_HASH,
                CASE WHEN BINARY TRIM(g.CODI) = BINARY TRIM(i.pag_observacions)
                    THEN 1 ELSE 0 END AS CODE_MATCH
                FROM inscripcions i JOIN regal g ON g.USAT = i.ID
                WHERE i.ID = ?', [$p['enrollment_id']]);
            if (count($legacy) !== 1
                || (string) $legacy[0]['GIFT_ID'] !== (string) $business[0]['GIFT_ID']
                || (int) $legacy[0]['CODE_MATCH'] !== 1
                || !is_string($business[0]['CODE_HASH'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $business[0]['CODE_HASH'])
                || !hash_equals($business[0]['CODE_HASH'], (string) $legacy[0]['CODE_HASH'])) {
                throw SifException::conflict('Legacy gift enrollment not reconciled');
            }
            if (!$apply) {
                $this->rollback($db);
                return ['original_uuid' => $uuid, 'status' => 'ELIGIBLE_FOR_REVIEWED_RECOVERY', 'applied' => false];
            }

            $replacement = $this->outbox->enqueue($db, $message);
            if ($replacement['idempotency_reused'] !== false || $replacement['status'] !== 'PENDING') {
                throw SifException::conflict('Unexpected historical replacement state');
            }
            $cancel = $db->prepare("UPDATE notification_outbox SET STATUS = 'CANCELLED',
                CANCELLED_AT = CURRENT_TIMESTAMP(6), CANCEL_REASON = ?, NEXT_ATTEMPT_AT = NULL
                WHERE UUID_NOTIFICATION = ? AND STATUS = 'PENDING'");
            if (!$cancel || !$cancel->execute([self::CANCEL_REASON, $uuid]) || $cancel->rowCount() !== 1) {
                throw SifException::conflict('Original historical cancellation not acknowledged');
            }
            $this->audit->append($db, [
                'request_id' => (new UuidGenerator())->generate(),
                'correlation_id' => $message['correlation_id'],
                'action' => self::AUDIT_ACTION,
                'result' => 'SUCCEEDED',
                'resource_type' => 'NOTIFICATION_OUTBOX',
                'resource_id' => $uuid,
                'source_environment' => $environment,
                'source_channel' => 'CLI',
                'actor_type' => 'SYSTEM',
                'actor_id' => 'historical-gift-recipient-recovery',
                'reason_code' => self::CANCEL_REASON,
                'changeset' => [
                    'reviewer' => $reviewer,
                    'review_evidence_sha256' => $evidenceSha256,
                    'replacement_uuid' => $replacement['uuid_notification'],
                    'old_hash' => $original['RECIPIENT_HASH'],
                    'new_hash' => $message['recipient_hash'],
                ],
            ]);
            if (!$db->commit()) {
                throw SifException::unavailable('Recovery commit ambiguous; inspect original, replacement and audit');
            }
            return $replacement + ['original_uuid' => $uuid, 'applied' => true];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private function replacementMessage(array $row): array
    {
        $code = (string) $row['TEMPLATE_CODE'];
        $addresses = self::addresses($code);
        if ($addresses === null || $row['TEMPLATE_VERSION'] !== '1' || $row['RECIPIENT_TYPE'] !== 'EMAIL'
            || !hash_equals(hash('sha256', $addresses[0]), (string) $row['RECIPIENT_HASH'])
            || ($row['UUID_FACTURA'] ?? null) !== null || ($row['UUID_PAYMENT'] ?? null) !== null) {
            throw SifException::conflict('Notification is not a supported historical internal gift notice');
        }
        $p = json_decode((string) $row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($p) || count($p) !== 5
            || !is_int($p['enrollment_id'] ?? null) || $p['enrollment_id'] < 1
            || !self::isUuid($p['uuid_operation'] ?? null)
            || !self::isUuid($p['uuid_entitlement'] ?? null)
            || ($p['bundle_version'] ?? null) !== '2' || ($p['message_code'] ?? null) !== $code) {
            throw SifException::conflict('Historical notification payload not recognized');
        }
        $scope = sprintf('ENT:%s|INSC:%d|MSG:%s', $p['uuid_entitlement'], $p['enrollment_id'], $code);
        $key = 'GIFT_MAIL|' . $scope . '|V1';
        if ($row['IDEMPOTENCY_KEY'] !== $key || $row['CORRELATION_ID'] !== 'UC018-MAIL|' . $scope) {
            throw SifException::conflict('Historical notification key or correlation mismatch');
        }
        return [
            'idempotency_key' => self::replacementKey($key),
            'template_code' => $code,
            'template_version' => '1',
            'recipient_type' => 'EMAIL',
            'recipient_hash' => hash('sha256', $addresses[1]),
            'payload' => $p,
            'correlation_id' => $row['CORRELATION_ID'],
        ];
    }

    private static function isUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) === 1;
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $s = $db->prepare($sql);
        if (!$s || !$s->execute($params)) {
            throw SifException::unavailable('Historical notification lookup failed');
        }
        $rows = $s->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($s->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('Historical notification fetch failed');
        }
        return $rows;
    }

    private function rollback(\PDO $db): void
    {
        if (!$db->rollBack()) {
            throw SifException::unavailable('Historical preview rollback not acknowledged');
        }
    }
}
