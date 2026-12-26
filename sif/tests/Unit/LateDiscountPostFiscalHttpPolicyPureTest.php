<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountFiscalHttpPolicy.php';
require_once __DIR__.'/../../../intranet/SifInternalLateDiscountFiscalClient.php';
require_once __DIR__.'/../../../intranet/UC090SecretarySettlementPreview.php';

use Prisma\Sif\Service\LateDiscountFiscalHttpPolicy;

set_error_handler(static function(int $severity,string $message,string $file,int $line):never {
    throw new ErrorException($message,0,$severity,$file,$line);
});
$pass=0;
$ok=static function(bool $v,string $name)use(&$pass):void {if(!$v)throw new RuntimeException('FAIL '.$name);++$pass;};
$deny=static function(callable $f,string $name)use($ok):void {
    try{$f();}catch(InvalidArgumentException|RuntimeException|JsonException $e){$ok(true,$name);return;}
    throw new RuntimeException('Expected rejection '.$name);
};
$base=['action'=>'settlement-preview','approval_id'=>'UC090-CASE-HTTP-1',
    'classification_event_uuid'=>'11111111-1111-4111-8111-111111111111',
    'intake_request_id'=>'22222222-2222-4222-8222-222222222222',
    'invoice_uuid'=>'33333333-3333-4333-8333-333333333333',
    'correction'=>['mode'=>'DIFERENCIES','amount'=>'-20.00']];
$parse=static fn(array $p)=>LateDiscountFiscalHttpPolicy::parse(json_encode($p,JSON_THROW_ON_ERROR));
$ok($parse($base)===$base,'new reconciliation preview shape accepted');
$hash=str_repeat('a',64);
$opening=$base;$opening['action']='open-choice';$opening['expected_reconciliation_fingerprint']=$hash;
$ok($parse($opening)===$opening,'new opening requires exact fingerprint');
$missing=$base;$missing['action']='open-choice';$deny(fn()=>$parse($missing),'opening without preview fingerprint');
foreach(['payer_party_key'=>'INJECTED','available_surplus_cents'=>2000,'choice'=>'REFUND',
    'verified'=>true,'actor_id'=>'attacker','source_ref'=>'fake','recipient'=>'other@example.invalid'] as $key=>$value) {
    $bad=$opening;$bad[$key]=$value;$deny(fn()=>$parse($bad),'browser cannot inject '.$key);
}
$bad=$opening;$bad['expected_reconciliation_fingerprint']='bad';$deny(fn()=>$parse($bad),'invalid opening fingerprint');
$bad=$base;$bad['expected_reconciliation_fingerprint']=$hash;$deny(fn()=>$parse($bad),'preview cannot accept extra fields');
$bad=$base;$bad['action']='choose';$deny(fn()=>$parse($bad),'not a payer choice endpoint');
$bad=$base;$bad['action']='refund';$deny(fn()=>$parse($bad),'not a refund endpoint');
foreach(['preview','status'] as $action){$p=$base;$p['action']=$action;$ok($parse($p)===$p,'existing fiscal '.$action.' preserved');}
$p=$base;$p['action']='confirm';$p['expected_fingerprint']=$hash;$p['expected_binding_fingerprint']=$hash;
$ok($parse($p)===$p,'existing fiscal confirmation preserved');
$deny(fn()=>LateDiscountFiscalHttpPolicy::parse(str_repeat(' ',32769)),'request size bounded');
$deny(fn()=>LateDiscountFiscalHttpPolicy::parse('{broken'),'JSON invalid');
putenv('SIF_ENV=development');
$secret=str_repeat('test-only-',8);
$client=new SifInternalLateDiscountFiscalClient('synthetic-key',$secret);
foreach([$base,$opening] as $payload) {
    $wire=$client->prepare('secretaria',['FISCAL'],$payload);$headers=[];
    foreach($wire['headers'] as $header)if(str_contains($header,': ')){[$key,$value]=explode(': ',$header,2);$headers[$key]=$value;}
    $canonical=implode("\n",['POST','/api/late-discount/fiscal.php',$headers['X-SIF-Timestamp'],
        $headers['X-SIF-Request-Id'],'secretaria','FISCAL',hash('sha256',$wire['body'])]);
    $ok(hash_equals(hash_hmac('sha256',$canonical,$secret),$headers['X-SIF-Signature']),'HMAC signs new '.$payload['action']);
    $ok(json_decode($wire['body'],true,32,JSON_THROW_ON_ERROR)===$payload,'transport keeps exact business payload');
}
$bad=$base;$bad['action']='choose';$deny(fn()=>$client->prepare('secretaria',['FISCAL'],$bad),'client cannot send customer choice');
$deny(fn()=>$client->prepare("forged\nheader",['FISCAL'],$base),'actor header injection denied');
$case=$base['approval_id'];$invoice=$base['invoice_uuid'];$now=1000;
$result=['case_id'=>$case,'invoice_uuid'=>$invoice,'status'=>'SURPLUS_VERIFIED_CHOICE_PREVIEW',
    'reconciliation_fingerprint'=>$hash,'available_surplus_cents'=>2000,'remaining_debt_cents'=>0,
    'paid_cents'=>10000,'after_net_cents'=>8000,'choice_case_opened'=>false,'notification_queued'=>false,
    'choice_case_exists'=>false,'choice_status'=>null,'customer_consent_verified'=>false,
    'financial_effect_authorized'=>false,'notification_dispatched_by_this_call'=>false];
