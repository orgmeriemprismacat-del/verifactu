<?php

declare(strict_types=1);

/**
 * UC-111 A111-01: read a single, committed WEB source snapshot before a PAY
 * staging claim. Does not supply fiscal prices, party identity or PAY access.
 * A single InnoDB SELECT keeps the link/receipt/outbox observation coherent.
 */
final class Uc111JasomStageSourceInspector
{
    /**
     * @return array{fingerprint:string,idpag:int}
     */
    public static function inspect(
        mysqli $db,
        int $idInsc,
        string $expectedStatus = 'PENDING',
        ?string $expectedClaimToken = null
    ): array {
        if ($idInsc < 1 || !in_array($expectedStatus, ['PENDING', 'PROCESSING'], true)) {
            throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
        }
        if (($expectedStatus === 'PENDING' && $expectedClaimToken !== null)
            || ($expectedStatus === 'PROCESSING'
                && (!is_string($expectedClaimToken)
                    || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $expectedClaimToken) !== 1))) {
            throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
        }
        $key = Uc111JasomStageOutbox::idempotencyKey($idInsc);
        $stmt = $db->prepare(
            'SELECT o.SOURCE_KIND,o.SOURCE_ID,o.EVENT_KIND,o.SNAPSHOT_SHA256,' .
            'o.STATUS,o.CLAIM_TOKEN,o.ACK_RESOURCE_UUID,o.ATTEMPTS,' .
            'i.CURS,i.IDPAG,i.`INSC CURS`,r.VALIDAT,' .
            'receipt.CHANNEL,receipt.STATUS,receipt.IDPAG ' .
            'FROM web_sif_integration_outbox o ' .
            'JOIN inscripcions i ON i.ID=? ' .
            'JOIN recent_titulat r ON r.ID_INSC=i.ID ' .
            'JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID ' .
            'WHERE o.IDEMPOTENCY_KEY=? ' .
            "AND (SELECT COUNT(*) FROM information_schema.TABLES t " .
            "WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN " .
            "('inscripcions','recent_titulat','uc107_enrollment_receipt','web_sif_integration_outbox') " .
            "AND UPPER(t.ENGINE)='INNODB')=4 LIMIT 2"
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
        }
        try {
            if (!$stmt->bind_param('is', $idInsc, $key)
                || !$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
                || !$stmt->bind_result($kind,$sourceId,$event,$digest,$status,$claim,$ack,
                    $attempts,$course,$idpag,$enrollmentStatus,$noviceStatus,
                    $receiptChannel,$receiptStatus,$receiptIdpag)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
            }
            return self::verify([
                'kind'=>$kind, 'source_id'=>$sourceId, 'event'=>$event,
                'digest'=>$digest, 'status'=>$status, 'claim'=>$claim, 'ack'=>$ack,
                'attempts'=>$attempts, 'course'=>$course, 'idpag'=>$idpag,
                'enrollment_status'=>$enrollmentStatus, 'novice_status'=>$noviceStatus,
                'receipt_channel'=>$receiptChannel, 'receipt_status'=>$receiptStatus,
                'receipt_idpag'=>$receiptIdpag,
            ], $idInsc, $expectedStatus, $expectedClaimToken);
        } finally {
            $stmt->close();
        }
    }

    /**
     * Pure fail-closed policy over exactly one relational result.
     * @param array<string,mixed> $row
     * @return array{fingerprint:string,idpag:int}
     */
    public static function verify(
        array $row,
        int $idInsc,
        string $expectedStatus,
        ?string $expectedClaimToken
    ): array {
        $invalid = static function (): never {
            throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
        };
        if ($idInsc <= 0 || !in_array($expectedStatus, ['PENDING','PROCESSING'], true)) $invalid();
        if (($row['kind'] ?? null) !== Uc111JasomStageOutbox::SOURCE_KIND
            || ($row['source_id'] ?? null) !== (string)$idInsc
            || ($row['event'] ?? null) !== Uc111JasomStageOutbox::EVENT_KIND
            || ($row['course'] ?? null) !== 'JASOM'
            || !in_array($row['enrollment_status'] ?? null, [0,1,'0','1'], true)
            || !in_array($row['novice_status'] ?? null, [0,'0'], true)
            || ($row['receipt_channel'] ?? null) !== 'CURS'
            || ($row['receipt_status'] ?? null) !== 'COMMITTED') $invalid();
        $idpag = self::positiveId($row['idpag'] ?? null);
        $receiptIdpag = self::positiveId($row['receipt_idpag'] ?? null);
        if ($idpag !== $receiptIdpag) $invalid();
        $expectedDigest = hash('sha256', 'uc111:stage-intent:v1|' . $idInsc . '|' . $idpag);
        if (!is_string($row['digest'] ?? null)
            || !hash_equals($expectedDigest, $row['digest'])) $invalid();
        if (($row['status'] ?? null) !== $expectedStatus || ($row['ack'] ?? null) !== null) $invalid();
        $attempts = $row['attempts'] ?? null;
        if (!(is_int($attempts) || (is_string($attempts) && preg_match('/^(0|[1-9][0-9]*)$/D', $attempts) === 1))) $invalid();
        $attempts = (int)$attempts;
        if ($expectedStatus === 'PENDING') {
            if (($row['claim'] ?? null) !== null || $expectedClaimToken !== null
                || $attempts < 0 || $attempts >= 5) $invalid();
        } else {
            if ($expectedClaimToken === null || ($row['claim'] ?? null) !== $expectedClaimToken
                || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $expectedClaimToken) !== 1
                || $attempts < 1 || $attempts > 5) $invalid();
        }
        return ['fingerprint'=>$expectedDigest, 'idpag'=>$idpag];
    }

    private static function positiveId(mixed $value): int
    {
        if (is_int($value) && $value > 0) return $value;
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) !== false) {
            return (int)$value;
        }
        throw new RuntimeException('UC111_STAGE_SOURCE_REVIEW_REQUIRED');
    }
}
