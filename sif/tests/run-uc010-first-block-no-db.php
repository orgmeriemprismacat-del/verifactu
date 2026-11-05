<?php

declare(strict_types=1);

// Only scripted PDO doubles. No connection, migration SQL, ledger or secrets.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\DirectTriggerMetadataVisibility;
use Prisma\Sif\Database\Uc010MigrationReadinessInspector;
use Prisma\Sif\Database\Uc010MigrationSafetyGuard;

const FIRST_USOC = '2026_10_02_000033_allow_usoc_course_change_execution.sql';
const FIRST_VERSION = '2026_10_04_000001_harden_uc010_version_governance.sql';
const FIRST_SINGLETON = '2026_10_04_000002_harden_uc010_singleton_state.sql';
const FIRST_UUID = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

function firstFixture(): array
{
    $definitions = [
        'usoc_lifecycle_execution' => ['OPERATION'=>['varchar(30)','NO',null,'utf8mb4','utf8mb4_unicode_ci']],
        'sif_version' => ['UUID_VERSION'=>['char(36)','NO',null,'utf8mb4','utf8mb4_unicode_ci'], 'STATUS'=>['varchar(30)','NO','DRAFT','utf8mb4','utf8mb4_unicode_ci']],
        'sif_version_activation' => ['STATUS'=>['varchar(30)','NO','ACTIVATED','utf8mb4','utf8mb4_unicode_ci']],
        'sif_version_state' => ['ID'=>['tinyint','NO',null,null,null], 'ACTIVE_UUID_VERSION'=>['char(36)','YES',null,'utf8mb4','utf8mb4_unicode_ci'], 'LOCK_VERSION'=>['bigint','NO','0',null,null]],
    ];
    $tables = [];
    foreach ($definitions as $name=>$columns) {
        $tables[$name] = ['TABLE_NAME'=>$name,'TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB','columns'=>[]];
        foreach ($columns as $column=>$values) {
            [$type,$nullable,$default,$charset,$collation] = $values;
            $tables[$name]['columns'][$column] = ['COLUMN_NAME'=>$column,'COLUMN_TYPE'=>$type,'IS_NULLABLE'=>$nullable,'COLUMN_DEFAULT'=>$default,'EXTRA'=>'','CHARACTER_SET_NAME'=>$charset,'COLLATION_NAME'=>$collation,'GENERATION_EXPRESSION'=>''];
        }
    }
    return ['tables'=>$tables,
        'checks'=>[['TABLE_NAME'=>'usoc_lifecycle_execution','CONSTRAINT_NAME'=>'chk_usoc_lifecycle_operation','CONSTRAINT_TYPE'=>'CHECK','ENFORCED'=>'YES','CHECK_CLAUSE'=>"(`OPERATION` = _utf8mb4\\'CANCELLATION\\')"]],
        'indexes'=>[], 'triggers'=>[],
        'primary'=>[['COLUMN_NAME'=>'ID','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'SUB_PART'=>null,'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null]],
        'state'=>[['ID'=>1,'ACTIVE_UUID_VERSION'=>null,'LOCK_VERSION'=>0]],
        'active'=>[], 'invalid_operations'=>0,'invalid_statuses'=>0,'invalid_activation_statuses'=>0,'journal_rows'=>0,
        'account'=>'guard@localhost','partial_revokes'=>0,
        'grants'=>[['GRANT_SCOPE'=>'GLOBAL','TABLE_NAME'=>null]],
        'fail_prepare'=>null,'fail_execute'=>null,'fail_query'=>null,'count_override'=>null,
        'ledger'=>[], 'schema'=>'migration_lab_fake','server_uuid'=>FIRST_UUID];
}

final class FirstBlockStatement extends PDOStatement
{
    private array $rows = [];
    private mixed $scalar = null;
    public function __construct(private FirstBlockPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->matches('fail_execute',$this->sql)) return false;
        [$this->rows,$this->scalar] = $this->db->read($this->sql,$params ?? []);
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_KEY_PAIR) return $this->db->fixture['ledger'];
        return $this->rows;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->scalar; }
    // Keep the PDO double valid after trigger metadata began checking SQLSTATE.
    public function errorCode(): ?string { return '00000'; }
}

