<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'run'=>'complement-prod-20270101-01',
    'environment'=>'production',
    'passes'=>1,
    'budget_seconds'=>10,
    'max_steps'=>24,
    'ca'=>[],
];
