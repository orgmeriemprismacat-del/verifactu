<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\Uc010GovernancePrefixRecoveryGuard as Guard;

const GOV9='2026_10_08_000001_harden_uc010_declaration_immutability.sql';
const GOV11='2026_10_08_000002_harden_uc010_single_activation.sql';
const GOV12='2026_10_08_000003_normalize_uc010_declaration_status.sql';
const GOV13='2026_10_08_000004_harden_uc010_state_pointer.sql';
const GOV14='2026_10_08_000005_harden_uc010_version_state_machine.sql';
$source=dirname(__DIR__).'/database/migrations/';
$baseline=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$selection=array_column(array_slice($baseline['files'],0,14),'migration_file');

function govPureColumn(string$name,string$type,string$nullable,mixed$default=null,string$extra=''):array
{
    $text=str_starts_with($type,'char')||str_starts_with($type,'varchar');
    return['COLUMN_NAME'=>$name,'COLUMN_TYPE'=>$type,'IS_NULLABLE'=>$nullable,'COLUMN_DEFAULT'=>$default,
        'EXTRA'=>$extra,'CHARACTER_SET_NAME'=>$text?'utf8mb4':null,'COLLATION_NAME'=>$text?'utf8mb4_unicode_ci':null,
        'GENERATION_EXPRESSION'=>'','COLUMN_COMMENT'=>''];
}
function govPureTrigger(string$file,string$name,string$table,string$event,int$start,int$end,array$context):array
{
    global$source;$lines=explode("\n",file_get_contents($source.$file));
    $sql=trim(implode("\n",array_slice($lines,$start-1,$end-$start+1)));$body=explode("FOR EACH ROW\n",$sql,2)[1];
    return['TRIGGER_NAME'=>$name,'EVENT_OBJECT_TABLE'=>$table,'ACTION_TIMING'=>'BEFORE','EVENT_MANIPULATION'=>$event,
        'ACTION_STATEMENT'=>rtrim($body,';'),'ACTION_ORDER'=>1,'ACTION_ORIENTATION'=>'ROW',
        'SQL_MODE'=>$context['SQL_MODE'],'DEFINER'=>$context['DEFINER'],'CHARACTER_SET_CLIENT'=>$context['CHARACTER_SET_CLIENT'],
        'COLLATION_CONNECTION'=>$context['COLLATION_CONNECTION'],'DATABASE_COLLATION'=>$context['DATABASE_COLLATION']];
}
function govPureFixture(bool$complete=false,string$tableDefault='utf8mb4_unicode_ci'):array
{
    $defs=[
        'sif_version'=>[
            'UUID_VERSION'=>['char(36)','NO'], 'STATUS'=>['varchar(30)','NO','DRAFT'],
            'VERSION_CODE'=>['varchar(80)','NO'], 'GIT_REVISION'=>['char(40)','NO'],
            'ARTIFACT_HASH'=>['char(64)','NO'],'CONFIG_HASH'=>['char(64)','NO'],
            'DATABASE_VERSION'=>['varchar(80)','NO'],'CREATED_BY'=>['varchar(120)','NO'],
            'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
            'ACTIVATED_AT'=>['datetime(6)','YES'],'IDEMPOTENCY_KEY'=>['varchar(140)','YES'],
            'IDEMPOTENCY_PAYLOAD_HASH'=>['char(64)','YES']],
        'sif_version_activation'=>['UUID_VERSION'=>['char(36)','NO'],'STATUS'=>['varchar(30)','NO','ACTIVATED']],
        'sif_version_state'=>['ID'=>['tinyint','NO'],'ACTIVE_UUID_VERSION'=>['char(36)','YES'],'LOCK_VERSION'=>['bigint','NO','0']],
        'sif_declaration'=>['STATUS'=>['varchar(30)','NO',$complete?'APPROVED':'ACTIVE']],
        'usoc_lifecycle_execution'=>['OPERATION'=>['varchar(30)','NO']],
    ];$columns=[];$tables=[];
    foreach($defs as$table=>$fields){$tables[$table]=['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB',
        'TABLE_COLLATION'=>$table==='sif_declaration'?$tableDefault:'utf8mb4_unicode_ci'];
        foreach($fields as$name=>$definition)$columns[$table][$name]=govPureColumn($name,...$definition);}
    if($complete)$columns['sif_declaration']['STATUS']['COLLATION_NAME']=$tableDefault;
    $context=['DEFINER'=>'guard@localhost','SQL_MODE'=>'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION',
        'CHARACTER_SET_CLIENT'=>'utf8mb4','COLLATION_CONNECTION'=>'utf8mb4_0900_ai_ci','DATABASE_COLLATION'=>'utf8mb4_unicode_ci'];
    $f=['tables'=>$tables,'columns'=>$columns,'counts'=>['sif_version'=>0,'sif_version_activation'=>0,
        'sif_declaration'=>0,'usoc_lifecycle_execution'=>0,'active_declarations'=>0,'duplicate_versions'=>0],
        'state'=>[['ID'=>1,'ACTIVE_UUID_VERSION'=>null,'LOCK_VERSION'=>0]],'context'=>[$context],
        'triggers'=>[],'check'=>[],'index'=>[],'primary'=>[['INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,
            'COLUMN_NAME'=>'ID','SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES',
            'EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null]],
        'grants'=>[['GRANT_SCOPE'=>'GLOBAL','TABLE_NAME'=>null]],'partial_revokes'=>0,
        'fail_prepare'=>null,'fail_execute'=>null,'count_override'=>null];
    if(!$complete)return$f;
    $f['index']=[['INDEX_NAME'=>'uq_sif_version_activation_once','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,
        'COLUMN_NAME'=>'UUID_VERSION','SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES',
        'EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null]];
    $f['check']=[['TABLE_NAME'=>'sif_declaration','CONSTRAINT_NAME'=>'chk_sif_declaration_status_uc010',
        'CONSTRAINT_TYPE'=>'CHECK','ENFORCED'=>'YES','CHECK_CLAUSE'=>"(`STATUS` = _utf8mb4'APPROVED')"]];
    foreach([
        [GOV9,'trg_sif_declaration_no_update','sif_declaration','UPDATE',11,15],
        [GOV9,'trg_sif_declaration_no_delete','sif_declaration','DELETE',18,22],
        [GOV13,'trg_sif_version_state_validate_pointer','sif_version_state','UPDATE',8,36],
        [GOV14,'trg_sif_version_validate_insert','sif_version','INSERT',10,18],
        [GOV14,'trg_sif_version_validate_update','sif_version','UPDATE',21,61],
        [GOV14,'trg_sif_version_no_delete','sif_version','DELETE',64,68],
    ]as[$file,$name,$table,$event,$start,$end])$f['triggers'][]=govPureTrigger($file,$name,$table,$event,$start,$end,$context);
    return$f;
}

final class GovPureStatement extends PDOStatement
{
    private array$rows=[];private mixed$scalar=null;
    public function __construct(private GovPurePdo$db,private string$sql){}
    public function execute(?array$params=null):bool
    {if($this->db->fails('fail_execute',$this->sql))return false;[$this->rows,$this->scalar]=$this->db->read($this->sql,$params??[]);return true;}
    public function fetchAll(int$mode=PDO::FETCH_DEFAULT,mixed...$args):array{return$this->rows;}
    public function fetchColumn(int$column=0):mixed{return$this->scalar;}
    // A successful simulated SELECT must expose the qualified SQLSTATE.
    public function errorCode():?string{return '00000';}
}
final class GovPurePdo extends PDO
{
    public int$writes=0;public int$reads=0;
    public function __construct(public array$fixture){}
    public function fails(string$key,string$sql):bool{return is_string($this->fixture[$key])&&str_contains($sql,$this->fixture[$key]);}
    public function prepare(string$query,array$options=[]):PDOStatement|false
    {return$this->fails('fail_prepare',$query)?false:new GovPureStatement($this,$query);}
    public function query(string$query,?int$fetchMode=null,mixed...$args):PDOStatement|false
    {$q=new GovPureStatement($this,$query);return$q->execute()?$q:false;}
    public function exec(string$statement):int|false{++$this->writes;throw new LogicException('Guard cannot write');}
    public function read(string$sql,array$params):array
    {
        if(preg_match('/^SELECT\b/',ltrim($sql))!==1){++$this->writes;throw new LogicException('Guard must only SELECT');}++$this->reads;$f=$this->fixture;
        if($sql==='SELECT CURRENT_USER()')return[[],'guard@localhost'];
        if($sql==='SELECT DATABASE() AS TRANSITION_LAB_SCHEMA')return[[['TRANSITION_LAB_SCHEMA'=>$f['schema']??'migration_lab_pure_governance']],null];
        if($sql==='SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')return[$f['ledger'],null];
        if($sql==='SELECT @@partial_revokes')return[[],$f['partial_revokes']];
        if(str_contains($sql,'information_schema.USER_PRIVILEGES'))return[$f['grants'],null];
        if(str_contains($sql,' AS DEFINER,'))return[$f['context'],null];
        if(str_contains($sql,'information_schema.TABLES'))return[isset($f['tables'][$params[0]])?[$f['tables'][$params[0]]]:[],null];
        if(str_contains($sql,'information_schema.COLUMNS'))return[array_values($f['columns'][$params[0]]??[]),null];
        if(str_contains($sql,'information_schema.STATISTICS'))return[str_contains($sql,"INDEX_NAME='PRIMARY'")?$f['primary']:$f['index'],null];
        if(str_contains($sql,'information_schema.TABLE_CONSTRAINTS'))return[$f['check'],null];
        if(str_contains($sql,'information_schema.TRIGGERS'))return[array_values(array_filter($f['triggers'],static fn(array$r):bool=>
            in_array($r['EVENT_OBJECT_TABLE'],$params,true)||in_array($r['TRIGGER_NAME'],$params,true))),null];
        if($sql==='SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state')return[$f['state'],null];
        if(str_starts_with($sql,'SELECT COUNT(*)')){
            $count=match(true){str_contains($sql,'AS duplicate_versions')=>$f['counts']['duplicate_versions'],
                str_contains($sql,'AS state_row')=>$f['counts']['legacy_lock_candidates']??0,
                str_contains($sql,"WHERE STATUS='ACTIVE'")=>$f['counts']['active_declarations'],
                default=>$f['counts'][substr($sql,strlen('SELECT COUNT(*) FROM '))]};
            return[[['COUNT(*)'=>$f['count_override']??$count]],null];}
        throw new LogicException('Unexpected scripted query');
    }
}

$passed=0;$failed=[];
function govPureCase(string$label,string$file,bool$complete=false,?callable$change=null,?string$review=null,bool$after=false):void
{
    global$passed,$failed,$source,$selection;
    try{$f=govPureFixture($complete);if($change!==null)$change($f);$before=json_encode($f,JSON_THROW_ON_ERROR);$db=new GovPurePdo($f);$caught=null;$sql=null;
        try{if($after)(new Guard())->assertAfter($db,$source.$file,$selection);else$sql=(new Guard())->executionSql($db,$source.$file,$selection);}
        catch(RuntimeException$error){$caught=$error->getMessage();}
        if($review===null&&$caught!==null)throw new LogicException($caught);
        if($review!==null&&($caught===null||!str_contains($caught,$review)))throw new LogicException('Expected '.$review.'; got '.($caught??'success'));
        if($sql!==null){if(preg_match('/\b(?:DROP|TRUNCATE|INSERT INTO|REPLACE|GRANT|REVOKE)\b/',$sql)===1
            ||preg_match('/(?:^|;)\s*(?:UPDATE|DELETE)\b/',$sql)===1)throw new LogicException('Prohibited generated effect');
            if($complete&&$sql!=='DO 0')throw new LogicException('Complete contract must no-op');
            if(!$complete&&$sql==='DO 0')throw new LogicException('Absent contract must emit work');}
        if($db->writes!==0||json_encode($db->fixture,JSON_THROW_ON_ERROR)!==$before)throw new LogicException('Guard mutated fixture');
        ++$passed;echo'PASS '.$label."\n";
    }catch(Throwable$error){$failed[]=$label.': '.$error->getMessage();}
}

foreach([GOV9,GOV11,GOV12,GOV13,GOV14]as$file){
    govPureCase('missing contracts '.$file,$file);
    govPureCase('exact contracts no-op '.$file,$file,true);
    govPureCase('exact postflight '.$file,$file,true,null,null,true);
    govPureCase('incomplete postflight blocks '.$file,$file,false,null,'complete physical contract',true);
    foreach(['sif_version','sif_version_activation','sif_declaration','usoc_lifecycle_execution']as$table)
        govPureCase('nonempty '.$table.' blocks '.$file,$file,true,static function(array&$f)use($table):void{$f['counts'][$table]=1;},'requires empty governance');
}
foreach(['body','event','timing','table','order','orientation','definer','sqlmode','client','connection','database','unknown']as$kind){
    govPureCase('trigger '.$kind.' differs',GOV14,true,static function(array&$f)use($kind):void{
        $index=3;$key=match($kind){'body'=>'ACTION_STATEMENT','event'=>'EVENT_MANIPULATION','timing'=>'ACTION_TIMING',
            'table'=>'EVENT_OBJECT_TABLE','order'=>'ACTION_ORDER','orientation'=>'ACTION_ORIENTATION','definer'=>'DEFINER',
            'sqlmode'=>'SQL_MODE','client'=>'CHARACTER_SET_CLIENT','connection'=>'COLLATION_CONNECTION',
            'database'=>'DATABASE_COLLATION','unknown'=>'TRIGGER_NAME'};
        $f['triggers'][$index][$key]=$kind==='order'?2:'different';
    },in_array($kind,['definer','sqlmode','client','connection','database'],true)?'creation context':($kind==='unknown'?'unknown trigger':'trigger name/table/event/body/order'));
}
foreach(['type','nullable','default','extra','charset','collation','generated','comment','missing']as$kind){
    govPureCase('referenced version column '.$kind,GOV14,true,static function(array&$f)use($kind):void{
        if($kind==='missing'){unset($f['columns']['sif_version']['ARTIFACT_HASH']);return;}
        $key=match($kind){'type'=>'COLUMN_TYPE','nullable'=>'IS_NULLABLE','default'=>'COLUMN_DEFAULT','extra'=>'EXTRA',
            'charset'=>'CHARACTER_SET_NAME','collation'=>'COLLATION_NAME','generated'=>'GENERATION_EXPRESSION','comment'=>'COLUMN_COMMENT'};
        $f['columns']['sif_version']['ARTIFACT_HASH'][$key]='different';
    },$kind==='missing'?'referenced version column absent':'referenced column definition');
}
foreach(['prefix','invisible','nonunique','composite','functional','comment']as$kind)
    govPureCase('activation index '.$kind,GOV11,true,static function(array&$f)use($kind):void{
        if($kind==='composite'){$f['index'][]=$f['index'][0];$f['index'][1]['SEQ_IN_INDEX']=2;return;}
        $key=match($kind){'prefix'=>'SUB_PART','invisible'=>'IS_VISIBLE','nonunique'=>'NON_UNIQUE','functional'=>'EXPRESSION','comment'=>'INDEX_COMMENT'};
        $f['index'][0][$key]=$kind==='prefix'?4:($kind==='nonunique'?1:'different');
    },'activation unique index');
foreach(['wrongtable','wrongliteral','unenforced','collision']as$kind)
    govPureCase('declaration CHECK '.$kind,GOV12,true,static function(array&$f)use($kind):void{
        if($kind==='wrongtable')$f['check'][0]['TABLE_NAME']='other_table';
        if($kind==='wrongliteral')$f['check'][0]['CHECK_CLAUSE']="(`STATUS` = _utf8mb4'approved')";
        if($kind==='unenforced')$f['check'][0]['ENFORCED']='NO';
        if($kind==='collision')$f['check'][0]['CONSTRAINT_TYPE']='UNIQUE';
    },'declaration CHECK');
foreach([GOV9,GOV11,GOV12,GOV13,GOV14]as$file)foreach(['contradictory','permissive']as$kind)
    govPureCase('unknown declaration CHECK '.$kind.' blocks '.$file,$file,true,static function(array&$f)use($kind):void{
        $f['check'][]=['TABLE_NAME'=>'sif_declaration','CONSTRAINT_NAME'=>'unreviewed_declaration_rule',
            'CONSTRAINT_TYPE'=>'CHECK','ENFORCED'=>'YES','CHECK_CLAUSE'=>$kind==='contradictory'
                ?"(`STATUS` = _utf8mb4'ACTIVE')":"(char_length(`STATUS`) > 0)"];
    },'declaration CHECK');
foreach(['state-missing','state-extra','state-pointer','state-lock','state-primary','hidden-triggers','unknown-table-default','bad-count']as$kind)
    govPureCase('governance '.$kind,GOV13,true,static function(array&$f)use($kind):void{
        if($kind==='state-missing')$f['state']=[];
        if($kind==='state-extra')$f['state'][]=$f['state'][0];
        if($kind==='state-pointer')$f['state'][0]['ACTIVE_UUID_VERSION']='unapproved';
        if($kind==='state-lock')$f['state'][0]['LOCK_VERSION']=1;
        if($kind==='state-primary')$f['primary'][0]['SUB_PART']=2;
        if($kind==='hidden-triggers')$f['grants']=[];
        if($kind==='unknown-table-default')$f['tables']['sif_declaration']['TABLE_COLLATION']='utf8mb4_bin';
        if($kind==='bad-count')$f['count_override']=false;
    },match($kind){'state-primary'=>'singleton primary key','hidden-triggers'=>'direct schema-wide grant',
        'unknown-table-default'=>'table engine','bad-count'=>'count value',default=>'untouched initial singleton'});
govPureCase('partial MODIFY approved/table0900 accepts CHECK and triggers',GOV12,false,static function(array&$f):void{
    $f['tables']['sif_declaration']['TABLE_COLLATION']='utf8mb4_0900_ai_ci';
    $f['columns']['sif_declaration']['STATUS']['COLUMN_DEFAULT']='APPROVED';
    $f['columns']['sif_declaration']['STATUS']['COLLATION_NAME']='utf8mb4_0900_ai_ci';
});
govPureCase('partial MODIFY wrong final collation stays review',GOV12,true,static function(array&$f):void{
    $f['tables']['sif_declaration']['TABLE_COLLATION']='utf8mb4_0900_ai_ci';
},'referenced column definition');
govPureCase('canonical UPDATE zero-effect revalidated',GOV12,false,static function(array&$f):void{$f['counts']['active_declarations']=1;},'UPDATE is not proven zero-effect');

foreach(['default-none','gapped','unselected','exact','changed-body']as$kind){
    try{$f=govPureFixture(true);$db=new GovPurePdo($f);$names=$selection;$row=$f['triggers'][2];
        if($kind==='default-none')$names=[];
        if($kind==='gapped')array_shift($names);
        if($kind==='unselected')$names=array_slice($names,0,12);
        if($kind==='changed-body')$row['ACTION_STATEMENT'].="\n";
        $caught=null;$ok=false;try{$ok=(new Guard())->assertSelectedExtraTrigger($db,$row,$names);}catch(RuntimeException$error){$caught=$error->getMessage();}
        if($kind==='exact'&&(!$ok||$caught!==null))throw new LogicException('Exact selected source was not qualified');
        if(in_array($kind,['default-none','unselected'],true)&&($ok||$caught!==null))throw new LogicException('Unselected extra should not be accepted');
        if(in_array($kind,['gapped','changed-body'],true)&&$caught===null)throw new LogicException('Forged context/body should reject');
        if($db->writes!==0)throw new LogicException('Extra proof wrote');++$passed;echo'PASS selected extra '.$kind."\n";
    }catch(Throwable$error){$failed[]='selected extra '.$kind.': '.$error->getMessage();}
}
try{(new Guard())->executionSql(new GovPurePdo(govPureFixture()),__FILE__);$failed[]='unsupported source accepted';}
catch(RuntimeException$error){++$passed;echo"PASS unsupported source rejected before queries\n";}
foreach(['changed-bytes','symlink']as$kind){
    $directory=sys_get_temp_dir().'/prisma-gov-pure-'.bin2hex(random_bytes(6));
    $temporary=$directory.'/'.GOV14;
    try{if(!mkdir($directory,0700))throw new RuntimeException('Cannot create private test directory');
        if($kind==='symlink')symlink($source.GOV14,$temporary);
        else file_put_contents($temporary,file_get_contents($source.GOV14)."\n-- altered immutable source\n");
        $db=new GovPurePdo(govPureFixture());$caught=null;
        try{(new Guard())->executionSql($db,$temporary,$selection);}catch(RuntimeException$error){$caught=$error->getMessage();}
        if($caught===null||$db->reads!==0||$db->writes!==0)throw new LogicException('Invalid source must reject before metadata');
        ++$passed;echo'PASS immutable source '.$kind."\n";
    }catch(Throwable$error){$failed[]='immutable source '.$kind.': '.$error->getMessage();}
    finally{if(is_file($temporary)||is_link($temporary))unlink($temporary);if(is_dir($directory))rmdir($directory);}
}

// Scripted PDO fixtures are in-memory expectations, never fabricated DB records.
$selection20=array_column(array_slice($baseline['files'],0,20),'migration_file');
function govTransitionDefinitions():array
{
    return [
        15=>[
            ['trg_sif_version_validate_insert','sif_version','INSERT',8,29],
            ['trg_sif_declaration_validate_insert','sif_declaration','INSERT',32,60],
            ['trg_sif_version_activation_validate_insert','sif_version_activation','INSERT',63,136]],
        16=>[
            ['trg_sif_version_validate_insert','sif_version','INSERT',12,35],
            ['trg_sif_version_validate_update','sif_version','UPDATE',38,80],
            ['trg_sif_declaration_validate_insert','sif_declaration','INSERT',83,120],
            ['trg_sif_version_activation_validate_insert','sif_version_activation','INSERT',123,205]],
        18=>[['trg_sif_version_state_validate_pointer','sif_version_state','UPDATE',5,43]],
        19=>[['trg_sif_version_activation_validate_chain','sif_version_activation','INSERT',7,44]],
        21=>[
            ['trg_sif_audit_event_uc010_no_update','sif_audit_event','UPDATE',5,15],
            ['trg_sif_audit_event_uc010_no_delete','sif_audit_event','DELETE',18,26],
            ['trg_operational_event_uc010_no_update','operational_event','UPDATE',29,39],
            ['trg_operational_event_uc010_no_delete','operational_event','DELETE',42,50]],
    ];
}
function govTransitionPut(array&$f,int$step,int$position):void
{
    global$baseline;$def=govTransitionDefinitions()[$step][$position];
    $row=govPureTrigger($baseline['files'][$step-1]['migration_file'],...array_merge($def,[$f['context'][0]]));
    if($step===19)$row['ACTION_ORDER']=2;
    foreach($f['triggers']as$i=>$old)if($old['TRIGGER_NAME']===$row['TRIGGER_NAME']){unset($f['triggers'][$i]);break;}
    $f['triggers']=array_values($f['triggers']);$f['triggers'][]=$row;
}
function govTransitionFixture(int$registered,int$partial=0,int$contextSize=20):array
{
    global$selection20,$baseline,$source;
    $f=govPureFixture(true);$context=$f['context'][0];
    $selected=array_column(array_slice($baseline['files'],0,$contextSize),'migration_file');
    foreach([
        ['2026_10_04_000001_harden_uc010_version_governance.sql','trg_sif_version_activation_no_update','sif_version_activation','UPDATE',23,27],
        ['2026_10_04_000001_harden_uc010_version_governance.sql','trg_sif_version_activation_no_delete','sif_version_activation','DELETE',30,34],
        ['2026_10_04_000002_harden_uc010_singleton_state.sql','trg_sif_version_state_no_delete','sif_version_state','DELETE',25,29],
    ]as$args)$f['triggers'][]=govPureTrigger(...array_merge($args,[$context]));
    $extra=[
        'sif_version'=>['ID'=>['bigint','NO',null,'auto_increment']],
        'sif_declaration'=>[
            'UUID_DECLARATION'=>['char(36)','NO'],'UUID_VERSION'=>['char(36)','NO'],
            'DECLARATION_VERSION'=>['varchar(40)','NO'],'DOCUMENT_HASH'=>['char(64)','NO'],
            'STORAGE_KEY'=>['varchar(255)','NO'],'APPROVED_BY'=>['varchar(120)','NO'],
            'APPROVED_AT'=>['datetime(6)','NO'],'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
            'IDEMPOTENCY_KEY'=>['varchar(140)','YES'],'IDEMPOTENCY_PAYLOAD_HASH'=>['char(64)','YES']],
        'sif_version_activation'=>[
            'PREVIOUS_UUID_VERSION'=>['char(36)','YES'],'UUID_DECLARATION'=>['char(36)','NO'],
            'UUID_BACKUP_EVIDENCE'=>['char(36)','YES'],'ENVIRONMENT'=>['varchar(30)','NO'],
            'RUNTIME_GIT_REVISION'=>['char(40)','NO'],'RUNTIME_ARTIFACT_HASH'=>['char(64)','NO'],
            'RUNTIME_CONFIG_HASH'=>['char(64)','NO'],'RUNTIME_DATABASE_VERSION'=>['varchar(80)','NO'],
            'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED']],
        'backup_restore_evidence'=>['UUID_EVIDENCE'=>['char(36)','NO'],'ENVIRONMENT'=>['varchar(20)','NO']],
    ];
    $f['tables']['backup_restore_evidence']=['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci'];
    foreach($extra as$table=>$fields)foreach($fields as$name=>$spec)$f['columns'][$table][$name]=govPureColumn($name,...$spec);
    $f['schema']='migration_lab_pure_governance';$f['ledger']=[];$pending=array_column($baseline['files'],'migration_file');
    // The additive147th source is pending89, never a59th snapshot baseline row.
    if(is_file($source.'2026_10_30_000001_widen_uc090_reviewer_action_code.sql'))$pending[]='2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
    if(is_file($source.'2026_10_30_000002_reconcile_registered_baseline_checks.sql'))$pending[]='2026_10_30_000002_reconcile_registered_baseline_checks.sql';
    foreach(glob($source.'*.sql')as$file) {
        if(basename($file)==='2026_11_04_000001_add_historical_invoice_coexistence_hold.sql') {
            if(hash_file('sha256',$file)!=='ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c')
                throw new LogicException('Recognized separate C43 successor source changed');
            continue;
        }
        if(!in_array(basename($file),$pending,true))$f['ledger'][]=['MIGRATION_FILE'=>basename($file),'SHA256'=>hash_file('sha256',$file)];
    }
    if(count($f['ledger'])!==58)throw new LogicException('Synthetic original baseline must contain exactly58 records');
    foreach(array_slice($selected,0,$registered)as$name)$f['ledger'][]=['MIGRATION_FILE'=>$name,'SHA256'=>hash_file('sha256',$source.$name)];
    foreach(govTransitionDefinitions()as$step=>$defs)if($step<=$registered)foreach(array_keys($defs)as$i)govTransitionPut($f,$step,$i);
    if($partial>0)for($i=0;$i<$partial;$i++)govTransitionPut($f,$registered+1,$i);
    if($contextSize>=21){
        foreach(['sif_audit_event'=>['ACTION'=>'varchar(80)','RESOURCE_TYPE'=>'varchar(50)'],
            'operational_event'=>['OPERATION_TYPE'=>'varchar(80)','SOURCE_TYPE'=>'varchar(50)']]as$table=>$fields){
            $f['tables'][$table]=['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci'];
            foreach($fields as$name=>$type)$f['columns'][$table][$name]=govPureColumn($name,$type,'NO');
            $f['counts'][$table]=7; // permitted existing trace history, never queried
        }
    }
    return$f;
}
function govTransitionCase(string$label,int$registered,int$step,int$partial,int$chunks,?callable$change=null,?string$review=null,bool$after=false,bool$preview=false,int$contextSize=20):void
{
    global$passed,$failed,$baseline,$source;
    $selected=array_column(array_slice($baseline['files'],0,$contextSize),'migration_file');
    try{$f=govTransitionFixture($registered,$partial,$contextSize);if($change!==null)$change($f);
        $before=json_encode($f,JSON_THROW_ON_ERROR);$db=new GovPurePdo($f);$caught=null;$actions=null;
        try{if($after)(new Guard())->assertAfter($db,$source.$selected[$step-1],$selected);
            elseif($preview)$actions=[(new Guard())->executionSql($db,$source.$selected[$step-1],$selected)];
            else$actions=(new Guard())->executionStatements($db,$source.$selected[$step-1],$selected);}
        catch(RuntimeException$error){$caught=$error->getMessage();}
        if($review===null&&$caught!==null)throw new LogicException($caught);
        if($review!==null&&($caught===null||!str_contains($caught,$review)))throw new LogicException('Expected '.$review.' got '.($caught??'success'));
        if($actions!==null){if(count($actions)!==$chunks)throw new LogicException('Wrong remaining closed chunk count');
            foreach($actions as$sql){if(preg_match('/(?:^|;)\s*(?:UPDATE|INSERT|DELETE|TRUNCATE|GRANT|REVOKE|DROP TABLE|ALTER)\b/',$sql)===1)throw new LogicException('Unexpected transitioneffect');
                if(str_starts_with($sql,'DROP')){if(!in_array($step,[15,16,18],true))throw new LogicException('Unauthorized step DROP');
                    if(preg_match('/^DROP TRIGGER IF EXISTS (trg_sif_(?:version_validate_insert|version_validate_update|declaration_validate_insert|version_activation_validate_insert|version_state_validate_pointer));\nCREATE TRIGGER \1\n/D',$sql)!==1)throw new LogicException('Not an exact named DROP/CREATE pair');}
            }
            if(in_array($step,[19,20],true)&&str_contains(implode("\n",$actions),'DROP'))throw new LogicException('No DROP19/20');
        }
        if($db->writes!==0||json_encode($db->fixture,JSON_THROW_ON_ERROR)!==$before)throw new LogicException('Transition planner mutated fixture');
        ++$passed;echo'PASS transition '.$label."\n";
    }catch(Throwable$error){$failed[]='transition '.$label.': '.$error->getMessage();}
}
govTransitionCase('future15 forecast does not require producers prematurely',0,15,0,1,null,null,false,true);
govTransitionCase('future15 execution is not a forecast',0,15,0,0,null,'future transition is preview only');
foreach([15=>3,16=>4,18=>1,19=>1]as$step=>$count)for($partial=0;$partial<=$count;$partial++)
    govTransitionCase('step'.$step.' vector'.$partial,$step-1,$step,$partial,$count-$partial);
govTransitionCase('20 exact18 producer and zero-effect UPDATE',19,20,0,0);
govTransitionCase('20 completedpostflight',19,20,0,0,null,null,true);
foreach([9,11,12,13,14,15,16,18,19,20]as$step)govTransitionCase('registered'.$step.' contextualreplay',20,$step,0,0);
for($mask=0;$mask<16;$mask++){
    if(in_array($mask,[0,1,3,7,15],true))continue;
    govTransitionCase('16 nonprefixvector'.$mask,15,16,0,0,static function(array&$f)use($mask):void{
        for($i=0;$i<4;$i++)if($mask&(1<<$i))govTransitionPut($f,16,$i);
    },'physical vector differs');
}
foreach([15=>0,16=>0,18=>0]as$step=>$position)govTransitionCase('DROP gap'.$step.' remainsreview',$step-1,$step,0,0,static function(array&$f)use($step,$position):void{
    $name=govTransitionDefinitions()[$step][$position][0];$f['triggers']=array_values(array_filter($f['triggers'],static fn(array$row):bool=>$row['TRIGGER_NAME']!==$name));
},'absent registered predecessor');
foreach(['body','order','definer','event','unknown']as$kind)govTransitionCase('metadata '.$kind,16,18,0,0,static function(array&$f)use($kind):void{
    $key=match($kind){'body'=>'ACTION_STATEMENT','order'=>'ACTION_ORDER','definer'=>'DEFINER','event'=>'EVENT_MANIPULATION','unknown'=>'TRIGGER_NAME'};
    $f['triggers'][0][$key]=$kind==='order'?2:'different';
},'physical vector differs');
foreach(['gap','bad-sha','unknown','missing-baseline','unselected']as$kind)govTransitionCase('ledger '.$kind,14,15,0,0,static function(array&$f)use($kind):void{
    global$selection20,$source;
    if($kind==='gap')unset($f['ledger'][58]);
    if($kind==='bad-sha')$f['ledger'][0]['SHA256']=str_repeat('0',64);
    if($kind==='unknown')$f['ledger'][]=['MIGRATION_FILE'=>'unknown.sql','SHA256'=>str_repeat('0',64)];
    if($kind==='missing-baseline')array_shift($f['ledger']);
    if($kind==='unselected')$f['ledger'][]=['MIGRATION_FILE'=>$selection20[17],'SHA256'=>hash_file('sha256',$source.$selection20[17])];
    $f['ledger']=array_values($f['ledger']);
},$kind==='missing-baseline'?'baseline ledger record':($kind==='bad-sha'||$kind==='unknown'?'canonical transition ledger':'contiguous selected prefix'));
govTransitionCase('future16 body before15 registered rejected',14,15,0,0,static function(array&$f):void{govTransitionPut($f,16,0);},'physical vector differs');
govTransitionCase('20 UPDATE candidates review',19,20,0,0,static function(array&$f):void{$f['counts']['legacy_lock_candidates']=1;},'UPDATE is not proven zero-effect');
govTransitionCase('nonlab destination rejected',14,15,0,0,static function(array&$f):void{$f['schema']='sif_dev';},'isolated-lab only');
govTransitionCase('additional referenced column missing',14,15,0,0,static function(array&$f):void{unset($f['columns']['sif_declaration']['DOCUMENT_HASH']);},'transition referenced column absent');
govTransitionCase('additional referenced column divergent',14,15,0,0,static function(array&$f):void{$f['columns']['sif_version_activation']['RUNTIME_GIT_REVISION']['COLUMN_TYPE']='varchar(40)';},'referenced column definition');


// Source21 creates four immutable trace guards, preserving nonempty history.
for($partial=0;$partial<=4;$partial++)
    govTransitionCase('21 canonical CREATE-prefix'.$partial,20,21,$partial,4-$partial,null,null,false,false,26);
govTransitionCase('21 complete postflight with existing trace rows',20,21,4,0,null,null,true,false,26);
govTransitionCase('21 incomplete postflight remains review',20,21,3,0,null,'complete physical contract',true,false,26);
govTransitionCase('21 registered replay preserves all trace guards',21,21,0,0,null,null,false,false,26);
govTransitionCase('21 forecast before producers does not require future bodies',0,21,0,1,null,null,false,true,26);
govTransitionCase('21 future execution is not a forecast',0,21,0,0,null,'future transition is preview only',false,false,26);
for($mask=0;$mask<16;$mask++){
    if(in_array($mask,[0,1,3,7,15],true))continue;
    govTransitionCase('21 nonprefixvector'.$mask,20,21,0,0,static function(array&$f)use($mask):void{
        for($i=0;$i<4;$i++)if($mask&(1<<$i))govTransitionPut($f,21,$i);
    },'physical vector differs',false,false,26);
}
foreach(['body','event','order','definer','unknown-audit','unknown-operational','outside-name-collision']as$kind)
    govTransitionCase('21 trace metadata '.$kind,21,21,0,0,static function(array&$f)use($kind):void{
        foreach($f['triggers']as$i=>$row)if($row['TRIGGER_NAME']==='trg_sif_audit_event_uc010_no_update')break;
        if($kind==='unknown-operational'){$f['triggers'][]=$f['triggers'][$i];$i=count($f['triggers'])-1;$f['triggers'][$i]['EVENT_OBJECT_TABLE']='operational_event';}
        $key=match($kind){'body'=>'ACTION_STATEMENT','event'=>'EVENT_MANIPULATION','order'=>'ACTION_ORDER','definer'=>'DEFINER',
            'outside-name-collision'=>'EVENT_OBJECT_TABLE',default=>'TRIGGER_NAME'};
        $f['triggers'][$i][$key]=$kind==='order'?2:'different';
    },'physical vector differs',false,false,26);
govTransitionCase('21 registered absent guard is not recreated',21,21,0,0,static function(array&$f):void{
    $f['triggers']=array_values(array_filter($f['triggers'],static fn(array$r):bool=>$r['TRIGGER_NAME']!=='trg_operational_event_uc010_no_delete'));
},'physical vector differs',false,false,26);
foreach(['missing','type','nullable','default','charset','collation','generated','comment']as$kind)
    govTransitionCase('21 trace referenced column '.$kind,20,21,0,0,static function(array&$f)use($kind):void{
        if($kind==='missing'){unset($f['columns']['sif_audit_event']['ACTION']);return;}
        $key=match($kind){'type'=>'COLUMN_TYPE','nullable'=>'IS_NULLABLE','default'=>'COLUMN_DEFAULT','charset'=>'CHARACTER_SET_NAME',
            'collation'=>'COLLATION_NAME','generated'=>'GENERATION_EXPRESSION','comment'=>'COLUMN_COMMENT'};
        $f['columns']['sif_audit_event']['ACTION'][$key]='different';
    },$kind==='missing'?'trace referenced column absent':'referenced column definition',false,false,26);
foreach(['audit','operational']as$kind)
    govTransitionCase('21 missing '.$kind.' table',20,21,0,0,static function(array&$f)use($kind):void{
        unset($f['tables'][$kind==='audit'?'sif_audit_event':'operational_event']);
    },'table engine',false,false,26);
foreach(['future-absent','first21partial','registered21','unknown','missing','no-selection']as$kind){
    try{$f=govTransitionFixture($kind==='future-absent'?0:($kind==='first21partial'?20:21),$kind==='first21partial'?2:0,26);
        $names=array_column(array_slice($baseline['files'],0,26),'migration_file');
        if($kind==='no-selection')$names=[];
        if($kind==='missing')array_pop($f['triggers']);
        if($kind==='unknown'){$f['triggers'][]=$f['triggers'][0];$f['triggers'][count($f['triggers'])-1]['EVENT_OBJECT_TABLE']='sif_audit_event';$f['triggers'][count($f['triggers'])-1]['TRIGGER_NAME']='unknown_audit_trigger';}
        $db=new GovPurePdo($f);$before=json_encode($f,JSON_THROW_ON_ERROR);$caught=null;
        try{(new Guard())->assertSelectedAuditTraceTriggers($db,$names);}catch(RuntimeException$error){$caught=$error->getMessage();}
        if(in_array($kind,['unknown','missing','no-selection'],true)!==($caught!==null))throw new LogicException('Wrong audit qualifier outcome');
        if($db->writes!==0||json_encode($db->fixture,JSON_THROW_ON_ERROR)!==$before)throw new LogicException('Audit qualifier changed historical fixture');
        ++$passed;echo'PASS audit qualifier '.$kind."\n";
    }catch(Throwable$error){$failed[]='audit qualifier '.$kind.': '.$error->getMessage();}
}
foreach(['exact90','exact89','exact37','exact26','exact21','gap','empty','too-long']as$kind){
    try{$names=array_column(array_slice($baseline['files'],0,$kind==='exact21'?21:(in_array($kind,['too-long','exact37'],true)?37:26)),'migration_file');
        if($kind==='gap')array_shift($names);if($kind==='empty')$names=[];
        if(in_array($kind,['exact90','exact89','too-long'],true)){
            $names=array_column($baseline['files'],'migration_file');
            $names[]='2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
            if(in_array($kind,['exact90','too-long'],true))$names[]='2026_10_30_000002_reconcile_registered_baseline_checks.sql';
            if($kind==='too-long')$names[]='unknown_ninetieth_source.sql';
        }
        $caught=null;try{Guard::assertOriginalSelectedPrefix($names);}catch(RuntimeException$error){$caught=$error->getMessage();}
        if(in_array($kind,['gap','empty','too-long'],true)!==($caught!==null))throw new LogicException('Wrong pure original-prefix validation outcome');
        ++$passed;echo'PASS canonical original-prefix validator '.$kind."\n";
    }catch(Throwable$error){$failed[]='canonical original-prefix validator '.$kind.': '.$error->getMessage();}
}

foreach($failed as$error)fwrite(STDERR,'FAIL '.$error."\n");echo'RESULT '.$passed.' PASS / '.count($failed)." FAIL\n";
exit($failed===[]?0:1);
