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

## Connexió a Secretaria — 28/10/2026

El commit [441a2d6e39bb](https://github.com/orgmeriemprismacat-del/verifactu/commit/441a2d6e39bb8afb4d7be8289116ecb46d30f4b1) afegeix a `intranet/uc090-repartiment-pagadors.php` el botó de consulta individual de titular `payer-preview`. El POST exigeix els camps exactes, els identificadors de cas i pagament, el pagador verificat en format opac, sessió de Secretaria i CSRF. La ruta existent `SifInternalLateDiscountFamilyClient` continua signant la petició HMAC contra SIF-DEV.

La resposta de SIF ha de tornar `FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED`, el mateix identificador de pagador, import candidat positiu i lots no buits, i totes les banderes de legitimació vigent, consentiment i efecte econòmic a **false**. La UI mostra els UUID de moviments exactes i la seva línia, sense dades bancàries ni personals. El `status` anterior i la captura amb fingerprint continuen intactes. Aquest camí no crea un mandat, no demana la tria REFUND/CREDIT_BALANCE i no crida un executor de diners.

**Validació:** revisió del codi i SHA GitHub de la pantalla publicada; **no s'ha executat prova HTTP/PHP end-to-end o de sessió** del nou botó. Manté flags DEV OFF, QA ajornada a #1403. El desenvolupament global continua pendent de consentiment i liquidació N:M.
