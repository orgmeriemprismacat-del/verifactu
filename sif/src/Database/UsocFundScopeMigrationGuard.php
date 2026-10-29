<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Preserve the immutable fund-scope migration while binding its two new UUID
 * columns to the existing invoice UUID collation. No existing column, table
 * default or business row is changed. Only MigrationRunner records its ledger.
 */
final class UsocFundScopeMigrationGuard
{
    public const MIGRATION = '2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql';
    public const SOURCE_SHA256 = '2c9399f1c5ef8d39164e82acd2c1ef202bebb429b1bdd8f4b4a44a1cff9f31d2';
    private const TABLE = 'enrollment_fund_movement';
    private const COLUMNS = ['SOURCE_UUID_FACTURA', 'DESTINATION_UUID_FACTURA'];
    private const FOREIGN_KEYS = [
        'fk_fund_transfer_source_invoice' => 'SOURCE_UUID_FACTURA',
        'fk_fund_transfer_destination_invoice' => 'DESTINATION_UUID_FACTURA',
    ];
    private const CHECK = 'chk_fund_transfer_invoice_scope';
    private const COLLATIONS = ['utf8mb4_unicode_ci', 'utf8mb4_0900_ai_ci'];

    /** Read-only preflight and SQL preparation. Never writes a migration ledger. */
    public function executionSql(\PDO $db, string $file): string
    {
        if (basename($file) !== self::MIGRATION
            || !hash_equals(self::SOURCE_SHA256, (string) hash_file('sha256', $file))) {
            $this->reject('immutable migration source changed');
        }
        [$parent, $columns] = $this->base($db);
        $present = array_intersect(self::COLUMNS, array_keys($columns));
        if ($present !== []) {
            if (count($present) !== 2) $this->reject('partial UUID scope columns');
            // Resume only an exact completed ALTER after a process interruption.
            // The canonical runner owns the subsequent ledger record.
            $this->assertAfter($db);
            return 'DO 0';
        }
        $names = array_merge(array_keys(self::FOREIGN_KEYS), [self::CHECK]);
        $q = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN (?,?,?)');
        $q->execute($names);
        if ((int) $q->fetchColumn() !== 0) $this->reject('constraint name collision');
        $q = $db->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME IN (?,?)');
        $q->execute([self::TABLE, ...array_keys(self::FOREIGN_KEYS)]);
        if ((int) $q->fetchColumn() !== 0) $this->reject('index name collision');
        $count = 0;
        $sql = preg_replace_callback(
            '/ADD COLUMN (SOURCE_UUID_FACTURA|DESTINATION_UUID_FACTURA) CHAR\(36\) NULL/',
            static fn (array $m): string => 'ADD COLUMN '.$m[1]
                .' CHAR(36) CHARACTER SET utf8mb4 COLLATE '.$parent['COLLATION_NAME'].' NULL',
            (string) file_get_contents($file), -1, $count
        );
        if ($count !== 2 || !is_string($sql)) $this->reject('canonical UUID declarations changed');
        return $sql;
    }

