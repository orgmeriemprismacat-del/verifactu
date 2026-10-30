<?php
declare(strict_types=1);

/**
 * UC-118/091: fail-closed InnoDB preflight before reserving a group IDPAG.
 * A partial information_schema read is NOT evidence of transactional safety.
 * No DDL, writes, SMTP or reservation are performed here.
 */
final class Uc118GroupStorageEngineGuard
{
    private const REQUIRED_TABLES = [
        'respGrups', 'inscripcions', 'poblacions_validar',
        'group_enrollment_attempts', 'curs', 'preu',
        'descomptes_grup', 'uc091_group_quote_snapshot',
    ];

    public static function assertReady(mysqli $db): void
    {
        $result = $db->query(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN " .
            "('respGrups', 'inscripcions', 'poblacions_validar', 'group_enrollment_attempts', " .
            "'curs', 'preu', 'descomptes_grup', 'uc091_group_quote_snapshot')"
        );
        if (!($result instanceof mysqli_result)) {
            throw new RuntimeException('UC118_GROUP_ENGINE_PREFLIGHT_UNAVAILABLE');
        }
        $seen = [];
        try {
            while (true) {
                $row = $result->fetch_assoc();
                // mysqli_result::fetch_assoc() returns NULL only for clean
                // EOF; FALSE (including errno=0) means the read is incomplete.
                if ($row === null) {
                    break;
                }
                if (!is_array($row)
                    || !is_string($row['TABLE_NAME'] ?? null)
                    || !in_array($row['TABLE_NAME'], self::REQUIRED_TABLES, true)
                    || isset($seen[$row['TABLE_NAME']])
                    || !is_string($row['ENGINE'] ?? null)
                    || strcasecmp($row['ENGINE'], 'InnoDB') !== 0) {
                    throw new RuntimeException('UC118_GROUP_TABLE_ENGINE_INVALID');
                }
                $seen[$row['TABLE_NAME']] = true;
            }
        } finally {
            $result->free();
        }
        if (count($seen) !== count(self::REQUIRED_TABLES)) {
            throw new RuntimeException('UC118_GROUP_TABLE_ENGINE_INVALID');
        }
    }
}
