<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'run'=>'prod-pack-final-20270101-01',
    'scope'=>'HISTORICAL', // OPERATIONAL_UNPAID: only active, unpaid packs with no fiscal dependency; leave audit fields and fees empty
    'audit_run'=>'', // finished seven-plan final SIF audit run (historical only)
    'audit_report_sha256'=>'', // SHA-256 of exact report.json bytes, not a plan SHA
    'budget_seconds'=>12,
    'ca'=>[], // optional private TLS CA paths, same structure as final SIF audit
    // Only independently evidenced fees, kept at the original enrollment.
    // Key enrollment ID => ['idpag'=>int, 'before_a_pagar'=>'decimal', 'fee'=>'decimal'].
    // Do not publish production IDs or evidence to GitHub.
    'fees'=>[],
];
