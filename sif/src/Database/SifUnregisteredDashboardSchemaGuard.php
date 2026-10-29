<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Guard a pre-existing, UNREGISTERED SIF dashboard install before the original
 * 2026-10-11 CREATE IF NOT EXISTS is allowed to enter the migration ledger.
 *
 * The 2026-10-28 sif_dev dump has five physically present panel tables with
 * correct columns/indexes but no eight canonical CHECK constraints. The latter
 * are added by a NEW additive migration, never by editing historical files.
 *
 * Any unknown/partial shape stops BEFORE a ledger record is written. This
 * guard has no write operation of its own.
 */
final class SifUnregisteredDashboardSchemaGuard
{
    public const MIGRATION = '2026_10_11_000001_add_sif_panel_dashboard.sql';

    private const INDEXES = [
        'sif_panel_notification' => [
            'PRIMARY' => ['UUID_NOTIFICATION'],
            'uq_sif_panel_notification_event' => ['EVENT_KEY'],
            'idx_sif_panel_notification_feed' => ['STATUS', 'SEVERITY', 'PUBLISHED_AT'],
            'idx_sif_panel_notification_resource' => ['RESOURCE_TYPE', 'RESOURCE_ID'],
            'idx_sif_panel_notification_correlation' => ['CORRELATION_ID'],
        ],
        'sif_panel_notification_target' => [
            'PRIMARY' => ['ID'],
            'uq_sif_panel_target' => ['UUID_NOTIFICATION', 'CHANNEL', 'TARGET_TYPE', 'TARGET_KEY'],
            'idx_sif_panel_target_feed' => ['CHANNEL', 'TARGET_TYPE', 'TARGET_KEY', 'UUID_NOTIFICATION'],
        ],
        'sif_panel_notification_user_state' => [
            'PRIMARY' => ['ID'],
            'uq_sif_panel_user_state' => ['UUID_NOTIFICATION', 'CHANNEL', 'ACTOR_SOURCE', 'ACTOR_ID'],
            'idx_sif_panel_user_unread' => ['CHANNEL', 'ACTOR_SOURCE', 'ACTOR_ID', 'READ_AT'],
        ],
        'sif_dashboard_user_preference' => [
            'PRIMARY' => ['ID'],
            'uq_sif_dashboard_user' => ['ACTOR_SOURCE', 'ACTOR_ID', 'DASHBOARD_CODE'],
        ],
        'sif_dashboard_alert_rule' => [
            'PRIMARY' => ['UUID_RULE'],
            'uq_sif_dashboard_alert_rule_code' => ['RULE_CODE'],
            'idx_sif_dashboard_alert_metric' => ['ENABLED', 'METRIC_CODE'],
        ],
    ];

