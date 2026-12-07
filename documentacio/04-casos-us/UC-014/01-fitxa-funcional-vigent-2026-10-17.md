# UC-014 — fitxa funcional vigent: comprar i cobrar un CURS ordinari

> **ADDENDA UC-1764 · 14/11/2026 — nou control d'accés candidat, encara NO integrat a main:** el recorregut històric de compra CURS continua vigent amb el flag OTP desactivat. La candidata afegeix a **P-CUR-02** un codi temporal sol·licitat per botó: mantenir curs, calendari, preu, quantitat ja pagada, pendent i fracció editable, però **sense** nom/DNI/correu en el primer HTML ni inputs ocults. Només després del codi es mostren dades fiscals completes a **P-CUR-03a**, i **P-CUR-03b** exigeix grant de sessió verificat abans de Redsys. Secretaria pot gestionar un contacte alternatiu al marge del correu acadèmic; aquest fet no fixa el NIF fiscal. **No és** verificació Moodle o AEAT. La ruta OTP és exclusivament CURS individual, no PACK/GRUP, i no altera idempotència, fraccions, worker ni factura. [Fitxa funcional UC-1764](../UC-1764/README.md) · [API](../../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [UML](21-uml-acces-codi-temporal-2026-11-14.md) · [proves](../UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md). Cap test E2E d'aquest OTP acreditat.


**Revisió documental:** 17/10/2026. **Base de contrast:** `main@c2082d981f7520846b4a1c17286139a3be7a3457`. Aquesta és la vista **DESENVOLUPADA a MAIN** i de la regla **FINAL acordada**; cap de les dues acredita que el mateix SHA estigui desplegat. L'ORIGINAL a `original/` és una referència històrica immutable, no un certificat de la producció.

