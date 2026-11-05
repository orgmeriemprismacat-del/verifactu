<?php

declare(strict_types=1);

// Independent five-table metadata captured from the initial isolated schema.
// No MySQL, network, data rows, migrations or ledger writes are used here.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard;
use Prisma\Sif\Database\MigrationRunner;

final class DashboardGuardStatement extends PDOStatement
{
    private array $rows = [];
    private mixed $value = 0;
    public function __construct(private DashboardGuardPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        [$this->rows, $this->value] = $this->db->read($this->sql, $params ?? []);
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_KEY_PAIR) {
            $pairs = [];
            foreach ($this->rows as $row) { $values = array_values($row); $pairs[$values[0]] = $values[1]; }
            return $pairs;
        }
        return $this->rows;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->db->overrideCount&&str_contains($this->sql,'COUNT(*)')?$this->db->countValue:$this->value; }
    public function errorCode(): ?string { return str_contains($this->sql,'COUNT(*)')?$this->db->countState:'00000'; }
    public function errorInfo(): array { return ['00000',null,null]; }
}

final class DashboardGuardPdo extends PDO
{
    public int $writes = 0;
    public int $businessReads = 0;
    public array $ledger=[];public bool $overrideCount=false;public mixed $countValue=0;public string $countState='00000';
    public bool $invalidRows = false;
    public array $orphanTables = [];
    public string $currentSchema = 'migration_lab_dashboard_metadata';
    public array $extraConstraintRows = [];
    public array $queries = [];
    public string $currentAccount = 'dashboard_guard@localhost';
    public mixed $partialRevokes = 0;
    public bool $failPrivilegeQuery = false;
    public array $triggerGrants = [['GRANTEE' => "'dashboard_guard'@'localhost'", 'GRANT_SCOPE' => 'GLOBAL', 'TABLE_NAME' => null, 'SCHEMA_SCOPE' => '$SELF']];
    public function __construct(public array $fixture) {}
    public function read(string $sql, array $params): array
    {
        if (preg_match('/^SELECT\b/i', ltrim($sql)) !== 1) {
            ++$this->writes;
            throw new LogicException('Guard attempted a non-SELECT statement');
        }
        $this->queries[] = $sql;
        if ($sql === 'SELECT VERSION() AS DASHBOARD_MYSQL_VERSION') return [[['DASHBOARD_MYSQL_VERSION'=>'8.0.40']],0];
        if (str_starts_with($sql,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')) return [$this->ledger,0];
        if ($sql === 'SELECT DATABASE()') return [[], $this->currentSchema];
        if ($sql === 'SELECT CURRENT_USER()') return [[], $this->currentAccount];
        if ($sql === 'SELECT @@partial_revokes') return [[], $this->partialRevokes];
        if (str_contains($sql, 'information_schema.USER_PRIVILEGES')) {
            if ($this->failPrivilegeQuery) throw new PDOException('Privilege metadata unavailable');
            if (count($params) !== 8 || $params[0] !== $params[1] || $params[1] !== $params[2]
                || substr_count($sql, 'BINARY GRANTEE=BINARY ?') !== 3
                || substr_count($sql, 'BINARY TABLE_SCHEMA=BINARY DATABASE()') !== 2
            ) throw new LogicException('Privilege proof must be current-account and schema scoped');
            $rows = [];
            foreach ($this->triggerGrants as $grant) {
                if ($grant['GRANTEE'] !== $params[0]) continue;
                if ($grant['GRANT_SCOPE'] !== 'GLOBAL' && $grant['SCHEMA_SCOPE'] !== '$SELF') continue;
                if ($grant['GRANT_SCOPE'] === 'TABLE' && !in_array($grant['TABLE_NAME'], array_slice($params, 3), true)) continue;
                $rows[] = ['GRANT_SCOPE' => $grant['GRANT_SCOPE'], 'TABLE_NAME' => $grant['TABLE_NAME']];
            }
            return [$rows, 0];
        }
        if (str_contains($sql, 'information_schema.TABLES')) {
            $rows = [];
            foreach ($this->fixture['tables'] as $name => $table) {
                if (in_array($name, $params, true)) $rows[] = str_contains($sql,'TABLE_COLLATION')
                    ? ['TABLE_NAME'=>$name,'TABLE_TYPE'=>$table['table']['TABLE_TYPE'],'ENGINE'=>$table['table']['ENGINE'],
                        'TABLE_COLLATION'=>$table['table']['TABLE_COLLATION'],'CREATE_OPTIONS'=>$table['table']['CREATE_OPTIONS'],
                        'TABLE_COMMENT'=>$table['table']['TABLE_COMMENT']]
                    : ['TABLE_NAME' => $name, 'ENGINE' => $table['table']['ENGINE']];
            }
            return [$rows, 0];
        }
        if (str_contains($sql, 'information_schema.COLUMNS')) return [$this->fixture['tables'][$params[0]]['columns'], 0];
        if (str_contains($sql, 'information_schema.STATISTICS')) return [$this->fixture['tables'][$params[0]]['indexes'], 0];
        if (str_contains($sql, 'information_schema.KEY_COLUMN_USAGE')) {
            if ($params===[]) throw new LogicException('FK inspection requires selected dashboard tables');
            $rows = [];
            foreach ($this->fixture['tables'] as $name => $table) {
                if (!in_array($name,$params,true)) continue;
                foreach ($table['foreign_keys'] as $fk) {
                    $fk['TABLE_NAME'] = $name;
                    $fk['SAME_SCHEMA'] = ($fk['REFERENCED_SCHEMA'] ?? null) === '$SELF' ? 1 : 0;
                    $rows[] = $fk;
                }
            }
            usort($rows, static fn (array $a, array $b): int => [$a['TABLE_NAME'], $a['CONSTRAINT_NAME'], $a['ORDINAL_POSITION']]
                <=> [$b['TABLE_NAME'], $b['CONSTRAINT_NAME'], $b['ORDINAL_POSITION']]);
            return [$rows, 0];
        }
        if (str_contains($sql, 'information_schema.TABLE_CONSTRAINTS')) {
            if (str_contains($sql,'CHECK_CLAUSE')) {
                $rows=$this->extraConstraintRows;
                foreach($this->fixture['tables'] as $table)foreach($table['checks'] as $check)$rows[]=$check;
                usort($rows,static fn(array $a,array $b):int=>[$a['TABLE_NAME'],$a['CONSTRAINT_NAME']]<=>[$b['TABLE_NAME'],$b['CONSTRAINT_NAME']]);
                return [$rows,0];
            }
            return [[], array_sum(array_map(static fn (array $t): int => count($t['checks']), $this->fixture['tables']))];
        }
        if (str_contains($sql, 'information_schema.TRIGGERS')) {
            if (count($params) !== 5) throw new LogicException('All five dashboard tables must be inspected for triggers');
            return [[], count(array_filter($this->fixture['triggers'], static fn (array $t): bool =>
                in_array($t['EVENT_OBJECT_TABLE'], $params, true)))];
        }
        if (preg_match('/^SELECT COUNT\(\*\) FROM sif_/i', ltrim($sql)) === 1) {
            ++$this->businessReads;
            if (str_contains($sql,'NOT EXISTS')) {
                foreach($this->orphanTables as$table) if(str_contains($sql,'FROM '.$table.' AS child_row')) return [[],1];
                return [[],0];
            }
            return [[], $this->invalidRows ? 1 : 0];
        }
        throw new LogicException('Unexpected read-only query');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new DashboardGuardStatement($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $statement = new DashboardGuardStatement($this, $query);
        $statement->execute();
        return $statement;
    }
    public function exec(string $statement): int|false
    {
        ++$this->writes;
        throw new LogicException('Guard must never exec');
    }
}

$path = __DIR__ . '/Fixtures/unregistered-dashboard-metadata-2026-10-30-c23.json';
$fixture = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
$source = dirname(__DIR__, 2) . '/' . $fixture['provenance']['canonical_migration'];
if (!hash_equals($fixture['provenance']['canonical_migration_sha256'], (string) hash_file('sha256', $source))) {
    throw new RuntimeException('Canonical SQL changed: metadata fixture needs a new review');
}
$guard = new SifUnregisteredDashboardSchemaGuard();
$passed = 0; $failed = [];
function checkDashboard(string $name, callable $run): void
{
    global $passed, $failed;
    try { $run(); ++$passed; echo "PASS {$name}\n"; }
    catch (Throwable $error) { $failed[] = $name . ': ' . $error->getMessage(); }
}
function acceptDashboard(array $fixture): void
{
    global $guard;
    $db = new DashboardGuardPdo($fixture);
    $before = json_encode($fixture, JSON_THROW_ON_ERROR);
    $guard->assertBefore($db);
    if ($db->writes !== 0 || json_encode($db->fixture, JSON_THROW_ON_ERROR) !== $before) throw new LogicException('Guard changed state');
}
function rejectDashboard(string $label, callable $change, bool $invalidRows = false): void
{
    global $fixture, $guard;
    checkDashboard($label, static function () use ($fixture, $guard, $change, $invalidRows): void {
        $candidate = $fixture;
        $change($candidate);
        $db = new DashboardGuardPdo($candidate);
        $db->invalidRows = $invalidRows;
        try { $guard->assertBefore($db); }
        catch (RuntimeException $expected) {
            if ($db->writes !== 0) throw new LogicException('Rejected metadata must not write');
            if (!$invalidRows && $db->businessReads !== 0) throw new LogicException('Reject metadata before business reads');
            return;
        }
        throw new LogicException('Divergence was accepted');
    });
}
function editColumn(array &$candidate, string $table, string $name, string $property, mixed $value): void
{
    foreach ($candidate['tables'][$table]['columns'] as &$column) {
        if ($column['COLUMN_NAME'] === $name) { $column[$property] = $value; return; }
    }
    throw new LogicException('Fixture column not found');
}
function editIndex(array &$candidate, string $property, mixed $value): void
{
    $candidate['tables']['sif_panel_notification']['indexes'][0][$property] = $value;
}

checkDashboard('known initial five-table metadata and table defaults remain accepted', static fn () => acceptDashboard($fixture));
checkDashboard('absent dashboard remains a fresh candidate without writes', static function () use ($fixture): void {
    global $guard;
    $candidate = $fixture; $candidate['tables'] = [];
    $db = new DashboardGuardPdo($candidate); $db->triggerGrants = [];
    $guard->assertBefore($db);
    if (count($db->queries) !== 1 || $db->writes !== 0) throw new LogicException('Fresh install unexpectedly required trigger visibility');
});
function privilegeCase(string $name, array $grants, bool $allowed, string $account = 'dashboard_guard@localhost', mixed $partialRevokes = 0): void
{
    global $fixture, $guard;
    checkDashboard($name, static function () use ($fixture, $guard, $grants, $allowed, $account, $partialRevokes): void {
        $db = new DashboardGuardPdo($fixture); $db->triggerGrants = $grants; $db->currentAccount = $account;
        $db->partialRevokes = $partialRevokes;
        try { $guard->assertBefore($db); }
        catch (RuntimeException $error) {
            if (!$allowed && str_contains($error->getMessage(), 'trigger visibility') && $db->writes === 0 && $db->businessReads === 0) return;
            throw $error;
        }
        if (!$allowed || $db->writes !== 0) throw new LogicException('Unqualified trigger visibility accepted');
    });
}
$directSchema = [['GRANTEE' => "'dashboard_guard'@'localhost'", 'GRANT_SCOPE' => 'SCHEMA', 'TABLE_NAME' => null, 'SCHEMA_SCOPE' => '$SELF']];
$directTables = [];
foreach (array_keys($fixture['tables']) as $table) $directTables[] = ['GRANTEE' => "'dashboard_guard'@'localhost'", 'GRANT_SCOPE' => 'TABLE', 'TABLE_NAME' => $table, 'SCHEMA_SCOPE' => '$SELF'];
privilegeCase('direct schema TRIGGER grant proves visibility', $directSchema, true);
privilegeCase('direct TRIGGER grants on all five tables prove visibility', $directTables, true);
privilegeCase('empty privileges cannot prove zero hidden triggers', [], false);
privilegeCase('role-only privileges remain unqualified', [['GRANTEE' => "'dashboard_role'@'%'", 'GRANT_SCOPE' => 'GLOBAL', 'TABLE_NAME' => null, 'SCHEMA_SCOPE' => '$SELF']], false);
privilegeCase('another account global grant cannot prove current visibility', [['GRANTEE' => "'other_guard'@'localhost'", 'GRANT_SCOPE' => 'GLOBAL', 'TABLE_NAME' => null, 'SCHEMA_SCOPE' => '$SELF']], false);
privilegeCase('case-different account global grant cannot prove current visibility', [['GRANTEE' => "'Dashboard_guard'@'localhost'", 'GRANT_SCOPE' => 'GLOBAL', 'TABLE_NAME' => null, 'SCHEMA_SCOPE' => '$SELF']], false);
$otherSchema = $directSchema; $otherSchema[0]['SCHEMA_SCOPE'] = 'another_schema';
privilegeCase('another schema grant cannot prove current visibility', $otherSchema, false);
privilegeCase('four table grants cannot prove visibility of the fifth', array_slice($directTables, 0, 4), false);
$duplicateTable = array_slice($directTables, 0, 4); $duplicateTable[] = $directTables[0];
privilegeCase('duplicate table grants cannot cover a missing table', $duplicateTable, false);
privilegeCase('unsupported account quoting remains unqualified', [], false, "dash'guard@localhost");
privilegeCase('global TRIGGER cannot prove visibility with partial revokes active', (new DashboardGuardPdo($fixture))->triggerGrants, false, 'dashboard_guard@localhost', 1);
privilegeCase('direct schema grant proves visibility with partial revokes active', $directSchema, true, 'dashboard_guard@localhost', 1);
privilegeCase('all five direct table grants prove visibility with partial revokes active', $directTables, true, 'dashboard_guard@localhost', 1);
privilegeCase('unknown partial-revoke state remains unqualified', $directSchema, false, 'dashboard_guard@localhost', null);
checkDashboard('privilege metadata query error blocks before business data or writes', static function () use ($fixture, $guard): void {
    $db = new DashboardGuardPdo($fixture); $db->failPrivilegeQuery = true;
    try { $guard->assertBefore($db); }
    catch (PDOException $error) {
        if ($db->writes === 0 && $db->businessReads === 0) return;
        throw new LogicException('Privilege query error changed state');
    }
    throw new LogicException('Unavailable privilege proof was accepted');
});
checkDashboard('integer display widths do not change storage identity', static function () use ($fixture): void {
    $candidate = $fixture;
    editColumn($candidate, 'sif_panel_notification_target', 'ID', 'COLUMN_TYPE', 'bigint(20) unsigned');
    editColumn($candidate, 'sif_dashboard_alert_rule', 'WINDOW_MINUTES', 'COLUMN_TYPE', 'int(10) unsigned');
    editColumn($candidate, 'sif_dashboard_alert_rule', 'ENABLED', 'COLUMN_TYPE', 'tinyint');
    acceptDashboard($candidate);
});
checkDashboard('optional DEFAULT_GENERATED marker on the same timestamp expression', static function () use ($fixture): void {
    $candidate = $fixture;
    foreach ($candidate['tables'] as &$table) foreach ($table['columns'] as &$column) {
        $column['EXTRA'] = trim(str_replace('DEFAULT_GENERATED', '', $column['EXTRA']));
    }
    acceptDashboard($candidate);
});
checkDashboard('restrictive FK spelling NO ACTION and RESTRICT are equivalent', static function () use ($fixture): void {
    $candidate = $fixture;
    foreach ($candidate['tables'] as &$table) foreach ($table['foreign_keys'] as &$fk) {
        $fk['UPDATE_RULE'] = 'RESTRICT'; $fk['DELETE_RULE'] = 'RESTRICT';
    }
    acceptDashboard($candidate);
});
checkDashboard('unrelated triggers are outside the dashboard guard', static function () use ($fixture): void {
    $candidate = $fixture; $candidate['triggers'][] = ['EVENT_OBJECT_TABLE' => 'another_domain']; acceptDashboard($candidate);
});

foreach ([
    'same name with shorter type' => ['TITLE', 'COLUMN_TYPE', 'varchar(179)'],
    'same name with nullable drift' => ['TITLE', 'IS_NULLABLE', 'YES'],
    'same name with unexpected literal default' => ['TITLE', 'COLUMN_DEFAULT', 'changed'],
    'character set drift' => ['TITLE', 'CHARACTER_SET_NAME', 'latin1'],
    'column collation drift' => ['TITLE', 'COLLATION_NAME', 'utf8mb4_0900_ai_ci'],
    'generated expression drift' => ['TITLE', 'GENERATION_EXPRESSION', 'lower(EVENT_KEY)'],
    'unknown column EXTRA' => ['TITLE', 'EXTRA', 'INVISIBLE'],
    'timestamp precision drift' => ['PUBLISHED_AT', 'COLUMN_TYPE', 'datetime'],
    'timestamp default drift' => ['PUBLISHED_AT', 'COLUMN_DEFAULT', 'CURRENT_TIMESTAMP'],
    'missing timestamp ON UPDATE' => ['UPDATED_AT', 'EXTRA', 'DEFAULT_GENERATED'],
    'unknown timestamp EXTRA' => ['UPDATED_AT', 'EXTRA', 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP(6) INVISIBLE'],
    'unknown metadata marker on literal default' => ['SEVERITY', 'EXTRA', 'DEFAULT_GENERATED'],
] as $label => [$name, $property, $value]) {
    rejectDashboard($label, static fn (array &$candidate) => editColumn($candidate, 'sif_panel_notification', $name, $property, $value));
}
rejectDashboard('integer unsigned drift', static fn (array &$candidate) => editColumn($candidate, 'sif_panel_notification_target', 'ID', 'COLUMN_TYPE', 'bigint'));
rejectDashboard('missing auto increment', static fn (array &$candidate) => editColumn($candidate, 'sif_panel_notification_target', 'ID', 'EXTRA', ''));
rejectDashboard('decimal scale drift', static fn (array &$candidate) => editColumn($candidate, 'sif_dashboard_alert_rule', 'THRESHOLD_VALUE', 'COLUMN_TYPE', 'decimal(18,3)'));
rejectDashboard('JSON nullable drift', static fn (array &$candidate) => editColumn($candidate, 'sif_dashboard_user_preference', 'SETTINGS_JSON', 'IS_NULLABLE', 'YES'));
rejectDashboard('partial dashboard is still rejected', static function (array &$candidate): void { unset($candidate['tables']['sif_dashboard_user_preference']); });
rejectDashboard('extra column rejected', static function (array &$candidate): void {
    $column = $candidate['tables']['sif_panel_notification']['columns'][0]; $column['COLUMN_NAME'] = 'EXTRA_COLUMN';
    $candidate['tables']['sif_panel_notification']['columns'][] = $column;
});
rejectDashboard('column ordering drift', static function (array &$candidate): void { $candidate['tables']['sif_panel_notification']['columns'] = array_reverse($candidate['tables']['sif_panel_notification']['columns']); });
foreach (['prefix index' => ['SUB_PART', 4], 'invisible index' => ['IS_VISIBLE', 'NO'],
          'functional index' => ['EXPRESSION', 'lower(EVENT_KEY)'], 'descending index' => ['COLLATION', 'D'],
          'different index implementation' => ['INDEX_TYPE', 'HASH'], 'index part ordinal drift' => ['SEQ_IN_INDEX', 2]] as $label => [$property, $value]) {
    rejectDashboard($label, static fn (array &$candidate) => editIndex($candidate, $property, $value));
}
rejectDashboard('unexpected index rejected', static function (array &$candidate): void {
    $index = $candidate['tables']['sif_panel_notification']['indexes'][0]; $index['INDEX_NAME'] = 'idx_unreviewed';
    $candidate['tables']['sif_panel_notification']['indexes'][] = $index;
});
foreach (['cross-schema FK' => ['REFERENCED_SCHEMA', 'another_schema'], 'delete cascade FK' => ['DELETE_RULE', 'CASCADE'],
          'update cascade FK' => ['UPDATE_RULE', 'CASCADE'], 'different FK name' => ['CONSTRAINT_NAME', 'fk_other'],
          'different FK target' => ['REFERENCED_TABLE_NAME', 'factura'], 'composite FK drift' => ['ORDINAL_POSITION', 2]] as $label => [$property, $value]) {
    rejectDashboard($label, static function (array &$candidate) use ($property, $value): void {
        $candidate['tables']['sif_panel_notification_target']['foreign_keys'][0][$property] = $value;
    });
}
rejectDashboard('duplicate FK cannot overwrite the expected edge', static function (array &$candidate): void {
    $fk = $candidate['tables']['sif_panel_notification_target']['foreign_keys'][0]; $fk['CONSTRAINT_NAME'] = 'fk_duplicate';
    $candidate['tables']['sif_panel_notification_target']['foreign_keys'][] = $fk;
});
rejectDashboard('unexpected FK on another dashboard table', static function (array &$candidate): void {
    $candidate['tables']['sif_dashboard_user_preference']['foreign_keys'][] = $candidate['tables']['sif_panel_notification_target']['foreign_keys'][0];
});
rejectDashboard('unexpected trigger cannot be adopted', static function (array &$candidate): void { $candidate['triggers'][] = ['EVENT_OBJECT_TABLE' => 'sif_dashboard_alert_rule']; });
rejectDashboard('existing dashboard CHECKs remain blocked without ledger', static function (array &$candidate): void { $candidate['tables']['sif_panel_notification']['checks'][] = ['CONSTRAINT_NAME' => 'already_added']; });
rejectDashboard('invalid existing business rows remain blocked', static fn (array &$candidate) => null, true);
checkDashboard('replay of the read-only guard changes no state', static function () use ($fixture, $guard): void {
    $db = new DashboardGuardPdo($fixture); $before = json_encode($db->fixture, JSON_THROW_ON_ERROR);
    $guard->assertBefore($db); $guard->assertBefore($db);
    if ($db->writes !== 0 || $before !== json_encode($db->fixture, JSON_THROW_ON_ERROR)) throw new LogicException('Read-only replay changed state');
});

// Independent native8CHECK metadata captured from the immutable source25 in
// MySQL8.0.40; no business values or ledger rows are included.
$recoveryCheckOracle=json_decode(<<<'DASHBOARD_CHECK_METADATA'
[
  {
    "TABLE_NAME": "sif_dashboard_alert_rule",
    "CONSTRAINT_NAME": "chk_sif_dashboard_alert_operator",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`COMPARISON_OPERATOR` in (_utf8mb4\\'>\\',_utf8mb4\\'>=\\',_utf8mb4\\'<\\',_utf8mb4\\'<=\\',_utf8mb4\\'=\\',_utf8mb4\\'!=\\'))"
  },
  {
    "TABLE_NAME": "sif_dashboard_alert_rule",
    "CONSTRAINT_NAME": "chk_sif_dashboard_alert_severity",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`SEVERITY` in (_utf8mb4\\'INFO\\',_utf8mb4\\'LOW\\',_utf8mb4\\'MEDIUM\\',_utf8mb4\\'HIGH\\',_utf8mb4\\'CRITICAL\\'))"
  },
  {
    "TABLE_NAME": "sif_panel_notification",
    "CONSTRAINT_NAME": "chk_sif_panel_notification_severity",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`SEVERITY` in (_utf8mb4\\'INFO\\',_utf8mb4\\'LOW\\',_utf8mb4\\'MEDIUM\\',_utf8mb4\\'HIGH\\',_utf8mb4\\'CRITICAL\\'))"
  },
  {
    "TABLE_NAME": "sif_panel_notification",
    "CONSTRAINT_NAME": "chk_sif_panel_notification_status",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`STATUS` in (_utf8mb4\\'ACTIVE\\',_utf8mb4\\'RESOLVED\\',_utf8mb4\\'WITHDRAWN\\'))"
  },
  {
    "TABLE_NAME": "sif_panel_notification_target",
    "CONSTRAINT_NAME": "chk_sif_panel_target_all",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "((`TARGET_TYPE` <> _utf8mb4\\'ALL\\') or (`TARGET_KEY` = _utf8mb4\\'*\\'))"
  },
  {
    "TABLE_NAME": "sif_panel_notification_target",
    "CONSTRAINT_NAME": "chk_sif_panel_target_channel",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`CHANNEL` in (_utf8mb4\\'SIF_PANEL\\',_utf8mb4\\'INTRANET\\'))"
  },
  {
    "TABLE_NAME": "sif_panel_notification_target",
    "CONSTRAINT_NAME": "chk_sif_panel_target_type",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`TARGET_TYPE` in (_utf8mb4\\'USER\\',_utf8mb4\\'ROLE\\',_utf8mb4\\'ALL\\'))"
  },
  {
    "TABLE_NAME": "sif_panel_notification_user_state",
    "CONSTRAINT_NAME": "chk_sif_panel_user_state_channel",
    "CONSTRAINT_TYPE": "CHECK",
    "ENFORCED": "YES",
    "CHECK_CLAUSE": "(`CHANNEL` in (_utf8mb4\\'SIF_PANEL\\',_utf8mb4\\'INTRANET\\'))"
  }
]
DASHBOARD_CHECK_METADATA,true,512,JSON_THROW_ON_ERROR);
$completeRecovery=$fixture;
foreach($completeRecovery['tables'] as &$table)$table['table']['TABLE_COLLATION']='utf8mb4_unicode_ci';unset($table);
foreach($recoveryCheckOracle as $check)$completeRecovery['tables'][$check['TABLE_NAME']]['checks'][]=$check;
function verifyDashboardRecovery(array $candidate,int $chunks,int $checks,bool $complete=true,?callable $configure=null):void {
    global $source;
    $db=new DashboardGuardPdo($candidate);if($configure!==null)$configure($db);
    $before=json_encode($candidate,JSON_THROW_ON_ERROR);$guard=new SifUnregisteredDashboardSchemaGuard();
    $statements=$guard->executionStatements($db,$source);
    if(count($statements)!==$chunks)throw new LogicException('Recovery CREATE count differs');
    foreach($statements as $sql)if(!str_starts_with($sql,'CREATE TABLE IF NOT EXISTS ')||preg_match('/(?:^|\n)\s*(?:DROP|TRUNCATE|INSERT\s+INTO|UPDATE\s+[A-Za-z_]|DELETE\s+FROM|GRANT|REVOKE)\b/',$sql))throw new LogicException('Recovery returned an effect outside canonical CREATE');
    $state=$guard->inspectRecovery($db,$source);
    if($state['canonical_check_count']!==$checks||$state['source25_creates_checks_on_existing_tables']!==false)throw new LogicException('Recovery CHECK metadata differs');
    if($checks===0&&$chunks===0&&$state['deferred_check_count']!==8)throw new LogicException('Legacy CHECKs must remain deferred to88');
    if($complete)$guard->assertAfter($db,$source);
    else {try{$guard->assertAfter($db,$source);throw new LogicException('Incomplete25 accepted after');}catch(RuntimeException){}}
    if($db->writes!==0||json_encode($db->fixture,JSON_THROW_ON_ERROR)!==$before)throw new LogicException('Recovery metadata changed state');
}
function rejectDashboardRecovery(array $candidate,?callable $configure=null):void {
    global $source;
    $db=new DashboardGuardPdo($candidate);if($configure!==null)$configure($db);
    try{(new SifUnregisteredDashboardSchemaGuard())->executionSql($db,$source);}
    catch(RuntimeException){if($db->writes!==0)throw new LogicException('Rejected recovery wrote SQL');return;}
    throw new LogicException('Expected dashboard recovery review');
}
checkDashboard('recovery legacy5 zeroCHECKs remains no-op and deferred88',static fn()=>verifyDashboardRecovery($fixture,0,0));
checkDashboard('recovery canonical5 eightCHECKs is complete',static fn()=>verifyDashboardRecovery($completeRecovery,0,8));
for($n=0;$n<5;$n++)checkDashboard('recovery exact fresh table prefix'.$n,static function()use($completeRecovery,$n):void{
    $candidate=$completeRecovery;$candidate['tables']=array_slice($candidate['tables'],0,$n,true);
    $groups=[0,2,5,6,6];verifyDashboardRecovery($candidate,5-$n,$groups[$n],false);
});
checkDashboard('recovery nonprefix partial tables require review',static function()use($completeRecovery):void{$candidate=$completeRecovery;unset($candidate['tables']['sif_panel_notification_target']);rejectDashboardRecovery($candidate);});
checkDashboard('recovery legacy partial0CHECKs requires review',static function()use($fixture):void{$candidate=$fixture;array_pop($candidate['tables']);rejectDashboardRecovery($candidate);});
checkDashboard('recovery mixed canonical and missingCHECKs requires review',static function()use($completeRecovery):void{$candidate=$completeRecovery;array_pop($candidate['tables']['sif_panel_notification']['checks']);rejectDashboardRecovery($candidate);});
foreach(['CHECK_CLAUSE'=>"(`SEVERITY` = _utf8mb4'INFO')",'ENFORCED'=>'NO','CONSTRAINT_NAME'=>'unknown_check','TABLE_NAME'=>'another_domain','CONSTRAINT_TYPE'=>'UNIQUE'] as $property=>$value){
    checkDashboard('recovery CHECK '.$property.' drift requires review',static function()use($completeRecovery,$property,$value):void{
        $candidate=$completeRecovery;$candidate['tables']['sif_panel_notification']['checks'][0][$property]=$value;rejectDashboardRecovery($candidate);
    });
}
checkDashboard('recovery canonical CHECK name outside dashboard is blocked',static function()use($fixture,$recoveryCheckOracle):void{
    rejectDashboardRecovery($fixture,static function(DashboardGuardPdo $db)use($recoveryCheckOracle):void{$row=$recoveryCheckOracle[0];$row['TABLE_NAME']='another_domain';$db->extraConstraintRows[]=$row;});
});
checkDashboard('recovery malformed base column remains blocked',static function()use($completeRecovery):void{$candidate=$completeRecovery;editColumn($candidate,'sif_panel_notification','TITLE','COLUMN_TYPE','varchar(179)');rejectDashboardRecovery($candidate);});
checkDashboard('recovery unknown trigger remains blocked',static function()use($completeRecovery):void{$candidate=$completeRecovery;$candidate['triggers'][]=['EVENT_OBJECT_TABLE'=>'sif_panel_notification'];rejectDashboardRecovery($candidate);});
checkDashboard('recovery incompatible existing rows remain blocked',static fn()=>rejectDashboardRecovery($fixture,static function(DashboardGuardPdo $db):void{$db->invalidRows=true;}));
checkDashboard('recovery requires whole schema visibility',static fn()=>rejectDashboardRecovery($fixture,static function(DashboardGuardPdo $db):void{$db->triggerGrants=array_map(static fn(string $n):array=>['GRANTEE'=>"'dashboard_guard'@'localhost'",'GRANT_SCOPE'=>'TABLE','TABLE_NAME'=>$n,'SCHEMA_SCOPE'=>'$SELF'],array_keys($db->fixture['tables']));}));
checkDashboard('recovery rejects DEV metadata context',static fn()=>rejectDashboardRecovery($fixture,static function(DashboardGuardPdo $db):void{$db->currentSchema='sif_dev';}));
checkDashboard('recovery valid original selected26 context',static function()use($fixture,$source):void{
    $plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    $db=new DashboardGuardPdo($fixture);$selected=array_slice(array_column($plan['files'],'migration_file'),0,26);
    if((new SifUnregisteredDashboardSchemaGuard())->executionSql($db,$source,$selected)!=='DO 0')throw new LogicException('Selected context differs');
});
checkDashboard('recovery valid original selected37 context retains legacy no-op',static function()use($fixture,$source):void{
    $plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    $db=new DashboardGuardPdo($fixture);$selected=array_slice(array_column($plan['files'],'migration_file'),0,37);
    $guard=new SifUnregisteredDashboardSchemaGuard();
    if($guard->executionSql($db,$source,$selected)!=='DO 0'
        ||$guard->inspectRecovery($db,$source,$selected)['review_binding_profile']!=='LEGACY_ZERO_CHECKS')throw new LogicException('Selected37 legacy context differs');
    if($db->writes!==0)throw new LogicException('Selected37 context wrote SQL');
});
foreach(['source90','gapped37']as$kind)checkDashboard('recovery '.$kind.' context rejected before metadata',static function()use($fixture,$source,$kind):void{
    $plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    $selected=array_slice(array_column($plan['files'],'migration_file'),0,$kind==='source90'?88:37);
    if($kind==='source90')array_push($selected,'2026_10_30_000001_widen_uc090_reviewer_action_code.sql','unknown_ninetieth_source.sql');
    if($kind==='gapped37')$selected[36]=$plan['files'][37]['migration_file'];
    $db=new DashboardGuardPdo($fixture);$caught=null;
    try{(new SifUnregisteredDashboardSchemaGuard())->executionSql($db,$source,$selected);}catch(RuntimeException$error){$caught=$error->getMessage();}
    if($caught!=='UC010 governance prefix recovery blocked: selected names are not an original bounded prefix'||$db->queries!==[]||$db->writes!==0)throw new LogicException('Unqualified context reached metadata');
});
checkDashboard('recovery arbitrary selected context blocked before SQL',static function()use($fixture,$source):void{
    $db=new DashboardGuardPdo($fixture);try{(new SifUnregisteredDashboardSchemaGuard())->executionSql($db,$source,[$source]);throw new LogicException('Arbitrary context accepted');}catch(RuntimeException){}
    if($db->queries!==[])throw new LogicException('Invalid context queried DB');
});

