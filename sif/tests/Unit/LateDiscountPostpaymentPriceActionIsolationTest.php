<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCaseAccess.php';

use Prisma\Sif\Service\LateDiscountPostpaymentCaseAccess;

final class Uc090ActionDB extends PDO {
    public bool $active=true;
    public array $intake=[];
    public array $grant=[];
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $opts=[]):PDOStatement|false{
        return new Uc090ActionStmt($this,$sql);
    }
}
final class Uc090ActionStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Uc090ActionDB $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $this->rows=[];
        if(str_contains($this->sql,'FROM uc090_postpayment_request')){
            $this->rows=[$this->db->intake];
        }elseif(str_contains($this->sql,'FROM uc090_postpayment_reviewer_grant')){
            $g=$this->db->grant;
            if(($params[0]??null)===$g['REQUEST_ID']&&($params[1]??null)===$g['ACTOR_ID']
                &&($params[2]??null)===$g['ACTION_CODE']&&$g['REVOKED_AT']===null
                &&$g['EXPIRES_AT']>gmdate('Y-m-d H:i:s'))$this->rows=[$g];
        }else throw new RuntimeException('Unexpected SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$pass=0;
$ok=static function(bool $truth,string $msg)use(&$pass):void{
    if(!$truth)throw new RuntimeException('UC090 separate grant FAIL '.$msg);++$pass;
};
$deny=static function(callable $job,string $msg)use($ok):void{
    try{$job();}catch(DomainException|InvalidArgumentException|LogicException $e){$ok(true,$msg);return;}
    throw new RuntimeException('Expected denial: '.$msg);
};
$req='44444444-4444-4444-8444-444444444444';
$pay='11111111-1111-4111-8111-111111111111';
$hash=str_repeat('a',64);
$source='UC090.REQUEST.'.hash('sha256','42|5');
$claim=['request_id'=>$req,'source_ref'=>$source,'source_fingerprint'=>$hash,
    'id_insc'=>42,'uuid_payment'=>$pay,'requested_discount_type'=>5,
    'status'=>'PENDING_COMMERCIAL_REVIEW'];
$db=new Uc090ActionDB();
$db->intake=['REQUEST_ID'=>$req,'SOURCE_REF'=>$source,'SOURCE_HASH'=>$hash,'ID_INSC'=>'42',
    'UUID_PAYMENT'=>$pay,'REQUESTED_DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING_COMMERCIAL_REVIEW'];
$db->grant=['REQUEST_ID'=>$req,'ACTOR_ID'=>'secretaria','ACTION_CODE'=>'UC090_AUTHORIZE_PRICE',
    'GRANTED_BY'=>'director','REVOKED_AT'=>null,'EXPIRES_AT'=>'2099-01-01 00:00:00'];
$price=new LateDiscountPostpaymentCaseAccess(['UC090_PRICE_ROLE'],'UC090_AUTHORIZE_PRICE');
$approval=new LateDiscountPostpaymentCaseAccess(['UC090_PRICE_ROLE'],'UC090_APPROVE_POSTPAY');
$ok($price->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),'correct role + price grant');
$deny(fn()=>$approval->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),
    'price grant is not a commercial grant');
$db->grant['ACTION_CODE']='UC090_APPROVE_POSTPAY';
$deny(fn()=>$price->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),
    'general commercial approval cannot authorize price');
$ok($approval->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),
    'general approval has its distinct matching grant');
$db->grant['ACTION_CODE']='UC090_AUTHORIZE_PRICE';
$deny(fn()=>$price->allowed($db,'other',['UC090_PRICE_ROLE'],$claim),'actor mismatch');
$deny(fn()=>$price->allowed($db,'secretaria',['UC090_INTAKE'],$claim),'role mismatch');
$db->grant['REVOKED_AT']='2026-10-27 00:00:00';
$deny(fn()=>$price->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),'revoked grant');
$db->grant['REVOKED_AT']=null;$db->grant['EXPIRES_AT']='2020-01-01 00:00:00';
$deny(fn()=>$price->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),'expired grant');
$db->grant['EXPIRES_AT']='2099-01-01 00:00:00';
$deny(fn()=>new LateDiscountPostpaymentCaseAccess(['UC090_PRICE_ROLE'],'ANY'),
    'unknown action forbidden');
$db->active=false;
$deny(fn()=>$price->allowed($db,'secretaria',['UC090_PRICE_ROLE'],$claim),'transaction required');
$ok($pass===10,'all distinct action cases');
echo "$pass PASS / 0 FAIL\n";
