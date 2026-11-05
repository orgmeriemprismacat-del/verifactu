<?php

declare(strict_types=1);

// Scripted PDO doubles only. No connection, SQL execution, ledger or secrets.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\Uc010MigrationSafetyGuard;

const RECOVERY_USOC = '2026_10_02_000033_allow_usoc_course_change_execution.sql';
const RECOVERY_VERSION = '2026_10_04_000001_harden_uc010_version_governance.sql';
const RECOVERY_SINGLETON = '2026_10_04_000002_harden_uc010_singleton_state.sql';
const RECOVERY_FILES = [RECOVERY_USOC, RECOVERY_VERSION, RECOVERY_SINGLETON];

function recoveryCheckRow(string $table, string $name, string $clause): array
{
    return ['TABLE_NAME'=>$table, 'CONSTRAINT_NAME'=>$name, 'CONSTRAINT_TYPE'=>'CHECK',
        'ENFORCED'=>'YES', 'CHECK_CLAUSE'=>$clause];
}

function recoveryTriggerRow(string $name, string $table, string $event, string $message, array $context): array
{
    return ['TRIGGER_NAME'=>$name, 'EVENT_OBJECT_TABLE'=>$table, 'ACTION_TIMING'=>'BEFORE',
        'EVENT_MANIPULATION'=>$event,
        'ACTION_STATEMENT'=>"SIGNAL SQLSTATE '45000'\n    SET MESSAGE_TEXT = '".$message."'",
        'ACTION_ORDER'=>1, 'ACTION_ORIENTATION'=>'ROW',
        'SQL_MODE'=>$context['SQL_MODE'], 'DEFINER'=>$context['DEFINER'],
        'CHARACTER_SET_CLIENT'=>$context['CHARACTER_SET_CLIENT'],
        'COLLATION_CONNECTION'=>$context['COLLATION_CONNECTION'],
        'DATABASE_COLLATION'=>$context['DATABASE_COLLATION']];
}

