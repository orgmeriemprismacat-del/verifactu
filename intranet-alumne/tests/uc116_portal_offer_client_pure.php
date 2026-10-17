<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/Uc116PortalOfferClient.php';

$count=0;
function check(bool $value,string $case):void {
    global $count;
    if(!$value)throw new RuntimeException('FAIL '.$case);
    $count++;
}
function refuse(callable $run,string $case):void {
    try{$run();}
    catch(\Throwable $error){check(true,$case);return;}
    throw new RuntimeException('FAIL accepted '.$case);
}
$secret=str_repeat('K',32);
$actor='CAMPUS_UC116';
$role='CAMPUS_REVIEW_ACCEPT';
$client=new Uc116PortalOfferClient('secret-1',$secret,$actor,$role,'development');
$principal=['origin'=>'https://campus.prisma.cat','user_id'=>'59','username'=>'student'];
$request='12345678-1234-4234-8234-123456789abc';
$first=$client->prepare($principal,42,700,$request);
$second=$client->prepare($principal,42,700,$request);
check($first['url']==='https://pay-dev.prisma.cat/api/discount-evidence/offer-accept.php','DEV host');
check($first['body']===$second['body'],'business request reused');
check($first['headers']!==$second['headers'],'transport nonce fresh');
$json=json_decode($first['body'],true,8,JSON_THROW_ON_ERROR);
check($json['action']==='accept' && $json['id_insc']===42 && $json['idpag']===700,'request binding');
check($json['request_id']===$request,'stable business UUID');
check($json['moodle_origin']===$principal['origin'] && $json['moodle_user_id']==='59','verified principal');
check(!str_contains($first['body'],'student'),'not carrying account username');
$headers=[];
foreach($first['headers'] as $value) {
    [$name,$entry]=explode(': ',$value,2);$headers[$name]=$entry;
}
check($headers['X-SIF-Actor-Id']===$actor && $headers['X-SIF-Actor-Roles']===$role,'authenticated transport actor');
check(preg_match('/^[a-f0-9-]{36}$/D',$headers['X-SIF-Request-Id'])===1,'nonce shape');
$canonical=implode("\n",['POST','/api/discount-evidence/offer-accept.php',
    $headers['X-SIF-Timestamp'],$headers['X-SIF-Request-Id'],$actor,$role,
    hash('sha256',$first['body'])]);
check(hash_equals($headers['X-SIF-Signature'],hash_hmac('sha256',$canonical,$secret)),'HMAC signature');
foreach(['local','test','production','invalid',''] as $env){
    refuse(fn()=>new Uc116PortalOfferClient('secret-1',$secret,$actor,$role,$env),'forbid env '.$env);
}
refuse(fn()=>new Uc116PortalOfferClient('secret-1','short',$actor,$role,'development'),'short secret');
refuse(fn()=>new Uc116PortalOfferClient('','short',$actor,$role,'development'),'missing key ID');
refuse(fn()=>$client->prepare($principal,0,700,$request),'zero enrollment');
refuse(fn()=>$client->prepare($principal,42,0,$request),'zero payment');
refuse(fn()=>$client->prepare($principal,42,700,'invalid'),'unknown request');
refuse(fn()=>$client->prepare(['origin'=>'https://campus.prisma.cat','user_id'=>'abc'],42,700,$request),'unverified user id');
echo "UC116 portal HMAC acceptance: {$count} PASS / 0 FAIL\n";