    public function assertAfter(\PDO $db): void
    {
        [$parent, $columns] = $this->base($db);
        foreach (self::COLUMNS as $name) {
            $column = $columns[$name] ?? null;
            if (!is_array($column) || !$this->uuid($column, 'YES')
                || $column['COLLATION_NAME'] !== $parent['COLLATION_NAME']) {
                $this->reject('UUID scope column definition differs');
            }
        }
        $q = $db->prepare('SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,
            k.REFERENCED_COLUMN_NAME,(k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,
            r.UPDATE_RULE,r.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME
             AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=?
              AND (k.COLUMN_NAME IN (?,?) OR k.CONSTRAINT_NAME IN (?,?))');
        $q->execute([self::TABLE, ...self::COLUMNS, ...array_keys(self::FOREIGN_KEYS)]);
        $foreign = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($foreign) !== 2) $this->reject('UUID scope foreign keys differ');
        foreach ($foreign as $row) {
            if ((self::FOREIGN_KEYS[$row['CONSTRAINT_NAME']] ?? null) !== $row['COLUMN_NAME']
                || $row['REFERENCED_TABLE_NAME'] !== 'factura'
                || $row['REFERENCED_COLUMN_NAME'] !== 'UUID_FACTURA' || (int) $row['SAME_SCHEMA'] !== 1
                || !in_array($row['UPDATE_RULE'], ['RESTRICT','NO ACTION'], true)
                || !in_array($row['DELETE_RULE'], ['RESTRICT','NO ACTION'], true)) {
                $this->reject('UUID scope foreign key target or action differs');
            }
        }
        $q = $db->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,
            COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME IN (?,?)');
        $q->execute([self::TABLE, ...array_keys(self::FOREIGN_KEYS)]);
        $indexes = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($indexes) !== 2) $this->reject('UUID scope indexes differ');
        foreach ($indexes as $index) {
            if ((self::FOREIGN_KEYS[$index['INDEX_NAME']] ?? null) !== $index['COLUMN_NAME']
                || (int) $index['NON_UNIQUE'] !== 1 || (int) $index['SEQ_IN_INDEX'] !== 1
                || $index['SUB_PART'] !== null || $index['COLLATION'] !== 'A'
                || $index['INDEX_TYPE'] !== 'BTREE' || $index['IS_VISIBLE'] !== 'YES'
                || $index['EXPRESSION'] !== null) $this->reject('UUID scope index definition differs');
        }
        $q = $db->prepare('SELECT c.CHECK_CLAUSE,t.ENFORCED FROM information_schema.TABLE_CONSTRAINTS t
            JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_NAME=?
              AND t.CONSTRAINT_TYPE=\'CHECK\'');
        $q->execute([self::TABLE, self::CHECK]);
        $checks = $q->fetchAll(\PDO::FETCH_ASSOC);
        $expected = "(((SOURCE_UUID_FACTURA is null) and (DESTINATION_UUID_FACTURA is null))"
            ." or ((MOVEMENT_TYPE = 'INTERNAL_TRANSFER') and (SOURCE_UUID_FACTURA is not null)"
            ." and (DESTINATION_UUID_FACTURA is not null)))";
        if (count($checks) !== 1 || $checks[0]['ENFORCED'] !== 'YES'
            || $this->clause($checks[0]['CHECK_CLAUSE']) !== $this->clause($expected)) {
            $this->reject('UUID scope CHECK differs or is not enforced');
        }
    }

