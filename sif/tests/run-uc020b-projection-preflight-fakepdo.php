<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionPreflight;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Domain/DecimalAmount.php';
require __DIR__ . '/../src/Service/SensitiveDiscountProjectionPreflight.php';

const VALIDATION = '22222222-2222-4222-8222-222222222222';
const OPERATION = '11111111-1111-4111-8111-111111111111';
const EVIDENCE = '33333333-3333-4333-8333-333333333333';
const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

final class Uc020bProjectionFakePdo extends PDO
{
    public array $effects=[];
    public bool $transaction = false;
    public bool $returnFalseQuery = false;
    public bool $throwFetch = false;
    public bool $throwFetchAll = false;
    public int $queries = 0;
    public int $writes = 0;
    public array $data = [];
    public function __construct(string $type)
    {
        $this->data['type'] = $type;
        if ($type === 'SIF') {
            $this->data['case'] = [
                'UUID_VALIDATION'=>VALIDATION, 'UUID_OPERATION'=>OPERATION,
                'SUBJECT_PARTY_KEY'=>'BENEF:712', 'DISCOUNT_TYPE'=>'8',
                'STATUS'=>'APPROVED', 'VALIDATED_AT'=>'2026-10-16 10:00:00',
                'VALIDATED_BY'=>'secretary', 'RULE_VERSION'=>'r1',
                'RESULT_DISCOUNT_AMOUNT'=>'20.00',
                'RULE_SNAPSHOT_JSON'=>json_encode([
                    'kind'=>'SENSITIVE_DOCUMENTARY_PENDING', 'discount_type'=>'8',
                    'rule_version'=>'r1', 'public_text'=>'Descompte aplicat',
                    'price_applied'=>'NO','request_actor_sha256'=>str_repeat('a',64),
                ],JSON_THROW_ON_ERROR),
            ];
            $this->data['operation'] = [
                'UUID_OPERATION'=>OPERATION, 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'712',
                'STATUS'=>'PENDING_VALIDATION', 'CURRENCY'=>'EUR', 'UUID_FACTURA'=>null,
                'UUID_INTENT'=>null, 'UUID_PAYMENT'=>null, 'PRODUCT_CODE'=>'CF01',
                'PRODUCT_EDITION'=>'OCT2026', 'GROSS_AMOUNT'=>'100.00',
                'DISCOUNT_AMOUNT'=>'20.00', 'NET_AMOUNT'=>'80.00',
            ];
            $payload = [
                'actor'=>'secretary', 'validation'=>VALIDATION, 'operation'=>OPERATION,
                'subject'=>'BENEF:712', 'decision'=>'APPROVED', 'content_hash'=>HASH,
            ];
            $raw=json_encode($payload,JSON_THROW_ON_ERROR);
            $this->data['work'] = [[
                'WORK_KIND'=>'REVIEW', 'UUID_VALIDATION'=>VALIDATION,
                'UUID_EVIDENCE'=>EVIDENCE, 'STATUS'=>'PENDING_PROJECTION',
                'PAYLOAD_HASH'=>hash('sha256',$raw), 'PAYLOAD_JSON'=>$raw,
            ]];
            $this->data['evidence'] = [[
                'UUID_EVIDENCE'=>EVIDENCE, 'CONTENT_HASH'=>HASH, 'STORAGE_STATUS'=>'READY',
                'ACCESS_CLASSIFICATION'=>'RESTRICTED', 'DELETED_AT'=>null,
            ]];
        } else {
            $this->data['enrollment'] = [[
                'ID'=>712, 'TIPUS_DESC'=>8, 'VALID_DESC'=>0, 'A_PAGAR'=>'80.00',
                'CURS'=>'CF01', 'MES'=>'OCT2026', 'IDPAG'=>901, 'PAGAMENT'=>'0.00',
            ]];
        }
    }
    public function inTransaction():bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        if (!preg_match('/^SELECT /D', $query)) {
            ++$this->writes;
            throw new RuntimeException('UC020b read-only preflight attempted mutation');
        }
        return new Uc020bProjectionStatement($this,$query);
    }
}

