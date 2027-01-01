<?php
declare(strict_types=1);
// Copiar com final-sif-audit.local.php (0600), només PAY PROD, fora de public.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'run'=>'prod-sif-audit-20261231-01',
    // SHA del snapshot DOCUMENTAL, no el snapshot posterior de matrícules.
    'document_snapshot'=>'',
    // SHA del camp plan de cada coordinació FINISHED, en ordre 1..6.
    // Es pot observar un prefix 1..5, però no dona conciliació final.
    'plans'=>[],
    // Exercicis que es podran continuar numerant durant el tall.
    'sequence_years'=>[2026,2027],
    'budget_seconds'=>12,
    // Opcional CA privada per a connexions remotes. TLS verificat sempre.
    'ca'=>[],
];
