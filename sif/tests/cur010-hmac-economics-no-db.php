<?php
declare(strict_types=1);
// No database, HTTP, Moodle, SMTP or operation is executed by this contract.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Cur010HmacEconomics;
use Prisma\Sif\Service\Cur010NativeEconomics;
use Prisma\Sif\Service\Cur010PhpAdmissionReadiness as Readiness;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
function ok(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
function denied(Closure $f,string $why):void {try {$f();} catch (Throwable) {ok(true,$why);return;}throw new RuntimeException($why);}
final class Cur010LeaseDb extends PDO {
    public string $server='server-A';public string $schema;public string $owner='42';public array $roots=[];public array $canonical=['ACO'];public ?string $marker=null;public bool $schemaReady=false;
    public bool $childTables=false;public bool $specialApproval=false;public bool $legacyCourseKey=true;public bool $courseKey=true;public bool $idpagIndex=false;public bool $markerKey=true;public bool $duplicateEdition=false;public array $missing=[];
    public function __construct(string $schema){$this->schema=$schema;}
    public function inTransaction():bool {return false;}
    public function getAttribute(int $attr):mixed {return $attr===PDO::ATTR_ERRMODE?PDO::ERRMODE_EXCEPTION:null;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {return new Cur010LeaseStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {return new Cur010LeaseStatement($this,$query);}
}
final class Cur010LeaseStatement extends PDOStatement {
    public function __construct(private Cur010LeaseDb $db,private string $sql){}
    private array $params=[];
    public function execute(?array $params=null):bool {$this->params=$params??[];return true;}
    public function fetchColumn(int $column=0):mixed {
        if(str_contains($this->sql,'SELECT ENGINE FROM information_schema.TABLES')) return ($this->db->schema==='sif_dev'?$this->db->specialApproval:$this->db->childTables)?'InnoDB':false;
        if(str_contains($this->sql,'@@server_uuid'))return $this->db->server;
        if(str_contains($this->sql,'DATABASE()'))return $this->db->schema;
        if(str_contains($this->sql,'= CONNECTION_ID()'))return '0';
        if(str_contains($this->sql,'IS_USED_LOCK'))return $this->db->owner;
        throw new LogicException('unexpected query '.$this->sql);
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        // Metadata shape only: exercise the real schema validator without a host or proof file.
        if(str_contains($this->sql,'information_schema.TABLES')) {
            if (!$this->db->schemaReady) return [];
            $tables=['curs','cursos','aula','inscripcions','intra_cur010_edition_admission'];
            if ($this->db->childTables) array_push($tables,'intra_course_cancellation_2008','intra_cur010_specialist_academic','regal','respGrups');
            return array_map(static fn($t)=>['TABLE_NAME'=>$t,'ENGINE'=>'InnoDB'],array_values(array_filter($tables,
                fn($t)=>str_contains($this->sql,"'".$t."'")&&!in_array($t,$this->db->missing,true))));
        }
        if(str_contains($this->sql,'information_schema.COLUMNS')) {
            $r=[];
            foreach (['curs','intra_cur010_edition_admission'] as $table)
                foreach (['ANY'=>'int','MES'=>'char(2)','CURS'=>'varchar(50)'] as $name=>$type)
                    $r[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$name,'COLUMN_TYPE'=>$type,'COLLATION_NAME'=>$name==='ANY'?null:'utf8mb4_bin','IS_NULLABLE'=>'NO'];
            $r[]=['TABLE_NAME'=>'intra_cur010_edition_admission','COLUMN_NAME'=>'REQUEST_ID','COLUMN_TYPE'=>'char(32)','COLLATION_NAME'=>'ascii_bin','IS_NULLABLE'=>'NO'];
            return $r;
        }
        if(str_contains($this->sql,'information_schema.STATISTICS')) {
            $r=[];
            if ($this->db->markerKey)
                foreach (['ANY','MES','CURS'] as $i=>$name)
                    $r[]=['TABLE_NAME'=>'intra_cur010_edition_admission','INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$name,'SUB_PART'=>null];
            if ($this->db->courseKey)
                foreach ($this->db->legacyCourseKey?['ID_CURS']:['ANY','MES','CURS'] as $i=>$name)
                    $r[]=['TABLE_NAME'=>'curs','INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$name,'SUB_PART'=>null];
            $r[]=['TABLE_NAME'=>'inscripcions','INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'ID','SUB_PART'=>null];
            if ($this->db->idpagIndex) $r[]=['TABLE_NAME'=>'inscripcions','INDEX_NAME'=>'idx_idpag','NON_UNIQUE'=>1,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'IDPAG','SUB_PART'=>null];
            return $r;
        }
        if(str_contains($this->sql,'SELECT a.REQUEST_ID FROM curs c JOIN intra_cur010_edition_admission'))return $this->db->marker===null?[]:($this->db->duplicateEdition?[$this->db->marker,$this->db->marker]:[$this->db->marker]);
        if(str_contains($this->sql,'SELECT CURS FROM curs WHERE')) return $this->db->canonical;
        if(str_contains($this->sql,'edition_lifecycle_event'))return str_contains($this->sql,'PRODUCT_EDITION=?')?$this->db->roots:
            (str_contains($this->sql,"ACTION='CUR010_CANCEL_PREPARE' AND CORRELATION_ID=?")?array_values(array_filter($this->db->roots,fn($r)=>$r['CORRELATION_ID']===($this->params[0]??null))):[]);
        throw new LogicException('unexpected query '.$this->sql);
    }
}
$settings=['SIF_ENV'=>'development','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_PENDING_REFUNDS_DEV'=>'0',
    'SIF_PENDING_REFUNDS_WRITE_DEV'=>'0','SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV'=>'0'];
$old=[];foreach($settings as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try {
    $sif=new Cur010LeaseDb('sif_dev');$web=new Cur010LeaseDb('web_dev');
    $owner=new Cur010HmacEconomics($sif,$web,'secretaria');
    ok($owner->run(['action'=>'readiness','server'=>'server-A'])===['ready'=>true],'same MySQL server required');
    ok($owner->run(['action'=>'cancellation_readiness','server'=>'server-A'])===['ready'=>false],'advisory rejects missing physical schema');
    $web->server='server-B';
    ok($owner->run(['action'=>'readiness','server'=>'server-A'])===['ready'=>false],'different MySQL server blocked');
    ok($owner->run(['action'=>'cancellation_readiness','server'=>'server-A'])===['ready'=>false],'advisory rejects different server');
    $developer=new Cur010HmacEconomics($sif,$web,'meriem_developer');
    ok($developer->run(['action'=>'cancellation_readiness','server'=>'server-A'])===['ready'=>false,'diagnostic'=>'SERVER_MISMATCH','accreditation'=>'DEFERRED'],'developer diagnostic fails closed on different server');
    $web->server='server-A';
    $devResult=$developer->run(['action'=>'cancellation_readiness','server'=>'server-A']);
    ok($devResult===['ready'=>false,'diagnostic'=>'CUR010_WEB_TABLE_MISSING_CURS','accreditation'=>'DEFERRED'],'developer diagnostic denies missing schema');
    $web->schemaReady=true;
    ok(Readiness::runtimeReady($web),'original ID_CURS primary key without leading IDPAG index and without child journals is valid for DEV');
    ok(Readiness::ownerDependenciesReady($web,[])&&!Readiness::ownerDependenciesReady($web,['ORDINARY'])&&!Readiness::ownerDependenciesReady($web,['REGAL']),'child schema required only for actual children');
    $web->childTables=true;
    ok(Readiness::ownerDependenciesReady($web,['ORDINARY','PACK','GRUP','USOC','REGAL']),'all actual child journals available');
    denied(fn()=>Readiness::schemaDigest($web),'future qualification still rejects original non-composite index');
    $web->legacyCourseKey=false;$web->idpagIndex=true;
    ok(is_string(Readiness::schemaDigest($web)),'future strict schema digest still available');
    $web->legacyCourseKey=true;$web->idpagIndex=false;$web->childTables=false;
    $web->courseKey=false;ok(Readiness::runtimeStatus($web)==='CUR010_WEB_COURSE_ID_KEY','no original or composite unique identity rejected');$web->courseKey=true;
    $web->markerKey=false;ok(Readiness::runtimeStatus($web)==='CUR010_WEB_MARKER_PK','marker primary key still required');$web->markerKey=true;
    $web->missing=['intra_cur010_edition_admission'];ok(Readiness::runtimeStatus($web)==='CUR010_WEB_TABLE_MISSING_INTRA_CUR010_EDITION_ADMISSION','missing actual marker is identified exactly');$web->missing=[];
    ok($owner->run(['action'=>'cancellation_readiness','server'=>'server-A'])===['ready'=>true],'runtime advisory accepts schema without requiring private proof');
    ok($developer->run(['action'=>'cancellation_readiness','server'=>'server-A'])===['ready'=>true,'diagnostic'=>'RUNTIME_READY','accreditation'=>'DEFERRED'],'developer readiness is not an accreditation');
    $scope=['edition_id'=>'2027:01:ACO','request_id'=>str_repeat('a',32),'actor'=>'secretaria'];
    $admission=(new ReflectionClass(Cur010HmacEconomics::class))->getMethod('marker');
    ok(!$admission->invoke($owner,$scope),'PAY rejects absent auxiliary marker');
    $web->marker=str_repeat('b',32);ok(!$admission->invoke($owner,$scope),'PAY rejects foreign auxiliary marker');
    $web->marker=$scope['request_id'];ok($admission->invoke($owner,$scope),'PAY accepts exact marker with compatible physical schema without private proof');
    $web->duplicateEdition=true;ok(!$admission->invoke($owner,$scope),'duplicate parent rows cannot pass exact marker despite original primary key');$web->duplicateEdition=false;
    // Real gate logic, no actual operation or environment changed.
    $child=['action'=>'child_ready','scope'=>$scope,'lease'=>['server'=>'server-A','connection'=>'42'],'args'=>['owners'=>['ORDINARY']]];
    $authorized=new Cur010HmacEconomics($sif,$web,'secretaria',['FAC044_READ','FAC044_WRITE']);
    $expect=static function(Closure $f,string $reason):void {
        try {$f();} catch (DomainException $e) {ok($e->getMessage()===$reason,$reason);return;}
        throw new LogicException('Expected '.$reason);
    };
    $expect(fn()=>$owner->run($child),'CUR010_OWNER_PAY_FAC044_ACL');
    $expect(fn()=>$authorized->run($child),'CUR010_OWNER_PAY_FAC044_DISABLED');
    foreach (['SIF_PENDING_REFUNDS_DEV','SIF_PENDING_REFUNDS_WRITE_DEV','SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV'] as $flag) putenv($flag.'=1');
    $expect(fn()=>$authorized->run($child),'CUR010_OWNER_WEB_CHILD_SCHEMA');
    $web->childTables=true;
    ok($authorized->run($child)===['ready'=>true],'ordinary child uses PAY owner flags without specialist journal');
    $child['args']['owners']=['REGAL'];
    $expect(fn()=>$authorized->run($child),'CUR010_OWNER_PAY_SPECIALIST_SCHEMA');
    $sif->specialApproval=true;
    ok($authorized->run($child)===['ready'=>true],'specialist ready with real required tables and roles');
    $child['args']['owners']=['ORDINARY','PACK','GRUP','USOC','REGAL'];
    ok($authorized->run($child)===['ready'=>true],'mixed children use same signed readiness');
    $child['args']['owners']=['CERTIFICATE_REVIEW'];
    $expect(fn()=>$authorized->run($child),'CUR010_ECONOMIC_SCOPE');
    $child['args']['owners']=['ORDINARY'];$web->marker=null;
    $expect(fn()=>$authorized->run($child),'CUR010_ADMISSION_LOST');
    $web->marker=$scope['request_id'];
    $web->childTables=false;
    $web->schemaReady=false;ok(!$admission->invoke($owner,$scope),'PAY rejects incompatible physical schema');
    $web->marker=null;
    $check=['action'=>'admission_readiness','scope'=>$scope,'lease'=>['server'=>'server-A','connection'=>'42'],'args'=>[]];
    ok($owner->run($check)===['ready'=>false],'admission denies incompatible physical schema before marker');
    $web->schemaReady=true;
    ok($owner->run($check)===['ready'=>true],'scoped admission accepts compatible schema without evidence');
    $sif->owner='7';denied(fn()=>$owner->run($check),'admission still denies lost lease');$sif->owner='42';
    $p=['action'=>'ingress','scope'=>$scope,'lease'=>['server'=>'server-A','connection'=>'42'],'args'=>[]];
    ok($owner->run($p)===['available'=>true],'actual external edition and request locks may authorize economic read');
    $m=['operation_id'=>str_repeat('b',32),'event_uuid'=>'12345678-1234-1234-1234-123456789abc','actor'=>'secretaria',
        'edition_id'=>'2027:01:ACO','year'=>'2027','month'=>'01','course_code'=>'ACO','previous_state'=>'ACTIU',
        'target_state'=>'ANUL·LAT','reason'=>'CURS ANUL·LAT','children'=>[]];
    $m['digest']=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));
    $sif->roots=[['METADATA_JSON'=>EditionCancellationManifestRepository::metadata($m),'ACTION'=>'CUR010_CANCEL_PREPARE',
        'RESULT'=>'PREPARED','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'ACO','PRODUCT_EDITION'=>$m['edition_id'],
        'UUID_EDITION_EVENT'=>$m['event_uuid'],'CORRELATION_ID'=>$m['operation_id'],'ACTOR_ID'=>$m['actor'],
        'STATUS_BEFORE'=>'ACTIU','STATUS_AFTER'=>'ACTIU','SNAPSHOT_AFTER_HASH'=>$m['digest'],'SNAPSHOT_BEFORE_HASH'=>str_repeat('c',64),'AFFECTED_OPERATION_COUNT'=>0]];
    try {$owner->run($p);throw new LogicException('Unresolved root admitted');}
    catch (DomainException $e) {ok($e->getCode()===409&&$e->getMessage()==='CUR010_ADMISSION_BUSY','unresolved durable root remains blocked as conflict');}
    $lookup=$p;$lookup['action']='lookup';$lookup['scope']['request_id']=$m['operation_id'];
    ok($owner->run($lookup)['root']['manifest']===$m,'exact original lookup works under real canonical spelling');
    $alias=$lookup;$alias['scope']['edition_id']='2027:01:aco';
    $expect(fn()=>$owner->run($alias),'CUR010_EDITION_IDENTITY_UNVERIFIED');
    $web->canonical=['ACO','aco'];$expect(fn()=>$owner->run($lookup),'CUR010_EDITION_IDENTITY_UNVERIFIED');$web->canonical=['ACO'];
    $badRoot=$lookup;$badRoot['scope']['edition_id']='2027:01:OTHER';$web->canonical=['OTHER'];
    $expect(fn()=>$owner->run($badRoot),'CUR010_ROOT_IDENTITY_UNVERIFIED');$web->canonical=['ACO'];
    $missing=$lookup;$missing['scope']['request_id']=str_repeat('d',32);
    ok($owner->run($missing)===['root'=>null],'a different reference cannot claim the existing root');
    $sif->roots=[];
    $sif->owner='7';denied(fn()=>$owner->run($p),'lost lock refused');$sif->owner='42';
    $bad=$p;$bad['scope']['actor']='other';denied(fn()=>$owner->run($bad),'actor forgery refused');
    denied(fn()=>$owner->run(['action'=>'execute','command'=>[]]),'whole browser command refused');
    denied(fn()=>$owner->run(['action'=>'callback_proof','meta'=>[],'claim'=>true]),'reverse callback removed');
    putenv('SIF_ENV=production');denied(fn()=>$owner->run($p),'PROD refused');putenv('SIF_ENV=development');
    foreach (['PACK','GRUP','USOC','REGAL'] as $name) ok((new Cur010NativeEconomics($name,'secretaria'))->owner()===$name,'economic owner '.$name);
    denied(fn()=>new Cur010NativeEconomics('ORDINARY','secretaria'),'no generic specialist fallback');
    ok(EditionCancellationManifestRepository::editionLock($scope['edition_id'])==='cur010:'.substr(hash('sha256','edition:'.$scope['edition_id']),0,56),'same lock namespace');
    $src=file_get_contents(__DIR__.'/../src/Service/Cur010HmacEconomics.php');
    $native=file_get_contents(__DIR__.'/../src/Service/Cur010NativeEconomics.php');
    ok(!str_contains($src,'Cur010PhpAdmissionReadiness::qualified(')&&!str_contains($native,'Cur010PhpAdmissionReadiness::qualified('),'no proof-dependent gate in HMAC or specialist owner');
    ok(!str_contains($src,'IntranetCourseStateManager')&&!str_contains($src,'curl_init')&&!str_contains($native,'UPDATE inscripcions')
        &&!str_contains($native,'EnrollmentCancellationRuntime::withdrawal'),'PAY has no academic writer or reverse transport');
    $local=file_get_contents(__DIR__.'/../../intranet/app/Cur010NativeAcademicWriter.php');
    ok(str_contains($local,'UPDATE inscripcions')&&str_contains($local,'EnrollmentCancellationRuntime::withdrawal')
        &&!str_contains($local,'cur010_specialist_approval')&&!str_contains($local,'SET PAGAMENT'),'INTRA owns academic writer only');
    $canRead=(new ReflectionClass(Cur010HmacEconomics::class))->getMethod('ordinaryLinkCandidate');
    $block=[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>'secretaria']];
    $applied=['STATE'=>'ECONOMIC_FISCAL_APPLIED'];
    ok($canRead->invoke(null,'0',null,[],'secretaria'),'ordinary fresh preflight');
    ok(!$canRead->invoke(null,'0',$applied,$block,'secretaria'),'active row with blocked link is not fresh');
    ok($canRead->invoke(null,'X',$applied,[],'secretaria'),'WEB committed before PAY block can recover original case');
    ok($canRead->invoke(null,'X',$applied,$block,'secretaria'),'existing exact block permits original readback');
    ok(!$canRead->invoke(null,'X',null,[],'secretaria'),'X without durable case is not authority');
    ok(!$canRead->invoke(null,'X',['STATE'=>'DECISION_REQUIRED'],[],'secretaria'),'X without economic approval is not authority');
    ok(!$canRead->invoke(null,'X',$applied,$block,'other'),'different actor block denied');
    echo "CUR010 economic HMAC offline contract PASS\n";
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
