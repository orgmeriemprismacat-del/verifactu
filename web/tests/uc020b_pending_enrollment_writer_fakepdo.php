<?php

declare(strict_types=1);

require __DIR__.'/../inc/UC020bPendingEnrollmentWriter.php';

final class Uc020bPendingWriterFakeDb extends PDO
{
    public bool $active=false,$locked=false,$failInsert=false,$failReceipt=false,$failBegin=false,$failCommit=false,$failRelease=false,$failLock=false;
    public string $schema='web_dev';
    public array $engines=[['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],['TABLE_NAME'=>'uc020b_pending_enrollment_request','ENGINE'=>'InnoDB']];
    public array $informacio=[['TITOL'=>'Curso','TIPUS_CURS'=>'C']];
    public array $courses=[['ID_PREU'=>10,'HORES'=>'20']];
    public array $prices=[['IMPORT'=>'100.00']];
    public array $discounts=[['PREU'=>'80.00']];
    public array $enrollments=[],$receipts=[],$queries=[];
    public int $commits=0,$rollbacks=0,$inserts=0,$lastId=0;
    public ?string $emptyReadSql=null,$prepareFailureSql=null,$executeFailureSql=null,$fetchFailureSql=null;
    public ?string $readState='00000';
    public bool $throwReadState=false;
    public ?string $commitFailure=null;
    public bool $failRollback=false,$throwRollback=false;
    private array $save=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool {
        if($this->failBegin)return false;
        if($this->active)throw new RuntimeException('nested');
        $this->save=[$this->enrollments,$this->receipts,$this->lastId,$this->inserts];
        $this->active=true;return true;
    }
    public function commit():bool {
        if($this->commitFailure==='before')throw new PDOException('SYNTHETIC_COMMIT_BEFORE');
        if($this->failCommit)return false;
        ++$this->commits;$this->active=false;
        if($this->commitFailure==='after')throw new PDOException('SYNTHETIC_COMMIT_AFTER');
        return true;
    }
    public function rollBack():bool {
        if($this->throwRollback)throw new PDOException('SYNTHETIC_ROLLBACK');
        if($this->failRollback)return false;
        [$this->enrollments,$this->receipts,$this->lastId,$this->inserts]=$this->save;
        ++$this->rollbacks;$this->active=false;return true;
    }
    public function lastInsertId(?string $name=null):string|false{return (string)$this->lastId;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        if($this->prepareFailureSql!==null && str_contains($query,$this->prepareFailureSql))throw new PDOException('SYNTHETIC_PREPARE');
        return new Uc020bPendingWriterFakeStmt($this,$query);
    }
}
final class Uc020bPendingWriterFakeStmt extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc020bPendingWriterFakeDb $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $p=$params??[];$this->rows=[];$this->affected=0;
        if($this->db->executeFailureSql!==null && str_contains($this->sql,$this->db->executeFailureSql))return false;
        if(str_contains($this->sql,'SELECT DATABASE()')){
            $this->rows=[['schema_name'=>$this->db->schema]];
        } elseif(str_contains($this->sql,'GET_LOCK(')){
            $value=$this->db->failLock?0:1;
            if($value===1)$this->db->locked=true;
            $this->rows=[['acquired'=>$value]];
        } elseif(str_contains($this->sql,'RELEASE_LOCK(')){
            $value=$this->db->failRelease?0:1;
            if($value===1)$this->db->locked=false;
            $this->rows=[['released'=>$value]];
        } elseif(str_contains($this->sql,'IS_USED_LOCK')){
            $this->rows=[['owned'=>$this->db->locked?1:0]];
        } elseif(str_contains($this->sql,'information_schema.TABLES')){
            $this->rows=$this->db->engines;
        } elseif(str_contains($this->sql,'FROM informacio')){
            $this->rows=$this->db->informacio;
        } elseif(str_contains($this->sql,'FROM curs WHERE')){
            $this->rows=$this->db->courses;
        } elseif(str_contains($this->sql,'FROM preu WHERE')){
            $this->rows=$this->db->prices;
        } elseif(str_contains($this->sql,'FROM descomptes')){
            $this->rows=$this->db->discounts;
        } elseif(str_contains($this->sql,'FROM uc020b_pending_enrollment_request')){
            foreach($this->db->receipts as $receipt)if($receipt['REQUEST_HASH']===$p[0])$this->rows[]=$receipt;
        } elseif(str_contains($this->sql,'FROM inscripcions WHERE ID=?')){
            foreach($this->db->enrollments as $row)if($row['ID']===$p[0])$this->rows[]=$row;
        } elseif(str_contains($this->sql,'FROM inscripcions WHERE DNI=?')){
            foreach($this->db->enrollments as $row){
                if($row['DNI']===$p[0]&&$row['CURS']===$p[1]&&$row['ANY']===$p[2]&&$row['MES']===$p[3])$this->rows[]=['ID'=>$row['ID']];
            }
        } elseif(str_starts_with($this->sql,'INSERT INTO inscripcions')){
            if($this->db->failInsert)throw new RuntimeException('FAKE_INSERT_ENROLLMENT_FAIL');
            if(!$this->db->active||!$this->db->locked)throw new RuntimeException('Fake INSERT without academic lock and transaction');
            $this->db->lastId++;
            $this->db->enrollments[]=['ID'=>$this->db->lastId,'ANY'=>$p[0],'MES'=>$p[1],'CURS'=>$p[2],
                'NOM'=>$p[3],'COGNOMS'=>$p[4],'CORREU'=>$p[5],'DNI'=>$p[6],
                'POBLACIO'=>$p[7],'TELEFON'=>$p[8],'A_PAGAR'=>$p[9],
                'IDPAG'=>$p[10],'PAGAMENT'=>'0.00','TIPUS_DESC'=>$p[11],'VALID_DESC'=>0,
                'USUARI'=>0,'OBSERVACIONS'=>null,'COMENTARIS'=>null];
            $this->affected=1;$this->db->inserts++;
        } elseif(str_starts_with($this->sql,'INSERT INTO uc020b_pending_enrollment_request')){
            if($this->db->failReceipt)throw new RuntimeException('FAKE_INSERT_RECEIPT_FAIL');
            if(!$this->db->active||!$this->db->locked)throw new RuntimeException('Fake receipt without lock');
            $this->db->receipts[]=['REQUEST_HASH'=>$p[0],'ACADEMIC_KEY'=>$p[1],'ID_INSC'=>$p[2],
                'QUOTE_FINGERPRINT'=>$p[3],'DISCOUNT_TYPE'=>$p[4],
                'GROSS_AMOUNT'=>$p[5],'NET_AMOUNT'=>$p[6]];
            $this->affected=1;$this->db->inserts++;
        }else throw new RuntimeException('Unexpected SQL: '.substr($this->sql,0,180));
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if($this->db->fetchFailureSql!==null && str_contains($this->sql,$this->db->fetchFailureSql))throw new PDOException('SYNTHETIC_FETCH');
        if($this->db->emptyReadSql!==null && str_contains($this->sql,$this->db->emptyReadSql))return false;
        return $this->rows[0]??false;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if($this->db->fetchFailureSql!==null && str_contains($this->sql,$this->db->fetchFailureSql))throw new PDOException('SYNTHETIC_FETCH_ALL');
        if($this->db->emptyReadSql!==null && str_contains($this->sql,$this->db->emptyReadSql))return [];
        return $this->rows;
    }
    public function errorCode():?string{
        if($this->db->emptyReadSql!==null && str_contains($this->sql,$this->db->emptyReadSql)){
            if($this->db->throwReadState)throw new PDOException('SYNTHETIC_SQLSTATE');
            return $this->db->readState;
        }
        return '00000';
    }
    public function rowCount():int{return $this->affected;}
}

