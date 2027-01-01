<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'environment'=>'production',
    'run'=>'priority-prod-20270101-01',
    'budget_seconds'=>8,
    'max_steps'=>8,
    'ca'=>[], // Igual que el lector fiscal PROD existent; no inclou secrets.
];
