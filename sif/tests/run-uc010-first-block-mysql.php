<?php

declare(strict_types=1);

// Only NEW migration_lab_* fixtures. Guard connections execute SELECT only.
// No MigrationRunner, original pending SQL, DROP/TRUNCATE, seeds or ledger.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\Uc010MigrationSafetyGuard;

$socket=getenv('PRISMA_UC010_FIRST_BLOCK_MYSQL_SOCKET');
if(!is_string($socket)||$socket===''){fwrite(STDERR,"SKIP: isolated MySQL socket required\n");exit(77);}
$expected=getenv('PRISMA_UC010_FIRST_BLOCK_SERVER_UUID');
if(!is_string($expected)||preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected)!==1)throw new RuntimeException('Explicit lab server UUID required');
$dsn='mysql:unix_socket='.$socket.';charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$user=getenv('PRISMA_UC010_FIRST_BLOCK_MYSQL_USER')?:'root';
$password=getenv('PRISMA_UC010_FIRST_BLOCK_MYSQL_PASSWORD')?:'';
$admin=new PDO($dsn,$user,$password,$options);
$version=$admin->query('SELECT VERSION()')->fetchColumn();
if($version!=='8.0.40'||$admin->query('SELECT @@server_uuid')->fetchColumn()!==$expected)throw new RuntimeException('Wrong isolated lab identity');

const UC010_USOC='2026_10_02_000033_allow_usoc_course_change_execution.sql';
const UC010_VERSION='2026_10_04_000001_harden_uc010_version_governance.sql';
const UC010_STATE='2026_10_04_000002_harden_uc010_singleton_state.sql';
const UC010_UUID='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
const UC010_OTHER_UUID='11111111-2222-4333-8444-555555555555';

