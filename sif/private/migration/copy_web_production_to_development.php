<?php

declare(strict_types=1);

/**
 * PrisMa: read-only source snapshot to WEB_DEV + GESTIO_DEV (including the
 * separately named legacy facts_rels staging table).
 *
 * DRY RUN: php sif/private/migration/copy_web_production_to_development.php
 * EXECUTE: php sif/private/migration/copy_web_production_to_development.php
 *    --execute --confirm=COPY_PROD_WEB_TO_DEV --privacy-approval=APPROVED
 *
 * Requires pre-created target tables and a SELECT-only source account.
 * This script NEVER creates databases, overwrites rows, drops tables,
 * migrates data to SIF, or changes production.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

const COPY_CONFIRM = 'COPY_PROD_WEB_TO_DEV';
const COPY_PRIVACY = 'APPROVED';

function stopCopy(string $code): never
{
    echo json_encode([
        'ok' => false,
        'error_code' => $code,
        'changes_may_be_partial' => $code === 'COPY_TABLE_FAILED',
        'note' => 'No automatic cleanup or retry. Consult protected server logs and backup.',
    ], JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(2);
}

function envRequired(string $key): string
{
    $value = getenv($key);
    if (!is_string($value) || $value === '') {
        stopCopy('MISSING_CONFIG_' . $key);
    }
    return $value;
}

function connection(string $prefix, bool $streamSource = false): PDO
{
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if ($streamSource) {
        $options[PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = false;
    }
    return new PDO(
        envRequired($prefix . '_DSN'),
        envRequired($prefix . '_USER'),
        envRequired($prefix . '_PASSWORD'),
        $options
    );
}

/**
 * Destination INSERTs must never truncate values silently or remap an
 * explicit legacy auto_increment value of 0 to a freshly generated ID.
 * Only changes the current DEV connection session, never persisted config.
 */
function enforceSafeCopySqlMode(PDO $connection): void
{
    $original = (string) $connection->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $modes = array_values(array_filter(array_map('trim', explode(',', strtoupper($original)))));
    foreach (['STRICT_ALL_TABLES', 'NO_AUTO_VALUE_ON_ZERO'] as $required) {
        if (!in_array($required, $modes, true)) {
            $modes[] = $required;
        }
    }
    $quoted = $connection->quote(implode(',', $modes));
    if (!is_string($quoted)) {
        stopCopy('TARGET_SQL_MODE_UNSAFE');
    }
    $connection->exec('SET SESSION sql_mode=' . $quoted);
    $effective = array_values(array_filter(array_map(
        'trim', explode(',', strtoupper((string) $connection->query('SELECT @@SESSION.sql_mode')->fetchColumn()))
    )));
    if (!in_array('STRICT_ALL_TABLES', $effective, true)
        || !in_array('NO_AUTO_VALUE_ON_ZERO', $effective, true)) {
        stopCopy('TARGET_SQL_MODE_UNSAFE');
    }
}

function databaseName(PDO $connection): string
{
    return (string) $connection->query('SELECT DATABASE()')->fetchColumn();
}

function quotedIdentifier(string $name): string
{
    // Production WEB contains original column names with spaces (e.g.
    // "NOM CURS"). The name comes from information_schema or the pinned
    // manifest, never from user SQL. Escape MySQL identifier delimiters.
    if ($name === '' || strlen($name) > 64
        || preg_match('/[\x00-\x1f\x7f]/', $name) === 1) {
        stopCopy('INVALID_MYSQL_IDENTIFIER');
    }
    $tick = chr(96);
    return $tick . str_replace($tick, $tick . $tick, $name) . $tick;
}

function tableColumns(PDO $connection, string $schema, string $table): array
{
    $q = $connection->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY ORDINAL_POSITION'
    );
    $q->execute([$schema, $table]);
    return array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Require identical value-bearing types and generated-column behavior.
 * Source latin1 -> target utf8mb4 character conversion is intentional, so
 * charset/collation are checked separately by the schema postflight.
 * Never use matching column names alone as evidence of lossless copying.
 */
function tableCopyShape(PDO $connection, string $schema, string $table): array
{
    $q = $connection->prepare(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, EXTRA, GENERATION_EXPRESSION
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY ORDINAL_POSITION'
    );
    $q->execute([$schema, $table]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * REPEATABLE READ does not provide a consistent MVCC snapshot on MyISAM;
 * a failed INSERT cannot be rolled back there either.
 */
function requireInnoDb(PDO $connection, string $schema, string $table, string $errorCode): void
{
    $q = $connection->prepare(
        'SELECT ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE=?'
    );
    $q->execute([$schema, $table, 'BASE TABLE']);
    $engine = $q->fetchColumn();
    if (!is_string($engine) || strcasecmp($engine, 'InnoDB') !== 0) {
        stopCopy($errorCode);
    }
}

function tableCount(PDO $connection, string $table): int
{
    return (int) $connection->query(
        'SELECT COUNT(*) FROM ' . quotedIdentifier($table)
    )->fetchColumn();
}

function schemaTables(PDO $connection, string $schema): array
{
    $q = $connection->prepare(
        'SELECT TABLE_NAME FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=? AND TABLE_TYPE = ?'
    );
    $q->execute([$schema, 'BASE TABLE']);
    return array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN));
}

