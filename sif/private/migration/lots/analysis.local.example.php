<?php
declare(strict_types=1);
// Copiar només com a analysis.local.php PRIVAT. No versionar el fitxer real.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    // Identificador de la fotografia observacional. Canviar-lo per repetir-la.
    'run'=>'inventari-20261230-01',
    // Mode explícit aprovat: el compte existent només és accessible al cron CLI.
    // No publicar aquest fitxer. Assignar permisos 0600 per FTP.
    // Les credencials poden tenir permisos d'escriptura: la sessió del cron és
    // verificada READ ONLY i no pot emprar motors d'aplicació.
    'source_mode'=>'direct-existing-account',
    'source'=>[
        'dsn'=>'mysql:host=localhost;dbname=gestio;charset=utf8mb4',
        'user'=>'',
        'password'=>'',
    ],
    // Font remota: CA privada si la confiança del sistema no és suficient; TLS sempre verificat.
    'source_ca'=>'',
    // Alternatives conservades: 'direct' (lector SELECT dedicat), 'import' (manifest FTP).
    'source_run'=>'gestio-20261230-01',
    // SHA-256 exacte del tall verificat de PROD; només si es vol seleccionar
    // exclusivament els registres SIF DEV i no hi ha decisions GESTIO revisades.
    // 'document_snapshot'=>'<64 hex del snapshot productiu>',
    // 'sif_transfer_run'=>'sif-registres-20261231-01',
    // Optional only after a prior FINISHED coordinated plan, not a commit receipt.
    'document_coordination_baseline'=>null,
    'batch_rows'=>500,
    'budget_seconds'=>15,
    'reserve_minutes'=>239,
    'margin_percent'=>25,
    // Rendiments EFECTIUS en unitats/s, inclosa comprovació, aplicació i esperes,
    // acreditats en clon. Buit = només escenaris de sensibilitat, cap ETA certificada.
    'measured_rates'=>[], // rows, invoices, bridges, projections
    'fixed_minutes'=>null, // còpies, validació, canvi, revisió; retorn separat
];
