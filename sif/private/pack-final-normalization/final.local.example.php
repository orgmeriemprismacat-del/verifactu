<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'scope'=>'OPERATIONAL_UNPAID', // exact scope of the preview; historical bulk normalization deferred
    'mode'=>'PREPARE', // PREPARE, APPLY after explicit permit, RECONCILE
    'run'=>'prod-pack-operatiu-exec-20270101-03',
    'preview_run'=>'',
    'preview_report_sha256'=>'',
    'execution_plan_sha256'=>'', // exact execution-plan.json bytes after PREPARE
    'fees'=>[], // identical to preview
    'ca'=>[],
];

