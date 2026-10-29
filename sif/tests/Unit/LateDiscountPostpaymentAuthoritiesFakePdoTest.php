<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCaseAccess.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentRuleRegistryReader.php';

use Prisma\Sif\Service\LateDiscountPostpaymentCaseAccess;
use Prisma\Sif\Service\LateDiscountPostpaymentRuleRegistryReader;

final class Uc090AuthoritiesDb extends PDO {
    public bool $active = true;
    public array $intake = [];
    public array $grant = [];
    public array $rules = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return new Uc090AuthoritiesStmt($this, $query);
    }
}
final class Uc090AuthoritiesStmt extends PDOStatement {
    private array $rows = [];
    public function __construct(private Uc090AuthoritiesDb $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $this->rows=[];
        if (str_contains($this->sql, 'FROM uc090_postpayment_request')) {
            if ($params[0] === ($this->db->intake['REQUEST_ID'] ?? null)) $this->rows=[$this->db->intake];
        } elseif (str_contains($this->sql, 'FROM uc090_postpayment_reviewer_grant')) {
            $g=$this->db->grant;
            if ($g !== [] && $params[0]===$g['REQUEST_ID'] && $params[1]===$g['ACTOR_ID']
                && $params[2]===$g['ACTION_CODE'] && $g['REVOKED_AT']===null
                && $g['EXPIRES_AT'] > gmdate('Y-m-d H:i:s')) $this->rows=[$g];
        } elseif (str_contains($this->sql, 'FROM uc090_postpayment_rule_registry')) {
            $this->rows=array_values(array_filter($this->db->rules, static fn(array $row):bool =>
                (string)$row['DISCOUNT_TYPE']===(string)$params[0]
                && $row['STATUS']==='APPROVED' && $row['VALID_FROM']<=$params[1]
                && $row['VALID_TO'] >= $params[2]));
        } else throw new RuntimeException('UC090 unexpected SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
$pass=0;
$ok=static function(bool $truth, string $label) use (&$pass): void {
    if (!$truth) throw new RuntimeException('UC090 authorities FAIL: '.$label);
    ++$pass;
};
$deny=static function(callable $call, string $label) use ($ok): void {
    try { $call(); } catch (DomainException|LogicException|InvalidArgumentException $error) {
        $ok(true, $label); return;
    }
    throw new RuntimeException('Expected UC090 denial: '.$label);
};
$request='44444444-4444-4444-8444-444444444444';
$payment='11111111-1111-4111-8111-111111111111';
$source='UC090.REQUEST.'.hash('sha256', '42|5');
$hash=str_repeat('a',64);
$claim=['request_id'=>$request,'source_ref'=>$source,'source_fingerprint'=>$hash,
    'id_insc'=>42,'uuid_payment'=>$payment,'requested_discount_type'=>5,
    'status'=>'PENDING_COMMERCIAL_REVIEW','snapshot'=>['charge_at'=>'2026-10-26 12:00:00']];
$db=new Uc090AuthoritiesDb();
$db->intake=['REQUEST_ID'=>$request,'SOURCE_REF'=>$source,'SOURCE_HASH'=>$hash,
    'ID_INSC'=>'42','UUID_PAYMENT'=>$payment,'REQUESTED_DISCOUNT_TYPE'=>'5',
    'STATUS'=>'PENDING_COMMERCIAL_REVIEW'];
$db->grant=['REQUEST_ID'=>$request,'ACTOR_ID'=>'secretaria-A',
    'ACTION_CODE'=>'UC090_APPROVE_POSTPAY','GRANTED_BY'=>'direction',
    'REVOKED_AT'=>null,'EXPIRES_AT'=>'2099-12-31 00:00:00'];
$db->rules=[['DISCOUNT_TYPE'=>'5','RULE_REF'=>'DOC-RULE-5','RULE_VERSION'=>'v1',
    'VALID_FROM'=>'2026-01-01 00:00:00','VALID_TO'=>'2099-12-31 23:59:59',
    'MAX_RETROACTIVE_DAYS'=>'90','ALLOWS_STACKING'=>'0','APPROVED_BY'=>'direction',
    'APPROVED_AT'=>'2026-09-01 00:00:00','STATUS'=>'APPROVED']];
$access=new LateDiscountPostpaymentCaseAccess(['SECRETARIA_APPROVER']);
$ruleReader=new LateDiscountPostpaymentRuleRegistryReader();
$ok($access->allowed($db,'secretaria-A',['SECRETARIA_APPROVER'],$claim)===true,'live case grant');
$r=$ruleReader->inspect($db,$claim);
$ok($r['origin']==='AUTHORIZED_RULE_REGISTRY','private rule origin');
$ok($r['rule_version']==='v1' && $r['max_retroactive_days']===90,'version and retroactivity');
$ok($r['allows_stacking']===false,'no implicit stacking');
$deny(fn()=>new LateDiscountPostpaymentCaseAccess([]),'deny no configured roles');
$deny(fn()=>$access->allowed($db,'secretaria-A',['UC116_READ'],$claim),'deny inherited UC116 role');
$deny(fn()=>$access->allowed($db,'other',['SECRETARIA_APPROVER'],$claim),'deny wrong actor');
$old=$db->grant; $db->grant=[];
$deny(fn()=>$access->allowed($db,'secretaria-A',['SECRETARIA_APPROVER'],$claim),'deny missing case grant');
$db->grant=$old; $db->grant['REVOKED_AT']='2026-10-27 00:00:00';
$deny(fn()=>$access->allowed($db,'secretaria-A',['SECRETARIA_APPROVER'],$claim),'deny revoked grant');
$db->grant=$old; $db->grant['EXPIRES_AT']='2020-01-01 00:00:00';
$deny(fn()=>$access->allowed($db,'secretaria-A',['SECRETARIA_APPROVER'],$claim),'deny expired grant');
$db->grant=$old; $db->intake['SOURCE_HASH']=str_repeat('0',64);
$deny(fn()=>$access->allowed($db,'secretaria-A',['SECRETARIA_APPROVER'],$claim),'deny tampered intake');
$db->intake['SOURCE_HASH']=$hash;
$oldRule=$db->rules; $db->rules=[];
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny absent retroactive rule');
$db->rules=$oldRule; $db->rules[]=$db->rules[0];
$db->rules[1]['RULE_VERSION']='v2';
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny overlapping approved rules');
$db->rules=$oldRule; $db->rules[0]['MAX_RETROACTIVE_DAYS']='0';
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny unapproved retroactivity');
$db->rules=$oldRule; $db->rules[0]['ALLOWS_STACKING']='2';
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny invalid stacking rule');
$db->rules=$oldRule; $db->rules[0]['VALID_TO']='2026-10-20 00:00:00';
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny rule not valid when paid');
$db->rules=$oldRule; $db->rules[0]['APPROVED_AT']='9999-12-31 00:00:00';
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny unapproved future rule');
$db->active=false;
$deny(fn()=>$access->allowed($db,'secretaria-A',['SECRETARIA_APPROVER'],$claim),'deny no SIF transaction for grants');
$deny(fn()=>$ruleReader->inspect($db,$claim),'deny no SIF transaction for rules');
$ok($pass===19,'count of all protected cases');
echo "$pass PASS / 0 FAIL\n";