final class Uc020bProjectionStatement extends PDOStatement
{
    private mixed $one = false;
    private array $all = [];
    public function __construct(private Uc020bProjectionFakePdo $db,private string $sql) {}
    public function execute(?array $params=null):bool
    {
        $params??=[];
        if ($this->db->returnFalseQuery) return false;
        $data=$this->db->data;
        if (str_starts_with($this->sql,'SELECT 1 FROM ')) {
            return true;
        } elseif (str_contains($this->sql,'FROM discount_validation')) {
            $this->one=($params[0]??null)===VALIDATION?$data['case']:false;
        } elseif (str_contains($this->sql,'FROM commercial_operation ')) {
            $this->one=($params[0]??null)===OPERATION?$data['operation']:false;
        } elseif (str_contains($this->sql,'FROM inscripcions')) {
            $this->all=($params[0]??null)===712?$data['enrollment']:[];
        } elseif (str_contains($this->sql,'FROM discount_evidence_work')) {
            $this->all=($params[0]??null)===VALIDATION?$data['work']:[];
        } elseif (str_contains($this->sql,'FROM discount_evidence WHERE')) {
            $this->all=($params[0]??null)===VALIDATION?$data['evidence']:[];
        } else { throw new RuntimeException('Unrecognised UC020b query: '.$this->sql); }
        return true;
    }
    public function errorCode():?string{return '00000';}
    public function fetchColumn(int $column=0):mixed{
        foreach($this->db->effects as $table=>$value)if(str_contains($this->sql,'FROM '.$table.' '))return $value;
        return false;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    { if ($this->db->throwFetch) throw new PDOException('UC020B_SYNTHETIC_ROW_FETCH');
      return $this->one; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    { if ($this->db->throwFetchAll) throw new PDOException('UC020B_SYNTHETIC_SET_FETCH');
      return $this->all; }
}

$passed=0;$failed=0;
function check(bool $condition,string $name):void
{
    global $passed,$failed;
    if ($condition) {++$passed;echo "[PASS] $name\n";}
    else {++$failed;fwrite(STDERR,"[FAIL] $name\n");}
}
function expectCode(int $code,callable $run,string $name):void
{
    try {$run();check(false,$name);}
    catch (SifException $e) {check($e->getCode()===$code,$name);}
    catch (Throwable $e) {check(false,$name.' unexpected '.$e::class.': '.$e->getMessage());}
}
function fixtures():array {return [new Uc020bProjectionFakePdo('SIF'),new Uc020bProjectionFakePdo('WEB')];}
function quote(string $outcome='APPROVED',string $type='SENSITIVE'):array
{
    if ($type==='AP') return ['confirmed'=>true,'gross'=>'100.00','discount'=>'10.00','net'=>'90.00',
        'offer_type'=>'AP','outcome'=>$outcome,'revision'=>'r2026','rule_version'=>'r1'];
    if ($type==='ORDINARY') return ['confirmed'=>true,'gross'=>'100.00','discount'=>'0.00','net'=>'100.00',
        'offer_type'=>'ORDINARY','outcome'=>$outcome,'revision'=>'r2026','rule_version'=>'r1'];
    return ['confirmed'=>true,'gross'=>'100.00','discount'=>'20.00','net'=>'80.00',
        'offer_type'=>$type,'outcome'=>$outcome,'revision'=>'r2026','rule_version'=>'r1'];
}
function sut(bool $scope=true,bool $noPayments=true,?array $resolvedQuote=null):SensitiveDiscountProjectionPreflight
{
    return new SensitiveDiscountProjectionPreflight(['PENDING_VALIDATION'],
        static fn(string $actor,array $case,array $operation,array $web):bool=>$scope&&$actor==='operator',
        static fn(PDO $db,array $case,array $operation,array $web):array=>$resolvedQuote??quote(),
        static fn(PDO $db,array $case,array $operation):bool=>$noPayments
    );
}
function inspect(SensitiveDiscountProjectionPreflight $s,array $dbs,string $actor='operator'):array
{ return $s->inspect($dbs[0],$dbs[1],$actor,VALIDATION); }

$dbs=fixtures();$result=inspect(sut(),$dbs);
check($result['decision']==='APPROVED'&&$result['expected_valid_desc']===1,'approved preview has expected decision');
check($result['new_discount_type']===8&&$result['proposed_net']==='80.00','approved amount and type remain frozen');
check($result['needs_reconfirmation']===false&&!$result['price_applied']&&!$result['payment_enabled'],'preflight never authorizes side effects');
check($dbs[0]->writes===0&&$dbs[1]->writes===0&&$dbs[0]->queries>0&&$dbs[1]->queries>0,'read only across both databases');
check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'secretary'),'preview excludes reviewer and private proof');
check($result['proposal_fingerprint']===inspect(sut(),$dbs)['proposal_fingerprint'],'stable fingerprint on replay');
$dbs=fixtures();$payload=json_decode($dbs[0]->data['work'][0]['PAYLOAD_JSON'],true);
$dbs[0]->data['work'][0]['PAYLOAD_JSON']=json_encode(array_reverse($payload,true),JSON_THROW_ON_ERROR);
check(inspect(sut(),$dbs)['decision']==='APPROVED','MySQL JSON key reordering accepted');
$dbs=fixtures();$dbs[0]->data['case']['STATUS']='REJECTED';$dbs[0]->data['case']['RESULT_DISCOUNT_AMOUNT']=null;
$dbs[0]->data['work'][0]['PAYLOAD_JSON']=json_encode(array_replace($payload,['decision'=>'REJECTED']),JSON_THROW_ON_ERROR);
$dbs[0]->data['work'][0]['PAYLOAD_HASH']=hash('sha256',$dbs[0]->data['work'][0]['PAYLOAD_JSON']);
$denied=inspect(sut(true,true,quote('REJECTED','AP')),$dbs);
check($denied['expected_valid_desc']===2&&$denied['new_discount_type']===1&&$denied['proposed_net']==='90.00','AP offer after rejection, not applied');
$ordinary=inspect(sut(true,true,quote('REJECTED','ORDINARY')),$dbs);
check($ordinary['new_discount_type']===0&&$ordinary['proposed_net']==='100.00','ordinary offer after AP ineligibility');
expectCode(409,fn()=>inspect(sut(true,true,quote('REJECTED','SENSITIVE')),$dbs),'sensitive reduction cannot follow rejection');