function dashboardProfileReview(DashboardGuardPdo $db): array
{
    $root=dirname(__DIR__,2);$runner=new MigrationRunner($root.'/sif/database');
    $plan=json_decode(file_get_contents($root.'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    $selected=array_slice(array_column($plan['files'],'migration_file'),0,26);
    $binding=(new ReflectionMethod(MigrationRunner::class,'structureDashboardProfileBinding'))->invoke($runner,$db,$selected);
    return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1','review_binding'=>$binding,
        'review_binding_sha256'=>(new ReflectionMethod(MigrationRunner::class,'structureDigest'))->invoke($runner,$binding)];
}
function compareDashboardProfileReviews(array $reviewed,array $fresh,bool $reject):void
{
    $runner=new MigrationRunner(dirname(__DIR__).'/database');
    $compare=new ReflectionMethod(MigrationRunner::class,'assertReviewedStructurePrefixBinding');
    $caught=null;try{$compare->invoke($runner,$reviewed,$fresh);}catch(RuntimeException $error){$caught=$error->getMessage();}
    if($reject?$caught!=='REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED':$caught!==null)throw new LogicException('Wrong dashboard profile binding outcome');
}
$freshCandidate=$completeRecovery;$freshCandidate['tables']=[];
$freshProfileReview=dashboardProfileReview(new DashboardGuardPdo($freshCandidate));
for($n=0;$n<=5;$n++)checkDashboard('review binding stable through canonical dashboard prefix'.$n,static function()use($completeRecovery,$freshProfileReview,$n):void{
    $candidate=$completeRecovery;$candidate['tables']=array_slice($candidate['tables'],0,$n,true);
    $db=new DashboardGuardPdo($candidate);$review=dashboardProfileReview($db);
    if($review['review_binding']!==['dashboard25_profile'=>'CANONICAL_CREATION_OR_COMPLETE','dashboard_table_definition_profile'=>'CANONICAL_CREATE'])throw new LogicException('Fresh provenance class differs');
    compareDashboardProfileReviews($freshProfileReview,$review,false);
    if($db->writes!==0)throw new LogicException('Profile binding wrote SQL');
});
checkDashboard('review binding rejects all eight CHECKs disappearing from a reviewed fresh install',static function()use($fixture,$freshProfileReview):void{
    $db=new DashboardGuardPdo($fixture);$legacy=dashboardProfileReview($db);
    if($legacy['review_binding']!==['dashboard25_profile'=>'LEGACY_ZERO_CHECKS','dashboard_table_definition_profile'=>'LEGACY_INITIAL95'])throw new LogicException('Legacy provenance class differs');
    compareDashboardProfileReviews($freshProfileReview,$legacy,true);
    if($db->writes!==0)throw new LogicException('Profile drift wrote SQL');
});
checkDashboard('review binding rejects canonical CHECKs appearing during a reviewed legacy no-op',static function()use($fixture,$completeRecovery):void{
    $legacy=dashboardProfileReview(new DashboardGuardPdo($fixture));
    $db=new DashboardGuardPdo($completeRecovery);compareDashboardProfileReviews($legacy,dashboardProfileReview($db),true);
    if($db->writes!==0)throw new LogicException('Profile drift wrote SQL');
});
checkDashboard('review binding rejects table-default vector switching with unchanged zero-CHECK profile',static function()use($fixture):void{
    $legacy=dashboardProfileReview(new DashboardGuardPdo($fixture));
    $canonicalDefaults=$fixture;
    foreach($canonicalDefaults['tables']as&$table)$table['table']['TABLE_COLLATION']='utf8mb4_unicode_ci';unset($table);
    $db=new DashboardGuardPdo($canonicalDefaults);$changed=dashboardProfileReview($db);
    if($legacy['review_binding']['dashboard25_profile']!==$changed['review_binding']['dashboard25_profile']
        ||$changed['review_binding']['dashboard_table_definition_profile']!=='CANONICAL_CREATE')throw new LogicException('Independent table-default fixture differs');
    compareDashboardProfileReviews($legacy,$changed,true);
    if($db->writes!==0)throw new LogicException('Table-default binding wrote SQL');
});
checkDashboard('review binding preserves zero-CHECK legacy no-op on replay',static function()use($fixture):void{
    $db=new DashboardGuardPdo($fixture);$review=dashboardProfileReview($db);
    compareDashboardProfileReviews($review,dashboardProfileReview($db),false);
    if($db->writes!==0)throw new LogicException('Legacy replay wrote SQL');
});

foreach(['sif_panel_notification_target','sif_panel_notification_user_state']as$orphanTable) {
    checkDashboard('recovery detects existing FK orphan in '.$orphanTable,static function()use($fixture,$source,$orphanTable):void {
        $db=new DashboardGuardPdo($fixture);$db->orphanTables=[$orphanTable];
        $caught=null;try{(new SifUnregisteredDashboardSchemaGuard())->executionSql($db,$source);}catch(RuntimeException$error){$caught=$error->getMessage();}
        if($caught!=='Pre-existing SIF dashboard contains FK orphans: '.$orphanTable)throw new LogicException('Existing FK orphan was not rejected');
        if($db->writes!==0)throw new LogicException('Orphan check wrote SQL');
    });
}

// C23 complete table defaults/options/comments are independent of columns.
foreach(['collation','mixed_defaults','table_comment','create_options','column_comment']as$kind)checkDashboard('recovery rejects unknown full metadata '.$kind,static function()use($fixture,$kind):void{
 $bad=$fixture;
 if($kind==='collation')$bad['tables']['sif_panel_notification']['table']['TABLE_COLLATION']='utf8mb4_bin';
 if($kind==='mixed_defaults')$bad['tables']['sif_panel_notification']['table']['TABLE_COLLATION']='utf8mb4_unicode_ci';
 if($kind==='table_comment')$bad['tables']['sif_panel_notification']['table']['TABLE_COMMENT']='unreviewed';
 if($kind==='create_options')$bad['tables']['sif_panel_notification']['table']['CREATE_OPTIONS']='row_format=COMPRESSED';
 if($kind==='column_comment')$bad['tables']['sif_panel_notification']['columns'][0]['COLUMN_COMMENT']='unreviewed';
 rejectDashboardRecovery($bad);
});
$knownSources=Prisma\Sif\Database\SifBaselineCheckContractManifest::load()['source_files_sha256'];
function dashboardLedgerRows(array $map):array{ksort($map);$rows=[];foreach($map as$n=>$h)$rows[]=['MIGRATION_FILE'=>$n,'SHA256'=>$h];return$rows;}
function dashboardOrdinaryDb(array $candidate,string $sourceName,bool $registered=false):DashboardGuardPdo{
 global$knownSources;$db=new DashboardGuardPdo($candidate);$db->currentSchema='ordinary_metadata_only';$map=array_filter($knownSources,static fn(string$n):bool=>strcmp($n,$sourceName)<0,ARRAY_FILTER_USE_KEY);if($registered)$map[$sourceName]=$knownSources[$sourceName];$db->ledger=dashboardLedgerRows($map);return$db;
}
function dashboardOrdinaryReview(callable $call,DashboardGuardPdo $db):void{try{$call();}catch(RuntimeException){if($db->writes!==0)throw new LogicException('Ordinaryreview attemptedwrite');return;}throw new LogicException('ExpectedordinaryREVIEW');}
$reconcile=dirname($source).'/'.SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION;
checkDashboard('ordinary25 resumes exact fresh CREATE chunks and final registered replay without lab context',static function()use($completeRecovery,$source,$knownSources):void{
 $empty=$completeRecovery;$empty['tables']=[];$db=dashboardOrdinaryDb($empty,basename($source));$guard=new SifUnregisteredDashboardSchemaGuard();
 foreach(array_keys($completeRecovery['tables'])as$i=>$table){if(count($guard->ordinaryExecutionStatements($db,$source))!==5-$i)throw new LogicException('Freshordinarychunks differ');$db->fixture['tables'][$table]=$completeRecovery['tables'][$table];$guard->ordinaryExecutionStatements($db,$source);}
 $guard->assertAfterOrdinary($db,$source);$db->ledger[]= ['MIGRATION_FILE'=>basename($source),'SHA256'=>$knownSources[basename($source)]];$guard->assertRegisteredOrdinary($db,$source);if($guard->ordinaryExecutionStatements($db,$source)!==[]||$db->writes!==0)throw new LogicException('Ordinary25replay altered');
});
foreach(['legacy0','canonical8']as$kind)checkDashboard('ordinary25 exact '.$kind.' completed no-op before source record',static function()use($kind,$fixture,$completeRecovery,$source):void{
 $db=dashboardOrdinaryDb($kind==='legacy0'?$fixture:$completeRecovery,basename($source));$guard=new SifUnregisteredDashboardSchemaGuard();if($guard->ordinaryExecutionStatements($db,$source)!==[])throw new LogicException('Completed25reissuedCREATE');$guard->assertAfterOrdinary($db,$source);
});
$checkOrder=['chk_sif_panel_notification_severity','chk_sif_panel_notification_status','chk_sif_panel_target_channel','chk_sif_panel_target_type','chk_sif_panel_target_all','chk_sif_panel_user_state_channel','chk_sif_dashboard_alert_operator','chk_sif_dashboard_alert_severity'];
$checkByName=[];foreach($recoveryCheckOracle as$c)$checkByName[$c['CONSTRAINT_NAME']]=$c;
checkDashboard('ordinary88 ADD-only prefix progress, completed-before-record resume and registered replay',static function()use($fixture,$reconcile,$checkOrder,$checkByName,$knownSources):void{
 $db=dashboardOrdinaryDb($fixture,basename($reconcile));$guard=new SifUnregisteredDashboardSchemaGuard();
 foreach($checkOrder as$i=>$name){$actions=$guard->ordinaryExecutionStatements($db,$reconcile);if(count($actions)!==8-$i||!str_starts_with($actions[0],'ALTER TABLE `'))throw new LogicException('Ordinary88chunks differ');$c=$checkByName[$name];$db->fixture['tables'][$c['TABLE_NAME']]['checks'][]=$c;$guard->ordinaryExecutionStatements($db,$reconcile);}
 $guard->assertAfterOrdinary($db,$reconcile);if($guard->ordinaryExecutionStatements($db,$reconcile)!==[])throw new LogicException('Exact88resumehasDDL');$db->ledger[]=['MIGRATION_FILE'=>basename($reconcile),'SHA256'=>$knownSources[basename($reconcile)]];$guard->assertRegisteredOrdinary($db,$reconcile);if($db->writes!==0)throw new LogicException('Ordinaryguardwrote');
});
foreach([$source,$reconcile]as$file){
 checkDashboard('ordinary actual registered source required '.basename($file),static function()use($file,$completeRecovery):void{$db=dashboardOrdinaryDb($completeRecovery,basename($file));dashboardOrdinaryReview(fn()=>(new SifUnregisteredDashboardSchemaGuard())->assertRegisteredOrdinary($db,$file),$db);});
 checkDashboard('ordinary predecessor gap rejected '.basename($file),static function()use($file,$completeRecovery):void{$db=dashboardOrdinaryDb($completeRecovery,basename($file));array_pop($db->ledger);dashboardOrdinaryReview(fn()=>(new SifUnregisteredDashboardSchemaGuard())->ordinaryExecutionStatements($db,$file),$db);});
 checkDashboard('ordinary source hash drift rejected '.basename($file),static function()use($file,$completeRecovery):void{$db=dashboardOrdinaryDb($completeRecovery,basename($file));$db->ledger[0]['SHA256']=str_repeat('0',64);dashboardOrdinaryReview(fn()=>(new SifUnregisteredDashboardSchemaGuard())->ordinaryExecutionStatements($db,$file),$db);});
}
checkDashboard('ordinary25 canonical progress cannot become legacy0 at postflight',static function()use($completeRecovery,$fixture,$source):void{$db=dashboardOrdinaryDb($completeRecovery,basename($source));$guard=new SifUnregisteredDashboardSchemaGuard();$guard->ordinaryExecutionStatements($db,$source);$db->fixture=$fixture;dashboardOrdinaryReview(fn()=>$guard->assertAfterOrdinary($db,$source),$db);});
checkDashboard('ordinary88 checked-name progress cannot regress before record',static function()use($completeRecovery,$fixture,$reconcile):void{$db=dashboardOrdinaryDb($completeRecovery,basename($reconcile));$guard=new SifUnregisteredDashboardSchemaGuard();$guard->ordinaryExecutionStatements($db,$reconcile);$db->fixture=$fixture;dashboardOrdinaryReview(fn()=>$guard->ordinaryExecutionStatements($db,$reconcile),$db);});
checkDashboard('ordinary registered88 missing CHECK stays REVIEW',static function()use($fixture,$reconcile):void{$db=dashboardOrdinaryDb($fixture,basename($reconcile),true);dashboardOrdinaryReview(fn()=>(new SifUnregisteredDashboardSchemaGuard())->assertRegisteredOrdinary($db,$reconcile),$db);});
foreach([false,null,'0junk','-1','9223372036854775808']as$value)checkDashboard('COUNT failure/malformed cannot authorize dashboard no-op '.var_export($value,true),static function()use($fixture,$source,$value):void{$db=dashboardOrdinaryDb($fixture,basename($source));$db->overrideCount=true;$db->countValue=$value;dashboardOrdinaryReview(fn()=>(new SifUnregisteredDashboardSchemaGuard())->ordinaryExecutionStatements($db,$source),$db);});
checkDashboard('COUNT clean-looking zero with failed SQLSTATE stays REVIEW',static function()use($fixture,$source):void{$db=dashboardOrdinaryDb($fixture,basename($source));$db->countState='HY000';dashboardOrdinaryReview(fn()=>(new SifUnregisteredDashboardSchemaGuard())->ordinaryExecutionStatements($db,$source),$db);});
foreach ($failed as $error) fwrite(STDERR, 'FAIL ' . $error . PHP_EOL);
echo sprintf("RESULT %d PASS / %d FAIL\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
