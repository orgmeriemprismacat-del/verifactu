<?php

declare(strict_types=1);

// Opt-in integration test. Creates NEW migration_lab_* schemas only and keeps
// them for inspection. Never runs MigrationRunner, seeds, DROP or TRUNCATE.
// Bounded recovery cases execute only the generated canonical CREATE chunks.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard;
use Prisma\Sif\Database\MigrationRunner;

$socket = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET');
if (!is_string($socket) || $socket === '') {
    fwrite(STDERR, "SKIP: set PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET to an isolated MySQL socket\n");
    exit(77);
}
$expectedUuid = getenv('PRISMA_DASHBOARD_GUARD_SERVER_UUID');
if (!is_string($expectedUuid)
    || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $expectedUuid) !== 1) {
    throw new RuntimeException('Explicit isolated dashboard server UUID required');
}
$user = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_USER') ?: 'root';
$password = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_PASSWORD') ?: '';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$dsn = 'mysql:unix_socket=' . $socket . ';charset=utf8mb4';
$admin = new PDO($dsn, $user, $password, $options);
$version = (string) $admin->query('SELECT VERSION()')->fetchColumn();
$partialRevokes = $admin->query('SELECT @@partial_revokes')->fetchColumn();
if (preg_match('/^8\.(0|4)\./', $version) !== 1) throw new RuntimeException('This fixture qualifies MySQL 8.0/8.4 only');
if ($admin->query('SELECT @@server_uuid')->fetchColumn() !== $expectedUuid
    || (string)$admin->query('SELECT @@skip_networking')->fetchColumn() !== '1') {
    throw new RuntimeException('Socket-only isolated dashboard lab identity mismatch');
}

