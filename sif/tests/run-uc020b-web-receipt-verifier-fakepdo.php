<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountWebReceipt;
use Prisma\Sif\Service\SensitiveDiscountWebReceiptVerifier;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../src/Service/SensitiveDiscountWebReceipt.php';
require_once __DIR__ . '/../src/Service/SensitiveDiscountWebReceiptVerifier.php';

const VALIDATION = '22222222-2222-4222-8222-222222222222';
const OPERATION = '11111111-1111-4111-8111-111111111111';
const REQUEST_ID = 'uc020b-request-2026';
const PROPOSAL_HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const CONFIRMATION_HASH = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

final class Uc020bVerifierPdo extends PDO
{
    public bool $active = false;
    public bool $denyBegin = false;
    public bool $denyCommit = false;
    public bool $returnFalseMetadata = false;
    public bool $returnFalseEnrollment = false;
    public bool $returnFalseReceipt = false;
    public bool $throwFetchAll = false;
    public int $writes = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public array $queries = [];
    public array $engines = [
        ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
        ['TABLE_NAME'=>'uc020b_web_projection_receipt','ENGINE'=>'InnoDB'],
    ];
    public array $enrollments = [[
        'ID'=>712,'TIPUS_DESC'=>8,'VALID_DESC'=>1,
        'A_PAGAR'=>'80.00','CURS'=>'CF01','MES'=>'OCT2026',
    ]];
    public array $receipts = [];
    public function __construct() { $this->receipts = [makeReceipt()]; }
    public function inTransaction():bool { return $this->active; }
    public function beginTransaction():bool { if($this->active)throw new LogicException('nested transaction'); if($this->denyBegin)return false; $this->active=true;return true; }
    public function commit():bool { if($this->denyCommit)return false; ++$this->commits; $this->active=false;return true; }
    public function rollBack():bool { ++$this->rollbacks; $this->active=false;return true; }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_starts_with(trim($query),'SELECT')) {++$this->writes; throw new LogicException('verification cannot mutate WEB');}
        $this->queries[] = $query;
        return new Uc020bVerifierStatement($this,$query);
    }
}
final class Uc020bVerifierStatement extends PDOStatement
{
    private array $data=[];
    public function __construct(private Uc020bVerifierPdo $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        if ($this->db->returnFalseMetadata && str_contains($this->sql,'information_schema.TABLES')) return false;
        if ($this->db->returnFalseEnrollment && str_contains($this->sql,'FROM inscripcions')) return false;
        if ($this->db->returnFalseReceipt && str_contains($this->sql,'FROM uc020b_web_projection_receipt')) return false;
        if (str_contains($this->sql,'information_schema.TABLES')) $this->data=$this->db->engines;
        elseif (str_contains($this->sql,'FROM inscripcions')) $this->data=($params[0]??null)===712?$this->db->enrollments:[];
        elseif (str_contains($this->sql,'FROM uc020b_web_projection_receipt')) $this->data=($params[0]??null)===712?$this->db->receipts:[];
        else throw new LogicException('Unexpected SQL: '.$this->sql);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        if ($this->db->throwFetchAll) throw new PDOException('UC020B_WEB_RECEIPT_FETCH_FAILED');
        return $this->data;
    }
}
function makeReceipt(string $decision='APPROVED', int $type=8, int $valid=1, string $old='80.00', string $new='80.00'):array {
    $fields=[
        'request_id'=>REQUEST_ID, 'uuid_validation'=>VALIDATION, 'uuid_operation'=>OPERATION,
        'id_insc'=>712, 'decision'=>$decision,
        'proposal_sha256'=>PROPOSAL_HASH, 'confirmation_sha256'=>CONFIRMATION_HASH,
        'quote_revision'=>'rev-v1', 'old_net'=>$old, 'net'=>$new,
        'valid_desc'=>$valid, 'discount_type'=>$type, 'recorded_at_utc'=>'2026-10-16 11:22:33',
    ];
    $sealed=SensitiveDiscountWebReceipt::make($fields);
    $r=$sealed['fields'];
    return [
        'REQUEST_ID'=>$r['request_id'], 'UUID_VALIDATION'=>$r['uuid_validation'],
        'UUID_OPERATION'=>$r['uuid_operation'], 'ID_INSC'=>$r['id_insc'],
        'DECISION_CODE'=>$r['decision'], 'PROPOSAL_SHA256'=>$r['proposal_sha256'],
        'CONFIRMATION_SHA256'=>$r['confirmation_sha256'],'QUOTE_REVISION'=>$r['quote_revision'],
        'OLD_NET'=>$r['old_net'], 'NEW_NET'=>$r['net'], 'VALID_DESC'=>$r['valid_desc'],
        'TIPUS_DESC'=>$r['discount_type'], 'RECORDED_AT_UTC'=>$r['recorded_at_utc'],
        'RECEIPT_SHA256'=>$sealed['receipt_sha256'],
    ];
}
function caseData():array { return ['UUID_VALIDATION'=>VALIDATION,'UUID_OPERATION'=>OPERATION,'DISCOUNT_TYPE'=>'8','STATUS'=>'APPROVED']; }
function opData():array { return ['UUID_OPERATION'=>OPERATION,'SOURCE_ID'=>'712','SOURCE_TYPE'=>'INSCRIPCIO','PRODUCT_CODE'=>'CF01','PRODUCT_EDITION'=>'OCT2026','NET_AMOUNT'=>'80.00']; }
function projectionData():array { return ['proposal_sha256'=>PROPOSAL_HASH,'confirmation_sha256'=>CONFIRMATION_HASH]; }

