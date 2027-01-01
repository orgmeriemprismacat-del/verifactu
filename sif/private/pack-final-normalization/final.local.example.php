<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'scope'=>'HISTORICAL', // exact scope of the preview; OPERATIONAL_UNPAID for the priority route
    'mode'=>'PREPARE', // PREPARE, APPLY after explicit permit, RECONCILE
    'run'=>'prod-pack-final-execution-20270101-01',
    'preview_run'=>'',
    'preview_report_sha256'=>'',
    'execution_plan_sha256'=>'', // exact execution-plan.json bytes after PREPARE
    'fees'=>[], // identical to preview
    'ca'=>[],
];
