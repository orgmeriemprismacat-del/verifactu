<?php
declare(strict_types=1);
// Metadata and status fixtures only: these are not DEV writer observations.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\Cur010PhpAdmissionReadiness as Readiness;
use Prisma\Sif\Service\Fac044DevPreflightDiagnostics as Diagnostics;
function check(bool $ok,string $label):void {if (!$ok) throw new RuntimeException($label);echo "PASS $label\n";}
final class SchemaStatement extends PDOStatement {
    public function __construct(private array $rows,private mixed $value=null){}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
final class SchemaDb extends PDO {
    public bool $strictIndex=false;
    public bool $idpagIndex=false;
    public bool $missingJournal=false;
    public bool $missingIdentity=false;
    public bool $missingCourseIdentity=false;
    public bool $missingMemberColumn=false;
    public string $engine='InnoDB';
    public function __construct(){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if ($query==='SELECT DATABASE()') return new SchemaStatement([],'web_dev');
        $tables=['curs','cursos','aula','inscripcions','intra_course_cancellation_2008',
            'intra_cur010_edition_admission','intra_cur010_specialist_academic','regal','respGrups'];
        $tables=array_values(array_filter($tables,fn($t)=>str_contains($query,"'$t'")));
        if (str_contains($query,'information_schema.TABLES')) {
            if ($this->missingJournal) $tables=array_values(array_diff($tables,['intra_course_cancellation_2008']));
            return new SchemaStatement(array_map(fn($t)=>['TABLE_NAME'=>$t,'ENGINE'=>$t==='inscripcions'?$this->engine:'InnoDB'],$tables));
        }
        if (str_contains($query,'information_schema.COLUMNS')) {
            $r=[];
            foreach (['curs','intra_cur010_edition_admission'] as $t) foreach (['ANY','MES','CURS'] as $k)
                $r[]=['TABLE_NAME'=>$t,'COLUMN_NAME'=>$k,'COLUMN_TYPE'=>'varchar(20)','COLLATION_NAME'=>'utf8mb4_general_ci','IS_NULLABLE'=>'NO'];
            $r[]=['TABLE_NAME'=>'intra_cur010_edition_admission','COLUMN_NAME'=>'REQUEST_ID','COLUMN_TYPE'=>'char(32)','COLLATION_NAME'=>'ascii_bin','IS_NULLABLE'=>'NO'];
            foreach (['ID','IDPAG','ANY','MES','CURS','TIPUS_INSC','PAGAMENT','A_PAGAR','INSC CURS','DNI'] as $k)
                if (!$this->missingMemberColumn||$k!=='IDPAG')
                $r[]=['TABLE_NAME'=>'inscripcions','COLUMN_NAME'=>$k,'COLUMN_TYPE'=>'varchar(20)','COLLATION_NAME'=>'utf8mb4_general_ci','IS_NULLABLE'=>'NO'];
            return new SchemaStatement($r);
        }
        if (str_contains($query,'information_schema.STATISTICS')) {
            $r=[];$add=static function(string $table,string $index,array $keys,int $nonUnique=0)use(&$r):void {
                foreach ($keys as $i=>$k) $r[]=['TABLE_NAME'=>$table,'INDEX_NAME'=>$index,'NON_UNIQUE'=>$nonUnique,
                    'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$k,'SUB_PART'=>null];
            };
            if (!$this->missingCourseIdentity) $add('curs','PRIMARY',['ID_CURS']);
            if (!$this->missingIdentity) $add('inscripcions','PRIMARY',['ID']);
            $add('intra_cur010_edition_admission','PRIMARY',['ANY','MES','CURS']);
            if ($this->strictIndex) $add('curs','strict',['ANY','MES','CURS']);
            if ($this->idpagIndex) $add('inscripcions','idpag',['IDPAG'],1);
            return new SchemaStatement($r);
        }
        throw new RuntimeException('fixture query unexpected');
    }
}
putenv('SIF_ENV=development');
$db=new SchemaDb();
check(Readiness::runtimeStatus($db)==='RUNTIME_READY','original legacy identity remains runtime-ready');
check(Readiness::strictSchemaDiagnostic($db)['status']==='CUR010_WEB_EDITION_UNIQUE_INDEX','strict missing edition index precisely diagnosed');
$original=Readiness::fac044SchemaDiagnostic($db);
check($original['status']==='FAC044_SCHEMA_READY'&&strlen($original['sha256'])===64,'FAC044 accepts original identities with runtime scope verification');
$db->strictIndex=true;
check(Readiness::strictSchemaDiagnostic($db)['status']==='CUR010_WEB_IDPAG_INDEX','strict missing IDPAG index precisely diagnosed');
$db->idpagIndex=true;
check(Readiness::strictSchemaDiagnostic($db)['status']==='SCHEMA_READY','strict schema digest present');
$strict=Readiness::strictSchemaDiagnostic($db);
$fac=Readiness::fac044SchemaDiagnostic($db);
check($fac['sha256']!==$strict['sha256'],'FAC044 and CUR010 proofs never share a digest');
check($fac['sha256']!==$original['sha256'],'schema change invalidates FAC044 proof');
$db->missingJournal=true;
check(Readiness::strictSchemaDiagnostic($db)['status']==='CUR010_WEB_TABLE_MISSING_INTRA_COURSE_CANCELLATION_2008','missing auxiliary table precisely diagnosed');
check(Readiness::fac044SchemaDiagnostic($db)['sha256']===null,'FAC044 rejects missing journal');
$db->missingJournal=false;$db->engine='MyISAM';
check(Readiness::strictSchemaDiagnostic($db)['status']==='CUR010_WEB_ENGINE_INSCRIPCIONS','nontransactional enrollment table rejected');
check(Readiness::runtimeStatus($db)==='CUR010_WEB_ENGINE_INSCRIPCIONS','runtime still rejects nontransactional enrollment table');
check(Readiness::fac044SchemaDiagnostic($db)['sha256']===null,'FAC044 rejects MyISAM');
$db->engine='InnoDB';$db->strictIndex=false;$db->idpagIndex=false;
$db->missingIdentity=true;
check(Readiness::fac044SchemaDiagnostic($db)['sha256']===null,'FAC044 still requires unique enrollment identity');
$db->missingIdentity=false;$db->missingCourseIdentity=true;
check(Readiness::fac044SchemaDiagnostic($db)['sha256']===null,'FAC044 still requires unique legacy course identity');
$db->missingCourseIdentity=false;$db->missingMemberColumn=true;
check(Readiness::fac044SchemaDiagnostic($db)['status']==='FAC044_WEB_MEMBER_COLUMN_MISSING','FAC044 requires actual IDPAG column');
$doc=['schema' =>'FAC044_COURSE_OWNER_DRAFT_STATUS_V1','status'=>'REVIEW_REQUIRED','stage'=>'draft_result_write',
    'updated_at'=>'2026-12-29T01:14:00+00:00','details'=>['drafts'=>0,'review'=>15,'owner_records_verified'=>0,
        'secret'=>'sensitive','identity'=>'private','amount'=>8000,'issued'=>'7']];
$result=Diagnostics::safeStatus($doc);
check($result['counts']===['drafts'=>0,'review'=>15,'owner_records_verified'=>0],'only allowlisted integer counts survive');
check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'sensitive'),'private source payload not returned');
$doc['stage']='private raw exception';$doc['updated_at']='secret';
$result=Diagnostics::safeStatus($doc);
check(!isset($result['stage'],$result['updated_at']),'untrusted journal strings not echoed');
check(Diagnostics::safeStatus(['schema'=>'unknown','status'=>'COMPLETED'])===['status'=>'INVALID'],'unknown status schema rejected');
$preflight=file_get_contents(dirname(__DIR__).'/scripts/preflight-fac044-dev.php');
check(str_contains($preflight,"\$sifSharedDevOwner='FAC044'")&&!str_contains($preflight,"\$sifSharedDevOwner='CUR010'"),'actual FAC044 connection profile used');
check(str_contains($preflight,"['qualification']==='QUALIFIED'"),'isolated mutex cannot mean overall readiness');

check(str_contains($preflight,'fac044SchemaDiagnostic')&&str_contains($preflight,'strict_schema_sha256'),'preflight reports separate schema profiles');
