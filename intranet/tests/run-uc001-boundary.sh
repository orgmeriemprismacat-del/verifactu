#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"

for file in \
  intranet/LegacyInvoiceMutationAuthorization.php \
  intranet/SifAuthenticatedActor.php \
  intranet/SifInternalApiClient.php \
  intranet/SifLegacyInvoiceMutationGuard.php \
  intranet/IntranetMutationCsrf.php \
  intranet/tests/test-uc001-legacy-invoice-authorization.php \
  intranet/tests/test-uc001-sif-boundary.php \
  intranet/tests/test-uc001-intranet-mutation-csrf.php \
  intranet/tests/Uc001LegacyWriterStaticAudit.php \
  intranet/tests/test-uc001-legacy-writer-static-audit.php \
  intranet/tests/check-uc001-legacy-writer-gate.php \
  intranet/tests/Uc001LegacyConsumerCutoverGate.php \
  intranet/tests/check-uc001-consumer-cutover.php \
  intranet/tests/test-uc001-consumer-cutover-gate.php \
  intranet/tests/Uc001StagedInvoiceJsAudit.php \
  intranet/tests/check-uc001-staged-invoice-js.php \
  intranet/tests/test-uc001-staged-invoice-js.php \
  intranet/Uc001InvoicePageCutoverGate.php \
  intranet/alumnes-factura.php \
  intranet/tests/check-uc001-invoice-page-cutover.php \
  intranet/tests/test-uc001-invoice-page-cutover.php \
  intranet/tests/test-uc001-session-approval-pins.php \
  intranet/tests/test-uc001-page-browser-assets.php \
  intranet/Uc001InvoicePageActorMode.php \
  intranet/tests/test-uc001-invoice-page-actor-mode.php \
  intranet/tests/test-uc001-invoice-page-mock-runtime.php; do
  php -l "$file"
done
php intranet/tests/test-uc001-legacy-invoice-authorization.php
php intranet/tests/test-uc001-sif-boundary.php
php intranet/tests/test-uc001-intranet-mutation-csrf.php
php intranet/tests/test-uc001-legacy-writer-static-audit.php
php intranet/tests/test-uc001-consumer-cutover-gate.php
php intranet/tests/test-uc001-staged-invoice-js.php
php intranet/tests/test-uc001-invoice-page-cutover.php
php intranet/tests/test-uc001-session-approval-pins.php
php intranet/tests/test-uc001-page-browser-assets.php
php intranet/tests/test-uc001-invoice-page-actor-mode.php
php intranet/tests/test-uc001-invoice-page-mock-runtime.php
bash intranet/tests/run-uc001-invoice-page-disabled.sh
bash intranet/tests/run-uc001-legacy-tombstones.sh
# UC-001 document read boundary; the second runner uses a fake cURL and no network.
php -l intranet/tests/test-uc001-document-targets.php
php -l intranet/tests/test-uc001-document-curl-budget.php
php intranet/tests/test-uc001-document-targets.php
php -n -d allow_url_fopen=0 intranet/tests/test-uc001-document-curl-budget.php
