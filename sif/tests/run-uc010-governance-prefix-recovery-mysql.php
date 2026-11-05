<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\Uc010GovernancePrefixRecoveryGuard as Guard;
use Prisma\Sif\Database\Uc010MigrationSafetyGuard as First;

$socket=getenv('PRISMA_UC010_GOVERNANCE_MYSQL_SOCKET');
$expected=getenv('PRISMA_UC010_GOVERNANCE_SERVER_UUID');
if(!is_string($socket)||$socket===''){fwrite(STDERR,"SKIP: isolated governance socket required\n");exit(77);}
if(!is_string($expected)||preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected)!==1)
    throw new RuntimeException('Explicit isolated governance server UUID required');
$dsn='mysql:unix_socket='.$socket.';charset=utf8mb4';
$opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO($dsn,'root','',$opts);
if($admin->query('SELECT VERSION()')->fetchColumn()!=='8.0.40'||$admin->query('SELECT @@server_uuid')->fetchColumn()!==$expected)
    throw new RuntimeException('Wrong isolated governance lab');
$source=dirname(__DIR__).'/database/migrations/';
const GOV9='2026_10_08_000001_harden_uc010_declaration_immutability.sql';
const GOV11='2026_10_08_000002_harden_uc010_single_activation.sql';
const GOV12='2026_10_08_000003_normalize_uc010_declaration_status.sql';
const GOV13='2026_10_08_000004_harden_uc010_state_pointer.sql';
const GOV14='2026_10_08_000005_harden_uc010_version_state_machine.sql';
$all=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$selection=array_column(array_slice($all['files'],0,14),'migration_file');
$prefix='migration_lab_govprefix_'.bin2hex(random_bytes(4));
$results=[];$assertions=0;

