<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCommercialDecisionPolicy.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentVerifiedDecisionReader.php';

use Prisma\Sif\Service\LateDiscountPostpaymentCommercialDecisionPolicy;
use Prisma\Sif\Service\LateDiscountPostpaymentVerifiedDecisionReader;

final class Uc090ReplayTimePDO extends PDO {
    public function __construct() {}
    public function inTransaction():bool{return true;}
}
$db=new Uc090ReplayTimePDO();
$request='44444444-4444-4444-8444-444444444444';
$payment='11111111-1111-4111-8111-111111111111';
$source='UC090.REQUEST.'.str_repeat('c',64);
$sourceHash=str_repeat('a',64);$quoteHash=str_repeat('b',64);
$intake=[
 'request_id'=>$request,'source_ref'=>$source,'source_fingerprint'=>$sourceHash,
 'id_insc'=>42,'idpag'=>27,'uuid_payment'=>$payment,'requested_discount_type'=>5,
 'status'=>'PENDING_COMMERCIAL_REVIEW','commercial_approval_granted'=>false,
 'financial_effect_authorized'=>false,'frozen_payment_cents'=>10000,
 'snapshot'=>['charge_at'=>'2026-10-26 12:00:00','uuid_payment'=>$payment,
  'id_insc'=>42,'requested_discount_type'=>5],
];
$rule=['origin'=>'AUTHORIZED_RULE_REGISTRY','enabled'=>true,'rule_ref'=>'DOC-RULE-5',
 'rule_version'=>'v2','discount_type'=>5,'valid_from'=>'2026-01-01 00:00:00',
 'valid_to'=>'2026-12-31 23:59:59','max_retroactive_days'=>45,
 'allows_stacking'=>false];
$quote=['origin'=>'LOCKED_PRICING_AUTHORITY','confirmed'=>true,'currency'=>'EUR',
 'id_insc'=>42,'uuid_payment'=>$payment,'intake_source_hash'=>$sourceHash,
 'rule_ref'=>'DOC-RULE-5','rule_version'=>'v2','before_net_cents'=>10000,
 'after_net_cents'=>8000,'line_ref'=>'INSCRIPCIO-42-L1',
 'original_quote_hash'=>$quoteHash,'applied_discount_codes'=>[],
 'stacking_compatibility_verified'=>true,
 'approved_price_fingerprint'=>str_repeat('d',64),'approved_at'=>'2026-10-26 13:00:00'];
$proof=['origin'=>'VERIFIED_PRIVATE_REVIEW','request_id'=>$request,'id_insc'=>42,
 'discount_type'=>5,'rule_ref'=>'DOC-RULE-5','rule_version'=>'v2',
 'original_quote_hash'=>$quoteHash,'reviewer_id'=>'secretaria-A',
 'reason_code'=>'PROVA_DOCUMENTAL','evidence_ref'=>'discount-evidence/receipt-id.bin',
 'evidence_hash'=>str_repeat('e',64),'eligibility_verified'=>true,
 'retroactivity_verified'=>true,'subject_verified'=>true,
 'approved_price_fingerprint'=>$quote['approved_price_fingerprint'],
 'reviewed_at'=>'2026-10-26 14:00:00'];
$actor=['actor_id'=>'secretaria-A','roles'=>['UC090_DECIDE']];
$service=new LateDiscountPostpaymentVerifiedDecisionReader(
 $request,$actor,new LateDiscountPostpaymentCommercialDecisionPolicy(['UC090_DECIDE']),
 static fn(PDO $db,string $id,int $insc,string $pay):array=>$intake,
 static fn(PDO $db,array $i):array=>$rule,
 static function(PDO $db,array $i,array $r)use(&$quote):array{return $quote;},
 static function(PDO $db,array $i,array $r,array $q)use(&$proof):array{return $proof;},
 static fn(PDO $db,string $actor,array $i):bool=>true
);
$call=static fn():array=>$service($db,'UC090-APPROVAL-01','UC090-REQUEST-01',$source,42,$payment);
$pass=0;
$ok=static function(bool $v,string $m)use(&$pass):void{
 if(!$v)throw new RuntimeException('UC090 replay FAIL '.$m);++$pass;
};
$reject=static function(callable $fn,string $m)use($ok):void{
 try{$fn();}catch(DomainException $e){$ok(true,$m);return;}
 throw new RuntimeException('UC090 replay expected denial '.$m);
};
$first=$call();
$ok($first['approved_at']==='2026-10-26 14:00:00','latest durable human confirmation timestamp');
$ok($first['after_net_cents']===8000,'frozen amount');
// Cross a real wall-clock second: a DateTime('now') would fail equivalence.
sleep(2);
$second=$call();
$ok($first===$second,'business replay remains byte-for-byte identical after time advances');
$old=$proof;$proof['reviewed_at']='INVALID';
$reject($call,'malformed review time denied');$proof=$old;
$old=$quote;$quote['approved_at']='2030-01-01 00:00:00';
$reject($call,'future price human time denied');$quote=$old;
$old=$quote;unset($quote['approved_at']);
$reject($call,'missing frozen price approval time denied');$quote=$old;
$old=$proof;unset($proof['reviewed_at']);
$reject($call,'missing reviewed evidence timestamp denied');$proof=$old;
$ok($pass===7,'all approval replay checks');
echo "$pass PASS / 0 FAIL\n";
