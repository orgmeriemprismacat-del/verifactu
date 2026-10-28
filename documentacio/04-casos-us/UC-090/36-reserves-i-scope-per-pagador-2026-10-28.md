# UC-090 · Reserves de cobrament i previsualització individual — 28/10/2026

**PR #1295 DRAFT, implementació de subrecorreguts, desenvolupament global pendent.**

## Canvis publicats

1. `LateDiscountFamilyPayerAllocationJournal::capture` registra el pla immutable i les reserves originals de cada pagador a `uc090_family_payer_lot_reservation` abans de l'auditoria i dins la mateixa transacció. PK global de `UUID_MOVEMENT` impedeix reclamar un lot en dos expedients. `status` i replay tornen a comprovar exactament el parent, tots els lots, quantitats i hashes. Sense backfill silenciós.
2. `LateDiscountFamilyPayerAllocationApplication` incorpora `payer-preview` a la ruta HMAC de Secretaria. Es manté l'ACL del cas i la transacció SIF. `LateDiscountFamilyPayerSlicePolicy` recompila fingerprint pare, totals per pagador i subconjunt de moviments; només retorna l'import d'aquell titular.
3. La previsualització no és una tria real: `receipt_owner_verified_at_capture=true`, `current_bank_owner_reverified=false`, `payer_identity_authenticated=false`, `owner_legal_review_confirmed=false`, `payer_consent_verified=false`, `settlement_ready=false`, `financial_effect_authorized=false`.

SQL additiu **preparat, no executat**: `sif/database/migrations/2026_10_28_000109_uc090_family_payer_lot_reservation.sql`. Fonts: `sif/src/Service/LateDiscountFamilyPayerLotReservationJournal.php`, `LateDiscountFamilyPayerSlicePolicy.php` i els consumers existents `LateDiscountFamilyPayerAllocationJournal.php` i `LateDiscountFamilyPayerAllocationApplication.php`.

## Proves i límits

PHP 8.4.24 CLI, FakePDO: **52 PASS / 0 FAIL** (13 original-price fence, 13 reserves, 26 per-payer slice), lints PASS, blobs de fonts/tests exactes GitHub. [Evidència](../../05-proves-i-evidencies/UC-090/2026-10-28-reserves-i-slices-php.md). No MySQL 8, concurrència física, HTTP ni hosting.

**Encara no tanca UC090:** falta el canal autenticat de consentiment i mandat de cada pagador N:M i l'executor monetari UC028/029 que consumeixi lots exactes. `CreditCreationSourceResolver` exigeix F1 de matrícula única i la procedència genèrica es reparteix FIFO: no forçar-la amb un cas familiar compartit. Recuperació SMTP per evidència privada ja existeix a `LateDiscountNotificationReconciliationService` i ha de validar-se en entorn. La font externa bancària real resta separada. Cap merge a main, flags, DDL executat, SMTP ni diners.
