#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
for file in intranet/Intranet.php intranet/IntranetProva.php \
  intranet/LegacyConnexioWeb.php intranet/tests/test-uc001-retired-class-methods.php; do
  php -l "$file"
done
php intranet/tests/test-uc001-retired-class-methods.php
bash intranet/tests/run-uc001-legacy-tombstones.sh
