#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
PHP="${PHP_BINARY:-php}"
cd "$ROOT"
# Deliberately no bootstrap.php, TestDatabase::fresh(), SQL, POST or SMTP.
for file in \
    intranet/LegacyNoviceDecisionWriter.php \
    intranet/tests/uc111-legacy-decision-writer-structural-test.php \
    intranet/tests/uc111-legacy-decision-writer-runtime-test.php \
    sif/public/api/novice-promotion/manage.php \
    sif/tests/run-uc111-manage-input-pure.php \
    web/ajax/enviarImatgeSocRecentTitulat.php \
    web/tests/uc111-private-evidence-boundary-test.php
do
    "$PHP" -n -l "$file"
done
"$PHP" -n intranet/tests/uc111-legacy-decision-writer-runtime-test.php
"$PHP" -n sif/tests/run-uc111-manage-input-pure.php
"$PHP" -n web/tests/uc111-private-evidence-boundary-test.php
