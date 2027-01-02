<?php
declare(strict_types=1);
require __DIR__.'/../app/EnrollmentCancellationRuntime.php';

$old=[];
$pre=['SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED'=>'1'];
foreach (['SIF_ENV','SIF_ENROLLMENT_CANCELLATION_UI_ENABLED','INTRA_CANCELLATION_2008_DEV',...array_keys($pre)] as $name)
    $old[$name]=getenv($name);
try {
    foreach ($pre as $name=>$value) putenv("$name=$value");
    foreach (['development','test','preproduction','production',''] as $env) {
        foreach (['0','1',''] as $ui) {
            foreach (['0','1',''] as $transition) {
                putenv('SIF_ENV='.$env);
                putenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED='.$ui);
                putenv('INTRA_CANCELLATION_2008_DEV='.$transition);
                $expected=in_array($env,['development','preproduction'],true) && $ui==='1' && $transition==='1';
                if (EnrollmentCancellationRuntime::transitionalEnabled()!==$expected)
                    throw new RuntimeException('Cancellation mode mismatch');
            }
        }
    }
    echo "OK 45 cancellation mode combinations\n";
} finally {
    foreach ($old as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}

require __DIR__.'/cancellation-paid-pre.php';
