<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/autoload.php';
use Prisma\Sif\Http\PayWebRouter;
use Prisma\Sif\Http\HistoricalPaymentAccessController;
$root=dirname(__DIR__,2);
$router=new PayWebRouter(require $root.'/config/pay-web-routes.php');
$count=0;
function check(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('Assertion '.($count+1));++$count;}
foreach(['GET','HEAD'] as $method){
    $r=$router->resolve('/css1619773569/pagamentInscripcio.min.css?ver=20270101-pay-local',$method);
    check($r['status']===200 && $r['type']==='text/css; charset=utf-8' && $r['file']==='css1619773569/pagamentInscripcio.min.css');
}
check($router->resolve('/css1619773569/pagamentInscripcio.min.css','POST')['status']===405);
check($router->resolve('/css1619773569/other.css','GET')['status']===404);
check($router->resolve('/css1619773569/../config/sif.php','GET')['status']===404);
$private=$root.'/private/checkout-release/';
$css=file_get_contents($private.'css1619773569/pagamentInscripcio.min.css');
check(str_contains($css,'.form-dades .prisma-pay-otp'));
check(str_contains($css,'.prisma-installment-summary'));
$page=file_get_contents($private.'pagina_pagament_automatic.php');
check(str_contains($page,"href='/css1619773569/pagamentInscripcio.min.css?ver=20270101-pay-local'"));
$reason=new ReflectionMethod(HistoricalPaymentAccessController::class,'historicalFailureReason');
foreach(['SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES'=>'SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES','SIF_DB_WRONG_ENVIRONMENT_LEGACY_DB'=>'SIF_DB_WRONG_ENVIRONMENT_LEGACY_DB','Transitional database privilege boundary not verified'=>'WEB_PRIVILEGE_BOUNDARY','private raw config detail'=>'UNCLASSIFIED'] as $message=>$expected)check($reason->invoke(null,new RuntimeException($message))===$expected);
echo "PASS PAY styles and connection diagnostics: $count assertions\n";
