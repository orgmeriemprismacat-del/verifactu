#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"

for file in \
  intranet/LegacyInvoiceMutationAuthorization.php \
  intranet/SifAuthenticatedActor.php \
  intranet/SifInternalApiClient.php \
  intranet/SifLegacyInvoiceMutationGuard.php \
  intranet/tests/test-uc001-legacy-invoice-authorization.php \
  intranet/tests/test-uc001-sif-boundary.php; do
  php -l "$file"
done
php intranet/tests/test-uc001-legacy-invoice-authorization.php
php intranet/tests/test-uc001-sif-boundary.php
