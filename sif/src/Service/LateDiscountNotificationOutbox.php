<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Durable UC-090 notification INTENT only, never an authorization or sender.
 * Use in the SAME SIF transaction as the trusted choice/terminal journal write.
 * The future dispatcher must independently verify the recipient/representation,
 * channel and consent; no private contact details are persisted in this table.
 */
final class LateDiscountNotificationOutbox
{
    /**
     * @return array{event_key:string,event_type:string,status:string,reused:bool}
     */
    public function enqueue(\PDO $db, string $caseId, string $eventType): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 outbox requires caller-owned transaction.');
        }
        if (preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $caseId) !== 1
            || !in_array($eventType, ['CHOICE_REQUESTED', 'CHOICE_RECORDED', 'SETTLEMENT_VERIFIED'], true)) {
            throw new \InvalidArgumentException('UC090 outbox invalid case or event.');
        }
        $choice = $this->one($db,
            'SELECT CASE_ID,SOURCE_FINGERPRINT,STATUS,CHOICE_OPTION,CHOICE_REQUEST_ID,'
            . 'CHOICE_PAYLOAD_HASH,CHOICE_EVIDENCE_HASH,AVAILABLE_SURPLUS_CENTS '
            . 'FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE', $caseId);
        if ($choice === null || ($choice['CASE_ID'] ?? null) !== $caseId
            || !self::sha($choice['SOURCE_FINGERPRINT'] ?? null)
            || !self::positiveCents($choice['AVAILABLE_SURPLUS_CENTS'] ?? null)
            || !in_array($choice['STATUS'] ?? null,
                ['AWAITING_CHOICE', 'CHOICE_RECORDED_PENDING_SETTLEMENT'], true)) {
            throw new \DomainException('UC090 outbox lacks a frozen choice case.');
        }
        $evidenceHash = $choice['SOURCE_FINGERPRINT'];
        if ($eventType !== 'CHOICE_REQUESTED') {
            if (($choice['STATUS'] ?? null) !== 'CHOICE_RECORDED_PENDING_SETTLEMENT'
                || !in_array($choice['CHOICE_OPTION'] ?? null, ['REFUND', 'CREDIT_BALANCE'], true)
                || !self::sha($choice['CHOICE_PAYLOAD_HASH'] ?? null)
                || !self::sha($choice['CHOICE_EVIDENCE_HASH'] ?? null)
                || !is_string($choice['CHOICE_REQUEST_ID'] ?? null)
                || strlen($choice['CHOICE_REQUEST_ID']) < 8) {
                throw new \DomainException('UC090 outbox cannot announce an unverified choice.');
            }
            $evidenceHash = $choice['CHOICE_PAYLOAD_HASH'];
        }
        if ($eventType === 'SETTLEMENT_VERIFIED') {
            $terminal = $this->one($db,
                'SELECT CASE_ID,STATUS,CHOICE_PAYLOAD_HASH,SOURCE_FINGERPRINT,'
                . 'CHOICE_OPTION,AMOUNT_CENTS,CERTIFICATE_HASH,CERTIFICATE_JSON '
                . 'FROM uc090_canonical_outcome WHERE CASE_ID=? LIMIT 2 FOR UPDATE', $caseId);
            if ($terminal === null || ($terminal['CASE_ID'] ?? null) !== $caseId
                || ($terminal['STATUS'] ?? null) !== 'CANONICAL_EFFECTS_RECORDED'
                || ($terminal['CHOICE_PAYLOAD_HASH'] ?? null) !== $choice['CHOICE_PAYLOAD_HASH']
                || ($terminal['SOURCE_FINGERPRINT'] ?? null) !== $choice['SOURCE_FINGERPRINT']
                || ($terminal['CHOICE_OPTION'] ?? null) !== $choice['CHOICE_OPTION']
                || (string)($terminal['AMOUNT_CENTS'] ?? '') !== (string)$choice['AVAILABLE_SURPLUS_CENTS']
                || !self::sha($terminal['CERTIFICATE_HASH'] ?? null)
                || !is_string($terminal['CERTIFICATE_JSON'] ?? null)
                || strlen($terminal['CERTIFICATE_JSON']) > 262144
                || !hash_equals($terminal['CERTIFICATE_HASH'], hash('sha256', $terminal['CERTIFICATE_JSON']))) {
                throw new \DomainException('UC090 outbox refuses unconfirmed or changed settlement.');
            }
            try {
                $certificate = json_decode($terminal['CERTIFICATE_JSON'], true, 24, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new \DomainException('UC090 outbox rejects invalid canonical certificate.', 0, $e);
            }
            if (!is_array($certificate)
                || ($certificate['case_id'] ?? null) !== $caseId
                || ($certificate['choice'] ?? null) !== $choice['CHOICE_OPTION']
                || (string)($certificate['amount_cents'] ?? '') !== (string)$choice['AVAILABLE_SURPLUS_CENTS']) {
                throw new \DomainException('UC090 outbox canonical certificate is not bound to choice.');
            }
            $evidenceHash = $terminal['CERTIFICATE_HASH'];
        }
        $eventKey = hash('sha256', 'UC090|NOTIFY|' . $caseId . '|' . $eventType);
        $stored = $this->one($db,
            'SELECT EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS '
            . 'FROM uc090_notification_outbox WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE', $eventKey);
        if ($eventType === 'CHOICE_REQUESTED'
            && $choice['STATUS'] !== 'AWAITING_CHOICE' && $stored === null) {
            throw new \DomainException('UC090 cannot invite an already-decided payer.');
        }
        if ($stored !== null) {
            if (($stored['EVENT_KEY'] ?? null) !== $eventKey
                || ($stored['CASE_ID'] ?? null) !== $caseId
                || ($stored['EVENT_TYPE'] ?? null) !== $eventType
                || !hash_equals((string)($stored['EVIDENCE_HASH'] ?? ''), $evidenceHash)
                || !in_array($stored['STATUS'] ?? null, ['PENDING', 'SENDING', 'SENT', 'REVIEW_REQUIRED'], true)) {
                throw new \DomainException('UC090 outbox replay differs from immutable source.');
            }
            return ['event_key'=>$eventKey,'event_type'=>$eventType,
                'status'=>$stored['STATUS'],'reused'=>true];
        }
        $stmt = $db->prepare('INSERT INTO uc090_notification_outbox '
            . '(EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS) VALUES (?,?,?,?,' . "'PENDING')");
        if (!$stmt instanceof \PDOStatement
            || !$stmt->execute([$eventKey,$caseId,$eventType,$evidenceHash])
            || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 outbox insert failed; caller must roll back.');
        }
        return ['event_key'=>$eventKey,'event_type'=>$eventType,
            'status'=>'PENDING','reused'=>false];
    }

    private function one(\PDO $db, string $sql, string $key): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$key])) {
            throw new \RuntimeException('UC090 outbox source read failed.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new \DomainException('UC090 outbox source is ambiguous.');
        }
        return $rows[0] ?? null;
    }

    private static function sha(mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1;
    }

    private static function positiveCents(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^[1-9][0-9]{0,11}$/D', (string)$value) === 1;
    }
}