final class FirstBlockReadonlyNativePdo extends PDO
{
    public int $reads=0;
    public int $writes=0;
    private function selectOnly(string $sql):void
    {
        if(preg_match('/^SELECT\b/',ltrim($sql))!==1){++$this->writes;throw new LogicException('Guard attempted non-SELECT');}
        ++$this->reads;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{$this->selectOnly($query);return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->selectOnly($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
    public function exec(string $statement):int|false{++$this->writes;throw new LogicException('Guard must not exec');}
}

$predecessorPath=dirname(__DIR__).'/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql';
$usoc=(string)file_get_contents($predecessorPath);
if(hash('sha256',$usoc)!=='62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c')throw new RuntimeException('Predecessor fixture source changed');
function nativeReplace(string $source,string $old,string $new):string
{
    if(substr_count($source,$old)!==1)throw new LogicException('Fixture substitution is not unique');
    return str_replace($old,$new,$source);
}
function nativeBase():array
{
    global $usoc;
    // Minimal selected physical prerequisites. These are synthetic governance
    // rows, not a full SIF reconstruction or an activation service invocation.
    return [
        'usoc'=>$usoc,
        'version'=>"CREATE TABLE sif_version (UUID_VERSION CHAR(36) NOT NULL UNIQUE,STATUS VARCHAR(30) NOT NULL DEFAULT 'DRAFT') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        'activation'=>"CREATE TABLE sif_version_activation (ID BIGINT AUTO_INCREMENT PRIMARY KEY,STATUS VARCHAR(30) NOT NULL DEFAULT 'ACTIVATED') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        'state'=>"CREATE TABLE sif_version_state (ID TINYINT NOT NULL PRIMARY KEY,ACTIVE_UUID_VERSION CHAR(36) NULL,LOCK_VERSION BIGINT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        'rows'=>['INSERT INTO sif_version_state (ID,ACTIVE_UUID_VERSION,LOCK_VERSION) VALUES (1,NULL,0)'],
        'extra'=>[],
    ];
}
function nativeSnapshot(PDO $db):array
{
    $snapshot=[];
    foreach([
        'tables'=>'SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME',
        'columns'=>'SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION',
        'indexes'=>'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE,COLLATION,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
        'checks'=>"SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME",
        'triggers'=>'SELECT EVENT_OBJECT_TABLE,TRIGGER_NAME,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME',
    ]as$key=>$sql)$snapshot[$key]=$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $snapshot['rows']=[];
    foreach($snapshot['tables']as$table){
        $name=$table['TABLE_NAME'];
        if(!in_array($name,['usoc_lifecycle_execution','sif_version','sif_version_activation','sif_version_state','alien_table'],true))throw new LogicException('Unexpected fixture table');
        $snapshot['rows'][$name]=$db->query('SELECT * FROM `'.$name.'`')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $snapshot;
}

$prefix='migration_lab_uc010first_'.bin2hex(random_bytes(4));$results=[];
function nativeFirstCase(string $label,string $file,?callable $change=null,?string $expectedError=null):void
{
    global $admin,$dsn,$user,$password,$options,$prefix,$results;
    $fixture=nativeBase();if($change!==null)$change($fixture);
    $schema=$prefix.'_'.str_pad((string)count($results),2,'0',STR_PAD_LEFT);
    if(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)!==1)throw new LogicException('Unsafe test schema');
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new PDO($dsn.';dbname='.$schema,$user,$password,$options);
    if($db->query('SELECT DATABASE()')->fetchColumn()!==$schema)throw new LogicException('Wrong test database');
    foreach(['usoc','version','activation','state']as$key)if($fixture[$key]!==null)$db->exec($fixture[$key]);
    foreach($fixture['rows']as$sql)$db->exec($sql);
    foreach($fixture['extra']as$sql)$db->exec($sql);
    $before=nativeSnapshot($db);
    $readonly=new FirstBlockReadonlyNativePdo($dsn.';dbname='.$schema,$user,$password,$options);
    $caught=null;
    try{(new Uc010MigrationSafetyGuard())->assertBefore($readonly,$file);if($expectedError===null)(new Uc010MigrationSafetyGuard())->assertBefore($readonly,$file);}
    catch(RuntimeException $error){$caught=$error->getMessage();}
    $after=nativeSnapshot($db);
    $unchanged=$before===$after;
    $passed=$unchanged&&$readonly->writes===0&&($expectedError===null?$caught===null:($caught!==null&&str_contains($caught,$expectedError)));
    $results[]=['label'=>$label,'migration'=>$file,'schema'=>$schema,'passed'=>$passed,'expected_error'=>$expectedError,'actual_error'=>$caught,'guard_selects'=>$readonly->reads,'guard_writes'=>$readonly->writes,'catalog_and_rows_unchanged'=>$unchanged,'snapshot_sha256_before'=>hash('sha256',json_encode($before,JSON_THROW_ON_ERROR)),'snapshot_sha256_after'=>hash('sha256',json_encode($after,JSON_THROW_ON_ERROR))];
    echo($passed?'PASS ':'FAIL ').$label."\n";
}

foreach([UC010_USOC,UC010_VERSION,UC010_STATE]as$file)nativeFirstCase('clean predecessor '.$file,$file);
nativeFirstCase('missing USOC table',UC010_USOC,static function(array &$f):void{$f['usoc']=null;},'table metadata');
nativeFirstCase('missing old operation CHECK as in initial snapshot',UC010_USOC,static function(array &$f):void{$f['usoc']=nativeReplace($f['usoc'],",\n    CONSTRAINT chk_usoc_lifecycle_operation\n        CHECK (OPERATION IN ('CANCELLATION'))",'');},'USOC predecessor CHECK');
nativeFirstCase('expanded CHECK without ledger blocks',UC010_USOC,static function(array &$f):void{$f['usoc']=nativeReplace($f['usoc'],"CHECK (OPERATION IN ('CANCELLATION'))","CHECK (OPERATION IN ('CANCELLATION','COURSE_CHANGE'))");},'USOC predecessor CHECK');
nativeFirstCase('unenforced old CHECK blocks',UC010_USOC,static function(array &$f):void{$f['usoc']=nativeReplace($f['usoc'],"CHECK (OPERATION IN ('CANCELLATION'))","CHECK (OPERATION IN ('CANCELLATION')) NOT ENFORCED");},'USOC predecessor CHECK');
nativeFirstCase('wrong operation physical width blocks',UC010_USOC,static function(array &$f):void{$f['usoc']=nativeReplace($f['usoc'],'OPERATION VARCHAR(30)','OPERATION VARCHAR(20)');},'column definition');
nativeFirstCase('preexisting ACTIVE guard as in initial snapshot',UC010_VERSION,static function(array &$f):void{$f['version']=nativeReplace($f['version'],"STATUS VARCHAR(30)","ACTIVE_UNIQUE_GUARD TINYINT GENERATED ALWAYS AS (CASE WHEN STATUS='ACTIVE' THEN 1 ELSE NULL END) STORED,STATUS VARCHAR(30)");},'unique guard already exists');
nativeFirstCase('preexisting ACTIVE index blocks',UC010_VERSION,static function(array &$f):void{$f['version']=nativeReplace($f['version'],') ENGINE=',',KEY uq_sif_version_single_active (STATUS)) ENGINE=');},'unique index already exists');
foreach([UC010_VERSION=>'chk_sif_version_activation_status_uc010',UC010_STATE=>'chk_sif_version_state_singleton_uc010']as$file=>$name){
 nativeFirstCase('schema-wide CHECK collision '.$name,$file,static function(array &$f)use($name):void{$f['extra'][]='CREATE TABLE alien_table (ID INT,CONSTRAINT '.$name.' CHECK (ID>0)) ENGINE=InnoDB';},'constraint name is already occupied');
}
nativeFirstCase('invalid version status blocks',UC010_VERSION,static function(array &$f):void{$f['rows'][]="INSERT INTO sif_version VALUES ('".UC010_UUID."','UNKNOWN')";},'Version historic statuses');
nativeFirstCase('multiple ACTIVE block',UC010_VERSION,static function(array &$f):void{$f['rows'][]="INSERT INTO sif_version VALUES ('".UC010_UUID."','ACTIVE'),('".UC010_OTHER_UUID."','ACTIVE')";},'Multiple ACTIVE');
nativeFirstCase('invalid activation status blocks',UC010_VERSION,static function(array &$f):void{$f['rows'][]="INSERT INTO sif_version_activation (STATUS) VALUES ('UNKNOWN')";},'Activation historic statuses');
foreach([UC010_VERSION=>['sif_version_activation','trg_sif_version_activation_no_update'],UC010_STATE=>['sif_version_state','trg_sif_version_state_no_delete']]as$file=>[$table,$name]){
 nativeFirstCase('existing target trigger '.$name,$file,static function(array &$f)use($table,$name):void{$f['extra'][]='CREATE TRIGGER '.$name.' BEFORE DELETE ON '.$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic guard'";},'table has triggers');
 nativeFirstCase('alien table DROP-name collision '.$name,$file,static function(array &$f)use($name):void{$f['extra'][]='CREATE TABLE alien_table (ID INT) ENGINE=InnoDB';$f['extra'][]='CREATE TRIGGER '.$name." BEFORE DELETE ON alien_table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic guard'";},'table has triggers');
}
nativeFirstCase('unknown version trigger blocks',UC010_VERSION,static function(array &$f):void{$f['extra'][]="CREATE TRIGGER unknown_guard BEFORE UPDATE ON sif_version FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic guard'";},'table has triggers');
nativeFirstCase('missing singleton row blocks',UC010_STATE,static function(array &$f):void{$f['rows']=[];},'exactly ID=1');
nativeFirstCase('multiple singleton rows block',UC010_STATE,static function(array &$f):void{$f['rows'][]='INSERT INTO sif_version_state VALUES (2,NULL,0)';},'exactly ID=1');
nativeFirstCase('wrong singleton key blocks',UC010_STATE,static function(array &$f):void{$f['rows']=['INSERT INTO sif_version_state VALUES (2,NULL,0)'];},'exactly ID=1');
nativeFirstCase('NULL to ACTIVE adoption remains blocked',UC010_STATE,static function(array &$f):void{$f['rows'][]="INSERT INTO sif_version VALUES ('".UC010_UUID."','ACTIVE')";},'adoption requires material reconciliation');
nativeFirstCase('pointer disagreement blocks',UC010_STATE,static function(array &$f):void{$f['rows']=["INSERT INTO sif_version_state VALUES (1,'".UC010_OTHER_UUID."',0)","INSERT INTO sif_version VALUES ('".UC010_UUID."','ACTIVE')"];},'pointer and ACTIVE version disagree');
nativeFirstCase('negative lock blocks',UC010_STATE,static function(array &$f):void{$f['rows']=['INSERT INTO sif_version_state VALUES (1,NULL,-1)'];},'lock is negative');
nativeFirstCase('journal with initial zero lock blocks',UC010_STATE,static function(array &$f):void{$f['rows'][]="INSERT INTO sif_version_activation (STATUS) VALUES ('ACTIVATED')";},'lock and activation journal');
nativeFirstCase('coherent existing pointer remains read-only',UC010_STATE,static function(array &$f):void{$f['rows']=["INSERT INTO sif_version_state VALUES (1,'".UC010_UUID."',1)","INSERT INTO sif_version VALUES ('".UC010_UUID."','ACTIVE')","INSERT INTO sif_version_activation (STATUS) VALUES ('ACTIVATED')"];});
nativeFirstCase('composite primary key blocks',UC010_STATE,static function(array &$f):void{$f['state']=nativeReplace($f['state'],'ID TINYINT NOT NULL PRIMARY KEY','ID TINYINT NOT NULL');$f['state']=nativeReplace($f['state'],') ENGINE=',',PRIMARY KEY (ID,LOCK_VERSION)) ENGINE=');},'primary key is not qualified');
nativeFirstCase('unsigned singleton ID blocks',UC010_STATE,static function(array &$f):void{$f['state']=nativeReplace($f['state'],'ID TINYINT NOT NULL','ID TINYINT UNSIGNED NOT NULL');},'column definition');

$failed=count(array_filter($results,static fn(array $r):bool=>!$r['passed']));
$evidence=['format'=>'PRISMA_UC010_FIRST_BLOCK_NATIVE_GUARD_EVIDENCE_V1','mysql_version'=>$version,'server_uuid'=>$expected,'cases'=>$results,'passed'=>count($results)-$failed,'failed'=>$failed,'source_sha256'=>hash_file('sha256',$predecessorPath),'pending_sql_executed'=>false,'runner_called'=>false,'drop_truncate_executed'=>false,'ledger_created_or_modified'=>false,'guard_writes'=>0,'only_new_lab_schemas'=>true,'limits'=>['Selected physical prerequisites only, not a complete SIF schema or activation-chain audit','Synthetic governance fixtures, no historical imports or running fiscal services','Grants are tested through PDO doubles; no GRANT or account mutation is executed','Concurrent writers and actual hosting are not qualified']];
$output=getenv('PRISMA_UC010_FIRST_BLOCK_EVIDENCE');
if(is_string($output)&&$output!==''){
    if(file_exists($output)||!is_dir(dirname($output)))throw new RuntimeException('Evidence output must be new');
    $f=fopen($output,'x');if($f===false)throw new RuntimeException('Cannot create evidence');fwrite($f,json_encode($evidence,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");fclose($f);chmod($output,0600);
}
echo json_encode(['passed'=>count($results)-$failed,'failed'=>$failed,'guard_writes'=>0,'only_new_lab_schemas'=>true],JSON_THROW_ON_ERROR),"\n";
exit($failed===0?0:1);