function countTargetTriggers(PDO $connection, string $schema, string $table): int
{
    $q = $connection->prepare(
        'SELECT COUNT(*) FROM information_schema.TRIGGERS
         WHERE EVENT_OBJECT_SCHEMA=? AND EVENT_OBJECT_TABLE=?'
    );
    $q->execute([$schema, $table]);
    return (int) $q->fetchColumn();
}

try {
    $execute = false;
    $confirmed = false;
    $privacyApproved = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--execute') {
            $execute = true;
        } elseif ($arg === '--confirm=' . COPY_CONFIRM) {
            $confirmed = true;
        } elseif ($arg === '--privacy-approval=' . COPY_PRIVACY) {
            $privacyApproved = true;
        } else {
            stopCopy('UNKNOWN_OR_UNSAFE_ARGUMENT');
        }
    }
    if ($execute && (!$confirmed || !$privacyApproved)) {
        stopCopy('EXECUTION_NEEDS_APPROVAL_AND_PRIVACY_GATE');
    }
    // Raw production rows include personal information, operational flags,
    // settings and possibly live notification recipients. Never execute this
    // copy unless DEV network/SMTP/payment integrations are isolated, access
    // is restricted, and the destination has an approved retention policy.
    if ($execute && getenv('PRISMA_COPY_DEV_ISOLATED') !== 'YES') {
        stopCopy('DEV_MUST_BE_ISOLATED_FROM_EMAIL_PAYMENTS_AND_PRODUCTION_ACTIONS');
    }
    if (!$execute && ($confirmed || $privacyApproved)) {
        stopCopy('APPROVAL_FLAGS_ONLY_FOR_EXECUTION');
    }

    $manifestPath = __DIR__ . '/web_prod_to_dev_tables_2026-10-11.json';
    $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    $webTables = $manifest['target_schemas']['web_dev'] ?? null;
    $gestioTables = $manifest['target_schemas']['gestio_dev'] ?? null;
    $stage = $manifest['staging'] ?? null;
    if (!is_array($webTables) || !is_array($gestioTables) || !is_array($stage)
        || count($webTables) !== 65 || count($gestioTables) !== 14
        || ($stage['source_table'] ?? null) !== 'facts_rels'
        || ($stage['target_schema'] ?? null) !== 'gestio_dev'
        || ($stage['target_table'] ?? null) !== 'legacy_facts_rels_snapshot'
    ) {
        stopCopy('UNEXPECTED_TABLE_MANIFEST');
    }

    $source = connection('PRISMA_COPY_SOURCE', true);
    $web = connection('PRISMA_COPY_WEB_DEV');
    $gestio = connection('PRISMA_COPY_GESTIO_DEV');

    $sourceSchema = databaseName($source);
    if (!in_array($sourceSchema, ['web', 'gestio'], true)) {
        stopCopy('SOURCE_MUST_BE_LEGACY_WEB_OR_GESTIO');
    }
    if (databaseName($web) !== 'web_dev'
        || databaseName($gestio) !== 'gestio_dev') {
        stopCopy('DESTINATION_DATABASE_MISMATCH');
    }
    // Fail closed on truncation, and preserve legacy numeric ID=0 exactly.
    // This sets DEV PDO session modes only, before any table is copied.
    enforceSafeCopySqlMode($web);
    enforceSafeCopySqlMode($gestio);

    $allSourceTables = schemaTables($source, $sourceSchema);
    $required = array_merge($webTables, $gestioTables, [$stage['source_table']],
        $manifest['excluded_source_tables'] ?? []);
    sort($allSourceTables);
    sort($required);
    if ($allSourceTables !== $required) {
        stopCopy('PRODUCTION_SCHEMA_DRIFT_REQUIRES_NEW_MAPPING');
    }

    $targetOnly = ['fact_rels'];
    $webPhysicalTables = schemaTables($web, 'web_dev');
    $gestioPhysicalTables = schemaTables($gestio, 'gestio_dev');
    if (array_diff(array_merge($webTables, $targetOnly), $webPhysicalTables)
        || array_diff(array_merge($gestioTables, [$stage['target_table']]), $gestioPhysicalTables)) {
        stopCopy('MISSING_DEV_SCHEMA_TABLES');
    }
    if (array_diff($webPhysicalTables, array_merge($webTables, $targetOnly))
        || array_diff($gestioPhysicalTables, array_merge($gestioTables, [$stage['target_table']]))) {
        stopCopy('UNEXPECTED_DEV_TABLES_REVIEW_SCHEMA');
    }

    $map = [];
    foreach ($webTables as $table) {
        $map[] = [$table, $table, 'web_dev', $web];
    }
    foreach ($gestioTables as $table) {
        $map[] = [$table, $table, 'gestio_dev', $gestio];
    }
    $map[] = [$stage['source_table'], $stage['target_table'], 'gestio_dev', $gestio];

    // The source account must have SELECT only. Keep a single repeatable-read
    // consistent snapshot across the whole copy. Schedule off-peak and make
    // an independent source backup/replica snapshot before a large transfer.
    $source->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $source->exec('SET TRANSACTION READ ONLY');
    $source->beginTransaction();

    $plans = [];
    $totalRows = 0;
    foreach ($map as [$from, $to, $destSchema, $db]) {
        // The copy relies on a coherent source snapshot and per-table rollback.
        // Both guarantees require InnoDB on EVERY copied table.
        requireInnoDb($source, $sourceSchema, $from, 'SOURCE_ENGINE_NOT_TRANSACTIONAL');
        requireInnoDb($db, $destSchema, $to, 'DESTINATION_ENGINE_NOT_TRANSACTIONAL');
        $sourceColumns = tableColumns($source, $sourceSchema, $from);
        $targetColumns = tableColumns($db, $destSchema, $to);
        if (!$sourceColumns || $sourceColumns !== $targetColumns) {
            stopCopy('COLUMN_MAPPING_DRIFT');
        }
        if (tableCopyShape($source, $sourceSchema, $from)
            !== tableCopyShape($db, $destSchema, $to)) {
            stopCopy('COLUMN_TYPE_OR_NULLABILITY_DRIFT');
        }
        if (countTargetTriggers($db, $destSchema, $to) > 0) {
            stopCopy('DESTINATION_TRIGGER_UNEXPECTED');
        }
        $targetCount = tableCount($db, $to);
        if ($targetCount !== 0) {
            stopCopy('TARGET_ALREADY_HAS_DATA_NO_OVERWRITE');
        }
        $sourceCount = tableCount($source, $from);
        $plans[] = [$from, $to, $destSchema, $db, $sourceColumns, $sourceCount];
        $totalRows += $sourceCount;
    }
    // The newly created bridge is not copied now, but must retain InnoDB
    // semantics before any later idempotent writer is connected.
    requireInnoDb($web, 'web_dev', 'fact_rels', 'NEW_WEB_BRIDGE_ENGINE_NOT_TRANSACTIONAL');
    if (tableCount($web, 'fact_rels') !== 0) {
        stopCopy('NEW_WEB_FACT_RELS_MUST_BE_EMPTY');
    }

    echo json_encode([
        'ok' => true,
        'mode' => $execute ? 'EXECUTE_DEV_COPY' : 'DRY_RUN_ONLY',
        'source_database' => $sourceSchema,
        'destinations' => ['web_dev', 'gestio_dev'],
        'table_count' => count($plans),
        'source_rows_to_copy' => $totalRows,
        'tables' => array_map(static fn (array $p): array => [
            'source' => $p[0],
            'destination' => $p[2] . '.' . $p[1],
            'rows' => $p[5],
        ], $plans),
        'web_new_fact_rels_untouched' => true,
        'sif_dev_untouched' => true,
        'source_is_read_only_transaction' => true,
        'privacy_approval_required_for_execution' => true,
    ], JSON_UNESCAPED_SLASHES), PHP_EOL;

    if (!$execute) {
        $source->commit();
        exit(0);
    }

    // Per-table target transactions. If table N fails, previously committed
    // tables remain. The tool refuses to overwrite/resume them automatically.
    // Recover from an approved fresh empty DEV database or reconcile manually.
    foreach ($plans as [$from, $to, $destSchema, $db, $columns, $expected]) {
        $inTransaction = false;
        try {
            if ($expected === 0) {
                echo json_encode(['table' => $destSchema . '.' . $to,
                    'rows' => 0, 'verified' => true]), PHP_EOL;
                continue;
            }
            $db->beginTransaction();
            $inTransaction = true;
            $columnNames = implode(', ', array_map('quotedIdentifier', $columns));
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $insert = $db->prepare(
                'INSERT INTO ' . quotedIdentifier($to) . ' (' . $columnNames
                . ') VALUES (' . $placeholders . ')'
            );
            $reader = $source->query(
                'SELECT ' . $columnNames . ' FROM ' . quotedIdentifier($from)
            );
            $copied = 0;
            while (($row = $reader->fetch(PDO::FETCH_NUM)) !== false) {
                $insert->execute($row);
                $copied++;
            }
            $reader->closeCursor();

            if ($copied !== $expected || tableCount($db, $to) !== $expected) {
                throw new RuntimeException('TABLE_ROW_COUNT_MISMATCH');
            }
            $db->commit();
            $inTransaction = false;
            echo json_encode(['table' => $destSchema . '.' . $to,
                'rows' => $copied, 'verified' => true]), PHP_EOL;
        } catch (Throwable $error) {
            if ($inTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            stopCopy('COPY_TABLE_FAILED');
        }
    }

    $source->commit();
    echo json_encode([
        'ok' => true,
        'finished' => true,
        'tables_copied' => count($plans),
        'source_rows_copied' => $totalRows,
        'counts_verified' => true,
        'production_writes' => false,
        'sif_dev_writes' => false,
        'next_step' => 'UC011_legacy_invoice_reconciliation',
    ], JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable $error) {
    stopCopy('CONNECTION_OR_PREFLIGHT_FAILURE');
}