**Dictamen per capes:** especificació i recorregut ordinari **DOCUMENTATS**; els components revisats són **IMPLEMENTATS a main**, inclosa la correcció de fraccionament [#959](https://github.com/orgmeriemprismacat-del/verifactu/pull/959) (merge `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`). **NO VERIFICAT E2E, NO DESPLEGAT ni GO** per aquesta revisió. Les proves futures no es confonen amb funcionalitat absent.

## 1. Objectiu i límits

Permetre pagar una **inscripció ordinària de CURS existent i autoritzada** per Redsys, amb import total o parcial i múltiples ordres successives; liquidar el rebut bancari confirmat sense duplicats, emprar factures vàlidament preemeses quan existeixin, emetre només cobertura fiscal addicional quan pertoqui, assignar fons a la inscripció, projectar l'import confirmat a WEB i preparar una notificació durable. El retorn visual del navegador no és prova de cobrament.

No inclou l'alta originària UC-001, les regles específiques de descompte UC-020, USOC UC-013/019, GRUP UC-016, PACK UC-015, REGAL UC-017, TALLER UC-014a o JORNADA UC-014b. Es documenten les **fronteres** amb UC-002 (cobrament sobre factura), UC-003 (callback i worker), UC-004 (factura abans de cobrar), UC-023 (fraccions), UC-058 (notificació), UC-063 (intenció), UC-051/052 (incidències/operació) i UC-112 (caducitat/retirada), sense certificar-ne aquí tot l'abast.

## 2. Actors, autoritat i precondicions

- **Comprador / alumne / pagador declarat:** confirma l'operació; el pagador declarat i el destinatari fiscal són rols diferents. No deduir el titular bancari del nom declarat.
- **WEB/PAY:** rellegeix identitat, inscripció, curs, import i dret a pagar des de BD; protegeix POST, token, sessió/CSRF, origen, confirmació fiscal, revocació i entorn. El navegador no és l'autoritat de saldo.
- **SIF:** valida el POST intern amb autenticació HMAC/rol `PAYMENT_CHANNEL`, crea/reutilitza la intenció congelada i és l'autoritat de liquidació, factura, pagament i estat terminal.
- **Redsys:** rep ordre signada, retorna al navegador i notifica via callback signat; només el segon recorregut validat pot iniciar la liquidació.
- **Worker privat:** processa la cua amb claim/fencing i reintents; l'operació de SMTP és posterior i independent.

Precondicions: inscripció única per `IDPAG` del circuit CURS, curs/edició i preu autoritzats, import a pagar positiu i no superior al pendent, dret de pagament vigent, cap bloqueig per operació incompatible, `SIF_REDSYS_COURSE_CUTOVER_ENABLED` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` coherents, gateway/callback/credencials configurats per entorn abans de la intenció. Les dues opcions de tall són gates operatius, **no activacions acreditades**.

## 3. Contracte per pantalla i acció

| ID | Entrada / pantalla o consumidor | Validació i resultat esperat | Error i recuperació |
| --- | --- | --- | --- |
| P-CUR-01 | `web/PagamentCursAutomatic.php::mostrarPaginaConfirmacio()` i `pagina_confirmacio_inscripcio_automatic.php` | Identifica inscripció, curs, pagament ja efectuat, import pendent i via disponible | Inscripció o curs invàlid: no oferir inici de pagament |
| P-CUR-02 | `pagina_pagament_automatic.php`, `PagamentCursAutomatic::mostrar()`, plantilla de targeta i JS | Selecció de total/fracció. `importPagare` editable només si s'ofereix fraccionament; `#import` marca el **saldo pendent**, no el preu total. Correcció #959 integrada | Pendent zero/negatiu o import invàlid: no generar formulari; validació JS només informativa |
| P-CUR-03a | POST privat `pagina_confirmar_facturacio_automatic.php` | `CourseCheckoutPostGuard` + `CourseBillingConfirmation`: token `IDPAG/ID_INSC`, relectura, sessió/CSRF, receptor fiscal i pagador declarat | Token caducat, preu canviat, confirmació revocada, CSRF malformat o camp fiscal invàlid: rebutjar sense ordre |
| P-CUR-03b | POST `pagina_efectuar_pagament_automatic.php` → `web/SifRedsysCourseIntentClient.php` → `sif/public/api/redsys/course-intent.php` | Preflight de host, credencials i tall; confirmació fiscal vigent; HMAC/TLS; idempotència d'intenció, `DS_ORDER` i import SIF exactes | 503/config, cURL o SIF sense resposta fiable: no assumir cobrament; conciliar l'intent abans de tornar a operar |
| P-CUR-04 | `sif/public/api/redsys/callback.php` i `RedsysCallbackService` | Signatura i termes bancaris congelats; notificació, evidència, deduplicació i cua, **sense factura dins de la recepció HTTP** | Signatura/identitat/import discordants, callback tardà o duplicitat: refusar o custodiar per REVIEW segons contracte, sense `CHARGE` nou |
| P-CUR-06 | `sif/scripts/process-redsys-callback-queue.php` → dispatcher/handler CURS | Worker amb claim i fencing; liquidació atòmica fiscal/econòmica; factura prèvia / nova cobertura / rebut mixt; assignació i projeccions idempotents | Error transitori: RETRY; error funcional o resultat incomplet: INCIDENT/REVIEW; no marcar PROCESSED ni emetre de nou |
| P-CUR-05 | Retorn navegador `web/inc/PayCourseReturnContext.php`, `web/ajax/consultar_estat_pagament_curs.php`, client d'estat PAY i `sif/public/api/redsys/course-status.php` | Vincle opac i consulta read-only; **CONFIRMED** només amb evidència terminal SIF, no amb URL OK | PENDING/PROCESSING/REVIEW/REJECTED/CANCELLED o consulta temporalment indisponible: comunicar estat sense inventar cobrament |
| P-CUR-07 | `CourseLegacyPaymentSyncService`, `CoursePaymentNotificationService` i worker notificacions | `inscripcions.PAGAMENT` projectat a WEB; outbox durable identificada per `DS_ORDER`, UUID fiscal i econòmic i import exacte; consulta terminal sense SMTP si ja processada | Error de projecció o SMTP: recuperar sense segon rebut ni factura; estat del correu separat de l'estat econòmic |

La numeració P-CUR-07 és una **descomposició documental** del postcommit, no una nova UC ni un endpoint públic nou. `P-CUR-04` és la recepció del banc; `P-CUR-05` és el retorn consultable del navegador encara que es produeixi abans que acabi el worker.

## 4. Contracte de dades i invariants

| Dada / relació | Regla |
| --- | --- |
| `IDPAG`, `ID_INSC` | Identitats positives canòniques, vinculades a inscripció/snapshot; no convertir valors fraccionaris o notació científica |
| `A_PAGAR`, `PAGAMENT`, `importPagare` | Import del contracte, ja confirmat i rebut **actual** són conceptes diferents; aritmètica en cèntims exactes, límit de la fracció al pendent |
| `DS_ORDER` | Identitat literal de l'ordre; diverses ordres vàlides per inscripció, deduplicació per rebut; mai reutilitzar una liquidació per crear un segon ingrés |
| `redsys_payment_intent`, `redsys_notifications`, `redsys_callback_queue` | Preparació → prova signada → execució asíncrona; no són sinònims de pagament confirmat |
| `factura`, `factura_linia`, `payment_transaction`, `payment_allocation` | Liquidació amb referències UUID i cobertura de factura existent/nova; no crear factura pel deute pendent sense cobrament/obligació fiscal aplicable |
| `course_payment_fiscal_link`, `enrollment_fund_movement`, `inscripcions.PAGAMENT` | Vinculació del rebut a inscripció i projecció WEB sense confondre cobrat, facturat i pendent |
| `fact_rels`, outbox WEB–SIF, `notification_outbox` | Persistència i comunicació eventual; flags i migracions de desplegament independents; notificació fallida no revoca l'operació fiscal |

**Cobertura fiscal:** DEC-FRAC-2026-10-11-01..06: un rebut que cobra saldo d'una factura emesa s'hi imputa; el descobert no cobert es factura quan correspon; una fracció successiva té ordre i comprovació pròpies; els descomptes mantenen preu original i línies separades sense duplicar cèntims. La classificació d'anticipament/exempció i supòsits especials segueix subjecta a validació fiscal en les fronteres pertinents. La transacció fiscal de SIF i la projecció WEB no són una única transacció distribuïda: els errors WEB es recuperen per reintent idempotent.

## 5. Estats, postcondicions i acceptació

- **Èxit econòmic:** notificació bancària signada vàlida → job processat amb `ok=true`, `uuid_factura` i `uuid_payment` → rebut i assignacions correctes → estat consultable. Si existeix factura prèvia, el rebut no reemet la seva cobertura. `PROCESSED` no és equivalent a SMTP enviat.
- **No-èxit:** denegació, intenció caducada/revocada, inconsistència, late callback, retry o incidència **no** produeixen un segon `CHARGE`; l'estat de retorn no pot fingir `CONFIRMED`.
- **Repetició:** mateix `DS_ORDER` no crea altres factures/pagaments ni notificacions duplicades; ordres diferents autoritzades per la mateixa inscripció poden liquidar fraccions diferents.

**Acceptació postdesplegament pendent:** PHP/Node i proves segures; MySQL aïllat per ingressos/factures múltiples, saldo, callback/replay/fencing i concurrència; navegació i Redsys sandbox; correu QA quan sigui aplicable; PDF/QR, AEAT i evidència fiscal; migracions versionades aplicades i auditades; flags/cron/cutover, FTP i entorn DEV/PRE. **Cap d'aquestes proves no s'ha executat en aquesta revisió documental.**

## 6. Traçabilitat i documents

- [UML vigent per casos d'ús, classes, seqüències, activitats i estats](18-uml-vigent-2026-10-17.md).
- [Activitats UML per superfície P-CUR-01/02/03a/03b/04/05/06/07](20-activitats-per-pagina-2026-10-17.md).
- [Matriu d'evidència i cobertura documental](19-matriu-documental-i-proves-2026-10-17.md).
- [Diagrames i inventari històrics (tall 09/10)](02-uml-actual-final.md) i [traçabilitat històrica](03-tracabilitat-proves-i-decisions.md), conservar per procedència, **no utilitzar els seus pendents com a main vigent**.
- [Decisions de fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [registre canònic](../../../00-control/01-governanca/registre-decisions.md), [contracte PAY](08-checkout-canonical-pay-sif-2026-10-12.md), [confirmació de facturació](09-confirmacio-facturacio-2026-10-12.md) i [E2E pendent](09-verificacio-e2e-checkout-pay-2026-10-12.md).
- [PR #959](https://github.com/orgmeriemprismacat-del/verifactu/pull/959) (fracció visual), [#952](https://github.com/orgmeriemprismacat-del/verifactu/pull/952) (outbox estricta), [#951](https://github.com/orgmeriemprismacat-del/verifactu/pull/951) (lectura de notificacions terminal), [#947](https://github.com/orgmeriemprismacat-del/verifactu/pull/947) (cURL), totes fusionades abans del tall d'aquesta fitxa.
