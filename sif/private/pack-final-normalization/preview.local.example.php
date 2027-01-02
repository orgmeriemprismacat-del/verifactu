<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'run'=>'prod-pack-operatiu-20270101-03',
    'scope'=>'OPERATIONAL_UNPAID', // Only fully active and currently offered packs; historical bulk normalization deferred
    'audit_run'=>'', // leave empty for OPERATIONAL_UNPAID
    'audit_report_sha256'=>'', // leave empty for OPERATIONAL_UNPAID
    'budget_seconds'=>12,
    'ca'=>[], // optional private TLS CA paths, same structure as final SIF audit
    // Only independently evidenced fees, kept at the original enrollment.
    // Key enrollment ID => ['idpag'=>int, 'before_a_pagar'=>'decimal', 'fee'=>'decimal'].
    // Do not publish production IDs or evidence to GitHub.
    'fees'=>[],
];

