<?php
declare(strict_types=1);
require __DIR__.'/../app/EnrollmentCancellationRuntime.php';

$old=[];
foreach (['SIF_ENV','SIF_ENROLLMENT_CANCELLATION_UI_ENABLED','INTRA_CANCELLATION_2008_DEV'] as $name)
    $old[$name]=getenv($name);
try {
    foreach (['development','test','preproduction','production',''] as $env) {
        foreach (['0','1',''] as $ui) {
            foreach (['0','1',''] as $transition) {
                putenv('SIF_ENV='.$env);
                putenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED='.$ui);
                putenv('INTRA_CANCELLATION_2008_DEV='.$transition);
                $expected=$env==='development' && $ui==='1' && $transition==='1';
                if (EnrollmentCancellationRuntime::transitionalEnabled()!==$expected)
                    throw new RuntimeException('Cancellation mode mismatch');
            }
        }
    }
    echo "OK 45 cancellation mode combinations\n";
} finally {
    foreach ($old as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}
