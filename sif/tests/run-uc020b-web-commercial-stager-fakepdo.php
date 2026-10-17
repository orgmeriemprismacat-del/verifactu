<?php
declare(strict_types=1);

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Service\SensitiveDiscountPendingCommercialStager;

if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/UuidGenerator.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Repository/CommercialOperationRepository.php';
require __DIR__.'/../src/Repository/CommercialOperationPartyRepository.php';
require __DIR__.'/../src/Service/SensitiveDiscountPendingCommercialStager.php';

const REQUEST_HASH='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const QUOTE_HASH='bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

final class Uc020bStageFakeDb extends PDO {
    public bool $active=false,$locked=false,$failBegin=false,$failCommit=false;
    public string $schema;
    public array $student,$receipt,$operations=[],$parties=[];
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
            'A_PAGAR'=>'80.00','IDPAG'=>0,'PAGAMENT'=>'0.00','TIPUS_DESC'=>5,
            'VALID_DESC'=>0,'USUARI'=>0];
        $this->receipt=['REQUEST_HASH'=>REQUEST_HASH,
            'ACADEMIC_KEY'=>'uc107:reg:'.str_repeat('c',54),'ID_INSC'=>712,
            'QUOTE_FINGERPRINT'=>QUOTE_HASH,'DISCOUNT_TYPE'=>5,
            'GROSS_AMOUNT'=>'100.00','NET_AMOUNT'=>'80.00'];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{
        if($this->failBegin)return false;
        if($this->active)throw new LogicException('Nested fake');
        $this->snapshot=[$this->operations,$this->parties];$this->active=true;return true;
    }
    public function commit():bool{
        if($this->failCommit)return false;
        $this->active=false;++$this->commits;return true;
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
    public function __construct(private Uc020bStageFakeDb $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $p=$params??[];$this->rows=[];
        if(str_contains($this->sql,'SELECT DATABASE()'))$this->rows=[['schema_name'=>$this->db->schema]];
        elseif(str_contains($this->sql,'information_schema.TABLES'))$this->rows=$this->db->engine;
        elseif(str_contains($this->sql,'GET_LOCK(')){$this->db->locked=true;$this->rows=[['acquired'=>1]];}
        elseif(str_contains($this->sql,'RELEASE_LOCK(')){$this->db->locked=false;$this->rows=[['released'=>1]];}
        elseif(str_contains($this->sql,'FROM inscripcions WHERE ID='))$this->rows=$p[0]===712?[$this->db->student]:[];
        elseif(str_contains($this->sql,'FROM uc020b_pending_enrollment_request'))$this->rows=$p[0]===712?[$this->db->receipt]:[];
        else throw new LogicException('Unexpected stage SQL '.substr($this->sql,0,120));
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        return $this->rows[0]??false;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
final class Uc020bFakeOperations extends CommercialOperationRepository {
    public function findByIdempotencyKey(PDO $db,string $key,bool $forUpdate=false):?array{
        foreach($db->operations as $row)if($row['IDEMPOTENCY_KEY']===$key)return $row;
        return null;
    }
    public function findBySource(PDO $db,string $source,string $id,bool $forUpdate=false):array{
        return array_values(array_filter($db->operations,fn($r)=>$r['SOURCE_TYPE']===$source && $r['SOURCE_ID']===$id));
    }
    public function insert(PDO $db,array $operation):array{
        if(!$db->inTransaction())throw new LogicException('Stage must insert inside SIF transaction');
        $r=[];
        foreach($operation as $key=>$value)$r[strtoupper($key)]=$value;
        $r['UUID_INTENT']=null;$r['UUID_PAYMENT']=null;$r['UUID_FACTURA']=null;
        $db->operations[]=$r;
        return ['uuid_operation'=>$operation['uuid_operation'],'status'=>$operation['status'],'idempotency_reused'=>false];
    }
}
final class Uc020bFakeParties extends CommercialOperationPartyRepository {
    public function find(PDO $db,string $uuid,string $key,string $role,bool $forUpdate=false):?array{
        foreach($db->parties as $r)if($r['UUID_OPERATION']===$uuid&&$r['PARTY_KEY']===$key&&$r['PARTY_ROLE']===$role)return $r;
        return null;
    }
    public function insert(PDO $db,array $party):array{
        if(!$db->inTransaction())throw new LogicException('Participant insert must be transactional');
        $r=[];
        foreach($party as $key=>$value)$r[strtoupper($key)]=$value;
        $db->parties[]=$r;
        return ['uuid_operation'=>$party['uuid_operation'],'party_key'=>$party['party_key'],'party_role'=>$party['party_role']];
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
        new Uc020bFakeOperations(),new Uc020bFakeParties());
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
ok(count($db[0]->operations)===1&&count($db[0]->parties)===1,'replay does not duplicate rows');
$db=fixtures();rejected(403,fn()=>run($db,REQUEST_HASH,'web-server',['SECRETARIA']),'unapproved stage role denied');
$db=fixtures();rejected(422,fn()=>run($db,'bad'),'invalid receipt digest denied');
$db=fixtures();$db[0]->schema='factures';rejected(503,fn()=>run($db),'wrong SIF schema cannot stage');
$db=fixtures();$db[1]->schema='gestio';rejected(503,fn()=>run($db),'production WEB schema cannot stage');
$db=fixtures();$db[1]->engine[0]['ENGINE']='MyISAM';rejected(503,fn()=>run($db),'nontransactional WEB enrollment denied');
$db=fixtures();$db[1]->student['IDPAG']=123;rejected(409,fn()=>run($db),'reserved IDPAG not staged');
$db=fixtures();$db[1]->student['PAGAMENT']='5.00';rejected(409,fn()=>run($db),'existing WEB payment not staged');
$db=fixtures();$db[1]->student['VALID_DESC']=1;rejected(409,fn()=>run($db),'already approved WEB enrollment not staged');
$db=fixtures();$db[1]->receipt['REQUEST_HASH']=str_repeat('0',64);rejected(409,fn()=>run($db),'receipt from another browser capability denied');
$db=fixtures();$db[1]->receipt['QUOTE_FINGERPRINT']='bad';rejected(409,fn()=>run($db),'missing price snapshot hash denied');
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
rejected(503,fn()=>service([]),'missing explicit staging policy denied');
echo 'UC020b WEB to SIF stager: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed?1:0);
