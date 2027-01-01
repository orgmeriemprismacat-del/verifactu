<?php
// Copy to web-prod-phase2.local.php (0600) only on PAY DEV.
return [
    'run'=>'web-prod-phase2-20270101-01',
    'refresh_run'=>'web-inscripcions-refresh-20261231-01',
    'web_manifest'=>'bb23f4c638d0c3724d3c054730fb7d57cb8973e06902c355de10b9e3e7950baf',
    'expected_enrollments'=>118986,
    // candidate_pin_sha256 from execution-report(2).json: schema/server UUID/account.
    // NOT production-check.local.php's separate reader fingerprint (hostname/port/db/account).
    'expected_web_pin'=>'4188c51d39fb75d4f7aaf22fd890a0329a92fa9c5ad4e51d4fe0faaa8409ff3d',
];
