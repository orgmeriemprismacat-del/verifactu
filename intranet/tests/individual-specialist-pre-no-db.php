<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IndividualSpecialistCancellationBridge.php';
require_once __DIR__.'/../app/EnrollmentCancellationRuntime.php';

$_SERVER['DOCUMENT_ROOT']=realpath(__DIR__.'/../public');
foreach (['SIF_ENV=preproduction','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0',
    'SIF_ENROLLMENT_CANCELLATION_UI_ENABLED=1','INTRA_CANCELLATION_2008_DEV=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=1'] as $setting) putenv($setting);
function expectFactory(string $file,bool $expected):void {
    putenv('INTRA_INDIVIDUAL_SPECIALIST_FACTORY_SHA256='.hash_file('sha256',__DIR__.'/../private/config/'.$file));
    if (IndividualSpecialistCancellationBridge::configured()!==$expected)
        throw new RuntimeException('Unexpected specialist factory selection');
}
$pre='individual-specialist-runtime-pre.php';
expectFactory('individual-specialist-runtime.php',false);
expectFactory($pre,true);
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=0');
expectFactory($pre,false);
putenv('SIF_ENV=production');
expectFactory($pre,false);
echo "PASS PRE private factory selection and fence\n";
