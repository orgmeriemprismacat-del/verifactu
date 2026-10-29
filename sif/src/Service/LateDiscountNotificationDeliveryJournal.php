<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 delivery claim and provider-acceptance ACK. No SMTP or economic side effects.
 * The caller owns and commits/rolls back the SIF transaction. There is only ONE
 * automatic claim: an unknown provider outcome must be reconciled, not resent.
 * Both closures MUST be internal, server-owned readers; never accept browser
 * booleans, a Secretariat role alone, or an unverified recipient as evidence.
 */
final class LateDiscountNotificationDeliveryJournal
{
    /**
     * @param \Closure(\PDO,array):array $authorizeRecipient Lock-verified payer or representative and channel.
     * @param \Closure(\PDO,array):array $verifyProviderAck Provider-side acceptance, not inbox delivery.
     */
    public function __construct(
        private \Closure $authorizeRecipient,
        private \Closure $verifyProviderAck
    ) {}

    public function claim(\PDO $db, string $caseId, string $eventType, string $leaseToken): array
    {
        self::transaction($db);
        self::caseToken($caseId);
        self::eventType($eventType);
        if (!self::hex($leaseToken, 32)) {
            throw new \InvalidArgumentException('UC090 worker lease must be unpredictable 128-bit hex.');
        }
        // Same lock order as the producer: choice -> canonical outcome -> outbox.
        $source = $this->source($db, $caseId, $eventType);
        $key = self::eventKey($caseId, $eventType);
        $row = $this->one($db,
            'SELECT EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS,ATTEMPTS,LEASE_TOKEN,'
            . 'RECIPIENT_HASH,AUTHORIZATION_HASH,PROVIDER_ACK_HASH,DELIVERY_LEASE_HASH FROM uc090_notification_outbox '
            . 'WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE', $key);
        $this->assertIdentity($row, $key, $caseId, $eventType, $source['hash']);
        $status = $row['STATUS'];
        if ($status === 'SENT') {
            return self::result($key, 'SENT', false, 'ALREADY_ACCEPTED');
        }
        if ($status === 'SENDING' || $status === 'REVIEW_REQUIRED') {
            return self::result($key, $status, false, 'MANUAL_RECONCILIATION_REQUIRED');
        }
        if ($status !== 'PENDING' || (string) $row['ATTEMPTS'] !== '0'
            || $row['LEASE_TOKEN'] !== null || $row['PROVIDER_ACK_HASH'] !== null
            || $row['DELIVERY_LEASE_HASH'] !== null
            || $row['RECIPIENT_HASH'] !== null || $row['AUTHORIZATION_HASH'] !== null) {
            throw new \DomainException('UC090 notification claim history is inconsistent.');
        }
        if ($eventType === 'CHOICE_REQUESTED' && !$source['invitation_current']) {
            $stmt = $db->prepare("UPDATE uc090_notification_outbox SET STATUS='REVIEW_REQUIRED', "
                . "LAST_CODE='OBSOLETE_INVITATION' WHERE EVENT_KEY=? AND STATUS='PENDING'");
            self::write($stmt, [$key]);
            return self::result($key, 'REVIEW_REQUIRED', false, 'OBSOLETE_INVITATION');
        }
        $proof = ($this->authorizeRecipient)($db, [
            'case_id'=>$caseId, 'event_type'=>$eventType, 'event_key'=>$key,
            'source_fingerprint'=>$source['hash'], 'payer_party_key'=>$source['payer'],
        ]);
        if (!is_array($proof) || ($proof['verified'] ?? null) !== true
            || ($proof['delivery_authorized'] ?? null) !== true
            || ($proof['case_id'] ?? null) !== $caseId
            || ($proof['event_type'] ?? null) !== $eventType
            || ($proof['event_key'] ?? null) !== $key
            || ($proof['source_fingerprint'] ?? null) !== $source['hash']
            || ($proof['payer_party_key'] ?? null) !== $source['payer']
            || !in_array($proof['principal_type'] ?? null, ['PAYER','VERIFIED_REPRESENTATIVE'], true)
            || !in_array($proof['channel'] ?? null, ['SMTP'], true)
            || !self::hex($proof['recipient_hash'] ?? null, 64)
            || !self::hex($proof['authorization_hash'] ?? null, 64)) {
            throw new \DomainException('UC090 notification lacks independent authorized payer destination.');
        }
        $stmt = $db->prepare("UPDATE uc090_notification_outbox SET STATUS='SENDING', "
            . "ATTEMPTS=ATTEMPTS+1,LEASE_TOKEN=?,LEASE_UNTIL=DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 300 SECOND), "
            . "RECIPIENT_HASH=?,AUTHORIZATION_HASH=?,DELIVERY_LEASE_HASH=?,LAST_CODE='CLAIMED' "
            . 'WHERE EVENT_KEY=? AND STATUS=\'PENDING\' AND ATTEMPTS=0 '
            . 'AND NEXT_ATTEMPT_AT<=UTC_TIMESTAMP(6)');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([
            $leaseToken, $proof['recipient_hash'], $proof['authorization_hash'], hash('sha256',$leaseToken), $key,
        ])) {
            throw new \RuntimeException('UC090 delivery claim SQL failed.');
        }
        if ($stmt->rowCount() === 0) return self::result($key, 'PENDING', false, 'NOT_DUE_OR_RACED');
        if ($stmt->rowCount() !== 1) throw new \DomainException('UC090 delivery claim was not unique.');
        return self::result($key, 'SENDING', true, 'CLAIMED', [
            'lease_token'=>$leaseToken,
            'recipient_hash'=>$proof['recipient_hash'],
            'authorization_hash'=>$proof['authorization_hash'],
            'provider_idempotency_key'=>$key,
        ]);
    }

    public function acknowledge(\PDO $db, string $caseId, string $eventType, string $leaseToken): array
    {
        self::transaction($db);
        self::caseToken($caseId);
        self::eventType($eventType);
        if (!self::hex($leaseToken, 32)) throw new \InvalidArgumentException('UC090 delivery lease invalid.');
        $source = $this->source($db, $caseId, $eventType);
        $key = self::eventKey($caseId, $eventType);
        $row = $this->one($db,
            'SELECT EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS,ATTEMPTS,LEASE_TOKEN,'
            . 'RECIPIENT_HASH,AUTHORIZATION_HASH,PROVIDER_ACK_HASH,DELIVERY_LEASE_HASH FROM uc090_notification_outbox '
            . 'WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE', $key);
        $this->assertIdentity($row, $key, $caseId, $eventType, $source['hash']);
        if (!in_array($row['STATUS'], ['SENDING','SENT'], true)
            || (string) $row['ATTEMPTS'] !== '1'
            || !self::hex($row['RECIPIENT_HASH'], 64)
            || !self::hex($row['AUTHORIZATION_HASH'], 64)
            || !is_string($row['DELIVERY_LEASE_HASH'])
            || !hash_equals($row['DELIVERY_LEASE_HASH'], hash('sha256',$leaseToken))) {
            throw new \DomainException('UC090 provider ACK not bound to one claimed delivery.');
        }
        if ($row['STATUS'] === 'SENDING' && $row['LEASE_TOKEN'] !== $leaseToken) {
            throw new \DomainException('UC090 provider ACK lease mismatch.');
        }
        $proof = ($this->verifyProviderAck)($db, [
            'case_id'=>$caseId, 'event_type'=>$eventType, 'event_key'=>$key,
            'source_fingerprint'=>$source['hash'], 'lease_token'=>$leaseToken,
            'recipient_hash'=>$row['RECIPIENT_HASH'],
            'authorization_hash'=>$row['AUTHORIZATION_HASH'],
        ]);
        foreach (['case_id'=>$caseId,'event_type'=>$eventType,'event_key'=>$key,
            'source_fingerprint'=>$source['hash'],'lease_token'=>$leaseToken,
            'recipient_hash'=>$row['RECIPIENT_HASH'],
            'authorization_hash'=>$row['AUTHORIZATION_HASH']] as $field=>$expected) {
            if (!is_array($proof) || ($proof[$field] ?? null) !== $expected) {
                throw new \DomainException('UC090 provider proof does not match delivery attempt.');
            }
        }
        if (($proof['provider_accepted'] ?? null) !== true
            || ($proof['provider_idempotency_key'] ?? null) !== $key
            || !self::hex($proof['provider_ack_hash'] ?? null, 64)) {
            throw new \DomainException('UC090 external provider acceptance not verified.');
        }
        if ($row['STATUS'] === 'SENT') {
            if (!hash_equals((string)$row['PROVIDER_ACK_HASH'], $proof['provider_ack_hash'])) {
                throw new \DomainException('UC090 delivered ACK replay differs.');
            }
            return self::result($key, 'SENT', false, 'ACK_REUSED');
        }
        $stmt=$db->prepare("UPDATE uc090_notification_outbox SET STATUS='SENT', "
            . "PROVIDER_ACK_HASH=?,SENT_AT=UTC_TIMESTAMP(6),LEASE_TOKEN=NULL,LEASE_UNTIL=NULL, "
            . "LAST_CODE='CHANNEL_ACCEPTED' WHERE EVENT_KEY=? AND STATUS='SENDING' AND LEASE_TOKEN=?");
        self::write($stmt, [$proof['provider_ack_hash'],$key,$leaseToken]);
        return self::result($key, 'SENT', false, 'CHANNEL_ACCEPTED');
    }

    private function source(\PDO $db, string $case, string $type): array
    {
        $c = $this->one($db,
            'SELECT CASE_ID,SOURCE_FINGERPRINT,PAYER_PARTY_KEY,STATUS,CHOICE_PAYLOAD_HASH,'
            . 'CHOICE_OPTION,CHOICE_EVIDENCE_HASH,CHOICE_REQUEST_ID,'
            . 'AVAILABLE_SURPLUS_CENTS FROM uc090_late_discount_choice '
            . 'WHERE CASE_ID=? LIMIT 2 FOR UPDATE', $case);
        if (!is_array($c) || $c['CASE_ID'] !== $case
            || !self::hex($c['SOURCE_FINGERPRINT'] ?? null, 64)
            || !is_string($c['PAYER_PARTY_KEY'] ?? null)
            || !preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $c['PAYER_PARTY_KEY'])
            || !in_array($c['STATUS'] ?? null, ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'], true)
            || !preg_match('/^[1-9][0-9]{0,11}$/D', (string)($c['AVAILABLE_SURPLUS_CENTS'] ?? ''))) {
            throw new \DomainException('UC090 notification has no authoritative frozen payer choice.');
        }
        $hash = $c['SOURCE_FINGERPRINT'];
        if ($type !== 'CHOICE_REQUESTED') {
            if ($c['STATUS'] !== 'CHOICE_RECORDED_PENDING_SETTLEMENT'
                || !in_array($c['CHOICE_OPTION'] ?? null, ['REFUND','CREDIT_BALANCE'], true)
                || !self::hex($c['CHOICE_EVIDENCE_HASH'] ?? null, 64)
                || !is_string($c['CHOICE_REQUEST_ID'] ?? null)
                || strlen($c['CHOICE_REQUEST_ID']) < 8
                || !self::hex($c['CHOICE_PAYLOAD_HASH'] ?? null, 64)) {
                throw new \DomainException('UC090 notification cannot announce missing choice.');
            }
            $hash=$c['CHOICE_PAYLOAD_HASH'];
        }
        if ($type === 'SETTLEMENT_VERIFIED') {
            $terminal=$this->one($db,
                'SELECT CASE_ID,STATUS,SOURCE_FINGERPRINT,CHOICE_PAYLOAD_HASH,'
                . 'CHOICE_OPTION,AMOUNT_CENTS,'
                . 'CERTIFICATE_HASH,CERTIFICATE_JSON FROM uc090_canonical_outcome '
                . 'WHERE CASE_ID=? LIMIT 2 FOR UPDATE', $case);
            if (!is_array($terminal) || $terminal['CASE_ID'] !== $case
                || $terminal['STATUS'] !== 'CANONICAL_EFFECTS_RECORDED'
                || $terminal['SOURCE_FINGERPRINT'] !== $c['SOURCE_FINGERPRINT']
                || $terminal['CHOICE_PAYLOAD_HASH'] !== $c['CHOICE_PAYLOAD_HASH']
                || $terminal['CHOICE_OPTION'] !== $c['CHOICE_OPTION']
                || (string)$terminal['AMOUNT_CENTS'] !== (string)$c['AVAILABLE_SURPLUS_CENTS']
                || !self::hex($terminal['CERTIFICATE_HASH'] ?? null, 64)
                || !is_string($terminal['CERTIFICATE_JSON'] ?? null)
                || !hash_equals($terminal['CERTIFICATE_HASH'],hash('sha256',$terminal['CERTIFICATE_JSON']))) {
                throw new \DomainException('UC090 provider completion has no genuine canonical certificate.');
            }
            try {
                $certificate = json_decode($terminal['CERTIFICATE_JSON'], true, 24, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new \DomainException('UC090 canonical delivery certificate JSON invalid.', 0, $e);
            }
            if (!is_array($certificate)
                || ($certificate['case_id'] ?? null) !== $case
                || ($certificate['choice'] ?? null) !== $c['CHOICE_OPTION']
                || (string)($certificate['amount_cents'] ?? '') !== (string)$c['AVAILABLE_SURPLUS_CENTS']) {
                throw new \DomainException('UC090 terminal delivery certificate not bound to choice.');
            }
            $hash=$terminal['CERTIFICATE_HASH'];
        }
        return ['hash'=>$hash, 'payer'=>$c['PAYER_PARTY_KEY'],
            'invitation_current'=>$c['STATUS']==='AWAITING_CHOICE'];
    }

    private function assertIdentity(?array $row,string $key,string $case,string $type,string $hash):void
    {
        if (!is_array($row) || ($row['EVENT_KEY'] ?? null)!==$key
            || ($row['CASE_ID'] ?? null)!==$case
            || ($row['EVENT_TYPE'] ?? null)!==$type
            || !hash_equals((string)($row['EVIDENCE_HASH'] ?? ''), $hash)) {
            throw new \DomainException('UC090 delivery source or immutable event changed.');
        }
    }

    private function one(\PDO $db, string $sql, string $key): ?array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$key])) {
            throw new \RuntimeException('UC090 delivery locked source read failed.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) throw new \DomainException('UC090 delivery source ambiguous.');
        return $rows[0]??null;
    }

    private static function write(\PDOStatement|false $stmt,array $values):void
    {
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($values) || $stmt->rowCount()!==1) {
            throw new \RuntimeException('UC090 delivery write was not confirmed; roll back transaction.');
        }
    }
    private static function eventKey(string $case,string $type):string
    {
        return hash('sha256','UC090|NOTIFY|'.$case.'|'.$type);
    }
    private static function transaction(\PDO $db):void
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 delivery requires caller-owned transaction.');
    }
    private static function caseToken(string $case):void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$case)!==1) {
            throw new \InvalidArgumentException('UC090 delivery case token invalid.');
        }
    }
    private static function eventType(string $type):void
    {
        if (!in_array($type,['CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED'],true)) {
            throw new \InvalidArgumentException('UC090 delivery event kind invalid.');
        }
    }
    private static function hex(mixed $value,int $length):bool
    {
        return is_string($value) && strlen($value)===$length
            && ctype_xdigit($value) && strtolower($value)===$value;
    }
    private static function result(string $key,string $status,bool $send,string $reason,array $more=[]):array
    {
        return ['event_key'=>$key,'status'=>$status,'should_send'=>$send,'reason'=>$reason,
            'financial_effect_authorized'=>false]+$more;
    }
}