    // Canonical 2026-10-11 definitions, independently matched to the initial
    // five-table dump metadata. Tuple: type, nullable, default, EXTRA, charset, collation.
    private const COLUMNS = [
        'sif_panel_notification' => [
            'UUID_NOTIFICATION' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'EVENT_KEY' => ['varchar(160)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SOURCE_COMPONENT' => ['varchar(60)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CATEGORY' => ['varchar(50)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SEVERITY' => ['varchar(20)', 'NO', 'INFO', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'STATUS' => ['varchar(20)', 'NO', 'ACTIVE', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'TITLE' => ['varchar(180)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SUMMARY' => ['varchar(500)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'RESOURCE_TYPE' => ['varchar(50)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'RESOURCE_ID' => ['varchar(120)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ROUTE_CODE' => ['varchar(80)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CORRELATION_ID' => ['varchar(120)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'PUBLISHED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'RESOLVED_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'EXPIRES_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
        'sif_panel_notification_target' => [
            'ID' => ['bigint unsigned', 'NO', null, 'auto_increment', null, null],
            'UUID_NOTIFICATION' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CHANNEL' => ['varchar(20)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'TARGET_TYPE' => ['varchar(20)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'TARGET_KEY' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
        ],
        'sif_panel_notification_user_state' => [
            'ID' => ['bigint unsigned', 'NO', null, 'auto_increment', null, null],
            'UUID_NOTIFICATION' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CHANNEL' => ['varchar(20)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ACTOR_SOURCE' => ['varchar(40)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ACTOR_ID' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'READ_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'ACKNOWLEDGED_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'DISMISSED_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
        'sif_dashboard_user_preference' => [
            'ID' => ['bigint unsigned', 'NO', null, 'auto_increment', null, null],
            'ACTOR_SOURCE' => ['varchar(40)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ACTOR_ID' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'DASHBOARD_CODE' => ['varchar(60)', 'NO', 'SIF_MAIN', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SETTINGS_JSON' => ['json', 'NO', null, '', null, null],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
        'sif_dashboard_alert_rule' => [
            'UUID_RULE' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'RULE_CODE' => ['varchar(80)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'METRIC_CODE' => ['varchar(80)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'COMPARISON_OPERATOR' => ['varchar(4)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'THRESHOLD_VALUE' => ['decimal(18,4)', 'NO', null, '', null, null],
            'WINDOW_MINUTES' => ['int unsigned', 'NO', '15', '', null, null],
            'SEVERITY' => ['varchar(20)', 'NO', 'HIGH', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ENABLED' => ['tinyint(1)', 'NO', '0', '', null, null],
            'COOLDOWN_MINUTES' => ['int unsigned', 'NO', '60', '', null, null],
            'CREATED_BY' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'UPDATED_BY' => ['varchar(120)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
    ];

    public function assertBefore(\PDO $db): void
    {
        $names = array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        $statement = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)"
        );
        $statement->execute($names);
        $engineByTable = $statement->fetchAll(\PDO::FETCH_KEY_PAIR);

        // Fresh install: the original CREATE statement supplies all 5 tables.
        if ($engineByTable === []) {
            return;
        }
        if (count($engineByTable) !== count($names)) {
            throw new \RuntimeException('SIF dashboard is partially installed; reconcile manually before migration');
        }
        $this->assertTriggerVisibility($db);
        foreach ($names as $name) {
            if (strcasecmp((string) ($engineByTable[$name] ?? ''), 'InnoDB') !== 0) {
                throw new \RuntimeException('SIF dashboard table is not InnoDB: ' . $name);
            }
            $this->assertColumns($db, $name, self::COLUMNS[$name]);
            $this->assertIndexes($db, $name, self::INDEXES[$name]);
        }
        $this->assertForeignKeys($db);
        $this->assertTriggersAbsent($db);
        // The DEV source had no CHECKs. If another environment has an
        // unregistered, divergent set, stop; never silently treat it as applied.
        $query = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in)
               AND CONSTRAINT_TYPE='CHECK'"
        );
        $query->execute($names);
        if ((int) $query->fetchColumn() !== 0) {
            throw new \RuntimeException('Unregistered SIF dashboard has CHECKs requiring manual clause reconciliation');
        }
        $invalid = [
            "SELECT COUNT(*) FROM sif_panel_notification WHERE
              SEVERITY NOT IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')
              OR STATUS NOT IN ('ACTIVE','RESOLVED','WITHDRAWN')",
            "SELECT COUNT(*) FROM sif_panel_notification_target WHERE
              CHANNEL NOT IN ('SIF_PANEL','INTRANET')
              OR TARGET_TYPE NOT IN ('USER','ROLE','ALL')
              OR (TARGET_TYPE='ALL' AND TARGET_KEY<>'*')",
            "SELECT COUNT(*) FROM sif_panel_notification_user_state
              WHERE CHANNEL NOT IN ('SIF_PANEL','INTRANET')",
            "SELECT COUNT(*) FROM sif_dashboard_alert_rule WHERE
              COMPARISON_OPERATOR NOT IN ('>','>=','<','<=','=','!=')
              OR SEVERITY NOT IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')",
        ];
        foreach ($invalid as $sql) {
            if ((int) $db->query($sql)->fetchColumn() !== 0) {
                throw new \RuntimeException('Pre-existing SIF dashboard contains invalid rows');
            }
        }
    }

    private function assertColumns(\PDO $db, string $table, array $expected): void
    {
        $s = $db->prepare(
            'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
                    CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION'
        );
        $s->execute([$table]);
        $actual = $s->fetchAll(\PDO::FETCH_ASSOC);
        if (array_column($actual, 'COLUMN_NAME') !== array_keys($expected)) {
            throw new \RuntimeException('Dashboard column names/order drift: ' . $table);
        }
        foreach ($actual as $column) {
            [$type, $nullable, $default, $extra, $charset, $collation] = $expected[$column['COLUMN_NAME']];
            foreach (['COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA',
                'CHARACTER_SET_NAME','COLLATION_NAME','GENERATION_EXPRESSION'] as $property) {
                if (!array_key_exists($property, $column)) {
                    throw new \RuntimeException('Dashboard column metadata missing: ' . $table);
                }
            }
            if ($this->columnType($column['COLUMN_TYPE']) !== $this->columnType($type)
                || $column['IS_NULLABLE'] !== $nullable
                || !$this->sameDefault($column['COLUMN_DEFAULT'], $default)
                || $this->columnExtra($column['EXTRA'], $default) !== $extra
                || $column['CHARACTER_SET_NAME'] !== $charset
                || $column['COLLATION_NAME'] !== $collation
                || $column['GENERATION_EXPRESSION'] !== ''
            ) {
                throw new \RuntimeException('Dashboard column definition drift: ' . $table . '.' . $column['COLUMN_NAME']);
            }
        }
    }

    /** Ignore integer display width only; storage type/range and unsigned remain exact. */
    private function columnType(mixed $value): ?string
    {
        if (!is_string($value)) return null;
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
        $value = preg_replace(['/\s*\(\s*/', '/\s*,\s*/', '/\s*\)/'], ['(', ',', ')'], $value) ?? '';
        if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?( unsigned)?$/D', $value, $match) === 1) {
            return $match[1] . ($match[2] ?? '');
        }
        return $value;
    }

    private function sameDefault(mixed $actual, ?string $expected): bool
    {
        if ($expected === 'CURRENT_TIMESTAMP(6)') {
            return is_string($actual)
                && preg_match('/^current_timestamp\s*\(\s*6\s*\)$/iD', $actual) === 1;
        }
        return $actual === $expected;
    }

    /** DEFAULT_GENERATED is a MySQL metadata marker, not another default or effect. */
    private function columnExtra(mixed $value, ?string $default): ?string
    {
        if (!is_string($value)) return null;
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
        if ($default === 'CURRENT_TIMESTAMP(6)') {
            if (substr_count($value, 'default_generated') > 1) return null;
            $value = trim(preg_replace('/\bdefault_generated\b/', '', $value) ?? '');
        }
        $value = preg_replace('/current_timestamp\s*\(\s*6\s*\)/', 'CURRENT_TIMESTAMP(6)', $value) ?? '';
        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    private function assertForeignKeys(\PDO $db): void
    {
        $names = array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        $statement = $db->prepare(
            "SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,
                    k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
                    (BINARY k.REFERENCED_TABLE_SCHEMA=BINARY DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME
              AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
             WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME IN ($in)
               AND k.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION"
        );
        $statement->execute($names);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            if ((int) ($row['SAME_SCHEMA'] ?? 0) !== 1
                || !in_array($row['UPDATE_RULE'] ?? null, ['RESTRICT','NO ACTION'], true)
                || !in_array($row['DELETE_RULE'] ?? null, ['RESTRICT','NO ACTION'], true)
                || (int) ($row['ORDINAL_POSITION'] ?? 0) !== 1
            ) {
                throw new \RuntimeException('Pre-existing SIF dashboard foreign-key scope/rule drift');
            }
            $actual[] = [$row['TABLE_NAME'], $row['CONSTRAINT_NAME'], $row['COLUMN_NAME'],
                $row['REFERENCED_TABLE_NAME'], $row['REFERENCED_COLUMN_NAME']];
        }
        $expected = [
            ['sif_panel_notification_target','fk_sif_panel_target_notification',
                'UUID_NOTIFICATION','sif_panel_notification','UUID_NOTIFICATION'],
            ['sif_panel_notification_user_state','fk_sif_panel_user_state_notification',
                'UUID_NOTIFICATION','sif_panel_notification','UUID_NOTIFICATION'],
        ];
        if ($actual !== $expected) {
            throw new \RuntimeException('Pre-existing SIF dashboard foreign-key drift');
        }
    }

    private function assertIndexes(\PDO $db, string $table, array $expected): void
    {
        $s = $db->prepare(
            'SELECT INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART,INDEX_TYPE,
                    COLLATION,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX'
        );
        $s->execute([$table]);
        $found = [];
        foreach ($s->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $indexName = (string) $row['INDEX_NAME'];
            $shouldBeUnique = $indexName === 'PRIMARY' || str_starts_with($indexName, 'uq_');
            if (((int) $row['NON_UNIQUE'] === 0) !== $shouldBeUnique) {
                throw new \RuntimeException('Dashboard index uniqueness drift: ' . $table);
            }
            if (!array_key_exists('SUB_PART', $row) || $row['SUB_PART'] !== null
                || ($row['INDEX_TYPE'] ?? null) !== 'BTREE' || ($row['COLLATION'] ?? null) !== 'A'
                || ($row['IS_VISIBLE'] ?? null) !== 'YES'
                || !array_key_exists('EXPRESSION', $row) || $row['EXPRESSION'] !== null
                || (int) ($row['SEQ_IN_INDEX'] ?? 0) !== count($found[$indexName] ?? []) + 1
            ) {
                throw new \RuntimeException('Dashboard index physical definition drift: ' . $table);
            }
            $found[$indexName][] = $row['COLUMN_NAME'];
        }
        ksort($found);
        ksort($expected);
        if ($found !== $expected) {
            throw new \RuntimeException('Dashboard index structure drift: ' . $table);
        }
    }

    private function assertTriggersAbsent(\PDO $db): void
    {
        $names = array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        $statement = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($in)"
        );
        $statement->execute($names);
        if ((int) $statement->fetchColumn() !== 0) {
            throw new \RuntimeException('Unregistered SIF dashboard has unexpected triggers');
        }
    }

    /**
     * information_schema.TRIGGERS hides objects without TRIGGER privilege.
     * Qualify direct grants for this authenticated account only. Role-only or
     * unusual account spellings remain REVIEW instead of proving absence.
     */
    private function assertTriggerVisibility(\PDO $db): void
    {
        $account = $db->query('SELECT CURRENT_USER()')->fetchColumn();
        $at = is_string($account) ? strrpos($account, '@') : false;
        $username = $at === false ? '' : substr($account, 0, $at);
        $host = $at === false ? '' : substr($account, $at + 1);
        if (preg_match('/^[a-zA-Z0-9_.-]+$/D', $username) !== 1
            || preg_match('/^[a-zA-Z0-9_.:%-]+$/D', $host) !== 1
        ) {
            throw new \RuntimeException('SIF dashboard trigger visibility is not qualified for this account');
        }
        // This supported account alphabet contains no SQL quote or escape.
        $grantee = "'" . $username . "'@'" . $host . "'";
        $partialRevokes = $db->query('SELECT @@partial_revokes')->fetchColumn();
        if (!in_array($partialRevokes, [0, 1, '0', '1'], true)) {
            throw new \RuntimeException('SIF dashboard trigger visibility cannot qualify partial revokes');
        }
        $names = array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        $statement = $db->prepare(
            "SELECT 'GLOBAL' AS GRANT_SCOPE,NULL AS TABLE_NAME
               FROM information_schema.USER_PRIVILEGES
              WHERE BINARY GRANTEE=BINARY ? AND PRIVILEGE_TYPE='TRIGGER'
             UNION ALL
             SELECT 'SCHEMA' AS GRANT_SCOPE,NULL AS TABLE_NAME
               FROM information_schema.SCHEMA_PRIVILEGES
              WHERE BINARY GRANTEE=BINARY ? AND BINARY TABLE_SCHEMA=BINARY DATABASE() AND PRIVILEGE_TYPE='TRIGGER'
             UNION ALL
             SELECT 'TABLE' AS GRANT_SCOPE,TABLE_NAME
               FROM information_schema.TABLE_PRIVILEGES
              WHERE BINARY GRANTEE=BINARY ? AND BINARY TABLE_SCHEMA=BINARY DATABASE() AND TABLE_NAME IN ($in)
                AND PRIVILEGE_TYPE='TRIGGER'"
        );
        $statement->execute(array_merge([$grantee, $grantee, $grantee], $names));
        $covered = [];
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (($row['GRANT_SCOPE'] ?? null) === 'SCHEMA'
                || (($row['GRANT_SCOPE'] ?? null) === 'GLOBAL' && (int) $partialRevokes === 0)
            ) return;
            if (($row['GRANT_SCOPE'] ?? null) === 'TABLE'
                && in_array($row['TABLE_NAME'] ?? null, $names, true)
            ) $covered[$row['TABLE_NAME']] = true;
        }
        if (count($covered) !== count($names)) {
            throw new \RuntimeException('SIF dashboard trigger visibility requires direct TRIGGER grants for all five tables');
        }
    }
}
