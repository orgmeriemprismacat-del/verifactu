<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
// Example intentionally cannot authorize execution. Copy privately only after
// review, real writer freeze, and explicit approval of the concrete plan.
return [
    'run'=>'',
    'plan_sha256'=>'',
    'approved_by'=>'',
    'freeze_evidence'=>'',
    'operational_review_evidence'=>'', // only OPERATIONAL_UNPAID: reviewed concrete plan and dependencies
    'backup_evidence'=>'', // only OPERATIONAL_UNPAID: actual recoverable backup reference
    'audit_review_evidence'=>'', // resolved or explicitly reviewed fiscal audit findings
    'writers_stopped'=>false,
    'expires'=>0,
    'approved_case_count'=>null,
    'approved_transfer_count'=>null,
];
