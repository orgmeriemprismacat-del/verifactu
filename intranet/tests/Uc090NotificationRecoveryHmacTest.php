<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/SifInternalLateDiscountNotificationClient.php';
require_once dirname(__DIR__,2).'/sif/src/Service/LateDiscountNotificationRecoveryInput.php';
use Prisma\Sif\Service\LateDiscountNotificationRecoveryInput as Input;
putenv('SIF_ENV=development');
$n=0;
$ok=static function(bool $v,string $label)use(&$n):void{if(!$v)throw new RuntimeException('UC090 recovery HMAC: '.$label);++$n;};
$deny=static function(Closure $f,string $label)use($ok):void{try{$f();}catch(InvalidArgumentException|RuntimeException|JsonException $e){$ok(true,$label);return;}throw new RuntimeException('Expected denial: '.$label);};
$secret=str_repeat('s',64);$client=new SifInternalLateDiscountNotificationClient('staff-test',$secret);
$p=['action'=>'preview','case_id'=>'UC090-CASE-ONE','event_type'=>'CHOICE_REQUESTED',
    'request_id'=>'22222222-2222-4222-8222-222222222222','provider_ref'=>'<message@provider.test>',
    'evidence_ref'=>'private/provider-proof','evidence_hash'=>str_repeat('d',64),'evidence_size'=>100];
$r=$client->prepare('secretaria1',['RECONCILER'],$p);$headers=[];
foreach($r['headers'] as $line){[$k,$v]=explode(': ',$line,2);$headers[$k]=$v;}
$expected=hash_hmac('sha256',implode("\n",['POST','/api/late-discount/reconcile-notification.php',
    $headers['X-SIF-Timestamp'],$headers['X-SIF-Request-Id'],'secretaria1','RECONCILER',hash('sha256',$r['body'])]),$secret);
$ok(hash_equals($expected,$headers['X-SIF-Signature']),'signature binds route, actor and exact body');
$ok(Input::parse($r['body'])===$p,'transport keeps strict evidence payload');
$second=$client->prepare('secretaria1',['RECONCILER'],$p);
$ok($second['body']===$r['body'],'business request remains identical on network retry');
$ok($second['headers']!==$r['headers'],'transport anti-replay request renewed');
$confirm=$p;$confirm['action']='confirm';$confirm['expected_fingerprint']=str_repeat('a',64);
$ok(Input::parse($client->prepare('secretaria1',['RECONCILER'],$confirm)['body'])===$confirm,'confirm binds preview');
$inspect=['action'=>'inspect','case_id'=>$p['case_id'],'event_type'=>$p['event_type']];
$ok(Input::parse($client->prepare('secretaria1',['RECONCILER'],$inspect)['body'])===$inspect,'status contains no acceptance assertion');
foreach(['send'=>true,'amount'=>100,'provider_accepted'=>true,'lease_token'=>str_repeat('1',32)] as $key=>$value){
    $bad=$p+[$key=>$value];$deny(fn()=>Input::parse($client->prepare('secretaria1',['RECONCILER'],$bad)['body']),'reject forged '.$key);
}
$bad=$p;$bad['evidence_size']=100.0;
$deny(fn()=>Input::parse($client->prepare('secretaria1',['RECONCILER'],$bad)['body']),'float stays float and is rejected');
$bad=$p;$bad['evidence_ref']='../../private/proof';$deny(fn()=>Input::parse(json_encode($bad)),'traversal denied');
$bad=$p;$bad['provider_ref']="x\r\nInjected";$deny(fn()=>Input::parse(json_encode($bad)),'header injection denied');
$deny(fn()=>$client->prepare('secretaria1',[],$p),'no empty signed roles');
$deny(fn()=>$client->prepare('secretaria1',['bad-role'],$p),'no malformed signed role');
$deny(fn()=>$client->prepare("user\nadmin",['RECONCILER'],$p),'no injected actor');
$deny(fn()=>new SifInternalLateDiscountNotificationClient('staff','short'),'strong staff key required');
putenv('SIF_ENV=production');$deny(fn()=>new SifInternalLateDiscountNotificationClient('staff-test',$secret),'production remains disabled');
echo "$n PASS / 0 FAIL\n";
