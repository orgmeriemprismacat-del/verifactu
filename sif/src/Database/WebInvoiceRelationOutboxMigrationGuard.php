<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Read-only compatibility checks for the outbox bootstrap ordering prelude.
 * Historical SQL/hashes and existing invoice/outbox data remain unchanged.
 */
final class WebInvoiceRelationOutboxMigrationGuard
{
    public const MIGRATION = '2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql';
    public const STATIC_PRELUDE = '2026_10_14_000000_prepare_web_invoice_relation_outbox.sql';
    public const HISTORICAL = '2026_10_14_000001_add_web_invoice_relation_outbox.sql';

    public static function handles(string $migrationFile): bool
    {
        return in_array($migrationFile, [self::STATIC_PRELUDE, self::MIGRATION, self::HISTORICAL], true);
    }

    public function assertBefore(\PDO $db, string $migrationFile = self::MIGRATION): void
    {
        if (!self::handles($migrationFile)) {
            throw new \InvalidArgumentException('Unknown WEB outbox bootstrap migration');
        }
        $state = $this->inspect($db, false);
        // The earlier immutable prelude hardcodes this UUID definition. The
        // later dynamic prelude cannot prevent an FK failure in this file.
        // If both children already exist, their CREATEs are no-ops and the
        // existing compatibility checks above qualify the known shape instead.
        $fixedDefinition = match ($migrationFile) {
            self::STATIC_PRELUDE => ['utf8mb4', 'utf8mb4_unicode_ci', 'Static WEB outbox prelude'],
            self::HISTORICAL => ['ascii', 'ascii_bin', 'Historical WEB outbox migration'],
            default => null,
        };
        if ($fixedDefinition !== null && $state['missing_tables'] !== []
            && ($state['parent']['CHARACTER_SET_NAME'] !== $fixedDefinition[0]
                || $state['parent']['COLLATION_NAME'] !== $fixedDefinition[1])) {
            throw new \RuntimeException($fixedDefinition[2].' requires '.$fixedDefinition[0].'/'.$fixedDefinition[1].' parent UUID when a child table is absent; no automatic rewrite is permitted');
        }
    }
    public function assertAfter(\PDO $db): void { $this->inspect($db, true); }

    /** Selected compatibility checks, not complete schema equivalence. */
    private function inspect(\PDO $db, bool $required): array
    {
        $parent = $this->columns($db, 'factura')['UUID_FACTURA'] ?? null;
        if ($this->engine($db, 'factura') !== 'InnoDB' || !is_array($parent)
            || strtolower($parent['COLUMN_TYPE']) !== 'char(36)' || $parent['IS_NULLABLE'] !== 'NO'
            || !is_string($parent['CHARACTER_SET_NAME']) || !preg_match('/^[a-z0-9_]+$/D', $parent['CHARACTER_SET_NAME'])
            || !is_string($parent['COLLATION_NAME']) || !preg_match('/^[a-z0-9_]+$/D', $parent['COLLATION_NAME'])) {
            throw new \RuntimeException('WEB outbox migration requires a known InnoDB factura UUID definition');
        }
        $tables = [
            'web_invoice_relation_outbox' => [
                'UUID_FACTURA'=>['char(36)','NO'], 'STATUS'=>['varchar(24)','NO'],
                'ATTEMPTS'=>['int unsigned','NO'], 'NEXT_ATTEMPT_AT'=>['datetime(6)','NO'],
                'LEASE_TOKEN'=>['char(32)','YES'], 'LEASE_UNTIL'=>['datetime(6)','YES'],
                'LAST_CODE'=>['varchar(80)','YES'], 'CREATED_AT'=>['datetime(6)','NO'],
                'UPDATED_AT'=>['datetime(6)','NO'],
            ],
            'web_invoice_relation_projection_event' => [
                'ID'=>['bigint unsigned','NO'], 'UUID_FACTURA'=>['char(36)','NO'],
                'LEASE_TOKEN'=>['char(32)','NO'], 'ATTEMPT'=>['int unsigned','NO'],
                'RESULT_STATUS'=>['varchar(24)','NO'], 'RESULT_CODE'=>['varchar(80)','NO'],
                'CREATED_AT'=>['datetime(6)','NO'],
            ],
        ];
        $missing = [];
        foreach ($tables as $table => $expected) {
            $engine = $this->engine($db, $table);
            if ($engine === false && !$required) {
                $missing[] = $table;
                continue;
            }
            if ($engine !== 'InnoDB') $this->reject($table);
            $columns = $this->columns($db, $table);
            foreach ($expected as $column => [$type, $nullable]) {
                $actual = $columns[$column] ?? null;
                if (!is_array($actual) || strtolower($actual['COLUMN_TYPE']) !== $type
                    || $actual['IS_NULLABLE'] !== $nullable) $this->reject($table);
            }
            foreach (['CHARACTER_SET_NAME','COLLATION_NAME'] as $property) {
                if ($columns['UUID_FACTURA'][$property] !== $parent[$property]) $this->reject($table);
            }
            if ($columns['LEASE_TOKEN']['CHARACTER_SET_NAME'] !== 'ascii'
                || $columns['LEASE_TOKEN']['COLLATION_NAME'] !== 'ascii_bin') $this->reject($table);
            if ($table === 'web_invoice_relation_projection_event'
                && !str_contains($columns['ID']['EXTRA'], 'auto_increment')) $this->reject($table);
            $this->assertKeys($db, $table);
        }
        return ['parent' => $parent, 'missing_tables' => $missing];
    }

