<?php

declare(strict_types=1);

/**
 * UC-111 A111-01: WEB owns the atomic JASOM novice link, not PAY or a callback.
 * Call preflight before UC107 durable STARTED/IDPAG/SMTP and insertPending()
 * inside the SAME WEB transaction that inserts inscripcions and the receipt.
 */
final class Uc111JasomEnrollmentLink
{
    public static function applies(string $course, bool $novice): bool
    {
        return $course === 'JASOM' && $novice;
    }

    public static function assertTransactionalTables(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('inscripcions','recent_titulat')"
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_JASOM_INNODB_REQUIRED');
        }
        try {
            if (!$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($name, $engine)) {
                throw new RuntimeException('UC111_JASOM_INNODB_REQUIRED');
            }
            $tables = [];
            while ($stmt->fetch() === true) {
                $tables[(string) $name] = (string) $engine;
            }
            self::assertTransactionalTableMap($tables);
        } finally {
            $stmt->close();
        }
    }

    /** @param array<string, string> $tables */
    public static function assertTransactionalTableMap(array $tables): void
    {
        if (count($tables) !== 2
            || strtoupper($tables['inscripcions'] ?? '') !== 'INNODB'
            || strtoupper($tables['recent_titulat'] ?? '') !== 'INNODB') {
            throw new RuntimeException('UC111_JASOM_INNODB_REQUIRED');
        }
    }

    /** Invoke only while the writer's business transaction is active. */
    public static function insertPending(mysqli $db, int $enrollmentId): void
    {
        if ($enrollmentId < 1) {
            throw new RuntimeException('UC111_JASOM_ENROLLMENT_ID_INVALID');
        }
        $stmt = $db->prepare(
            'INSERT INTO recent_titulat (ID_INSC, VALIDAT) VALUES (?, 0)'
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_JASOM_LINK_WRITE_FAILED');
        }
        try {
            if (!$stmt->bind_param('i', $enrollmentId) || !$stmt->execute()) {
                throw new RuntimeException('UC111_JASOM_LINK_WRITE_FAILED');
            }
            self::assertExactlyOneWrite($stmt->affected_rows);
        } finally {
            $stmt->close();
        }
    }

    public static function assertExactlyOneWrite(int $affectedRows): void
    {
        if ($affectedRows !== 1) {
            throw new RuntimeException('UC111_JASOM_LINK_WRITE_FAILED');
        }
    }

    /** Never silently reuse an old committed JASOM receipt missing its link. */
    public static function assertReplayLink(mysqli $db, int $enrollmentId): void
    {
        if ($enrollmentId < 1) {
            throw new RuntimeException('UC111_JASOM_REPLAY_REVIEW_REQUIRED');
        }
        $stmt = $db->prepare(
            'SELECT VALIDAT FROM recent_titulat WHERE ID_INSC = ? LIMIT 2'
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_JASOM_REPLAY_REVIEW_REQUIRED');
        }
        try {
            if (!$stmt->bind_param('i', $enrollmentId)
                || !$stmt->execute() || !$stmt->store_result()
                || $stmt->num_rows !== 1 || !$stmt->bind_result($state)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC111_JASOM_REPLAY_REVIEW_REQUIRED');
            }
            self::assertReplayStates([$state]);
        } finally {
            $stmt->close();
        }
    }

    /** @param list<mixed> $states */
    public static function assertReplayStates(array $states): void
    {
        if (count($states) !== 1
            || !in_array($states[0], [0, 1, 2, '0', '1', '2'], true)) {
            throw new RuntimeException('UC111_JASOM_REPLAY_REVIEW_REQUIRED');
        }
    }
}
