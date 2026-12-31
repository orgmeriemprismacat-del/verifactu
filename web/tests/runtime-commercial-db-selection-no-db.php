<?php
declare(strict_types=1);
// Standalone offline test, also accepts the private PAY mirror as test target.
$root=dirname(__DIR__,2);
$base=getenv('TEST_CHECKOUT_MIRROR')==='1'?$root.'/sif/private/checkout-release/inc':$root.'/web/app/inc';
require $base.'/TransitionalLegacyWriterGuard.php';
require $base.'/TransitionalDedicatedWebWriter.php';
function deny(callable $fn):void{try{$fn();}catch(RuntimeException){return;}throw new LogicException('Unexpected acceptance');}
putenv('SIF_ENV=production');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=1');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
foreach (['web','gestio'] as $name) {
    putenv('WEB_DB_NAME='.$name);
    if(TransitionalDedicatedWebWriter::schema()!==$name)throw new LogicException('Wrong runtime target');
    TransitionalLegacyWriterGuard::assertWebConfig($name,'fixture.invalid','synthetic');
    deny(fn()=>TransitionalLegacyWriterGuard::assertWebConfig($name==='web'?'gestio':'web','fixture.invalid','synthetic'));
}
foreach (['','gestio_dev','web_pre','factures'] as $bad){
    putenv('WEB_DB_NAME='.$bad);deny(fn()=>TransitionalDedicatedWebWriter::schema());
}
putenv('WEB_DB_NAME');deny(fn()=>TransitionalDedicatedWebWriter::schema());
echo "WEB/PAY runtime commercial schema PASS (no DB)\n";
