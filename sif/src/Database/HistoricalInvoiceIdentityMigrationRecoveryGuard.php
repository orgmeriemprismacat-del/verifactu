<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

/**
 * Recover the immutable UC011 technical identity backfill, never an invoice
 * import. Planning/postflight are SELECT-only. Only MigrationRunner executes
 * the returned SQL and records the complete canonical migration afterwards.
 */
final class HistoricalInvoiceIdentityMigrationRecoveryGuard
{
    public const MIGRATION = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
    public const SOURCE_SHA256 = '04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7';
    private const TABLE = 'historical_invoice_legacy_coverage';
    private const SOURCE = 'HISTORIC_WEB_FACTURES';

    public static function supports(string $migrationFile): bool
    {
        return $migrationFile === self::MIGRATION;
    }

    public function executionSql(\PDO $db, string $file): string
    {
        $raw = $this->source($file);
        $present = $this->qualify($db);
        if (!$present) {
            // Exact immutable CREATE and original INSERT...SELECT. No row has
            // been imported, so the original all-or-nothing INSERT is suitable.
            return $raw;
        }
        if ($this->missing($db) === 0) return 'DO 0';
        // Preserve the canonical projection and LEFT JOIN (including invalid
        // rows); merely omit already-qualified complete source identities.
        // There is deliberately no DISTINCT, IGNORE, UPDATE or REPLACE.
        $start = strpos($raw, 'INSERT INTO historical_invoice_legacy_coverage (');
        $this->require($start !== false, 'canonical INSERT anchor changed');
        $insert = substr($raw, $start);
        $ending = "WHERE fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES';";
        $this->require(str_ends_with(rtrim($insert), $ending), 'canonical INSERT ending changed');
        return substr(rtrim($insert), 0, -1)
            . "\n  AND NOT EXISTS (SELECT 1 FROM historical_invoice_legacy_coverage AS existing_claim\n"
            . "      WHERE existing_claim.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'\n"
            . "        AND existing_claim.SOURCE_ID = fr.SOURCE_ID);";
    }

    /** Closed UC011 technical identity projection in two ordered, recoverable stages.
     * Original source hash is verified; never import or change any fiscal invoice.
     * After the CREATE, recheck physical schema and source rows before INSERT.
     */
    public function executionStatements(\PDO $db, string $file, array $selectedOriginalNames=[]): array
    {
        $raw=$this->source($file);
        if (!$this->qualify($db)) {
            $start=strpos($raw,'CREATE TABLE IF NOT EXISTS historical_invoice_legacy_coverage (');
            $end=strpos($raw,'INSERT INTO historical_invoice_legacy_coverage (');
            $this->require(is_int($start) && is_int($end) && $end>$start,
                'canonical UC011 CREATE and INSERT boundaries changed');
            $create=trim(substr($raw,$start,$end-$start));
            $this->require(str_starts_with($create,'CREATE TABLE IF NOT EXISTS historical_invoice_legacy_coverage (')
                && str_ends_with($create,';') && substr_count($create,';')===1,
                'UC011 one-statement CREATE is not qualified');
            return [$create];
        }
        $next=$this->executionSql($db,$file);
        return $next==='DO 0'?[]:[$next];
    }

    public function assertAfter(\PDO $db, string $file): void
    {
        $this->source($file);
        $this->require($this->qualify($db), 'identity table remains absent');
        $this->require($this->missing($db) === 0, 'technical identity backfill remains incomplete');
    }

    private function source(string $file): string
    {
        $this->require(basename($file) === self::MIGRATION && !is_link($file) && is_file($file),
            'immutable migration source is not qualified');
        $raw = file_get_contents($file);
        $this->require(is_string($raw) && hash_equals(self::SOURCE_SHA256, hash('sha256', $raw)),
            'immutable migration source changed');
        return $raw;
    }

