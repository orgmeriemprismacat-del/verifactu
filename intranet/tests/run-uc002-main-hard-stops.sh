#!/usr/bin/env bash
set -euo pipefail

# Own runner: deliberately does not modify or replace #903's tombstone runner.
tests_root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
repo_root="$(cd "$tests_root/../.." && pwd)"
check="$tests_root/uc002-workspace-disabled-boundaries.php"

php -l "$check"
php "$check" --self-test
php "$check" "$repo_root"
