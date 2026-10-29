<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyData;
use Prisma\Sif\Service\LateDiscountFamilyExternalRefundAttestation as Certificate;

if(!function_exists('sodium_crypto_sign_keypair')){
    throw new RuntimeException('UC090 independent refund requires sodium/Ed25519.');
}
$keypair=sodium_crypto_sign_keypair();
$private=sodium_crypto_sign_secretkey($keypair);
$config=[
    'environment'=>'development',
    'public_key_hex'=>bin2hex(sodium_crypto_sign_publickey($keypair)),
    'key_id'=>'bank-provider-qa',
    'approved_verifiers'=>['independent-bank-qa'],
];
$e=[
    'version'=>'UC090-FAMILY-EXTERNAL-REFUND-V1',
    'environment'=>'development',
    'evidence_id'=>'11111111-1111-4111-8111-111111111111',
    'case_id'=>'UC090.FAMILY.'.str_repeat('a',64),
    'settlement_request_id'=>'22222222-2222-4222-8222-222222222222',
    'payer_party_key'=>'verified-receipt-'.str_repeat('b',64),
    'plan_hash'=>str_repeat('c',64),
    'amount'=>'20.00',
    'movement_date'=>'2026-10-27 10:00:00',
    'external_source'=>'BANK_STATEMENT_VERIFIED',
    'external_reference'=>'BANK-REF-20261027-A',
    'bank_name'=>'BANK_QA',
    'payer_account_proof_sha256'=>str_repeat('d',64),
    'bank_receipt_sha256'=>str_repeat('e',64),
    'verified_by'=>'independent-bank-qa',
    'verified_at'=>'2026-10-27 11:00:00',
];
$domain="UC090\0FAMILY_EXTERNAL_REFUND\0";
$sign=static fn(array $v):string=>bin2hex(sodium_crypto_sign_detached(
    $domain.LateDiscountFamilyData::json($v),$private));
$signature=$sign($e);
$n=0;
$yes=static function(bool $value,string $label)use(&$n):void{
    if(!$value)throw new RuntimeException('UC090 signed family refund '.$label);
    ++$n;
};
$deny=static function(Closure $job,string $label)use($yes):void{
    try{$job();}
    catch(DomainException|InvalidArgumentException|TypeError $error){
        $yes(true,$label);return;
    }
    throw new RuntimeException('Expected UC090 bank signature rejection '.$label);
};
$good=Certificate::verify($e,$signature,$config);
$yes($good['hash']===hash('sha256',$domain.LateDiscountFamilyData::json($e)),
    'domain-specific canonical proof digest');
$yes($good['canonical_json']===LateDiscountFamilyData::json($e),
    'stable exact document');
$yes($good['values']===$e,'source exact evidence unchanged');
$yes(Certificate::verify($e,$signature,$config)['hash']===$good['hash'],
    'idempotent original signer evidence');
$bad=$e;$bad['amount']='20.01';
$deny(fn()=>Certificate::verify($bad,$signature,$config),
    'cannot alter amount after signature');
$bad=$e;$bad['plan_hash']=str_repeat('f',64);
$deny(fn()=>Certificate::verify($bad,$signature,$config),
    'cannot alter frozen invoice/fund plan');
$bad=$e;$bad['payer_party_key']='verified-receipt-'.str_repeat('f',64);
$deny(fn()=>Certificate::verify($bad,$signature,$config),
    'cannot change original owner');
$bad=$e;$bad['bank_receipt_sha256']=str_repeat('f',64);
$deny(fn()=>Certificate::verify($bad,$signature,$config),
    'cannot replace independent receipt bytes');
$other=bin2hex(sodium_crypto_sign_detached(
    LateDiscountFamilyData::json($e),$private));
$deny(fn()=>Certificate::verify($e,$other,$config),
    'signature without UC090 family bank domain rejected');
$bad=$e;$bad['amount']=20.0;
$deny(fn()=>Certificate::verify($bad,$signature,$config),
    'never trust float money');
$bad=$e;$bad['verified_by']='secretaria';
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'unapproved bank verifier');
$bad=$e;$bad['external_source']='PAY_MANUAL';
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'PAY cannot claim bank proof');
$bad=$e;$bad['movement_date']='2026-02-30 10:00:00';
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'impossible movement date');
$bad=$e;$bad['verified_at']='2026-10-27 09:00:00';
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'external verification before bank movement');
$bad=$e;$bad['external_reference']='../danger';
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'path traversal cannot be reference');
$bad=$e;$bad['unexpected']=true;
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'unexpected claim fields rejected');
$bad=$e;$first=$bad['amount'];unset($bad['amount']);$bad['amount']=$first;
$deny(fn()=>Certificate::verify($bad,$sign($bad),$config),
    'field ordering is part of signed contract');
$badConfig=$config;$badConfig['environment']='production';
$deny(fn()=>Certificate::verify($e,$signature,$badConfig),
    'independent import is DEV-only');
$badConfig=$config;$badConfig['approved_verifiers']=[];
$deny(fn()=>Certificate::verify($e,$signature,$badConfig),
    'bank verifier allowlist mandatory');
$badConfig=$config;$badConfig['public_key_hex']=str_repeat('0',64);
$deny(fn()=>Certificate::verify($e,$signature,$badConfig),
    'wrong public key denied');
$bad=$e;$bad['amount']='20.01';
$changed=Certificate::verify($bad,$sign($bad),$config);
$yes($changed['hash']!==$good['hash'],
    'new independently signed amount changes immutable fingerprint; settlement checks plan');
echo "$n PASS / 0 FAIL\n";
