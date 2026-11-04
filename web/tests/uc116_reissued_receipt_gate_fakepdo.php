<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/Uc116ReissuedReceiptGate.php';
final class ReissuePdo extends PDO {
    public array $audits=[];
    public array $params=[];
    public function __construct() {}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        if (!str_contains($sql,'FROM uc107_confirmation_reissue_audit')
            || str_contains($sql,'UPDATE ') || str_contains($sql,'INSERT ')) {
            throw new RuntimeException('Unexpected SQL');
        }
        return new ReissueStatement($this,$sql);
    }
}
final class ReissueStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private ReissuePdo $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $this->db->params=$params??[];$this->rows=[];
        foreach($this->db->audits as $row) {
            if((int)$row['ENROLLMENT_ID'] !== (int)$params[0]
                || $row['TOKEN_SHA256'] !== $params[1]
                || !in_array($row['CHANNEL'],['PORTAL','SECRETARIA'],true)
                || (int)$row['AGE_SECONDS'] > (int)$params[2]) continue;
            $this->rows[]=$row;
        }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array{return array_slice($this->rows,0,2);}
}
$checks=0;
function assertOk(bool $condition,string $name):void {global $checks;if(!$condition)throw new RuntimeException('FAIL '.$name);$checks++;}
function blocked(callable $call,string $label,int $expected):void {
    try {$call();}
    catch(RuntimeException $error) {assertOk($error->getCode()===$expected,$label);return;}
    throw new RuntimeException('Unexpectedly allowed '.$label);
}
$token='uc107v2.'.str_repeat('A',44);
$hash=hash('sha256',$token);
$record=['REQUEST_HASH'=>str_repeat('e',64),'CHANNEL'=>'PORTAL','ENROLLMENT_ID'=>42,
  'TOKEN_SHA256'=>$hash,'ACTOR_ID'=>'actor-1','VERIFICATION_REF'=>'SELF_SERVICE','AGE_SECONDS'=>20];
$db=new ReissuePdo();$db->audits=[$record];
putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('WEB_UC116_REISSUED_RECEIPT_ENABLED=1');
putenv('WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS=300');
$r=Uc116ReissuedReceiptGate::authorize($db,42,$token);
assertOk(strlen($r['capability_hash'])===64,'capability hash');
assertOk($r['capability_hash']!==$hash,'hash domain separated');
assertOk($r['audit_request_hash']===$record['REQUEST_HASH'],'audit correlated');
assertOk($db->params===[42,$hash,300],'fixed server-side audit lookup');
$db->audits[0]['CHANNEL']='SECRETARIA';
assertOk(Uc116ReissuedReceiptGate::authorize($db,42,$token)['capability_hash']===$r['capability_hash'],'secretary recovery');
$db->audits[0]['CHANNEL']='PORTAL';
foreach ([['ACTOR_ID',''],['VERIFICATION_REF',''],['REQUEST_HASH','bad'],['TOKEN_SHA256',str_repeat('a',64)]] as [$key,$value]){
    $db->audits=[$record];$db->audits[0][$key]=$value;
    blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,42,$token),$key.' malformed',403);
}
$db->audits=[];
blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,42,$token),'no audit',403);
$db->audits=[$record,$record];
blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,42,$token),'ambiguous reissue',403);
$db->audits=[$record];
blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,41,$token),'different enrollment',403);
blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,42,'not-a-v2'),'wrong token grammar',403);
$db->audits[0]['AGE_SECONDS']=301;
blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,42,$token),'reissue expired',403);
$db->audits[0]['AGE_SECONDS']=20;
foreach ([['WEB_UC116_REISSUED_RECEIPT_ENABLED','0'],['UC107_CONFIRMATION_RECOVERY_ENABLED','0'],
 ['SIF_ENV','production'],['SIF_ENV','test'],['WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS','30'],
 ['WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS','901'],['WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS','']
] as [$key,$value]){
    $original=getenv($key);putenv($key.'='.$value);
    blocked(fn()=>Uc116ReissuedReceiptGate::authorize($db,42,$token),'disabled '.$key.'='.$value,503);
    putenv($key.'='.$original);
}
assertOk(Uc116ReissuedReceiptGate::authorize($db,42,$token)['capability_hash']===$r['capability_hash'],'gate still valid');
echo "UC116 audited reissue gate: $checks PASS / 0 FAIL\n";
