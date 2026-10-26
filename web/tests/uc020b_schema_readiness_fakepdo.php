<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/inc/UC020bPendingSchemaReadiness.php';

final class Uc020bSchemaFakeDb extends PDO
{
    public string $schema='web_dev';
    public bool $autocommit=true, $active=false, $broken=false;
    public array $tables=[], $columns=[], $indexes=[], $queries=[];

    public function __construct()
    {
        foreach (['inscripcions','uc020b_pending_enrollment_request','uc020b_web_projection_receipt'] as $table) {
            $this->tables[]=['TABLE_NAME'=>$table,'ENGINE'=>'InnoDB'];
        }
        $columns=[
            'inscripcions'=>['ID','DNI','CURS','ANY','MES','NOM','COGNOMS','CORREU','POBLACIO','TELEFON','A_PAGAR','PAGAMENT','IDPAG','TIPUS_DESC','VALID_DESC','USUARI','INSC CURS'],
            'uc020b_pending_enrollment_request'=>['REQUEST_HASH','ACADEMIC_KEY','ID_INSC','QUOTE_FINGERPRINT','DISCOUNT_TYPE','GROSS_AMOUNT','NET_AMOUNT'],
            'uc020b_web_projection_receipt'=>['ID_INSC','UUID_VALIDATION','UUID_OPERATION','REQUEST_ID','DECISION_CODE','PROPOSAL_SHA256','CONFIRMATION_SHA256','QUOTE_REVISION','OLD_NET','NEW_NET','VALID_DESC','TIPUS_DESC','RECORDED_AT_UTC','RECEIPT_SHA256'],
        ];
        foreach ($columns as $table=>$names) {
            foreach ($names as $name) $this->columns[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$name];
        }
        $unique=[
            'inscripcions'=>['ID'],
            'uc020b_pending_enrollment_request'=>['REQUEST_HASH','ACADEMIC_KEY','ID_INSC'],
            'uc020b_web_projection_receipt'=>['ID_INSC','UUID_VALIDATION','REQUEST_ID','RECEIPT_SHA256'],
        ];
        foreach ($unique as $table=>$names) {
            foreach($names as $name) {
                $this->indexes[]=['TABLE_NAME'=>$table,'INDEX_NAME'=>'uniq_'.$name,
                  'COLUMN_NAME'=>$name,'NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1];
            }
        }
    }
    public function inTransaction():bool { return $this->active; }
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        $this->queries[]=$sql;
        if ($this->broken) return false;
        if (!preg_match('/^SELECT /D',$sql)) throw new LogicException('Schema preflight attempted write SQL');
        return new Uc020bSchemaStmt($this,$sql);
    }
}
final class Uc020bSchemaStmt extends PDOStatement
{
    private array $rows=[];
    public function __construct(private Uc020bSchemaFakeDb $db,private string $sql) {}
    public function execute(?array $params=null):bool
    {
        if (str_contains($this->sql,'DATABASE() AS schema_name')) {
            $this->rows=[['schema_name'=>$this->db->schema,'autocommit_enabled'=>$this->db->autocommit?1:0]];
        } elseif (str_contains($this->sql,'information_schema.TABLES')) {
            $this->rows=$this->db->tables;
        } elseif (str_contains($this->sql,'information_schema.COLUMNS')) {
            $this->rows=$this->db->columns;
        } elseif (str_contains($this->sql,'information_schema.STATISTICS')) {
            $this->rows=$this->db->indexes;
        } else throw new LogicException('Unexpected metadata SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
}
$pass=0;$fail=0;
function ok(bool $good,string $label):void {global $pass,$fail; if($good){++$pass;echo "[PASS] $label\n";}else{++$fail;fwrite(STDERR,"[FAIL] $label\n");}}
function rejected(int $status,callable $fn,string $label):void {
    try{$fn();ok(false,$label);}catch(RuntimeException $e){ok($e->getCode()===$status,$label);}catch(Throwable $e){ok(false,$label.' unexpected '.get_class($e));}
}
function checkWith(callable $mutate,string $key,bool $expected,string $name):void {
    $db=new Uc020bSchemaFakeDb();$mutate($db);
    $result=(new UC020bPendingSchemaReadiness($db))->inspect();
    ok($result['checks'][$key]===$expected,$name);
}
$db=new Uc020bSchemaFakeDb();$state=(new UC020bPendingSchemaReadiness($db))->inspect();
ok($state['gates']['pending_schema_ready_for_deferred_tests']===true,'fully migrated pending schema diagnostic ready');
ok($state['gates']['projection_schema_ready_for_deferred_tests']===true,'fully migrated projection schema diagnostic ready');
ok($state['gates']['payment_authorized']===false&&$state['gates']['migration_authorized']===false&&$state['gates']['deploy_authorized']===false,'metadata never authorizes payments migration or deploy');
ok($state['table_engines']['inscripcions']==='INNODB','real engine reported as metadata without customer rows');
ok(count($db->queries)===4&&!preg_grep('/\b(UPDATE|INSERT|DELETE|ALTER|CREATE|GET_LOCK|FOR UPDATE)\b/i',$db->queries),'four read-only queries no transaction or lock');
checkWith(static fn($d)=>$d->tables[0]['ENGINE']='MyISAM','inscripcions_innodb',false,'historical MyISAM enrollment fails pending gate');
checkWith(static fn($d)=>$d->tables[1]['ENGINE']='MyISAM','uc020b_pending_enrollment_request_innodb',false,'MyISAM pending receipt blocked');
checkWith(static fn($d)=>$d->tables[2]['ENGINE']='MyISAM','uc020b_web_projection_receipt_innodb',false,'MyISAM projection receipt blocked');
checkWith(static fn($d)=>$d->tables[0]['ENGINE']='myisam','inscripcions_innodb',false,'case-insensitive invalid storage rejected');
checkWith(static fn($d)=>$d->tables[0]['ENGINE']='innodb','inscripcions_innodb',true,'valid engine name case folded');
checkWith(static fn($d)=>array_pop($d->tables),'uc020b_web_projection_receipt_innodb',false,'projection migration missing detected');
checkWith(static fn($d)=>array_pop($d->columns),'uc020b_web_projection_receipt_columns',false,'missing receipt sha column detected');
checkWith(static function($d){$d->columns=array_values(array_filter($d->columns,fn($r)=>$r['COLUMN_NAME']!=='ACADEMIC_KEY'));},'uc020b_pending_enrollment_request_columns',false,'missing pending academic key detected');
checkWith(static function($d){$d->columns=array_values(array_filter($d->columns,fn($r)=>$r['COLUMN_NAME']!=='DNI'));},'inscripcions_columns',false,'missing legacy enrollment column detected');
checkWith(static fn($d)=>array_pop($d->indexes),'uc020b_web_projection_receipt_single_column_unique_keys',false,'receipt replay hash unique required');
checkWith(static function($d){$d->indexes[2]['NON_UNIQUE']=1;},'uc020b_pending_enrollment_request_single_column_unique_keys',false,'academic key must have unique index');
checkWith(static function($d){$d->indexes[0]['NON_UNIQUE']=1;},'inscripcions_single_column_unique_keys',false,'legacy enrollment ID unique required');
checkWith(static function($d){$d->indexes[2]['SEQ_IN_INDEX']=2;},'uc020b_pending_enrollment_request_single_column_unique_keys',false,'index with only second position does not prove uniqueness');
$db=new Uc020bSchemaFakeDb();$db->tables[2]['ENGINE']='MyISAM';$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok($r['gates']['pending_schema_ready_for_deferred_tests']===true && !$r['gates']['projection_schema_ready_for_deferred_tests'],'pending and projection readiness remain separate');
$db=new Uc020bSchemaFakeDb();$db->tables[0]['ENGINE']='MyISAM';$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok(!$r['gates']['pending_schema_ready_for_deferred_tests'] && !$r['gates']['projection_schema_ready_for_deferred_tests'],'MyISAM blocks every WEB transactional phase');
$db=new Uc020bSchemaFakeDb();$db->columns=[];$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok(!$r['gates']['pending_schema_ready_for_deferred_tests'],'empty column metadata cannot pass');
$db=new Uc020bSchemaFakeDb();$db->indexes=[];$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok(!$r['gates']['pending_schema_ready_for_deferred_tests'],'empty key metadata cannot pass');
$db=new Uc020bSchemaFakeDb();$db->tables=[];$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok(!$r['gates']['pending_schema_ready_for_deferred_tests'],'empty tables cannot pass');
$db=new Uc020bSchemaFakeDb();$db->indexes[2]['SEQ_IN_INDEX']=2;$db->indexes[]=['TABLE_NAME'=>'uc020b_pending_enrollment_request','INDEX_NAME'=>'uniq_ACADEMIC_KEY','COLUMN_NAME'=>'NET_AMOUNT','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1];
$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok(!$r['checks']['uc020b_pending_enrollment_request_single_column_unique_keys'],'composite unique index is not uniqueness of academic key alone');
$db=new Uc020bSchemaFakeDb();$db->tables[0]['TABLE_NAME']='unexpected';rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'untrusted metadata table names rejected');
$db=new Uc020bSchemaFakeDb();$db->columns[0]['TABLE_NAME']='unexpected';rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'untrusted metadata column table rejected');
$db=new Uc020bSchemaFakeDb();$db->indexes[0]['SEQ_IN_INDEX']='bad';rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'invalid index sequence rejected');
$db=new Uc020bSchemaFakeDb();$db->indexes[]=$db->indexes[0];rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'duplicate index position rejected');
$db=new Uc020bSchemaFakeDb();$db->schema='gestio';rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'production WEB schema blocked');
$db=new Uc020bSchemaFakeDb();$db->autocommit=false;rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'explicit transaction mode blocked');
$db=new Uc020bSchemaFakeDb();$db->active=true;rejected(409,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'external transaction refused');
$db=new Uc020bSchemaFakeDb();$db->broken=true;rejected(503,fn()=>(new UC020bPendingSchemaReadiness($db))->inspect(),'unavailable database metadata fails closed');
$db=new Uc020bSchemaFakeDb();$db->columns[]= ['TABLE_NAME'=>'inscripcions','COLUMN_NAME'=>'NEW_SENSITIVE_FIELD'];$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok($r['gates']['pending_schema_ready_for_deferred_tests']===true,'extra DB columns do not invalidate additive schema');
$db=new Uc020bSchemaFakeDb();foreach ($db->columns as &$c) { if ($c['TABLE_NAME']==='inscripcions' && $c['COLUMN_NAME']==='POBLACIO') $c['COLUMN_NAME']='Poblacio'; if ($c['TABLE_NAME']==='inscripcions' && $c['COLUMN_NAME']==='USUARI') $c['COLUMN_NAME']='usuari'; }unset($c);$r=(new UC020bPendingSchemaReadiness($db))->inspect();
ok($r['gates']['pending_schema_ready_for_deferred_tests']===true,'legacy physical mixed-case Poblacio and usuari columns accepted');
echo "UC020b schema preflight: $pass PASS / $fail FAIL\n";
exit($fail===0?0:1);
