#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
php -n intranet/tests/uc111-secretary-disabled-http-test.php
php -n intranet/tests/uc111-novice-client-host-contract.php
php -n sif/tests/run-uc111-secretary-mail-template-pure.php
php -n sif/tests/run-uc111-secretary-mail-worker-disabled.php
php -n intranet/tests/uc111-secretary-runtime-gate-pure.php
php -n intranet/tests/uc111-secretary-cutover-gated-http-test.php
php -n intranet/tests/uc111-secretary-offline-orchestration-test.php
php -n intranet/tests/uc111-secretary-cutover-guard-test.php
php -n intranet/tests/uc111-intra-request-id-pure.php
php -n intranet/tests/uc111-legacy-decision-writer-runtime-test.php
php -n intranet/tests/uc111-legacy-validation-lookup-runtime-test.php
php -n sif/tests/run-uc111-manage-input-pure.php
# Requires PDO types but deliberately opens no database or network.
php sif/tests/run-uc111-journal-request-id-pure.php
php -l sif/scripts/process-uc111-secretary-outbox.php
php -l sif/src/Service/NoviceSecretaryNotificationTemplate.php
php -l intranet/NoviceSecretaryCutoverGuard.php
php -l intranet/LegacyNoviceDecisionWriter.php
php -l intranet/LegacyNoviceValidationLookup.php
php -l intranet/SifInternalNovicePromotionClient.php
php -l intranet/app/ajax/alumnes/sendMsgValidatProfessorNovell.php
php -l sif/public/api/novice-promotion/manage.php
php -l sif/config/sif.php
echo "UC111 pure secretary boundaries complete. MySQL/HTTP/SMTP were NOT exercised."
