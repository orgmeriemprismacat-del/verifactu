<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/../app/inc/UC020bWebStageClient.php';
$env=['SIF_ENV'=>getenv('SIF_ENV'),'WEB_DB_NAME'=>getenv('WEB_DB_NAME'),
    'WEB_UC020B_SIF_STAGE_DEV_ENABLED'=>getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED')];
putenv('SIF_ENV=development');putenv('WEB_DB_NAME=web_dev');putenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED=1');
const HASH='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const PATH='/api/discount-sensitive/stage-pending.php';
$pass=0;$fail=0;
function check(bool $ok,string $name):void{global $pass,$fail;if($ok){++$pass;echo '[PASS] '.$name.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}}
function blocks(int $code,callable $fn,string $name):void{
    try{$fn();check(false,$name);}catch(RuntimeException $e){check($e->getCode()===$code,$name);}catch(Throwable $e){check(false,$name.' unexpected');}
}
function client(string $url='https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php',array $roles=['WEB_PENDING_OPERATOR']):UC020bWebStageClient{
    return new UC020bWebStageClient($url,'dev-web',str_repeat('s',32),'web-service',$roles);
}
$c=client();$one=$c->prepare(712,HASH);
check(array_keys(json_decode($one['body'],true))===['action','id_insc','request_hash'],'signed JSON contains only id and opaque hash');
check(json_decode($one['body'],true)['id_insc']===712,'business enrollment id exact');
check(!str_contains($one['body'],'DNI')&&!str_contains($one['body'],'@')&&!str_contains($one['body'],'email'),'no PII to SIF');
$h=[];foreach($one['headers'] as $entry){[$key,$value]=explode(': ',$entry,2);$h[$key]=$value;}
check(($h['X-SIF-Actor-Id']??'')==='web-service','actor is signed server credential');
check(($h['X-SIF-Actor-Roles']??'')==='WEB_PENDING_OPERATOR','role is signed server configuration');
check(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$h['X-SIF-Request-Id']??'')===1,'fresh UUIDv4 transport nonce');
$canonical=implode("\n",['POST',PATH,$h['X-SIF-Timestamp'],$h['X-SIF-Request-Id'],
    $h['X-SIF-Actor-Id'],$h['X-SIF-Actor-Roles'],hash('sha256',$one['body'])]);
check(hash_equals(hash_hmac('sha256',$canonical,str_repeat('s',32)),$h['X-SIF-Signature']),'same HMAC contract as InternalApiAuthenticator');
$two=$c->prepare(712,HASH);
check($two['body']===$one['body'],'same business request id and hash');
check($two['headers']!==$one['headers'],'each transport attempt uses fresh nonce');
blocks(422,fn()=>$c->prepare(0,HASH),'zero enrollment id invalid');
blocks(422,fn()=>$c->prepare(712,'wrong'),'digest shape invalid');
blocks(503,fn()=>client('http://pay-dev.prisma.cat'.PATH),'plain HTTP rejected');
blocks(503,fn()=>client('https://pay.prisma.cat'.PATH),'production PAY host rejected');
blocks(503,fn()=>client('https://pay-dev.prisma.cat'.PATH.'?redirect=1'),'query string not allowed');
blocks(503,fn()=>client('https://other.example.com'.PATH),'different PAY host rejected');
blocks(503,fn()=>client('https://pay-dev.prisma.cat'.PATH,['lowercase']),'malformed transport role denied');
putenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED=0');
blocks(503,fn()=>client(),'disabled flag denies signer');
putenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED=1');
putenv('SIF_ENV=production');blocks(503,fn()=>client(),'production staging never enabled');
foreach($env as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
$valid=['uuid_operation'=>'11111111-1111-4111-8111-111111111111',
    'subject_party_key'=>'INSCRIPCIO:712','id_insc'=>712,
    'status'=>'PENDING_VALIDATION','idempotency_reused'=>false,
    'sif_case_created'=>false,'payment_enabled'=>false,'fiscal_authorized'=>false];
$verified=UC020bWebStageClient::verifiedResponse($valid,712);
check($verified['status']==='SIF_OPERATION_STAGED'&&!$verified['payment_enabled'],'trusted nonfiscal SIF staging result accepted');
$valid['idempotency_reused']=true;
check(UC020bWebStageClient::verifiedResponse($valid,712)['idempotency_reused']===true,'genuine replay boolean preserved');
$valid['idempotency_reused']='true';
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'string replay flag rejected');
$valid['idempotency_reused']=false;
$valid['status']='READY_FOR_PAYMENT';
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'payment-ready SIF operation refused');
// A response can carry all non-payment booleans correctly but represent
// a terminal or unsupported business state. None may claim STAGED.
foreach (['REJECTED','CANCELLED','FAILED','PENDING_PAYMENT','PENDING_REVIEW'] as $unexpected) {
    $valid['status']=$unexpected;
    blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),
        'noncanonical stage state '.$unexpected.' is refused');
}
$valid['status']='PENDING_VALIDATION';
$valid['payment_enabled']=true;
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'paid SIF operation cannot masquerade as pending');
$valid['payment_enabled']=false;
$valid['subject_party_key']='INSCRIPCIO:713';
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'foreign beneficiary rejected');
$valid['subject_party_key']='INSCRIPCIO:712';$valid['id_insc']=713;
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'foreign WEB enrollment rejected');
$valid['id_insc']=712;$valid['sif_case_created']=true;
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'unapproved documentary case cannot be silently claimed');
$valid['sif_case_created']=false;$valid['fiscal_authorized']=true;
blocks(409,fn()=>UC020bWebStageClient::verifiedResponse($valid,712),'fiscal authorization cannot be claimed by staging response');

echo 'UC020b WEB stage HMAC: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail?1:0);
