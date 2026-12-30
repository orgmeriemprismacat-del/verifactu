<?php
declare(strict_types=1);
// NOMÉS al PAY de PRODUCCIÓ. Copia privada amb nom source.local.php.
// NO pujar a PAY-DEV, GitHub ni public. No compartir les claus.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'host_role'=>'pay.prisma.cat',
    'run'=>'gestio-20261230-01',
    'source'=>[
        'dsn'=>'mysql:host=localhost;dbname=gestio;charset=utf8mb4',
        'user'=>'',
        'password'=>'',
    ],
    // Si host no és local, el fitxer CA privat de confiança per verificar TLS.
    'source_ca'=>'',
    'batch_rows'=>500,
    'budget_seconds'=>15,
];
