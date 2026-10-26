<?php
declare(strict_types=1);
namespace Prisma\Sif\Database;

/** Shared SELECT-only physical contract for preflight and runtime. */
final class UsocValidationSerializationSchemaInspector
{
    public function inspect(\PDO $db): array
    {
        $index = $db->query(
            "SELECT NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'usoc_validation_decision'
               AND INDEX_NAME = 'uq_usoc_validation_active_inscription'
             ORDER BY SEQ_IN_INDEX"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $column = $db->query(
            "SELECT EXTRA, GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'usoc_validation_decision'
               AND COLUMN_NAME = 'ACTIVE_ID_INSC'"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $indexReady = count($index) === 1
            && (int) ($index[0]['NON_UNIQUE'] ?? 1) === 0
            && (int) ($index[0]['SEQ_IN_INDEX'] ?? 0) === 1
            && (string) ($index[0]['COLUMN_NAME'] ?? '') === 'ACTIVE_ID_INSC';
        $expression = count($column) === 1
            ? strtolower((string) preg_replace('/[\\s`()]/', '', (string) ($column[0]['GENERATION_EXPRESSION'] ?? '')))
            : '';
        // MySQL 8.4 INFORMATION_SCHEMA escapes literal quotes even though
        // SHOW CREATE TABLE reports the same generated expression unescaped.
        // Only presentation changes: the complete expression still must match.
        $expression = str_replace("\\'", "'", $expression);
        $expression = (string) preg_replace("/_(?:utf8mb4|utf8mb3|utf8|latin1)(?=')/i", '', $expression);
        $columnReady = count($column) === 1
            && stripos((string) ($column[0]['EXTRA'] ?? ''), 'STORED GENERATED') !== false
            && $expression === "casewhenstate='requested'thenid_inscelsenullend";
        return [
            'index_present' => $index !== [],
            'column_present' => $column !== [],
            'index_ready' => $indexReady,
            'column_ready' => $columnReady,
            'ready' => $indexReady && $columnReady,
        ];
    }
}
