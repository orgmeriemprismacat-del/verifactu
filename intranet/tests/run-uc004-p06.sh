#!/usr/bin/env bash
set -euo pipefail

# Execució aïllada: sintaxi i simulació JS. No substitueix E2E/DB.
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$REPO_ROOT"

for executable in php node; do
  if ! command -v "$executable" >/dev/null 2>&1; then
    printf '[INFRA FAIL] Falta %s\n' "$executable" >&2
    exit 2
  fi
done

php_files=(
  intranet/alumnes-genera-factura-abans-pagar.php
  intranet/SifInvoiceBeforePaymentAccess.php
  intranet/SifUc004InscriptionSearchInput.php
  intranet/SifUc004InscriptionSearchHtml.php
  intranet/SifUc004IssueRequestValidator.php
  intranet/app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php
  intranet/tests/test-uc004-inscription-search.php
  intranet/tests/test-uc004-issue-request-validator.php
  intranet/SifInternalDocumentClient.php
  intranet/SifUc004DocumentClient.php
  intranet/SifUc004DocumentResponseGuard.php
  intranet/tests/test-uc004-document-response-guard.php
  intranet/tests/test-uc004-access-document-client.php
  intranet/tests/test-uc004-document-client-loopback.php
  intranet/app/ajax/alumnes/sifFacturaAbansPagar.php
  intranet/app/ajax/alumnes/sifFacturaAbansPagarToken.php
  intranet/app/ajax/alumnes/sifFacturaAbansPagarEntitats.php
  intranet/app/ajax/alumnes/sifFacturaAbansPagarDocument.php
)
for file in "${php_files[@]}"; do
  php -l "$file"
done

php intranet/tests/test-uc004-access-document-client.php
php intranet/tests/test-uc004-document-response-guard.php
php intranet/tests/test-uc004-inscription-search.php
php intranet/tests/test-uc004-issue-request-validator.php
php intranet/tests/test-uc004-document-client-loopback.php
node --check intranet/js/alumnes-genera-factura-abans-pagar.js
node --check intranet/tests/test-uc004-p06-browser.cjs
node intranet/tests/test-uc004-p06-browser.cjs

printf '[PASS] UC-004 P06: lint PHP, sintaxi JS, proves browser simulades\n'
printf '[PENDENT] HTTP, HMAC/CSRF amb sessió real, MySQL, PDF real i E2E\n'