function recoveryFixture(bool $complete = false): array
{
    $definitions = [
        'usoc_lifecycle_execution'=>['OPERATION'=>['varchar(30)','NO',null,'utf8mb4','utf8mb4_unicode_ci']],
        'sif_version'=>[
            'UUID_VERSION'=>['char(36)','NO',null,'utf8mb4','utf8mb4_unicode_ci'],
            'STATUS'=>['varchar(30)','NO','DRAFT','utf8mb4','utf8mb4_unicode_ci'],
        ],
        'sif_version_activation'=>['STATUS'=>['varchar(30)','NO','ACTIVATED','utf8mb4','utf8mb4_unicode_ci']],
        'sif_version_state'=>[
            'ID'=>['tinyint','NO',null,null,null],
            'ACTIVE_UUID_VERSION'=>['char(36)','YES',null,'utf8mb4','utf8mb4_unicode_ci'],
            'LOCK_VERSION'=>['bigint','NO','0',null,null],
        ],
    ];
    $tables = [];
    foreach ($definitions as $table=>$columns) {
        $tables[$table] = ['TABLE_NAME'=>$table, 'TABLE_TYPE'=>'BASE TABLE', 'ENGINE'=>'InnoDB', 'columns'=>[]];
        foreach ($columns as $name=>[$type,$nullable,$default,$charset,$collation]) {
            $tables[$table]['columns'][$name] = ['COLUMN_NAME'=>$name, 'COLUMN_TYPE'=>$type,
                'IS_NULLABLE'=>$nullable, 'COLUMN_DEFAULT'=>$default, 'EXTRA'=>'',
                'CHARACTER_SET_NAME'=>$charset, 'COLLATION_NAME'=>$collation, 'GENERATION_EXPRESSION'=>''];
        }
    }
    $context = ['DEFINER'=>'guard@localhost', 'SQL_MODE'=>'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO',
        'CHARACTER_SET_CLIENT'=>'utf8mb4', 'COLLATION_CONNECTION'=>'utf8mb4_unicode_ci',
        'DATABASE_COLLATION'=>'utf8mb4_unicode_ci'];
    $fixture = ['tables'=>$tables, 'generated'=>[], 'index'=>[], 'checks'=>[], 'triggers'=>[],
        'context'=>[$context], 'versions'=>0, 'activations'=>0, 'executions'=>0, 'invalid_operations'=>0, 'would_update'=>0,
        'state'=>[['ID'=>1, 'ACTIVE_UUID_VERSION'=>null, 'LOCK_VERSION'=>0]],
        'primary'=>[['COLUMN_NAME'=>'ID', 'NON_UNIQUE'=>0, 'SEQ_IN_INDEX'=>1, 'SUB_PART'=>null,
            'INDEX_TYPE'=>'BTREE', 'IS_VISIBLE'=>'YES', 'EXPRESSION'=>null]],
        'account'=>'guard@localhost', 'partial_revokes'=>0,
        'grants'=>[['GRANT_SCOPE'=>'GLOBAL', 'TABLE_NAME'=>null]],
        'fail_prepare'=>null, 'fail_query'=>null, 'fail_execute'=>null, 'count_override'=>null,
        'rows_override'=>null];
    if (!$complete) return $fixture;
    $fixture['generated'] = [['COLUMN_NAME'=>'ACTIVE_UNIQUE_GUARD', 'COLUMN_TYPE'=>'tinyint',
        'IS_NULLABLE'=>'YES', 'COLUMN_DEFAULT'=>null, 'EXTRA'=>'STORED GENERATED',
        'CHARACTER_SET_NAME'=>null, 'COLLATION_NAME'=>null,
        'GENERATION_EXPRESSION'=>"(case when (`STATUS` = _utf8mb4'ACTIVE') then 1 else NULL end)",
        'COLUMN_COMMENT'=>'']];
    $fixture['index'] = [['INDEX_NAME'=>'uq_sif_version_single_active', 'NON_UNIQUE'=>0, 'SEQ_IN_INDEX'=>1,
        'COLUMN_NAME'=>'ACTIVE_UNIQUE_GUARD', 'SUB_PART'=>null, 'COLLATION'=>'A', 'INDEX_TYPE'=>'BTREE',
        'IS_VISIBLE'=>'YES', 'EXPRESSION'=>null, 'INDEX_COMMENT'=>'', 'PACKED'=>null]];
    $fixture['checks'] = [
        recoveryCheckRow('usoc_lifecycle_execution', 'chk_usoc_lifecycle_operation',
            "(`OPERATION` in (_utf8mb4'CANCELLATION',_utf8mb4'COURSE_CHANGE'))"),
        recoveryCheckRow('sif_version', 'chk_sif_version_status_uc010',
            "(`STATUS` in (_utf8mb4'DRAFT',_utf8mb4'ACTIVE',_utf8mb4'SUPERSEDED'))"),
        recoveryCheckRow('sif_version_activation', 'chk_sif_version_activation_status_uc010',
            "(`STATUS` = _utf8mb4'ACTIVATED')"),
        recoveryCheckRow('sif_version_state', 'chk_sif_version_state_singleton_uc010', '(`ID` = 1)'),
    ];
    $fixture['triggers'] = [
        recoveryTriggerRow('trg_sif_version_activation_no_update', 'sif_version_activation', 'UPDATE',
            'sif_version_activation is immutable', $context),
        recoveryTriggerRow('trg_sif_version_activation_no_delete', 'sif_version_activation', 'DELETE',
            'sif_version_activation is immutable', $context),
        recoveryTriggerRow('trg_sif_version_state_no_delete', 'sif_version_state', 'DELETE',
            'sif_version_state singleton cannot be deleted', $context),
    ];
    return $fixture;
}

final class RecoveryStatement extends PDOStatement
{
    private array $rows = [];
    private mixed $scalar = null;
    public function __construct(private RecoveryPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->matches('fail_execute', $this->sql)) return false;
        [$this->rows,$this->scalar] = $this->db->read($this->sql, $params ?? []);
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return $this->scalar; }
    // A clean fake fetch must advertise a clean status; native PDO is uninitialized.
    public function errorCode(): ?string { return '00000'; }
}

