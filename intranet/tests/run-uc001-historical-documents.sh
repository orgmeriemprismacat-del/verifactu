#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
if [[ $# -gt 1 || ( $# -eq 1 && "$1" != '--browser' ) ]]; then
  echo 'Usage: bash intranet/tests/run-uc001-historical-documents.sh [--browser]' >&2
  exit 2
fi
for file in intranet/Uc001HistoricalDocumentReader.php \
  intranet/Uc001HistoricalFullReadGate.php \
  intranet/tests/test-uc001-historical-full-read-gate.php \
  intranet/Uc001HistoricalDocumentRuntime.php intranet/Uc001InvoicePageView.php \
  intranet/factures-historiques.php intranet/app/ajax/alumnes/sifDocumentsHistorics.php \
  intranet/tests/test-uc001-historical-document-reader.php; do
  php -l "$file"
done
node --check intranet/js/uc001-historical-documents.js
node --check intranet/tests/uc001_historical_documents_dom_test.cjs
node --check intranet/tests/uc001_historical_documents_browser.cjs
php intranet/tests/test-uc001-historical-full-read-gate.php
php intranet/tests/test-uc001-historical-document-reader.php
node intranet/tests/uc001_historical_documents_dom_test.cjs
python3 intranet/tests/test-uc001-historical-documents-http.py "$@"
echo 'UC-001 historical reader PASS; real session, MySQL, custody and hosting remain separate.'
