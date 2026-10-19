#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for name in \
  guardarDadesPagament_ConsultaInformacio.php \
  guardarEnviarDadesPagament_ConsultaInformacio.php; do
  file="$root/ajax/alumnes/$name"
  php -l "$file" >/dev/null
  for method in GET POST; do
    php -r '
      $_SERVER["REQUEST_METHOD"] = $argv[2];
      $_GET = ["idInsc" => "fake", "pagament" => "1"];
      $_POST = ["idInsc" => "fake", "pagament" => "1"];
      ob_start();
      require $argv[1];
      $output = ob_get_clean();
      $response = json_decode($output, true);
      if (http_response_code() !== 410
          || !is_array($response)
          || ($response["ok"] ?? null) !== false
          || ($response["mutation_performed"] ?? null) !== false
          || ($response["route"] ?? null) !== "/alumnes/pagaments/") {
          fwrite(STDERR, "FAIL: bad HTTP/JSON response\n");
          exit(1);
      }
    ' "$file" "$method"
    echo "PASS $name [$method]: 410 + JSON + no-mutation"
  done
done

php -l "$root/tests/uc002-modal-cutover-audit.php" >/dev/null
php -l "$root/tests/test-uc002-modal-cutover-audit.php" >/dev/null
php "$root/tests/test-uc002-modal-cutover-audit.php"

php -l "$root/tests/uc002-claim-handoff-audit.php" >/dev/null
php -l "$root/tests/test-uc002-claim-handoff-audit.php" >/dev/null
php "$root/tests/test-uc002-claim-handoff-audit.php"

# Cross-check that the prepared UC-002 workspace and its mutation entrypoint
# remain fail-closed BEFORE any session, dependency or SQL is reached.
# This is a static NO-GO assertion, not HTTP/E2E or cutover authorization.
php -l "$root/tests/uc002-workspace-disabled-boundaries.php" >/dev/null
php "$root/tests/uc002-workspace-disabled-boundaries.php" "$(cd "$root/.." && pwd)"