final class ReadOnlyDashboardGuardPdo extends PDO
{
    public int $selects = 0;
    public int $attemptedWrites = 0;
    private function requireSelect(string $sql): void
    {
        if (preg_match('/^SELECT\b/i', ltrim($sql)) !== 1) {
            ++$this->attemptedWrites;
            throw new LogicException('Dashboard guard attempted a non-SELECT statement');
        }
        ++$this->selects;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->requireSelect($query);
        return parent::prepare($query, $options);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->requireSelect($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
    public function exec(string $statement): int|false
    {
        ++$this->attemptedWrites;
        throw new LogicException('Dashboard guard must never exec');
    }
}

$metadata = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/unregistered-dashboard-metadata-2026-10-28.json'), true, 512, JSON_THROW_ON_ERROR);
$canonicalPath = dirname(__DIR__, 2) . '/' . $metadata['provenance']['canonical_migration'];
$canonical = (string) file_get_contents($canonicalPath);
if (!hash_equals($metadata['provenance']['canonical_migration_sha256'], hash('sha256', $canonical))) {
    throw new RuntimeException('Canonical SQL changed: fixture construction needs review');
}

// A closed, pinned fixture transformation of the original CREATE statements.
// This models the known initial schema, which has none of the eight CHECKs;
// it does not execute a CHECK removal against an existing database.
$checks = [
    'chk_sif_panel_notification_severity', 'chk_sif_panel_notification_status',
    'chk_sif_panel_target_channel', 'chk_sif_panel_target_type', 'chk_sif_panel_target_all',
    'chk_sif_panel_user_state_channel', 'chk_sif_dashboard_alert_operator', 'chk_sif_dashboard_alert_severity',
];
$removed = [];
$lines = explode("\n", $canonical);
foreach ($lines as $i => $line) {
    if (preg_match('/^    CONSTRAINT (chk_sif_[a-z_]+) CHECK \(.+\),?$/D', $line, $match) === 1) {
        $removed[] = $match[1];
        unset($lines[$i]);
    }
}
if ($removed !== $checks) throw new LogicException('Initial-state fixture CHECK list changed');
$initial = str_replace(",\n) ENGINE=", "\n) ENGINE=", implode("\n", $lines));

/** Private append-only fixture intent; never the canonical migration ledger. */
function existingDashboardIntentLog(): mixed
{
    umask(0077);
    $path = getenv('PRISMA_DASHBOARD_SCHEMA_INTENTS');
    if (!is_string($path) || !str_starts_with($path, '/')
        || realpath(dirname($path)) !== dirname($path) || is_link($path) || file_exists($path)) {
        throw new RuntimeException('New absolute private schema-intent path required before DDL');
    }
    for ($directory = dirname($path); ; $directory = dirname($directory)) {
        if (file_exists($directory . '/.git')) throw new RuntimeException('Schema intents must remain outside Git');
        if ($directory === dirname($directory)) break;
    }
    $stream = fopen($path, 'x+b');
    if (!is_resource($stream) || !chmod($path, 0600)
        || (fstat($stream)['mode'] & 0777) !== 0600) {
        throw new RuntimeException('Private schema-intent receipt unavailable before DDL');
    }
    return $stream;
}
function recordDashboardSchemaIntent(string $schema): void
{
    global $schemaIntents, $expectedUuid;
    if (preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D', $schema) !== 1) {
        throw new RuntimeException('New isolated schema namespace required before DDL');
    }
    $line = json_encode(['schema' => $schema, 'server_uuid' => $expectedUuid,
        'component' => 'dashboard-existing-native'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (!flock($schemaIntents, LOCK_EX)) throw new RuntimeException('Cannot lock schema-intent receipt');
    try {
        if (fseek($schemaIntents, 0, SEEK_END) !== 0) throw new RuntimeException('Cannot append schema intent');
        $written = 0;
        while ($written < strlen($line)) {
            $bytes = fwrite($schemaIntents, substr($line, $written));
            if (!is_int($bytes) || $bytes < 1) throw new RuntimeException('Cannot persist schema intent');
            $written += $bytes;
        }
        if (!fflush($schemaIntents) || !function_exists('fsync') || !fsync($schemaIntents)) {
            throw new RuntimeException('Cannot sync schema intent before DDL');
        }
    } finally {
        flock($schemaIntents, LOCK_UN);
    }
}
$schemaIntents = existingDashboardIntentLog();

function replaceFixture(string $sql, string $before, string $after): string
{
    if (substr_count($sql, $before) !== 1) throw new LogicException('Fixture replacement is not unique');
    return str_replace($before, $after, $sql);
}

/** All metadata and row counts are measured outside the guard connection. */
function dashboardSnapshot(PDO $db): array
{
    $result = [];
    foreach ([
        'tables' => 'SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,CREATE_OPTIONS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME',
        'columns' => 'SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION',
        'indexes' => 'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE,COLLATION,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
        'fk' => 'SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA=DATABASE() ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION',
        'checks' => "SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK' ORDER BY TABLE_NAME,CONSTRAINT_NAME",
        'triggers' => 'SELECT EVENT_OBJECT_TABLE,TRIGGER_NAME,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME',
    ] as $key => $sql) $result[$key] = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $result['rows'] = [];
    foreach ($result['tables'] as $table) {
        $name = $table['TABLE_NAME'];
        if (preg_match('/^sif_(panel_notification(?:_target|_user_state)?|dashboard_(user_preference|alert_rule))$/D', $name) !== 1) {
            throw new RuntimeException('Unexpected fixture table');
        }
        $result['rows'][$name] = (int) $db->query('SELECT COUNT(*) FROM `' . $name . '`')->fetchColumn();
    }
    $result['ledger_tables'] = (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('sif_schema_migration','sif_seed_migration')")->fetchColumn();
    return $result;
}


function recoveryNativeSnapshot(PDO $db): array
{
    $tables=$db->query('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
    $out=[];
    foreach($tables as$row){$name=$row['TABLE_NAME'];if(preg_match('/^[A-Za-z0-9_]+$/D',$name)!==1)throw new LogicException('Unexpected lab table name');
        $out[$name]=['create'=>$db->query('SHOW CREATE TABLE `'.$name.'`')->fetch(PDO::FETCH_NUM)[1],
            'auto_increment'=>$row['AUTO_INCREMENT'],
            'rows'=>$db->query('SELECT * FROM `'.$name.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC)];
    }
    return $out;
}
function populateRecoveryDashboard(PDO $db): void
{
    $notice='00000000-0000-0000-0000-000000000001';
    $db->exec("INSERT INTO sif_panel_notification (UUID_NOTIFICATION,EVENT_KEY,SOURCE_COMPONENT,CATEGORY,TITLE,SUMMARY) VALUES ('$notice','LAB-EVENT','LAB','LAB','fixture','fixture')");
    $db->exec("INSERT INTO sif_panel_notification_target (UUID_NOTIFICATION,CHANNEL,TARGET_TYPE,TARGET_KEY) VALUES ('$notice','SIF_PANEL','ALL','*')");
    $db->exec("INSERT INTO sif_panel_notification_user_state (UUID_NOTIFICATION,CHANNEL,ACTOR_SOURCE,ACTOR_ID) VALUES ('$notice','SIF_PANEL','LAB','1')");
    $db->exec("INSERT INTO sif_dashboard_user_preference (ACTOR_SOURCE,ACTOR_ID,SETTINGS_JSON) VALUES ('LAB','1','{}')");
    $db->exec("INSERT INTO sif_dashboard_alert_rule (UUID_RULE,RULE_CODE,METRIC_CODE,COMPARISON_OPERATOR,THRESHOLD_VALUE,CREATED_BY) VALUES ('00000000-0000-0000-0000-000000000002','LAB-RULE','LAB-METRIC','>=',1,'LAB')");
}
function recoveryNativeCase(string $label,?string $fixtureSql,?string $expectedError,int $expectedChecks,bool $execute=false,bool $populate=false,?string $extraSql=null,?Closure $fixtureSetup=null):void
{
    global $admin,$dsn,$user,$password,$options,$runPrefix,$cases,$canonicalPath;
    $schema=$runPrefix.'_'.str_pad((string)count($cases),2,'0',STR_PAD_LEFT);
    if(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)!==1)throw new LogicException('Unsafe new recovery lab');
    recordDashboardSchemaIntent($schema);
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    $db=new PDO($dsn.';dbname='.$schema,$user,$password,$options);
    if($fixtureSql!==null)$db->exec($fixtureSql);
    if($populate)populateRecoveryDashboard($db);
    if($extraSql!==null)$db->exec($extraSql);
    if($fixtureSetup!==null)$fixtureSetup($db);
    $before=recoveryNativeSnapshot($db);
    if(isset($before['sif_schema_migration'])||isset($before['sif_seed_migration']))throw new LogicException('Guard fixture must not manufacture ledger rows');
    $readonly=new ReadOnlyDashboardGuardPdo($dsn.';dbname='.$schema,$user,$password,$options);
    $guard=new SifUnregisteredDashboardSchemaGuard();$caught=null;$ddl=0;$checkCount=null;
    try{
        $chunks=$guard->executionStatements($readonly,$canonicalPath);
        if($execute){foreach($chunks as$sql){if(!str_starts_with($sql,'CREATE TABLE IF NOT EXISTS '))throw new LogicException('Noncanonical CREATE chunk');$db->exec($sql);++$ddl;}}
        elseif($chunks!==[])throw new LogicException('Unexpected pending CREATE in no-op case');
        $guard->assertAfter($readonly,$canonicalPath);
        if($guard->executionStatements($readonly,$canonicalPath)!==[])throw new LogicException('Replay returned CREATEs');
        $state=$guard->inspectRecovery($readonly,$canonicalPath);$checkCount=$state['canonical_check_count'];
        if($checkCount!==$expectedChecks)throw new LogicException('Wrong canonical CHECK count');
        if($expectedChecks===0&&$state['deferred_check_count']!==8)throw new LogicException('Legacy CHECKs were falsely credited to25');
    }catch(RuntimeException $error){$caught=$error->getMessage();}
    $after=recoveryNativeSnapshot($db);$preserved=true;
    foreach($before as$table=>$snapshot)if(($after[$table]??null)!==$snapshot)$preserved=false;
    $readOnly=$readonly->attemptedWrites===0;
    $passed=$preserved&&$readOnly&&($expectedError===null?$caught===null:is_string($caught)&&str_contains($caught,$expectedError));
    if($expectedError!==null)$passed=$passed&&$before===$after&&$ddl===0;
    $rowsBefore=array_sum(array_map(static fn(array $t):int=>count($t['rows']),$before));
    $cases[]=['label'=>$label,'schema'=>$schema,'passed'=>$passed,'expected_error'=>$expectedError,'actual_error'=>$caught,
        'canonical_creates_executed'=>$ddl,'canonical_check_count'=>$checkCount,'all_original_cells_and_counters_preserved'=>$preserved,
        'business_rows_before'=>$rowsBefore,'attempted_writes'=>$readonly->attemptedWrites,'ledger_tables'=>0,
        'snapshot_sha256_before'=>hash('sha256',json_encode($before,JSON_THROW_ON_ERROR)),
        'snapshot_sha256_after'=>hash('sha256',json_encode($after,JSON_THROW_ON_ERROR))];
    echo($passed?'PASS ':'FAIL ').$label."\n";
    if(!$passed)throw new RuntimeException('Unexpected recovery native result: '.json_encode(end($cases),JSON_THROW_ON_ERROR));
}

/** Exercise the real binding comparator using native metadata; no ledger rows. */
function recoveryProfileBindingCase(bool $legacyDrift,int $selectedLimit=26):void
{
    global $admin,$dsn,$user,$password,$options,$runPrefix,$cases,$canonicalPath,$initial,$canonical;
    $schema=$runPrefix.'_'.str_pad((string)count($cases),2,'0',STR_PAD_LEFT);
    if(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)!==1)throw new LogicException('Unsafe new profile lab');
    recordDashboardSchemaIntent($schema);
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    $db=new PDO($dsn.';dbname='.$schema,$user,$password,$options);
    if($legacyDrift){$db->exec($initial);populateRecoveryDashboard($db);}
    $readonly=new ReadOnlyDashboardGuardPdo($dsn.';dbname='.$schema,$user,$password,$options);
    $runner=new MigrationRunner(dirname(__DIR__).'/database');
    $plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    $selected=array_slice(array_column($plan['files'],'migration_file'),0,$selectedLimit);
    $profile=new ReflectionMethod(MigrationRunner::class,'structureDashboardProfileBinding');
    $digest=new ReflectionMethod(MigrationRunner::class,'structureDigest');
    $compare=new ReflectionMethod(MigrationRunner::class,'assertReviewedStructurePrefixBinding');
    $review=static function()use($profile,$runner,$readonly,$selected,$digest):array{
        $binding=$profile->invoke($runner,$readonly,$selected);
        return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1','review_binding'=>$binding,
            'review_binding_sha256'=>$digest->invoke($runner,$binding)];
    };
    $before=recoveryNativeSnapshot($db);$reviewed=$review();$ddl=0;$caught=null;
    if($legacyDrift){
        // ADD the eight exact source25 clauses to a newly created legacy
        // fixture. This proves cross-profile drift without any DROP CHECK.
        $lines=explode("\n",$canonical);
        foreach(['sif_panel_notification'=>[30,31],'sif_panel_notification_target'=>[48,49,50],
            'sif_panel_notification_user_state'=>[69],'sif_dashboard_alert_rule'=>[103,104]]as$table=>$numbers){
            $clauses=[];foreach($numbers as$n){$clause=rtrim(trim($lines[$n-1]),',');
                if(!str_starts_with($clause,'CONSTRAINT chk_sif_'))throw new LogicException('Closed CHECK fixture range changed');
                $clauses[]='ADD '.$clause;
            }
            $db->exec('ALTER TABLE '.$table.' '.implode(', ',$clauses));++$ddl;
        }
        try{$compare->invoke($runner,$reviewed,$review());}catch(RuntimeException$error){$caught=$error->getMessage();}
        if($caught!=='REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED')throw new LogicException('Native legacy-to-canonical drift was accepted');
    }else{
        foreach((new SifUnregisteredDashboardSchemaGuard())->executionStatements($readonly,$canonicalPath,$selected)as$sql){
            $db->exec($sql);++$ddl;$compare->invoke($runner,$reviewed,$review());
        }
        (new SifUnregisteredDashboardSchemaGuard())->assertAfter($readonly,$canonicalPath,$selected);
        $compare->invoke($runner,$reviewed,$review());
    }
    $after=recoveryNativeSnapshot($db);$preserved=true;
    foreach($before as$table=>$snapshot)if(($after[$table]['rows']??null)!==$snapshot['rows']
        ||($after[$table]['auto_increment']??null)!==$snapshot['auto_increment'])$preserved=false;
    if(!$preserved||$readonly->attemptedWrites!==0)throw new LogicException('Profile fixture changed original rows/counters or guard wrote SQL');
    $checks=(new SifUnregisteredDashboardSchemaGuard())->inspectRecovery($readonly,$canonicalPath,$selected)['canonical_check_count'];
    if($checks!==8)throw new LogicException('Profile fixture should finish with eight canonical CHECKs');
    $label=$legacyDrift?'review binding rejects native legacy-to-canonical CHECK drift without DROP'
        :'review binding remains stable through all native fresh CREATE chunks';
    $label.=' with selected'.$selectedLimit;
    $cases[]=['label'=>$label,'schema'=>$schema,'passed'=>true,'canonical_check_count'=>$checks,
        'fixture_ddl_statements'=>$ddl,'profile_drift_error'=>$caught,'all_original_cells_and_counters_preserved'=>$preserved,
        'attempted_writes'=>$readonly->attemptedWrites,'ledger_tables'=>0,'drop_check_executed'=>false];
    echo'PASS '.$label."\n";
}

$runPrefix = 'migration_lab_dashguard_' . bin2hex(random_bytes(5));
$cases = [];
$firstSchema = null;
function nativeCase(string $label, ?string $fixtureSql, ?string $expectedError, ?string $extraSql = null): string
{
    global $admin, $dsn, $user, $password, $options, $runPrefix, $cases;
    $schema = $runPrefix . '_' . str_pad((string) count($cases), 2, '0', STR_PAD_LEFT);
    if (preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D', $schema) !== 1) throw new LogicException('Unsafe lab schema name');
    recordDashboardSchemaIntent($schema);
    $admin->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    $db = new PDO($dsn . ';dbname=' . $schema, $user, $password, $options);
    if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== $schema) throw new RuntimeException('Lab schema mismatch');
    if ($fixtureSql !== null) $db->exec($fixtureSql);
    if ($extraSql !== null) $db->exec($extraSql);
    $before = dashboardSnapshot($db);
    if ($before['ledger_tables'] !== 0 || array_sum($before['rows']) !== 0) throw new RuntimeException('Fixture must contain no ledger or business rows');
    $readonly = new ReadOnlyDashboardGuardPdo($dsn . ';dbname=' . $schema, $user, $password, $options);
    $caught = null;
    try {
        (new SifUnregisteredDashboardSchemaGuard())->assertBefore($readonly);
        if ($expectedError === null) (new SifUnregisteredDashboardSchemaGuard())->assertBefore($readonly);
    } catch (RuntimeException $error) {
        $caught = $error->getMessage();
    }
    $after = dashboardSnapshot($db);
    $same = $before === $after;
    $passed = $same && $readonly->attemptedWrites === 0 && $readonly->selects > 0
        && ($expectedError === null ? $caught === null : is_string($caught) && str_contains($caught, $expectedError));
    $cases[] = ['label' => $label, 'schema' => $schema, 'passed' => $passed,
        'expected_error' => $expectedError, 'actual_error' => $caught, 'selects' => $readonly->selects,
        'attempted_writes' => $readonly->attemptedWrites, 'catalog_and_counts_unchanged' => $same,
        'table_count' => count($before['tables']), 'business_rows' => array_sum($before['rows']),
        'ledger_tables' => $before['ledger_tables'],
        'snapshot_sha256_before' => hash('sha256', json_encode($before, JSON_THROW_ON_ERROR)),
        'snapshot_sha256_after' => hash('sha256', json_encode($after, JSON_THROW_ON_ERROR))];
    echo ($passed ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$passed) throw new RuntimeException('Unexpected native guard result: ' . json_encode(end($cases), JSON_THROW_ON_ERROR));
    return $schema;
}

try {
    nativeCase('zero tables remain a fresh candidate', null, null);
    $firstSchema = nativeCase('canonical columns and indexes with initial zero CHECKs; read-only replay', $initial, null);
    $inherited = preg_replace('/\b(CHAR\([0-9]+\)|VARCHAR\([0-9]+\))(?= (?:NOT NULL|NULL))/', '$1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $initial, -1, $textColumns);
    if ($textColumns !== 30 || substr_count((string) $inherited, 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') !== 5) throw new LogicException('Inherited-default fixture changed');
    $inherited = str_replace('DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci', $inherited);
    nativeCase('inherited table defaults preserve explicit canonical column collations', $inherited, null);
    nativeCase('same-name short VARCHAR blocks before any registration', replaceFixture($initial, 'TITLE VARCHAR(180)', 'TITLE VARCHAR(179)'), 'column definition drift');
    nativeCase('nullable drift blocks', replaceFixture($initial, 'TITLE VARCHAR(180) NOT NULL', 'TITLE VARCHAR(180) NULL'), 'column definition drift');
    nativeCase('literal default drift blocks', replaceFixture($initial, "SEVERITY VARCHAR(20) NOT NULL DEFAULT 'HIGH'", "SEVERITY VARCHAR(20) NOT NULL DEFAULT 'LOW'"), 'column definition drift');
    nativeCase('character set drift blocks', replaceFixture($initial, 'TITLE VARCHAR(180) NOT NULL', 'TITLE VARCHAR(180) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL'), 'column definition drift');
    nativeCase('timestamp precision drift blocks', replaceFixture($initial, 'PUBLISHED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)', 'PUBLISHED_AT DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)'), 'column definition drift');
    nativeCase('prefix index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID(20))'), 'index physical definition drift');
    nativeCase('invisible index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID) INVISIBLE'), 'index physical definition drift');
    nativeCase('descending index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID DESC)'), 'index physical definition drift');
    nativeCase('functional index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation ((LOWER(CORRELATION_ID)))'), 'index physical definition drift');
    $targetFk = "CONSTRAINT fk_sif_panel_target_notification\n        FOREIGN KEY (UUID_NOTIFICATION) REFERENCES sif_panel_notification(UUID_NOTIFICATION)";
    nativeCase('FK DELETE CASCADE blocks', replaceFixture($initial, $targetFk, $targetFk . ' ON DELETE CASCADE'), 'foreign-key scope/rule drift');
    nativeCase('FK UPDATE CASCADE blocks', replaceFixture($initial, $targetFk, $targetFk . ' ON UPDATE CASCADE'), 'foreign-key scope/rule drift');
    nativeCase('cross-schema FK blocks', replaceFixture($initial, $targetFk, str_replace('REFERENCES sif_panel_notification', 'REFERENCES `' . $firstSchema . '`.sif_panel_notification', $targetFk)), 'foreign-key scope/rule drift');
    nativeCase('extra FK on another dashboard table blocks', replaceFixture($initial, 'KEY idx_sif_dashboard_alert_metric (ENABLED, METRIC_CODE)', 'KEY idx_sif_dashboard_alert_metric (ENABLED, METRIC_CODE), CONSTRAINT unexpected_dashboard_fk FOREIGN KEY (UUID_RULE) REFERENCES sif_panel_notification(UUID_NOTIFICATION)'), 'foreign-key drift');
    nativeCase('unknown dashboard trigger blocks', $initial, 'unexpected triggers', 'CREATE TRIGGER unexpected_dashboard_fixture BEFORE INSERT ON sif_dashboard_alert_rule FOR EACH ROW SET @dashboard_guard_fixture = 1');
    nativeCase('canonical CHECKs without ledger remain blocked', $canonical, 'CHECKs requiring manual clause reconciliation');

    $sourceLines=explode("\n",$canonical);
    $createParts=[];foreach([[7,32],[36,51],[54,70],[73,83],[86,105]]as[$first,$last])$createParts[]=trim(implode("\n",array_slice($sourceLines,$first-1,$last-$first+1)));
    recoveryNativeCase('recovery legacy5 no-op preserves populated cells and counters',$initial,null,0,false,true);
    recoveryNativeCase('recovery canonical5 no-op preserves populated cells and counters',$canonical,null,8,false,true);
    for($n=0;$n<5;$n++)recoveryNativeCase('recovery fresh CREATE prefix'.$n,$n===0?null:implode("\n\n",array_slice($createParts,0,$n)),null,8,true);
    recoveryNativeCase('recovery nonprefix table set blocked',implode("\n",[$createParts[0],$createParts[2]]),'nonprefix partial',0);
    $initialLines=explode("\n",$initial);$marker=strpos($initial,'CREATE TABLE IF NOT EXISTS sif_panel_notification_target');
    recoveryNativeCase('recovery legacy partial without CHECKs blocked',substr($initial,0,$marker),'mixed or incomplete CHECK',0);
    $oneCheckMissing=replaceFixture($canonical,"    CONSTRAINT chk_sif_panel_notification_severity CHECK (SEVERITY IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')),\n",'');
    recoveryNativeCase('recovery mixed CHECK profile blocked',$oneCheckMissing,'mixed or incomplete CHECK',0);
    $status="CHECK (STATUS IN ('ACTIVE','RESOLVED','WITHDRAWN'))";
    recoveryNativeCase('recovery same-name divergent CHECK blocked',replaceFixture($canonical,$status,"CHECK (STATUS='ACTIVE')"),'CHECK clause',0);
    recoveryNativeCase('recovery unenforced CHECK blocked',replaceFixture($canonical,$status,$status.' NOT ENFORCED'),'CHECK clause',0);
    recoveryNativeCase('recovery extra permissive CHECK blocked',$canonical,'CHECK clause',0,false,false,'ALTER TABLE sif_panel_notification ADD CONSTRAINT unknown_dashboard_check CHECK (CHAR_LENGTH(TITLE)>=0)');
    recoveryNativeCase('recovery schema-wide CHECK collision blocked',$initial,'CHECK clause',0,false,false,'CREATE TABLE other_dashboard_domain (VALUE_TEXT VARCHAR(20),CONSTRAINT chk_sif_panel_notification_status CHECK (VALUE_TEXT IS NOT NULL)) ENGINE=InnoDB');
    recoveryNativeCase('recovery incompatible preexisting row blocked',$initial,'invalid rows',0,false,false,"INSERT INTO sif_panel_notification (UUID_NOTIFICATION,EVENT_KEY,SOURCE_COMPONENT,CATEGORY,TITLE,SUMMARY,STATUS) VALUES ('00000000-0000-0000-0000-000000000003','LAB-INVALID','LAB','LAB','fixture','fixture','UNKNOWN')");
    foreach (['sif_panel_notification_target', 'sif_panel_notification_user_state'] as $child) {
        $setup = static function (PDO $db) use ($child): void {
            // Synthetic corrupt-history fixture only. Restoring FK_CHECKS=1
            // does not validate old rows; the SELECT-only guard must find them.
            $db->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
            try {
                $id = '00000000-0000-0000-0000-000000000099';
                if ($child === 'sif_panel_notification_target') {
                    $db->exec("INSERT INTO sif_panel_notification_target "
                        . "(UUID_NOTIFICATION,CHANNEL,TARGET_TYPE,TARGET_KEY) "
                        . "VALUES ('$id','SIF_PANEL','ALL','*')");
                } else {
                    $db->exec("INSERT INTO sif_panel_notification_user_state "
                        . "(UUID_NOTIFICATION,CHANNEL,ACTOR_SOURCE,ACTOR_ID) "
                        . "VALUES ('$id','SIF_PANEL','LAB','ORPHAN')");
                }
            } finally {
                $db->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
            }
            if ((string)$db->query('SELECT @@SESSION.foreign_key_checks')->fetchColumn() !== '1') {
                throw new LogicException('Synthetic fixture did not restore FK checks before guard');
            }
        };
        recoveryNativeCase('recovery preexisting FK orphan blocked: ' . $child,
            $child === 'sif_panel_notification_target' ? $initial : $canonical,
            'FK orphans: ' . $child, $child === 'sif_panel_notification_target' ? 0 : 8,
            false, false, null, $setup);
    }
    recoveryProfileBindingCase(false);
    recoveryProfileBindingCase(true);
    recoveryProfileBindingCase(false,37);

    $failed = false;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $failed = true;
}
echo json_encode(['mysql_version' => $version, 'server_uuid' => $expectedUuid,
    'socket_only_lab' => true, 'partial_revokes' => $partialRevokes, 'canonical_sql_sha256' => hash('sha256', $canonical),
    'guard_sha256' => hash_file('sha256', dirname(__DIR__) . '/src/Database/SifUnregisteredDashboardSchemaGuard.php'),
    'fixture_sha256' => hash_file('sha256', __DIR__ . '/Fixtures/unregistered-dashboard-metadata-2026-10-28.json'),
    'cases' => $cases, 'cleanup' => 'Schemas retained; no DROP/TRUNCATE executed',
    'runner_migrate_called' => false, 'seed_or_ledger_writes' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
echo 'RESULT ' . count(array_filter($cases, static fn (array $c): bool => $c['passed'])) . ' PASS / ' . (int) $failed . " FAIL\n";
exit($failed ? 1 : 0);
