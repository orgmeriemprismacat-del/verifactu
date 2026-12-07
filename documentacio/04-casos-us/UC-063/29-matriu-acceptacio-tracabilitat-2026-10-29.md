# UC-063 — Matriu vigent d'acceptació, traçabilitat i evidències

**Baseline:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Tipus:** contracte de QA i traçabilitat documental, no acta de PASS. Per comportament verificat estàticament: [auditoria / UML](27-auditoria-documental-uml-sif-2026-10-29.md) i [contractes API/BD](28-contractes-tecnics-estats-i-dades-2026-10-29.md). La [matriu històrica T01–T20](03-proves-i-riscos.md) es conserva com a antecedent; aquesta és la seva interpretació vigent, ampliada sense canviar els IDs.

**Convenció de resultats:** **CODI PRESENT** = localitzat a l'SHA; **TEST PRESENT** = fitxer/metodologia versionada; **PASS HISTÒRIC** = resultat d'una execució datada i amb blob/entorn que pot ser diferent; **PENDENT D'EXECUCIÓ** = no s'ha executat al SHA auditat; **NO VERIFICABLE** = entorn o evidència indisponible. No es transforma cap matriu de casos en prova executada.

## 1. Matriu T01–T20: requisit → document → UML → codi → prova → estat

Els codis `Tnn` mantenen el significat de la matriu original. Una fila sense prova amb PASS actual no implica implementació absent; el desenvolupament i el GO funcional són verificacions independents.

