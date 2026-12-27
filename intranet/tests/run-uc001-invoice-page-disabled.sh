#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
page="$root/intranet/alumnes-factura.php"
helper="$root/intranet/Uc001InvoicePageCutoverGate.php"
php -l "$page" >/dev/null
php -l "$helper" >/dev/null

for method in GET POST PUT; do
  SIF_UC001_INVOICE_PAGE_ENABLED=0 \
  SIF_UC007_QUERY_ENABLED=0 \
  SIF_UC005_RECTIFICATION_UI_ENABLED=0 \
  SIF_UC001_APPROVED_JS_BLOB=missing \
  php -r '
    $_SERVER["REQUEST_METHOD"] = $argv[2];
    $_GET = ["id" => "1"];
    $_POST = ["action" => "confirm", "uuid_factura" => "fake"];
    ob_start();
    require $argv[1];
    $response = ob_get_clean();
    $get = $argv[2] === "GET";
    $body = $get ? null : json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    if (http_response_code() !== 503
        || ($get ? (!str_contains($response, "<html") || !str_contains($response, "Consulta factures"))
            : (!is_array($body) || ($body["ok"] ?? null) !== false
                || ($body["error_code"] ?? null) !== "UC001_INVOICE_PAGE_CUTOVER_NOT_READY"
                || ($body["mutation_performed"] ?? null) !== false || str_contains($response, "<html")))
        || str_contains($response, "sifUc005RectificationConfig")) {
        fwrite(STDERR, "FAIL: page missing-dependency or disabled gate\n");
        exit(1);
    }
  ' "$page" "$method"
  echo "PASS UC-001 invoice page [$method]: fail-closed 503; HTML on GET, no CSRF"
done