final class GovernanceReadOnlyNativePdo extends PDO
{
    public int $reads=0;public int $writes=0;
    public function configure():void
    {parent::exec('SET NAMES utf8mb4');parent::exec("SET SESSION time_zone='+00:00'");}
    private function selectOnly(string $sql):void
    {if(preg_match('/^SELECT\b/',ltrim($sql))!==1){++$this->writes;throw new LogicException('Guard attempted non-SELECT');}++$this->reads;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {$this->selectOnly($query);return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {$this->selectOnly($query);return$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
    public function exec(string $statement):int|false{++$this->writes;throw new LogicException('Guard must not exec');}
}
function govCheck(bool $ok,string $message):void
{global$assertions;if(!$ok)throw new RuntimeException('FAIL '.$message);++$assertions;}
function govExec(PDO$db,string$sql):void
{
    if(preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|REPLACE)\b/i',$sql)===1
        ||preg_match('/(?:^|;)\s*(?:UPDATE|DELETE)\b/i',$sql)===1)throw new LogicException('Forbidden governance SQL');
    $db->exec($sql);
}
function govFragment(string$file,int$first,int$last):string
{global$source;$lines=explode("\n",file_get_contents($source.$file));return trim(implode("\n",array_slice($lines,$first-1,$last-$first+1)));}
function govBase(string$suffix,string$declarationDefault='utf8mb4_unicode_ci',bool$prelude=true):array
{
    global$admin,$prefix,$dsn,$opts,$source;
    $schema=$prefix.'_'.$suffix;
    govCheck(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)===1,'new lab name');
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new PDO($dsn.';dbname='.$schema,'root','',$opts);
    $db->exec('SET NAMES utf8mb4');$db->exec("SET SESSION time_zone='+00:00'");
    govExec($db,"CREATE TABLE sif_version(ID BIGINT AUTO_INCREMENT PRIMARY KEY,UUID_VERSION CHAR(36) NOT NULL UNIQUE,
        VERSION_CODE VARCHAR(80) NOT NULL,GIT_REVISION CHAR(40) NOT NULL,ARTIFACT_HASH CHAR(64) NOT NULL,
        CONFIG_HASH CHAR(64) NOT NULL,DATABASE_VERSION VARCHAR(80) NOT NULL,STATUS VARCHAR(30) NOT NULL DEFAULT 'DRAFT',
        CREATED_BY VARCHAR(120) NOT NULL,CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        ACTIVATED_AT DATETIME(6) NULL,IDEMPOTENCY_KEY VARCHAR(140) NULL,IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    govExec($db,"CREATE TABLE sif_version_activation(ID BIGINT AUTO_INCREMENT PRIMARY KEY,UUID_VERSION CHAR(36) NOT NULL,
        STATUS VARCHAR(30) NOT NULL DEFAULT 'ACTIVATED') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    govExec($db,'CREATE TABLE sif_version_state(ID TINYINT NOT NULL PRIMARY KEY,ACTIVE_UUID_VERSION CHAR(36) NULL,
        LOCK_VERSION BIGINT NOT NULL DEFAULT 0,UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    govExec($db,"CREATE TABLE sif_declaration(ID BIGINT AUTO_INCREMENT PRIMARY KEY,
        STATUS VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ACTIVE')
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=".$declarationDefault);
    govExec($db,'CREATE TABLE usoc_lifecycle_execution(ID BIGINT PRIMARY KEY,OPERATION VARCHAR(30) NOT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    govExec($db,'INSERT INTO sif_version_state(ID,ACTIVE_UUID_VERSION,LOCK_VERSION) VALUES(1,NULL,0)');
    if($prelude){foreach(['2026_10_02_000033_allow_usoc_course_change_execution.sql',
        '2026_10_04_000001_harden_uc010_version_governance.sql',
        '2026_10_04_000002_harden_uc010_singleton_state.sql']as$file){
        govExec($db,(new First())->firstBlockRecoverySql($db,$source.$file));
        (new First())->assertAfterFirstBlockRecovery($db,$source.$file);
    }}
    $read=new GovernanceReadOnlyNativePdo($dsn.';dbname='.$schema,'root','',$opts);$read->configure();
    return[$db,$read];
}
function govRows(PDO$db):array
{
    $result=[];foreach(['sif_version','sif_version_activation','sif_version_state','sif_declaration','usoc_lifecycle_execution']as$table)
        $result[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    return$result;
}
function govSchema(PDO$db):array
{
    $result=[];
    foreach($db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN)as$table)
        $result[$table]=$db->query('SHOW CREATE TABLE `'.str_replace('`','``',$table).'`')->fetch(PDO::FETCH_NUM)[1];
    return$result;
}
function govCase(string$label,string$file,?callable$fixture=null,?string$review=null,string$tableDefault='utf8mb4_unicode_ci'):void
{
    global$source,$selection,$results;
    [$db,$read]=govBase(str_pad((string)count($results),2,'0',STR_PAD_LEFT),$tableDefault);
    if($fixture!==null)$fixture($db);
    $before=govRows($db);$schemaBefore=govSchema($db);$sql=null;$error=null;
    $columns=$db->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,COLUMN_DEFAULT FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
    try{
        $sql=(new Guard())->executionSql($read,$source.$file,$selection);
        govCheck($review===null,'expected review '.$label);
        govCheck(preg_match('/\b(?:DROP|TRUNCATE)\b/',$sql)!==1,'no destructive recovery');
        govCheck(preg_match('/(?:^|;)\s*(?:UPDATE|DELETE|INSERT)\b/',$sql)!==1,'no top-level row DML');
        govExec($db,$sql);(new Guard())->assertAfter($read,$source.$file,$selection);
        govCheck((new Guard())->executionSql($read,$source.$file,$selection)==='DO 0','exact source replay');
        if($file===GOV12){$status=$db->query("SELECT COLUMN_DEFAULT,COLLATION_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_declaration' AND COLUMN_NAME='STATUS'")->fetch(PDO::FETCH_ASSOC);
            govCheck($status===['COLUMN_DEFAULT'=>'APPROVED','COLLATION_NAME'=>$tableDefault],'canonical MODIFY inherits qualified table default');}
    }catch(RuntimeException$exception){$error=$exception->getMessage();
        if($review===null||!str_contains($error,$review))throw$exception;
        govCheck($sql===null,'review returns no executable DDL');
        govCheck(govSchema($db)===$schemaBefore,'review preserves complete table definitions');
        govCheck($db->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,COLUMN_DEFAULT FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC)===$columns,'review leaves columns untouched');}
    govCheck(($review===null)===($error===null),'expected outcome');govCheck(govRows($db)===$before,'all existing cells and singleton preserved');
    govCheck($read->writes===0&&$read->reads>0,'planner and postflight SELECT only');
    govCheck((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('sif_schema_migration','sif_seed_migration')")->fetchColumn()===0,'guard never creates ledger');
    $results[]=['label'=>$label,'passed'=>true,'review_expected'=>$review!==null,'rows_and_singleton_preserved'=>true,
        'guard_write_attempts'=>0,'guard_read_queries'=>$read->reads];echo'PASS '.$label."\n";
}

try{
    foreach([GOV9,GOV11,GOV12,GOV13,GOV14]as$file)govCase('absent objects '.$file,$file);
    govCase('declaration MODIFY inherits 0900 table default',GOV12,null,null,'utf8mb4_0900_ai_ci');
    govCase('partial declaration MODIFY resumes CHECK only',GOV12,static function(PDO$db):void{
        govExec($db,"ALTER TABLE sif_declaration MODIFY COLUMN STATUS VARCHAR(30) NOT NULL DEFAULT 'APPROVED'");
        govExec($db,govFragment(GOV9,11,15));
    });
    govCase('partial 0900 MODIFY resumes without rewriting collation',GOV12,static function(PDO$db):void{
        govExec($db,"ALTER TABLE sif_declaration MODIFY COLUMN STATUS VARCHAR(30) NOT NULL DEFAULT 'APPROVED'");
    },null,'utf8mb4_0900_ai_ci');
    govCase('partial declaration CHECK resumes default and triggers',GOV12,static function(PDO$db):void{
        govExec($db,"ALTER TABLE sif_declaration ADD CONSTRAINT chk_sif_declaration_status_uc010 CHECK(STATUS='APPROVED')");
    });
    govCase('partial exact version trigger set resumes remaining triggers',GOV14,static function(PDO$db):void{govExec($db,govFragment(GOV14,10,18));});
    govCase('exact activation unique key remains no-op',GOV11,static function(PDO$db):void{govExec($db,govFragment(GOV11,5,6));});
    govCase('nonempty declaration history blocks before normalization',GOV12,static function(PDO$db):void{
        govExec($db,"INSERT INTO sif_declaration(STATUS) VALUES('ACTIVE')");
    },'requires empty governance');
    govCase('nonempty valid USOC history blocks',GOV9,static function(PDO$db):void{govExec($db,"INSERT INTO usoc_lifecycle_execution VALUES(9,'CANCELLATION')");},'requires empty governance');
    govCase('nonempty activation duplicates remain review',GOV11,static function(PDO$db):void{
        govExec($db,"INSERT INTO sif_version_activation(UUID_VERSION) VALUES('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'),('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee')");
    },'requires empty governance');
    govCase('wrong activation index prefix is rejected',GOV11,static function(PDO$db):void{
        govExec($db,'ALTER TABLE sif_version_activation ADD UNIQUE KEY uq_sif_version_activation_once(UUID_VERSION(12))');
    },'unique index definition');
    govCase('unenforced declaration CHECK remains review',GOV12,static function(PDO$db):void{
        govExec($db,"ALTER TABLE sif_declaration ADD CONSTRAINT chk_sif_declaration_status_uc010 CHECK(STATUS='APPROVED') NOT ENFORCED");
    },'CHECK definition');
    govCase('schema CHECK name collision remains review',GOV12,static function(PDO$db):void{
        govExec($db,'CREATE TABLE other_table(ID INT,CONSTRAINT chk_sif_declaration_status_uc010 CHECK(ID>0))');
    },'CHECK definition');
    govCase('unknown contradictory declaration CHECK remains review',GOV12,static function(PDO$db):void{
        govExec($db,"ALTER TABLE sif_declaration ADD CONSTRAINT unreviewed_declaration_rule CHECK(STATUS='ACTIVE')");
    },'declaration CHECK');
    govCase('unknown permissive declaration CHECK remains review',GOV12,static function(PDO$db):void{
        govExec($db,'ALTER TABLE sif_declaration ADD CONSTRAINT unreviewed_declaration_rule CHECK(CHAR_LENGTH(STATUS)>0)');
    },'declaration CHECK');
    govCase('divergent immutable trigger is preserved for review',GOV9,static function(PDO$db):void{
        govExec($db,str_replace('sif_declaration is immutable','different literal',govFragment(GOV9,11,15)));
    },'trigger name/table/event/body/order');
    govCase('complex pointer body cannot match by one SIGNAL',GOV13,static function(PDO$db):void{
        govExec($db,str_replace('active_count <> 0','active_count <> 2',govFragment(GOV13,8,36)));
    },'trigger name/table/event/body/order');
    govCase('complex version body divergence remains review',GOV14,static function(PDO$db):void{
        govExec($db,str_replace("NEW.STATUS <> 'DRAFT'","NEW.STATUS <> 'draft'",govFragment(GOV14,10,18)));
    },'trigger name/table/event/body/order');
    govCase('unknown trigger is not accepted by name allowlist',GOV14,static function(PDO$db):void{
        govExec($db,"CREATE TRIGGER unreviewed BEFORE INSERT ON sif_version FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='unknown'");
    },'unknown trigger');
    govCase('existing exact body with different creation SQL mode is review',GOV14,static function(PDO$db):void{
        $mode=$db->query('SELECT @@sql_mode')->fetchColumn();$db->exec("SET SESSION sql_mode=CONCAT(@@sql_mode,',ANSI_QUOTES')");
        govExec($db,govFragment(GOV14,10,18));$q=$db->prepare('SET SESSION sql_mode=?');$q->execute([$mode]);
    },'creation context');
    govCase('referenced version column divergence blocks',GOV14,static function(PDO$db):void{
        govExec($db,'ALTER TABLE sif_version MODIFY COLUMN ARTIFACT_HASH CHAR(63) NOT NULL');
    },'referenced column definition');
    [$db,$read]=govBase('sequence');$before=govRows($db);
    foreach([GOV9,GOV11,GOV12,GOV13,GOV14]as$file){govExec($db,(new Guard())->executionSql($read,$source.$file,$selection));(new Guard())->assertAfter($read,$source.$file,$selection);}
    foreach([GOV9,GOV11,GOV12,GOV13,GOV14]as$file)govCheck((new Guard())->executionSql($read,$source.$file,$selection)==='DO 0','extended governance replay');
    foreach(array_slice($selection,0,3)as$file)govCheck((new First())->firstBlockRecoverySql($read,$source.$file,$selection)==='DO 0','first3 replay retains exact selected additional contracts');
    $blocked=false;try{(new First())->firstBlockRecoverySql($read,$source.$selection[1]);}catch(RuntimeException$error){$blocked=str_contains($error->getMessage(),'trigger name/table');}
    govCheck($blocked,'default old guard still rejects added version triggers');
    $blocked=false;try{(new First())->firstBlockRecoverySql($read,$source.$selection[2],array_slice($selection,0,12));}catch(RuntimeException$error){$blocked=str_contains($error->getMessage(),'trigger name/table');}
    govCheck($blocked,'unselected pointer trigger cannot be adopted');
    govCheck(govRows($db)===$before&&$read->writes===0,'whole sequence preserves every original cell');
    $results[]=['label'=>'whole governance sequence and bounded first3 replay','passed'=>true,
        'rows_and_singleton_preserved'=>true,'guard_write_attempts'=>0];echo"PASS whole governance sequence and bounded first3 replay\n";
    $report=['format'=>'PRISMA_UC010_GOVERNANCE_PREFIX_RECOVERY_NATIVE_V1','mysql'=>'8.0.40','cases'=>$results,
        'passed'=>count($results),'failed'=>0,'assertions'=>$assertions,'network'=>'none','only_new_lab_schemas'=>true,
        'all_governance_declarations_usoc_rows_preserved'=>true,'singleton_all_fields_preserved'=>true,
        'guard_source_sha256'=>hash_file('sha256',dirname(__DIR__).'/src/Database/Uc010GovernancePrefixRecoveryGuard.php'),
        'first_block_source_sha256'=>hash_file('sha256',dirname(__DIR__).'/src/Database/Uc010MigrationSafetyGuard.php'),
        'test_source_sha256'=>hash_file('sha256',__FILE__),'manual_ledger_changes'=>false,'seed_payloads_executed'=>0,
        'canonical_update_executed'=>false,'drop_truncate_executed'=>false,'fiscal_services_called'=>false,
        'actual_snapshot_restored'=>false,'application_allowed'=>false];
    $out=getenv('PRISMA_UC010_GOVERNANCE_EVIDENCE');if(is_string($out)&&$out!==''){
        $h=fopen($out,'x');if($h===false)throw new RuntimeException('Evidence must be new');chmod($out,0600);
        fwrite($h,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");fclose($h);}
    echo'RESULT '.count($results).' PASS / 0 FAIL; '.$assertions." assertions\n";
}catch(Throwable$error){fwrite(STDERR,'FAIL '.$error->getMessage()."\n");exit(1);}
