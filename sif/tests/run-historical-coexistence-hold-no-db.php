<?php
declare(strict_types=1);

// Pure protocol/metadata-boundary tests. No PDO driver or connection is used;
// actual MySQL trigger, locking and drain behavior require the native suite.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\HistoricalInvoiceCoexistenceHoldMigrationGuard as Guard;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Service\HistoricalInvoiceCoexistenceHold as Hold;

final class CoexistenceRows extends PDOStatement
{
    private array $rows=[];
    public function __construct(private CoexistenceOracle $db, private string $sql) {}
    public function execute(?array $params=null): bool { $this->rows=$this->db->select($this->sql,$params??[]);return true; }
    public function errorCode(): ?string { return $this->db->status; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed { return $this->rows===[]?false:array_values($this->rows[0])[$column]; }
}

final class CoexistenceOracle extends PDO
{
    public array $queries=[];
    public array $writes=[];
    public string $status='00000';
    public bool $transaction=true;
    public bool $table=true;
    public bool $registered=true;
    public array $triggerNames;
    public array $row=[];
    public ?string $badMetadata=null;
    public string $uuid='00000000-0000-4000-8000-000000000001';
    public string $schema='migration_lab_c43_synthetic';
    public bool $activation=false;
    public bool $changeCheckpointOnLock=false;
    public array $sequence=[['ID'=>1,'TIPUS_SERIE'=>'A','ANY_FACT'=>2026,'LAST_NUM'=>0,'UPDATED_AT'=>'2026-01-01 00:00:00']];
    public array $chain=[['ID'=>1,'LAST_FISCAL_ORDER'=>0,'LAST_HASH'=>null,'UPDATED_AT'=>'2026-01-01 00:00:00']];
    public function __construct() { $this->triggerNames=array_keys(Guard::TRIGGERS); }
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $this->queries[]=$query;
        if (!str_starts_with(ltrim($query),'SELECT') && !($this->activation && str_starts_with($query,'INSERT INTO historical_invoice_coexistence_hold')))
            throw new LogicException('UNEXPECTED_WRITE');
        return new CoexistenceRows($this,$query);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        $stmt=$this->prepare($query);$stmt->execute();return $stmt;
    }
    public function exec(string $statement): int|false {
        $this->writes[]=$statement;
        if ($this->activation && (str_starts_with($statement,'LOCK TABLES ') || $statement==='UNLOCK TABLES')) {
            if ($this->changeCheckpointOnLock && str_starts_with($statement,'LOCK TABLES ')) ++$this->sequence[0]['LAST_NUM'];
            return 0;
        }
        throw new LogicException('PURE_REVIEW_MUST_NOT_WRITE');
    }
    public function select(string $sql,array $params): array {
        if ($this->activation && str_starts_with($sql,'INSERT INTO historical_invoice_coexistence_hold')) {
            $this->writes[]=$sql;$this->row=[['SINGLETON_ID'=>1,'STATE'=>'ACTIVE',
                ...array_combine(['SERVER_UUID','TARGET_SCHEMA','PERMIT_SHA256','DECISION_ID','POLICY_SHA256','SOURCE_SHA256'],$params),
                'ACTIVATED_AT'=>'2026-11-04 00:00:00.000001']];return [];
        }
        if ($sql==='SELECT DATABASE() AS TARGET_SCHEMA,@@server_uuid AS SERVER_UUID')
            return [['TARGET_SCHEMA'=>$this->schema,'SERVER_UUID'=>$this->uuid]];
        if ($sql==='SELECT ID,TIPUS_SERIE,ANY_FACT,LAST_NUM,UPDATED_AT FROM fiscal_sequence ORDER BY ID') return $this->sequence;
        if ($sql==='SELECT ID,LAST_FISCAL_ORDER,LAST_HASH,UPDATED_AT FROM fiscal_chain_state ORDER BY ID') return $this->chain;
        if ($sql==='SELECT CURRENT_USER()') return [['account'=>'synthetic@localhost']];
        if ($sql==='SELECT @@partial_revokes') return [['value'=>0]];
        if (str_contains($sql,"'GLOBAL' AS GRANT_SCOPE")) return [['GRANT_SCOPE'=>'GLOBAL','TABLE_NAME'=>null]];
        if ($sql==='SELECT CURRENT_USER() AS COEXISTENCE_DEFINER') return [['COEXISTENCE_DEFINER'=>'synthetic@localhost']];
        if ($sql==='SELECT VERSION() AS COEXISTENCE_MYSQL_VERSION') return [['COEXISTENCE_MYSQL_VERSION'=>'8.0.40']];
        if (str_contains($sql,'@@SESSION.autocommit AS AUTOCOMMIT'))
            return [['TARGET_SCHEMA'=>$this->schema,'SERVER_UUID'=>$this->uuid,'AUTOCOMMIT'=>1,'FK_CHECKS'=>1,'UNIQUE_CHECKS'=>1]];
        if ($sql==='SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE') {
            $files=(new Guard())->canonicalFiles();if (!$this->registered) unset($files[Guard::MIGRATION]);
            if ($this->badMetadata==='ledger_missing') array_shift($files);
            if ($this->badMetadata==='ledger_sha') $files[array_key_first($files)]=str_repeat('0',64);
            return array_map(static fn(string $k,string $v):array=>['MIGRATION_FILE'=>$k,'SHA256'=>$v],array_keys($files),array_values($files));
        }
        if (str_contains($sql,'FROM information_schema.TABLES')) {
            $names=$this->table?['fiscal_sequence',Guard::TABLE]:['fiscal_sequence'];
            return array_map(static fn(string $n):array=>['TABLE_NAME'=>$n,'TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB',
                'TABLE_COLLATION'=>'utf8mb4_unicode_ci','CREATE_OPTIONS'=>'','TABLE_COMMENT'=>''],$names);
        }
        if (str_contains($sql,'FROM information_schema.COLUMNS')) {
            $spec=$params[0]==='fiscal_sequence' ? [
                ['ID','bigint',null,'auto_increment',null,null],['TIPUS_SERIE','char(1)',null,'','utf8mb4','utf8mb4_unicode_ci'],
                ['ANY_FACT','smallint',null,'',null,null],['LAST_NUM','int','0','',null,null],
                ['UPDATED_AT','timestamp','CURRENT_TIMESTAMP','DEFAULT_GENERATED on update CURRENT_TIMESTAMP',null,null],
            ] : [
                ['SINGLETON_ID','tinyint unsigned',null,'',null,null],['STATE',"enum('ACTIVE','RELEASED')",null,'','ascii','ascii_bin'],
                ['SERVER_UUID','char(36)',null,'','ascii','ascii_bin'],['TARGET_SCHEMA','varchar(64)',null,'','ascii','ascii_bin'],
                ['PERMIT_SHA256','char(64)',null,'','ascii','ascii_bin'],['DECISION_ID','varchar(128)',null,'','ascii','ascii_bin'],
                ['POLICY_SHA256','char(64)',null,'','ascii','ascii_bin'],['SOURCE_SHA256','char(64)',null,'','ascii','ascii_bin'],
                ['ACTIVATED_AT','datetime(6)',null,'',null,null],
            ];
            $out=[];foreach ($spec as $i=>$s) $out[]=['COLUMN_NAME'=>$s[0],'COLUMN_TYPE'=>$s[1],'IS_NULLABLE'=>'NO',
                'COLUMN_DEFAULT'=>$s[2],'EXTRA'=>$s[3],'GENERATION_EXPRESSION'=>'','CHARACTER_SET_NAME'=>$s[4],
                'COLLATION_NAME'=>$s[5],'COLUMN_COMMENT'=>'','ORDINAL_POSITION'=>$i+1];
            if ($this->badMetadata==='column') $out[0]['EXTRA']='unreviewed';return $out;
        }
        if (str_contains($sql,'FROM information_schema.STATISTICS')) {
            $spec=$params[0]==='fiscal_sequence' ? [['PRIMARY',1,'ID'],['uq_fiscal_sequence',1,'TIPUS_SERIE'],['uq_fiscal_sequence',2,'ANY_FACT']]
                : [['PRIMARY',1,'SINGLETON_ID']];
            $out=[];foreach ($spec as $s) $out[]=['INDEX_NAME'=>$s[0],'NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>$s[1],'COLUMN_NAME'=>$s[2],
                'SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null];
            if ($this->badMetadata==='index') $out[0]['NON_UNIQUE']=1;return $out;
        }
        if (str_contains($sql,'FROM information_schema.REFERENTIAL_CONSTRAINTS')) return [];
        if (str_contains($sql,'FROM information_schema.TABLE_CONSTRAINTS')) {
            if (!$this->table) return [];
            $out=[['TABLE_NAME'=>Guard::TABLE,'CONSTRAINT_NAME'=>'chk_historical_coexistence_singleton','CONSTRAINT_TYPE'=>'CHECK',
                'ENFORCED'=>'YES','CHECK_CLAUSE'=>'(`SINGLETON_ID` = 1)'],
                ['TABLE_NAME'=>Guard::TABLE,'CONSTRAINT_NAME'=>'chk_historical_coexistence_state','CONSTRAINT_TYPE'=>'CHECK',
                'ENFORCED'=>'YES','CHECK_CLAUSE'=>"(`STATE` in (_utf8mb4\\'ACTIVE\\',_utf8mb4\\'RELEASED\\'))"],
                ['TABLE_NAME'=>Guard::TABLE,'CONSTRAINT_NAME'=>'PRIMARY','CONSTRAINT_TYPE'=>'PRIMARY KEY','ENFORCED'=>'YES','CHECK_CLAUSE'=>null]];
            if ($this->badMetadata==='check') $out[0]['ENFORCED']='NO';return $out;
        }
        if (str_contains($sql,'FROM information_schema.TRIGGERS')) {
            $out=[];foreach ($this->triggerNames as $n) $out[]=['TRIGGER_NAME'=>$n,'EVENT_MANIPULATION'=>Guard::TRIGGERS[$n]??'INSERT',
                'EVENT_OBJECT_TABLE'=>'fiscal_sequence','ACTION_ORDER'=>1,'ACTION_CONDITION'=>null,'ACTION_STATEMENT'=>(new Guard())->triggerBody(),
                'ACTION_ORIENTATION'=>'ROW','ACTION_TIMING'=>'BEFORE','SQL_MODE'=>'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION',
                'DEFINER'=>'synthetic@localhost','CHARACTER_SET_CLIENT'=>'utf8mb4'];
            if ($this->badMetadata==='trigger_body') $out[0]['ACTION_STATEMENT'].=' ';
            if ($this->badMetadata==='trigger_definer') $out[0]['DEFINER']='other@localhost';
            if ($this->badMetadata==='trigger_mode') $out[0]['SQL_MODE']='NO_ENGINE_SUBSTITUTION';
            return $out;
        }
        if (str_starts_with($sql,'SELECT COUNT(*)')) return [['count'=>count($this->row)]];
        if (str_contains($sql,'LIMIT 0')) return [];
        if (str_contains($sql,'FROM historical_invoice_coexistence_hold ORDER BY SINGLETON_ID')) return $this->row;
        throw new LogicException('UNHANDLED_SELECT');
    }
}

$passed=0;$failures=[];
function holdCheck(bool $condition,string $why): void { if (!$condition) throw new LogicException($why); }
function holdCase(string $name,callable $run): void { global $passed,$failures;try {$run();++$passed;echo 'PASS '.$name."\n";}catch(Throwable $e){$failures[]=$name.': '.$e->getMessage();echo 'FAIL '.$name.': '.$e->getMessage()."\n";} }
function holdReject(callable $run,string $part): void { try {$run();}catch(RuntimeException $e){holdCheck(str_contains($e->getMessage(),$part),'Wrong rejection: '.$e->getMessage());return;}throw new LogicException('Expected rejection'); }
function holdExpected(): array { return ['server_uuid'=>'00000000-0000-4000-8000-000000000001','target_schema'=>'migration_lab_c43_synthetic',
    'permit_sha256'=>str_repeat('a',64),'decision_id'=>Hold::DECISION_ID,'policy_sha256'=>Hold::POLICY_SHA256,'source_sha256'=>str_repeat('b',64)]; }
function holdActive(CoexistenceOracle $db): void { $db->row=[['SINGLETON_ID'=>1,'STATE'=>'ACTIVE',...array_combine(
    array_map('strtoupper',array_keys(holdExpected())),array_values(holdExpected())),'ACTIVATED_AT'=>'2026-11-04 00:00:00.000001']]; }

holdCase('immutable source has exactly3 DDL fragments and no seed or ledger DML',static function(): void {
    $g=new Guard();$s=$g->sourceStatements(dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION);
    holdCheck(count($s)===3 && str_starts_with($s[0],'CREATE TABLE ') && str_starts_with($s[1],'CREATE TRIGGER '),'Source fragments differ');
    foreach ($s as $sql) holdCheck(preg_match('/\b(?:DROP|TRUNCATE|INSERT INTO|GRANT|REVOKE)\b/i',$sql)!==1,'Forbidden DDL companion');
});
holdCase('generic runner inventory includes every one of the9 technical hold columns',static function(): void {
    $schema=(new MigrationRunner(dirname(__DIR__).'/database'))->expectedSchema();
    holdCheck(($schema[Guard::TABLE]??null)===Guard::COLUMNS,'PlainCREATE/ENUM silently omitted');
});
holdCase('source SHA drift stops before metadata',static function(): void {
    $dir=sys_get_temp_dir().'/c43-hold-source-'.bin2hex(random_bytes(8));mkdir($dir,0700);$p=$dir.'/'.Guard::MIGRATION;file_put_contents($p,'changed');
    try {$db=new CoexistenceOracle();holdReject(fn()=>(new Guard())->executionStatements($db,$p),'source differs');holdCheck($db->queries===[],'Drift reached PDO');}finally{unlink($p);rmdir($dir);}
});
holdCase('source stream URI cannot impersonate two different checked/read SQL files',static function(): void {
    // A registered stream can present different bytes to hash_file() and a
    // later file_get_contents(). The closed source boundary rejects its URI
    // before either read, rather than authorizing one read with another hash.
    $db=new CoexistenceOracle();
    holdReject(fn()=>(new Guard())->executionStatements($db,'file://'.dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION),'source differs');
    holdCheck($db->queries===[],'Source URI reached PDO');
});
holdCase('hardlinked SQL source is not an immutable single-file execution input',static function(): void {
    $dir=sys_get_temp_dir().'/c43-hold-hardlink-'.bin2hex(random_bytes(8));mkdir($dir,0700);
    $copy=$dir.'/copy.sql';$alias=$dir.'/'.Guard::MIGRATION;
    copy(dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION,$copy);link($copy,$alias);
    try { $db=new CoexistenceOracle();holdReject(fn()=>(new Guard())->executionStatements($db,$alias),'filesystem identity');holdCheck($db->queries===[],'Hardlink reached PDO'); }
    finally { unlink($alias);unlink($copy);rmdir($dir); }
});
holdCase('exact148 records permit additive149 and never fabricate registration',static function(): void {
    $db=new CoexistenceOracle();$db->registered=false;$db->table=false;$db->triggerNames=[];
    $actions=(new Guard())->executionStatements($db,dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION);
    holdCheck(count($actions)===3 && $db->writes===[],'Absent149 not3pure actions');
});
foreach (['ledger_missing','ledger_sha'] as $bad) holdCase($bad.' rejects before physical adoption',static function()use($bad): void {
    $db=new CoexistenceOracle();$db->badMetadata=$bad;holdReject(fn()=>(new Guard())->ledger($db),$bad==='ledger_missing'?'predecessors':'ledger');holdCheck($db->writes===[],'Ledger guard wrote');
});
holdCase('partial exact CREATE resumes only missing trigger',static function(): void {
    $db=new CoexistenceOracle();$db->registered=false;$db->triggerNames=[array_key_first(Guard::TRIGGERS)];
    $actions=(new Guard())->executionStatements($db,dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION);
    holdCheck(count($actions)===1 && str_contains($actions[0],'BEFORE UPDATE'),'Partial resumed wrong effect');
});
holdCase('registered149 rechecks physical barrier and returns no work',static function(): void {
    $db=new CoexistenceOracle();$g=new Guard();$file=dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION;
    $g->assertRegisteredOrdinary($db,$file);holdCheck($g->executionStatements($db,$file)===[],'Registered149 repeats DDL');
});
holdCase('registered149 with missing trigger stays REVIEW',static function(): void {
    $db=new CoexistenceOracle();array_pop($db->triggerNames);
    holdReject(fn()=>(new Guard())->executionStatements($db,dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION),'registered149 physical');
});
foreach (['column','index','check','trigger_body','trigger_definer','trigger_mode'] as $bad) holdCase($bad.' is divergent and untouched',static function()use($bad): void {
    $db=new CoexistenceOracle();$db->badMetadata=$bad;
    holdReject(fn()=>(new Guard())->inspect($db),'differs');holdCheck($db->writes===[],'Divergence wrote');
});
holdCase('unknown trigger is not silently considered the hold',static function(): void {
    $db=new CoexistenceOracle();$db->triggerNames[]='unreviewed';holdReject(fn()=>(new Guard())->inspect($db),'trigger');
});
holdCase('nonclean SQLSTATE cannot qualify plausible metadata',static function(): void {
    $db=new CoexistenceOracle();$db->status='HY000';holdReject(fn()=>(new Guard())->inspect($db),'status');
});
holdCase('missing transaction denies before PDO',static function(): void {
    $db=new CoexistenceOracle();$db->transaction=false;holdReject(fn()=>(new Hold())->assertHeld($db,holdExpected()),'transaction');holdCheck($db->queries===[],'No transaction touched metadata');
});
holdCase('actual wrong server fails before metadata and row locks',static function(): void {
    $db=new CoexistenceOracle();$db->uuid='00000000-0000-4000-8000-000000000002';
    holdReject(fn()=>(new Hold())->assertHeld($db,holdExpected()),'physical target');holdCheck(count($db->queries)===1,'Wrong target traversed schema');
});
holdCase('ACTIVE exact binding locks row after transactional MDL and trigger check',static function(): void {
    $db=new CoexistenceOracle();holdActive($db);(new Hold())->assertHeld($db,holdExpected());
    $mdl=array_search('SELECT ID FROM fiscal_sequence LIMIT 0',$db->queries,true);
    $meta=array_key_first(array_filter($db->queries,static fn(string $s):bool=>str_contains($s,'FROM information_schema.TRIGGERS')));
    holdCheck(is_int($mdl) && is_int($meta) && $mdl<$meta && str_ends_with(end($db->queries),' FOR UPDATE'),'MDL/row lock ordering differs');
    holdCheck($db->writes===[],'Admission wrote');
});
foreach (['server_uuid','target_schema','permit_sha256','decision_id','policy_sha256','source_sha256'] as $field)
    holdCase('ACTIVE row '.$field.' mismatch rejects',static function()use($field): void {
        $db=new CoexistenceOracle();holdActive($db);$db->row[0][strtoupper($field)].='x';
        holdReject(fn()=>(new Hold())->assertHeld($db,holdExpected()),'binding differs');
    });
holdCase('RELEASED row cannot admit historical exception',static function(): void {
    $db=new CoexistenceOracle();holdActive($db);$db->row[0]['STATE']='RELEASED';holdReject(fn()=>(new Hold())->assertHeld($db,holdExpected()),'ACTIVE singleton');
});
holdCase('empty hold does not admit an import',static function(): void {
    $db=new CoexistenceOracle();holdReject(fn()=>(new Hold())->assertHeld($db,holdExpected()),'ACTIVE singleton');
});
holdCase('explicit activation and quiescence required before SQL',static function(): void {
    $db=new CoexistenceOracle();holdReject(fn()=>(new Hold())->activate($db,holdExpected(),[],'',false),'confirmation');holdCheck($db->queries===[] && $db->writes===[],'Unconfirmed activation touched PDO');
});
holdCase('actual target profile has typed absence and no issuance claim',static function(): void {
    $db=new CoexistenceOracle();$p=(new Hold())->inspectTarget($db);
    holdCheck($p['checkpoints']===[['series'=>'A','year'=>2026,'last_num'=>0],['series'=>'R','year'=>2026,'last_num'=>null]],'Absence was coerced');
    holdCheck(array_keys($p)===['format','server_uuid','target_schema','checkpoints','fiscal_sequence_sha256','fiscal_chain_sha256'],'Unexpected authority flag');
    holdCheck($db->writes===[],'Inspector wrote');
});
holdCase('present NULL checkpoint cannot masquerade as typed absence',static function(): void {
    $db=new CoexistenceOracle();$db->sequence[0]['LAST_NUM']=null;
    holdReject(fn()=>(new Hold())->inspectTarget($db),'checkpoint value');
});
holdCase('overflow or duplicate checkpoint is rejected by target inspector',static function(): void {
    $db=new CoexistenceOracle();$db->sequence[0]['LAST_NUM']=2147483648;
    holdReject(fn()=>(new Hold())->inspectTarget($db),'checkpoint value');
    $db=new CoexistenceOracle();$db->sequence[]=$db->sequence[0];
    holdReject(fn()=>(new Hold())->inspectTarget($db),'ambiguous');
});
holdCase('activation inserts only persistent technical row and leaves both checkpoints byte exact',static function(): void {
    $db=new CoexistenceOracle();$db->transaction=false;$db->activation=true;$h=new Hold();$before=[$db->sequence,$db->chain];
    $p=$h->planActivation($db,holdExpected());holdCheck($db->writes===[],'Plan wrote');
    $r=$h->activate($db,array_reverse(holdExpected(),true),$p,Hold::ACTIVATION_CONFIRMATION,true);
    holdCheck($r['created']===true && $r['hold_state']==='ACTIVE' && [$db->sequence,$db->chain]===$before,'Activation changed counter/chain');
    holdCheck(count($db->writes)===3 && str_starts_with($db->writes[0],'LOCK TABLES ') && $db->writes[2]==='UNLOCK TABLES','Unbounded activation writes');
    $db->transaction=true;$h->assertHeld($db,holdExpected());
});
holdCase('activation replay with exact bindings never inserts another row or releases hold',static function(): void {
    $db=new CoexistenceOracle();$db->transaction=false;$db->activation=true;$h=new Hold();$p=$h->planActivation($db,holdExpected());
    $h->activate($db,holdExpected(),$p,Hold::ACTIVATION_CONFIRMATION,true);$db->writes=[];
    $r=$h->activate($db,holdExpected(),$p,Hold::ACTIVATION_CONFIRMATION,true);
    holdCheck($r['created']===false && count($db->writes)===2 && $db->row[0]['STATE']==='ACTIVE','Replay changed persistent hold');
});
holdCase('allocation completed while acquiring exclusive lock invalidates review before INSERT',static function(): void {
    $db=new CoexistenceOracle();$db->transaction=false;$db->activation=true;$h=new Hold();$p=$h->planActivation($db,holdExpected());
    $db->changeCheckpointOnLock=true;
    holdReject(fn()=>$h->activate($db,holdExpected(),$p,Hold::ACTIVATION_CONFIRMATION,true),'checkpoint changed');
    holdCheck($db->row===[] && count($db->writes)===2 && $db->writes[1]==='UNLOCK TABLES','Divergent review inserted a row');
});
holdCase('changed fiscal chain invalidates old activation review',static function(): void {
    $db=new CoexistenceOracle();$db->transaction=false;$db->activation=true;$h=new Hold();$p=$h->planActivation($db,holdExpected());
    $db->chain[0]['LAST_FISCAL_ORDER']=1;
    holdReject(fn()=>$h->activate($db,holdExpected(),$p,Hold::ACTIVATION_CONFIRMATION,true),'checkpoint changed');
    holdCheck($db->writes===[],'Changed chain reached exclusive lock');
});
holdCase('count-preserving unknown predecessor filename is not a canonical148 inventory',static function(): void {
    $dir=sys_get_temp_dir().'/c43-hold-inventory-'.bin2hex(random_bytes(8));mkdir($dir.'/migrations',0700,true);
    try {
        $files=glob(dirname(__DIR__).'/database/migrations/*.sql');
        foreach ($files as $file) copy($file,$dir.'/migrations/'.basename($file));
        $first=$dir.'/migrations/'.basename($files[0]);rename($first,$dir.'/migrations/2020_01_01_000001_unknown.sql');
        holdReject(fn()=>(new Guard($dir))->canonicalFiles(),'original148');
    } finally { foreach (glob($dir.'/migrations/*.sql') as $p) unlink($p);rmdir($dir.'/migrations');rmdir($dir); }
});

echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,
    'connections'=>0,'actual_SQL_executed'=>false,'native_locking_or_trigger_behavior_certified'=>false],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
