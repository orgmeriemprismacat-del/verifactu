<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalLateDiscountApprovalClient.php';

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
$client=new SifInternalLateDiscountApprovalClient('key-DEV', $secret);
$payload=['action'=>'preview','intake_request_id'=>'44444444-4444-4444-8444-444444444444',
    'approval_id'=>'UC090-APPROVAL-0001','approval_request_id'=>'UC090-APPROVAL-REQUEST-01'];
$prepared=$client->prepare('secretaria-A',['uc090_approve','UC090_APPROVE'],$payload);
$ok($prepared['body']===json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'body exact');
$headers=[];
foreach($prepared['headers'] as $line){[$name,$value]=explode(': ', $line,2);$headers[$name]=$value;}
$ok($headers['X-SIF-Key-Id']==='key-DEV','configured key');
$ok($headers['X-SIF-Actor-Id']==='secretaria-A','staff actor');
$ok($headers['X-SIF-Actor-Roles']==='UC090_APPROVE','canonical deduplicated roles');
$ok(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
    $headers['X-SIF-Request-Id'])===1,'HMAC request ID version 4');
$canonical=implode("\n", ['POST','/api/late-discount/approve.php',$headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'],$headers['X-SIF-Actor-Id'],$headers['X-SIF-Actor-Roles'],
    hash('sha256',$prepared['body'])]);
$ok(hash_equals(hash_hmac('sha256',$canonical,$secret),$headers['X-SIF-Signature']),'canonical SIF signature');
$reject(fn()=>$client->prepare('secretaria-A',[], $payload),'missing authorized role');
$reject(fn()=>$client->prepare('secretaria-A',['role has spaces'], $payload),'invalid role characters');
$reject(fn()=>$client->prepare('secretaria-A',['UC090_APPROVE'], ['action'=>'refund']), 'refund action unavailable');
$reject(fn()=>$client->prepare('bad\nactor',['UC090_APPROVE'], $payload),'invalid actor');
putenv('SIF_ENV=production');
$reject(fn()=>new SifInternalLateDiscountApprovalClient('key-DEV',$secret),'cannot address production');
$ok($pass===11,'all client security checks');
echo "{$pass} PASS / 0 FAIL\n";
