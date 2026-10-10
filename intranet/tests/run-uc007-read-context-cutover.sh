#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/tests/Uc007ReadContextCutoverGate.php"
php -l "$root/intranet/tests/test-uc007-read-context-cutover-gate.php"
php "$root/intranet/tests/test-uc007-read-context-cutover-gate.php"
php -r '
require $argv[1];
$result = Uc007ReadContextCutoverGate::inspect($argv[2]);
echo "UC-007 repository read cutover: " . json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL;
if ($result["state"] === "BLOCKED_INCOMPLETE") exit(1);
if ($result["state"] === "MANUAL_E2E_REQUIRED") exit(2);
' "$root/intranet/tests/Uc007ReadContextCutoverGate.php" "$root/intranet"
