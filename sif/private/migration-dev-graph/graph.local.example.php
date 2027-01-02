<?php
return [
    'environment'=>'production','run'=>'prod-historical-graph-20270101-01',
    'export_run'=>'dev-historical-graph-20270101-02','manifest_sha256'=>'SHA256_MANIFEST',
    'mode'=>'PREVIEW','budget_seconds'=>15,
    // Set only in APPLY/VERIFY (same run), from the finished PREVIEW report.
    'preview_sha256'=>null,
    // Set only in APPLY, after real backup and explicit approval.
    'permit_sha256'=>null,
];
