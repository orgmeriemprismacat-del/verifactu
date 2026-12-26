#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
count=0
for pair in \
  'guardarDadesFactura_Factures.php:EDIT_LEGACY_INVOICE' \
  'anularFactura_Factures.php:CANCEL_LEGACY_INVOICE'; do
  filename="${pair%%:*}"
  action="${pair#*:}"
  file="$root/app/ajax/alumnes/$filename"
  php -l "$file" >/dev/null

  # Defense in depth: a tombstone must not load application code or talk to DB/SIF.
  if grep -Eiq '(^|[^a-z])(include|require|mysqli|pdo|curl_init|file_get_contents|exec|shell_exec|passthru|system)[[:space:]]*\(?|Connexio(Web|Intranet)|anularFactura\(|guardarDadesFactura_Factures\(' "$file"; then
    echo "FAIL $filename: unexpected execution/dependency in tombstone" >&2
    exit 1
  fi

  for method in GET POST PUT; do
    php -r '
      $_SERVER["REQUEST_METHOD"] = $argv[2];
      $_GET = ["id" => "777", "tornar" => "999"];
      $_POST = ["id" => "777", "tornar" => "999", "factura" => "777"];
      ob_start();
      require $argv[1];
      $body = ob_get_clean();
      $reply = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
      if (http_response_code() !== 410
          || !is_array($reply)
          || ($reply["ok"] ?? null) !== false
          || ($reply["error_code"] ?? null) !== "LEGACY_INVOICE_MUTATION_RETIRED"
          || ($reply["action"] ?? null) !== $argv[3]
          || ($reply["mutation_performed"] ?? null) !== false) {
          fwrite(STDERR, "FAIL tombstone HTTP/JSON: " . $argv[1] . " " . $argv[2] . "\n");
          exit(1);
      }
    ' "$file" "$method" "$action"
    count=$((count + 1))
    echo "PASS $filename [$method]: 410 + JSON + no mutation"
  done
done

echo "UC-001 retired endpoints: $count/$count successful method tests (PHP CLI only)"
