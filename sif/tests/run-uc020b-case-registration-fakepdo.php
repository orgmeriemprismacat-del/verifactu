<?php

declare(strict_types=1);

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountCaseRegistrationService;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Domain/DecimalAmount.php';
require __DIR__ . '/../src/Domain/UuidGenerator.php';
require __DIR__ . '/../src/Service/SensitiveDiscountCaseRegistrationService.php';

final class Uc020bRegistrationFakePdo extends PDO
{
    public array $operation;
    public array $party;
    public array $cases=[];
    public array $queries=[];
    public bool $failInsert=false;
    public bool $duplicateParty=false;
    public bool $returnFalseBegin=false;
    public bool $returnFalseCommit=false;
    private bool $active=false;
    private array $snapshot=[];
    public function __construct() {
        $this->operation=[
            'UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111',
            'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'712', 'CURRENCY'=>'EUR',
            'STATUS'=>'PENDING_VALIDATION','UUID_INTENT'=>null,'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,
            'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
        ];
        $this->party=['PARTY_KEY'=>'BENEF:712','PARTY_ROLE'=>'BENEFICIARY'];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{
        if($this->active)throw new RuntimeException('Nested transaction');
        if($this->returnFalseBegin)return false;
        $this->active=true;$this->snapshot=$this->cases;return true;
    }
    public function commit():bool{if($this->returnFalseCommit)return false;$this->active=false;return true;}
    public function rollBack():bool{$this->cases=$this->snapshot;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        return new Uc020bRegistrationFakeStatement($this,$query);
    }
}
final class Uc020bRegistrationFakeStatement extends PDOStatement
{
    private mixed $row=false;
    private int $affected=0;
    public function __construct(private Uc020bRegistrationFakePdo $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $p=$params??[];$this->row=false;$this->affected=0;
        if(str_contains($this->sql,'FROM commercial_operation WHERE')){
            $this->row=$this->db->operation['UUID_OPERATION']===$p[0]?$this->db->operation:false;
        } elseif(str_contains($this->sql,'FROM commercial_operation_party')) {
            $this->row=($p[0]===$this->db->operation['UUID_OPERATION'] && $p[1]===$this->db->party['PARTY_KEY'])?$this->db->party:false;
        } elseif(str_contains($this->sql,'WHERE IDEMPOTENCY_KEY')) {
            foreach($this->db->cases as $c){if($c['IDEMPOTENCY_KEY']===$p[0]){$this->row=$c;break;}}
        } elseif(str_contains($this->sql,'ORDER BY CREATED_AT DESC')){
            foreach($this->db->cases as $c){if($c['UUID_OPERATION']===$p[0]&&$c['SUBJECT_PARTY_KEY']===$p[1]){$this->row=$c;break;}}
        } elseif(str_contains($this->sql,'INSERT INTO discount_validation')){
            if($this->db->failInsert)throw new RuntimeException('FAKE_DB_INSERT_FAIL');
            $this->db->cases[]=[
                'UUID_VALIDATION'=>$p[0], 'UUID_OPERATION'=>$p[1],
                'DISCOUNT_TYPE'=>$p[2], 'SUBJECT_PARTY_KEY'=>$p[3],
                'STATUS'=>'PENDING', 'RULE_VERSION'=>$p[4],
                'RULE_SNAPSHOT_JSON'=>$p[5], 'REQUESTED_AT'=>$p[6],
                'IDEMPOTENCY_KEY'=>$p[7],
            ];
            $this->affected=1;
        } else throw new RuntimeException('Unsupported Fake SQL: '.$this->sql);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->row;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (str_contains($this->sql,'FROM commercial_operation_party')) {
            if ($this->row===false)return [];
            return $this->db->duplicateParty ? [$this->row,$this->row] : [$this->row];
        }
        return $this->row===false ? [] : [$this->row];
    }
    public function rowCount():int{return $this->affected;}
}

$pass=0;$fail=0;
function assertCase(bool $condition,string $label):void{
    global $pass,$fail;
    if($condition){++$pass;echo '[PASS] '.$label.PHP_EOL;}
    else {++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}
}
function expectCode(int $code, callable $run,string $label):void{
    try{$run();assertCase(false,$label);}catch(SifException $e){assertCase($e->getCode()===$code,$label);}catch(Throwable $e){assertCase(false,$label.' unexpected '.$e::class);}
}
function service(bool $auth=true,array $rule=['configured'=>true,'rule_code'=>'DOC_PROOF','rule_version'=>'v1']):SensitiveDiscountCaseRegistrationService{
    return new SensitiveDiscountCaseRegistrationService(new UuidGenerator(),['5','6','7','8'],['PENDING_VALIDATION'],['BENEFICIARY'],
        static fn(string $actor,array $operation,string $party,string $type):bool=>$auth&&$actor==='secretaria'&&$party==='BENEF:712',
        static fn(PDO $db,array $operation,string $party,string $type):array=>$rule
    );
}
const OP='11111111-1111-4111-8111-111111111111';
const KEY='uc020b:test:request:1';
const SUBJECT='BENEF:712';
$now=new DateTimeImmutable('2026-10-16T13:10:00+02:00');
$req=static fn(SensitiveDiscountCaseRegistrationService $s,Uc020bRegistrationFakePdo $db,string $id=KEY,string $type='5',string $actor='secretaria'):array=>$s->request($db,$actor,$id,OP,SUBJECT,$type,$now);

$db=new Uc020bRegistrationFakePdo();$s=service();$first=$req($s,$db);
assertCase($first['status']==='PENDING'&&$first['idempotency_reused']===false,'creates pending decision');
assertCase(count($db->cases)===1&&!$db->inTransaction(),'one durable row / closed transaction');
assertCase($db->cases[0]['REQUESTED_AT']==='2026-10-16 11:10:00','UTC request time');
assertCase($first['payment_enabled']===false&&$first['commercial_applied']===false,'never grants payment or pricing');
assertCase(!str_contains($db->cases[0]['RULE_SNAPSHOT_JSON'],'BENEF:712')&&!str_contains($db->cases[0]['RULE_SNAPSHOT_JSON'],'secretaria'),'snapshot contains no raw subject or actor');
$second=$req($s,$db);
assertCase($second['idempotency_reused']===true&&$second['uuid_validation']===$first['uuid_validation'],'idempotent same key');
assertCase(count($db->cases)===1,'replay never inserts');
// MySQL JSON columns may return keys in a different canonical order.
$db->cases[0]['RULE_SNAPSHOT_JSON']=json_encode(array_reverse(json_decode($db->cases[0]['RULE_SNAPSHOT_JSON'],true),true),JSON_THROW_ON_ERROR);
$third=$req($s,$db);
assertCase($third['idempotency_reused']===true,'replay accepts MySQL reordered JSON');

expectCode(409,fn()=>$req($s,$db,'another-request:20'), 'different key same case conflicts');
expectCode(409,fn()=>$req($s,$db,'another-request:21','6'),'different sensitive type cannot stack without decision');
expectCode(409,fn()=>$req($s,$db,KEY,'6'),'same key different discount category conflicts');
expectCode(422,fn()=>$req($s,$db,KEY,'4'),'USOC not UC020b');
expectCode(422,fn()=>$req($s,$db,'tiny'),'short request rejected');
expectCode(403,fn()=>$req(service(false),new Uc020bRegistrationFakePdo()),'no case-scope permission');
expectCode(503,fn()=>$req(service(true,['configured'=>false,'rule_code'=>'DOC_PROOF','rule_version'=>'v1']),new Uc020bRegistrationFakePdo()),'unconfigured rule fails closed');
expectCode(503,fn()=>$req(service(true,['configured'=>true,'rule_code'=>'DOC_PROOF','rule_version'=>'v1','diagnosis'=>'private']),new Uc020bRegistrationFakePdo()),'rule cannot smuggle private data');
$db=new Uc020bRegistrationFakePdo();$db->operation['UUID_FACTURA']='invoice-uuid';
expectCode(409,fn()=>$req(service(),$db),'issued invoice blocked');
$db=new Uc020bRegistrationFakePdo();$db->operation['UUID_INTENT']='intent-uuid';
expectCode(409,fn()=>$req(service(),$db),'existing payment intent blocked');
$db=new Uc020bRegistrationFakePdo();$db->operation['NET_AMOUNT']='81.00';
expectCode(409,fn()=>$req(service(),$db),'incoherent monetary snapshot blocked');
$db=new Uc020bRegistrationFakePdo();$db->party['PARTY_ROLE']='PAYER';
expectCode(409,fn()=>$req(service(),$db),'wrong operation party role blocked');
$db=new Uc020bRegistrationFakePdo();$db->duplicateParty=true;
expectCode(409,fn()=>$req(service(),$db),'duplicate subject rows blocked');
$db=new Uc020bRegistrationFakePdo();$db->operation['STATUS']='PAID';
expectCode(409,fn()=>$req(service(),$db),'settled operation blocked');
$db=new Uc020bRegistrationFakePdo();$db->failInsert=true;
try{$req(service(),$db);assertCase(false,'failure surfaced');}catch(RuntimeException $e){assertCase($e->getMessage()==='FAKE_DB_INSERT_FAIL','failure surfaced');}
assertCase(!$db->inTransaction()&&count($db->cases)===0,'transaction rollback on INSERT failure');
try{new SensitiveDiscountCaseRegistrationService(new UuidGenerator(),[],['PENDING_VALIDATION'],['BENEFICIARY'],static fn()=>true,static fn()=>[]);assertCase(false,'default disabled');}catch(SifException $e){assertCase($e->getCode()===503,'default disabled');}

$db=new Uc020bRegistrationFakePdo();$db->returnFalseBegin=true;
expectCode(503,fn()=>$req(service(),$db),'BEGIN false does not open a pending documentary case');
assertCase(!$db->inTransaction()&&count($db->cases)===0,'BEGIN false leaves no persisted case');
$db=new Uc020bRegistrationFakePdo();$db->returnFalseCommit=true;
expectCode(409,fn()=>$req(service(),$db),'COMMIT false is ambiguous, not successful admission');
assertCase(!$db->inTransaction()&&count($db->cases)===0,'COMMIT false triggers fake rollback, not a success claim');
$db=new Uc020bRegistrationFakePdo();$req(service(),$db);$db->returnFalseCommit=true;
expectCode(409,fn()=>$req(service(),$db),'idempotent replay also requires confirmed COMMIT');

echo 'UC020b case-registration: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail>0?1:0);
