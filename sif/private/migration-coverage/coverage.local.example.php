<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
// Copiar només com coverage.local.php privat 0600; no inclou credencials.
return [
    'run'=>'coverage-prod-20270101-01',
    'environment'=>'production', // PAY PROD; development només PAY DEV amb analysis.local.php existent.
    'passes'=>1, // observació preliminar; 2 passades només en un tall estable.
    'budget_seconds'=>10,
    'max_steps'=>24,
    'ca'=>[], // mateixa opció CA privada del lector final PROD, per gestio/web/factures.
];