$dbs=fixtures();expectCode(403,fn()=>inspect(sut(false),$dbs),'case-specific authorization required');
$dbs=fixtures();expectCode(409,fn()=>inspect(sut(true,false),$dbs),'ledger and intent check required');
$dbs=fixtures();$dbs[0]->data['work'][0]['PAYLOAD_HASH']=str_repeat('b',64);
expectCode(409,fn()=>inspect(sut(),$dbs),'replayed work payload hash must match');
$dbs=fixtures();$dbs[0]->data['work'][0]['STATUS']='DONE';
expectCode(409,fn()=>inspect(sut(),$dbs),'only pending work can be proposed');
$dbs=fixtures();$dbs[0]->data['work'][]=$dbs[0]->data['work'][0];
expectCode(409,fn()=>inspect(sut(),$dbs),'duplicate journal rows fail closed');
$dbs=fixtures();$dbs[0]->data['case']['STATUS']='PENDING';
expectCode(409,fn()=>inspect(sut(),$dbs),'unreviewed document fail closed');
$dbs=fixtures();$dbs[0]->data['operation']['UUID_FACTURA']='issued';
expectCode(409,fn()=>inspect(sut(),$dbs),'issued invoice immutable');
$dbs=fixtures();$dbs[0]->data['operation']['UUID_INTENT']='intent';
expectCode(409,fn()=>inspect(sut(),$dbs),'pending payment intent blocked');
$dbs=fixtures();$dbs[0]->data['operation']['STATUS']='PAID';
expectCode(409,fn()=>inspect(sut(),$dbs),'nonpending commercial operation blocked');
$dbs=fixtures();$dbs[0]->data['operation']['PRODUCT_CODE']='WRONG';
expectCode(409,fn()=>inspect(sut(),$dbs),'course binding must match WEB');
$dbs=fixtures();$dbs[0]->data['operation']['PRODUCT_EDITION']='WRONG';
expectCode(409,fn()=>inspect(sut(),$dbs),'edition binding must match WEB');
$dbs=fixtures();$dbs[1]->data['enrollment'][0]['TIPUS_DESC']=5;
expectCode(409,fn()=>inspect(sut(),$dbs),'documentary category mismatch');
$dbs=fixtures();$dbs[1]->data['enrollment'][0]['VALID_DESC']=1;
expectCode(409,fn()=>inspect(sut(),$dbs),'WEB already decided requires recovery not reapply');
$dbs=fixtures();$dbs[1]->data['enrollment'][0]['A_PAGAR']='79.99';
expectCode(409,fn()=>inspect(sut(),$dbs),'WEB price changed');
$dbs=fixtures();$dbs[1]->data['enrollment']=[];
expectCode(409,fn()=>inspect(sut(),$dbs),'WEB enrollment missing');
$dbs=fixtures();$dbs[1]->data['enrollment'][]=$dbs[1]->data['enrollment'][0];
expectCode(409,fn()=>inspect(sut(),$dbs),'WEB duplicate enrollment ambiguous');
$dbs=fixtures();$dbs[0]->data['evidence'][0]['STORAGE_STATUS']='FAILED';
expectCode(409,fn()=>inspect(sut(),$dbs),'private evidence not READY');
$dbs=fixtures();$dbs[0]->data['evidence'][0]['CONTENT_HASH']=str_repeat('f',64);
expectCode(409,fn()=>inspect(sut(),$dbs),'evidence hash changed');
$dbs=fixtures();$dbs[0]->data['evidence'][]=$dbs[0]->data['evidence'][0];
expectCode(409,fn()=>inspect(sut(),$dbs),'multiple active evidence versions blocked');
$dbs=fixtures();$bad=quote();$bad['confirmed']=false;
expectCode(503,fn()=>inspect(sut(true,true,$bad),$dbs),'unconfirmed commercial quote denied');
$dbs=fixtures();$bad=quote();$bad['net']='80.01';
expectCode(409,fn()=>inspect(sut(true,true,$bad),$dbs),'changed quoted net blocked');
$dbs=fixtures();$bad=quote();$bad['net']='79.999';
expectCode(409,fn()=>inspect(sut(true,true,$bad),$dbs),'fractions of cents blocked');
$dbs=fixtures();$bad=quote();$bad['private_reason']='personal';
expectCode(503,fn()=>inspect(sut(true,true,$bad),$dbs),'unstructured private extra fields denied');
$dbs=fixtures();$bad=quote();$bad['rule_version']='r2';
expectCode(503,fn()=>inspect(sut(true,true,$bad),$dbs),'obsolete rule quote denied');
$dbs=fixtures();$dbs[0]->throwFetch=true;
expectCode(503,fn()=>inspect(sut(),$dbs),'SIF preflight row fetch PDOException fails closed');
check($dbs[0]->writes===0&&$dbs[1]->writes===0,'SIF row fetch failure cannot mutate either DB');
$dbs=fixtures();$dbs[1]->throwFetchAll=true;
expectCode(503,fn()=>inspect(sut(),$dbs),'WEB preflight set fetch PDOException fails closed');
check($dbs[0]->writes===0&&$dbs[1]->writes===0,'WEB set fetch failure cannot mutate either DB');
$dbs=fixtures();$dbs[0]->returnFalseQuery=true;
expectCode(503,fn()=>inspect(sut(),$dbs),'SIF preflight SELECT execute(false) fails closed');
check($dbs[0]->writes===0&&$dbs[1]->writes===0,'SIF SELECT failure cannot mutate either DB');
$dbs=fixtures();$dbs[1]->returnFalseQuery=true;
expectCode(503,fn()=>inspect(sut(),$dbs),'WEB preflight SELECT execute(false) fails closed');
check($dbs[0]->writes===0&&$dbs[1]->writes===0,'WEB SELECT failure cannot mutate either DB');
$dbs=fixtures();$dbs[0]->transaction=true;
expectCode(409,fn()=>inspect(sut(),$dbs),'preflight cannot be mistaken for writer lock');
$dbs=fixtures();$dbs[0]->data['case']['RESULT_DISCOUNT_AMOUNT']=null;
expectCode(409,fn()=>inspect(sut(),$dbs),'unbound approved result denied');
$dbs=fixtures();$dbs[0]->data['case']['RULE_SNAPSHOT_JSON']='{}';
expectCode(409,fn()=>inspect(sut(),$dbs),'missing trusted pending-rule snapshot blocked');
$dbs=fixtures();$rule=json_decode($dbs[0]->data['case']['RULE_SNAPSHOT_JSON'],true);$rule['public_text']='Private circumstance';
$dbs[0]->data['case']['RULE_SNAPSHOT_JSON']=json_encode($rule,JSON_THROW_ON_ERROR);
expectCode(409,fn()=>inspect(sut(),$dbs),'private rule public text blocked');
$dbs=fixtures();$rule=json_decode($dbs[0]->data['case']['RULE_SNAPSHOT_JSON'],true);$rule['discount_type']='5';
$dbs[0]->data['case']['RULE_SNAPSHOT_JSON']=json_encode($rule,JSON_THROW_ON_ERROR);
expectCode(409,fn()=>inspect(sut(),$dbs),'foreign documentary rule blocked');
$dbs=fixtures();$bad=quote();$bad['net']=80.0;
expectCode(409,fn()=>inspect(sut(true,true,$bad),$dbs),'floating point quote rejected');
try{new SensitiveDiscountProjectionPreflight([],static fn()=>true,static fn()=>[],static fn()=>true);check(false,'no default status grants');}
catch(SifException $error){check($error->getCode()===503,'no default status grants');}


foreach(['redsys_payment_intent','enrollment_fund_movement','fact_rels','payment_transaction'] as $table){
    $dbs=fixtures();$dbs[0]->effects[$table]=1;
    expectCode(409,fn()=>inspect(sut(),$dbs),'ledger effect blocks permissive preflight');
    check($dbs[0]->writes===0&&$dbs[1]->writes===0,'no mutation on ledger conflict');
}
foreach(['1.00','-1.00',null] as $paid){
    $dbs=fixtures();$dbs[1]->data['enrollment'][0]['PAGAMENT']=$paid;
    expectCode(409,fn()=>inspect(sut(),$dbs),'WEB payment or unknown state blocks repricing');
}

 echo "UC-020b projection preflight: {$passed} PASS / {$failed} FAIL\n";
 exit($failed?1:0);
