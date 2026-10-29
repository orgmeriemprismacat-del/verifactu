#!/usr/bin/env bash
# No database, HTTP, email or real merchant credentials are used by these tests.
set -euo pipefail
cd "$(dirname "$0")/../.."
command -v php >/dev/null
for file in \
  sif/src/Service/GroupV1ReviewEvidence.php \
  sif/src/Service/GroupV1SifReadOnlyPreviewService.php \
  sif/public/api/payments/group-v1-review-preview.php \
  sif/tests/run-group-v1-sif-preview-pure.php \
  sif/tests/run-group-v1-review-boundary-no-db.php; do
  php -l "$file"
done
php sif/tests/run-group-v1-sif-preview-pure.php
php sif/tests/run-group-v1-review-boundary-no-db.php
