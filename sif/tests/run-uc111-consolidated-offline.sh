#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
fake_php="${UC111_FAKE_PHP:-php}"
runtime_php="${UC111_RUNTIME_PHP:-php}"
storage_php="${UC111_STORAGE_PHP:-$runtime_php}"
node_binary="${UC111_NODE:-node}"

for file in web/inc/Uc111*.php web/inc/SifNovice*.php web/inc/CourseRegistrationPriceGuard.php \
    web/inc/Uc087StudentDocument.php web/inc/uc087/AeatRecipientCountryCatalog.php \
    web/scripts/*uc111*.php web/ajax/enviarInscripcio.php web/ajax/uc111PortalEvidenceInternal.php \
    web/tests/uc111*.php web/tests/support/Uc111Jasom*.php \
    sif/src/Service/NovicePromotion*.php sif/src/Service/NoviceSecretary*.php \
    sif/src/Service/FilesystemNovice*.php sif/src/Repository/NoviceSecretary*.php \
    sif/src/Repository/NotificationOutboxRepository.php \
    sif/public/api/novice-promotion/*.php sif/scripts/process-novice-grants.php \
    sif/scripts/process-uc111-secretary-outbox.php sif/config/sif.php sif/tests/run-uc111*.php \
    sif/tests/support/Uc111FaultPdo.php \
    sif/tests/run-uc019-secretaria-outbox-no-db.php sif/tests/run-uc019-secretaria-request-boundary-no-db.php \
    sif/tests/run-uc002-manual-notice-offline.php \
    intranet/*Novice*.php intranet/app/ajax/alumnes/sendMsgValidatProfessorNovell.php \
    intranet/tests/*uc111*.php intranet-alumne/titulacio-docent-novell.php \
    intranet-alumne/ajax/cursos/enviarTitulacioNovell.php intranet-alumne/tests/uc111*.php; do
    "$fake_php" -n -l "$file"
done
for file in web/tests/uc111*.php; do "$fake_php" -n "$file"; done
for file in sif/tests/run-uc111*.php; do
    # The old all-integration runner invokes TestDatabase::fresh()/DDL.
    if [[ "$file" == sif/tests/run-uc111-tests.php ]]; then continue; fi
    if [[ "$file" == sif/tests/run-uc111-private-storage-offline.php ]]; then
        "$storage_php" "$file"
    else "$runtime_php" "$file"; fi
done
for file in sif/tests/run-uc019-secretaria-outbox-no-db.php \
    sif/tests/run-uc019-secretaria-request-boundary-no-db.php \
    sif/tests/run-uc002-manual-notice-offline.php; do "$runtime_php" "$file"; done
for file in intranet/tests/uc111-legacy-decision-writer-runtime-test.php \
    intranet/tests/uc111-legacy-decision-writer-structural-test.php \
    intranet/tests/uc111-novice-lookup-source-test.php \
    intranet/tests/uc111-legacy-validation-lookup-runtime-test.php \
    intranet/tests/uc111-decision-request-memo-test.php \
    intranet/tests/uc111-intra-request-id-pure.php \
    intranet/tests/uc111-decision-request-memo-unit-test.php \
    intranet/tests/uc111-secretary-runtime-gate-pure.php \
    intranet/tests/uc111-secretary-cutover-gated-http-test.php \
    intranet/tests/uc111-secretary-offline-orchestration-test.php \
    intranet/tests/uc111-secretary-cutover-guard-test.php \
    intranet/tests/uc111-secretary-disabled-http-test.php \
    intranet/tests/uc111-novice-client-host-contract.php \
    intranet/tests/run-uc111-secretary-handler-disabled.php; do "$fake_php" -n "$file"; done
"$runtime_php" intranet-alumne/tests/uc111_portal_evidence_offline.php
for file in web/tests/course_registration_price_guard_test.php web/tests/uc020d_base_tariff_proof_test.php \
    web/tests/uc020d_pricing_rollback_pure_test.php web/tests/uc020d_unique_promotion_note_pure_test.php \
    web/tests/uc020b_pending_selection_pure.php web/tests/uc020b_sensitive_admission_pure.php \
    web/tests/uc087_student_document_no_db.php; do "$fake_php" -n "$file"; done
"$node_binary" web/tests/course_registration_price_guard_wiring_test.cjs
"$node_binary" web/tests/uc020d_base_tariff_wiring_contract_test.cjs
"$node_binary" web/tests/uc111_portal_evidence_contract.cjs
echo 'UC111 consolidated offline execution complete; no schema, live transport or operational activation.'
