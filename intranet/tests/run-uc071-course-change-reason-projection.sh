#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
php -l sif/src/Service/CourseChangeCommandService.php
php -l sif/src/Service/CourseChangeEconomicExecutionService.php
php -l intranet/CourseChangeReasonProjector.php
php -l intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php
php -l intranet/tests/test-uc071-course-change-reason-projector.php
php -l intranet/tests/check-uc071-course-change-projection-integration.php
php intranet/tests/test-uc071-course-change-reason-projector.php
php intranet/tests/check-uc071-course-change-projection-integration.php
python3 scripts/check-greenfield-web-intra-sql.py
php intranet/tests/check-intra-greenfield-contract-2026-10-11.php
echo 'NOTE: static/CLI tests only; MySQL, HTTP, SIF, staging deployment and concurrency not verified.'
