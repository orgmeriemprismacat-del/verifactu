<?php
declare(strict_types=1);

/**
 * UC-087: deployment-order preflight for typed student enrollments.
 *
 * Read-only information_schema inspection on the SAME WEB mysqli connection
 * that subsequently acquires UC-107 locks and issues the enrollment INSERT.
 * This is a schema shape check, NOT a migration or an identity verification.
 */
final class Uc087EnrollmentSchemaGuard
{
    /** @return void */
    public static function assertReady(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA " .
            "FROM information_schema.COLUMNS " .
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' " .
            "AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')"
        );
        if ($stmt === false) {
            throw new RuntimeException('UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE');
            }
            $name = null;
            $dataType = null;
            $maxLength = null;
            $nullable = null;
            $extra = null;
            if (!$stmt->bind_result($name, $dataType, $maxLength, $nullable, $extra)) {
                throw new RuntimeException('UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE');
            }
            $columns = [];
            while (($fetched = $stmt->fetch()) === true) {
                if (is_string($name)) {
                    $columns[$name] = [
                        'type' => strtolower((string) $dataType),
                        'length' => is_numeric($maxLength) ? (int) $maxLength : 0,
                        'nullable' => $nullable,
                        'extra' => $extra,
                    ];
                }
            }
            // All metadata rows must end at EOF. false is a failed read,
            // including a failure after three apparently compatible rows.
            if ($fetched !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE');
            }
            self::assertColumns($columns);
        } finally {
            $stmt->close();
        }
    }

    /**
     * Pure metadata validator: DDL is applied separately by an operator.
     * Both newly added classification fields MUST remain nullable because
     * historic inscriptions were created without document classification.
     *
     * @param array<string,array{type:string,length:int,nullable:mixed,extra:mixed}> $columns
     */
    public static function assertColumns(array $columns): void
    {
        // MySQL column identifiers are case-insensitive, unlike PHP array keys.
        $columns = array_change_key_case($columns, CASE_UPPER);
        $id = $columns['DNI'] ?? null;
        $type = $columns['TIPUS_DOCUMENT'] ?? null;
        $issuer = $columns['PAIS_EMISSOR_DOCUMENT'] ?? null;
        if (!is_array($id) || !is_array($type) || !is_array($issuer)
            || ($id['type'] ?? null) !== 'varchar'
            || ($id['length'] ?? 0) < 30
            || ($id['nullable'] ?? null) !== 'NO'
            || ($type['type'] ?? null) !== 'varchar'
            || ($type['length'] ?? 0) < 24
            || ($type['nullable'] ?? null) !== 'YES'
            || !in_array(($issuer['type'] ?? null), ['char', 'varchar'], true)
            || ($issuer['length'] ?? 0) < 2
            || ($issuer['nullable'] ?? null) !== 'YES'
            || !self::isWritableColumn($id)
            || !self::isWritableColumn($type)
            || !self::isWritableColumn($issuer)) {
            throw new RuntimeException('UC087_WEB_SCHEMA_MIGRATION_REQUIRED');
        }
    }

    /** A generated column can look compatible but cannot accept the writer's INSERT. */
    private static function isWritableColumn(array $column): bool
    {
        $extra = $column['extra'] ?? null;
        return is_string($extra) && stripos($extra, 'GENERATED') === false;
    }
}
