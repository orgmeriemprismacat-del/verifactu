# UC-015 full single-recipient PACK: local read-only/no-DB regressions.
# Does not access MySQL, HTTP, Redsys, SMTP, AEAT, FTP or production.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Push-Location $root
try {
    $php = (Get-Command php -ErrorAction Stop).Source
    $files = @(
        'web/ajax/enviarInscripcioPack.php',
        'web/inc/PackPaymentGate.php',
        'web/inc/PackEnrollmentMoneyAllocator.php',
        'web/inc/PackEnrollmentPostCommitMailer.php',
        'web/inc/PackEnrollmentRequestFingerprint.php',
        'web/ajax/mostrar_pagina_pagament_grup_automatic.php',
        'sif/src/Service/RedsysPackInvoiceService.php',
        'sif/src/Service/RedsysPackEvidenceVerifier.php'
    )
    foreach ($file in $files) {
        & $php -l $file
        if ($LASTEXITCODE -ne 0) { throw "PHP lint failed: $file" }
    }
    $runners = @(
        'web/tests/uc015_pack_full_single_recipient_no_db.php',
        'web/tests/uc015_pack_enrollment_money_no_db.php',
        'web/tests/uc015_pack_enrollment_money_property_no_db.php',
        'web/tests/uc015_pack_postcommit_mail_no_db.php',
        'web/tests/uc015_pack_request_fingerprint_no_db.php'
    )
    foreach ($runner in $runners) {
        & $php $runner
        if ($LASTEXITCODE -ne 0) { throw "UC015 offline test failed: $runner" }
    }
    & $php -n 'web/tests/uc015_pack_bounded_scope_no_db.php'
    if ($LASTEXITCODE -ne 0) { throw 'UC015 fake mysqli bounded scope failed' }
    & $php 'sif/tests/run-uc015-pack-evidence-decimals-no-db.php'
    if ($LASTEXITCODE -ne 0) { throw 'UC015 exact evidence failed' }
    Write-Host 'UC-015 PACK one-recipient source/lint/offline gates passed (no bank or database tested)'
}
finally { Pop-Location }