final class RecoveryPdo extends PDO
{
    public int $writes = 0;
    public array $queries = [];
    public function __construct(public array $fixture) {}
    public function matches(string $key, string $sql): bool
    {
        return is_string($this->fixture[$key]) && str_contains($sql, $this->fixture[$key]);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->matches('fail_prepare', $query)) return false;
        return new RecoveryStatement($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if ($this->matches('fail_query', $query)) return false;
        $statement = new RecoveryStatement($this, $query);
        $statement->execute();
        return $statement;
    }
    public function exec(string $statement): int|false { ++$this->writes; throw new LogicException('Recovery planner must not execute SQL'); }
    public function read(string $sql, array $params): array
    {
        if (preg_match('/^SELECT\b/', ltrim($sql)) !== 1) { ++$this->writes; throw new LogicException('Recovery attempted a non-SELECT'); }
        $this->queries[] = $sql;
        $f = $this->fixture;
        if ($sql === 'SELECT CURRENT_USER()') return [[], $f['account']];
        if ($sql === 'SELECT @@partial_revokes') return [[], $f['partial_revokes']];
        if (str_contains($sql, ' AS DEFINER,')) return [$f['context'], null];
        if (str_contains($sql, 'information_schema.USER_PRIVILEGES')) return [$f['grants'], null];
        if (str_contains($sql, 'information_schema.TABLES')) {
            $table = $f['tables'][$params[0]] ?? null;
            if ($table === null) return [[], null];
            unset($table['columns']);
            return [[$table], null];
        }
        if (str_contains($sql, 'information_schema.COLUMNS')) {
            if (str_contains($sql, "COLUMN_NAME='ACTIVE_UNIQUE_GUARD'")) return [$f['generated'], null];
            $rows = [];
            foreach (array_slice($params, 1) as $name) {
                if (isset($f['tables'][$params[0]]['columns'][$name])) $rows[] = $f['tables'][$params[0]]['columns'][$name];
            }
            return [$rows, null];
        }
        if (str_contains($sql, 'information_schema.STATISTICS')) return [str_contains($sql, "INDEX_NAME='PRIMARY'") ? $f['primary'] : $f['index'], null];
        if (str_contains($sql, 'information_schema.TABLE_CONSTRAINTS')) {
            return [array_values(array_filter($f['checks'], static fn(array $row): bool=>in_array($row['CONSTRAINT_NAME'], $params, true))), null];
        }
        if (str_contains($sql, 'information_schema.TRIGGERS')) {
            return [array_values(array_filter($f['triggers'], static fn(array $row): bool=>
                in_array($row['EVENT_OBJECT_TABLE'], $params, true) || in_array($row['TRIGGER_NAME'], $params, true))), null];
        }
        if ($sql === 'SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state') return [$f['state'], null];
        if (str_starts_with($sql, 'SELECT COUNT(*)')) {
            $count = match (true) {
                str_contains($sql, 'FROM sif_version_state AS state_row JOIN')=>$f['would_update'],
                $sql === 'SELECT COUNT(*) FROM usoc_lifecycle_execution'=>$f['executions'],
                str_contains($sql, 'FROM usoc_lifecycle_execution')=>$f['invalid_operations'],
                str_contains($sql, 'FROM sif_version_activation')=>$f['activations'],
                str_contains($sql, 'FROM sif_version')=>$f['versions'],
                default=>throw new LogicException('Unknown recovery count'),
            };
            return [[['COUNT(*)'=>$f['count_override'] ?? $count]], null];
        }
        throw new LogicException('Unknown recovery query');
    }
}

$passed = 0;
$failures = [];
$sources = [];
foreach (RECOVERY_FILES as $file) $sources[$file] = hash_file('sha256', dirname(__DIR__).'/database/migrations/'.$file);

function recoveryTest(string $label, callable $run): void
{
    global $passed,$failures;
    try { $run(); ++$passed; echo 'PASS '.$label."\n"; }
    catch (Throwable $error) { $failures[] = $label.': '.$error->getMessage(); }
}

