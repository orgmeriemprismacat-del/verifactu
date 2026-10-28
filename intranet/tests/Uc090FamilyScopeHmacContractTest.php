<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/SifInternalLateDiscountFamilyClient.php';
$n=0;$ok=static function(bool $v,string $s)use(&$n):void{if(!$v)throw new RuntimeException('UC090 family HMAC '.$s);++$n;};
$deny=static function(Closure $f,string $s)use($ok):void{try{$f();}catch(InvalidArgumentException|RuntimeException $e){$ok(true,$s);return;}throw new RuntimeException('Expected '.$s);};
putenv('SIF_ENV=development');$secret=str_repeat('s',64);$c=new SifInternalLateDiscountFamilyClient('staff-test',$secret);
$p=['action'=>'preview','intake_request_id'=>'11111111-1111-4111-8111-111111111111','id_insc'=>71,'uuid_payment'=>'22222222-2222-4222-8222-222222222222'];
foreach(['preview','capture','status'] as $action){
    $data=$p;$data['action']=$action;if($action==='capture')$data['expected_quote_hash']=str_repeat('a',64);
    $r=$c->prepare('scope','reviewer1',['PRICE_REVIEW'],$data);$headers=[];
    foreach($r['headers'] as $line){[$key,$value]=explode(': ',$line,2);$headers[$key]=$value;}
    $expected=hash_hmac('sha256',implode("\n",['POST','/api/late-discount/family-scope.php',$headers['X-SIF-Timestamp'],
        $headers['X-SIF-Request-Id'],'reviewer1','PRICE_REVIEW',hash('sha256',$r['body'])]),$secret);
    $ok(hash_equals($expected,$headers['X-SIF-Signature']),'exact route/body signed '.$action);
    $ok(json_decode($r['body'],true,12,JSON_THROW_ON_ERROR)===$data,'unchanged business scope '.$action);
}
$deny(fn()=>$c->prepare('arbitrary','reviewer1',['PRICE_REVIEW'],$p),'no arbitrary endpoint');
$deny(fn()=>$c->prepare('scope',"reviewer\nADMIN",['PRICE_REVIEW'],$p),'no injected actor');
$deny(fn()=>$c->prepare('scope','reviewer1',[],$p),'no empty roles');
$deny(fn()=>$c->prepare('scope','reviewer1',['lowercase'],$p),'no untrusted role shape');
$deny(fn()=>$c->prepare('scope','reviewer1',['PRICE_REVIEW'],['body'=>str_repeat('x',4096)]),'bounded body');
$deny(fn()=>new SifInternalLateDiscountFamilyClient('staff-test','short'),'strong HMAC');
putenv('SIF_ENV=production');$deny(fn()=>new SifInternalLateDiscountFamilyClient('staff-test',$secret),'development only');
echo "$n PASS / 0 FAIL\n";
