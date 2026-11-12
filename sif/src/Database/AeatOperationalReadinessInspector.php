<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Service\FiscalAuditChainVerifier;

/**
 * AEAT runtime readiness, independent of the SIF migration history ledger.
 *
 * Uses schema metadata and a consistent read-only fiscal-chain snapshot.
 * It does not assert that all SIF migrations executed; that remains the
 * responsibility of MigrationRunner::inspect() in deployment auditing.
 * Never sends AEAT requests, registers migrations or mutates fiscal data.
 */
final class AeatOperationalReadinessInspector
{
    /**
     * @return array{policy:string,ready:bool,full_chain_verified:bool,record_count:string}
     */
    public function inspect(\PDO $db, string $environment): array
    {
        $schema = match ($environment) {
            'development' => 'sif_dev',
            'test' => 'sif_test',
            'preproduction' => 'sif_pre',
            'production' => 'factures',
            default => throw new \RuntimeException('AEAT_RUNTIME_ENVIRONMENT_UNRECOGNIZED'),
        };
        if ($db->inTransaction() || $db->query('SELECT DATABASE()')->fetchColumn() !== $schema) {
            throw new \RuntimeException('AEAT_RUNTIME_WRONG_SCHEMA');
        }

        // Prevent a complete history-ledger drift from hiding a missing
        // operational table, column, unique index or foreign key.
        $this->assertReadOnlyRuntimeContract($db);

        // Full GLOBAL scan: predecessor links, each frozen record hash,
        // global sequence and chain state. Never infer global integrity from
        // a matching final hash alone. This transaction cannot mutate data.
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('AEAT_RUNTIME_READ_ONLY_SNAPSHOT_FAILED');
        }
        try {
            $audit = (new FiscalAuditChainVerifier())->verify($db);
            if (!$db->rollBack()) {
                throw new \RuntimeException('AEAT_RUNTIME_READ_ONLY_END_FAILED');
            }
        } catch (\Throwable $error) {
            try { if ($db->inTransaction()) $db->rollBack(); } catch (\Throwable) {}
            throw new \RuntimeException('AEAT_RUNTIME_GLOBAL_CHAIN_NOT_VERIFIED', 0, $error);
        }
        // Empty chain is a legitimate operational idle state but never proof
        // of fiscal history. A nonempty chain must pass the FULL audit.
        $recordCount = $audit['record_count'] ?? null;
        $empty = $recordCount === '0' && ($audit['status'] ?? null) === 'NOT_APPLICABLE';
        $passed = ($audit['status'] ?? null) === 'PASS'
            && ($audit['full_chain_verified'] ?? false) === true;
        if (($audit['complete'] ?? false) !== true
            || ($audit['issue_count'] ?? null) !== '0'
            || (!$empty && !$passed)) {
            throw new \RuntimeException('AEAT_RUNTIME_GLOBAL_CHAIN_NOT_VERIFIED');
        }
        if ($empty) {
            $queued = $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn();
            if (!is_numeric($queued) || (int) $queued !== 0) {
                throw new \RuntimeException('AEAT_RUNTIME_QUEUE_WITHOUT_CHAIN');
            }
        }
        return [
            'policy' => 'AEAT_OPERATIONAL_CONTRACT',
            'ready' => true,
            'full_chain_verified' => $passed,
            'record_count' => (string) $recordCount,
        ];
    }

    private function assertReadOnlyRuntimeContract(\PDO $db): void
    {
        // Verify critical worker tables and their execution-critical fields.
        // The canonical migration inspector still checks the wider schema.
        $required = [
            'factura' => ['UUID_FACTURA', 'TIPUS_FACTURA', 'ESTAT_AEAT'],
            'factura_registres' => ['ID', 'UUID_FACTURA', 'FISCAL_ORDER', 'HASH_FACT',
                'HASH_FACT_ANT', 'PAYLOAD_JSON', 'XML_PAYLOAD', 'AEAT_RESPONSE_JSON',
                'ESTAT_AEAT', 'DATE_SENT'],
            'fiscal_chain_state' => ['ID', 'LAST_FISCAL_ORDER', 'LAST_HASH'],
            'fiscal_queue' => ['ID', 'UUID_FACTURA', 'IDEMPOTENCY_KEY',
                'PAYLOAD_JSON', 'STATUS', 'ATTEMPTS', 'LOCKED_AT', 'CLAIM_TOKEN',
                'NEXT_RETRY_AT', 'SENT_AT', 'LAST_ERROR'],
            'aeat_submission_attempt' => ['ID', 'UUID_ATTEMPT', 'FACTURA_REGISTRE_ID',
                'FISCAL_QUEUE_ID', 'ATTEMPT_NO', 'ENVIRONMENT', 'ENDPOINT_CODE',
                'RELEASE_ID', 'REQUEST_HASH', 'EVIDENCE_ID', 'STATUS',
                'EVIDENCE_RESPONSE_SHA256', 'EVIDENCE_HTTP_STATUS'],
            'aeat_worker_state' => ['ID', 'NEXT_SEND_AT'],
            'sif_version_state' => ['ID', 'ACTIVE_UUID_VERSION', 'LOCK_VERSION'],
            'sif_version' => ['UUID_VERSION', 'STATUS'],
            'sif_declaration' => ['UUID_DECLARATION', 'STATUS'],
            'sif_version_activation' => ['UUID_VERSION'],
        ];
        $tables = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $columns = $db->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($tables) || !is_array($columns)) {
            throw new \RuntimeException('DEV_TEST_RUNTIME_METADATA_UNREADABLE');
        }
        $byTable = [];
        foreach ($columns as $row) {
            if (is_array($row) && is_string($row['TABLE_NAME'] ?? null)
                && is_string($row['COLUMN_NAME'] ?? null)) {
                $byTable[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
                    strtolower((string) ($row['COLUMN_TYPE'] ?? '')),
                    (string) ($row['IS_NULLABLE'] ?? ''),
                ];
            }
        }
        foreach ($required as $table => $names) {
            if (($tables[$table] ?? null) !== 'InnoDB') {
                throw new \RuntimeException('DEV_TEST_REQUIRED_ENGINE_MISSING');
            }
            foreach ($names as $name) {
                if (!isset($byTable[$table][$name])) {
                    throw new \RuntimeException('DEV_TEST_REQUIRED_COLUMN_MISSING');
                }
            }
        }

        // Presence alone cannot certify the typed fiscal payload boundary.
        // Check the exact essential types and nullability used by the worker.
        foreach ([
            'factura_registres' => [
                'HASH_FACT' => ['char(64)', 'NO'],
                'HASH_FACT_ANT' => ['char(64)', 'YES'],
                'PAYLOAD_JSON' => ['json', 'NO'],
                'FISCAL_ORDER' => ['bigint', 'NO'],
            ],
            'fiscal_queue' => [
                'IDEMPOTENCY_KEY' => ['varchar(140)', 'NO'],
                'PAYLOAD_JSON' => ['json', 'NO'],
                'CLAIM_TOKEN' => ['char(36)', 'YES'],
            ],
            'aeat_submission_attempt' => [
                'UUID_ATTEMPT' => ['char(36)', 'NO'],
                'REQUEST_HASH' => ['char(64)', 'NO'],
                'RELEASE_ID' => ['varchar(128)', 'YES'],
            ],
        ] as $table => $typedFields) {
            foreach ($typedFields as $name => $spec) {
                if (($byTable[$table][$name] ?? null) !== $spec) {
                    throw new \RuntimeException('DEV_TEST_FISCAL_COLUMN_TYPE_MISMATCH');
                }
            }
        }

        // Required unique keys prevent duplicate queue claims and fiscal-order
        // conflicts. The index name is irrelevant; the ordered key is not.
        $indexes = $db->query("SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE()
              AND TABLE_NAME IN ('factura_registres','fiscal_queue','aeat_submission_attempt')
            ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX")->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($indexes)) {
            throw new \RuntimeException('DEV_TEST_INDEX_METADATA_UNREADABLE');
        }
        $keys = [];
        foreach ($indexes as $row) {
            if (!is_array($row) || !is_string($row['TABLE_NAME'] ?? null)
                || !is_string($row['INDEX_NAME'] ?? null)
                || !is_string($row['COLUMN_NAME'] ?? null)) {
                throw new \RuntimeException('DEV_TEST_INDEX_METADATA_INVALID');
            }
            if ((int) ($row['NON_UNIQUE'] ?? 1) === 0) {
                $keys[$row['TABLE_NAME']][$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
            }
        }
        foreach ([
            'factura_registres' => [['ID'], ['FISCAL_ORDER']],
            'fiscal_queue' => [['ID'], ['IDEMPOTENCY_KEY']],
            'aeat_submission_attempt' => [['ID'], ['UUID_ATTEMPT'],
                ['FACTURA_REGISTRE_ID', 'ATTEMPT_NO']],
        ] as $table => $expected) {
            $found = array_values($keys[$table] ?? []);
            foreach ($expected as $columnsExpected) {
                if (!in_array($columnsExpected, $found, true)) {
                    throw new \RuntimeException('DEV_TEST_REQUIRED_UNIQUE_INDEX_MISSING');
                }
            }
        }
        $this->assertFiscalForeignKeys($db);
    }

    private function assertFiscalForeignKeys(\PDO $db): void
    {
        $observed = $db->query("SELECT TABLE_NAME, COLUMN_NAME,
               REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
              AND TABLE_NAME IN ('factura_registres','fiscal_queue','aeat_submission_attempt')")
            ->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($observed)) {
            throw new \RuntimeException('DEV_TEST_FISCAL_FOREIGN_KEYS_UNREADABLE');
        }
        $keys = [];
        foreach ($observed as $row) {
            if (!is_array($row)
                || !is_string($row['TABLE_NAME'] ?? null)
                || !is_string($row['COLUMN_NAME'] ?? null)
                || !is_string($row['REFERENCED_TABLE_NAME'] ?? null)
                || !is_string($row['REFERENCED_COLUMN_NAME'] ?? null)) {
                throw new \RuntimeException('DEV_TEST_FISCAL_FOREIGN_KEYS_INVALID');
            }
            $keys[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
                $row['REFERENCED_TABLE_NAME'], $row['REFERENCED_COLUMN_NAME'],
            ];
        }
        foreach ([
            'factura_registres' => ['UUID_FACTURA' => ['factura', 'UUID_FACTURA']],
            'fiscal_queue' => ['UUID_FACTURA' => ['factura', 'UUID_FACTURA']],
            'aeat_submission_attempt' => [
                'FACTURA_REGISTRE_ID' => ['factura_registres', 'ID'],
                'FISCAL_QUEUE_ID' => ['fiscal_queue', 'ID'],
            ],
        ] as $table => $expected) {
            foreach ($expected as $column => $target) {
                if (($keys[$table][$column] ?? null) !== $target) {
                    throw new \RuntimeException('DEV_TEST_FISCAL_FOREIGN_KEY_MISMATCH');
                }
            }
        }
    }


}
