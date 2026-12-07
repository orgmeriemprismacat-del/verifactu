<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountCanonicalOutcomePolicy.php';
require_once __DIR__ . '/../../src/Service/LateDiscountCanonicalOutcomeJournal.php';

use Prisma\Sif\Service\LateDiscountCanonicalOutcomeJournal;
use Prisma\Sif\Service\LateDiscountCanonicalOutcomePolicy;

final class Uc090TerminalFakePDO extends PDO
{
    public array $choice=[];
    public ?array $terminal=null;
    public bool $active=true;
    public int $inserts=0;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return new Uc090TerminalFakeStatement($this,$query);
    }
}
final class Uc090TerminalFakeStatement extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc090TerminalFakePDO $db,private string $sql) {}
    public function execute(?array $params=null):bool
    {
        $this->rows=[];$this->affected=0;
        if (str_contains($this->sql,'FROM uc090_late_discount_choice')) {
            if (($params[0]??null)===$this->db->choice['CASE_ID'])$this->rows=[$this->db->choice];
        } elseif (str_contains($this->sql,'FROM uc090_canonical_outcome')) {
            if ($this->db->terminal!==null&&($params[0]??null)===$this->db->terminal['CASE_ID'])
                $this->rows=[$this->db->terminal];
        } elseif (str_contains($this->sql,'INSERT INTO uc090_canonical_outcome')) {
            if ($this->db->terminal!==null)return false;
            [$case,$settlement,$request,$hash,$source,$payer,$option,$amount,$certHash,$json]=$params;
            $this->db->terminal=[
                'CASE_ID'=>$case,'SETTLEMENT_REQUEST_ID'=>$settlement,
                'CHOICE_REQUEST_ID'=>$request,'CHOICE_PAYLOAD_HASH'=>$hash,
                'SOURCE_FINGERPRINT'=>$source,'PAYER_PARTY_KEY'=>$payer,
                'CHOICE_OPTION'=>$option,'AMOUNT_CENTS'=>(string)$amount,
                'CERTIFICATE_HASH'=>$certHash,'CERTIFICATE_JSON'=>$json,
                'STATUS'=>'CANONICAL_EFFECTS_RECORDED',
            ];
            ++$this->db->inserts;$this->affected=1;
        } else throw new RuntimeException('Unexpected UC090 fake SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function rowCount():int{return $this->affected;}
}
$pass=0;
$ok=static function(bool $condition,string $name)use(&$pass):void{
    if(!$condition)throw new RuntimeException('UC090 terminal journal FAIL '.$name);
    ++$pass;
};
$reject=static function(callable $callback,string $name)use($ok):void{
    try{$callback();}catch(DomainException|InvalidArgumentException|LogicException $e){
        $ok(true,$name);return;
    }
    throw new RuntimeException('Expected UC090 journal rejection '.$name);
};
$hash=str_repeat('a',64);
$other=str_repeat('b',64);
$case='UC090-CASE-TEST-1';
$db=new Uc090TerminalFakePDO();
$db->choice=[
  'CASE_ID'=>$case,'SOURCE_REF'=>'SOURCE-TEST-1','PAYER_PARTY_KEY'=>'COMPANY:1',
  'SOURCE_FINGERPRINT'=>$hash,'AVAILABLE_SURPLUS_CENTS'=>'2000',
  'STATUS'=>'CHOICE_RECORDED_PENDING_SETTLEMENT','CHOICE_OPTION'=>'CREDIT_BALANCE',
  'CHOICE_REQUEST_ID'=>'CHOICE-REQUEST-1','CHOICE_PAYLOAD_HASH'=>$other,
  'CHOICE_EVIDENCE_REF'=>'private/choice-1','CHOICE_EVIDENCE_HASH'=>$hash,
];
$fiscal=[
  'correction_confirmed'=>true,'approval_case_id'=>$case,
  'correction_fingerprint'=>$hash,'invoice_scope_fingerprint'=>$other,
  'has_untreated_invoices'=>false,
];
$payer=[
  'owner_verified'=>true,'consent_verified'=>true,'source_fingerprint'=>$hash,
  'payer_party_key'=>'COMPANY:1','consent_evidence_hash'=>$hash,
  'selected_fund_lots_fingerprint'=>$other,'selected_fund_lots_complete'=>true,
];
$credit='22222222-2222-4222-8222-222222222222';
$effect=[
  'result_uuid'=>'11111111-1111-4111-8111-111111111111',
  'idempotency_key'=>'UC090|CASE:'.$case.'|CREDIT:1',
  'amount_cents'=>2000,'payer_party_key'=>'COMPANY:1',
  'choice_payload_hash'=>$other,'source_fingerprint'=>$hash,
  'canonical_receipt_hash'=>$hash,'canonical_ledger_verified'=>true,
  'movement_type'=>'CREDIT_CREATE','credit_persisted'=>true,
  'holder_verified'=>true,'uuid_credit'=>$credit,
];
$calls=0;
$journal=new LateDiscountCanonicalOutcomeJournal(
  static function(PDO $conn,array $choice)use(&$calls,$fiscal):array{
      ++$calls;return $fiscal;
  },
  static fn(PDO $conn,array $choice):array=>$payer,
  static fn(PDO $conn,array $choice):array=>[$effect],
  new LateDiscountCanonicalOutcomePolicy()
);
$pending=$journal->inspect($db,$case);
$ok($pending['status']==='CHOICE_RECORDED_PENDING_CANONICAL_OUTCOME','not posted means pending');
$ok($db->inserts===0,'status read cannot create credits or journal');
$r=$journal->record($db,$case,'SETTLEMENT-REQUEST-1');
$ok($r['status']==='CANONICAL_EFFECTS_RECORDED','canonical ACK');
$ok($r['reused']===false,'first confirmation');
$ok($r['amount_cents']===2000,'fixed money amount');
$ok($r['financial_effect_authorized']===false,'no second monetary authorization');
$ok($db->inserts===1,'one immutable terminal insert');
$r=$journal->record($db,$case,'SETTLEMENT-REQUEST-1');
$ok($r['reused']===true&&$db->inserts===1,'ACK retry reuses same proof');
$r=$journal->inspect($db,$case);
$ok($r['reused']===true&&$r['result_uuids']===$journal->inspect($db,$case)['result_uuids'],
  'read recovery returns prior posted credit');
$reject(fn()=>$journal->record($db,$case,'SETTLEMENT-REQUEST-2'),'different retry id denied');
$db->terminal['CERTIFICATE_HASH']=str_repeat('0',64);
$reject(fn()=>$journal->inspect($db,$case),'tampered hash denied');
$db->terminal['CERTIFICATE_HASH']=hash('sha256',$db->terminal['CERTIFICATE_JSON']);
$db->choice['SOURCE_FINGERPRINT']=$other;
$reject(fn()=>$journal->inspect($db,$case),'choice source drift denied');
$db->choice['SOURCE_FINGERPRINT']=$hash;
$db->choice['STATUS']='AWAITING_CHOICE';
$reject(fn()=>$journal->record($db,$case,'SETTLEMENT-REQUEST-1'),'cannot settle without choice');
$db->choice['STATUS']='CHOICE_RECORDED_PENDING_SETTLEMENT';
$db->active=false;
$reject(fn()=>$journal->inspect($db,$case),'mandatory SIF transaction');
$ok($db->inserts===1,'negative cases cannot double-create financial receipt');
echo "{$pass} PASS / 0 FAIL\n";