function recoveryCase(string $label, string $file, bool $complete = false, ?callable $change = null,
    ?string $expectedError = null, bool $after = false, ?callable $assertSql = null): void
{
    recoveryTest($label, static function() use ($file,$complete,$change,$expectedError,$after,$assertSql): void {
        $fixture = recoveryFixture($complete);
        if ($change !== null) $change($fixture);
        $before = json_encode($fixture, JSON_THROW_ON_ERROR);
        $db = new RecoveryPdo($fixture);
        $guard = new Uc010MigrationSafetyGuard();
        $path = dirname(__DIR__).'/database/migrations/'.$file;
        $caught = null;
        $sql = null;
        try {
            if ($after) $guard->assertAfterFirstBlockRecovery($db, $path);
            else $sql = $guard->firstBlockRecoverySql($db, $path);
        } catch (RuntimeException $error) { $caught = $error->getMessage(); }
        if ($expectedError === null && $caught !== null) throw new LogicException($caught);
        if ($expectedError !== null && ($caught === null || !str_contains($caught, $expectedError))) {
            throw new LogicException('Expected '.$expectedError.'; got '.($caught ?? 'success'));
        }
        if ($db->writes !== 0 || json_encode($db->fixture, JSON_THROW_ON_ERROR) !== $before) throw new LogicException('Recovery mutated the fixture');
        if ($sql !== null) {
            if (preg_match('/(?:^|;)\s*(?:DROP|TRUNCATE|UPDATE|DELETE|INSERT|REPLACE|GRANT|REVOKE|SET)\b/i', $sql) === 1) throw new LogicException('Recovery emitted a forbidden statement');
            if (str_contains($sql, 'sif_schema_migration')) throw new LogicException('Recovery emitted ledger SQL');
            if ($guard->firstBlockRecoverySql($db, $path) !== $sql) throw new LogicException('Recovery planning is not deterministic');
            if ($assertSql !== null) $assertSql($sql);
        }
    });
}

recoveryTest('recovery dispatch is exact and bounded to three canonical names', static function(): void {
    foreach (RECOVERY_FILES as $file) if (!Uc010MigrationSafetyGuard::supportsFirstBlockRecovery($file)) throw new LogicException('Supported source not recognized');
    foreach (['other.sql', './'.RECOVERY_USOC, strtoupper(RECOVERY_USOC), '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'] as $file) {
        if (Uc010MigrationSafetyGuard::supportsFirstBlockRecovery($file)) throw new LogicException('Unsupported source accepted');
    }
});

foreach (RECOVERY_FILES as $file) {
    recoveryCase('missing objects emit additive source fragments '.$file, $file, false, null, null, false,
        static function(string $sql): void { if ($sql === 'DO 0' || !str_contains($sql, 'ALTER TABLE')) throw new LogicException('Missing additive work'); });
    recoveryCase('complete source contract plans DO 0 '.$file, $file, true, null, null, false,
        static function(string $sql): void { if ($sql !== 'DO 0') throw new LogicException('Exact completion did not plan no-op'); });
    recoveryCase('complete source postflight '.$file, $file, true, null, null, true);
    recoveryCase('incomplete source cannot pass postflight '.$file, $file, false, null, 'recovery is not complete', true);
    recoveryCase('nonempty USOC execution history blocks recovery '.$file, $file, true,
        static function(array &$f): void { $f['executions'] = 1; }, 'requires empty USOC execution history');
    foreach (['version-history', 'activation-history', 'singleton-missing', 'singleton-duplicate', 'singleton-id',
        'singleton-pointer', 'singleton-lock', 'singleton-bool-lock', 'singleton-primary'] as $kind) {
        recoveryCase($kind.' blocks recovery '.$file, $file, true, static function(array &$f) use ($kind): void {
            if ($kind === 'version-history') $f['versions'] = 1;
            if ($kind === 'activation-history') $f['activations'] = 1;
            if ($kind === 'singleton-missing') $f['state'] = [];
            if ($kind === 'singleton-duplicate') $f['state'][] = $f['state'][0];
            if ($kind === 'singleton-id') $f['state'][0]['ID'] = 2;
            if ($kind === 'singleton-pointer') $f['state'][0]['ACTIVE_UUID_VERSION'] = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
            if ($kind === 'singleton-lock') $f['state'][0]['LOCK_VERSION'] = 1;
            if ($kind === 'singleton-bool-lock') $f['state'][0]['LOCK_VERSION'] = false;
            if ($kind === 'singleton-primary') $f['primary'][0]['SUB_PART'] = 1;
        }, match ($kind) {
            'version-history', 'activation-history'=>'requires empty version and activation history',
            'singleton-primary'=>'singleton primary key',
            'singleton-bool-lock'=>'integer result',
            default=>'untouched initial singleton',
        });
    }
    foreach (['none', 'role-only', 'table-only', 'global-partial-revokes', 'unknown-revokes', 'bad-account', 'bad-grant'] as $kind) {
        recoveryCase('visibility '.$kind.' blocks '.$file, $file, true, static function(array &$f) use ($kind): void {
            if (in_array($kind, ['none','role-only'], true)) $f['grants'] = [];
            if ($kind === 'table-only') $f['grants'] = array_map(static fn(string $table): array=>['GRANT_SCOPE'=>'TABLE','TABLE_NAME'=>$table], array_keys($f['tables']));
            if ($kind === 'global-partial-revokes') $f['partial_revokes'] = 1;
            if ($kind === 'unknown-revokes') $f['partial_revokes'] = false;
            if ($kind === 'bad-account') $f['account'] = "bad'user@localhost";
            if ($kind === 'bad-grant') $f['grants'][] = ['GRANT_SCOPE'=>'ROLE','TABLE_NAME'=>null];
        }, 'trigger visibility');
    }
    recoveryCase('exact schema grant with partial revokes qualifies '.$file, $file, true,
        static function(array &$f): void { $f['partial_revokes'] = 1; $f['grants'] = [['GRANT_SCOPE'=>'SCHEMA','TABLE_NAME'=>null]]; });
    foreach ([['fail_prepare','information_schema.TABLES'], ['fail_execute','information_schema.COLUMNS'],
        ['fail_query','SELECT CURRENT_USER()']] as [$key,$needle]) {
        recoveryCase('false PDO '.$key.' blocks '.$file, $file, false, static function(array &$f) use ($key,$needle): void { $f[$key] = $needle; },
            $key === 'fail_query' ? 'trigger visibility' : 'query failed');
    }
}