| ID | Requisit i resultat d'acceptació esperat | Document / diagrama | Codi principal | Prova versionada i evidència | Estat al SHA auditat |
| --- | --- | --- | --- | --- | --- |
| **T01** | CURS elegible crea un intent PENDING amb UUID, ordre i snapshot, sense CHARGE | 27 §2; 28 §1–3; seqüència 27 §4.3 | `course-intent.php`, `RedsysCoursePaymentIntentService`, taula `redsys_payment_intent` | `Integration/RedsysCoursePaymentIntentServiceTest.php::testCreatesIntentFromAuthoritativePendingBalance` | CODI/TEST PRESENT; PENDENT EXECUCIÓ CURRENT |
| **T02** | Mateix DS_ORDER i càrrega equivalent en PENDING vigent retorna mateix UUID/ordre i `idempotency_reused=true` | 28 §3; 27 §3/§4.3 | `RedsysPaymentIntentService::reuseExistingIntent` | `Integration/RedsysPaymentIntentTest.php::testEquivalentIntentReusesExistingDsOrder` | CODI/TEST PRESENT; PENDENT EXECUCIÓ CURRENT |
| **T03** | Mateixa ordre amb import/snapshot/actor diferents → 409 sense mutació | 28 §2–3; seqüència 27 | `sameIntent`, `reuseExistingIntent` | `testDifferentIntentForSameDsOrderConflicts` | CODI/TEST PRESENT; PENDENT EXECUCIÓ CURRENT |
| **T04** | Dues connexions MySQL, mateixa ordre/snapshot → una fila; retorns coherents | 28 §3; 27 §4.3 | UNIQUE DS_ORDER, recuperació `23000/1062` | `run-uc063-mysql-races.php` → `testConcurrentEquivalentDsOrderRecoversFromStaleRepeatableRead` | TEST PRESENT; **PENDENT MYSQL REAL** |
| **T05** | Dues connexions, ordre igual i payload divergent → una fila + conflicte tipificat | 28 §3; 27 §4.3 | `FOR UPDATE`, `sameIntent` | `run-uc063-mysql-races.php` → `testConcurrentDivergentDsOrderReturnsTypedConflict` | TEST PRESENT; **PENDENT MYSQL REAL** |
| **T06** | Absència HMAC/rol, mètode o JSON invàlid i replay → no intent | 28 §2/§5 | `course-intent.php`, `intents/create.php`, `InternalApiAuthenticator` | `run-uc063-real-hmac-no-db.php`, `run-uc063-course-intent-boundary-no-db.php` | PASS HISTÒRIC offline; HMAC HTTP real PENDENT |
| **T07** | CURS pendent/fracció no elegible o import superior → cap intent | 28 §1/§2; activitat 27 | `RedsysCoursePaymentIntentService`, `RedsysCourseSifBalanceGuard` | `testRejectsPartialAmountWhenEnrollmentIsNotFractional`, `testRejectsAmountAboveAuthoritativePendingBalance` | TEST PRESENT; entorn pendent |
| **T08** | PACK suma/items/ordinal/recipient incongruent → rebuig sense staging parcial | 28 §2–3; activitat 27 | `RedsysPackPaymentIntentService`, `validatePackSnapshot` | `testRejectsPackIntentWhenSnapshotTotalDiffersFromExpectedAmount`, `testNoUntrustedMultiRecipientMapReachesFiscalIntent` | TEST PRESENT; entorn pendent |
| **T09** | GRUP import, participants i cobrament previ concordants; no duplicació | 28 §2–3; activitat 27 | `RedsysGroupPaymentIntentService` | `testRetrySameGroupPaymentStateReusesCanonicalIntent`, `testValidatedCallbackBlocksRetryUntilLegacyPaidStateAdvances` | TEST PRESENT; #976 i E2E pendents |
| **T10** | REGAL usat/vençut/ja facturat i reús → rebuig o conciliació | 28 §2; activitat 27 | `RedsysGiftPaymentIntentService` | `testExpiredPendingIntentRequiresReconciliationInsteadOfNewOrder`, `testRejectsAlreadyInvoicedGift` | TEST PRESENT; REGAL NO-GO |
| **T11** | USOC congela imports alumne/entitat i evita manipulació des del browser | 28 §1–2; seqüència 27 | `RedsysCoursePaymentIntentService`, `LegacyUsocPriceSnapshotResolver` | `testValidatedUsocCheckoutFreezesStudentAndEntityAmountsBeforeRedsys`, `testValidatedUsocCheckoutRejectsBrowserAmountDifferentFromAuthoritativeDiscount` | TEST PRESENT; variants fiscals E2E pendents |
| **T12** | Retorn navegador sense callback signat mai confirma ni factura | 28 §4; estats 27 §4.4 | `RedsysCoursePaymentStatusService` i separació UC-003 | `testPendingBeforeServerCallback` | TEST PRESENT; E2E browser pendent |
| **T13** | Callback duplicat/tardà no duplica cobrament ni desbloca un nou ordre sense conciliació | 28 §3–4; estats 27 | `RedsysCallbackService`, `RedsysCallbackWorker`, guard d'evidència | `run-uc063-signed-status-probe.php` i suites de callback compartides UC-003 | Proves parcials; **E2E/conciliació pendent** |
| **T14** | Factura empresa ja emesa → cobrament posterior s'assigna, no s'emet duplicat | 27 §5; [DEC-FRAC](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) | UC-004 / factura abans de cobrament; UC-063 només intent | `testBeforePaymentGroupInvoiceIsReusedForFirstRedsysCharge` | Test existent; composició fiscal E2E pendent |
| **T15** | Canvi/baixa mentre hi ha intent: conservar rebut i conciliar; no aplicar deute caducat | 28 §4–5; activitat 27 | Guards de retirada + UC-026/027 i UC-112 | `testCancelledIntentWithoutCallbackNeverAppearsPending`, `testLateAuthorizedCallbackAfterCancellationIsReview` | Proves parcials; E2E acadèmic pendent |
| **T16** | Refresh/doble submit conserva una sola operació bancària coherent | 28 §3; seqüència 27 | `GET_LOCK` CURS; UNIQUE; reús/custòdia | `testCanonicalPayReusesPendingDsOrderAcrossTwoRequests`, `testConcurrentEquivalentDsOrderRecoversFromStaleRepeatableRead` | TEST PRESENT; browser/2 connexions pendents |
| **T17** | Host/secrets/timeout/Redsys fallits → fail-closed, sense PII/secrets | 28 §2/§5 | `web/SifRedsysCourseIntentClient.php`, endpoints | `run-uc063-course-intent-boundary-no-db.php`; revisar prova host separada | PASS HISTÒRIC parcial; hosting/transport pendent |
| **T18** | DEV/PRE: esquema, índexs, extensions, flags, configuració i UTC coherents | 28 §3/§5; mapa BD 27 | SQL migracions, `sif/scripts/preflight-redsys-course.php` | `run-uc063-preflight-exact-tables-no-db.php` i evidències JSON 17/10 | Preflight sintètic; **DDL real pendent** |
| **T19** | Sense exposició de snapshot, NIF, dades bancàries o claus en resposta/log | 28 §2/§5; components 27 | `RedsysPaymentIntentService`, API/status, WEB client | `run-uc063-course-status-boundary-no-db.php`; revisió manual logs | TEST PRESENT; revisió de dades reals pendent |
| **T20** | WEB canònic i PAY desplegables sense copiar `original/`/`codi-drive/` ni trencar dependències | 27 §1/§6; 28 §1/§5; arquitectura | `web/`, `sif/`, manifests i entorns | Contrast de SHA/manifest i prova DEV WEB→PAY | PASS estructural històric; **desplegament NO VERIFICAT** |

**Proves addicionals actuals a mantenir:** col·lació case-insensitive (no reutilitzar DS_ORDER de diferent caixa), venciment estricte UTC, status `REVIEW` en journal conflictiu, `RESULT_JSON` + UUID exactes abans de CONFIRMED, `WITHDRAWN_COURSE_DEBT` només en DEV/TEST, els guards de preu/descompte i les rutes dedicades UC-088/UC-130. Les suites d'altres UC no es poden tractar com a PASS d'UC-063 sense una execució integrada identificada.

