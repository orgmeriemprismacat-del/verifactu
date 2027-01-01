<?php
// PAY PROD only. Copy as web-prod-phase2-execute.local.php (0600).
// No authorization is provided here. Preview never updates a row.
return [
    'mode'=>'preview',
    'budget_seconds'=>12,
    'source_ca'=>'',
    'web_ca'=>'',
    // Usually the existing approved writer uses the same account as the
    // observed reader. If different, provide the original verified schema,
    // server UUID and account, matching plan.prod_pin exactly. Do not guess.
    'observed_read_identity'=>null,
];