    /** Check the WHOLE candidate/claim set before any missing-only SQL. */
    private function qualify(\PDO $db): bool
    {
        $sources = ['factura', 'fact_rels', 'factura_linia'];
        foreach ($sources as $table) {
            $rows = $this->rows($db, 'SELECT TABLE_TYPE,ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            $this->require($rows === [['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB']],
                'source table engine or kind differs');
        }
        $this->sourceColumns($db);
        (new DirectTriggerMetadataVisibility())->assertForTables($db,
            [...$sources, self::TABLE], true);
        $triggers = $this->rows($db, 'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?', [self::TABLE]);
        $this->require($triggers === [], 'identity target has a trigger; no side effects are qualified');

        $table = $this->rows($db, 'SELECT TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT
            FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [self::TABLE]);
        $present = $table !== [];
        if ($present) {
            $this->require($table === [['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB',
                'TABLE_COLLATION'=>'utf8mb4_unicode_ci','CREATE_OPTIONS'=>'','TABLE_COMMENT'=>'']],
                'identity target table definition differs');
            $this->targetColumns($db);
            $this->targetIndexes($db);
            $this->targetConstraints($db);
        } else {
            $collisions = $this->rows($db, 'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN (?,?,?)', [
                'chk_historical_invoice_legacy_source_type','chk_historical_invoice_legacy_source_id',
                'fk_historical_invoice_legacy_factura']);
            $this->require($collisions === [], 'identity constraint name collision');
        }

        // Reuse the existing functional classifier. Partial-table state and
        // unclaimed-source counts are expected during recovery; every OTHER
        // blocker still fails before CREATE/INSERT. The runner owns ledger
        // source/hash validation; a partial unregistered table is not adopted.
        $preflight = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        $this->require(($preflight['ok'] ?? null) === true && ($preflight['read_only'] ?? null) === true
            && in_array($preflight['schema_state'] ?? null,
                ['NOT_APPLIED','PARTIAL_TABLE_WITHOUT_LEDGER','APPLIED'], true),
            'canonical legacy identity preflight state is not qualified');
        $counts = $preflight['blocking_group_counts'] ?? null;
        $this->require(is_array($counts) && !array_is_list($counts) && $counts !== [],
            'canonical legacy identity counts are not qualified');
        foreach ($counts as $name=>$count) {
            $this->require(is_int($count) && $count >= 0, 'canonical identity count is not qualified');
            if ($name !== 'unclaimed_legacy_sources') {
                $this->require($count === 0, 'canonical legacy identity preflight has blocking groups');
            }
        }
        // The original preflight uses the DB's collation in several joins.
        // A technical identity must match literal bytes as well: no casing,
        // padding or UUID/idempotency representation may be silently adopted.
        $this->require($this->count($db, "SELECT COUNT(*) FROM fact_rels AS fr
            LEFT JOIN factura AS f ON f.UUID_FACTURA=fr.UUID_FACTURA
            WHERE UPPER(TRIM(fr.SOURCE_TYPE))='HISTORIC_WEB_FACTURES'
              AND (CAST(fr.SOURCE_TYPE AS BINARY)<>CAST('HISTORIC_WEB_FACTURES' AS BINARY)
                OR CAST(fr.RELATION_TYPE AS BINARY)<>CAST('HISTORIC_LINK' AS BINARY)
                OR f.UUID_FACTURA IS NULL
                OR CAST(fr.UUID_FACTURA AS BINARY)<>CAST(f.UUID_FACTURA AS BINARY)
                OR CAST(f.ESTAT_FACTURA AS BINARY)<>CAST('HISTORICAL' AS BINARY)
                OR CAST(f.SOURCE_CHANNEL AS BINARY)<>CAST('MIGRACIO' AS BINARY))") === 0,
            'source identity literal bytes differ');
        if ($present) {
            $this->require($this->count($db, "SELECT COUNT(*) FROM historical_invoice_legacy_coverage AS claim
                WHERE CAST(claim.SOURCE_TYPE AS BINARY)<>CAST('HISTORIC_WEB_FACTURES' AS BINARY)
                  OR NOT EXISTS (SELECT 1 FROM fact_rels AS fr
                    INNER JOIN factura AS f ON f.UUID_FACTURA=fr.UUID_FACTURA
                    WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                      AND fr.SOURCE_ID=claim.SOURCE_ID
                      AND CAST(fr.UUID_FACTURA AS BINARY)=CAST(claim.UUID_FACTURA AS BINARY)
                      AND CAST(f.UUID_FACTURA AS BINARY)=CAST(claim.UUID_FACTURA AS BINARY)
                      AND CAST(f.IDEMPOTENCY_KEY AS BINARY)=CAST(claim.IDEMPOTENCY_KEY AS BINARY))") === 0,
                'existing technical identity differs; review without overwrite');
        }
        return $present;
    }

    private function sourceColumns(\PDO $db): void
    {
        $expected = [
            'factura'=>[
                'UUID_FACTURA'=>['char(36)','NO'], 'IDEMPOTENCY_KEY'=>['varchar(100)','NO'],
                'ESTAT_FACTURA'=>['varchar(20)','NO'], 'SOURCE_CHANNEL'=>['varchar(30)','NO'],
            ],
            'fact_rels'=>[
                'UUID_FACTURA'=>['char(36)','NO'], 'SOURCE_TYPE'=>['varchar(30)','NO'],
                'SOURCE_ID'=>['bigint','YES'], 'RELATION_TYPE'=>['varchar(30)','NO'],
            ],
            'factura_linia'=>['UUID_FACTURA'=>['char(36)','NO'], 'SOURCE_TYPE'=>['varchar(30)','YES']],
        ];
        foreach ($expected as $table=>$columns) {
            $rows = $this->rows($db, 'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA,
                GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            $byName = [];
            foreach ($rows as $row) {
                $this->require(is_string($row['COLUMN_NAME'] ?? null), 'source column metadata is not qualified');
                $this->require(!isset($byName[$row['COLUMN_NAME']]), 'duplicate source column metadata');
                $byName[$row['COLUMN_NAME']] = $row;
            }
            foreach ($columns as $name=>[$type,$nullable]) {
                $row = $byName[$name] ?? [];
                $this->require(($row['COLUMN_TYPE'] ?? null) === $type && ($row['IS_NULLABLE'] ?? null) === $nullable
                    && ($row['EXTRA'] ?? null) === '' && ($row['GENERATION_EXPRESSION'] ?? null) === ''
                    && ($row['CHARACTER_SET_NAME'] ?? null) === ($type === 'bigint' ? null : 'utf8mb4')
                    && ($row['COLLATION_NAME'] ?? null) === ($type === 'bigint' ? null : 'utf8mb4_unicode_ci'),
                    'source identity column definition differs');
            }
        }
        $indexes = $this->rows($db, "SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,
            COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='factura' AND NON_UNIQUE=0
            ORDER BY INDEX_NAME,SEQ_IN_INDEX");
        $groups = [];
        foreach ($indexes as $index) $groups[$index['INDEX_NAME']][] = $index;
        foreach (['UUID_FACTURA','IDEMPOTENCY_KEY'] as $name) {
            $ready = false;
            foreach ($groups as $parts) {
                if (count($parts) === 1 && $parts[0]['COLUMN_NAME'] === $name
                    && (int)$parts[0]['NON_UNIQUE'] === 0 && (int)$parts[0]['SEQ_IN_INDEX'] === 1
                    && $parts[0]['SUB_PART'] === null && $parts[0]['COLLATION'] === 'A'
                    && $parts[0]['INDEX_TYPE'] === 'BTREE' && $parts[0]['IS_VISIBLE'] === 'YES'
                    && $parts[0]['EXPRESSION'] === null) $ready = true;
            }
            $this->require($ready, 'source identity unique key differs');
        }
    }

    private function targetColumns(\PDO $db): void
    {
        $rows = $this->rows($db, 'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
            GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME,ORDINAL_POSITION,COLUMN_COMMENT
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', [self::TABLE]);
        $definitions = [
            ['ID','bigint','NO',null,'auto_increment',null,null],
            ['SOURCE_TYPE','varchar(30)','NO',null,'','utf8mb4','utf8mb4_unicode_ci'],
            ['SOURCE_ID','bigint','NO',null,'',null,null],
            ['UUID_FACTURA','char(36)','NO',null,'','utf8mb4','utf8mb4_unicode_ci'],
            ['IDEMPOTENCY_KEY','varchar(100)','NO',null,'','utf8mb4','utf8mb4_unicode_ci'],
            ['CREATED_AT','datetime','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED',null,null],
        ];
        $this->require(count($rows) === count($definitions), 'identity column set differs');
        foreach ($definitions as $ordinal=>[$name,$type,$nullable,$default,$extra,$charset,$collation]) {
            $row = $rows[$ordinal];
            $this->require($row['COLUMN_NAME'] === $name && $row['COLUMN_TYPE'] === $type
                && $row['IS_NULLABLE'] === $nullable && $row['COLUMN_DEFAULT'] === $default
                && $row['EXTRA'] === $extra && $row['GENERATION_EXPRESSION'] === ''
                && $row['CHARACTER_SET_NAME'] === $charset && $row['COLLATION_NAME'] === $collation
                && (int)$row['ORDINAL_POSITION'] === $ordinal+1 && $row['COLUMN_COMMENT'] === '',
                'identity column definition differs');
        }
    }

    private function targetIndexes(\PDO $db): void
    {
        $rows = $this->rows($db, 'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,
            COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX', [self::TABLE]);
        $expected = ['PRIMARY'=>['ID'], 'uq_historical_invoice_legacy_source'=>['SOURCE_TYPE','SOURCE_ID'],
            'uq_historical_invoice_legacy_uuid'=>['UUID_FACTURA'],
            'uq_historical_invoice_legacy_idempotency'=>['IDEMPOTENCY_KEY']];
        $actual = [];
        foreach ($rows as $row) {
            $name = $row['INDEX_NAME']; $seq = (int)$row['SEQ_IN_INDEX'];
            $this->require(($expected[$name][$seq-1] ?? null) === $row['COLUMN_NAME']
                && !isset($actual[$name][$seq-1]) && (int)$row['NON_UNIQUE'] === 0
                && $row['SUB_PART'] === null && $row['COLLATION'] === 'A' && $row['INDEX_TYPE'] === 'BTREE'
                && $row['IS_VISIBLE'] === 'YES' && $row['EXPRESSION'] === null
                && $row['INDEX_COMMENT'] === '' && $row['PACKED'] === null, 'identity index definition differs');
            $actual[$name][$seq-1] = $row['COLUMN_NAME'];
        }
        ksort($actual); ksort($expected);
        $this->require($actual === $expected, 'identity index set differs');
    }

    private function targetConstraints(\PDO $db): void
    {
        $rows = $this->rows($db, 'SELECT t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=?', [self::TABLE]);
        $expected = ['PRIMARY'=>'PRIMARY KEY','uq_historical_invoice_legacy_source'=>'UNIQUE',
            'uq_historical_invoice_legacy_uuid'=>'UNIQUE','uq_historical_invoice_legacy_idempotency'=>'UNIQUE',
            'fk_historical_invoice_legacy_factura'=>'FOREIGN KEY',
            'chk_historical_invoice_legacy_source_type'=>'CHECK','chk_historical_invoice_legacy_source_id'=>'CHECK'];
        $checks = [
            // MySQL returns exactly these quote representations for this
            // SHA-bound literal; never fold case or rewrite literal contents.
            'chk_historical_invoice_legacy_source_type'=>[
                "(`SOURCE_TYPE` = _utf8mb4'HISTORIC_WEB_FACTURES')", "(`SOURCE_TYPE` = 'HISTORIC_WEB_FACTURES')",
                "(`SOURCE_TYPE` = _utf8mb4\\'HISTORIC_WEB_FACTURES\\')", "(`SOURCE_TYPE` = \\'HISTORIC_WEB_FACTURES\\')"],
            'chk_historical_invoice_legacy_source_id'=>['(`SOURCE_ID` > 0)'],
        ];
        $actual = [];
        foreach ($rows as $row) {
            $name = $row['CONSTRAINT_NAME'];
            $this->require(!isset($actual[$name]) && ($expected[$name] ?? null) === $row['CONSTRAINT_TYPE'],
                'identity constraint set differs');
            $this->require($row['ENFORCED'] === 'YES' && (isset($checks[$name])
                ? in_array($row['CHECK_CLAUSE'], $checks[$name], true) : $row['CHECK_CLAUSE'] === null),
                'identity constraint definition differs');
            $actual[$name] = $row['CONSTRAINT_TYPE'];
        }
        ksort($actual); ksort($expected);
        $this->require($actual === $expected, 'identity constraint set differs');
        $foreign = $this->rows($db, 'SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,
            k.REFERENCED_COLUMN_NAME,(k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,
            r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL', [self::TABLE]);
        $this->require(count($foreign) === 1 && $foreign[0]['CONSTRAINT_NAME'] === 'fk_historical_invoice_legacy_factura'
            && $foreign[0]['COLUMN_NAME'] === 'UUID_FACTURA' && $foreign[0]['REFERENCED_TABLE_NAME'] === 'factura'
            && $foreign[0]['REFERENCED_COLUMN_NAME'] === 'UUID_FACTURA' && (int)$foreign[0]['SAME_SCHEMA'] === 1
            && in_array($foreign[0]['UPDATE_RULE'], ['RESTRICT','NO ACTION'], true)
            && in_array($foreign[0]['DELETE_RULE'], ['RESTRICT','NO ACTION'], true), 'identity foreign key differs');
    }

    private function missing(\PDO $db): int
    {
        return $this->count($db, "SELECT COUNT(*) FROM fact_rels AS fr
            WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
              AND NOT EXISTS (SELECT 1 FROM historical_invoice_legacy_coverage AS claim
                WHERE claim.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND claim.SOURCE_ID=fr.SOURCE_ID)");
    }

    private function rows(\PDO $db, string $sql, array $params=[]): array
    {
        $query = $db->prepare($sql);
        $this->require($query instanceof \PDOStatement && $query->execute($params) === true, 'identity metadata query failed');
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
        // Silent drivers can return plausible metadata but an unsuccessful
        // SQLSTATE. A recovery planner must fail closed, not emit DDL.
        $this->require($query->errorCode() === '00000', 'identity metadata SQLSTATE is not qualified');
        $this->require(is_array($rows) && array_is_list($rows), 'identity metadata result is not qualified');
        foreach ($rows as $row) $this->require(is_array($row), 'identity metadata row is not qualified');
        return $rows;
    }

    private function count(\PDO $db, string $sql): int
    {
        $rows = $this->rows($db, $sql);
        $this->require(count($rows) === 1 && array_keys($rows[0]) === ['COUNT(*)'], 'identity count shape is not qualified');
        $value = $rows[0]['COUNT(*)'];
        $this->require((is_int($value) && $value >= 0)
            || (is_string($value) && preg_match('/^(0|[1-9][0-9]{0,17})$/D', $value) === 1), 'identity count is not qualified');
        return (int)$value;
    }

    private function require(bool $ok, string $message): void
    {
        if (!$ok) throw new \RuntimeException('UC011 technical identity recovery blocked: '.$message);
    }
}
