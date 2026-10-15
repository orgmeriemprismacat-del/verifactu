#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."
php -l sif/tests/Contract/uc096-boundary-no-db.php
php sif/tests/Contract/uc096-boundary-no-db.php