foreach (['missing-table','view','myisam','missing-column','column-type','column-default','column-generated','column-collation'] as $kind) {
    recoveryCase('governance metadata '.$kind.' blocks before recovery', RECOVERY_USOC, false,
        static function(array &$f) use ($kind): void {
            if ($kind === 'missing-table') $f['tables']['sif_version'] = null;
            if ($kind === 'view') $f['tables']['sif_version']['TABLE_TYPE'] = 'VIEW';
            if ($kind === 'myisam') $f['tables']['sif_version']['ENGINE'] = 'MyISAM';
            if ($kind === 'missing-column') unset($f['tables']['sif_version']['columns']['STATUS']);
            if ($kind === 'column-type') $f['tables']['sif_version']['columns']['STATUS']['COLUMN_TYPE'] = 'varchar(1)';
            if ($kind === 'column-default') $f['tables']['sif_version']['columns']['STATUS']['COLUMN_DEFAULT'] = 'ACTIVE';
            if ($kind === 'column-generated') $f['tables']['sif_version']['columns']['STATUS']['GENERATION_EXPRESSION'] = '1';
            if ($kind === 'column-collation') $f['tables']['sif_version']['columns']['STATUS']['COLLATION_NAME'] = 'utf8mb4_0900_ai_ci';
        }, 'First-block');
}

foreach ([false, '', -1, '01', '1.0', '-0', PHP_INT_MAX.'0'] as $count) {
    recoveryCase('unknown count rejects '.get_debug_type($count).' '.(string)$count, RECOVERY_USOC, false,
        static function(array &$f) use ($count): void { $f['count_override'] = $count; },
        is_int($count) ? 'count is negative' : 'integer');
}

recoveryCase('invalid historic operations require review', RECOVERY_USOC, true,
    static function(array &$f): void { $f['invalid_operations'] = 1; }, 'historic USOC operations');
recoveryCase('old cancellation-only CHECK is never dropped', RECOVERY_USOC, true,
    static function(array &$f): void { $f['checks'][0]['CHECK_CLAUSE'] = "(`OPERATION` = _utf8mb4'CANCELLATION')"; }, 'existing CHECK');
