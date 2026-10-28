<?php

declare(strict_types=1);

require dirname(__DIR__).'/SifInternalLateDiscountRefundClient.php';

putenv('SIF_ENV=development');
$n=0;
$ok=static function(bool $yes,string $name)use(&$n):void {
    if(!$yes)throw new RuntimeException('UC090 refund signer '.$name);
    ++$n;
};
$deny=static function(callable $run,string $name)use($ok):void {
    try{$run();}catch(InvalidArgumentException|RuntimeException $e){
        $ok(true,$name);return;
    }
    throw new RuntimeException('UC090 expected HMAC denial '.$name);
};
$key='staff-refund-key';
$secret=str_repeat('z',64);
$client=new SifInternalLateDiscountRefundClient($key,$secret);
$actor='secretaria-fiscal';
$roles=['FACTURACIO','SECRETARIA'];
$case='UC090-APPROVAL-12345';
$id='11111111-1111-4111-8111-111111111111';
$sha=str_repeat('c',64);
foreach([
    ['action'=>'preview','case_id'=>$case],
    ['action'=>'confirm','case_id'=>$case,'request_id'=>$id,'expected_fingerprint'=>$sha],
    ['action'=>'status','case_id'=>$case,'request_id'=>$id],
] as $p) {
    $r=$client->prepare($actor,$roles,$p);
    $ok($r['body']===json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
        'unchanged JSON body');
    $headers=implode("\n",$r['headers']);
    $ok(str_contains($headers,'X-SIF-Signature: ')&&str_contains($headers,'X-SIF-Actor-Roles: FACTURACIO,SECRETARIA'),
        'staff-only signed actor and roles');
    $ok(str_contains($headers,'X-SIF-Key-Id: '.$key),'independent staff key identity');
}
$deny(fn()=>$client->prepare($actor,$roles,
    ['action'=>'confirm','case_id'=>$case,'request_id'=>$id,'expected_fingerprint'=>$sha,'amount'=>'20.00']),
    'browser amount cannot be signed');
$deny(fn()=>$client->prepare($actor,$roles,
    ['action'=>'refund','case_id'=>$case]),'no bank transfer request supported');
$deny(fn()=>$client->prepare($actor,['lowercase-role'],['action'=>'preview','case_id'=>$case]),
    'untrusted or malformed transported role denied');
$deny(fn()=>$client->prepare($actor,[],['action'=>'preview','case_id'=>$case]),
    'no anonymous staff');
$deny(fn()=>$client->prepare($actor,$roles,
    ['action'=>'status','case_id'=>$case,'request_id'=>'bad']),
    'recovery must use same UUID');
$deny(fn()=>new SifInternalLateDiscountRefundClient($key,'too-short'),
    'no weak HMAC secret');
putenv('SIF_ENV=production');
$deny(fn()=>new SifInternalLateDiscountRefundClient($key,$secret),
    'no production refund endpoint');
echo "$n PASS / 0 FAIL\n";
