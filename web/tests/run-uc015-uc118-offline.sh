#!/usr/bin/env bash
# PACK/GRUP acceptance without network, database credentials, browser, SMTP or Redsys.
# Run from a complete clean repository checkout with PHP >= 8.2 and Node >= 20.
set -euo pipefail
cd "$(dirname "$0")/../.."

command -v php >/dev/null || { echo 'PHP executable missing' >&2; exit 2; }
command -v node >/dev/null || { echo 'Node executable missing' >&2; exit 2; }

echo '[1/3] PHP syntax — exact runtime paths'
for file in \
  web/public/ajax/enviarInscripcioPack.php \
  web/public/ajax/enviaDades_DescompteGrup.php \
  web/app/DescompteGrup.php \
  web/app/inc/Uc118GroupSmtpCredentialsReader.php \
  web/app/inc/PackEnrollmentMoneyAllocator.php \
  web/app/inc/PackEnrollmentPostCommitMailer.php \
  web/app/scripts/preflight-course-dev.php \
  web/public/ajax/dev-course-preflight.php
do
  php -l "$file"
done

echo '[2/3] Isolated PHP — pure fixtures, no MySQL or SMTP service'
for file in \
  web/tests/uc015_pack_enrollment_money_no_db.php \
  web/tests/uc015_pack_enrollment_money_property_no_db.php \
  web/tests/uc015_pack_postcommit_mail_no_db.php \
  web/tests/uc118_group_smtp_guard_pure.php \
  web/tests/uc118_group_minimum_no_db.php \
  web/tests/uc118_group_presented_quote_gate_pure.php \
  web/tests/uc118_group_readonly_recovery_pure.php \
  web/tests/uc091_group_quote_acceptance_pure.php
do
  php "$file"
done
php -n web/tests/uc118_group_smtp_credentials_fake_mysqli_no_db.php

echo '[3/3] JS source contracts — read only'
for file in \
  web/tests/web_enrollment_mail_formacio_no_db.cjs \
  web/tests/uc015_pack_enrollment_writer_contract.cjs \
  web/tests/uc015_pack_smtp_credentials_diagnostics_no_db.cjs \
  web/tests/uc015_pack_submit_retry_guard_no_db.cjs \
  web/tests/uc118_group_postcommit_smtp_contract.cjs \
  web/tests/uc118_group_smtp_parity_no_db.cjs \
  web/tests/uc118_group_submission_singleflight_contract.cjs \
  web/tests/uc015_uc118_dev_readiness_contract_no_db.cjs
do
  node "$file"
done
echo 'PASS: all available UC015/UC118 offline tests and lints passed.'
echo 'NOT VERIFIED: WEB-DEV database, mail transport, browser, PAY, Redsys or fiscal workers.'