function post():array{
    return ['tipusDescompte'=>'5','codiCurs'=>'COURSE_A','any'=>'2026','edicio'=>'O1',
      'dni'=>'12345678Z','nom'=>'Alumne','cog'=>'Teste','poblacio'=>'Barcelona',
      'email'=>'student@example.com','telf'=>'600000000','requestToken'=>str_repeat('a',64),
      'preuCar'=>'100.00','preuDescompte'=>'80.00','checkDiscapacitat'=>'1',
      'checkFamNum'=>'0','checkFamMono'=>'0','checkVictViolencia'=>'0',
      'checkUSOC'=>'0','aplicarSaldo'=>'0','pagFrac'=>'no','novell'=>'no',
      'promocioAplicada'=>'','promocioATrobadaplicada'=>'',
    ];
}
function writer(Uc020bPendingWriterFakeDb $db):UC020bPendingEnrollmentWriter{
    return new UC020bPendingEnrollmentWriter($db,['5'=>['COURSE_A']],static fn():int=>901);
}
$pass=0;$fail=0;
function check(bool $ok,string $label):void{global $pass,$fail;if($ok){++$pass;echo '[PASS] '.$label.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function err(int $status,callable $cb,string $label):void{
    try{$cb();check(false,$label);}catch(Throwable $e){check((int)$e->getCode()===$status,$label.' code '.$e->getCode());}
}
$db=new Uc020bPendingWriterFakeDb();$res=writer($db)->submit(post());
check($res['status']==='PENDING_SIF'&&!$res['payment_enabled']&&!$res['sif_case_created'],'receipt is pending SIF, not a payment');
check($res['id_insc']===1 && count($db->enrollments)===1,'only one pending WEB enrollment');
check(count($db->receipts)===1&&$db->commits===1&&$db->inserts===2,'enrollment and receipt committed in same transaction');
check(!$db->locked&&!$db->active,'academic named lock and transaction released on success');
check($db->enrollments[0]['IDPAG']===901 && $db->enrollments[0]['PAGAMENT']==='0.00','canonical IDPAG reserved without payment intent');
check($db->enrollments[0]['USUARI']===0 && $db->enrollments[0]['OBSERVACIONS']===null,'no Moodle account or private reason created');
check(!array_key_exists('DNI',$db->receipts[0])&&!array_key_exists('CORREU',$db->receipts[0]),'opaque receipt stores no plaintext PII');
$replay=writer($db)->submit(post());
check($replay['idempotency_reused']===true && $replay['id_insc']===1,'matching request replay safe');
check(count($db->enrollments)===1&&count($db->receipts)===1,'replay creates no duplicate rows');
$bad=post();$bad['email']='changed@example.com';err(409,fn()=>writer($db)->submit($bad),'replay with another email rejected');
$bad=post();$bad['requestToken']=str_repeat('b',64);err(409,fn()=>writer($db)->submit($bad),'different request for same academic key rejected');
$db=new Uc020bPendingWriterFakeDb();$db->schema='gestio';err(503,fn()=>writer($db)->submit(post()),'production schema not accepted in DEV');
$db=new Uc020bPendingWriterFakeDb();$db->engines[0]['ENGINE']='MyISAM';err(503,fn()=>writer($db)->submit(post()),'MyISAM enrollment blocked');
$db=new Uc020bPendingWriterFakeDb();$db->engines=[];err(503,fn()=>writer($db)->submit(post()),'missing receipt DDL blocked');
$db=new Uc020bPendingWriterFakeDb();$db->discounts=[];err(409,fn()=>writer($db)->submit(post()),'unknown category tariff blocked');
$db=new Uc020bPendingWriterFakeDb();$db->discounts[]=$db->discounts[0];err(409,fn()=>writer($db)->submit(post()),'ambiguous tariff blocked');
$db=new Uc020bPendingWriterFakeDb();$db->courses=[];err(409,fn()=>writer($db)->submit(post()),'unknown academic edition blocked');
$db=new Uc020bPendingWriterFakeDb();$db->informacio[0]['TIPUS_CURS']='S';err(409,fn()=>writer($db)->submit(post()),'subsidized course not sensitive');
$db=new Uc020bPendingWriterFakeDb();$db->prices[0]['IMPORT']='80.00';err(409,fn()=>writer($db)->submit(post()),'discount does not reduce base');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['preuDescompte']='79.99';err(409,fn()=>writer($db)->submit($bad),'client price cannot override quote');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['tipusDescompte']='8';
$bad['checkDiscapacitat']='0';$bad['checkVictViolencia']='1';
err(503,fn()=>writer($db)->submit($bad),'coherent unapproved sensitive category blocked');
check($db->enrollments===[],'unapproved category creates no enrollment');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkUSOC']='1';err(409,fn()=>writer($db)->submit($bad),'USOC stacking blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkFamNum']='1';err(409,fn()=>writer($db)->submit($bad),'other sensitive category stacking blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['promocioAplicada']='PROMO';err(409,fn()=>writer($db)->submit($bad),'promotion stacking blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['pagFrac']='Yes';err(409,fn()=>writer($db)->submit($bad),'fractional checkout blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkCarnet']='1';
err(409,fn()=>writer($db)->submit($bad),'Carnet Jove cannot stack with sensitive pending case');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkNovell']='1';
err(409,fn()=>writer($db)->submit($bad),'novell discount cannot stack with sensitive pending case');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['pagFrac']='NO';
$reconfirmed=writer($db)->submit($bad);
check($reconfirmed['status']==='PENDING_SIF' && $reconfirmed['payment_enabled']===false,
    'accepted alternate non-fractional spelling does not start payment');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['requestToken']=str_repeat('0',64);err(422,fn()=>writer($db)->submit($bad),'zero request capability denied');
$db=new Uc020bPendingWriterFakeDb();$db->failLock=true;err(409,fn()=>writer($db)->submit(post()),'academic lock unavailable');
$db=new Uc020bPendingWriterFakeDb();$db->failBegin=true;err(503,fn()=>writer($db)->submit(post()),'WEB BEGIN false does not write');
$db=new Uc020bPendingWriterFakeDb();$db->failInsert=true;err(503,fn()=>writer($db)->submit(post()),'enrollment insert failure surfaced');
check($db->enrollments===[]&&$db->receipts===[]&&!$db->active,'enrollment failure rolls back');
$db=new Uc020bPendingWriterFakeDb();$db->failReceipt=true;err(503,fn()=>writer($db)->submit(post()),'receipt insert failure surfaced');
check($db->enrollments===[]&&$db->receipts===[]&&!$db->active,'receipt failure rolls back enrollment');
$db=new Uc020bPendingWriterFakeDb();$db->failCommit=true;err(409,fn()=>writer($db)->submit(post()),'WEB COMMIT false requires reconciliation');
check($db->enrollments===[]&&$db->receipts===[]&&$db->rollbacks===1,'COMMIT false triggers best-effort rollback');
$db=new Uc020bPendingWriterFakeDb();$db->failRelease=true;err(409,fn()=>writer($db)->submit(post()),'academic lock release failure never reports success');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['nom']='';err(422,fn()=>writer($db)->submit($bad),'missing student name blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['email']="bad\r\nBcc:test";err(422,fn()=>writer($db)->submit($bad),'mail injection blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['dni']=true;err(422,fn()=>writer($db)->submit($bad),'boolean identity blocked');
$db=new Uc020bPendingWriterFakeDb();
$allWriter=new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],static fn():int=>901);
$allReply=$allWriter->submit(post());
check($allReply['status']==='PENDING_SIF'&&!$allReply['payment_enabled'],
    'TOTS category uses existing WEB course price row without a per-course grant');
$db=new Uc020bPendingWriterFakeDb();$db->discounts=[];
err(409,fn()=>(new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],static fn():int=>901))->submit(post()),
    'TOTS cannot invent a missing active course tariff');
