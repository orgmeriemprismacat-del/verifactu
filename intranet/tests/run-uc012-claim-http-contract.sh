#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"
node --check intranet/js/uc012-claim-http-contract.js
node --check intranet/tests/test-uc012-claim-http-contract.js
node --test intranet/tests/test-uc012-claim-http-contract.js
