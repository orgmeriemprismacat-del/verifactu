<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/WebGiftCardReservationCustody.php';
require_once dirname(__DIR__).'/app/inc/WebGiftCardHttpsProtocol.php';

use Prisma\Sif\Service\WebGiftCardHttpsProtocol as P;
use Prisma\Sif\Service\WebGiftCardReservationCustody as C;

function check(bool $value,string $message):void {if(!$value)throw new RuntimeException($message);}
function denied(callable $fn):void {try{$fn();}catch(Throwable $e){return;}throw new RuntimeException('Expected denial');}
function server(array $request):array {
    $out=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json','HTTP_HOST'=>'web-dev.prisma.cat','HTTPS'=>'on'];
    foreach($request['headers'] as $line){[$name,$value]=explode(': ',$line,2);
        if(str_starts_with($name,'X-'))$out['HTTP_'.strtoupper(str_replace('-','_',$name))]=$value;}
    return $out;
}
$root=sys_get_temp_dir().'/uc017-https-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/public',0700);mkdir($root.'/cards',0700);
putenv('SIF_ENV=development');
putenv('SIF_GIFT_WEB_CARD_ROOT='.$root.'/cards');
putenv('SIF_GIFT_WEB_PUBLIC_ROOT='.$root.'/public');
putenv('UC017_WEB_GIFT_META_HMAC_SECRET='.str_repeat('m',64));
putenv('UC017_WEB_GIFT_DOWNLOAD_HMAC_SECRET='.str_repeat('d',64));
try {
    $store=new C($root.'/public');
    $card=C::fields(['CCURS'=>'QA','NOM_CURS'=>'Educació','ESTIL'=>1,'DESTI'=>'Test','ORIGEN'=>'Test','DEDICATORIA'=>'Test','CODI'=>'QA-NOT-REAL']);
    $pdf="%PDF-1.4\nsynthetic QA\n%%EOF\n";
    $result=$store->prepare(7,$card,static fn(array $f):string=>$pdf,true);
    $proof=$result['proof'];$hash=C::cardHash($card);$now=time();
    $meta=['operation'=>'metadata','environment'=>'development','gift_id'=>7,'card_sha256'=>$hash,'proof'=>null,'authority'=>null];
    $m=P::sign($meta,$now);$s=server($m);
    $v=P::verify($s,$m['body'],$now);
    check($v['data']===$meta,'Signed metadata request');
    P::admitNonce($root.'/cards',$v['nonce'],$v['timestamp'],$now);
    denied(fn()=>P::admitNonce($root.'/cards',$v['nonce'],$v['timestamp'],$now));
    check($store->readByCardHash(7,$hash)['proof']===$proof,'Original proof by hash');
    check(!str_contains($m['body'],'QA-NOT-REAL'),'No redemption code in request');
    denied(fn()=>P::verify($s,$m['body'].' ',$now));
    denied(fn()=>P::verify($s,$m['body'],$now+P::SKEW+1));
    $wrongHost=$s;$wrongHost['HTTP_HOST']='www.prisma.cat';
    denied(fn()=>P::verify($wrongHost,$m['body'],$now));
    $insecure=$s;$insecure['HTTPS']='off';
    denied(fn()=>P::verify($insecure,$m['body'],$now));
    $download=$meta;$download['operation']='download';
    denied(fn()=>P::sign($download,$now));
    $download['proof']=$proof;
    denied(fn()=>P::sign($download,$now));
    $uuid='12345678-1234-4234-8234-123456789abc';
    $download['authority']=['uuid_payment'=>$uuid,'uuid_invoice'=>$uuid,'uuid_entitlement'=>$uuid,'uuid_notification'=>$uuid];
    $d=P::sign($download,$now);$ds=server($d);
    $dv=P::verify($ds,$d['body'],$now);
    P::admitNonce($root.'/cards',$dv['nonce'],$dv['timestamp'],$now);
    check($store->readByCardHash(7,$hash,$dv['data']['proof'])['bytes']===$pdf,'Authorized original bytes');
    $forged=$ds;$forged['HTTP_X_UC017_SIGNATURE']=$s['HTTP_X_UC017_SIGNATURE'];
    denied(fn()=>P::verify($forged,$d['body'],$now));
    $wrong=$proof;$wrong['pdf_sha256']=str_repeat('0',64);
    denied(fn()=>$store->readByCardHash(7,$hash,$wrong));
    denied(fn()=>$store->readByCardHash(7,str_repeat('0',64),null));
    check($store->readByCardHash(8,$hash)===null,'Missing card');
    $reordered=$proof;ksort($reordered);check(P::same($reordered,$proof),'JSON ordering');
    $bad=$download;$bad['environment']='production';denied(fn()=>P::sign($bad,$now));
    putenv('UC017_WEB_GIFT_DOWNLOAD_HMAC_SECRET='.str_repeat('m',64));denied(fn()=>P::sign($meta,$now));
    echo "UC017 HTTPS protocol and custody synthetic checks PASS\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $item){if($item->isDir()&&!$item->isLink())rmdir($item->getPathname());else unlink($item->getPathname());}
    rmdir($root);
}
