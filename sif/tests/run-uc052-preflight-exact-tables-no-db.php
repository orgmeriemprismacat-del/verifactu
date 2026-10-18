<?php

declare(strict_types=1);

/** UC-052: the actual preflight under synthetic schema/connection, without MySQL. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI and proc_open required');
}
$source = file_get_contents($argv[1] ?? dirname(__DIR__) . '/scripts/preflight-redsys-callback-queue.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Missing Redsys queue preflight source');
}
$blob = sha1('blob ' . strlen($source) . "\0" . $source);
$cliGuardAt = strpos($source, "if (PHP_SAPI !== 'cli')");
$bootstrapAt = strpos($source, "require \$baseDir . '/src/autoload.php'");
$cliGuardBeforeBootstrap = $cliGuardAt !== false && $bootstrapAt !== false
    && $cliGuardAt < $bootstrapAt;
$dir = sys_get_temp_dir() . '/uc052-exact-' . bin2hex(random_bytes(12));
$files = [
    'scripts/preflight-redsys-callback-queue.php' => $source,
    'scripts/process-redsys-callback-queue.php' => '<?php // synthetic presence only',
    'config/sif.php' => <<<'CFG'
<?php
return ['env' => getenv('UC052_ENV') ?: 'test',
 'redsys' => ['merchant_key' => 'synthetic'], 'legacy_db' => ['dsn' => 'synthetic']];
CFG,
    'src/autoload.php' => <<<'STUB'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory {
    public static function make(array $config): FakeDb { return new FakeDb(); }
    public static function makeLegacy(array $config): FakeDb { return new FakeDb(); }
}
final class FakeDb {
    public function prepare(string $sql): FakeStatement {
        $tableSql = preg_match('/^\s*SELECT\s+1\s+FROM\s+information_schema\.TABLES\b/i', $sql) === 1;
        $columnSql = preg_match('/^\s*SELECT\s+COLUMN_NAME\s+FROM\s+information_schema\.COLUMNS\b/i', $sql) === 1;
        $indexSql = preg_match('/^\s*SELECT\s+INDEX_NAME,\s*MIN\(NON_UNIQUE\)/i', $sql) === 1
            && str_contains($sql, 'FROM information_schema.STATISTICS')
            && str_contains($sql, 'GROUP BY INDEX_NAME')
            && str_contains($sql, 'SEQ_IN_INDEX');
        $fkSql = preg_match('/^\s*SELECT\s+COLUMN_NAME,\s*REFERENCED_TABLE_NAME,\s*REFERENCED_COLUMN_NAME\s+FROM\s+information_schema\.KEY_COLUMN_USAGE\b/i', $sql) === 1
            && str_contains($sql, 'REFERENCED_TABLE_SCHEMA = DATABASE()');
        $safe = ($tableSql || $columnSql || $indexSql || $fkSql)
            && str_contains($sql, 'TABLE_SCHEMA = DATABASE()')
            && str_contains($sql, 'BINARY TABLE_NAME = BINARY ?')
            && ($columnSql || $indexSql || $fkSql || (str_contains($sql, "TABLE_TYPE = 'BASE TABLE'") && str_contains($sql, 'LIMIT 1')))
            && substr_count($sql, '?') === 1;
        if (!$safe || getenv('UC052_DB_THROW') === '1') {
            throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
        }
        file_put_contents(getenv('UC052_PROBE'),
            $tableSql ? "prepare-exact\n" : ($columnSql ? "prepare-columns\n"
                : ($indexSql ? "prepare-indexes\n" : "prepare-fks\n")),
            FILE_APPEND);
        return new FakeStatement($tableSql ? 'table' : ($columnSql ? 'column' : ($indexSql ? 'index' : 'fk')));
    }
    public function query(string $sql): FakeStatement {
        if (str_starts_with($sql, 'SHOW TABLES LIKE ')) {
            file_put_contents(getenv('UC052_PROBE'), "legacy-like-wildcard\n", FILE_APPEND);
            return new FakeStatement('legacy'); // Legacy wildcard falsely matches a decoy table.
        }
        if (str_contains($sql, 'SHOW COLUMNS FROM redsys_notifications')) {
            return new FakeStatement('legacy-columns');
        }
        throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
    }
    public function quote(string $value): string { return "'" . $value . "'"; }
}
final class FakeStatement {
    private string|false $value = false;
    private string $table = '';
    public function __construct(private string $mode) {}
    public function execute(array $parameters = []): bool {
        if (count($parameters) !== 1 || !is_string($parameters[0])) {
            throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
        }
        $this->table = $parameters[0];
        if ($this->mode === 'table') {
            file_put_contents(getenv('UC052_PROBE'), "table:{$this->table}\n", FILE_APPEND);
            $this->value = $this->table === getenv('UC052_MISSING') ? false : '1';
        } elseif ($this->mode === 'column') {
            file_put_contents(getenv('UC052_PROBE'), "columns:{$this->table}\n", FILE_APPEND);
        } elseif ($this->mode === 'index') {
            file_put_contents(getenv('UC052_PROBE'), "indexes:{$this->table}\n", FILE_APPEND);
        } elseif ($this->mode === 'fk') {
            file_put_contents(getenv('UC052_PROBE'), "fks:{$this->table}\n", FILE_APPEND);
        }
        return true;
    }
    public function fetchColumn(): string|false {
        return $this->mode === 'legacy' ? '1' : $this->value;
    }
    public function closeCursor(): bool { return true; }
    public function fetchAll(int $mode = \PDO::FETCH_BOTH): array {
        if ($this->mode === 'legacy-columns') { return array_fill(0, 4, []); }
        if ($this->mode === 'fk' && $mode === \PDO::FETCH_ASSOC) {
            if ($this->table === getenv('UC052_MISSING')) { return []; }
            $defect = (string) (getenv('UC052_FK_DEFECT') ?: '');
            $rows = [];
            if ($defect !== 'missing_notification_fk') {
                $rows[] = [
                    'COLUMN_NAME' => 'NOTIFICATION_ID',
                    'REFERENCED_TABLE_NAME' => $defect === 'wrong_notification_fk'
                        ? 'untrusted_notifications' : 'redsys_notifications',
                    'REFERENCED_COLUMN_NAME' => 'ID',
                ];
            }
            if ($defect !== 'missing_intent_fk') {
                $rows[] = [
                    'COLUMN_NAME' => 'UUID_INTENT',
                    'REFERENCED_TABLE_NAME' => 'redsys_payment_intent',
                    'REFERENCED_COLUMN_NAME' => $defect === 'wrong_intent_fk' ? 'ID' : 'UUID_INTENT',
                ];
            }
            return $rows;
        }
        if ($this->mode === 'index' && $mode === \PDO::FETCH_ASSOC) {
            if ($this->table === getenv('UC052_MISSING')) { return []; }
            $defect = (string) (getenv('UC052_INDEX_DEFECT') ?: '');
            if ($this->table !== 'redsys_callback_queue') {
                $uniqueIndexes = [
                    'redsys_payment_intent' => ['DS_ORDER', 'missing_intent_order', 'nonunique_intent_order', ''],
                    'redsys_notifications' => ['DS_ORDER', 'missing_notification_order', 'nonunique_notification_order', ''],
                    'redsys_signed_callback_evidence' => [
                        'DS_ORDER,PAYLOAD_HASH', 'missing_evidence_order_hash',
                        'nonunique_evidence_order_hash', 'wrong_evidence_order_hash',
                    ],
                ];
                if (!isset($uniqueIndexes[$this->table])) { return []; }
                [$columns, $missing, $notUnique, $wrongOrder] = $uniqueIndexes[$this->table];
                if ($defect === $missing) { return []; }
                if ($wrongOrder !== '' && $defect === $wrongOrder) {
                    $columns = 'PAYLOAD_HASH,DS_ORDER';
                }
                return [[
                    'INDEX_COLUMNS' => $columns,
                    'IS_NON_UNIQUE' => $defect === $notUnique ? '1' : '0',
                ]];
            }
            $rows = [];
            if ($defect !== 'missing_unique') {
                $rows[] = [
                    'INDEX_COLUMNS' => $defect === 'composite_unique'
                        ? 'NOTIFICATION_ID,UUID_INTENT' : 'NOTIFICATION_ID',
                    'IS_NON_UNIQUE' => $defect === 'not_unique' ? '1' : '0',
                ];
            }
            if ($defect !== 'missing_due') {
                $rows[] = [
                    'INDEX_COLUMNS' => $defect === 'wrong_due'
                        ? 'AVAILABLE_AT,STATUS' : 'STATUS,AVAILABLE_AT',
                    'IS_NON_UNIQUE' => '1',
                ];
            }
            return $rows;
        }
        if ($this->mode !== 'column' || $mode !== \PDO::FETCH_COLUMN) {
            throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
        }
        $columns = match ($this->table) {
            'redsys_payment_intent' => [
                'UUID_INTENT', 'DS_ORDER', 'SOURCE_TYPE', 'SOURCE_ID',
                'SNAPSHOT_JSON', 'STATUS',
            ],
            'redsys_payment_intent_revocation' => ['UUID_INTENT'],
            'redsys_notifications' => [
                'ID', 'DS_ORDER', 'IMPORT', 'RESPONSE_CODE', 'STATUS',
                'SIGNATURE_VALID', 'CURRENCY_CODE', 'TERMINAL',
                'SIGNATURE_VERSION', 'PAYLOAD_HASH',
            ],
            'redsys_callback_queue' => [
                'ID', 'UUID_JOB', 'NOTIFICATION_ID', 'UUID_INTENT', 'STATUS',
                'ATTEMPTS', 'AVAILABLE_AT', 'LOCKED_AT', 'LOCKED_BY', 'LAST_ERROR',
                'RESULT_JSON', 'UUID_FACTURA', 'UUID_PAYMENT', 'PROCESSED_AT',
                'CREATED_AT',
            ],
            'redsys_signed_callback_evidence' => [
                'DS_ORDER', 'PAYLOAD_HASH', 'IMPORT', 'RESPONSE_CODE', 'STATUS',
            ],
            default => [],
        };
        if ($this->table === getenv('UC052_MISSING')) { return []; }
        $missingColumn = (string) (getenv('UC052_MISSING_COLUMN') ?: '');
        $missingColumnTable = (string) (getenv('UC052_MISSING_COLUMN_TABLE') ?: '');
        $table = $this->table;
        return array_values(array_filter(
            $columns,
            static fn (string $column): bool => $column !== $missingColumn
                || ($missingColumnTable !== '' && $table !== $missingColumnTable)
        ));
    }
}
STUB,
];
$tables = ['redsys_payment_intent', 'redsys_payment_intent_revocation', 'redsys_notifications', 'redsys_callback_queue',
    'redsys_signed_callback_evidence', 'notification_outbox'];
$cases = [
    ['complete schema', '', 'test', false, ''],
    ...array_map(static fn (string $name): array => ['missing exact ' . $name, $name, 'test', false, ''], $tables),
    ['missing critical queue column LOCKED_BY', '', 'test', false, 'LOCKED_BY', '', '', 'redsys_callback_queue'],
    ['missing normalized notification column PAYLOAD_HASH', '', 'test', false, 'PAYLOAD_HASH', '', '', 'redsys_notifications'],
    ['missing queue STATUS column', '', 'test', false, 'STATUS', '', '', 'redsys_callback_queue'],
    ['missing queue UUID_PAYMENT column', '', 'test', false, 'UUID_PAYMENT', '', '', 'redsys_callback_queue'],
    ['missing notification SIGNATURE_VERSION column', '', 'test', false, 'SIGNATURE_VERSION', '', '', 'redsys_notifications'],
    ['missing revocation UUID_INTENT join column', '', 'test', false, 'UUID_INTENT', '', '', 'redsys_payment_intent_revocation'],
    ['missing intent SNAPSHOT_JSON', '', 'test', false, 'SNAPSHOT_JSON', '', '', 'redsys_payment_intent'],
    ['missing intent SOURCE_TYPE', '', 'test', false, 'SOURCE_TYPE', '', '', 'redsys_payment_intent'],
    ['missing signed evidence STATUS', '', 'test', false, 'STATUS', '', '', 'redsys_signed_callback_evidence'],
    ['missing signed evidence PAYLOAD_HASH', '', 'test', false, 'PAYLOAD_HASH', '', '', 'redsys_signed_callback_evidence'],
    ['missing notification DS_ORDER', '', 'test', false, 'DS_ORDER', '', '', 'redsys_notifications'],
    ['missing notification SIGNATURE_VALID', '', 'test', false, 'SIGNATURE_VALID', '', '', 'redsys_notifications'],
    ['missing notification IMPORT', '', 'test', false, 'IMPORT', '', '', 'redsys_notifications'],
    ['missing unique notification index', '', 'test', false, '', 'missing_unique'],
    ['nonunique notification index', '', 'test', false, '', 'not_unique'],
    ['composite-only unique notification index', '', 'test', false, '', 'composite_unique'],
    ['missing due index', '', 'test', false, '', 'missing_due'],
    ['due index wrong column order', '', 'test', false, '', 'wrong_due'],
    ['missing unique intent DS_ORDER', '', 'test', false, '', 'missing_intent_order'],
    ['nonunique intent DS_ORDER', '', 'test', false, '', 'nonunique_intent_order'],
    ['missing unique notification DS_ORDER', '', 'test', false, '', 'missing_notification_order'],
    ['nonunique notification DS_ORDER', '', 'test', false, '', 'nonunique_notification_order'],
    ['missing unique signed evidence order/hash', '', 'test', false, '', 'missing_evidence_order_hash'],
    ['signed evidence UNIQUE wrong order', '', 'test', false, '', 'wrong_evidence_order_hash'],
    ['nonunique signed evidence order/hash', '', 'test', false, '', 'nonunique_evidence_order_hash'],
    ['foreign key to notification absent', '', 'test', false, '', '', 'missing_notification_fk'],
    ['foreign key to wrong notification table', '', 'test', false, '', '', 'wrong_notification_fk'],
    ['foreign key to intent absent', '', 'test', false, '', '', 'missing_intent_fk'],
    ['foreign key to wrong intent column', '', 'test', false, '', '', 'wrong_intent_fk'],
    ['sanitized DB exception', '', 'test', true, ''],
    ['production worker remains blocked', '', 'production', false, ''],
];
$passed = 0;
$failed = 0;
if (!mkdir($dir, 0700)) { throw new RuntimeException('Cannot create test fixture'); }
try {
    foreach (['scripts', 'src', 'config'] as $subdir) {
        if (!mkdir($dir . '/' . $subdir, 0700)) { throw new RuntimeException('Fixture directory'); }
    }
    foreach ($files as $path => $contents) {
        if (file_put_contents($dir . '/' . $path, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write test fixture');
        }
    }
    echo "UC-052 exact-table preflight; PHP ", PHP_VERSION, "; blob ", $blob, PHP_EOL;
    foreach ($cases as $case) {
        [$label, $missing, $environment, $throw, $missingColumn] = $case;
        $indexDefect = $case[5] ?? '';
        $fkDefect = $case[6] ?? '';
        $missingColumnTable = $case[7] ?? '';
        $probe = $dir . '/probe';
        if (is_file($probe)) { unlink($probe); }
        $proc = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0',
            $dir . '/scripts/preflight-redsys-callback-queue.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir, [
                'UC052_PROBE' => $probe, 'UC052_MISSING' => $missing,
                'UC052_MISSING_COLUMN' => $missingColumn,
                'UC052_MISSING_COLUMN_TABLE' => $missingColumnTable,
                'UC052_INDEX_DEFECT' => $indexDefect,
                'UC052_FK_DEFECT' => $fkDefect,
                'UC052_ENV' => $environment, 'UC052_DB_THROW' => $throw ? '1' : '0',
                'SIF_REDSYS_WORKER_ALLOW_PRODUCTION' => '0',
            ]);
        if (!is_resource($proc)) { throw new RuntimeException('Cannot execute fake preflight'); }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($proc);
        $events = is_file($probe) ? file_get_contents($probe) : '';
        $tableCalls = array_values(array_map(
            static fn (string $line): string => substr($line, 6),
            array_filter(explode("\n", (string) $events),
                static fn (string $line): bool => str_starts_with($line, 'table:'))
        ));
        $columnCalls = array_values(array_map(
            static fn (string $line): string => substr($line, 8),
            array_filter(explode("\n", (string) $events),
                static fn (string $line): bool => str_starts_with($line, 'columns:'))
        ));
        $indexCalls = array_values(array_map(
            static fn (string $line): string => substr($line, 8),
            array_filter(explode("\n", (string) $events),
                static fn (string $line): bool => str_starts_with($line, 'indexes:'))
        ));
        $fkCalls = array_values(array_map(
            static fn (string $line): string => substr($line, 4),
            array_filter(explode("\n", (string) $events),
                static fn (string $line): bool => str_starts_with($line, 'fks:'))
        ));
        $data = json_decode($output, true);
        $checks = is_array($data) ? ($data['checks'] ?? null) : null;
        $ok = $cliGuardBeforeBootstrap
            && is_array($checks) && ($data['read_only'] ?? null) === true
            && ($data['environment'] ?? null) === $environment
            && ($data['ok'] ?? null) === !in_array(false, $checks, true)
            && $exit === (($data['ok'] ?? false) ? 0 : 1)
            && $error === '' && !str_contains($output, 'UC052_FAKE_SECRET_NOT_FOR_OUTPUT')
            && !str_contains((string) $events, 'legacy-like-wildcard')
            && $tableCalls === ($throw ? [] : $tables)
            && ($throw || substr_count((string) $events, 'prepare-exact') === 1)
            && ($throw || substr_count((string) $events, 'prepare-columns') === 1)
            && $columnCalls === ($throw ? [] : ['redsys_payment_intent', 'redsys_payment_intent_revocation', 'redsys_notifications', 'redsys_callback_queue', 'redsys_signed_callback_evidence'])
            && ($throw || substr_count((string) $events, 'prepare-indexes') === 1)
            && $indexCalls === ($throw ? [] : [
                'redsys_callback_queue',
                'redsys_payment_intent',
                'redsys_notifications',
                'redsys_signed_callback_evidence',
            ])
            && ($throw || ($checks['redsys_payment_intent_unique_order'] ?? null)
                === ($missing !== 'redsys_payment_intent'
                    && !in_array($indexDefect, ['missing_intent_order', 'nonunique_intent_order'], true)))
            && ($throw || ($checks['redsys_notifications_unique_order'] ?? null)
                === ($missing !== 'redsys_notifications'
                    && !in_array($indexDefect, ['missing_notification_order', 'nonunique_notification_order'], true)))
            && ($throw || ($checks['redsys_signed_evidence_unique_order_hash'] ?? null)
                === ($missing !== 'redsys_signed_callback_evidence'
                    && !in_array($indexDefect, [
                        'missing_evidence_order_hash', 'wrong_evidence_order_hash',
                        'nonunique_evidence_order_hash',
                    ], true)))
            && ($throw || substr_count((string) $events, 'prepare-fks') === 1)
            && $fkCalls === ($throw ? [] : ['redsys_callback_queue'])
            && ($throw || ($checks['redsys_callback_queue_fk_notification'] ?? null)
                === (!in_array($fkDefect, ['missing_notification_fk', 'wrong_notification_fk'], true)
                    && $missing !== 'redsys_callback_queue'))
            && ($throw || ($checks['redsys_callback_queue_fk_intent'] ?? null)
                === (!in_array($fkDefect, ['missing_intent_fk', 'wrong_intent_fk'], true)
                    && $missing !== 'redsys_callback_queue'))
            && ($throw || ($checks['redsys_callback_queue_unique_notification'] ?? null)
                === (!in_array($indexDefect, ['missing_unique', 'not_unique', 'composite_unique'], true)
                    && $missing !== 'redsys_callback_queue'))
            && ($throw || ($checks['redsys_callback_queue_due_index'] ?? null)
                === (!in_array($indexDefect, ['missing_due', 'wrong_due'], true)
                    && $missing !== 'redsys_callback_queue'))
            && ($checks['redsys_callback_queue'] ?? null) === (!$throw && $missing !== 'redsys_callback_queue')
            && ($throw || ($checks['normalized_notification_columns'] ?? null)
                === ($missing !== 'redsys_notifications'
                    && !($missingColumnTable === 'redsys_notifications'
                         && in_array($missingColumn, ['PAYLOAD_HASH', 'SIGNATURE_VERSION', 'DS_ORDER', 'SIGNATURE_VALID', 'IMPORT'], true))))
            && ($throw || ($checks['redsys_callback_queue_columns'] ?? null)
                === ($missing !== 'redsys_callback_queue'
                    && !($missingColumnTable === 'redsys_callback_queue'
                         && in_array($missingColumn, ['LOCKED_BY', 'STATUS', 'UUID_PAYMENT'], true))))
            && ($throw || ($checks['redsys_payment_intent_columns'] ?? null)
                === ($missing !== 'redsys_payment_intent'
                    && !($missingColumnTable === 'redsys_payment_intent'
                         && in_array($missingColumn, ['SNAPSHOT_JSON', 'SOURCE_TYPE'], true))))
            && ($throw || ($checks['redsys_signed_callback_evidence_columns'] ?? null)
                === ($missing !== 'redsys_signed_callback_evidence'
                    && !($missingColumnTable === 'redsys_signed_callback_evidence'
                         && in_array($missingColumn, ['STATUS', 'PAYLOAD_HASH'], true))))
            && ($throw || ($checks['redsys_payment_intent_revocation_columns'] ?? null)
                === ($missing !== 'redsys_payment_intent_revocation'
                    && !($missingColumn === 'UUID_INTENT'
                         && ($missingColumnTable === '' || $missingColumnTable === 'redsys_payment_intent_revocation'))))
            && ($missing === '' || $throw || ($checks[$missing] ?? null) === false)
            && ($environment !== 'production' || ($checks['environment_safe_for_worker'] ?? null) === false)
            && (!$throw || ($data['errors']['database'] ?? null) === 'SIF_DATABASE_CONNECTIVITY_FAILED');
        $ok ? $passed++ : $failed++;
        echo json_encode(['case' => $label, 'result' => $ok ? 'PASS' : 'FAIL',
            'exact_table_probes' => count($tableCalls), 'column_probes' => count($columnCalls), 'index_probes' => count($indexCalls), 'fk_probes' => count($fkCalls), 'live_database' => false]), PHP_EOL;
    }
} finally {
    if (is_file($dir . '/probe')) { unlink($dir . '/probe'); }
    foreach (array_keys($files) as $path) { if (is_file($dir . '/' . $path)) unlink($dir . '/' . $path); }
    foreach (['scripts', 'src', 'config'] as $subdir) { if (is_dir($dir . '/' . $subdir)) rmdir($dir . '/' . $subdir); }
    rmdir($dir);
}
echo "UC-052 exact-table preflight: {$passed} PASS, {$failed} FAIL (synthetic).\n";
exit($failed === 0 ? 0 : 1);
