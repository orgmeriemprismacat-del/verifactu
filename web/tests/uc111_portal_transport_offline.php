<?php
declare(strict_types=1);
if(extension_loaded('curl')){fwrite(STDERR,"Requires php -n\n");exit(2);}
foreach(['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_HTTPHEADER','CURLOPT_CONNECTTIMEOUT','CURLOPT_TIMEOUT',
    'CURLOPT_FOLLOWLOCATION','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST','CURLOPT_WRITEFUNCTION',
    'CURLOPT_PROTOCOLS','CURLPROTO_HTTPS','CURLINFO_RESPONSE_CODE'] as $i=>$constant)define($constant,100+$i);
$GLOBALS['transport_plan']=[];$GLOBALS['transport_handles']=[];$GLOBALS['transport_execs']=0;
function curl_init(string $url):object {$h=(object)['url'=>$url,'options'=>[],'closed'=>false];$GLOBALS['transport_handles'][]=$h;return $h;}
function curl_setopt_array(object $h,array $options):bool {$h->options=$options;return $GLOBALS['transport_plan']['options']??true;}
function curl_setopt(object $h,int $key,mixed $value):bool {return $GLOBALS['transport_plan']['protocol']??true;}
function curl_exec(object $h):bool {
    ++$GLOBALS['transport_execs'];
    if($GLOBALS['transport_plan']['timeout']??false)return false;
    $reply=$GLOBALS['transport_plan']['reply']??'{"ok":true,"storage_status":"READY"}';
    return ($h->options[CURLOPT_WRITEFUNCTION])($h,$reply)===strlen($reply);
}
function curl_getinfo(object $h,int $option):int {return $GLOBALS['transport_plan']['status']??200;}
function curl_close(object $h):void {$h->closed=true;}
require dirname(__DIR__).'/app/inc/Uc111PortalEvidencePrivateClient.php';
putenv('SIF_ENV=development');putenv('UC111_EVIDENCE_WEB_BASE_URL=https://web-dev.prisma.cat');
putenv('UC111_PORTAL_EVIDENCE_HMAC_SECRET='.str_repeat('q',48));
$method=(new ReflectionClass(Uc111PortalEvidencePrivateClient::class))->getMethod('postValidatedBody');
$client=new Uc111PortalEvidencePrivateClient();$pass=0;
function transportCheck(bool $ok):void {global $pass;if(!$ok)throw new RuntimeException('FAIL portal transport');++$pass;}
transportCheck($method->invoke($client,'{"synthetic":"validated-envelope"}')===['storage_status'=>'READY']);
$handle=$GLOBALS['transport_handles'][0];
transportCheck($handle->options[CURLOPT_SSL_VERIFYPEER]===true&&$handle->options[CURLOPT_SSL_VERIFYHOST]===2
    &&$handle->options[CURLOPT_FOLLOWLOCATION]===false&&$handle->closed);
foreach([['options'=>false],['protocol'=>false],['timeout'=>true],['status'=>503],
    ['reply'=>'invalid'],['reply'=>str_repeat('x',4097)]] as $plan) {
    $GLOBALS['transport_plan']=$plan;$before=$GLOBALS['transport_execs'];
    try{$method->invoke($client,'{"synthetic":"validated-envelope"}');throw new LogicException('Unsafe transport accepted');}
    catch(RuntimeException $error){transportCheck($error->getCode()===503);}
    $last=$GLOBALS['transport_handles'][count($GLOBALS['transport_handles'])-1];transportCheck($last->closed);
    transportCheck($GLOBALS['transport_execs']-$before===(isset($plan['options'])||isset($plan['protocol'])?0:1));
}
echo "UC111 canonical portal relay transport: {$pass} PASS / 0 FAIL; fake cURL, no upload/network.\n";
