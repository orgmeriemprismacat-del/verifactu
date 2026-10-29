<?php

declare(strict_types=1);

require dirname(__DIR__) . '/inc/CampusUC090PayerSession.php';
require dirname(__DIR__) . '/inc/CampusUC090PayerClient.php';

putenv('SIF_ENV=development');
putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN=https://campus-dev.prisma.cat');

$pass=0;
$ok=static function(bool $condition,string $description)use(&$pass):void {
    if (!$condition)throw new RuntimeException('UC090 campus signer FAIL '.$description);
    ++$pass;
};
$reject=static function(callable $call,string $description)use($ok):void {
    try{$call();}catch(RuntimeException|InvalidArgumentException $error){$ok(true,$description);return;}
    throw new RuntimeException('Expected UC090 campus signer denial: '.$description);
};
$key='test-payer-key';
$secret=str_repeat('s',48);
$principal=['origin'=>'https://campus-dev.prisma.cat','user_id'=>'1234','username'=>'student'];
$signer=new CampusUC090PayerClient($key,$secret);
$case='UC090-CASE-12345';
$wire=$signer->prepare($principal,['action'=>'view','case_id'=>$case]);
$parsed=json_decode($wire['body'],true,12,JSON_THROW_ON_ERROR);
$ok($parsed['identity']===['provider'=>'MOODLE','origin'=>$principal['origin'],
    'provider_subject_id'=>$principal['user_id']],'authenticated identity is server injected');
$ok($parsed['case_id']===$case && $parsed['action']==='view','signed case/view remain exact');
$ok(!array_key_exists('payer_party_key',$parsed) && !array_key_exists('amount_cents',$parsed),
    'browser cannot choose owner or amount');
$headers=[];
foreach($wire['headers'] as $line){[$name,$value]=explode(': ',$line,2);$headers[$name]=$value;}
$ok($headers['X-SIF-Key-Id']===$key,'isolated campus key identifier');
$ok($headers['X-SIF-Actor-Id']==='MOODLE:1234','actor bound to logged-in Moodle subject');
$ok($headers['X-SIF-Actor-Roles']==='EXTERNAL_CAMPUS','never claims Secretariat role');
$ok(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
    $headers['X-SIF-Request-Id'])===1,'transport nonce is UUIDv4');
$canonical=implode("\n",['POST','/api/late-discount/payer.php',$headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'],$headers['X-SIF-Actor-Id'],
    $headers['X-SIF-Actor-Roles'],hash('sha256',$wire['body'])]);
$ok(hash_equals(hash_hmac('sha256',$canonical,$secret),$headers['X-SIF-Signature']),
    'exact canonical HMAC matched');
$ok(!hash_equals(hash_hmac('sha256',$canonical,'another-secret'),$headers['X-SIF-Signature']),
    'unrelated staff secret cannot verify campus request');
$ok(!hash_equals(hash_hmac('sha256',$canonical.'X',$secret),$headers['X-SIF-Signature']),
    'body/route tampering changes HMAC');
$family='UC090.FAMILY.'.str_repeat('b',64);
$f=$signer->prepare($principal,['action'=>'view','case_id'=>$family]);
$ok(($f['path']??null)==='/api/late-discount/family-payer.php','family choice has separate signed HMAC route');
$familyHeaders=[];
foreach($f['headers'] as $line){[$keyName,$headerValue]=explode(': ',$line,2);$familyHeaders[$keyName]=$headerValue;}
$familyCanonical=implode("\n",['POST',$f['path'],$familyHeaders['X-SIF-Timestamp'],
    $familyHeaders['X-SIF-Request-Id'],$familyHeaders['X-SIF-Actor-Id'],
    $familyHeaders['X-SIF-Actor-Roles'],hash('sha256',$f['body'])]);
$ok(hash_equals(hash_hmac('sha256',$familyCanonical,$secret),
    $familyHeaders['X-SIF-Signature']),'family HMAC binds endpoint and body');
$ok(!hash_equals(hash_hmac('sha256',$canonical,$secret),
    $familyHeaders['X-SIF-Signature']),'family cannot replay a direct payer signature');
$familyChoose=$signer->prepare($principal,['action'=>'choose','case_id'=>$family,
    'request_id'=>'11111111-1111-4111-8111-111111111111',
    'choice'=>'REFUND','expected_fingerprint'=>str_repeat('a',64),
    'terms_version'=>'UC090_PAYER_CHOICE_V1']);
$ok(($familyChoose['path']??null)==='/api/late-discount/family-payer.php',
    'family refund is only an explicit choice command');

$choice=$signer->prepare($principal,[
    'action'=>'choose','case_id'=>$case,'request_id'=>'11111111-1111-4111-8111-111111111111',
    'choice'=>'CREDIT_BALANCE','expected_fingerprint'=>str_repeat('a',64),
    'terms_version'=>'UC090_PAYER_CHOICE_V1',
]);
$ok(json_decode($choice['body'],true)['choice']==='CREDIT_BALANCE',
    'selected customer option is transmitted but not financially executed');
$reject(fn()=>$signer->prepare($principal,['action'=>'view','case_id'=>$case,
    'identity'=>['provider'=>'MOODLE','origin'=>'https://evil.example','provider_subject_id'=>'999']]),
    'injected identity denied');
$other=$principal;$other['origin']='https://campus.prisma.cat';
$reject(fn()=>$signer->prepare($other,['action'=>'view','case_id'=>$case]),
    'production campus on development signer denied');
$other=$principal;$other['user_id']='not-a-number';
$reject(fn()=>$signer->prepare($other,['action'=>'view','case_id'=>$case]),
    'malformed Moodle principal denied');
$reject(fn()=>$signer->prepare($principal,['action'=>'refund','case_id'=>$case]),
    'no financial command on customer HMAC endpoint');
$old=getenv('SIF_ENV');putenv('SIF_ENV=production');
$reject(fn()=>new CampusUC090PayerClient($key,$secret),
    'transport remains disabled in production');
putenv('SIF_ENV='.$old);
$reject(fn()=>new CampusUC090PayerClient($key,'bad'),
    'short signer secret denied');
$ok($pass===21,'direct and family signer contract assertion count');
echo "$pass PASS / 0 FAIL\n";
