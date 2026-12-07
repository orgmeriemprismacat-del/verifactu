# UC-014 — matriu d'auditoria documental, codi i proves (17/10/2026)

> **ADDENDA DE QA · UC-1764 (14/11/2026):** els casos següents no formen part del tall de proves del 17/10. La **matriu nova** cobreix DDL i `SMTP_DESTINATION_EMAIL`, absència de PII pre-OTP, rutes 403, 6 dígits/10 min/5 errors, 60 s/4 hora, Secretaria SET/REVOKE, centre amb dades fiscals pròpies, sessió/cookies 431, fraccions, `DS_ORDER`, outbox i resguard sense regressions. **Tots els controls d'entorn resten pendents d'evidència; no declarar-los PASS.** [Matriu UC-1764](../UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md) · [runbook DEV](../../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).


**Repositori:** `orgmeriemprismacat-del/verifactu`. **Tall verificat de lectura:** `main@c2082d981f7520846b4a1c17286139a3be7a3457`; arbre de commit `ca591143fb66d48ca957dbbed1aaad6c50796d75`. **Tipus d'evidència:** existència del fitxer + lectura selectiva de contingut + estats de PR. No s'ha fet clon complet ni execució de proves o validació de versions desplegades. Les traces històriques sota `documentacio-pendent-validacio/` són antecedents.

> **Revalidació incremental 18/10/2026 · `main@72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`:** comprovats de nou els blobs d'entrada WEB, plantilla fraccionada, client PAY, intenció SIF, callback worker, lector d'estat i productor outbox. La plantilla #959, el client HMAC i el lector d'estat no han canviat respecte al tall 17/10. Canvis integrats recents: `web/pagina_confirmar_facturacio_automatic.php` valida el challenge CSRF tipat i camps opcionals d'identificació fiscal sense reflectir arrays malformats; `RedsysCoursePaymentIntentService` exigeix ID canònic i rebutja overflow; `RedsysCallbackWorker` separa l'èxit terminal persistent d'errors de `RELEASE_LOCK`, impedint tornar a classificar com a retry una liquidació PROCESSED. **No canvien els rols ni el recorregut dels UML vigents**, però reforcen els guards d'error. Aquesta revalidació segueix sent **estàtica**: proves runtime/CI/hosting no acreditades; els dos jobs de la PR #1123 del 17/10 apareixen com a `failure`, amb `steps=[]` i logs no disponibles, així que no s'atribueixen a cap test concret ni es declaren PASS.

## 1. Checklist de documents necessaris

