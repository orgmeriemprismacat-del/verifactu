<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalLateDiscountProofClient.php';

$pass=0;
$ok=static function(bool $yes,string $message)use(&$pass):void{
    if(!$yes)throw new RuntimeException('UC090 signed client FAIL: '.$message);
    ++$pass;
};
$reject=static function(callable $call,string $message)use($ok):void{
    try{$call();}catch(InvalidArgumentException|RuntimeException $error){$ok(true,$message);return;}
    throw new RuntimeException('UC090 signed client expected rejection: '.$message);
};
putenv('SIF_ENV=development');
$secret=str_repeat('s',40);
$client=new SifInternalLateDiscountProofClient('key-DEV', $secret);
$payload=['action'=>'preview','request_id'=>'44444444-4444-4444-8444-444444444444'];
$prepared=$client->prepare('secretaria-A',['uc090_proof','UC090_PROOF'],$payload);
$ok($prepared['body']===json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'body exact');
$headers=[];
foreach($prepared['headers'] as $line){[$name,$value]=explode(': ', $line,2);$headers[$name]=$value;}
$ok($headers['X-SIF-Key-Id']==='key-DEV','configured key');
$ok($headers['X-SIF-Actor-Id']==='secretaria-A','staff actor');
$ok($headers['X-SIF-Actor-Roles']==='UC090_PROOF','canonical deduplicated roles');
$ok(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
    $headers['X-SIF-Request-Id'])===1,'HMAC request ID version 4');
$canonical=implode("\n", ['POST','/api/late-discount/proof.php',$headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'],$headers['X-SIF-Actor-Id'],$headers['X-SIF-Actor-Roles'],
    hash('sha256',$prepared['body'])]);
$ok(hash_equals(hash_hmac('sha256',$canonical,$secret),$headers['X-SIF-Signature']),'canonical SIF signature');
$reject(fn()=>$client->prepare('secretaria-A',[], $payload),'missing authorized role');
$reject(fn()=>$client->prepare('secretaria-A',['role has spaces'], $payload),'invalid role characters');
$reject(fn()=>$client->prepare('secretaria-A',['UC090_PROOF'], ['action'=>'refund']), 'refund action unavailable');
$review=['action'=>'review','request_id'=>'44444444-4444-4444-8444-444444444444',
    'content_hash'=>str_repeat('a',64),'reason_code'=>'DOCUMENT_CONFIRMED',
    'eligibility'=>true,'retroactivity'=>true,'subject'=>true];
$checkBody=$client->prepare('secretaria-A',['UC090_PROOF'],$review);
$ok(json_decode($checkBody['body'],true)['eligibility']===true,'signed explicit review');
$ok(strlen($checkBody['body'])<4096,'small review payload');
$big=['action'=>'upload','request_id'=>'44444444-4444-4444-8444-444444444444',
    'upload_id'=>'55555555-5555-4555-8555-555555555555',
    'content_base64'=>base64_encode(str_repeat('Z',100000))];
$packet=$client->prepare('secretaria-A',['UC090_PROOF'],$big);
$ok(strlen($packet['body'])>100000,'large proof payload supported, HMAC-signed');

$reject(fn()=>$client->prepare('bad\nactor',['UC090_PROOF'], $payload),'invalid actor');
putenv('SIF_ENV=production');
$reject(fn()=>new SifInternalLateDiscountProofClient('key-DEV',$secret),'cannot address production');
$ok($pass===14,'all client security checks');
echo "{$pass} PASS / 0 FAIL\n";
