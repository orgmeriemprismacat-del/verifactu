<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountDirectCreditSettlementService.php';
require_once __DIR__.'/../../src/Service/LateDiscountPayerContext.php';
require_once __DIR__.'/../../src/Domain/DecimalAmount.php';
use Prisma\Sif\Service\LateDiscountDirectCreditSettlementService as Service;

$pass=0;
$ok=static function(bool $yes,string $what)use(&$pass):void{
    if (!$yes)throw new RuntimeException('UC090 CREDIT FAIL: '.$what); $pass++;
};
$reject=static function(callable $call,string $label)use($ok):void{
    try{$call();}catch(DomainException|InvalidArgumentException|LogicException $e){$ok(true,$label);return;}
    throw new RuntimeException('Expected UC090 credit rejection: '.$label);
};
$holder=new ReflectionMethod(Service::class,'holder');
$name=new ReflectionMethod(Service::class,'holderName');
$fingerprint=new ReflectionMethod(Service::class,'previewFingerprint');
$principal=['identity_verified'=>true,'identity_binding_current'=>true,
    'subject_type'=>'PERSON','verified_recipient_nif'=>'12345678Z'];
$ok($holder->invoke(null,$principal)===['PERSON','12345678Z'],'natural-person verified NIF');
$company=['identity_verified'=>true,'identity_binding_current'=>true,
    'subject_type'=>'ENTITY_REPRESENTATIVE','representation_verified'=>true,
    'representation_current'=>true,'verified_represented_entity_nif'=>'B12345678'];
$ok($holder->invoke(null,$company)===['ENTITY','B12345678'],'verified company representative');
foreach([
    ['identity_verified'=>false],['identity_binding_current'=>false],['subject_type'=>'UNKNOWN'],
    ['verified_recipient_nif'=>'x'],['verified_recipient_nif'=>null],
] as $corruption){$reject(fn()=>$holder->invoke(null,array_replace($principal,$corruption)),'invalid natural person');}
foreach([
    ['representation_verified'=>false],['representation_current'=>false],
    ['verified_represented_entity_nif'=>'invalid nif!'],['verified_represented_entity_nif'=>null],
] as $corruption){$reject(fn()=>$holder->invoke(null,array_replace($company,$corruption)),'invalid company authority');}
foreach(['',' a','a',"bad\nname",str_repeat('x',181)] as $bad){$reject(fn()=>$name->invoke(null,$bad),'bad name');}
$name->invoke(null,'Empresa de formació');$ok(true,'approved human legal name');
$case=['case_id'=>'UC090-CASE-CREDIT-1','source_fingerprint'=>str_repeat('a',64),'amount_cents'=>2000];
$choice=['CHOICE_PAYLOAD_HASH'=>str_repeat('b',64)];
$source=['available'=>'20.00','effective_due'=>'80.00','net_paid'=>'100.00'];
$hash=$fingerprint->invoke(null,$case,$choice,str_repeat('c',64),$source,'PERSON','12345678Z','Persona jurídica');
$ok(strlen($hash)===64,'deterministic payment preview fingerprint');
$ok($hash===$fingerprint->invoke(null,$case,$choice,str_repeat('c',64),$source,'PERSON','12345678Z','Persona jurídica'),'replay same immutable scope');
$ok($hash!==$fingerprint->invoke(null,array_replace($case,['amount_cents'=>2100]),$choice,str_repeat('c',64),$source,'PERSON','12345678Z','Persona jurídica'),'amount change invalidates preview');
$ok($hash!==$fingerprint->invoke(null,$case,$choice,str_repeat('d',64),$source,'PERSON','12345678Z','Persona jurídica'),'fiscal change invalidates preview');
$ok($hash!==$fingerprint->invoke(null,$case,$choice,str_repeat('c',64),array_replace($source,['net_paid'=>'99.00']),'PERSON','12345678Z','Persona jurídica'),'payment change invalidates preview');
$ok($hash!==$fingerprint->invoke(null,$case,$choice,str_repeat('c',64),$source,'ENTITY','B12345678','Persona jurídica'),'payer change invalidates preview');
$ok($hash!==$fingerprint->invoke(null,$case,$choice,str_repeat('c',64),$source,'PERSON','12345678Z','Una altra persona'),'human name change invalidates preview');
$ok($pass===24,'all authorizer and fingerprint tests');
echo "$pass PASS / 0 FAIL\n";
