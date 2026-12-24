<?php
declare(strict_types=1);
require_once __DIR__.'/../app/CourseCancellationAcademicEffects.php';

// PDO double for SQL scope, fail-closed behavior and read-back; no MySQL claims.
final class CourseCancellationTestPdo extends PDO
{
    public bool $tx=true;
    public string $db='web_dev', $state='P', $engine='InnoDB';
    public bool $shared=false, $pending=false, $badReadback=false;
    public array $writes=[], $children=[];
    public array $room=['AULA'=>'A','ID_CUHO'=>2];
    public array $legacy=['AULA'=>'A','ID_CUHO'=>2,'DNI_TUTOR'=>'TUTOR','codi_udg'=>'#'];
    public function __construct() {}
    public function inTransaction(): bool { return $this->tx; }
    public function getAttribute(int $attribute): mixed {
        return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':PDO::ERRMODE_EXCEPTION;
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return new CourseCancellationTestStatement($this,$query);
    }
}
final class CourseCancellationTestStatement extends PDOStatement
{
    private array $out=[];
    public function __construct(private CourseCancellationTestPdo $db,private string $sql) {}
    public function execute(?array $params=null): bool {
        $d=$this->db; $s=$this->sql;
        $key=['ANY'=>'2026','MES'=>'12','CURS'=>'TEST'];
        if (str_starts_with($s,'SELECT DATABASE')) $this->out=[['db'=>$d->db]];
        elseif (str_contains($s,'information_schema.TABLES')) $this->out=array_map(fn($t)=>['TABLE_NAME'=>$t,'ENGINE'=>$d->engine],['curs','cursos','aula','inscripcions']);
        elseif (str_starts_with($s,'SELECT `ANY`, MES, CURS, ESTAT')) $this->out=[$key+['ESTAT'=>$d->state,'ID_AULA'=>4]];
        elseif (str_starts_with($s,'SELECT `ANY`, MES, CURS FROM curs')) $this->out=$d->shared?[$key,$key]:[$key];
        elseif (str_starts_with($s,'SELECT AULA, ID_CUHO')) $this->out=[$d->room];
        elseif (str_starts_with($s,'SELECT AULA, DNI_TUTOR')) $this->out=[$d->legacy];
        elseif (str_starts_with($s,'SELECT ID,`INSC CURS` AS state')) $this->out=$d->children;
        elseif (str_starts_with($s,'SELECT ID FROM inscripcions')) $this->out=$d->pending?[['ID'=>1]]:[];
        elseif (str_starts_with($s,'SELECT ESTAT')) $this->out=[['ESTAT'=>$d->badReadback?'P':$d->state]];
        elseif (str_starts_with($s,'UPDATE aula')) {$d->writes[]=[$s,$params];$d->room['ID_CUHO']=13;}
        elseif (str_starts_with($s,'UPDATE cursos')) {$d->writes[]=[$s,$params];$d->legacy=['AULA'=>'A','ID_CUHO'=>13,'DNI_TUTOR'=>'0','codi_udg'=>''];}
        elseif (str_starts_with($s,'UPDATE curs SET')) {$d->writes[]=[$s,$params];$d->state='0';}
        else throw new RuntimeException('Unexpected SQL: '.$s);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $this->out;}
}
function check(bool $ok,string $name): void {if(!$ok) throw new RuntimeException($name);echo "PASS $name\n";}
function stage(CourseCancellationTestPdo $db,?Closure $ready):array{return CourseCancellationAcademicEffects::stage($db,'event-1',2026,'12','TEST','P',$ready);}
function rejects(CourseCancellationTestPdo $d,?Closure $ready,string $message):bool {
    try {stage($d,$ready);} catch (Throwable $e) {return $e->getMessage()===$message && $d->writes===[];} return false;
}
$ok=static fn(PDO $db,array $context):bool=>$context['event_id']==='event-1' && $context['classroom_id']===4;
$d=new CourseCancellationTestPdo();
check(rejects($d,null,'CUR010_FENCED_TRANSACTION_REQUIRED'),'missing adapter');
$d=new CourseCancellationTestPdo();$d->tx=false;
check(rejects($d,$ok,'CUR010_FENCED_TRANSACTION_REQUIRED'),'no transaction');
$d=new CourseCancellationTestPdo();$d->db='gestio';
check(rejects($d,$ok,'CUR010_DEV_REQUIRED'),'no production');
$d=new CourseCancellationTestPdo();$d->engine='MyISAM';
check(rejects($d,$ok,'CUR010_INNODB_REQUIRED'),'no nontransactional tables');
$d=new CourseCancellationTestPdo();$d->state='0';
check(rejects($d,$ok,'CUR010_STALE_OR_ALREADY_TARGET'),'target is not acknowledgement');
$d=new CourseCancellationTestPdo();$d->shared=true;
check(rejects($d,$ok,'CUR010_SHARED_CLASSROOM_REVIEW'),'shared room');
$d=new CourseCancellationTestPdo();$d->pending=true;
check(rejects($d,$ok,'CUR010_PENDING_ENROLLMENTS'),'remaining original pending enrollment');
$d=new CourseCancellationTestPdo();$d->room['AULA']='B';
check(rejects($d,$ok,'CUR010_LEGACY_CLASSROOM_REVIEW'),'ambiguous classroom');
$d=new CourseCancellationTestPdo();
check(rejects($d,static fn()=>false,'CUR010_HANDOFF_UNVERIFIED'),'unverified handoff');
$d=new CourseCancellationTestPdo();$r=stage($d,$ok);
check($r['status']==='ACADEMIC_STAGED' && $r['committed']===false && $d->tx,'caller owns commit');
check(count($d->writes)===3 && str_contains($d->writes[0][0],"AULA='A'") && str_contains($d->writes[1][0],"AULA='A'") && $d->writes[2][1]===[2026,'12','TEST','P'],'exact legacy academic scope');
check(!preg_match('/PAGAMENT|FACTURA|IDPAG|UPDATE inscripcions/i',json_encode($d->writes,JSON_THROW_ON_ERROR)),'no enrollment or financial writes');
$d=new CourseCancellationTestPdo();$d->badReadback=true;
try {stage($d,$ok);throw new LogicException('should fail');}
catch (RuntimeException $e) {check($e->getMessage()==='CUR010_FINAL_STATE_UNVERIFIED' && $d->tx,'bad readback requires caller rollback');}
require_once __DIR__.'/../app/CourseCancellationBatchPlan.php';
putenv('SIF_ENV=development');
$source=['edition'=>['key'=>'2026:12:TEST','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],
    'tutors'=>[],'future_editions'=>[],'enrollments'=>[]];
$manifest=CourseCancellationBatchPlan::freeze('op-1','11111111-2222-3333-4444-555555555555','secretaria',$source);
$facts=['manifest_digest'=>$manifest['digest'],'event_uuid'=>$manifest['event_uuid'],'operation_id'=>'op-1',
    'owner_protocol_verified'=>true,'edition_fence'=>'VERIFIED','roster_verified'=>true,'children'=>[],
    'edition_commit'=>'NOT_STARTED','notifications'=>'NOT_STARTED'];
$d=new CourseCancellationTestPdo();
$count=0;
$r=CourseCancellationAcademicEffects::stageFromManifest($d,$manifest,static function()use($facts,&$count){$count++;return $facts;});
check($r['committed']===false && $count===2 && count($d->writes)===3,'manifest ready rechecked under final edition lock');
$d=new CourseCancellationTestPdo();$count=0;
try {
    CourseCancellationAcademicEffects::stageFromManifest($d,$manifest,static function()use($facts,&$count){
        $count++;return $count===1?$facts:array_replace($facts,['edition_fence'=>'UNKNOWN']);
    });throw new LogicException('should fail');
} catch (DomainException $e) {check($d->writes===[],'lost shared fence blocks finalization');}

$d=new CourseCancellationTestPdo();stage($d,$ok);$d->tx=false;
$snapshot=CourseCancellationAcademicEffects::committedSnapshot($d,$manifest);
check($snapshot['state']==='0' && $snapshot['classroom_id']===4 && $snapshot['cancelled_children']===[],'actual postcommit readback');
$withChild=$manifest;$withChild['children']=[['enrollment_id'=>91]];
$d->children=[['ID'=>91,'state'=>'X','MOTIU_BAIXA'=>'CURS ANUL·LAT']];
check(CourseCancellationAcademicEffects::committedSnapshot($d,$withChild)['cancelled_children']===[91],'original child exact readback');
$d->children[0]['MOTIU_BAIXA']='ALTRA';
try {CourseCancellationAcademicEffects::committedSnapshot($d,$withChild);throw new LogicException('should fail');}
catch(DomainException $e){check($e->getMessage()==='CUR010_EDITION_CHILD_SNAPSHOT_REVIEW','wrong child cancellation reason rejected');}
$d->pending=true;
try {CourseCancellationAcademicEffects::committedSnapshot($d,$manifest);throw new LogicException('should fail');}
catch(DomainException $e){check($e->getMessage()==='CUR010_EDITION_SNAPSHOT_REVIEW','new pending enrollment blocks readback');}
