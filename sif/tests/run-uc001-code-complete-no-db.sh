#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"

# Only synthetic/no-DB fixtures. No hosting, network outside loopback,
# fiscal issuance, migrations, SMTP, AEAT, Redsys or flag activation.
for path in \
  sif/tests/run-uc001-integrated-no-db.sh \
  intranet/tests/run-uc001-historical-documents.sh \
  intranet/tests/run-uc001-retired-methods.sh \
  intranet/tests/run-uc007-legacy-relation-mysqli.sh \
  sif/tests/run-uc001-reviewed-tests.php; do
  if [[ ! -f "$path" ]]; then
    echo "UC-001 integration dependency unavailable: $path" >&2
    exit 1
  fi
done

bash sif/tests/run-uc001-integrated-no-db.sh
bash intranet/tests/run-uc001-historical-documents.sh
bash intranet/tests/run-uc001-retired-methods.sh
bash intranet/tests/run-uc007-legacy-relation-mysqli.sh
php sif/tests/run-uc001-reviewed-tests.php --unit

echo 'UC-001 code-level no-DB suite PASS; environment/E2E acceptance remains separate.'