final class FirstBlockPdo extends PDO
{
    public int $writes = 0;
    public int $dataReads = 0;
    public array $queries = [];
    public function __construct(public array $fixture) {}
    public function matches(string $key,string $sql): bool
    {
        return is_string($this->fixture[$key]) && str_contains($sql,$this->fixture[$key]);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if ($this->matches('fail_prepare',$query)) return false;
        return new FirstBlockStatement($this,$query);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    {
        if ($this->matches('fail_query',$query)) return false;
        $s=new FirstBlockStatement($this,$query);$s->execute();return $s;
    }
    public function exec(string $statement): int|false { ++$this->writes;throw new LogicException('No writes allowed'); }
    public function read(string $sql,array $params): array
    {
        if (preg_match('/^SELECT\b/',ltrim($sql)) !== 1) {++$this->writes;throw new LogicException('Non-SELECT attempted');}
        $this->queries[]=$sql;$f=$this->fixture;
        if ($sql==='SELECT CURRENT_USER()')return [[], $f['account']];
        if ($sql==='SELECT @@partial_revokes')return [[], $f['partial_revokes']];
        if ($sql==='SELECT DATABASE()')return [[], $f['schema']];
        if ($sql==='SELECT @@server_uuid')return [[], $f['server_uuid']];
        if (str_contains($sql,'information_schema.USER_PRIVILEGES'))return [$f['grants'],null];
        if (str_contains($sql,"TABLE_NAME = 'sif_schema_migration'"))return [[], count($f['ledger']) ? 1:0];
        if (str_contains($sql,'SELECT MIGRATION_FILE, SHA256'))return [[],null];
        if (str_contains($sql,'information_schema.TABLES')) {
            $row=$f['tables'][$params[0]] ?? null;
            if ($row===null)return [[],null];unset($row['columns']);return [[$row],null];
        }
        if (str_contains($sql,'information_schema.COLUMNS')) {
            if (str_contains($sql,"COLUMN_NAME='ACTIVE_UNIQUE_GUARD'"))return [isset($f['tables']['sif_version']['columns']['ACTIVE_UNIQUE_GUARD']) ? [['COLUMN_NAME'=>'ACTIVE_UNIQUE_GUARD']]:[],null];
            $rows=[];foreach(array_slice($params,1) as $n)if(isset($f['tables'][$params[0]]['columns'][$n]))$rows[]=$f['tables'][$params[0]]['columns'][$n];
            return [$rows,null];
        }
        if (str_contains($sql,'information_schema.STATISTICS'))return [str_contains($sql,"INDEX_NAME='PRIMARY'") ? $f['primary']:$f['indexes'],null];
        if (str_contains($sql,'information_schema.TABLE_CONSTRAINTS')) {
            $rows=array_values(array_filter($f['checks'],static fn(array $r):bool=>in_array($r['CONSTRAINT_NAME'],$params,true)));
            if (!str_contains($sql,'LEFT JOIN'))$rows=array_map(static fn(array $r):array=>['TABLE_NAME'=>$r['TABLE_NAME'],'CONSTRAINT_NAME'=>$r['CONSTRAINT_NAME']],$rows);
            return [$rows,null];
        }
        if (str_contains($sql,'information_schema.TRIGGERS')) {
            if (!str_contains($sql,'OR TRIGGER_NAME IN'))throw new LogicException('DROP target names must be checked schema-wide');
            return [array_values(array_filter($f['triggers'],static fn(array $r):bool=>in_array($r['EVENT_OBJECT_TABLE'],$params,true)||in_array($r['TRIGGER_NAME'],$params,true))),null];
        }
        ++$this->dataReads;
        if ($sql==='SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state')return [$f['state'],null];
        if ($sql==="SELECT UUID_VERSION FROM sif_version WHERE STATUS='ACTIVE'")return [$f['active'],null];
        if (str_starts_with($sql,'SELECT COUNT(*)')) {
            $count=match(true) {
                str_contains($sql,'FROM usoc_lifecycle_execution')=>$f['invalid_operations'],
                str_contains($sql,'FROM sif_version_activation WHERE')=>$f['invalid_activation_statuses'],
                str_contains($sql,'FROM sif_version_activation')=>$f['journal_rows'],
                str_contains($sql,"WHERE STATUS='ACTIVE'")=>count($f['active']),
                str_contains($sql,'FROM sif_version')=>$f['invalid_statuses'],
                default=>throw new LogicException('Unexpected count'),
            };
            return [[['COUNT(*)'=>$f['count_override'] ?? $count]],null];
        }
        throw new LogicException('Unexpected query');
    }
}

$passed=0;$failures=[];
function firstCheck(string $name,callable $run):void
{
    global $passed,$failures;
    try{$run();++$passed;echo "PASS {$name}\n";}catch(Throwable $e){$failures[]=$name.': '.$e->getMessage();}
}
function firstGuardCase(string $label,string $file,?callable $change=null,?string $error=null,bool $metadataFailure=false):void
{
    firstCheck($label,static function()use($file,$change,$error,$metadataFailure):void{
        $f=firstFixture();if($change!==null)$change($f);$before=json_encode($f,JSON_THROW_ON_ERROR);$db=new FirstBlockPdo($f);$caught=null;
        try{(new Uc010MigrationSafetyGuard())->assertBefore($db,$file);}catch(RuntimeException $e){$caught=$e->getMessage();}
        if($error===null && $caught!==null)throw new LogicException($caught);
        if($error!==null && ($caught===null || !str_contains($caught,$error)))throw new LogicException('Missing expected rejection '.$error.'; got '.($caught??'success'));
        if($db->writes!==0 || json_encode($db->fixture,JSON_THROW_ON_ERROR)!==$before)throw new LogicException('Guard mutated state');
        if($metadataFailure && $db->dataReads!==0)throw new LogicException('Metadata rejection occurred after business data reads');
    });
}

foreach([FIRST_USOC,FIRST_VERSION,FIRST_SINGLETON]as$file)firstGuardCase('clean predecessor '.$file,$file);
firstGuardCase('unescaped native literal representation remains bounded',FIRST_USOC,static function(array &$f):void{$f['checks'][0]['CHECK_CLAUSE']="(`OPERATION` = _utf8mb4'CANCELLATION')";});
foreach(['missing'=>null,'expanded'=>"(`OPERATION` in (_utf8mb4'CANCELLATION',_utf8mb4'COURSE_CHANGE'))",'arbitrary'=>"(`OPERATION` = _utf8mb4'CANCELLATION') OR TRUE",'whitespace-rewrite'=>"( `OPERATION` = _utf8mb4'CANCELLATION' )"]as$label=>$clause){
 firstGuardCase('USOC '.$label.' CHECK is blocked',FIRST_USOC,static function(array &$f)use($clause):void{if($clause===null)$f['checks']=[];else$f['checks'][0]['CHECK_CLAUSE']=$clause;},'USOC predecessor CHECK',true);
}
foreach(['ENFORCED'=>'NO','TABLE_NAME'=>'other_table','CONSTRAINT_TYPE'=>'UNIQUE']as$field=>$value)firstGuardCase('USOC CHECK '.$field.' drift',FIRST_USOC,static function(array &$f)use($field,$value):void{$f['checks'][0][$field]=$value;},'USOC predecessor CHECK',true);
firstGuardCase('duplicate native CHECK rows blocked',FIRST_USOC,static function(array &$f):void{$f['checks'][]=$f['checks'][0];},'USOC predecessor CHECK',true);
firstGuardCase('invalid USOC operations blocked',FIRST_USOC,static function(array &$f):void{$f['invalid_operations']=1;},'historic operations');
foreach([FIRST_USOC,FIRST_VERSION,FIRST_SINGLETON]as$file){
 $table=match($file){FIRST_USOC=>'usoc_lifecycle_execution',FIRST_VERSION=>'sif_version',default=>'sif_version_state'};
 foreach(['absent','view','myisam','missing-column','nullable','type','generated','collation']as$change){
  firstGuardCase($file.' metadata '.$change,$file,static function(array &$f)use($table,$change):void{
   $col=$table==='sif_version'?'STATUS':array_key_first($f['tables'][$table]['columns']);
   match($change){
    'absent'=> $f['tables'][$table]=null,'view'=>$f['tables'][$table]['TABLE_TYPE']='VIEW','myisam'=>$f['tables'][$table]['ENGINE']='MyISAM',
    'missing-column'=>$f['tables'][$table]['columns']=[],
    'nullable'=>$f['tables'][$table]['columns'][$col]['IS_NULLABLE']='MAYBE',
    'type'=>$f['tables'][$table]['columns'][$col]['COLUMN_TYPE']='varchar(1)',
    'generated'=>$f['tables'][$table]['columns'][$col]['GENERATION_EXPRESSION']='1',
    'collation'=>$f['tables'][$table]['columns'][$col]['COLLATION_NAME']='utf8mb4_0900_ai_ci',
   };
  },'First-block',true);
 }
}
firstGuardCase('preexisting ACTIVE column blocked',FIRST_VERSION,static function(array &$f):void{$f['tables']['sif_version']['columns']['ACTIVE_UNIQUE_GUARD']=[];},'unique guard already exists',true);
firstGuardCase('preexisting ACTIVE index blocked',FIRST_VERSION,static function(array &$f):void{$f['indexes']=[['INDEX_NAME'=>'uq_sif_version_single_active']];},'unique index already exists',true);
foreach([FIRST_VERSION=>['chk_sif_version_status_uc010','chk_sif_version_activation_status_uc010'],FIRST_SINGLETON=>['chk_sif_version_state_singleton_uc010']]as$file=>$names){
 foreach($names as$name)firstGuardCase('schema-wide collision '.$name,$file,static function(array &$f)use($name):void{$f['checks'][]=['TABLE_NAME'=>'hidden_other_table','CONSTRAINT_NAME'=>$name];},'constraint name is already occupied',true);
 foreach(['target','unknown','alien-table-name-collision']as$kind)firstGuardCase($file.' existing '.$kind.' trigger',$file,static function(array &$f)use($kind,$file):void{
    $table=$file===FIRST_VERSION?'sif_version_activation':'sif_version_state';
    $name=$file===FIRST_VERSION?'trg_sif_version_activation_no_update':'trg_sif_version_state_no_delete';
    $f['triggers']=[['TRIGGER_NAME'=>$kind==='unknown'?'unknown_guard':$name,'EVENT_OBJECT_TABLE'=>$kind==='alien-table-name-collision'?'alien_table':$table]];
 },'table has triggers',true);
 foreach(['none','role-only','table-only','global-partial-revokes','invalid-row','unknown-revokes','bad-account']as$kind){
  firstGuardCase($file.' visibility '.$kind,$file,static function(array &$f)use($kind):void{
   if(in_array($kind,['none','role-only'],true))$f['grants']=[];
   if($kind==='table-only')$f['grants']=[['GRANT_SCOPE'=>'TABLE','TABLE_NAME'=>'sif_version_state']];
   if($kind==='global-partial-revokes')$f['partial_revokes']=1;
   if($kind==='invalid-row')$f['grants'][]=['GRANT_SCOPE'=>'FAKE','TABLE_NAME'=>null];
   if($kind==='unknown-revokes')$f['partial_revokes']=false;
   if($kind==='bad-account')$f['account']="unqualified'user@localhost";
  },'trigger visibility',true);
 }
 firstGuardCase($file.' direct schema grant with partial revokes',$file,static function(array &$f):void{$f['grants']=[['GRANT_SCOPE'=>'SCHEMA','TABLE_NAME'=>null]];$f['partial_revokes']=1;});
 firstGuardCase($file.' invalid version status',$file,static function(array &$f):void{$f['invalid_statuses']=1;},'Version historic statuses');
 firstGuardCase($file.' duplicate ACTIVE',$file,static function(array &$f):void{$f['active']=[['UUID_VERSION'=>FIRST_UUID],['UUID_VERSION'=>FIRST_UUID]];},'Multiple ACTIVE');
 firstGuardCase($file.' invalid journal status',$file,static function(array &$f):void{$f['invalid_activation_statuses']=1;},'Activation historic statuses');
}
foreach(['empty','duplicate','wrong-id','negative-lock','bad-lock','pointer-no-active','adoption','different-pointer','invalid-active','journal-behind','nonzero-lock-without-active','bad-primary']as$kind){
 firstGuardCase('singleton '.$kind,FIRST_SINGLETON,static function(array &$f)use($kind):void{
  if($kind==='empty')$f['state']=[];
  if($kind==='duplicate')$f['state'][]=$f['state'][0];
  if($kind==='wrong-id')$f['state'][0]['ID']=2;
  if($kind==='negative-lock')$f['state'][0]['LOCK_VERSION']=-1;
  if($kind==='bad-lock')$f['state'][0]['LOCK_VERSION']=false;
  if($kind==='pointer-no-active')$f['state'][0]['ACTIVE_UUID_VERSION']=FIRST_UUID;
  if(in_array($kind,['adoption','different-pointer','invalid-active','journal-behind'],true))$f['active']=[['UUID_VERSION'=>FIRST_UUID]];
  if($kind==='different-pointer')$f['state'][0]['ACTIVE_UUID_VERSION']='11111111-2222-4333-8444-555555555555';
  if($kind==='invalid-active')$f['active'][0]['UUID_VERSION']='not-a-uuid';
  if($kind==='journal-behind'){$f['state'][0]['ACTIVE_UUID_VERSION']=FIRST_UUID;$f['journal_rows']=1;}
  if($kind==='nonzero-lock-without-active')$f['state'][0]['LOCK_VERSION']=1;
  if($kind==='bad-primary')$f['primary'][0]['SUB_PART']=1;
 },match($kind){'adoption'=>'adoption requires','different-pointer'=>'pointer and ACTIVE','invalid-active'=>'identity is not qualified','bad-primary'=>'primary key','bad-lock'=>'integer result',default=>'Version singleton'});
}
firstGuardCase('coherent existing pointer does not authorize adoption',FIRST_SINGLETON,static function(array &$f):void{$f['active']=[['UUID_VERSION'=>FIRST_UUID]];$f['state'][0]['ACTIVE_UUID_VERSION']=FIRST_UUID;$f['state'][0]['LOCK_VERSION']=1;$f['journal_rows']=1;});
foreach([['fail_prepare','information_schema.TABLES'],['fail_execute','information_schema.COLUMNS']]as[$key,$needle])firstGuardCase('PDO '.$key,FIRST_USOC,static function(array &$f)use($key,$needle):void{$f[$key]=$needle;},'query failed',true);
foreach(['fail_query','fail_prepare','fail_execute']as$key)firstGuardCase('visibility PDO '.$key,FIRST_VERSION,static function(array &$f)use($key):void{$f[$key]=$key==='fail_query'?'SELECT CURRENT_USER()':'information_schema.USER_PRIVILEGES';},'trigger visibility',true);
foreach([false,'',null,-1,'01','1.0','-0',PHP_INT_MAX.'0']as$n){
 if($n===null)continue;
 firstGuardCase('invalid native COUNT '.get_debug_type($n).' '.(string)$n,FIRST_USOC,static function(array &$f)use($n):void{$f['count_override']=$n;},is_int($n)?'count is negative':'integer');
}
firstCheck('readiness propagates known initial missing CHECK to BLOCKED and checks only first pending',static function():void{
 $f=firstFixture();$f['checks']=[];$db=new FirstBlockPdo($f);
 $root=dirname(__DIR__).'/database/migrations/';
 $out=(new Uc010MigrationReadinessInspector())->inspect($db,[$root.FIRST_VERSION,$root.FIRST_USOC,$root.FIRST_SINGLETON],$f['schema'],FIRST_UUID);
 if($out['status']!=='BLOCKED'||$out['next_pending']!==FIRST_USOC||$out['pending_count']!==3||$out['sql_writes_performed']!==false||$db->writes!==0)throw new LogicException('Wrong readiness scope/state');
 foreach($db->queries as$sql)if(str_contains($sql,'FROM sif_version'))throw new LogicException('Later pending was queried');
});
firstCheck('readiness clean first pending remains manual review without application',static function():void{
 $f=firstFixture();$db=new FirstBlockPdo($f);$path=dirname(__DIR__).'/database/migrations/'.FIRST_USOC;
 $out=(new Uc010MigrationReadinessInspector())->inspect($db,[$path],$f['schema'],FIRST_UUID);
 if($out['status']!=='READY_FOR_MANUAL_REVIEW'||$out['production_authorized']!==false||$out['sql_writes_performed']!==false||$db->writes!==0)throw new LogicException('Wrong manual review state');
});
firstCheck('shared visibility still accepts per-table grants when schema-wide proof is not requested',static function():void{
 $f=firstFixture();$f['grants']=[['GRANT_SCOPE'=>'TABLE','TABLE_NAME'=>'sif_version_state']];$db=new FirstBlockPdo($f);
 (new DirectTriggerMetadataVisibility())->assertForTables($db,['sif_version_state']);if($db->writes!==0)throw new LogicException('Visibility wrote');
});
foreach($failures as$error)fwrite(STDERR,'FAIL '.$error."\n");
echo json_encode(['passed'=>$passed,'failed'=>count($failures),'database_connections'=>0,'sql_writes'=>0],JSON_THROW_ON_ERROR),"\n";
exit($failures===[]?0:1);
