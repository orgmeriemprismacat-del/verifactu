#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

# UC-001/007/WEB projection integration: read-only/no-DB checks.
# This runner does NOT prove a release, does NOT use a database, and never
# enables the WEB outbox, SMTP, external HTTP, AEAT or fiscal emission.
files=(
  sif/src/Service/InternalInvoiceIssuePayloadPolicy.php
  sif/tests/Unit/InternalInvoiceIssuePayloadPolicyTest.php
  sif/tests/run-uc001-issue-boundary.php
  sif/src/Repository/InvoiceRepository.php
  sif/src/Service/WebInvoiceRelationOutbox.php
  sif/src/Service/WebInvoiceRelationWriter.php
  sif/src/Service/WebInvoiceRelationProjectionPlan.php
  sif/src/Service/WebSifInvoiceBridgePlanner.php
  sif/tests/Unit/WebInvoiceRelationWriterNoDbTest.php
  sif/tests/Unit/WebInvoiceRelationProjectionPlanTest.php
  sif/tests/run-web-invoice-relation-writer-no-db.php
  sif/scripts/sync-web-invoice-relations.php
  intranet/SifInternalDocumentClient.php
  intranet/Uc001LegacyInvoiceDetail.php
  intranet/Uc001HistoricalFullReadGate.php
  intranet/Uc001LegacyInvoiceLookup.php
  intranet/tests/test-uc001-legacy-full-reader-no-sif.php
  intranet/Uc001InvoicePageCutoverGate.php
  intranet/alumnes-factura.php
  intranet/app/ajax/alumnes/mostraModalConsultaInformacio_Factures.php
  intranet/app/ajax/alumnes/mostraModalPrevFactura_Factures.php
  intranet/app/ajax/alumnes/descarregaFactura.php
  intranet/tests/test-uc001-browser-history-boundary.php
  intranet/tests/test-uc001-history-presenter-no-db.php
  intranet/tests/test-uc001-history-list-no-db.php
  intranet/tests/test-uc001-invoice-page-cutover.php
  intranet/tests/test-uc001-page-browser-assets.php
  intranet/tests/test-uc001-document-targets.php
  sif/src/Service/PrivateDocumentStore.php
  intranet/app/ajax/alumnes/sifFactures.php
  sif/tests/run-uc007-read-boundary-no-db.php
  intranet/tests/test-uc001-document-curl-budget.php
)
for f in "${files[@]}"; do
  php -l "$f"
done

php sif/tests/run-uc001-issue-boundary.php
php sif/tests/Unit/WebInvoiceRelationProjectionPlanTest.php
php sif/tests/run-web-invoice-relation-writer-no-db.php
php sif/tests/run-uc007-read-boundary-no-db.php
php intranet/tests/test-uc001-browser-history-boundary.php
php intranet/tests/test-uc001-invoice-page-cutover.php
php intranet/tests/test-uc001-legacy-full-reader-no-sif.php
php intranet/tests/test-uc001-page-browser-assets.php
php -l intranet/tests/test-uc001-history-presenter-no-db.php
php intranet/tests/test-uc001-history-presenter-no-db.php
php -l intranet/tests/test-uc001-history-list-no-db.php
php intranet/tests/test-uc001-history-list-no-db.php
# HTTP loopback with the SIF/reader flags forced to 0; never uses MySQL.
python3 intranet/tests/test-uc001-historic-http-disabled.py
# Uses the real controller, but explicitly FAKE ACL and GESTIO inside a temp docroot.
python3 intranet/tests/test-uc001-historic-http-fake-auth.py
php intranet/tests/test-uc001-document-targets.php
php -n -d allow_url_fopen=0 intranet/tests/test-uc001-document-curl-budget.php

node --check intranet/js/uc001-read-ui.js
node --check intranet/js/alumnes-factura.js
node --check intranet/tests/uc001_historic_modal_response_test.cjs
node intranet/tests/uc001_historic_modal_response_test.cjs
node --check intranet/tests/uc001_legacy_search_response_test.cjs
node intranet/tests/uc001_legacy_search_response_test.cjs

echo "UC-001 integrated no-DB checks PASS; MySQL/HTTP/browser/AEAT/PDF/CI remain separate."