$passed=0;$failed=0;
function passed(bool $value,string $name):void {global $passed,$failed;if($value){++$passed;echo '[PASS] '.$name.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}}
function blocked(int $expected,callable $check,string $name):void {try{$check();passed(false,$name);}catch(SifException $e){passed($e->getCode()===$expected,$name.' ('.$e->getCode().')');}catch(Throwable $e){passed(false,$name.' unexpected '.$e->getMessage());}}
function verify(Uc020bVerifierPdo $db,?array $case=null,?array $operation=null,?array $projection=null,string $requestId=REQUEST_ID):array {
    return (new SensitiveDiscountWebReceiptVerifier($requestId))->verify($db,$case??caseData(),$operation??opData(),$projection??projectionData());
}
$db=new Uc020bVerifierPdo();$result=verify($db);
passed($result['committed']===true && $result['uuid_validation']===VALIDATION,'approved receipt verified from actual WEB row');
passed($result['net']==='80.00'&&$result['valid_desc']===1&&$result['discount_type']===8,'approved price and category');
passed(count($result)===10,'exact finalizer 10-field contract');
passed($db->writes===0&&$db->commits===1&&!$db->active,'transaction closed and no WEB mutation');
passed(strpos($db->queries[1],'FROM inscripcions')!==false&&strpos($db->queries[2],'FROM uc020b_web_projection_receipt')!==false,'consistent lock order enrollment then receipt');
passed(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'secret'), 'no sensitive cause in public projection');
$db=new Uc020bVerifierPdo();$projection=projectionData();$projection['web_receipt_sha256']=$db->receipts[0]['RECEIPT_SHA256'];$projection['web_receipt_at_utc']='2026-10-16 11:22:33';
passed(verify($db,null,null,$projection)['receipt_sha256']===$db->receipts[0]['RECEIPT_SHA256'],'DONE replay agrees with recorded receipt');
$db=new Uc020bVerifierPdo();$db->enrollments[0]=['ID'=>712,'TIPUS_DESC'=>0,'VALID_DESC'=>2,'A_PAGAR'=>'100.00','CURS'=>'CF01','MES'=>'OCT2026'];$db->receipts=[makeReceipt('REJECTED',0,2,'80.00','100.00')];
$case=caseData();$case['STATUS']='REJECTED';
passed(verify($db,$case)['discount_type']===0,'rejected offer reconciles ordinary tariff');
$db->enrollments[0]['TIPUS_DESC']=1;$db->enrollments[0]['A_PAGAR']='90.00';$db->receipts=[makeReceipt('REJECTED',1,2,'80.00','90.00')];
passed(verify($db,$case)['net']==='90.00','rejected offer reconciles AP tariff');
blocked(422,fn()=>new SensitiveDiscountWebReceiptVerifier('short'),'request id required');
$db=new Uc020bVerifierPdo();$db->active=true;blocked(409,fn()=>verify($db),'reject external transaction');
$db=new Uc020bVerifierPdo();$db->throwFetchAll=true;
blocked(503,fn()=>verify($db),'durable WEB receipt fetchAll PDOException is technical 503');
passed($db->writes===0&&!$db->inTransaction(),'failed durable receipt fetch never writes or confirms WEB');
$db=new Uc020bVerifierPdo();$db->returnFalseMetadata=true;
blocked(503,fn()=>verify($db),'metadata SELECT execute(false) fails closed');
passed($db->writes===0&&!$db->active,'metadata false has no WEB writes or transaction');
$db=new Uc020bVerifierPdo();$db->returnFalseEnrollment=true;
blocked(503,fn()=>verify($db),'enrollment SELECT execute(false) fails closed');
passed($db->rollbacks===1&&!$db->active,'failed enrollment SELECT rolls back read lock');
$db=new Uc020bVerifierPdo();$db->returnFalseReceipt=true;
blocked(503,fn()=>verify($db),'receipt SELECT execute(false) fails closed');
passed($db->rollbacks===1&&!$db->active,'failed receipt SELECT rolls back read lock');
$db=new Uc020bVerifierPdo();$db->denyBegin=true;blocked(503,fn()=>verify($db),'failed BEGIN never claims a read transaction');
$db=new Uc020bVerifierPdo();$db->denyCommit=true;blocked(409,fn()=>verify($db),'failed COMMIT never claims durable confirmation');passed($db->rollbacks===1,'failed COMMIT cleaned WEB transaction');
$db=new Uc020bVerifierPdo();$db->engines[0]['ENGINE']='MyISAM';blocked(503,fn()=>verify($db),'reject nontransactional enrollment');
$db=new Uc020bVerifierPdo();$db->engines=[];blocked(503,fn()=>verify($db),'reject missing DDL');
$db=new Uc020bVerifierPdo();$db->enrollments=[];blocked(409,fn()=>verify($db),'missing enrollment');
$db=new Uc020bVerifierPdo();$db->enrollments[]=$db->enrollments[0];blocked(409,fn()=>verify($db),'duplicate enrollment');
$db=new Uc020bVerifierPdo();$db->receipts=[];blocked(409,fn()=>verify($db),'missing receipt');
$db=new Uc020bVerifierPdo();$db->receipts[]=$db->receipts[0];blocked(409,fn()=>verify($db),'duplicate receipt');
$db=new Uc020bVerifierPdo();$db->receipts[0]['REQUEST_ID']='another-request';blocked(409,fn()=>verify($db),'wrong request id');
$db=new Uc020bVerifierPdo();$db->receipts[0]['UUID_VALIDATION']='44444444-4444-4444-8444-444444444444';blocked(409,fn()=>verify($db),'wrong case uuid');
$db=new Uc020bVerifierPdo();$db->receipts[0]['CONFIRMATION_SHA256']=str_repeat('c',64);blocked(409,fn()=>verify($db),'wrong confirmation hash');
$db=new Uc020bVerifierPdo();$db->receipts[0]['RECEIPT_SHA256']=str_repeat('f',64);blocked(409,fn()=>verify($db),'tampered receipt sha');
$db=new Uc020bVerifierPdo();$db->enrollments[0]['A_PAGAR']='79.99';blocked(409,fn()=>verify($db),'changed WEB net');
$db=new Uc020bVerifierPdo();$db->enrollments[0]['TIPUS_DESC']=7;blocked(409,fn()=>verify($db),'wrong enrolled category');
$db=new Uc020bVerifierPdo();$db->enrollments[0]['VALID_DESC']=0;blocked(409,fn()=>verify($db),'uncommitted WEB decision');
$db=new Uc020bVerifierPdo();$db->enrollments[0]['CURS']='other';blocked(409,fn()=>verify($db),'wrong course');
$db=new Uc020bVerifierPdo();$db->enrollments[0]['MES']='other';blocked(409,fn()=>verify($db),'wrong edition');
$db=new Uc020bVerifierPdo();$db->receipts=[makeReceipt('APPROVED',8,1,'81.00','80.00')];blocked(409,fn()=>verify($db),'wrong original net');
$db=new Uc020bVerifierPdo();$projection=projectionData();$projection['web_receipt_sha256']=str_repeat('f',64);blocked(409,fn()=>verify($db,null,null,$projection),'DONE checksum changed');
$db=new Uc020bVerifierPdo();$projection=projectionData();$projection['web_receipt_at_utc']='2026-10-16 11:22:34';blocked(409,fn()=>verify($db,null,null,$projection),'DONE recorded time changed');
$db=new Uc020bVerifierPdo();$op=opData();$op['SOURCE_TYPE']='PAGAMENT';blocked(409,fn()=>verify($db,null,$op),'non enrollment operation');
$db=new Uc020bVerifierPdo();$op=opData();$op['SOURCE_ID']=true;blocked(409,fn()=>verify($db,null,$op),'boolean enrollment source rejected');
$db=new Uc020bVerifierPdo();$op=opData();$op['SOURCE_ID']=712.0;blocked(409,fn()=>verify($db,null,$op),'float enrollment source rejected');
$db=new Uc020bVerifierPdo();$case=caseData();$case['STATUS']='PENDING';blocked(409,fn()=>verify($db,$case),'unresolved case');
$db=new Uc020bVerifierPdo();$case=caseData();$case['DISCOUNT_TYPE']='4';blocked(409,fn()=>verify($db,$case),'USOC not sensitive');
$db=new Uc020bVerifierPdo();$db->receipts[0]['QUOTE_REVISION']='tamper';blocked(409,fn()=>verify($db),'receipt metadata tamper');
$db=new Uc020bVerifierPdo();$op=opData();$op['NET_AMOUNT']='79.99';blocked(409,fn()=>verify($db,null,$op),'frozen original net mismatch');
$db=new Uc020bVerifierPdo();$db->receipts[0]['PROPOSAL_SHA256']=str_repeat('d',64);blocked(409,fn()=>verify($db),'wrong proposal hash');
$db=new Uc020bVerifierPdo();$db->receipts[0]['UUID_OPERATION']='44444444-4444-4444-8444-444444444444';blocked(409,fn()=>verify($db),'wrong operation uuid');
$db=new Uc020bVerifierPdo();$case=caseData();$case['UUID_VALIDATION']='bad';blocked(409,fn()=>verify($db,$case),'invalid case uuid');
$db=new Uc020bVerifierPdo();$db->receipts[0]['DECISION_CODE']='REJECTED';blocked(409,fn()=>verify($db),'wrong decision code');
$db=new Uc020bVerifierPdo();$db->receipts[0]['RECORDED_AT_UTC']='2026-02-31 22:00:00';blocked(422,fn()=>verify($db),'invalid UTC datetime');
$db=new Uc020bVerifierPdo();$db->receipts[0]['NEW_NET']='80.001';blocked(422,fn()=>verify($db),'invalid money precision');
$db=new Uc020bVerifierPdo();$db->receipts[0]['VALID_DESC']=2;blocked(422,fn()=>verify($db),'wrong persisted decision contract');
$db=new Uc020bVerifierPdo();$db->receipts[0]['ID_INSC']=713;blocked(409,fn()=>verify($db),'receipt enrollment identity');
$db=new Uc020bVerifierPdo();$db->receipts[0]['RECEIPT_SHA256']=str_repeat('f',64);blocked(409,fn()=>verify($db),'rollbacks after checksum error');passed($db->rollbacks===1&&!$db->active,'WEB verification rolls back on error');
echo 'UC020b WEB receipt verifier: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed ? 1 : 0);
