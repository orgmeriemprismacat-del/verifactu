<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomCommercialPriceSnapshot.php');

/**
 * UC-111 A111-01: durable WEB->SIF staging *intent*, not a fiscal snapshot.
 * Preflight under the existing UC107 academic mutex, before durable IDPAG/SMTP.
 * enqueue() must run on the SAME WEB mysqli business transaction as
 * inscripcions + recent_titulat + UC107 receipt; NEVER call PAY in a lock.
 */
final class Uc111JasomStageOutbox
{
    public const SOURCE_KIND = 'INSCRIPCIO';
    public const EVENT_KIND = 'NOVICE_JASOM_STAGE_REQUESTED';

    public static function idempotencyKey(int $idInsc): string
    {
        if ($idInsc <= 0) {
            throw new RuntimeException('UC111_STAGE_OUTBOX_ID_INVALID');
        }
        return 'UC111|JASOM|INSCRIPCIO:' . $idInsc;
    }

    /**
     * Verify InnoDB, complete canonical column shape and true full-length
     * UNIQUE IDEMPOTENCY_KEY/REQUEST_UUID. A historical WEB schema without
     * the outbox must refuse JASOM before IDPAG or pre-INSERT SMTP.
     */
    public static function assertReady(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES " .
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_sif_integration_outbox'"
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
        try {
            if (!$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($table, $engine) || $stmt->num_rows !== 1
                || $stmt->fetch() !== true || (string)$table !== 'web_sif_integration_outbox'
                || strtoupper((string)$engine) !== 'INNODB') {
                throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
            }
        } finally { $stmt->close(); }

        $stmt = $db->prepare(
            "SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART " .
            "FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() " .
            "AND TABLE_NAME='web_sif_integration_outbox' ORDER BY INDEX_NAME,SEQ_IN_INDEX"
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
        try {
            if (!$stmt->execute() || !$stmt->bind_result($index, $nonUnique, $seq, $column, $prefix)) {
                throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
            }
            $indexes = [];
            while (($fetched = $stmt->fetch()) === true) {
                $indexes[(string)$index][] = [$nonUnique, $seq, $column, $prefix];
            }
            if ($fetched === false) throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
            self::assertUniqueIndexes($indexes);
        } finally { $stmt->close(); }

        // The writer and post-commit worker need the full queue shape.
        // Checking only the initial intent columns would let an old schema
        // pass preflight and then fail at CLAIM/ACK after WEB has committed.
        $stmt = $db->prepare(
            'SELECT REQUEST_UUID,SOURCE_KIND,SOURCE_ID,EVENT_KIND,IDEMPOTENCY_KEY,' .
            'SNAPSHOT_SHA256,STATUS,ATTEMPTS,NEXT_ATTEMPT_AT,CLAIM_TOKEN,' .
            'ACK_RESOURCE_UUID,LAST_ERROR_CODE,CREATED_AT,UPDATED_AT,SOURCE_SNAPSHOT_JSON ' .
            'FROM web_sif_integration_outbox LIMIT 0'
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
        try {
            if (!$stmt->execute()) throw new RuntimeException('UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
        } finally { $stmt->close(); }
    }

    /** @param array<string,list<array{0:mixed,1:mixed,2:mixed,3:mixed}>> $indexes */
    public static function assertUniqueIndexes(array $indexes): void
    {
        $unique = [];
        foreach ($indexes as $columns) {
            // A composite or prefix UNIQUE index does not guarantee the
            // idempotency domain on its own; reject it before the first SMTP.
            if (count($columns) !== 1) continue;
            [$nonUnique, $sequence, $column, $prefix] = $columns[0];
            if ((string)$nonUnique === '0' && (string)$sequence === '1'
                && $prefix === null && is_string($column)) {
                $unique[$column] = true;
            }
        }
        if (!isset($unique['IDEMPOTENCY_KEY']) || !isset($unique['REQUEST_UUID'])) {
            throw new RuntimeException('UC111_STAGE_OUTBOX_UNIQUE_REQUIRED');
        }
    }

    /**
     * The hash is an event-fingerprint ONLY (ID_INSC + IDPAG, no PII).
     * It must never be passed to SIF as the authorized price/tax snapshot.
     * Unique key conflict is an exceptional rollback, not an ACK or replay.
     */
    public static function enqueue(mysqli $db, int $idInsc, int $idpag, ?string $commercialSnapshot = null): void
    {
        $key = self::idempotencyKey($idInsc);
        if ($idpag <= 0) throw new RuntimeException('UC111_STAGE_OUTBOX_ID_INVALID');
        if ($commercialSnapshot!==null) {
            Uc111JasomCommercialPriceSnapshot::read($commercialSnapshot,$idInsc,$idpag);
        }
        $sourceId = (string)$idInsc;
        $uuid = self::uuidV4();
        $kind = self::SOURCE_KIND;
        $event = self::EVENT_KIND;
        $digest = hash('sha256', 'uc111:stage-intent:v1|' . $sourceId . '|' . $idpag);
        $stmt = $db->prepare(
            "INSERT INTO web_sif_integration_outbox " .
            "(REQUEST_UUID,SOURCE_KIND,SOURCE_ID,EVENT_KIND,IDEMPOTENCY_KEY," .
            "SNAPSHOT_SHA256,SOURCE_SNAPSHOT_JSON,STATUS) VALUES (?,?,?,?,?,?,?,'PENDING')"
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_OUTBOX_WRITE_FAILED');
        try {
            if (!$stmt->bind_param('sssssss', $uuid, $kind, $sourceId, $event, $key, $digest, $commercialSnapshot)
                || !$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('UC111_STAGE_OUTBOX_WRITE_FAILED');
            }
        } finally { $stmt->close(); }
    }

    /**
     * A UC107 replay is not evidence of a valid SIF handoff. Verify the
     * committed academic source, its original IDPAG and the durable outbox
     * together before returning the old enrollment receipt. Do not resend PAY.
     */
    public static function assertReplayQueued(mysqli $db, int $idInsc): void
    {
        $key = self::idempotencyKey($idInsc);
        $stmt = $db->prepare(
            'SELECT o.SOURCE_KIND,o.SOURCE_ID,o.EVENT_KIND,o.STATUS,' .
            'o.ACK_RESOURCE_UUID,o.CLAIM_TOKEN,o.ATTEMPTS,o.SNAPSHOT_SHA256,' .
            'i.CURS,i.IDPAG,i.`INSC CURS`,r.VALIDAT,' .
            'receipt.CHANNEL,receipt.STATUS,receipt.IDPAG ' .
            'FROM web_sif_integration_outbox o ' .
            'JOIN inscripcions i ON i.ID=? ' .
            'JOIN recent_titulat r ON r.ID_INSC=i.ID ' .
            'JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID ' .
            'WHERE o.IDEMPOTENCY_KEY=? ' .
            'AND (SELECT COUNT(*) FROM information_schema.TABLES t ' .
            'WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN ' .
            "('inscripcions','recent_titulat','uc107_enrollment_receipt','web_sif_integration_outbox') " .
            "AND UPPER(t.ENGINE)='INNODB')=4 LIMIT 2"
        );
        if ($stmt === false) throw new RuntimeException('UC111_STAGE_OUTBOX_REVIEW_REQUIRED');
        try {
            if (!$stmt->bind_param('is', $idInsc, $key)
                || !$stmt->execute() || !$stmt->store_result()
                || $stmt->num_rows !== 1
                || !$stmt->bind_result($sourceKind, $sourceId, $event, $status,
                    $ack, $claim, $attempts, $digest, $course, $idpag,
                    $enrollmentState, $noviceState, $receiptChannel,
                    $receiptState, $receiptIdpag)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC111_STAGE_OUTBOX_REVIEW_REQUIRED');
            }
            self::assertReplayRow([
                'SOURCE_KIND'=>$sourceKind, 'SOURCE_ID'=>$sourceId,
                'EVENT_KIND'=>$event, 'STATUS'=>$status, 'ACK_RESOURCE_UUID'=>$ack,
                'CLAIM_TOKEN'=>$claim, 'ATTEMPTS'=>$attempts,
                'SNAPSHOT_SHA256'=>$digest, 'COURSE'=>$course, 'IDPAG'=>$idpag,
                'ENROLLMENT_STATUS'=>$enrollmentState, 'NOVICE_STATUS'=>$noviceState,
                'RECEIPT_CHANNEL'=>$receiptChannel, 'RECEIPT_STATUS'=>$receiptState,
                'RECEIPT_IDPAG'=>$receiptIdpag,
            ], $idInsc);
        } finally { $stmt->close(); }
    }

    /**
     * Pure check of a single committed WEB/UC107 source and its queue state.
     * Pending, claimed and acknowledged records have distinct token/ACK rules.
     * A validated or denied novice decision is allowed on an old receipt,
     * but it must not mutate PAY or turn a decision into a balance grant.
     * @param array<string,mixed> $row
     */
    public static function assertReplayRow(array $row, int $idInsc): void
    {
        $refuse = static function (): never {
            throw new RuntimeException('UC111_STAGE_OUTBOX_REVIEW_REQUIRED');
        };
        if ($idInsc <= 0 || ($row['SOURCE_KIND'] ?? null) !== self::SOURCE_KIND
            || ($row['SOURCE_ID'] ?? null) !== (string)$idInsc
            || ($row['EVENT_KIND'] ?? null) !== self::EVENT_KIND
            || ($row['COURSE'] ?? null) !== 'JASOM'
            || !in_array($row['ENROLLMENT_STATUS'] ?? null, [0,1,'0','1'], true)
            || !in_array($row['NOVICE_STATUS'] ?? null, [0,1,2,'0','1','2'], true)
            || ($row['RECEIPT_CHANNEL'] ?? null) !== 'CURS'
            || ($row['RECEIPT_STATUS'] ?? null) !== 'COMMITTED') {
            $refuse();
        }
        $idpag = self::canonicalReplayId($row['IDPAG'] ?? null);
        if ($idpag !== self::canonicalReplayId($row['RECEIPT_IDPAG'] ?? null)
            || !is_string($row['SNAPSHOT_SHA256'] ?? null)
            || !hash_equals(
                hash('sha256', 'uc111:stage-intent:v1|' . $idInsc . '|' . $idpag),
                $row['SNAPSHOT_SHA256']
            )) {
            $refuse();
        }
        $attempts = $row['ATTEMPTS'] ?? null;
        if (!is_int($attempts)
            && !(is_string($attempts) && preg_match('/^(0|[1-5])$/D', $attempts) === 1)) {
            $refuse();
        }
        $attempts = (int)$attempts;
        if ($attempts < 0 || $attempts > 5) $refuse();
        $status = $row['STATUS'] ?? null;
        $ack = $row['ACK_RESOURCE_UUID'] ?? null;
        $claim = $row['CLAIM_TOKEN'] ?? null;
        if ($status === 'PENDING' && $ack === null && $claim === null && $attempts < 5) {
            return;
        }
        if ($status === 'PROCESSING' && $ack === null && $attempts >= 1
            && self::validReplayUuid($claim)) {
            return;
        }
        if ($status === 'ACKNOWLEDGED' && $claim === null && $attempts >= 1
            && self::validReplayUuid($ack)) {
            return;
        }
        $refuse();
    }

    private static function canonicalReplayId(mixed $value): int
    {
        if (is_int($value) && $value > 0) return $value;
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($parsed !== false) return $parsed;
        }
        throw new RuntimeException('UC111_STAGE_OUTBOX_REVIEW_REQUIRED');
    }

    private static function validReplayUuid(mixed $uuid): bool
    {
        return is_string($uuid)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid) === 1;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex,0,8) . '-' . substr($hex,8,4) . '-'
            . substr($hex,12,4) . '-' . substr($hex,16,4) . '-'
            . substr($hex,20,12);
    }
}
