#!/usr/bin/env bash
set -euo pipefail
WEB_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php -l "$WEB_DIR/Uc108Validation.php"
php -l "$WEB_DIR/Uc108SubmissionBoundary.php"
php -l "$WEB_DIR/tests/uc108_validation_test.php"
php -l "$WEB_DIR/tests/uc108_submission_boundary_test.php"
php "$WEB_DIR/tests/uc108_validation_test.php"
php "$WEB_DIR/tests/uc108_submission_boundary_test.php"
