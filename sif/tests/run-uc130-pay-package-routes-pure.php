<?php
declare(strict_types=1);
/** Real router and dependency loader. No handlers, config, DB or network. */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Http\PayWebRouter;
use Prisma\Sif\Http\PayBrowserPrivacy;
$root=dirname(__DIR__);$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$routes=require $root.'/config/pay-web-routes.php';
$router=new PayWebRouter($routes);
foreach([
    ['/respostaPagamentPack.php?view=public-selector','GET','respostaPagamentPack.php'],
    ['/respostaPagamentPack.php','POST','respostaPagamentPack.php'],
    ['/ajax/consultar_estat_pagament_pack.php?view=public-selector','GET','ajax/consultar_estat_pagament_pack.php'],
    ['/js1619773569/pay-pack-return.js','GET','js1619773569/pay-pack-return.js'],
    ['/ajax/consultar_estat_pagament_grup.php','GET','ajax/consultar_estat_pagament_grup.php'],
    ['/ajax/consultar_estat_pagament_curs.php','GET','ajax/consultar_estat_pagament_curs.php'],
] as [$url,$method,$file]){
    $resolved=$router->resolve($url,$method);
    $check(($resolved['status']??null)===200&&($resolved['file']??null)===$file,'Canonical return route changed: '.$file);
}
$check(($router->resolve('/js1619773569/pay-pack-return.js','POST')['status']??null)===405,'PACK script must remain GET/HEAD only');
foreach(['/inc/PayPackReturnContext.php','/inc/PayPackStatusClient.php','/inc/GroupedPaymentAccessToken.php','/config/pay-domain-deployment.json','/src/Service/Uc130CheckoutLaunch.php'] as $url){
    $check(($router->resolve($url,'GET')['status']??null)===404,'Private source became a PAY route');
}
$selector=str_repeat('a',32);$packRoute=['file'=>'respostaPagamentPack.php'];
foreach([
    ['/respostaPagamentPack.php?view='.$selector,'GET',false],
    ['/respostaPagamentPack.php?view='.$selector,'HEAD',false],
    ['/respostaPagamentPack.php?view='.$selector,'POST',true],
    ['/respostaPagamentPack.php?view='.$selector.'&Ds_Order=untrusted','GET',true],
    ['/respostaPagamentPack.php?view='.$selector.'&view='.$selector,'GET',true],
    ['/respostaPagamentPack.php?view=invalid','GET',true],
] as [$url,$method,$redirect]){
    $check(PayBrowserPrivacy::exchange($packRoute,$url,$method)===$redirect,'PACK return selector sanitization changed');
    header_remove();
}
$check(PayBrowserPrivacy::exchange(['file'=>'respostaOkPagamentAutomatic.php'],
    '/respostaOkPagamentAutomatic.php?view='.$selector,'GET')===false,'Existing CURS selector behavior changed');
$dependencies=require $root.'/config/pay-web-dependencies.php';
foreach(['inc/PayPackReturnContext.php','inc/PayPackStatusClient.php','ajax/consultar_estat_pagament_pack.php','js1619773569/pay-pack-return.js','respostaPagamentPack.php'] as $file){
    $check(count(array_keys($dependencies,$file,true))===1,'PACK dependency must be declared exactly once');
}
$temporary=sys_get_temp_dir().'/uc130-pay-dependency-'.bin2hex(random_bytes(8));mkdir($temporary,0700);
try{
    copy($root.'/config/pay-web-dependencies.php',$temporary.'/loader.php');
    file_put_contents($temporary.'/pay-web-dependencies.json',json_encode(['js1619773569/unreviewed-return.js'],JSON_THROW_ON_ERROR));
    $rejected=false;try{require $temporary.'/loader.php';}catch(RuntimeException){$rejected=true;}
    $check($rejected,'Completing PACK must not admit arbitrary JavaScript dependencies');
}finally{unlink($temporary.'/loader.php');unlink($temporary.'/pay-web-dependencies.json');rmdir($temporary);}
echo "UC130 PAY package routes/dependencies: $checks PASS (actual router/loader; no runtime handlers)\n";
