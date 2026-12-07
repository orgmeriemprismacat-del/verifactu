<?php
declare(strict_types=1);
// UC087 additions are PREPARED ONLY; native PHP execution remains deferred.

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Service\SensitiveDiscountPendingCommercialStager;

if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/UuidGenerator.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require_once __DIR__.'/../src/Database/CommercialOperationPartyDocumentCapacityGuard.php';
require __DIR__.'/../src/Repository/CommercialOperationRepository.php';
require __DIR__.'/../src/Repository/CommercialOperationPartyRepository.php';
require __DIR__.'/../src/Service/SensitiveDiscountPendingReceiptIntegrity.php';
require __DIR__.'/../src/Service/SensitiveDiscountPendingCommercialStager.php';

const REQUEST_HASH='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const QUOTE_HASH='bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

final class Uc020bStageFakeDb extends PDO {
    public bool $active=false,$locked=false,$failBegin=false,$failCommit=false;
    public ?string $commitFailure=null;
    public bool $throwRelease=false;
    public bool $throwOnFetch=false,$throwOnFetchAll=false;
    public string $schema;
    public array $student,$receipt,$operations=[],$parties=[];
    public array $documentColumns=[];
    public array $partyDocumentColumns=[['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>30,
        'IS_NULLABLE'=>'YES','EXTRA'=>'']];
    public int $capacityReads=0;
    public array $engine=[
        ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
        ['TABLE_NAME'=>'uc020b_pending_enrollment_request','ENGINE'=>'InnoDB']
    ];
    public array $queries=[];
    private array $snapshot=[];
    public int $commits=0,$rollbacks=0;
    public function __construct(string $side){
        $this->schema=$side==='SIF'?'sif_dev':'web_dev';
        $this->student=['ID'=>712,'ANY'=>2026,'MES'=>'O1','CURS'=>'COURSE_A',
            'NOM'=>'Alumne','COGNOMS'=>'Prova','DNI'=>'12345678Z',
            'CORREU'=>'student@example.com','POBLACIO'=>'Barcelona','TELEFON'=>'600000000',
            'A_PAGAR'=>'80.00','IDPAG'=>901,'PAGAMENT'=>'0.00','FRACCIONAT'=>0,'TIPUS_DESC'=>5,
            'VALID_DESC'=>0,'USUARI'=>0];
        $key='uc107:reg:'.substr(hash('sha256',json_encode(
            ['web_dev','12345678Z','COURSE_A',2026,'O1'],
            JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),0,54);
        $fingerprint=hash('sha256',json_encode([
            'academic_lock'=>$key,'request_hash'=>REQUEST_HASH,
            'course'=>'COURSE_A','year'=>2026,'edition'=>'O1',
            'type'=>5,'gross'=>'100.00','net'=>'80.00','idpag'=>901,
        ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $this->receipt=['REQUEST_HASH'=>REQUEST_HASH,
            'ACADEMIC_KEY'=>$key,'ID_INSC'=>712,
            'QUOTE_FINGERPRINT'=>$fingerprint,'DISCOUNT_TYPE'=>5,
            'GROSS_AMOUNT'=>'100.00','NET_AMOUNT'=>'80.00'];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{
        if($this->failBegin)return false;
        if($this->active)throw new LogicException('Nested fake');
        $this->snapshot=[$this->operations,$this->parties];$this->active=true;return true;
    }
    public function commit():bool{
        if($this->commitFailure==='before')throw new PDOException('SYNTHETIC_COMMIT_BEFORE');
        if($this->failCommit)return false;
        $this->active=false;++$this->commits;
        if($this->commitFailure==='after')throw new PDOException('SYNTHETIC_COMMIT_AFTER');
        return true;
    }
    public function rollBack():bool{
        [$this->operations,$this->parties]=$this->snapshot;
        $this->active=false;++$this->rollbacks;return true;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        return new Uc020bStageFakeStmt($this,$query);
    }
}
final class Uc020bStageFakeStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Uc020bStageFakeDb $db,private string $sql){
        $this->sql=preg_replace('/\s+/', ' ', $sql);
    }
    // The consolidated commercial repository distinguishes no row from SQL
    // failure. Synthetic statements must model the native PDO SQLSTATE too.
    public function errorCode():?string{return '00000';}
    public function errorInfo():array{return ['00000',null,null];}
    public function closeCursor():bool{return true;}
    public function execute(?array $params=null):bool{
        $p=$params??[];$this->rows=[];
        if(str_contains($this->sql,'SELECT DATABASE()'))$this->rows=[['schema_name'=>$this->db->schema]];
        elseif(str_contains($this->sql,'information_schema.TABLES'))$this->rows=$this->db->engine;
        elseif(str_contains($this->sql,'information_schema.COLUMNS')){
            if(str_contains($this->sql,"TABLE_NAME = 'commercial_operation_party'")){
                ++$this->db->capacityReads;$this->rows=$this->db->partyDocumentColumns;
            }else{$this->rows=$this->db->documentColumns;}
        }
        elseif(str_contains($this->sql,'GET_LOCK(')){$this->db->locked=true;$this->rows=[['acquired'=>1]];}
        elseif(str_contains($this->sql,'RELEASE_LOCK(')){
            if($this->db->throwRelease)throw new PDOException('SYNTHETIC_RELEASE');
            $this->db->locked=false;$this->rows=[['released'=>1]];
        }
        elseif(str_contains($this->sql,'FROM inscripcions WHERE ID=')){
            $student=$this->db->student;
            if(!str_contains($this->sql,'TIPUS_DOCUMENT'))unset($student['TIPUS_DOCUMENT'],$student['PAIS_EMISSOR_DOCUMENT']);
            $this->rows=$p[0]===712?[$student]:[];
        }
        elseif(str_contains($this->sql,'FROM uc020b_pending_enrollment_request'))$this->rows=$p[0]===712?[$this->db->receipt]:[];
        elseif(str_contains($this->sql,'FROM commercial_operation_party WHERE')) {
            $this->rows=array_values(array_filter($this->db->parties,
                static fn(array $row):bool =>
                    $row['UUID_OPERATION']===$p[0]
                    &&$row['PARTY_KEY']===$p[1]
                    &&$row['PARTY_ROLE']===$p[2]));
        } elseif(str_contains($this->sql,'FROM commercial_operation WHERE IDEMPOTENCY_KEY')) {
            $this->rows=array_values(array_filter($this->db->operations,
                static fn(array $row):bool=>$row['IDEMPOTENCY_KEY']===$p[0]));
        } elseif(str_contains($this->sql,'FROM commercial_operation WHERE SOURCE_TYPE')) {
            $this->rows=array_values(array_filter($this->db->operations,
                static fn(array $row):bool=>$row['SOURCE_TYPE']===$p[0]
                    &&$row['SOURCE_ID']===$p[1]));
        } elseif(str_starts_with($this->sql,'INSERT INTO commercial_operation_party')) {
            if(!$this->db->inTransaction())throw new LogicException('SIF participant INSERT outside transaction');
            $columns=['UUID_OPERATION','PARTY_KEY','PARTY_ROLE','LEGACY_PERSON_ID',
                'NIF_CIF','NOM_RAO','EMAIL','PRODUCT_CODE','PRODUCT_EDITION',
                'LINE_AMOUNT','SNAPSHOT_JSON'];
            if(count($columns)!==count($p))throw new LogicException('Wrong SIF party INSERT arity');
            $this->db->parties[]=array_combine($columns,$p);
        } elseif(str_starts_with($this->sql,'INSERT INTO commercial_operation (')) {
            if(!$this->db->inTransaction())throw new LogicException('SIF operation INSERT outside transaction');
            $columns=['UUID_OPERATION','IDEMPOTENCY_KEY','OPERATION_TYPE','SOURCE_CHANNEL',
                'SOURCE_TYPE','SOURCE_ID','PRODUCT_TYPE','PRODUCT_CODE','PRODUCT_EDITION',
                'CLASSIFICATION','CLASSIFICATION_REASON','STATUS','CURRENCY','GROSS_AMOUNT',
                'DISCOUNT_AMOUNT','NET_AMOUNT','PRICE_SNAPSHOT_JSON','CAPACITY_SNAPSHOT_JSON',
                'TAX_SNAPSHOT_JSON','EXPIRES_AT','CREATED_BY'];
            if(count($columns)!==count($p))throw new LogicException('Wrong SIF operation INSERT arity');
            $row=array_combine($columns,$p);
            $row['UUID_INTENT']=null;$row['UUID_PAYMENT']=null;$row['UUID_FACTURA']=null;
            $this->db->operations[]=$row;
        } else throw new LogicException('Unexpected stage SQL '.substr($this->sql,0,120));
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if ($this->db->throwOnFetch) throw new PDOException('STAGE_FETCH_FAILED');
        return $this->rows[0]??false;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if ($this->db->throwOnFetchAll) throw new PDOException('STAGE_FETCH_ALL_FAILED');
        return $this->rows;
    }
}
function policy():array {
    return [
        'roles'=>['WEB_PENDING_OPERATOR'],'type_products'=>['5'=>['COURSE_A']],
        'operation_type'=>'CURS_DOCUMENT_PENDENT',
        'classification'=>'AWAITING_REVIEW',
        'classification_reason'=>'DOCUMENT_NOT_REVIEWED',
        'pending_status'=>'PENDING_VALIDATION','beneficiary_role'=>'BENEFICIARY',
    ];
}
function service(?array $p=null):SensitiveDiscountPendingCommercialStager{
    return new SensitiveDiscountPendingCommercialStager($p??policy(),new UuidGenerator(),
        new CommercialOperationRepository(),new CommercialOperationPartyRepository());
}
$passed=0;$failed=0;
function ok(bool $good,string $name):void{
    global $passed,$failed;
    if($good){++$passed;echo '[PASS] '.$name.PHP_EOL;}
    else{++$failed;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}
}
function rejected(int $status,callable $fn,string $name):void{
    try{$fn();ok(false,$name);}
    catch(SifException $e){ok($e->getCode()===$status,$name);}
    catch(Throwable $e){ok(false,$name.' unexpected '.$e::class);}
}
function fixtures():array{return [new Uc020bStageFakeDb('SIF'),new Uc020bStageFakeDb('WEB')];}
function run(array $both,string $hash=REQUEST_HASH,string $actor='web-server',array $roles=['WEB_PENDING_OPERATOR']):array{
    return service()->stage($both[0],$both[1],$actor,$roles,712,$hash);
}
$db=fixtures();$first=run($db);
ok($first['id_insc']===712&&$first['idempotency_reused']===false,'stages WEB pending enrollment into SIF');
ok(count($db[0]->operations)===1&&count($db[0]->parties)===1,'one operation and one beneficiary');
ok($db[0]->commits===1&&$db[1]->commits===1,'both transactions committed');
ok(!$db[0]->active&&!$db[1]->active&&!$db[0]->locked,'locks and transactions closed');
ok($first['payment_enabled']===false&&$first['fiscal_authorized']===false&&$first['sif_case_created']===false,'never grants payment fiscal or evidence case');
$row=$db[0]->operations[0];
ok($row['SOURCE_TYPE']==='INSCRIPCIO'&&$row['STATUS']==='PENDING_VALIDATION','source and pending state bound');
ok($row['GROSS_AMOUNT']==='100.00'&&$row['DISCOUNT_AMOUNT']==='20.00'&&$row['NET_AMOUNT']==='80.00','exact WEB receipt commercial amounts');
ok(!str_contains($row['PRICE_SNAPSHOT_JSON'],'student@example.com'),'price snapshot excludes person email');
ok($db[0]->parties[0]['PARTY_ROLE']==='BENEFICIARY'&&$db[0]->parties[0]['PARTY_KEY']==='INSCRIPCIO:712','beneficiary join key is stable');
$again=run($db);
ok($again['idempotency_reused']===true&&$again['uuid_operation']===$first['uuid_operation'],'identical SIF operation reused');
$db[0]->operations[0]['CURRENCY']='USD';
rejected(409,fn()=>run($db),'replay rejects changed currency');
$db[0]->operations[0]['CURRENCY']='EUR';
$db[0]->operations[0]['DISCOUNT_AMOUNT']='19.99';
rejected(409,fn()=>run($db),'replay rejects changed discount amount');
$db[0]->operations[0]['DISCOUNT_AMOUNT']='20.00';
ok(count($db[0]->operations)===1&&count($db[0]->parties)===1,'replay does not duplicate rows');
$db=fixtures();$db[1]->student['FRACCIONAT']=1;
$db[1]->receipt['QUOTE_FINGERPRINT']=hash('sha256',json_encode([
    'academic_lock'=>$db[1]->receipt['ACADEMIC_KEY'],'request_hash'=>REQUEST_HASH,
    'course'=>'COURSE_A','year'=>2026,'edition'=>'O1','type'=>5,
    'gross'=>'100.00','net'=>'80.00','idpag'=>901,'fractionated'=>1
],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
$fractionStage=run($db);
$fractionPrice=json_decode($db[0]->operations[0]['PRICE_SNAPSHOT_JSON'],true);
ok($fractionStage['payment_enabled']===false && $fractionStage['fiscal_authorized']===false
    && ($fractionPrice['fractionated']??null)===true,
    'SIF stage keeps installment request without giving fiscal/payment authority');
$db[1]->student['FRACCIONAT']=0;
rejected(409,fn()=>run($db),'SIF stage detects changed installment preference');
$db=fixtures();rejected(403,fn()=>run($db,REQUEST_HASH,'web-server',['SECRETARIA']),'unapproved stage role denied');
$db=fixtures();rejected(422,fn()=>run($db,'bad'),'invalid receipt digest denied');
$db=fixtures();$db[0]->schema='factures';rejected(503,fn()=>run($db),'wrong SIF schema cannot stage');
$db=fixtures();$db[1]->schema='gestio';rejected(503,fn()=>run($db),'production WEB schema cannot stage');
$db=fixtures();$db[1]->engine[0]['ENGINE']='MyISAM';rejected(503,fn()=>run($db),'nontransactional WEB enrollment denied');
$db=fixtures();$db[0]->throwOnFetch=true;
rejected(503,fn()=>run($db),'SIF schema fetch PDOException fails closed');
ok($db[0]->operations===[]&&$db[0]->parties===[],'failed SIF fetch has no writes');
$db=fixtures();$db[1]->throwOnFetchAll=true;
rejected(503,fn()=>run($db),'WEB schema fetchAll PDOException fails closed');
ok($db[0]->operations===[]&&$db[0]->parties===[],'failed WEB fetchAll has no SIF writes');
$db=fixtures();$db[1]->student['IDPAG']=123;rejected(409,fn()=>run($db),'reserved IDPAG not staged');
$db=fixtures();$db[1]->student['PAGAMENT']='5.00';rejected(409,fn()=>run($db),'existing WEB payment not staged');
$db=fixtures();$db[1]->student['VALID_DESC']=1;rejected(409,fn()=>run($db),'already approved WEB enrollment not staged');
$db=fixtures();$db[1]->receipt['REQUEST_HASH']=str_repeat('0',64);rejected(409,fn()=>run($db),'receipt from another browser capability denied');
$db=fixtures();$db[1]->receipt['QUOTE_FINGERPRINT']='bad';rejected(409,fn()=>run($db),'missing price snapshot hash denied');
$db=fixtures();$db[1]->receipt['QUOTE_FINGERPRINT']=str_repeat('d',64);
rejected(409,fn()=>run($db),'valid-looking but corrupted WEB quote hash rejected');
$db=fixtures();$db[1]->receipt['ACADEMIC_KEY']='uc107:reg:'.str_repeat('d',54);
rejected(409,fn()=>run($db),'academic key must match WEB identity');
$db=fixtures();$db[1]->student['DNI']='87654321Z';
rejected(409,fn()=>run($db),'identity mutation no longer matches immutable academic receipt');
$db=fixtures();$db[1]->student['TIPUS_DESC']=8;rejected(409,fn()=>run($db),'unapproved documentary category denied');
$db=fixtures();$db[1]->student['A_PAGAR']='79.99';rejected(409,fn()=>run($db),'WEB amount drift blocked');
$db=fixtures();$db[1]->student['CORREU']='bad';rejected(409,fn()=>run($db),'invalid beneficiary email blocked');
$db=fixtures();$db[1]->failBegin=true;rejected(503,fn()=>run($db),'WEB read BEGIN false blocks');
$db=fixtures();$db[0]->failBegin=true;rejected(503,fn()=>run($db),'SIF stage BEGIN false blocks');
$db=fixtures();$db[0]->failCommit=true;rejected(409,fn()=>run($db),'SIF stage COMMIT false not acknowledged');
ok(count($db[0]->operations)===0&&!$db[0]->active,'SIF commit false rolled back operation');
$db=fixtures();$db[1]->failCommit=true;rejected(409,fn()=>run($db),'WEB read COMMIT false not acknowledged');
ok(count($db[0]->operations)===1&&count($db[0]->parties)===1,'WEB read commit failure does not erase committed SIF case');
$db=fixtures();$db[0]->operations[]=['UUID_OPERATION'=>'other','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712','IDEMPOTENCY_KEY'=>'another'];
rejected(409,fn()=>run($db),'another SIF commercial operation already covers enrollment');
$allCourses=policy();$allCourses['type_products']['5']=['TOTS'];
$db=fixtures();
$universal=service($allCourses)->stage($db[0],$db[1],'web-server',['WEB_PENDING_OPERATOR'],712,REQUEST_HASH);
ok($universal['status']==='PENDING_VALIDATION'&&!$universal['payment_enabled'],
    'all-course TOTS policy stages valid WEB receipt without fiscal entitlement');
rejected(503,fn()=>service([]),'missing explicit staging policy denied');
$unsafe=policy();$unsafe['classification']='BILLABLE';
rejected(503,fn()=>service($unsafe),'fiscal BILLABLE staging policy denied');
$unsafe=policy();$unsafe['pending_status']='READY_FOR_PAYMENT';
rejected(503,fn()=>service($unsafe),'payment ready staging policy denied');
foreach (['REJECTED','CANCELLED','FAILED','PENDING_PAYMENT','PENDING_REVIEW'] as $unapproved) {
    $unsafe=policy();$unsafe['pending_status']=$unapproved;
    rejected(503,fn()=>service($unsafe),'noncanonical stage policy '.$unapproved.' denied');
}
foreach([0,1] as $side){
    foreach(['before','after'] as $phase){
        $db=fixtures();$db[$side]->commitFailure=$phase;
        rejected(409,fn()=>run($db),'staging COMMIT exception on either database requires reconciliation');
        $durable=$side===1||$phase==='after';
        ok(count($db[0]->operations)===($durable?1:0),'staging retains exact SIF durable outcome');
        ok(!$db[0]->active&&!$db[1]->active&&!$db[0]->locked,'uncertain staging releases local locks and transactions');
        $db[$side]->commitFailure=null;
        $recovered=run($db);
        ok($recovered['idempotency_reused']===$durable&&count($db[0]->operations)===1&&count($db[0]->parties)===1,
            'same staging key recovers without second operation or beneficiary');
    }
}
$db=fixtures();$db[0]->throwRelease=true;
rejected(409,fn()=>run($db),'staging lock release exception after commit requires reconciliation');
ok(count($db[0]->operations)===1&&count($db[0]->parties)===1,'release failure preserves durable SIF operation');
$db[0]->throwRelease=false;
ok(run($db)['idempotency_reused']===true&&count($db[0]->operations)===1,'release failure recovers exact staging request');

function typedStageFixtures(string $number='ABCDEFGHIJKLMNOPQRSTUVWXY12345'):array{
    $db=fixtures();
    $db[1]->documentColumns=[['COLUMN_NAME'=>'TIPUS_DOCUMENT'],['COLUMN_NAME'=>'PAIS_EMISSOR_DOCUMENT']];
    $db[1]->student['DNI']=$number;
    $db[1]->student['TIPUS_DOCUMENT']='PASSAPORT';
    $db[1]->student['PAIS_EMISSOR_DOCUMENT']='FR';
    $key='uc107:reg:'.substr(hash('sha256',json_encode(['web_dev',$number,'COURSE_A',2026,'O1'],
        JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),0,54);
    $db[1]->receipt['ACADEMIC_KEY']=$key;
    $db[1]->receipt['QUOTE_FINGERPRINT']=hash('sha256',json_encode([
        'academic_lock'=>$key,'request_hash'=>REQUEST_HASH,'course'=>'COURSE_A',
        'year'=>2026,'edition'=>'O1','type'=>5,'gross'=>'100.00','net'=>'80.00','idpag'=>901,
        'academic_document'=>['number'=>$number,'type'=>'PASSAPORT','country'=>'FR'],
    ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    return $db;
}
$db=typedStageFixtures();$typed=run($db);
ok(!$typed['payment_enabled']&&!$typed['fiscal_authorized']
    &&$db[0]->parties[0]['PARTY_ROLE']==='BENEFICIARY'
    &&$db[0]->parties[0]['NIF_CIF']==='ABCDEFGHIJKLMNOPQRSTUVWXY12345',
    'typed30 stores the complete academic document without changing the configured role or fiscal authority');
$capacityBefore=$db[0]->capacityReads;$db[0]->partyDocumentColumns=[];
ok(run($db)['idempotency_reused']&&$db[0]->capacityReads===$capacityBefore
    &&count($db[0]->operations)===1&&count($db[0]->parties)===1,
    'complete typed replay does not require new physical capacity or rows');
$db[0]->parties=[];$db[0]->partyDocumentColumns=[['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>20,
    'IS_NULLABLE'=>'YES','EXTRA'=>'']];
rejected(409,fn()=>run($db),'missing academic beneficiary still requires full actual capacity');
ok(count($db[0]->operations)===1&&$db[0]->parties===[],
    'incomplete replay cannot insert a truncated academic beneficiary');
$db=typedStageFixtures();$db[0]->partyDocumentColumns[0]['CHARACTER_MAXIMUM_LENGTH']=20;
rejected(409,fn()=>run($db),'schema20 refuses a new typed30 operation');
ok($db[0]->operations===[]&&$db[0]->parties===[]
    &&!array_filter($db[0]->queries,static fn(string $sql):bool=>str_starts_with($sql,'INSERT INTO commercial_operation')),
    'physical capacity failure occurs before the first operation INSERT');
$db=typedStageFixtures('AB1');ok(run($db)['status']==='PENDING_VALIDATION','typed3 reaches the same nonpayable stage');
foreach(['PAYER','BILLING_RECIPIENT'] as $role){
    $db=typedStageFixtures();$unsafe=policy();$unsafe['beneficiary_role']=$role;
    rejected(422,fn()=>service($unsafe)->stage($db[0],$db[1],'web-server',['WEB_PENDING_OPERATOR'],712,REQUEST_HASH),
        'fiscal role cannot borrow academic capacity '.$role);
    ok($db[0]->operations===[]&&$db[0]->parties===[],'fiscal-role rejection has no commercial writes');
}
$db=typedStageFixtures();$db[1]->documentColumns=[['COLUMN_NAME'=>'TIPUS_DOCUMENT']];
rejected(503,fn()=>run($db),'partial WEB document schema refuses typed transport');
$db=typedStageFixtures();$db[1]->student['PAIS_EMISSOR_DOCUMENT']='DE';
rejected(409,fn()=>run($db),'typed issuer change cannot reuse original pending receipt');
$db=fixtures();$db[1]->documentColumns=[['COLUMN_NAME'=>'TIPUS_DOCUMENT'],['COLUMN_NAME'=>'PAIS_EMISSOR_DOCUMENT']];
$db[1]->student['TIPUS_DOCUMENT']='DNI';$db[1]->student['PAIS_EMISSOR_DOCUMENT']='ES';
rejected(409,fn()=>run($db),'typed row cannot use the old pending fingerprint');
echo 'UC020b WEB to SIF stager: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed?1:0);
