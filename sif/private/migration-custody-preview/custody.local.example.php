<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'environment'=>'production',
    'run'=>'custody-preview-prod-20270101-01',
    'source_id'=>0, // Substituir per l'ID ORIGINAL acreditat; 0 és invàlid.
    'type'=>'PDF',
    'original_sha256'=>'', // SHA real dels bytes originals privats; buit és invàlid.
    'ca'=>[],
];
