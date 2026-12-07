#!/bin/sh
set -eu
notification_root=$(CDPATH='' cd -- "$(dirname "$0")/../.." && pwd)
cd "$notification_root"
notification_php=${PHP_TEST_BINARY:-php}
for suite in \
  intranet/tests/test-notificacions-service.php \
  intranet/tests/test-application-error-notification-producer.php \
  intranet/tests/test-application-error-journal.php \
  intranet/tests/test-notification-error-hooks.php \
  intranet/tests/test-sif-incident-notification-bridge.php \
  intranet/tests/test-sif-incident-notification-projection.php \
  intranet/tests/test-notification-cursor-canonical.php \
  intranet/tests/test-intra-notifications-shell-static.php \
  web/tests/legacy_web_error_logger_test.php
do
  "$notification_php" "$suite"
done
