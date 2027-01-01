<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'operation'=>'QUEUE',
    'environment'=>'production',
    'run'=>'economic-final-prod-20270101-01',
    'census_run'=>'economics-prod-20270101-01',
    'review_batch_sha256'=>'',
    'preview_sha256'=>'',
];
