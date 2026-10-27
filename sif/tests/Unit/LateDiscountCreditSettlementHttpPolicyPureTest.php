<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountCreditSettlementHttpPolicy.php';
require_once __DIR__.'/../../src/Service/LateDiscountPayerContext.php';
use Prisma\Sif\Service\LateDiscountCreditSettlementHttpPolicy as Policy;

$pass=0;
$ok=static function(bool $value,string $label)use(&$pass):void{
    if (!$value) throw new RuntimeException('UC090 credit HTTP FAIL: '.$label);
    $pass++;
};
$reject=static function(array $input,string $label)use($ok):void{
    try {Policy::parse(json_encode($input,JSON_THROW_ON_ERROR));}
    catch (InvalidArgumentException|JsonException $e) {$ok(true,$label);return;}
    throw new RuntimeException('UC090 credit HTTP expected rejection: '.$label);
};
$id='12345678-1234-4234-8234-1234567890ab';
$preview=['action'=>'preview','case_id'=>'UC090-CASE-CREDIT-123','holder_name'=>'Persona de prova'];
$v=Policy::parse(json_encode($preview,JSON_THROW_ON_ERROR));
$ok($v===$preview,'preview accepts only explicit staff holder');
$confirm=$preview+['request_id'=>$id,'expected_fingerprint'=>str_repeat('a',64)];
$confirm['action']='confirm';
$v=Policy::parse(json_encode($confirm,JSON_THROW_ON_ERROR));
$ok($v===$confirm,'confirmation binds stable request and preview fingerprint');
$status=$preview+['request_id'=>$id];$status['action']='status';
$ok(Policy::parse(json_encode($status,JSON_THROW_ON_ERROR))===$status,'read-only status uses fixed request');
$reject($status+['amount'=>'0.01'],'status never accepts money');
$reject(array_replace($status,['request_id'=>'other']),'status rejects unknown request');
$reject($status+['expected_fingerprint'=>str_repeat('a',64)],'status cannot authorize via preview hash');
$reject($preview+['amount'=>'0.01'],'amount cannot come from HTTP');
$reject($preview+['holder_nif_cif'=>'B12345678'],'NIF cannot be supplied by staff browser');
$reject($preview+['choice'=>'REFUND'],'staff cannot change original payer choice');
$reject($preview+['payer_party_key'=>'fake'],'payer key cannot be supplied');
$reject(array_replace($preview,['action'=>'REFUND']),'refund action cannot create bank or credit');
$reject(array_replace($preview,['action'=>'unknown']),'unknown action');
$reject(array_replace($preview,['case_id'=>'a']),'invalid case ID');
$reject(array_replace($preview,['holder_name'=>' a']),'invalid leading whitespace');
$reject(array_replace($preview,['holder_name'=>'a']),'name too short');
$reject(array_replace($preview,['holder_name'=>str_repeat('x',181)]),'name too long');
$reject(array_replace($preview,['holder_name'=>"bad\nname"]),'name control characters');
$reject(array_replace($preview,['holder_name'=>['name'=>'X']]),'name cannot be an object');
$reject(array_replace($confirm,['expected_fingerprint'=>'wrong']),'invalid signed source hash');
$reject(array_replace($confirm,['request_id'=>'wrong']),'invalid request UUID');
$reject(array_replace($confirm,['action'=>'preview']),'preview cannot accept confirm parameters');
$reject(array_replace($preview,['action'=>'confirm']),'confirm requires business key');
$reject([],'empty list not an object');
$reject(array_replace($preview,['holder_name'=>'']),'empty name');
$reject(array_replace($confirm,['request_id'=>'00000000-0000-0000-0000-000000000000']),'require UUIDv4');
foreach (['','[]','invalid-json'] as $raw) {
    try {Policy::parse($raw);}catch(Throwable $error){$ok(true,'reject empty, list or malformed input');continue;}
    throw new RuntimeException('Expected invalid raw body');
}
try {Policy::parse(str_repeat('a',4097));}catch(InvalidArgumentException $e){$ok(true,'body size bounded');}
$ok($pass===29,'all guarded staff HTTP contract cases');
echo "$pass PASS / 0 FAIL\n";
