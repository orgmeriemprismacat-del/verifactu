<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomStageOutbox.php');
require_once PrismaWebLayout::path('inc/Uc111JasomStageSourceInspector.php');

/**
 * UC-111: exclusive, bounded staging outbox claim and terminal disposition.
 * Does NOT resolve personal identity, fiscal snapshots, or perform HTTP.
 * The future worker must resolve authority BEFORE claim and make any PAY
 * request only AFTER the WEB enrollment transaction has committed.
 */
final class Uc111JasomStageOutboxDelivery
{
    private const MAX_ATTEMPTS = 5;

    public static function claim(mysqli $db, int $idInsc): string
    {
        $key = Uc111JasomStageOutbox::idempotencyKey($idInsc);
        // A pending outbox row ALONE is not permission to contact PAY.
        // Read one committed snapshot of the outbox, enrollment, novice
        // decision and matching UC107 receipt BEFORE creating a claim.
        $source = Uc111JasomStageSourceInspector::inspect($db, $idInsc);
        $token = self::uuidV4();
        $stmt = $db->prepare(
            "UPDATE web_sif_integration_outbox SET " .
            "STATUS='PROCESSING',CLAIM_TOKEN=?,ATTEMPTS=ATTEMPTS+1," .
            "UPDATED_AT=UTC_TIMESTAMP(6) " .
            "WHERE IDEMPOTENCY_KEY=? AND SOURCE_KIND='INSCRIPCIO' " .
            "AND EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED' " .
            "AND STATUS='PENDING' AND CLAIM_TOKEN IS NULL AND ACK_RESOURCE_UUID IS NULL " .
            "AND ATTEMPTS<" . self::MAX_ATTEMPTS . ' ' .
            "AND SNAPSHOT_SHA256=? " .
            "AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT<=UTC_TIMESTAMP(6))"
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_CLAIM_UNAVAILABLE');
        try {
            if (!$stmt->bind_param('sss', $token, $key, $source['fingerprint']) || !$stmt->execute()
                || $stmt->affected_rows !== 1) {
                // A different consumer, stale processing claim or exhausted
                // retry count is not permission to resend PAY traffic.
                throw new RuntimeException('UC111_STAGE_CLAIM_UNAVAILABLE');
            }
        } finally { $stmt->close(); }
        // The compare-and-set pins the fingerprint, but an independent WEB
        // row may have changed during the claim. Check the single-source
        // snapshot again while this exact token owns PROCESSING.
        try {
            $again = Uc111JasomStageSourceInspector::inspect($db, $idInsc, 'PROCESSING', $token);
            if (!hash_equals($source['fingerprint'], $again['fingerprint'])
                || $source['idpag'] !== $again['idpag']) {
                throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
            }
        } catch (Throwable $error) {
            // A partially claimed source is uncertain, never retry it blindly.
            try { self::requireReview($db, $idInsc, $token, 'SOURCE_CHANGED'); }
            catch (Throwable $ignored) { /* PROCESSING itself blocks retries. */ }
            throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
        }
        return $token;
    }

    /**
     * Accept only a verified positive response from #1018 PAY stage API.
     * Pin the exact technical intent checked before/after PAY in the ACK CAS;
     * a concurrent outbox edit after the final inspection must not be ACKed.
     */
    public static function acknowledge(
        mysqli $db, int $idInsc, string $claimToken, array $operation, int $expectedIdpag,
        ?string $commercialSnapshotHash = null
    ): void
    {
        self::validateToken($claimToken);
        self::assertSuccessfulStageResult($operation);
        $uuid = $operation['uuid_operation'];
        $key = Uc111JasomStageOutbox::idempotencyKey($idInsc);
        if ($expectedIdpag < 1) throw new RuntimeException('UC111_STAGE_ACK_REVIEW_REQUIRED');
        $sourceId = (string)$idInsc;
        $fingerprint = hash('sha256', 'uc111:stage-intent:v1|' . $sourceId . '|' . $expectedIdpag);
        if ($commercialSnapshotHash!==null && preg_match('/^[a-f0-9]{64}$/D',$commercialSnapshotHash)!==1) {
            throw new RuntimeException('UC111_STAGE_ACK_REVIEW_REQUIRED');
        }
        $stmt = $db->prepare(
            "UPDATE web_sif_integration_outbox SET STATUS='ACKNOWLEDGED', " .
            "ACK_RESOURCE_UUID=?,CLAIM_TOKEN=NULL,LAST_ERROR_CODE=NULL, " .
            "UPDATED_AT=UTC_TIMESTAMP(6) " .
            "WHERE IDEMPOTENCY_KEY=? AND CLAIM_TOKEN=? AND STATUS='PROCESSING' " .
            "AND SOURCE_KIND='INSCRIPCIO' " .
            "AND EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED' " .
            "AND CAST(SOURCE_ID AS BINARY)=? AND CAST(SNAPSHOT_SHA256 AS BINARY)=? " .
            "AND ACK_RESOURCE_UUID IS NULL" .
            ($commercialSnapshotHash===null?'':' AND SHA2(SOURCE_SNAPSHOT_JSON,256)=?')
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_ACK_REVIEW_REQUIRED');
        try {
            $bound=$commercialSnapshotHash===null
                ? $stmt->bind_param('sssss',$uuid,$key,$claimToken,$sourceId,$fingerprint)
                : $stmt->bind_param('ssssss',$uuid,$key,$claimToken,$sourceId,$fingerprint,$commercialSnapshotHash);
            if (!$bound || !$stmt->execute()
                || $stmt->affected_rows !== 1) {
                throw new RuntimeException('UC111_STAGE_ACK_REVIEW_REQUIRED');
            }
        } finally { $stmt->close(); }
    }

    /**
     * Timeout/uncertain remote effect: never automatically roll back
     * the enrolled student or resubmit a new operation. Review required.
     */
    public static function requireReview(mysqli $db, int $idInsc, string $claimToken, string $errorCode): void
    {
        self::validateToken($claimToken);
        if (!in_array($errorCode, [
            'NETWORK_OUTCOME_UNKNOWN', 'PAY_RESULT_UNTRUSTED',
            'TRUSTED_CONTEXT_MISSING', 'SOURCE_CHANGED', 'REMOTE_REJECTED',
        ], true)) {
            throw new RuntimeException('UC111_STAGE_REVIEW_REASON_INVALID');
        }
        $key = Uc111JasomStageOutbox::idempotencyKey($idInsc);
        $stmt = $db->prepare(
            "UPDATE web_sif_integration_outbox SET STATUS='REVIEW_REQUIRED', " .
            "CLAIM_TOKEN=NULL,LAST_ERROR_CODE=?,UPDATED_AT=UTC_TIMESTAMP(6) " .
            "WHERE IDEMPOTENCY_KEY=? AND CLAIM_TOKEN=? AND STATUS='PROCESSING' " .
            "AND SOURCE_KIND='INSCRIPCIO' " .
            "AND EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED' " .
            "AND ACK_RESOURCE_UUID IS NULL"
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_REVIEW_WRITE_FAILED');
        try {
            if (!$stmt->bind_param('sss',$errorCode,$key,$claimToken) || !$stmt->execute()
                || $stmt->affected_rows !== 1) {
                throw new RuntimeException('UC111_STAGE_REVIEW_WRITE_FAILED');
            }
        } finally { $stmt->close(); }
    }

    /** @param array<string,mixed> $result */
    public static function assertSuccessfulStageResult(array $result): void
    {
        if (($result['status'] ?? null) !== 'PENDING_VALIDATION'
            || !is_bool($result['idempotency_reused'] ?? null)
            || !is_string($result['uuid_operation'] ?? null)
            || !is_string($result['uuid_validation'] ?? null)
            || !self::isUuidV4($result['uuid_operation'])
            || !self::isUuidV4($result['uuid_validation'])) {
            throw new RuntimeException('UC111_STAGE_REMOTE_RESULT_UNTRUSTED');
        }
    }

    private static function validateToken(string $token): void
    {
        if (!self::isUuidV4($token)) {
            throw new RuntimeException('UC111_STAGE_CLAIM_TOKEN_INVALID');
        }
    }

    private static function isUuidV4(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid) === 1;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $h = bin2hex($bytes);
        return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);
    }
}