$db=new Uc020bPendingWriterFakeDb();err(503,fn()=>new UC020bPendingEnrollmentWriter($db,[]),'empty commercial catalog not approved');
// Silent read failures must not become an absent idempotency receipt or an
// absent academic duplicate, even if the SELECT successfully executed.
foreach(['FROM uc020b_pending_enrollment_request','FROM inscripcions WHERE DNI=?'] as $sql){
    foreach(['HY000',null,''] as $state){
        $db=new Uc020bPendingWriterFakeDb();$db->emptyReadSql=$sql;$db->readState=$state;
        err(503,fn()=>writer($db)->submit(post()),'empty read with untrusted SQLSTATE fails closed');
        check(!array_filter($db->queries,fn($q)=>str_starts_with($q,'INSERT INTO inscripcions')),
            'failed duplicate or receipt read attempts no enrollment INSERT');
        check(!$db->active&&!$db->locked,'failed read releases transaction and academic mutex');
    }
}
foreach(['00000','02000'] as $state){
    $db=new Uc020bPendingWriterFakeDb();$db->emptyReadSql='FROM uc020b_pending_enrollment_request';$db->readState=$state;
    check(writer($db)->submit(post())['idempotency_reused']===false,'legitimate no-row SQLSTATE remains usable');
}
$db=new Uc020bPendingWriterFakeDb();$db->emptyReadSql='FROM inscripcions WHERE DNI=?';$db->throwReadState=true;
err(503,fn()=>writer($db)->submit(post()),'SQLSTATE retrieval exception is technical 503');
foreach(['SELECT DATABASE()','FROM inscripcions WHERE DNI=?'] as $sql){
    $db=new Uc020bPendingWriterFakeDb();$db->prepareFailureSql=$sql;
    err(503,fn()=>writer($db)->submit(post()),'prepare PDOException normalized before or inside transaction');
    $db=new Uc020bPendingWriterFakeDb();$db->fetchFailureSql=$sql;
    err(503,fn()=>writer($db)->submit(post()),'fetch PDOException normalized before or inside transaction');
}
foreach(['before','after'] as $phase){
    $db=new Uc020bPendingWriterFakeDb();$db->commitFailure=$phase;
    err(409,fn()=>writer($db)->submit(post()),'COMMIT exception requires reconciliation regardless of durable outcome');
    check(!$db->active&&!$db->locked,'uncertain COMMIT releases local resources');
    check(count($db->receipts)===($phase==='after'?1:0),'test models actual durable COMMIT outcome');
    $db->commitFailure=null;
    $reply=writer($db)->submit(post());
    check($reply['idempotency_reused']===($phase==='after'),'same request recovers after uncertain COMMIT');
    check(count($db->enrollments)===1&&count($db->receipts)===1,'recovery creates no duplicate enrollment or receipt');
}
$db=new Uc020bPendingWriterFakeDb();writer($db)->submit(post());$db->commitFailure='after';
err(409,fn()=>writer($db)->submit(post()),'replay COMMIT exception also requires reconciliation');
check(count($db->enrollments)===1&&count($db->receipts)===1,'uncertain replay never inserts a second row');
foreach(['failRollback','throwRollback'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$db->commitFailure='before';$db->$fault=true;
    err(409,fn()=>writer($db)->submit(post()),'rollback failure cannot hide uncertain COMMIT');
    check($db->active&&!$db->locked,'test exposes unresolved transaction without leaking academic mutex');
    $db->$fault=false;$db->rollBack();
}
foreach(['prepareFailureSql','fetchFailureSql'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$db->$fault='SELECT RELEASE_LOCK';
    err(409,fn()=>writer($db)->submit(post()),'release exception after durable commit requires reconciliation');
    check(count($db->receipts)===1&&count($db->enrollments)===1,'release uncertainty never erases committed receipt');
    $db->$fault=null;
    check(writer($db)->submit(post())['idempotency_reused']===true,'release failure recovers same request without duplicate');
}
$db=new Uc020bPendingWriterFakeDb();$allocations=0;
$allocate=static function()use(&$allocations):int{++$allocations;return 901;};
$boundWriter=new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],$allocate);
$boundWriter->submit(post());$boundWriter->submit(post());
check($allocations===1&&count($db->enrollments)===1,'idempotent enrollment reserves exactly one canonical IDPAG');
foreach([null,static fn()=>0,static fn()=>-1,static fn()=>2147483648,static fn()=>true,static fn()=>'901'] as $allocator){
    $db=new Uc020bPendingWriterFakeDb();
    err(503,fn()=>(new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],$allocator))->submit(post()),'missing or malformed canonical IDPAG allocation blocks enrollment');
    check($db->enrollments===[]&&$db->receipts===[]&&!$db->active&&!$db->locked,'invalid allocation releases locks without partial enrollment');
}
echo 'UC020b pending WEB enrollment writer: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail>0?1:0);