foreach (['ENFORCED'=>'NO', 'TABLE_NAME'=>'other_table', 'CONSTRAINT_TYPE'=>'UNIQUE',
    'CHECK_CLAUSE'=>"( `OPERATION` in (_utf8mb4'CANCELLATION',_utf8mb4'COURSE_CHANGE'))"] as $key=>$value) {
    recoveryCase('USOC CHECK '.$key.' drift is review', RECOVERY_USOC, true,
        static function(array &$f) use ($key,$value): void { $f['checks'][0][$key] = $value; }, 'existing CHECK');
}
recoveryCase('duplicate CHECK rows are review', RECOVERY_USOC, true,
    static function(array &$f): void { $f['checks'][] = $f['checks'][0]; }, 'existing CHECK');
foreach (RECOVERY_FILES as $file) {
    recoveryCase('closed escaped native expressions are accepted '.$file, $file, true, static function(array &$f): void {
        foreach ($f['checks'] as &$row) $row['CHECK_CLAUSE'] = str_replace("'", "\\'", $row['CHECK_CLAUSE']);
        $f['generated'][0]['GENERATION_EXPRESSION'] = str_replace("'", "\\'", $f['generated'][0]['GENERATION_EXPRESSION']);
    });
}

foreach (['COLUMN_TYPE'=>'bigint', 'IS_NULLABLE'=>'NO', 'COLUMN_DEFAULT'=>'0', 'EXTRA'=>'VIRTUAL GENERATED',
    'CHARACTER_SET_NAME'=>'utf8mb4', 'COLLATION_NAME'=>'utf8mb4_unicode_ci', 'COLUMN_COMMENT'=>'unknown',
    'GENERATION_EXPRESSION'=>"(case when (`STATUS` = _utf8mb4'ACT IVE') then 1 else NULL end)"] as $key=>$value) {
    recoveryCase('generated column '.$key.' drift is review', RECOVERY_VERSION, true,
        static function(array &$f) use ($key,$value): void { $f['generated'][0][$key] = $value; }, 'generated column definition');
}
foreach (['NON_UNIQUE'=>1, 'SEQ_IN_INDEX'=>2, 'COLUMN_NAME'=>'STATUS', 'SUB_PART'=>1, 'COLLATION'=>'D',
    'INDEX_TYPE'=>'HASH', 'IS_VISIBLE'=>'NO', 'EXPRESSION'=>'1', 'INDEX_COMMENT'=>'unknown', 'PACKED'=>'YES'] as $key=>$value) {
    recoveryCase('ACTIVE unique index '.$key.' drift is review', RECOVERY_VERSION, true,
        static function(array &$f) use ($key,$value): void { $f['index'][0][$key] = $value; }, 'unique index definition');
}
recoveryCase('duplicate ACTIVE index metadata is review', RECOVERY_VERSION, true,
    static function(array &$f): void { $f['index'][] = $f['index'][0]; }, 'unique index definition');
recoveryCase('index without generated column is review', RECOVERY_VERSION, true,
    static function(array &$f): void { $f['generated'] = []; }, 'index exists without');
recoveryCase('exact generated column plus missing index adds only index', RECOVERY_VERSION, true,
    static function(array &$f): void { $f['index'] = []; }, null, false,
    static function(string $sql): void {
        if (!str_contains($sql, 'ADD UNIQUE KEY') || str_contains($sql, 'ADD COLUMN') || str_contains($sql, 'CREATE TRIGGER')) throw new LogicException('Safe partial recovery scope changed');
    });

