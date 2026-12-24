#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
for file in \
  "$root/sif/src/Service/ManualCourseReceiptNoticePlan.php" \
  "$root/sif/src/Service/ManualCourseReceiptNoticeService.php" \
  "$root/sif/src/Service/ManualCourseReceiptMailComposer.php" \
  "$root/sif/src/Service/ManualCourseReceiptDeliveryWorker.php" \
  "$root/sif/scripts/queue-uc002-manual-receipt-notice.php" \
  "$root/sif/scripts/process-uc002-manual-receipt-notice.php" \
  "$root/sif/public/api/payments/manual-notice.php" \
  "$root/intranet/app/ajax/alumnes/enviarRebutManual.php" \
  "$root/sif/tests/run-uc002-manual-notice-offline.php"; do
  php -l "$file"
done

# Every public method must fail before dependencies, sessions, SQL or SMTP.
for file in \
  "$root/sif/public/api/payments/manual-notice.php" \
  "$root/intranet/app/ajax/alumnes/enviarRebutManual.php"; do
  for method in GET POST PUT HEAD; do
    php -r '
      $_SERVER["REQUEST_METHOD"]=$argv[2];
      $_SERVER["CONTENT_TYPE"]="application/json";
      $_SERVER["HTTP_X_SIF_SIGNATURE"]="not-authorized";
      ob_start();
      require $argv[1];
      $raw=ob_get_clean();
      $data=json_decode($raw,true);
      if (http_response_code()!==503 || !is_array($data)
          || ($data["ok"]??null)!==false
          || ($data["status"]??null)!=="UNAVAILABLE") {
        fwrite(STDERR,"FAIL UC002 disabled notice HTTP boundary\n");
        exit(1);
      }
    ' "$file" "$method"
    echo "PASS disabled notice boundary: $method $file"
  done
done

# Pure/Fake PDO tests only. Never invoke schema-recreating run-tests.php.
php "$root/sif/tests/run-uc002-manual-notice-offline.php"
# Pure WEB account boundary; no connection or secrets are opened.
php "$root/sif/tests/run-uc002-web-reader-isolation-no-db.php"
