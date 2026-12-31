<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/TransitionalBusinessRuntime.php';

use Prisma\Sif\Service\TransitionalBusinessRuntime as Pay;

function check(bool $value,string $message):void {
    if (!$value) throw new RuntimeException($message);
}
$scopes=['USOC','NOVICE','DISCOUNT','DISCOUNT_PROJECTION','DISCOUNT_INTAKE','DISCOUNT_PAYMENT','MANUAL_UC004'];
foreach(['PRE','PROD'] as $target) foreach($scopes as $scope) putenv('SIF_TRANSITIONAL_'.$scope.'_'.$target.'_ENABLED=0');
putenv('SIF_AEAT_ENABLED=0'); putenv('SIF_FISCAL_QR_ENABLED=0');
foreach (['preproduction'=>['PRE','sif_pre','web_pre','intra_pre','pay-pre.prisma.cat'],
          'production'=>['PROD','factures','gestio','intranet_prisma','pay.prisma.cat']] as $env=>$target) {
    putenv('SIF_ENV='.$env);
    [$suffix,$sif,$web,$intra,$host]=$target;
    putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture.invalid;dbname='.$web);
    $cfg=['env'=>$env,'aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
    foreach($scopes as $scope) {
        $key='SIF_TRANSITIONAL_'.$scope.'_'.$suffix.'_ENABLED';
        check(!Pay::enabled($scope,$cfg)&&!TransitionalBusinessRuntime::enabled($scope),'default off');
        putenv($key.'=1'); // isolated test process only
        check(Pay::enabled($scope,$cfg)&&TransitionalBusinessRuntime::enabled($scope),'explicit scope');
        foreach(array_diff($scopes,[$scope]) as $other) check(!Pay::enabled($other,$cfg),'no cross scope');
        check(!Pay::enabled($scope,['env'=>'development']),'config mismatch');
        putenv('SIF_FISCAL_QR_ENABLED=1');
        check(!Pay::enabled($scope,$cfg)&&!TransitionalBusinessRuntime::enabled($scope),'QR on denied');
        putenv('SIF_FISCAL_QR_ENABLED=0');putenv('SIF_AEAT_ENABLED=1');
        check(!Pay::enabled($scope,$cfg)&&!TransitionalBusinessRuntime::enabled($scope),'AEAT on denied');
        putenv('SIF_AEAT_ENABLED=0');putenv($key.'=0');
    }
    check(Pay::schema('sif')===$sif&&Pay::schema('web')===$web&&Pay::schema('intranet')===$intra,'physical targets');
    check(Pay::payRequest(['HTTP_HOST'=>$host,'HTTPS'=>'on']),'correct host');
    check(!Pay::payRequest(['HTTP_HOST'=>'pay-dev.prisma.cat','HTTPS'=>'on']),'wrong host');
    check(!Pay::payRequest(['HTTP_HOST'=>$host]),'non TLS');
}
putenv('SIF_ENV=development');
check(!Pay::enabled('USOC')&&!TransitionalBusinessRuntime::enabled('USOC'),'no DEV promotion');
echo "Transitional business matrix PASS\n";
