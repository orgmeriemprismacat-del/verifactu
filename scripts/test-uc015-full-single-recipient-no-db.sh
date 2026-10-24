#!/usr/bin/env bash
# UC-015 full single-recipient PACK: local, read-only/no-DB regressions.
# No MySQL, HTTP, Redsys, SMTP, AEAT, migrations, flags or FTP.
set -euo pipefail
cd "$(dirname "$0")/.."
for source in \
  web/ajax/enviarInscripcioPack.php \
  web/inc/PackPaymentGate.php \
  web/inc/PackEnrollmentMoneyAllocator.php \
  web/inc/PackEnrollmentPostCommitMailer.php \
  web/inc/PackEnrollmentRequestFingerprint.php \
  web/ajax/mostrar_pagina_pagament_grup_automatic.php \
  sif/src/Service/RedsysPackInvoiceService.php \
  sif/src/Service/RedsysPackEvidenceVerifier.php; do
  php -l "$source"
done
php web/tests/uc015_pack_full_single_recipient_no_db.php
php web/tests/uc015_pack_enrollment_money_no_db.php
php web/tests/uc015_pack_enrollment_money_property_no_db.php
php web/tests/uc015_pack_postcommit_mail_no_db.php
php web/tests/uc015_pack_request_fingerprint_no_db.php
php -n web/tests/uc015_pack_bounded_scope_no_db.php
php sif/tests/run-uc015-pack-evidence-decimals-no-db.php
echo 'UC-015 PACK one-recipient source/lint/offline gates passed (no bank or database tested)'
