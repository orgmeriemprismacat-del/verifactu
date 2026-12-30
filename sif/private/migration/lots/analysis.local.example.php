<?php
declare(strict_types=1);
// Copiar només com a analysis.local.php PRIVAT. No versionar el fitxer real.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    // Identificador de la fotografia observacional. Canviar-lo per repetir-la.
    'run'=>'inventari-20261230-01',
    // Compte dedicat EXISTENT de només SELECT sobre gestio. No reutilitzar cap
    // escriptor ni una credencial DEV. No modificar els grants des d'aquí.
    'source'=>['dsn'=>'','user'=>'','password'=>''],
    // Si la connexió és remota, informar la CA de confiança i mantenir TLS verificat.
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