## 1.1 Verificació estàtica de les referències de proves (29/10/2026)

Sobre `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` s'han llegit les sis suites `sif/tests/Integration/RedsysPaymentIntentTest.php`, `RedsysCoursePaymentIntentServiceTest.php`, `RedsysPackPaymentIntentServiceTest.php`, `RedsysGroupPaymentIntentServiceTest.php`, `RedsysGiftPaymentIntentServiceTest.php` i `RedsysCoursePaymentStatusServiceTest.php`. S'hi han identificat **115 mètodes `test*`**; els **20 noms de mètode explícitament citats en les 20 files T01–T20** existeixen literalment a aquestes suites: **20/20 referències resoltes, 0 absents**. El control ha estat lectura i contrast textual dels mètodes dels fitxers GitHub, no una execució de PHP, MySQL ni PHPUnit. Alguns requisits es cobreixen per runners addicionals i no són proves E2E complets només perquè el mètode existeixi. El recompte és una comprovació de **traçabilitat nominal**, no de cobertura de branques ni de PASS.

**Riscos de qualificació:** T04–T05 exigeixen dues connexions MySQL reals; T13–T16 requereixen proves compostes entre UC; T17–T20 requereixen infraestructura/hosting i confirmació de desplegament. No marcar-los satisfets per aquesta comprovació estàtica.

## 2. Evidència existent i límits d'atribució

**Inventari:** 15 JSON sota [evidències UC-063](../../05-proves-i-evidencies/UC-063/) i els runners especialitzats en [sif/tests](../../../sif/tests/). Mostres revisades al repositori:

| Evidència historitzada | Execució documentada | Què demostra / què no |
| --- | --- | --- |
| [course-intent-api-boundary 17/10](../../05-proves-i-evidencies/UC-063/2026-10-17-course-intent-api-boundary.json) | PHP 8.4.24, 12 PASS/0 FAIL en frontera sintètica d'endpoint | Errors i mètode, **no** MySQL/Redsys real |
| [real-hmac-and-idpag 17/10](../../05-proves-i-evidencies/UC-063/2026-10-17-real-hmac-and-idpag.json) | 16 PASS/0 FAIL per zona horària (UTC/Madrid/Tokyo) HMAC sintètic; 24 IDPAG PASS documentats | HMAC real de classe amb PDO in-memory/doble, **no** HTTPS host ni nonce MySQL real |
| [preflight-runtime-extensions 17/10](../../05-proves-i-evidencies/UC-063/2026-10-17-preflight-runtime-extensions.json) | Evidència històrica datada | No comprova extensions del hosting del 29/10 |
| [concordança bancària 17/10](../../05-proves-i-evidencies/UC-063/2026-10-17-concordanca-bancaria-resultat-worker.json) | Evidència datada de guàrdies/lector | No acredita assentament bancari ni AEAT al servidor real |

Les execucions històriques, fins i tot amb `git hash-object` verificat al seu moment, no són una nova execució d'aquest audit `main@6a92f061`. Mantenir `PASS HISTÒRIC` com a qualificació separada, mai sumar-lo a resultats d'execució actual.

## 3. Ordre de proves i condicions segures

**No executar res que modifiqui dades reals en una auditoria documental.** Les ordres següents són un protocol per a QA autoritzat amb un checkout exactament versionat, no una declaració d'execució.

| Fase | Ordre / prova | Condició |
| --- | --- | --- |
| 0: identitat | `git rev-parse HEAD`, `git status --porcelain`, `php -v`, `php -m` | Fixar SHA, versions, dependències i entorn |
| 1: PHP offline | `php sif/tests/run-uc063-offline.php` | Doble PDO, sense MySQL; PASS només si s'executa |
| 2: contractes estrictes | `php sif/tests/run-uc063-generic-create-pre-sql-no-db.php`; `php sif/tests/run-uc063-real-hmac-no-db.php`; `php sif/tests/run-uc063-course-intent-boundary-no-db.php`; `php sif/tests/run-uc063-course-status-boundary-no-db.php` | Sense tocar BD real |
| 3: API/lector i invariants | `php sif/tests/run-uc063-course-status-offline.php`; `php sif/tests/run-uc063-expiry-probe.php` | La prova d'expiry antiga pot ser diagnòstic negatiu; no interpretar qualsevol exit no-zero com a test funcional nou |
| 4: MySQL **DESTRUCTIU** | `SIF_ENV=test SIF_UC063_ALLOW_RESET=1 php sif/tests/run-uc063-mysql-races.php` | **NOMÉS en sif_test* aïllada, amb connexió verificada**; `TestDatabase::fresh()` esborra dades. Mai sif_dev/pre/prod amb registres valuosos |
| 5: transport i integració | Peticions HMAC HTTPS WEB→PAY, callback Redsys sandbox, cua/worker, lectura de cobrament, factura i AEAT | Secrets de sandbox, dades sintètiques, aprovació de QA i captures sanejades |
| 6: comparació | DDL real, manifest, URL/host, logs d'incidències, evidència de caixes exactes i tornada | Sense considerar desplegada una PR només per fusió |

