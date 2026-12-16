<?php

declare(strict_types=1);

// Real HMAC client's call() with cURL doubles. Use run-uc020b-offline-suite.php;
// native cURL functions must be disabled in this child. No HTTP, DB or secrets.
if(PHP_SAPI!=='cli')exit(70);
foreach(['curl_init','curl_setopt_array','curl_exec','curl_getinfo','curl_close'] as $native){
    if(function_exists($native)){
        fwrite(STDERR,"Use the UC020b offline suite with native cURL disabled.\n");exit(70);
    }
}
foreach(['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_HTTPHEADER',
    'CURLOPT_CONNECTTIMEOUT','CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION',
    'CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST','CURLOPT_PROTOCOLS',
    'CURLOPT_WRITEFUNCTION','CURLPROTO_HTTPS','CURLINFO_RESPONSE_CODE'] as $key=>$name){
    if(!defined($name))define($name,$key+101);
}
$GLOBALS['projectionCurl']=['configured'=>true,'executed'=>0,'closed'=>0,
    'options'=>[],'status'=>200,'result'=>[]];
if(!function_exists('curl_init')){
class ProjectionCurlHandle {
    public function __construct(public string $url) {}
    public function __destruct(){++$GLOBALS['projectionCurl']['closed'];}
}
function curl_init(string $url):object{return new ProjectionCurlHandle($url);}
function curl_setopt_array(object $handle,array $options):bool{
    $GLOBALS['projectionCurl']['options']=$options;
    return $GLOBALS['projectionCurl']['configured'];
}
function curl_exec(object $handle):bool{
    $state=&$GLOBALS['projectionCurl'];++$state['executed'];
    if($state['status']===0)return false;
    $body=json_encode(['ok'=>true,'result'=>$state['result']],JSON_THROW_ON_ERROR);
    return ($state['options'][CURLOPT_WRITEFUNCTION])($handle,$body)===strlen($body);
}
function curl_getinfo(object $handle,int $option):int{return $GLOBALS['projectionCurl']['status'];}
}
require dirname(__DIR__).'/app/SifInternalUC020bProjectionClient.php';
const CASE_UUID='22222222-2222-4222-8222-222222222222';
const BUSINESS_ID='uc020b:business:original:01';
$pass=0;$fail=0;
function check(bool $condition,string $message):void{
    global $pass,$fail;
    if($condition){++$pass;echo '[PASS] '.$message.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$message.PHP_EOL);}
}
function rejected(int $code,callable $fn,string $message):void{
    try{$fn();check(false,$message);}
    catch(RuntimeException $e){check($e->getCode()===$code,$message);}
}
putenv('SIF_ENV=development');
putenv('SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED=1'); // Synthetic child only.
$client=new SifInternalUC020bProjectionClient(
    'https://pay-dev.prisma.cat/api/discount-sensitive/projection.php',
    'synthetic-key',str_repeat('s',32)
);
$call=static fn(string $action)=>$client->call('operator',['SYNTHETIC_ROLE'],$action,
    CASE_UUID,BUSINESS_ID,$action==='acknowledge'?'synthetic-opaque-proof-1234':null);
$state=&$GLOBALS['projectionCurl'];
$state['result']=['status'=>'DONE','uuid_validation'=>CASE_UUID,
    'request_id'=>BUSINESS_ID,'payment_enabled'=>false];
$state['configured']=false;
rejected(503,fn()=>$call('complete'),'partial cURL configuration cannot perform a request');
check($state['executed']===0&&$state['closed']===1,'failed cURL options release handle without executing');
check($state['options'][CURLOPT_SSL_VERIFYPEER]===true
    &&$state['options'][CURLOPT_SSL_VERIFYHOST]===2
    &&$state['options'][CURLOPT_FOLLOWLOCATION]===false
    &&$state['options'][CURLOPT_PROTOCOLS]===CURLPROTO_HTTPS,
    'verified TLS, HTTPS and no redirects are required');
$state['configured']=true;
foreach(['bind-approved-amount'=>'APPROVED_AMOUNT_BOUND','prepare'=>'READY_FOR_WEB',
    'complete'=>'DONE','reconcile'=>'DONE','reconcile-notification'=>'NOTIFICATION_RECORDED'] as $action=>$status){
    $state['result']=['request_id'=>BUSINESS_ID,'uuid_validation'=>CASE_UUID,
        'status'=>$status,'payment_enabled'=>false];
    check($call($action)['request_id']===BUSINESS_ID,'matching '.$action.' request accepted');
    foreach([null,'uc020b:business:foreign:99'] as $id){
        $state['result']['request_id']=$id;
        rejected(409,fn()=>$call($action),'missing or foreign '.$action.' request rejected');
    }
}
$state['result']=['uuid_validation'=>CASE_UUID,'status'=>'QUOTE_PREVIEW','payment_enabled'=>false];
check($call('inspect')['status']==='QUOTE_PREVIEW','read-only inspection does not require a durable journal response');
$state['status']=0;
rejected(503,fn()=>$call('complete'),'uncertain transport cannot confirm completion');
check($state['closed']===$state['executed']+1,'every attempt releases its transport handle');
$wire=json_decode($state['options'][CURLOPT_POSTFIELDS],true,16,JSON_THROW_ON_ERROR);
check($wire['request_id']===BUSINESS_ID,'wire keeps stable business id distinct from HMAC nonce');
echo 'UC020b projection cURL mock: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail===0?0:1);