| Peça | On s'ha consolidat | Dictamen al tall |
| --- | --- | --- |
| Fitxa funcional: objectiu, límits, actors, pre/postcondicions, alternatives, camps, estats, dades i seguretat | [01-fitxa-funcional vigent](01-fitxa-funcional-vigent-2026-10-17.md) | **COBERTA documentalment**; fitxa antiga `documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md` és històrica |
| Casos d'ús UML i actors, incloses dependències UC-002/003/004/023/058/063 | [18-uml vigent §U1](18-uml-vigent-2026-10-17.md) | **COBERTA a nivell de model** |
| UML de classes amb WEB/PAY, intenció, callback, worker, settlement i outbox | [18-uml §U2](18-uml-vigent-2026-10-17.md) | **COBERTA a nivell de dependències**; no es presenta com a inventari complet de totes les classes PHP |
| UML de seqüència nominal i d'errors/retry/replay | [18-uml §U3-U4](18-uml-vigent-2026-10-17.md) | **COBERTA documentalment** |
| UML activitats de pantalles i consumidors, inclosos fraccionament, POST, callback, retorn, worker i notificació | [18-uml §U5-U6](18-uml-vigent-2026-10-17.md) i [20-activitats per pàgina](20-activitats-per-pagina-2026-10-17.md) | **COBERTA**: visió transversal i 8 superfícies desglossades |
| UML d'estats i distinció de cua/notificació/retorn | [18-uml §U7](18-uml-vigent-2026-10-17.md) | **COBERTA a nivell d'estat observat** |
| ORIGINAL/MAIN/FINAL separats | [18-uml §U8](18-uml-vigent-2026-10-17.md), [fitxa §1](01-fitxa-funcional-vigent-2026-10-17.md) | **COBERTA**; producció desplegada no auditada |
| Decisions i criteris fiscals de fraccions/descomptes | [DEC-FRAC](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [registre](../../../00-control/01-governanca/registre-decisions.md) | **REFERENCIADES**, no validades fiscalment aquí |
| Matriu pàgina → servei → taula → cas de prova | §2 i §3 d'aquest document | **COBERTA documentalment** amb proves *disponibles*, no executades |
| Pla de proves i gates de publicació | §3-4 i [runbook UC-014](../../05-proves-i-evidencies/UC-014/RUNBOOK-GO-PUJADA-DEV-2026-10-14.md) | **PLANIFICAT**, evidències i GO pendents |
| Històric/reconciliació de PR i SHA | §5 i [dossiers datats](README.md) | **COBERT** sense reclassificar fitxers originals |
| Render i validació sintàctica visual de PlantUML | Mateix [18-uml](18-uml-vigent-2026-10-17.md) | **PENDENT**, cap render executat en aquest tall |

## 2. Traçabilitat operativa per acció

| Acció | Entrades / serveis MAIN | Persistència i efecte (autoritat) | Proves versionades rellevants |
| --- | --- | --- | --- |
| P-CUR-01/02 | `web/PagamentCursAutomatic.php`; `web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`; JS formulari | `inscripcions`, preu/abonat i saldo vigent WEB; render `[INPUT_FRACC]` i cèntims #959 | `web/tests/uc014_billing_checkout_wiring_test.cjs`, `web/tests/uc014_course_checkout_token_test.php` |
| P-CUR-03a | `web/pagina_confirmar_facturacio_automatic.php`; `web/CourseCheckoutPostGuard.php`; `web/inc/CourseBillingConfirmation.php` | Confirmació servidor de receptor fiscal/pagador i sessió/CSRF privada | `web/tests/uc014_billing_confirmation_test.php`, `web/tests/uc014_course_checkout_post_guard_test.php` |
| P-CUR-03b | `web/pagina_efectuar_pagament_automatic.php`; `web/SifRedsysCourseIntentClient.php`; `sif/public/api/redsys/course-intent.php`; `RedsysCoursePaymentIntentService` | `redsys_payment_intent`, operació i snapshot SIF, `DS_ORDER`; no CHARGE per crear intent | `web/tests/uc014_course_intent_client_contract_test.php`, `sif/tests/Integration/RedsysCoursePaymentIntentServiceTest.php` |
| P-CUR-04 | `sif/public/api/redsys/callback.php`; `RedsysCallbackService` | `redsys_notifications`, evidència signada, `redsys_callback_queue`; no factura HTTP | `sif/tests/Integration/RedsysCallbackTest.php`, `sif/tests/Unit/RedsysCallbackIntentIdentityUnitTest.php` |
| P-CUR-06 | `sif/scripts/process-redsys-callback-queue.php`; `RedsysCallbackWorker`; `RedsysCourseSettlementHandler`; `RedsysCourseInvoiceService` | `factura`, `payment_transaction`, `payment_allocation`, `course_payment_fiscal_link`, `enrollment_fund_movement` | `sif/tests/Integration/RedsysCourseSettlementHandlerTest.php`, `sif/tests/Integration/RedsysCallbackWorkerTest.php`, `sif/tests/Integration/RedsysCourseEndToEndSimulatedTest.php`, `sif/tests/run-uc014-prior-invoice-no-db.php` |
| P-CUR-07 | `CourseLegacyPaymentSyncService`, `CoursePaymentNotificationService`, outbox i worker de notificació | Projectar `inscripcions.PAGAMENT`, relacions WEB–SIF i `notification_outbox`, postcommit recuperable | `sif/tests/Unit/CourseLegacyPaymentSyncServiceTest.php`, `sif/tests/Unit/CoursePaymentNotificationContractTest.php` |
| P-CUR-05 | `web/ajax/consultar_estat_pagament_curs.php`, `web/inc/PayCourseStatusClient.php`, `sif/public/api/redsys/course-status.php`, `RedsysCoursePaymentStatusService` | Lectura read-only per `IDPAG` i `DS_ORDER`; no altera ni factura ni cobrament | `sif/tests/Integration/RedsysCoursePaymentStatusServiceTest.php`, `web/tests/pay_course_return_test.php`, `web/tests/pay_course_return_frontend_test.cjs` |

Aquest és un mapa de la **dependència representativa**, no una certificació de tots els includes o crides transitives. La notificació és UC-058 transversal; el model fiscal i els mecanismes AEAT són propietat del nucli SIF. **No duplicar** els components en el dossier CURS.

## 3. Escenaris mínims de verificació diferida

| Escenari | Resultat esperat | Tipus de prova requerida ara | Estat en aquesta auditoria |
| --- | --- | --- | --- |
| Import total sense pagament previ | 1 ordre, 1 rebut confirmat i factura nova si correspon | WEB/PAY + Redsys sandbox + SQL | NO EXECUTAT |
| Fracció amb pagament previ, límit visual al pendent | Camp editable visible; rebuig d'imports excessius al servidor | UI/JS/PHP + SQL | NO EXECUTAT; #959 INTEGRADA |
| Dues ordres successives sobre la mateixa inscripció | Dos rebuts diferents, cap duplicació i saldo correcte | MySQL + callback/replay | NO EXECUTAT |
| Factura prèvia ja vàlida | CHARGE assignat a factura existent; cap reemissió de la part coberta | MySQL fiscal i consulta PDF/QR | NO EXECUTAT |
| Rebut mixt cobert i descobert | Assignació múltiple i factura només del descobert | MySQL/ledger + prova fiscal | NO EXECUTAT |
| Callback duplicat / dos workers / claim caducada | Idempotència, fencing i cap segona factura o CHARGE | MySQL/concurrència | NO EXECUTAT |
| Denegació, firma errònia, ordre incoherent o callback tardà | Rebuig o REVIEW, cap liquidació indeguda | Redsys sandbox + custòdia + SQL | NO EXECUTAT |
| Error després del commit SIF, abans de WEB/outbox | Reintentar projecció i avís sense cobrar/facturar de nou | fallada injectada + conciliació | NO EXECUTAT |
| Retorn URL OK abans de worker i consulta terminal | PENDING/PROCESSING primer; CONFIRMED només amb evidència SIF | navegació/HTTP + worker | NO EXECUTAT |
| SMTP no configurat o avís terminal | No repetir CHARGE ni executar SMTP per consulta terminal | worker QA privat | NO EXECUTAT |
| Entorn DEV/PRE, migracions, secrets, flags, cron, QR/AEAT | Homologació específica amb evidències i autorització | preflight + acta GO/NO-GO | NO EXECUTAT |

**Precaució:** `sif/tests/run-uc014-tests.php` prepara BD amb `TestDatabase::fresh()`; no executar-lo sobre `sif_dev`, PRE o PROD. GitHub Actions no es pren com a font fiable de proves superades sense run/steps/artefactes verificables del SHA concret. Els tests pures o offline citats per dossiers antics no equivalen a aquesta validació E2E.

## 4. Gates d'activació separats del desenvolupament

**Documentat:** aquesta fitxa i les vistes UML; **implementat a MAIN:** camí ordinari confirmat per lectura selectiva, fusions #947/#951/#952/#959 verificades. **Proves executades ara:** cap. **Verificat a l'entorn:** no. **Desplegat:** no acreditat. **Decisió operativa:** NO-GO fins a acceptació.

A revisar a la fase autoritzada: DDL/migració additiva WEB–SIF `fact_rels`/outbox, desplegament de dependències del manifest, hosts WEB-DEV→PAY-DEV, HMAC, TLS, credencials Redsys sandbox, flags de cutover/drenatge, worker CLI i cron, ús d'una BD de proves descartable, conciliació factura/rebut/saldo, SMTP QA i destinataris, custòdia fiscal PDF/QR i cadena/AEAT quan pertoqui. **No aplicar migracions, FTP ni flags com a conseqüència d'aquesta revisió documental.**

## 5. Estat de PR i incompatibilitats històriques

| PR | Estat observat 17/10/2026 | Què aporta o què no s'ha de confondre |
| --- | --- | --- |
| [#947](https://github.com/orgmeriemprismacat-del/verifactu/pull/947) | MERGED, `94c00768ee1e04074305431adf3d19035f5b4e6d` | cURL fallada fail-closed |
| [#951](https://github.com/orgmeriemprismacat-del/verifactu/pull/951) | MERGED, `7953aaea0cf8ab52aa799a7030ce5b412f9967b9` | consulta terminal de notificació sense SMTP |
| [#952](https://github.com/orgmeriemprismacat-del/verifactu/pull/952) | MERGED, `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1` | IDPAG, DS_ORDER, UUID i cèntims d'outbox |
| [#959](https://github.com/orgmeriemprismacat-del/verifactu/pull/959) | MERGED, `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` | camp fraccionat i saldo pendent a la UI |
| [#835](https://github.com/orgmeriemprismacat-del/verifactu/pull/835), [#838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838), [#875](https://github.com/orgmeriemprismacat-del/verifactu/pull/875), [#909](https://github.com/orgmeriemprismacat-del/verifactu/pull/909) | MERGED segons dossier postmerge; serveis visibles a MAIN | no tornar-los a classificar «només en branca» |
| [#622](https://github.com/orgmeriemprismacat-del/verifactu/pull/622), [#628](https://github.com/orgmeriemprismacat-del/verifactu/pull/628), [#631](https://github.com/orgmeriemprismacat-del/verifactu/pull/631) | CLOSED, NO MERGED; substituïdes per #655 | antecedents, **no** nova font de codi operatiu |
| [#874](https://github.com/orgmeriemprismacat-del/verifactu/pull/874), [#885](https://github.com/orgmeriemprismacat-del/verifactu/pull/885) | OPEN, NO MERGED | són candidates antigues, no reaplicar en bloc sobre el client i el retorn ja presents a MAIN |

**Advertiments de vigència:** la [traçabilitat del 09/10](03-tracabilitat-proves-i-decisions.md) és històrica; igualment, alguns dossiers monogràfics escrits quan les PR encara eren drafts descriuen l'estat de llavors. Aquest document de 17/10 substitueix **només el dictamen d'integració i la matriu de proves**; no altera decisions aprovades, proves preexistents ni les fonts originals.