**Resultat que s'ha de capturar per test:** identificador Tnn, SHA de codi i runner, URI d'evidència, versió PHP/MySQL, BD/entorn, execució UTC, test data anonimitzada, ordre i idempotència, expected/actual, PASS/FAIL/SKIP/NO_EXECUTAT, defectes/PR relacionats i decisió de GO separada. Evitar copiar credencials/NIF o snapshots reals.

## 4. Traçabilitat fiscal directa/indirecta

| Requisit de control | Font normativa o decisió | UC-063 | Responsable de la prova end-to-end |
| --- | --- | --- | --- |
| Integritat, inalterabilitat, traçabilitat dels registres **de facturació** | RD 1007/2023, arts. 7–12; Ordre HAC/1177/2024 | Impacte indirecte: l'intent **no genera** registre de facturació | Emissor SIF i cadena fiscal de les UC de factures |
| Declaració responsable SIF per versió | RD 1007/2023 art. 13; Ordre HAC/1177/2024 art. 15 | No es crea declaració per UC; vincular al paquet global | Governança del SIF/versionat/QA de producte |
| Registre d'esdeveniments regulat | RD 1007/2023 art. 8.3 i règim modalitat NO VERI*FACTU | No és un nou registre fiscal per crear intent; cal comprovar modalitat global | Dossier global fiscal/operatiu |
| Exactitud d'import/cobrament i absència de factures duplicades | DEC-FRAC-2026-10-11 + decisions de cobraments/emissió | Guarda pre-TPV; no emet factura | UC-002/003/004/005 i variants |
| Idempotència `DS_ORDER` i HMAC intern | Contracte d'enginyeria projectual, **no exigència literal d'AEAT** | Directa: T02–T06/T13/T16/T19 | UC-063 + UC-003 |
| Històric documental i evidències de proves | Política interna [protocol decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) | Exigència de qualitat d'aquest repositori | UC-063; no confondre amb declaració responsable legal |

**Aclariment de modalitat (font AEAT):** els SIF que funcionen exclusivament en mode VERI*FACTU no necessiten el registre d'esdeveniments regulat, encara que el poden incorporar; un SIF **dual** ha de tenir-lo implementat per poder operar en modalitat NO VERI*FACTU i activar-lo quan utilitza aquesta modalitat. Això no converteix l'alta d'una intenció UC-063 en un registre d'esdeveniment obligatori de facturació. [FAQ oficial AEAT: registre d'esdeveniments (actualització 21/10/2026)](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html). No s'ha acreditat aquí si la versió real del SIF de PrisMa és exclusiva o dual.

Fonts externes oficials consultades el 29/10: [RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Ordre HAC/1177/2024 consolidada](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [FAQ AEAT registre d'esdeveniments, actualitzada 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html). La norma i FAQ no certifiquen la implementació local, les dates d'obligatorietat ni la modalitat real del SIF.

## 5. Estat de completitud documental i de desenvolupament

**Cobertura del contracte documental funcional:** 15/15 controls del prompt tenen **un lloc de descripció i rutes en aquests tres documents canònics**: ID/objectiu/abast, actors, precondicions, postcondicions, flux principal, alternatives, errors, regles, entrades/sortides, estats, dependències, acceptació, casos límit, proves i estats/rutes de codi. **Això és cobertura d'especificació escrita, no un 100% de validació ni d'execució.** Les dependències no verificables continuen etiquetades explícitament.

**UML documental:** 7/7 diagrames seleccionats per aquesta UC, creats al dossier 27 i versionats en aquesta PR; els 10 històrics estan marcats com a superats parcialment. No hi ha prova de renderització automatitzada, encara que els blocs de font són revisables.

**Fiscal SIF:** matriu de pertinença directa/indirecta present; les peces globals d'emissió/AEAT i declaració responsable són referències a altres dossiers, **no** simulacions d'una certificació global.

**Estat abans del merge:** DOCUMENTACIÓ **PREPARADA EN BRANCA** (subjecta a QA de referències i renderització), **NO INTEGRADA A MAIN**. **Desenvolupament del nucli:** integrat en main, però resultats de proves del SHA auditat, MySQL/HTTP/E2E, PR #976 i desplegament **no verificats**. Les dependències d'execució pendents no tornen automàticament incompleta la documentació que les descriu, però qualsevol contradicció material descoberta exigeix actualitzar aquest contracte abans del tancament.
