# UC-015 — Revalidació selectiva i guard monetari del rebut PACK legacy (18/10/2026)

**Abast:** únicament UC-015 (alta PACK, WEB→PAY→SIF, Redsys, cobrament, notificació i retorn) i dependències immediates. **NO-GO** d'activació i desplegament. No s'ha fet merge, FTP, canvi de flag, migració de BD ni pagament.

## Tall immutable i procedència

- Primer tall main: `f6bb6fc926494f4ce4bb77bff9c37a749f186116`. Revalidat en començar el canvi sobre **main `69f3696fcd0de263e0c15e0880e0a80e51eb2ca5`** (integració independent UC-063). `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`.
- `sif/src/Service/RedsysPackInvoiceService.php` base blob `4211b8e48a7d0b3d585113cfb91c520735a85f40`, ara adaptat a la branca `fix/uc015-pack-legacy-exact-receipt-20261018`.
- `sif/tests/Unit/PackMoneyExactnessTest.php` base blob `f2efd6197781a95f6e7023da47f908982a131612`, adaptat; carregat ja pel runner `sif/tests/run-pay-domain-tests.php`.
- Fronteres no fusionades: [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) `c3110fd765cde45e94e69dc89c88db987eaab5d7`; [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) `03cc8fd7257666027b12d172a032913e94e01cc8`; [#1138](https://github.com/orgmeriemprismacat-del/verifactu/pull/1138) `e2f9988548626e550493fbd4582db6b985602378`; [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) `622a653e53f15e000f0f438577165c8aa4d9c9ab`. **Fotografia del moment de consulta; heads mòbils.** Cap canvi d'aquest lot s'assumeix a main.

## Regla i recorregut comprovats

Regles aplicables: `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01`, `DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`, `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` i governs del registre i `AGENTS.md`. **SUPERADA PER `DEC-INT-PACK-GRUP-2026-10-12-01`** la regla històrica de factura única obligatòria (#240). Un rebut legítim = un CHARGE; N assignacions; factures segons cobertura real; destí fiscal ≠ pagador declarat ≠ titularitat bancària.

1. **Alta WEB:** `web/ajax/enviarInscripcioPack.php` reserva `IDPAG`, integra control UC-107 i escriu les inscripcions PACK amb `PACK_ORDINAL`, base/descompte/preu i identitat RID/RH1. El càlcul exacte i la separació de missatges abans de l'INSERT i després de COMMIT estan pendents a **#1138**. Recuperar errors SMTP interns exigits abans de l'alta no equival a fallada de notificacions postcommit.
2. **Enllaç i navegació:** `web/PagamentGrupAutomatic.php`, `web/ajax/mostrar_pagina_pagament_grup_automatic.php`, token `gp2`/V1 autoritzat, `PayBrowserAccess` i pàgina PAY. Evitar reutilitzar `codi-drive/` sense selecció: no hi ha autenticació o política SIF equivalent en els origens.
3. **Checkout:** `PackPaymentGate::assertCanPrepare` consulta les files WEB i reconstrueix import/ordinals; `PackCheckoutToken`, `PackBillingScope`, `pagina_confirmar_facturacio_pack.php` i `PackBillingConfirmation` comproven sessió, token, origen, CSRF, nonce i hash d'abast; `pagina_efectuar_pagament_grup_automatic.php` crea intenció SIF amb client signat, valida la resposta PENDING i forma Redsys només després. Els guards de retorn, sessions, `IDPAG` enter i RID/RH1 de #1006/#1099 **no estan integrats**.
4. **Redsys SIF:** callback signat → notificació VALIDATED → cua/worker UC-003/063 → estat d'intenció/locks → `RedsysPackInvoiceService`. El camí compartit opt-in passa per `SharedReceiptWorkerBridge` i `InvoiceService::settleSharedConfirmedReceipt` en una transacció amb factura segons cobertura, CHARGE, assignacions i outbox; `SharedSingleRecipientWorkerBoundary` rebutja mapes fiscals múltiples. La via legacy full-payment queda subjecta a `RedsysInvoicePayloadBuilder`, comprovació factura/rebut, atribució i projecció controlades: **no s'ha reactivat ni ampliat aquesta via**.
5. **Postcommit:** outbox `PackPaymentNotificationService` → `NotificationMailComposer`/worker de correu amb relectura SIF; projecció legacy `SharedReceiptLegacyProjectionService` des del ledger SIF amb reintent. Retorn web opac, SIF read-only, error públic sense dades sensibles i polling en **#1006/#1099**. Resultat browser OK o callback repetit no creen un altre CHARGE.

Errors i recuperació: token/identitat/CSRF/scope obsolet = denegació sense nova intenció; preflight fiscal discordant/REVIEW = 409 i conciliació; callback sense signatura = denegació o custòdia revisable; worker retry = relectura i idempotència DS_ORDER; falla de projecció/correu postcommit = retry sense facturar de nou; error de validació fiscal abans COMMIT = rollback. No considerar SMTP/PDF/AEAT E2E provats.

## Inventari de fitxers (comparació selectiva)

| Fitxer o lot | Estat real i tractament |
|---|---|
| `web/ajax/enviarInscripcioPack.php` | **Pendent de promoció** del delta #1138; manté les millores de reserva, RID/RH1 i recuperació. Main blob `2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5`; codi-drive `2984d114e02b2686e1756856a281706117e364d8`; original `817cf52d1cbc6bd6f85bf95ad1e9bbc551bb0ec1`. |
| `web/PagamentGrupAutomatic.php` | **Consolidat parcialment**, deltes de navegació PAY/retorn sota #1099. Main `b872b28974cddc3c6609f8f414ebb28f756a04b1`; codi-drive WEB `36f0ad92ccf587dec0a110ab2d97939cc81dc803`, PAY `56634ee44468643eda443dd02c388b2af306cf24`; original `172d1d17260c03b54bf2672a00388373ad4d46d0`. |
| `web/ajax/mostrar_pagina_pagament_grup_automatic.php` | **Ja consolidat**: consumidor autenticat gp2, HTTP 400 en token rebutjat; main `971c6642742a18552ff6e8cf5c7921ab4288bb1f`, codi-drive i original `a74d0daa9b08f1f405a4a63e477b0df057116e8f`. L'antiguitat del fitxer original no justifica restaurar-lo. |
| `web/pagina_efectuar_pagament_grup_automatic.php`, `web/inc/PackPaymentGate.php`, sessions i `web/respostaPagamentPack.php` | **Pendent de promoció del delta #1006/#1099**; el retorn PACK no existeix a main. Main primer `ca980c040e5e756fd8410367c0a7add3a1d08038`, gate `22abf17d149eab8152bfb67a3e8b55691ae915fd`. No canviar-los des d'aquesta PR. |
| `sif/src/Service/RedsysPackInvoiceService.php` | **Adaptat en aquesta branca**: comparar cèntims exactes al fallback legacy existent i llegir import DECIMAL, sense float ni arredoniment. L'executor atòmic actual no canvia. |
| `sif/tests/Unit/PackMoneyExactnessTest.php` | **Adaptat en aquesta branca**, regressions de valors exactes i malformats en el servei real per reflexió sense BD. Runner canònic ja la carrega. |
| `sif/src/Service/PackPaymentNotificationService.php`, `SharedReceiptWorkerBridge.php` | **Ja consolidats parcialment** amb outbox/cobertura single-recipient sota flags; no confondre la classe amb E2E ni multireceptor operatiu. |
| `sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php` i planificadors | **Preflight/planificador, NO executor N F1**. #856 conserva el front del receptor fiscal; validació fiscal i executor pendents. |
| `sif/config/pay-domain-deployment.json` i generador overlay | **Pendent de reconciliació per #1099**: falta incorporació explícita d'helpers creats a #1138 i comprovació física de runtime amb `--require-complete`. Aquesta PR no modifica manifest aliè. |
| `documentacio/04-casos-us/UC-015/README.md` i dossiers històrics | **Històric preservat**; README de main encara descriu talls 09-10/10 i #271 com a oberta. Revalidació consolidada correspon al propietari #1099, no una promoció literal del document antic. |

## Defectes traspassats a fronts propietaris

- **#1099, `web/inc/PackPaymentGate.php`:** la recomputació del descompte des de `PACK_DISCOUNT_PCT` (2 decimals) rebutja import legítim `1999.98` amb descompte `0.02` sobre la segona base `1000.00` i percentatge exposat `0.00`. Productor exacte i vector a #1138; regressió del consumidor amb `PackPaymentGate::authorizeRows`, en el front propietari. No tocar aquest fitxer aquí.
- **#1099, `sif/config/pay-domain-deployment.json`:** helpers `web/inc/PackEnrollmentMoneyAllocator.php` i `web/inc/PackEnrollmentPostCommitMailer.php` de #1138 han d'aparèixer al paquet executat o la dependència fa fatal; verificar inventari de runtime + overlay. Incloure també `PackEnrollmentRequestFingerprint.php` quan sigui una dependència en temps d'execució.
- **#1006/#1099:** estat PAY de retorn vinculat a DS_ORDER/intent, vistes coherents, no assumir cobrament per URLOK; mantenir fiscal exactament un CHARGE.
- **#856:** consentiment de cadascun dels destinataris, staging fiscal immutable i emissor transaccional N F1 + 1 CHARGE amb cadena fiscal/registre/assignacions/outbox. No eliminar `SharedSingleRecipientWorkerBoundary`.

## Guard monetari nou i prova exigible

Abans, `RedsysPackInvoiceService::assertPaymentMatchesInvoice` feia `number_format((float) total, 2)` als dos costats i podia convertir `12.301` en una igualtat amb `12.30`. `amount()` també arrodonia `IMPORT` del callback. En aquesta PR tots dos consumeixen només `DECIMAL` estricte positiu fins a dos decimals i comparen **enters cèntims**. `12.3` i `12.30` són equivalents; `12.30` i `12.31` són 409; valor amb 3 decimals, exponent, float, zero, negatiu o fora de rang és 422.

Test: `php sif/tests/run-pay-domain-tests.php` (inclou `Unit/PackMoneyExactnessTest::testLegacyPackInvoiceAndRedsysReceiptCompareExactCents`). També `php -l` sobre el servei i test. Els runners NO requereixen BD, SMTP, Redsys ni secrets, però cal executar-los en un checkout complet. **No convertir cap execució parcial/històrica en PASS del HEAD.**

## Estat GO/NO-GO i proves d'entorn ajornades

- **Implementat**: únicament el guard monetari i la regressió d'aquest lot, en branca; res fusionat.
- **Revisió estàtica**: codi, decisions, hashes i propietats de fitxers contrastats. **Proves natives**: registrar separadament els resultats efectivament executats; no s'afirma CI, MySQL ni E2E.
- **NO EXECUTAT / ajornat**: PHP suite global i tests d'altres PR, MySQL8 dues connexions, efecte sobre snapshots reals, ingress/callback Redsys TEST, idempotència worker, HTTP/navegador, SMTP/outbox, PDF/QR/AEAT, conciliació de migració/dades WEB i SIF, paquet PAY complet i entorns DEV/PRE/PROD.
- **Configuració**: secrets HMAC/certificat i domini PAY per entorn només en privat, `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED`, `SIF_SHARED_RECEIPT_ATOMIC_ENABLED` i `SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED` OFF fins autorització. Cap dada fiscal real processada.
- **Estat UC-015: NO TANCADA / NO-GO** per #1006/#1099/#1138/#856, defecte de percentatge i validació fiscal/entorns. Aquest lot de guard monetari no n'implica completitud.

## Evidència PHP real d'aquesta sessió (18/10/2026)

- **PASS PHP CLI 8.4.24, aïllat: 30/30 comprovacions.** Comanda `php /tmp/uc015_pack_exact_guard_smoke.php` sobre un arnés local petit que reprodueix els tres mètodes extrets del blob de branca `bf9d8326e30408025315d5a06086dbe15789303c` (`assertPaymentMatchesInvoice`, `exactPositiveCents`, `amount`) amb `SifException` mínima; 4 imports iguals amb format diferent, 1 normalització, mismatch 409, 8 valors de text invàlids i 4 tipus no admesos a cadascun dels dos punts d'entrada. Sortida: `UC015 isolated exact money method smoke: 30/30 PASS`.
- **PASS `php -l` de l'arnés aïllat**, sortida `No syntax errors detected`.
- **NO EXECUTAT**: `php -l` dels dos fitxers GitHub complets ni la classe `PackMoneyExactnessTest` dins el runner canònic. L'arnés **no equival** a executar el fitxer complet del repositori, ni proveeix les classes/dependències SIF senceres.
- GitHub és font de veritat: `RedsysPackInvoiceService.php` blob `bf9d8326e30408025315d5a06086dbe15789303c`, `PackMoneyExactnessTest.php` blob `1a63692a7a91f73ff4548f1d21c0974ac95bdabb`. Test runtime real pendent de checkout / CI funcional.

## Coordinació després de publicar la branca

- [PR #1154](https://github.com/orgmeriemprismacat-del/verifactu/pull/1154) publicada en **DRAFT**, sense merge.
- Incidència de percentatge i dependències de manifest comunicades directament a [#1099, comentari 6243663326](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6243663326). Heads actius seguien avançant: #1099 `8ccad9019d7a6bd737805b1266612963522b6e87` i #1138 `a0aca003e93d213328f66f665f292a5e3d8d5ada` en la darrera comprovació; el dossier conserva explícitament el tall inicial en lloc de barrejar versions.