    private function base(\PDO $db): array
    {
        $q = $db->query('SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (\'factura\',\'enrollment_fund_movement\')');
        $tables = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) $tables[$row['TABLE_NAME']] = $row;
        foreach (['factura', self::TABLE] as $table) {
            if (($tables[$table]['ENGINE'] ?? null) !== 'InnoDB'
                || !in_array($tables[$table]['TABLE_COLLATION'] ?? null, self::COLLATIONS, true)) {
                $this->reject('unknown table engine or default collation');
            }
        }
        $parent = $this->columns($db, 'factura')['UUID_FACTURA'] ?? null;
        $columns = $this->columns($db, self::TABLE);
        if (!is_array($parent) || !$this->uuid($parent, 'NO')) $this->reject('unknown invoice UUID definition');
        $existing = $columns['UUID_FACTURA'] ?? null;
        if (!is_array($existing) || !$this->uuid($existing, 'YES')
            || $existing['COLLATION_NAME'] !== $parent['COLLATION_NAME']) {
            $this->reject('existing fund invoice UUID definition differs');
        }
        $type = $columns['MOVEMENT_TYPE'] ?? [];
        if (strtolower($type['COLUMN_TYPE'] ?? '') !== 'varchar(40)' || ($type['IS_NULLABLE'] ?? null) !== 'NO'
            || ($type['EXTRA'] ?? null) !== '' || ($type['GENERATION_EXPRESSION'] ?? null) !== '') {
            $this->reject('unknown fund movement type definition');
        }
        $q = $db->query('SELECT INDEX_NAME,COLUMN_NAME,SEQ_IN_INDEX,SUB_PART,INDEX_TYPE,IS_VISIBLE,EXPRESSION
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
              AND TABLE_NAME=\'factura\' AND NON_UNIQUE=0 ORDER BY INDEX_NAME,SEQ_IN_INDEX');
        $keys = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $key) $keys[$key['INDEX_NAME']][] = $key;
        $uniqueUuid = false;
        foreach ($keys as $parts) {
            if (count($parts) === 1 && $parts[0]['COLUMN_NAME'] === 'UUID_FACTURA'
                && $parts[0]['SUB_PART'] === null && $parts[0]['INDEX_TYPE'] === 'BTREE'
                && $parts[0]['IS_VISIBLE'] === 'YES' && $parts[0]['EXPRESSION'] === null) $uniqueUuid = true;
        }
        if (!$uniqueUuid) $this->reject('invoice UUID unique key differs');
        return [$parent, $columns];
    }

    private function uuid(array $column, string $nullable): bool
    {
        return strtolower($column['COLUMN_TYPE']) === 'char(36)' && $column['IS_NULLABLE'] === $nullable
            && $column['COLUMN_DEFAULT'] === null && $column['EXTRA'] === ''
            && $column['GENERATION_EXPRESSION'] === '' && $column['CHARACTER_SET_NAME'] === 'utf8mb4'
            && in_array($column['COLLATION_NAME'], self::COLLATIONS, true);
    }

    private function columns(\PDO $db, string $table): array
    {
        $q = $db->prepare('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
            GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $q->execute([$table]); $result = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) $result[$row['COLUMN_NAME']] = $row;
        return $result;
    }

    private function clause(string $value): array
    {
        // This CHECK has one fixed string literal. Compare its bytes exactly;
        // only identifiers/keywords, spacing and a charset introducer OUTSIDE
        // literals may differ in MySQL's metadata serialization.
        $tokens = [];
        for ($offset = 0, $size = strlen($value); $offset < $size;) {
            $byte = $value[$offset];
            if (ctype_space($byte)) { ++$offset; continue; }
            $delimiter = $byte === "'" ? "'" : (substr($value, $offset, 2) === "\\'" ? "\\'" : null);
            if ($delimiter !== null) {
                // INFORMATION_SCHEMA may serialize the boundary quotes as \\'.
                // Unknown content/escapes are REVIEW, never globally stripped.
                $literal = $delimiter.'INTERNAL_TRANSFER'.$delimiter;
                if (substr($value, $offset, strlen($literal)) !== $literal) {
                    $this->reject('unexpected CHECK string literal');
                }
                $tokens[] = ['literal', 'INTERNAL_TRANSFER'];
                $offset += strlen($literal);
                continue;
            }
            if ($byte === '`') {
                $end = strpos($value, '`', $offset + 1);
                if ($end === false) $this->reject('unknown CHECK identifier serialization');
                $identifier = substr($value, $offset + 1, $end - $offset - 1);
                if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $identifier)) {
                    $this->reject('unknown CHECK identifier serialization');
                }
                $tokens[] = ['word', strtolower($identifier)];
                $offset = $end + 1;
                continue;
            }
            if (ctype_alpha($byte) || $byte === '_') {
                $end = $offset + 1;
                while ($end < $size && (ctype_alnum($value[$end]) || $value[$end] === '_')) ++$end;
                $word = strtolower(substr($value, $offset, $end - $offset));
                $next = $end;
                while ($next < $size && ctype_space($value[$next])) ++$next;
                $introducer = $word === '_utf8mb4'
                    && (substr($value, $next, 1) === "'" || substr($value, $next, 2) === "\\'");
                if (!$introducer) $tokens[] = ['word', $word];
                $offset = $end;
                continue;
            }
            // Keep grouping and operators; an unknown serialization is REVIEW.
            if (!str_contains('()=', $byte)) $this->reject('unknown CHECK expression serialization');
            $tokens[] = ['operator', $byte];
            ++$offset;
        }
        return $tokens;
    }

    private function reject(string $reason): never
    { throw new \RuntimeException('UC090 fund UUID scope migration REVIEW: '.$reason); }
}
