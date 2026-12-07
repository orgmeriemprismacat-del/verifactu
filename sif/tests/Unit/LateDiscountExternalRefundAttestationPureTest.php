<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountExternalRefundAttestation as Bank;

if (!function_exists('sodium_crypto_sign_keypair')) {
    throw new RuntimeException('UC090 external bank signature tests require libsodium.');
}
$keypair=sodium_crypto_sign_keypair();
$private=sodium_crypto_sign_secretkey($keypair);
$public=bin2hex(sodium_crypto_sign_publickey($keypair));
$case='UC090-CASE-1';
$values=[
    'version'=>'UC090-EXTERNAL-REFUND-V1',
    'environment'=>'development',
    'evidence_id'=>'11111111-1111-4111-8111-111111111111',
    'case_id'=>$case,
    'settlement_request_id'=>'22222222-2222-4222-8222-222222222222',
    'payer_party_key'=>'verified-receipt-'.str_repeat('a',64),
    'source_fingerprint'=>str_repeat('b',64),
    'choice_payload_hash'=>str_repeat('c',64),
    'invoice_uuid'=>'33333333-3333-4333-8333-333333333333',
    'source_enrollment_id'=>17,
    'external_source'=>'BANK_STATEMENT_VERIFIED',
    'external_reference'=>'BBVA-REFUND-001',
    'amount'=>'20.00',
    'movement_date'=>gmdate('Y-m-d H:i:s',time()-7200),
    'bank_name'=>'BBVA',
    'payer_account_proof_sha256'=>str_repeat('d',64),
    'bank_receipt_sha256'=>str_repeat('e',64),
    'verified_by'=>'EXTERNAL-RECONCILER',
    'verified_at'=>gmdate('Y-m-d H:i:s',time()-3600),
];
$settings=[
    'environment'=>'development','key_id'=>'BANK-SIGNER-1',
    'public_key_hex'=>$public,'approved_verifiers'=>['EXTERNAL-RECONCILER'],
];
$sign=static fn(array $v):string=>bin2hex(sodium_crypto_sign_detached(
    "UC090\0EXTERNAL_REFUND\0".json_encode($v,
        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$private
));
$signature=$sign($values);
$tests=0;
$pass=static function(bool $v,string $name)use(&$tests):void {
    if(!$v)throw new RuntimeException('UC090 signed refund: '.$name);
    ++$tests;
};
$deny=static function(callable $job,string $name)use($pass):void {
    try{$job();}catch(DomainException|InvalidArgumentException|JsonException $e){
        $pass(true,$name);return;
    }
    throw new RuntimeException('UC090 missing signed refund denial: '.$name);
};
$certificate=Bank::verify($values,$signature,$settings);
$pass($certificate['values']===$values,'verifies exact canonical signed envelope');
$pass($certificate['signature']===$signature,'preserves signer bytes');
$pass($certificate['key_id']==='BANK-SIGNER-1','binds known external signing key');
$pass($certificate['hash']===hash('sha256',"UC090\0EXTERNAL_REFUND\0".$certificate['canonical_json']),
    'domain-separated bank receipt fingerprint');
$pass($certificate['values']['bank_name']==='BBVA','short bank name supported');
$bad=$values;$bad['amount']='21.00';
$deny(fn()=>Bank::verify($bad,$signature,$settings),'tampered amount');
$bad=$values;$bad['payer_party_key']='verified-receipt-'.str_repeat('9',64);
$deny(fn()=>Bank::verify($bad,$signature,$settings),'tampered original payer');
$bad=$values;$bad['case_id']='UC090-CASE-2';
$deny(fn()=>Bank::verify($bad,$signature,$settings),'tampered case ID');
$bad=$values;$bad['bank_receipt_sha256']=str_repeat('9',64);
$deny(fn()=>Bank::verify($bad,$signature,$settings),'tampered independent bank proof');
$bad=$values;$bad['external_reference']='BBVA-REFUND-002';
$deny(fn()=>Bank::verify($bad,$signature,$settings),'different transfer reference');
$deny(fn()=>Bank::verify($values,str_repeat('0',128),$settings),'unsigned bank report');
$bad=$settings;$bad['public_key_hex']=str_repeat('a',64);
$deny(fn()=>Bank::verify($values,$signature,$bad),'unrecognized independent signer');
$bad=$settings;$bad['approved_verifiers']=['OTHER'];
$deny(fn()=>Bank::verify($values,$signature,$bad),'unauthorized collector');
$bad=$settings;$bad['environment']='production';
$deny(fn()=>Bank::verify($values,$signature,$bad),'production not enabled');
$bad=$values;$bad['external_source']='STAFF_FORM';
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'staff assertion never bank proof');
$bad=$values;$bad['amount']='20.001';
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'third-decimal refund rejected');
$bad=$values;$bad['amount']=20.0;
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'floating refund rejected');
$bad=$values;$bad['movement_date']=gmdate('Y-m-d H:i:s',time()+7200);
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'future bank transfer denied');
$bad=$values;$bad['bank_name']='bad'."\n".'bank';
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'invalid bank label');
$bad=$values;$bad['extra_verified']=true;
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'extra signed claims rejected');
$bad=$values;$bad=array_reverse($bad,true);
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'non-canonical field order denied');
$bad=$values;$bad['settlement_request_id']='not-uuid';
$deny(fn()=>Bank::verify($bad,$sign($bad),$settings),'bad idempotency identity denied');
echo "$tests PASS / 0 FAIL\n";
