<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'environment'=>'production',
    'run'=>'economic-prepare-prod-20270101-01',
    'queue_run'=>'economic-final-prod-20270101-02',
    'queue_report_sha256'=>'',
    'evidence_index_sha256'=>'', // RESIDUAL: only reviewed derived WEB/SIF owner proofs.
    // Optional DEV-first preparation: uncomment both and use a NEW run.
    // 'legacy_scope'=>'RESIDUAL', // only after dev-graph-verify
    // 'dev_export_sha256'=>'SHA256_RESIDUAL_EXCLUSION',
    'budget_seconds'=>12,
    'ca'=>[],
];
