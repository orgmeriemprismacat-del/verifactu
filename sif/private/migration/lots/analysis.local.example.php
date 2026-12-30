<?php
declare(strict_types=1);
// Copiar només com a analysis.local.php PRIVAT. No versionar el fitxer real.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    // Identificador de la fotografia observacional. Canviar-lo per repetir-la.
    'run'=>'inventari-20261230-01',
    // Mode recomanat sense cap credencial de producció a DEV.
    'source_mode'=>'import',
    'source_run'=>'gestio-20261230-01',
    // La font és private/migration-data/source-import/<source_run>/manifest.json.
    // NO emplenar cap usuari o contrasenya de gestio en aquest mode.
    // El mode 'direct' anterior només admet un compte independent SELECT-only.
    'source'=>['dsn'=>'','user'=>'','password'=>''],
    'source_ca'=>'',
    'batch_rows'=>500,
    'budget_seconds'=>15,
    'reserve_minutes'=>239,
    'margin_percent'=>25,
    // Rendiments EFECTIUS en unitats/s, inclosa comprovació, aplicació i esperes,
    // acreditats en clon. Buit = només escenaris de sensibilitat, cap ETA certificada.
    'measured_rates'=>[], // rows, invoices, bridges, projections
    'fixed_minutes'=>null, // còpies, validació, canvi, revisió; retorn separat
];