    private function assertKeys(\PDO $db, string $table): void
    {
        $rows=MigrationReadOnlyPdo::rows($db, 'SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
            ORDER BY INDEX_NAME, SEQ_IN_INDEX', [$table]);
        $keys=[];
        foreach ($rows as $row) {
            $keys[$row['INDEX_NAME']]['columns'][]=$row['COLUMN_NAME'];
            $keys[$row['INDEX_NAME']]['unique']=(int)$row['NON_UNIQUE']===0;
        }
        $expected=$table==='web_invoice_relation_outbox'
            ? ['PRIMARY'=>[['UUID_FACTURA'],true], 'idx_web_invoice_relation_outbox_work'=>[['STATUS','NEXT_ATTEMPT_AT','LEASE_UNTIL'],false]]
            : ['PRIMARY'=>[['ID'],true], 'uq_web_invoice_relation_projection_lease'=>[['UUID_FACTURA','LEASE_TOKEN'],true],
                'idx_web_invoice_relation_projection_document'=>[['UUID_FACTURA','ID'],false]];
        foreach ($expected as $key=>[$columns,$unique]) {
            if (($keys[$key]['columns']??null)!==$columns || ($keys[$key]['unique']??null)!==$unique) $this->reject($table);
        }
        $foreign=$table==='web_invoice_relation_outbox'
            ? 'fk_web_invoice_relation_outbox_invoice' : 'fk_web_invoice_relation_projection_event';
        $rows=MigrationReadOnlyPdo::rows($db, 'SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
            (k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
             AND r.TABLE_NAME=k.TABLE_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.CONSTRAINT_NAME=?', [$table,$foreign]);
        if (count($rows)!==1 || $rows[0]['COLUMN_NAME']!=='UUID_FACTURA' || $rows[0]['REFERENCED_TABLE_NAME']!=='factura'
            || $rows[0]['REFERENCED_COLUMN_NAME']!=='UUID_FACTURA' || (int)$rows[0]['SAME_SCHEMA']!==1
            || !in_array($rows[0]['UPDATE_RULE'],['RESTRICT','NO ACTION'],true)
            || !in_array($rows[0]['DELETE_RULE'],['RESTRICT','NO ACTION'],true)) $this->reject($table);
    }

    private function columns(\PDO $db,string $table): array
    {
        $rows=MigrationReadOnlyPdo::rows($db, 'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,CHARACTER_SET_NAME,COLLATION_NAME,EXTRA
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        $columns=[];
        foreach ($rows as $row) $columns[$row['COLUMN_NAME']]=$row;
        return $columns;
    }
    private function engine(\PDO $db,string $table): mixed
    {
        $rows=MigrationReadOnlyPdo::rows($db,
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',
            [$table]);
        if ($rows === []) return false;
        if (count($rows) !== 1 || array_keys($rows[0]) !== ['ENGINE'] || !is_string($rows[0]['ENGINE'])) {
            $this->reject($table);
        }
        return $rows[0]['ENGINE'];
    }
    private function reject(string $table): never
    { throw new \RuntimeException('Existing WEB outbox schema is incompatible: '.$table.'; no automatic rewrite is permitted'); }
}
