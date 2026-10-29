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

    private const COLUMNS = [
        'sif_panel_notification' => [
            'UUID_NOTIFICATION','EVENT_KEY','SOURCE_COMPONENT','CATEGORY','SEVERITY',
            'STATUS','TITLE','SUMMARY','RESOURCE_TYPE','RESOURCE_ID','ROUTE_CODE',
            'CORRELATION_ID','PUBLISHED_AT','RESOLVED_AT','EXPIRES_AT','CREATED_AT','UPDATED_AT',
        ],
        'sif_panel_notification_target' => [
            'ID','UUID_NOTIFICATION','CHANNEL','TARGET_TYPE','TARGET_KEY','CREATED_AT',
        ],
        'sif_panel_notification_user_state' => [
            'ID','UUID_NOTIFICATION','CHANNEL','ACTOR_SOURCE','ACTOR_ID','READ_AT',
            'ACKNOWLEDGED_AT','DISMISSED_AT','UPDATED_AT',
        ],
        'sif_dashboard_user_preference' => [
            'ID','ACTOR_SOURCE','ACTOR_ID','DASHBOARD_CODE','SETTINGS_JSON','CREATED_AT','UPDATED_AT',
        ],
        'sif_dashboard_alert_rule' => [
            'UUID_RULE','RULE_CODE','METRIC_CODE','COMPARISON_OPERATOR','THRESHOLD_VALUE',
            'WINDOW_MINUTES','SEVERITY','ENABLED','COOLDOWN_MINUTES','CREATED_BY',
            'UPDATED_BY','CREATED_AT','UPDATED_AT',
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
        foreach ($names as $name) {
            if (strcasecmp((string) ($engineByTable[$name] ?? ''), 'InnoDB') !== 0) {
                throw new \RuntimeException('SIF dashboard table is not InnoDB: ' . $name);
            }
            $this->assertColumns($db, $name, self::COLUMNS[$name]);
            $this->assertIndexes($db, $name, self::INDEXES[$name]);
        }
        $this->assertForeignKeys($db);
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
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION'
        );
        $s->execute([$table]);
        $actual = $s->fetchAll(\PDO::FETCH_COLUMN);
        if ($actual !== $expected) {
            throw new \RuntimeException('Dashboard column names/order drift: ' . $table);
        }
    }

    private function assertForeignKeys(\PDO $db): void
    {
        $rows = $db->query(
            "SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME IN ('sif_panel_notification_target',
                                  'sif_panel_notification_user_state')
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            $actual[$row['TABLE_NAME'] . '.' . $row['COLUMN_NAME']] =
                $row['REFERENCED_TABLE_NAME'] . '.' . $row['REFERENCED_COLUMN_NAME'];
        }
        ksort($actual);
        $expected = [
            'sif_panel_notification_target.UUID_NOTIFICATION'
                => 'sif_panel_notification.UUID_NOTIFICATION',
            'sif_panel_notification_user_state.UUID_NOTIFICATION'
                => 'sif_panel_notification.UUID_NOTIFICATION',
        ];
        ksort($expected);
        if ($actual !== $expected) {
            throw new \RuntimeException('Pre-existing SIF dashboard foreign-key drift');
        }
    }

    private function assertIndexes(\PDO $db, string $table, array $expected): void
    {
        $s = $db->prepare(
            'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS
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
            $found[$indexName][] = $row['COLUMN_NAME'];
        }
        ksort($found);
        ksort($expected);
        if ($found !== $expected) {
            throw new \RuntimeException('Dashboard index structure drift: ' . $table);
        }
    }
}