foreach ([RECOVERY_VERSION=>0, RECOVERY_SINGLETON=>2] as $file=>$position) {
    recoveryCase('native trigger action final semicolon is accepted '.$file, $file, true,
        static function(array &$f): void {
            foreach ($f['triggers'] as &$row) $row['ACTION_STATEMENT'] .= ';';
        });
    recoveryCase('multiple final trigger semicolons remain unqualified '.$file, $file, true,
        static function(array &$f) use ($position): void { $f['triggers'][$position]['ACTION_STATEMENT'] .= ';;'; }, 'trigger definition');
    foreach (['EVENT_OBJECT_TABLE'=>'alien_table', 'ACTION_TIMING'=>'AFTER', 'EVENT_MANIPULATION'=>'INSERT',
        'ACTION_STATEMENT'=>"SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='different'", 'ACTION_ORDER'=>2,
        'ACTION_ORIENTATION'=>'STATEMENT'] as $key=>$value) {
        recoveryCase('immutable trigger '.$key.' drift is review '.$file, $file, true,
            static function(array &$f) use ($position,$key,$value): void { $f['triggers'][$position][$key] = $value; }, 'trigger definition');
    }
    foreach (['DEFINER'=>'other@localhost', 'SQL_MODE'=>'', 'CHARACTER_SET_CLIENT'=>'latin1',
        'COLLATION_CONNECTION'=>'utf8mb4_0900_ai_ci', 'DATABASE_COLLATION'=>'utf8mb4_0900_ai_ci'] as $key=>$value) {
        recoveryCase('immutable trigger '.$key.' context drift is review '.$file, $file, true,
            static function(array &$f) use ($position,$key,$value): void { $f['triggers'][$position][$key] = $value; }, 'trigger context');
    }
    recoveryCase('duplicate trigger metadata is review '.$file, $file, true,
        static function(array &$f) use ($position): void { $f['triggers'][] = $f['triggers'][$position]; }, 'trigger name/table');
    recoveryCase('unknown trigger name is review '.$file, $file, true,
        static function(array &$f) use ($position): void { $f['triggers'][$position]['TRIGGER_NAME'] = 'unreviewed_trigger'; }, 'trigger name/table');
    recoveryCase('missing trigger context does not qualify '.$file, $file, true,
        static function(array &$f): void { unset($f['context'][0]['SQL_MODE']); }, 'creation context');
}
recoveryCase('one missing immutable trigger is created without replacing its sibling', RECOVERY_VERSION, true,
    static function(array &$f): void { unset($f['triggers'][1]); }, null, false,
    static function(string $sql): void {
        if (substr_count($sql, 'CREATE TRIGGER') !== 1 || !str_contains($sql, 'trg_sif_version_activation_no_delete')
            || str_contains($sql, 'no_update')) throw new LogicException('Existing immutable trigger was not preserved');
    });
recoveryCase('canonical pointer UPDATE with possible effect is never omitted', RECOVERY_SINGLETON, true,
    static function(array &$f): void { $f['would_update'] = 1; }, 'UPDATE is not proven');

recoveryTest('source SHA change blocks before metadata or row reads', static function(): void {
    $dir = sys_get_temp_dir().'/prisma-recovery-source-'.bin2hex(random_bytes(8));
    if (!mkdir($dir, 0700)) throw new LogicException('Cannot create private source fixture');
    $file = $dir.'/'.RECOVERY_USOC;
    file_put_contents($file, file_get_contents(dirname(__DIR__).'/database/migrations/'.RECOVERY_USOC)."\n-- tampered fixture\n");
    try {
        $db = new RecoveryPdo(recoveryFixture());
        $caught = null;
        try { (new Uc010MigrationSafetyGuard())->firstBlockRecoverySql($db, $file); }
        catch (RuntimeException $error) { $caught = $error->getMessage(); }
        if ($caught === null || !str_contains($caught, 'immutable recovery source changed') || $db->queries !== [] || $db->writes !== 0) throw new LogicException('Source drift was not rejected first');
    } finally { unlink($file); rmdir($dir); }
});
recoveryTest('ordinary preflight does not gain implicit recovery', static function(): void {
    $db = new RecoveryPdo(recoveryFixture());
    $caught = null;
    try { (new Uc010MigrationSafetyGuard())->assertBefore($db, RECOVERY_USOC); }
    catch (RuntimeException $error) { $caught = $error->getMessage(); }
    if ($caught === null || !str_contains($caught, 'predecessor CHECK') || $db->writes !== 0) throw new LogicException('Ordinary guard was relaxed');
});

foreach ($sources as $file=>$hash) {
    if (!hash_equals($hash, hash_file('sha256', dirname(__DIR__).'/database/migrations/'.$file))) $failures[] = 'Canonical source mutated during pure tests: '.$file;
}
foreach ($failures as $error) fwrite(STDERR, 'FAIL '.$error."\n");
echo json_encode(['passed'=>$passed, 'failed'=>count($failures), 'database_connections'=>0,
    'sql_writes'=>0, 'canonical_sources_unchanged'=>true], JSON_THROW_ON_ERROR), "\n";
exit($failures === [] ? 0 : 1);
