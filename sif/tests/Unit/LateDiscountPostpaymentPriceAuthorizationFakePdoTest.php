<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if ($id!==42 || !$db->inTransaction())throw new \LogicException('Not a locked enrollment');
        }
    }
}
namespace Prisma\Sif\Service {
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            if ($request!=='44444444-4444-4444-8444-444444444444' || $id!==42
                || $payment!=='11111111-1111-4111-8111-111111111111') {
                throw new \DomainException('Foreign intake');
            }
            return $GLOBALS['uc090_fake_intake'];
        }
    }
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(private array $roles,private string $action='UC090_APPROVE_POSTPAY'){}
        public function allowed(\PDO $db,string $actor,array $roles,array $intake):bool {
            if($this->action!=='UC090_AUTHORIZE_PRICE'||$actor!=='pricing-admin'||
                !in_array('UC090_PRICE_ROLE',$roles,true)||$GLOBALS['uc090_fake_denied']) {
                throw new \DomainException('No live price grant');
            }
            return true;
        }
    }
    final class LateDiscountPostpaymentRuleRegistryReader {
        public function inspect(\PDO $db,array $intake):array {
            return $GLOBALS['uc090_fake_rule'];
        }
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $intake):array {
            return $GLOBALS['uc090_fake_f1'];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentPriceAuthorizationJournal.php';
use Prisma\Sif\Service\LateDiscountPostpaymentPriceAuthorizationJournal;

final class Uc090PricePDO extends PDO {
    public bool $active=true;
    public ?array $row=null;
    public int $writes=0;
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new Uc090PriceStmt($this,$sql);
    }
}
final class Uc090PriceStmt extends PDOStatement {
    private array $rows=[];
    private int $changed=0;
    public function __construct(private Uc090PricePDO $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $this->rows=[];$this->changed=0;
        if(str_contains($this->sql,'SELECT * FROM uc090_postpayment_price_authority')) {
            if($this->db->row!==null)$this->rows=[$this->db->row];
        }elseif(str_contains($this->sql,'INSERT INTO uc090_postpayment_price_authority')) {
            if($this->db->row!==null)return false;
            [$request,$id,$pay,$source,$type,$rule,$version,$original,$before,$after,$actor,$date,$state,$hash]=$params;
            $this->db->row=['REQUEST_ID'=>$request,'ID_INSC'=>(string)$id,'UUID_PAYMENT'=>$pay,
                'INTAKE_SOURCE_HASH'=>$source,'DISCOUNT_TYPE'=>(string)$type,
                'RULE_REF'=>$rule,'RULE_VERSION'=>$version,'ORIGINAL_QUOTE_HASH'=>$original,
                'BEFORE_NET_CENTS'=>(string)$before,'AFTER_NET_CENTS'=>(string)$after,
                'APPROVED_BY'=>$actor,'APPROVED_AT'=>$date,'STATUS'=>$state,'SNAPSHOT_HASH'=>$hash];
            ++$this->db->writes;$this->changed=1;
        }else throw new RuntimeException('Unexpected SQL:'.$this->sql);
        return true;
    }
    public function rowCount():int{return $this->changed;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$GLOBALS['uc090_fake_denied']=false;
$GLOBALS['uc090_fake_intake']=[
    'status'=>'PENDING_COMMERCIAL_REVIEW',
    'request_id'=>'44444444-4444-4444-8444-444444444444',
    'id_insc'=>42,'uuid_payment'=>'11111111-1111-4111-8111-111111111111',
    'source_fingerprint'=>str_repeat('a',64),'requested_discount_type'=>5,
    'snapshot'=>['charge_at'=>'2026-10-26 12:00:00'],
];
$GLOBALS['uc090_fake_rule']=[
    'rule_ref'=>'UC090_RULE_DOC_5','rule_version'=>'2026A',
    'max_retroactive_days'=>30,
    'allows_stacking'=>true,
];
$GLOBALS['uc090_fake_f1']=[
    'before_net_cents'=>10000,
    'after_net_cents'=>null,
    'original_quote_hash'=>str_repeat('b',64),
];
$pass=0;
$check=static function(bool $v,string $msg) use (&$pass):void {
    if(!$v)throw new RuntimeException('UC090 price authority FAIL '.$msg);
    ++$pass;
};
$deny=static function(callable $job,string $msg)use($check):void {
    try{$job();}catch(DomainException|InvalidArgumentException|LogicException $e){$check(true,$msg);return;}
    throw new RuntimeException('Expected denial '.$msg);
};
$db=new Uc090PricePDO();
$service=new LateDiscountPostpaymentPriceAuthorizationJournal(['UC090_PRICE_ROLE']);
$actor=['actor_id'=>'pricing-admin','roles'=>['UC090_PRICE_ROLE']];
$request=$GLOBALS['uc090_fake_intake']['request_id'];
$payment=$GLOBALS['uc090_fake_intake']['uuid_payment'];
$original=$GLOBALS['uc090_fake_f1']['original_quote_hash'];
$now=new DateTimeImmutable('2026-10-27 00:00:00',new DateTimeZone('UTC'));
$call=static fn(int $net=8000,string $sha='')=> $service->authorize($db,$actor,$request,42,
    $payment,$net,$sha===''?$original:$sha,$now);
$a=$call();
$check($a['status']==='PRICE_AUTHORIZED_REVIEW_PENDING','only case-level price authorized');
$check($a['after_net_cents']===8000,'exact approved cents');
$check($a['reused']===false&&$db->writes===1,'single immutable price write');
$check($a['financial_effect_authorized']===false && $a['fiscal_effect_authorized']===false,'no fiscal/bank effect');
$line=$service->readForPreparation($db,$GLOBALS['uc090_fake_intake'],$GLOBALS['uc090_fake_rule'],
    $GLOBALS['uc090_fake_f1'],'pricing-admin');
$check($line['origin']==='AUTHORIZED_CASE_PRICE_DECISION' && $line['after_net_cents']===8000,'read trusted server price');
$check($line['original_quote_hash']===$original,'F1 original quote preserved');
$now=new DateTimeImmutable('2026-10-27 01:00:00',new DateTimeZone('UTC'));
$b=$call();
$check($b['reused']===true && $b['price_source_hash']===$a['price_source_hash'],'same price replay stable despite wall clock');
$deny(fn()=>$call(7000),'different amount cannot reuse request ID');
$deny(fn()=>$call(10000),'no zero reduction');
$deny(fn()=>$call(-1),'negative price cannot be proposed');
$deny(fn()=>$call(10001),'cannot increase F1 original price');
$deny(fn()=>$call(8000,str_repeat('c',64)),'stale F1 digest denies approval');
$old=$GLOBALS['uc090_fake_rule'];$GLOBALS['uc090_fake_rule']['allows_stacking']=false;
$deny(fn()=>$call(),'nonstackable rule requires historical discount proof');$GLOBALS['uc090_fake_rule']=$old;
$GLOBALS['uc090_fake_denied']=true;
$deny(fn()=>$call(),'case price authority can be revoked');
$GLOBALS['uc090_fake_denied']=false;
$originalRow=$db->row;$db->row['SNAPSHOT_HASH']=str_repeat('0',64);
$deny(fn()=>$call(),'modified stored price digest rejected');
$db->row=$originalRow;
$old=$GLOBALS['uc090_fake_rule'];$GLOBALS['uc090_fake_rule']['rule_version']='2026B';
$deny(fn()=>$call(),'rule version drift denied');$GLOBALS['uc090_fake_rule']=$old;
$old=$GLOBALS['uc090_fake_f1'];$GLOBALS['uc090_fake_f1']['before_net_cents']=9000;
$deny(fn()=>$call(),'original invoice price drift denied');$GLOBALS['uc090_fake_f1']=$old;
$db->active=false;
$deny(fn()=>$call(),'writer requires owned transaction');
$db->active=true;
$check($db->writes===1,'all failing paths leave one original decision');
$check($pass===19,'all exact source authority tests');
echo "$pass PASS / 0 FAIL\n";
}