$safe=UC090SecretarySettlementPreview::safeResult($result,$case,$invoice,'settlement-preview');
$ok(!isset($safe['reconciliation_fingerprint'])&&!isset($safe['payer_party_key']),'browser receives no source proof or private owner');
$session=[];UC090SecretarySettlementPreview::remember($session,$hash,$result,$now);
$ok(UC090SecretarySettlementPreview::proofForOpen($session,$hash,'1',$now)===$hash,'displayed source bound in authenticated session');
$deny(fn()=>UC090SecretarySettlementPreview::proofForOpen($session,$hash,'0',$now),'operator confirmation explicit');
$deny(fn()=>UC090SecretarySettlementPreview::proofForOpen($session,$hash,true,$now),'boolean is not canonical checkbox confirmation');
$deny(fn()=>UC090SecretarySettlementPreview::proofForOpen($session,str_repeat('b',64),'1',$now),'another actor or case form hash');
$deny(fn()=>UC090SecretarySettlementPreview::proofForOpen($session,$hash,'1',$now-1),'future preview timestamp denied');
$ok(UC090SecretarySettlementPreview::proofForOpen($session,$hash,'1',$now+1800)===$hash,'TTL boundary');
$deny(fn()=>UC090SecretarySettlementPreview::proofForOpen($session,$hash,'1',$now+1801),'expired preview denied');
$deny(fn()=>UC090SecretarySettlementPreview::proofForOpen([],$hash,'1',$now),'missing displayed preview');
foreach(['available_surplus_cents'=>2001,'remaining_debt_cents'=>1000,'paid_cents'=>10000.0,
    'customer_consent_verified'=>true,'financial_effect_authorized'=>true,'notification_dispatched_by_this_call'=>true,
    'choice_case_exists'=>true] as $key=>$value) {
    $bad=$result;$bad[$key]=$value;
    $deny(fn()=>UC090SecretarySettlementPreview::safeResult($bad,$case,$invoice,'settlement-preview'),'forged/inconsistent ACK '.$key);
}
$deny(fn()=>UC090SecretarySettlementPreview::safeResult($result,'WRONG-CASE',$invoice,'settlement-preview'),'wrong case ACK');
$debt=$result;$debt['status']='FISCAL_CORRECTION_RECORDED_NO_SURPLUS';$debt['available_surplus_cents']=0;
$debt['paid_cents']=5000;$debt['remaining_debt_cents']=3000;
$ok(UC090SecretarySettlementPreview::safeResult($debt,$case,$invoice,'settlement-preview')['remaining_debt_cents']===3000,'no-surplus safe output');
UC090SecretarySettlementPreview::remember($session,$hash,$debt,$now);
$ok(!isset($session['uc090_settlement_displayed_preview']),'no-surplus clears any prior opening proof');
$chosen=$result;$chosen['choice_case_exists']=true;$chosen['choice_status']='CHOICE_RECORDED_PENDING_SETTLEMENT';
UC090SecretarySettlementPreview::remember($session,$hash,$chosen,$now);
$ok(!isset($session['uc090_settlement_displayed_preview']),'already-chosen case cannot request a new invitation from UI');
$opened=$result;$opened['status']='AWAITING_CHOICE';$opened['choice_case_exists']=true;
$opened['choice_status']='AWAITING_CHOICE';$opened['choice_case_opened']=true;$opened['notification_queued']=true;
$opened['notification_status']='PENDING';$opened['reused']=false;
$ok(UC090SecretarySettlementPreview::safeResult($opened,$case,$invoice,'open-choice')['notification_queued'],'valid durable opening ACK');
$opened['notification_status']='DELIVERED_TO_PERSON';
$deny(fn()=>UC090SecretarySettlementPreview::safeResult($opened,$case,$invoice,'open-choice'),'no invented final delivery status');
$ajax=file_get_contents(__DIR__.'/../../../intranet/app/ajax/uc090-correccio-fiscal.php');
$ok(str_contains($ajax,'UC090SecretarySettlementPreview::proofForOpen('),'AJAX consumes real session preview gate');
$ok(!str_contains($ajax,"\$_POST['expected_reconciliation_fingerprint']"),'browser cannot supply trusted reconciliation fingerprint');
$endpoint=file_get_contents(__DIR__.'/../../public/api/late-discount/fiscal.php');
$ok(str_contains($endpoint,'new \\Prisma\\Sif\\Service\\LateDiscountPostFiscalChoiceApplication(')
    &&str_contains($endpoint,'new \\Prisma\\Sif\\Service\\LateDiscountPostFiscalReconciliation('),'endpoint composes concrete new sources');
$ok(str_contains($endpoint,"getenv('SIF_UC090_CHOICE_OPEN_DEV_ENABLED') !== '1'"),'separate runtime gate defaults off');
echo "$pass PASS / 0 FAIL\n";
