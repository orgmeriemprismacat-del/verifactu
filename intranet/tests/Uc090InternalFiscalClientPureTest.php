<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/SifInternalLateDiscountFiscalClient.php';
require_once dirname(__DIR__,2).'/sif/src/Service/LateDiscountFiscalHttpPolicy.php';
use Prisma\Sif\Service\LateDiscountFiscalHttpPolicy;
$pass=0;
$ok=static function(bool $value,string $label)use(&$pass):void{if(!$value)throw new RuntimeException('FAIL '.$label);++$pass;};
$reject=static function(callable $call,string $label)use($ok):void{
    try{$call();}catch(InvalidArgumentException|RuntimeException){$ok(true,$label);return;}throw new RuntimeException('Expected '.$label);
};
$original=getenv('SIF_ENV');
try {
    putenv('SIF_ENV=development');$secret=str_repeat('x',40);
    $client=new SifInternalLateDiscountFiscalClient('test-key',$secret);
    $p=['action'=>'preview','approval_id'=>'UC090-GRANT-42',
        'classification_event_uuid'=>'22222222-2222-4222-8222-222222222222',
        'intake_request_id'=>'11111111-1111-4111-8111-111111111111',
        'invoice_uuid'=>'33333333-3333-4333-8333-333333333333',
        'correction'=>['mode'=>'DIFERENCIES','reason'=>'Descompte aprovat','base'=>'-20.00']];
    foreach(['preview','confirm','status'] as $action){
        $payload=$p;$payload['action']=$action;
        if($action==='confirm'){$payload['expected_fingerprint']=str_repeat('a',64);$payload['expected_binding_fingerprint']=str_repeat('b',64);}
        $r=$client->prepare('secretaria.test',['SECRETARIA','FISCAL','FISCAL'],$payload);
        $h=[];foreach($r['headers'] as $header){[$name,$value]=explode(': ',$header,2);$h[$name]=$value;}
        $ok(LateDiscountFiscalHttpPolicy::parse($r['body'])===$payload,'same server parsed payload '.$action);
        $ok($h['X-SIF-Actor-Roles']==='SECRETARIA,FISCAL','deduplicated signed roles');
        $ok(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$h['X-SIF-Request-Id'])===1,'transport UUIDv4');
        $signed=implode("\n",['POST','/api/late-discount/fiscal.php',$h['X-SIF-Timestamp'],$h['X-SIF-Request-Id'],
            $h['X-SIF-Actor-Id'],$h['X-SIF-Actor-Roles'],hash('sha256',$r['body'])]);
        $ok(hash_equals(hash_hmac('sha256',$signed,$secret),$h['X-SIF-Signature']),'exact path body actor roles signed');
        $wrong=str_replace('/api/late-discount/fiscal.php','/api/late-discount/approve.php',$signed);
        $ok(!hash_equals(hash_hmac('sha256',$wrong,$secret),$h['X-SIF-Signature']),'cannot replay against commercial route');
        $ok(!str_contains(json_encode($r),$secret),'secret not in headers/body');
    }
    $one=$client->prepare('secretaria.test',['FISCAL'],$p);$two=$client->prepare('secretaria.test',['FISCAL'],$p);
    $ok($one['body']===$two['body'] && $one['headers']!==$two['headers'],'same business payload new signed transport nonce');
    $reject(fn()=>new SifInternalLateDiscountFiscalClient('bad key',$secret),'unsafe key');
    $reject(fn()=>new SifInternalLateDiscountFiscalClient('key','short'),'weak secret');
    foreach([[],['FISCAL\nInjected'],['lowercase'],[true],[str_repeat('A',65)]] as $roles){
        $reject(fn()=>$client->prepare('actor',$roles,$p),'bad signed roles');
    }
    $reject(fn()=>$client->prepare("actor\r\nBad",['FISCAL'],$p),'header injection actor');
    $big=$p;$big['correction']['reason']=str_repeat('a',33000);
    $reject(fn()=>$client->prepare('actor',['FISCAL'],$big),'bounded transport');
    putenv('SIF_ENV=production');$reject(fn()=>new SifInternalLateDiscountFiscalClient('key',$secret),'no production transport');
} finally {putenv($original===false?'SIF_ENV':'SIF_ENV='.$original);}
echo "$pass PASS / 0 FAIL\n";
