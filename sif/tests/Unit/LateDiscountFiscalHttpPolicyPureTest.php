<?php

declare(strict_types=1);
require_once __DIR__.'/../../src/Service/LateDiscountFiscalHttpPolicy.php';
use Prisma\Sif\Service\LateDiscountFiscalHttpPolicy;
$pass=0;
$ok=static function(bool $value,string $label)use(&$pass):void {
    if(!$value)throw new RuntimeException('FAIL '.$label);++$pass;
};
$reject=static function(mixed $input,string $label)use($ok):void {
    try {LateDiscountFiscalHttpPolicy::parse(is_string($input)?$input:json_encode($input,JSON_THROW_ON_ERROR));}
    catch(InvalidArgumentException|JsonException){$ok(true,$label);return;}
    throw new RuntimeException('Expected rejection '.$label);
};
$source=['action'=>'preview','approval_id'=>'UC090-GRANT-42',
    'classification_event_uuid'=>'22222222-2222-4222-8222-222222222222',
    'intake_request_id'=>'11111111-1111-4111-8111-111111111111',
    'invoice_uuid'=>'33333333-3333-4333-8333-333333333333',
    'correction'=>['mode'=>'DIFERENCIES','base'=>'-20.00','reason'=>'DISCOUNT']];
foreach(['preview','status'] as $action){$p=$source;$p['action']=$action;
    $ok(LateDiscountFiscalHttpPolicy::parse(json_encode($p))===$p,'known action '.$action);}
$confirm=$source;$confirm['action']='confirm';$confirm['expected_fingerprint']=str_repeat('a',64);
$confirm['expected_binding_fingerprint']=str_repeat('b',64);
$ok(LateDiscountFiscalHttpPolicy::parse(json_encode($confirm))===$confirm,'both fiscal and commercial fingerprints');
foreach(array_keys($source) as $field){$p=$source;unset($p[$field]);$reject($p,'missing '.$field);}
foreach(['fiscal_effect_authorized','verified','payer_party_key','classification','grant_fingerprint','amount_cents'] as $key){
    $p=$source;$p[$key]=true;$reject($p,'untrusted root field '.$key);
}
foreach(['confirm','send','refund','credit','PREVIEW',''] as $action){$p=$source;$p['action']=$action;$reject($p,'invalid action/confirm without preview '.$action);}
foreach(['{','[]','null','"text"','123',str_repeat(' ',32769)] as $json)$reject($json,'JSON shape/bounds');
foreach([null,[],['x'],'{}',42] as $value){$p=$source;$p['correction']=$value;$reject($p,'invalid correction object');}
foreach(['invoice_uuid','intake_request_id','classification_event_uuid'] as $key){
    foreach([null,5,[],str_repeat('0',36),'11111111-1111-4111-8111-11111111111Z'] as $bad){
        $p=$source;$p[$key]=$bad;$reject($p,'malformed '.$key);
    }
}
$p=$source;$p['intake_request_id']='11111111-1111-1111-8111-111111111111';$reject($p,'intake not UUIDv4');
foreach(['expected_fingerprint','expected_binding_fingerprint'] as $key){
    foreach(['',null,[],str_repeat('F',64),str_repeat('a',63)] as $bad){$p=$confirm;$p[$key]=$bad;$reject($p,'invalid '.$key);}
}
$p=$source;$p['expected_fingerprint']=str_repeat('a',64);$reject($p,'unexpected confirm-only field');
echo "$pass PASS / 0 FAIL\n";
