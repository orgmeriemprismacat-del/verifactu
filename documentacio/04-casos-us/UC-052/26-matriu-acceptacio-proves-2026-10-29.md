# UC-052 — matriu d'acceptació i proves (29/10/2026)

**Referència immòbil de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Font funcional: [auditoria 24](24-auditoria-documental-main-2026-10-29.md); diagrames [UML 25](25-uml-actual-main-2026-10-29.md); [README UC-052](README.md). Aquesta matriu és **documentació de criteris, no un registre de PASS actual**. Proves MySQL/HTTP/hosting no executades aquí. No reencuar incidències ni tocar dades bancàries reals.

## 1. Criteris d'acceptació — recorregut actual

| ID | Escenari / precondició | Resultat esperat / regla de negoci | Codi responsable | Prova candidata o evidència | Estat de la verificació |
| --- | --- | --- | --- | --- | --- |
| CQ-01 | `POST` Redsys: signatura i ordre/autenticitat correctes, intent PENDING coincident | Custòdia verificada, notificació VALIDATED i **un** job associat, cap factura al receptor | `callback.php`, `RedsysCallbackService` | `Integration/RedsysCallbackTest.php`, `Integration/RedsysSignedCallbackEvidenceTest.php` | Codi main; HTTP/BD real NO EXECUTAT aquí |
| CQ-02 | Callback repetit equivalent amb `DS_ORDER` exacte | No apareixen segon job ni cobrament | `RedsysNotificationRepository`, `RedsysCallbackQueueRepository` | `Integration/RedsysAsyncFlowTest.php` | Codi main; concurrència real pendent |
| CQ-03 | `DS_ORDER` només difereix per majúscules/minúscules, o signatura invàlida | Comparació exacta i rebuig/REVIEW; no liquidació | `callback.php`, `RedsysSignedCallbackEvidenceRepository` | `run-uc003-notification-order-exact-no-db.php`, proves UC-051 | Runner existent; resultat actual NO EXECUTAT |
| CQ-04 | Intent no PENDING, caducat, revocat o rebut contradit | Bloqueig pre-settlement `REVIEW`/error sense executar handler | `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle` | `Integration/RedsysSignedCallbackEvidenceTest.php`, proves UC-051 | Codi main; E2E pendent |
| CQ-05 | No hi ha job elegible | Worker retorna `null`, cap factura/CHARGE | `RedsysCallbackWorker::runOne` | `Integration/RedsysCallbackWorkerTest.php` | Prova disponible, no reexecutada |
| CQ-06 | `QUEUED` o `RETRY` disponible | Un únic claim `PROCESSING`, `LOCKED_BY`, `ATTEMPTS+1`; commit abans de handler | `RedsysCallbackQueueRepository::claimNext` | `Integration/RedsysAsyncFlowTest.php` | Test MySQL concurrent pendent |
| CQ-07 | Dos workers competeixen pel mateix job | Un sol propietari i cap doble efecte; les marques obsoletes no poden modificar terminal | `assertClaimOwned`, `markProcessed/Retry/Incident` | `Integration/RedsysIngressRecoveryTest.php`, `Integration/RedsysAsyncFlowTest.php` | Codi fencing main; MySQL dues sessions pendent |
| CQ-08 | Lease `PROCESSING` >15 min, lock d'ordre real lliure | Reaper retorna a `RETRY` sense trepitjar worker viu | `recoverStaleLocks`, `recoverStaleLockByDsOrder` | `Integration/RedsysIngressRecoveryTest.php` | Prova física pendent |
| CQ-09 | Handler valida snapshot i retorna `ok=true`, UUID factura/payment vàlids | `PROCESSED` amb resultat i identitats; NO equival a PDF o AEAT confirmats | `RedsysCallbackDispatcher`, `RedsysCallbackWorker`, `RedsysWorkerResultClassifier` | `Integration/RedsysCallbackWorkerTest.php`, `run-uc003-queue-terminal-contract.php` | Codi main; no E2E executat |
| CQ-10 | Resultat sense UUID o terminal incompatible amb `ok` | No marcar fals `PROCESSED` | `RedsysWorkerResultClassifier`, `QueueRepository::markProcessed` | `run-uc003-result-classifier.php` | Runner existent; no reexecutat |
| CQ-11 | Error de handler 409/422 | `INCIDENT` i journal `OPEN` atòmics; cap cobrament nou | `RedsysCallbackWorker::moveToIncident`, `IncidentRepository` | `Integration/IncidentOpenJournalAtomicTest.php`, `Integration/RedsysCallbackWorkerTest.php` | Codi main; transacció real pendent |
| CQ-12 | Errors tècnics successius | `RETRY` amb 1/5/15/60 min; intents esgotats `INCIDENT` | `retryDelayMinutes`, `QueueRepository` | `Integration/RedsysCallbackWorkerTest.php` | Casos nominals de test; no execució nova |
| CQ-13 | Crash després de commit econòmic i abans de `PROCESSED` | Reutilitzar mateix efecte/UUID per `DS_ORDER`, sense segon F1/CHARGE | Worker, handlers de variant, repositoris econòmics | `Integration/ReviewedCourseReceiptSettlementTest.php::testFailureAfterCommitRecoversWithPersistedReceipt` (recuperació postcommit); `Integration/RedsysIngressRecoveryTest.php` (claim/reaper), com a proves **complementàries** | **PENDENT E2E MySQL real** |
| CQ-14 | `RELEASE_LOCK` falla abans/després de terminal | Si terminal ja persistent, no retrocedir-lo a `RETRY/INCIDENT` | `RedsysCallbackWorker` (#1043) | `run-uc003-postterminal-release-no-db.php` | Codi main; prova prèvia en SHA anterior, no reexecutada |
| CQ-15 | `INCIDENT` terminal i operador el resol a panell | **NO** reencuar ni reemetre; revisió bancària/seguretat i decisió #1139 | `/api/incidents/manage.php`, cap executor de replay aprovat | Criteris de #1139 (NO EXECUTATS) | **PENDENT DE DECISIÓ; NO IMPLEMENTAR REPLAY** |
| CQ-16 | Consulta exacta `--ds-order` | Només un ordre, màxim 50 files, dades mínimes, `ok` reflecteix consulta no cobrament; **audit privilegiat `PaymentCliReportAudit` abans de lliurar JSON** | `inspect-redsys-callback-queue.php` | `run-uc052-inspect-cli-no-db.php` | Codi main; runner històric |
| CQ-17 | Operador consulta health o preflight | CLI privada, sense canvis de cua ni dades sensibles; errors neutres | `verify-redsys-callback-queue-health.php`, `preflight-redsys-callback-queue.php` | `run-uc052-health-cli-no-db.php`, `run-uc052-health-config-error-no-db.php` | Codi main; no execució actual |
| CQ-18 | Preflight en esquema amb taula/columna/index/FK crític absent | `ok=false` i error controlat; **no** donar fals GO; no executar DDL | `preflight-redsys-callback-queue.php` | `run-uc052-preflight-exact-tables-no-db.php` | 38 casos PHP **preparats**, no PASS del blob nou; 15 checks estàtics antics |
| CQ-19 | CLI worker sense `worker-id`, flags desconeguts/duplicats o `DS_ORDER` invàlid | Fail-closed abans de config/connexió, exit no zero | `process-redsys-callback-queue.php` | `run-uc052-worker-cli-errors-no-db.php` | Codi main; resultat nou NO EXECUTAT |
| CQ-20 | Entorn production sense `SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1` | Rebutja processament abans d'efectes | CLI worker | `run-uc052-worker-cli-errors-no-db.php` | Codi guard main; configuració real no verificada |
| CQ-21 | Construcció del paquet PAY | Les quatre CLI i SQL revocació hi són un cop i totes les dependències resolen | `pay-domain-deployment.json`, builder PAY | `run-uc052-release-manifest-contract.php`, `run-uc052-release-manifest-no-db.php` | Manifest main comprovat; **build físic pendent** |
| CQ-22 | Cobraments confirmats amb projecció WEB, PDF, AEAT o correu pendents | No repetir cobrament Redsys; derivar recuperació a consumidor propi | `RedsysLegacySyncingProcessor`, serveis de variant | Tests UC-003/047/053/054/055 | Cobertura compartida, NO validada aquí |
| CQ-23 | `SIF_UC047_WEB_WRITE_ENABLED=1`, escriptor WEB absent, compartit amb lector o entorn production | El guard rebutja la connexió/projecció; cap segon CHARGE/F1 després del commit, recuperar per la via UC-047 sense repetir Redsys | `Uc047LegacyWebWriterConnection`, `RedsysLegacySyncingProcessor` | `run-uc047-redsys-optin-wiring-no-db.php` (cablejat estàtic), proves reals de writer encara pendents | Flag i guard main; activació/prova MySQL/entorn **NO VERIFICADES** |
| CQ-24 | Origen `WITHDRAWN_COURSE_DEBT` amb flag `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED` apagat/encès | Amb flag apagat, handler no registrat; amb flag encès, només liquidació d'una F1 original existent i snapshot/autorització coherents, sense una factura nova | `process-redsys-callback-queue.php`, `RedsysWithdrawnDebtSettlementHandler` | Revisió estàtica de registre condicional i handler; prova E2E específica no acreditada en aquesta auditoria | Codi condicional main; flag real i proves de variant **NO VERIFICATS** |

## 2. Contractes tècnics i límits de verificació

- **HTTP receptor:** `POST /api/redsys/callback.php`; `GET`/altres mètodes són refusats amb 405 al controlador. La resta dels codis/respostes particulars d'anomalies s'han de consultar a [UC-051](../UC-051/README.md) i al codi. **No inferir codis detallats sense executar un test HTTP real de la variant.**
- **CLI worker:** `php sif/scripts/process-redsys-callback-queue.php --worker-id=ID [--limit=N] [--ds-order=ORDER]`, amb `N` d'1 a 100 i `ORDER` alfanumèric de 4 a 40. Error de bootstrap general `REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED`. La ruta dirigida no autoritza reanimar un `INCIDENT`.
- **CLI inspect:** `--ds-order=ORDER` únic; `ok=true` indica lectura correcta; `settlement_verified=false`; el resultat no exposa rebut signat o dades de pagament crues. La consulta no modifica la cua ni moviments econòmics, **però escriu audit de l'exportació amb `PaymentCliReportAudit`**, que pot bloquejar la sortida si falla.
- **CLI preflight:** consulta de `information_schema`, comprova identitat binària de les taules, columnes essencials, índexs i FKs. No migra dades ni prova esquema del hosting fins a executar-lo en aquell entorn.
- **Mètodes i permisos d'operació:** no existeix un endpoint HTTP públic de replay de job UC-052. Només el mecanisme d'incidències [UC-008](../UC-008/README.md) pot gestionar els seus estats, **sense mutar la cua per resolució**.

## 3. Evidència preexistent i reproducció futura segura

- [Evidència UC-052 18/10](evidencia-indexos-identitat-2026-10-18.json): 15/15 comprovacions **estàtiques** sobre els blobs d'aquell lot; 38 casos sintètics PHP identificats al runner final de #1042, **sense execució nativa acreditada del SHA nou**. Els 24/24 + 11/11 PASS de versions anteriors pertanyen a blobs anteriors.
- [Workflow UC-052](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml) disposa de matriu PHP 8.2/8.4, però una CI antiga reportada `failure` amb zero passos no és defecte funcional demostrat.
- **Fase documental** (aquesta PR): lectura GitHub, recompte dels scripts, mapes codi/SQL i coherència; **no hi ha PHP/MySQL/HTTP ni dades de prova executades ara**.
- **Fase de verificació** (fora d'aquesta PR): bloquejar un SHA concret, comprovar paquet, executar tests sense BD, després MySQL8 aïllat (`sif_test`/fixtures sintètiques), dues sessions i crash/recovery, HTTP sandbox Redsys, integracions de variants i comprovació de flags/cron al hosting. Conservar evidència identificada SHA, estat, runner, BD, timestamp i resultats.
- **Prohibit inferir:** no executar DDL, producció o cobrament real per aquest document; tampoc usar un `PROCESSED` de Redsys com a prova d'acceptació AEAT, PDF/QR READY o matriculació.

### 3.1. Verificació estàtica de noms i abast real dels tests (29/10/2026)

- La matriu CQ-01..CQ-24 cita **19 fitxers de test diferents**; se n'ha contrastat la **presència 19/19** contra `sif/tests/` i `sif/tests/Integration/` del SHA `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. L'existència d'un fitxer **no** és un PASS ni certifica que cobreixi tota la postcondició d'una fila.
- **CQ-13 corregit**: l'evidència específica de recuperació d'efectes econòmics persistits es localitza a `ReviewedCourseReceiptSettlementTest::testFailureAfterCommitRecoversWithPersistedReceipt`; el test `RedsysIngressRecoveryTest::testBothReapersRespectLiveOrderLockAndRecoverAfterRelease` és complementari sobre el claim i el reaper. No atribuir a `RedsysCourseSettlementHandlerTest` una prova de crash que els noms dels seus sis mètodes no acrediten.
- `RedsysCallbackWorkerTest` té 20 mètodes de test, incloent `testOldWorkerCannotCompleteOrRetryClaimReacquiredByAnotherWorker`, `testClaimGenerationRejectsSameWorkerIdAfterRecovery`, `testIncidentInsertFailureRollsBackQueueIncidentTransition` i `testFifthTechnicalFailureBecomesIncident`. `RedsysAsyncFlowTest` inclou `testTwoConnectionsCannotClaimSameJob`. **S'han inspeccionat els mètodes, no executat les suites.**
- El [workflow dedicat UC-052](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml) invoca sis runners no-DB: preflight, dos contractes de manifest, health, inspect i health/config. **No invoca `run-uc052-worker-cli-errors-no-db.php`**, malgrat que aquest fitxer existeix a `main`. Aquest és un **buit de cablejat en el workflow específic**, no la prova que el runner no s'executi en cap altre context. Tractar-ho com a seguiment del propietari de CI/UC-003, fora de l'abast de la PR només documental.
- Els 38 escenaris del runner de preflight i els 15/15 contrasts estàtics es mantenen atribuïts als seus SHA històrics; no convertir el recompte de casos **preparats** en execucions natives. El pas CI pot quedar sense steps per manca d'infraestructura, i això tampoc acredita un FAIL de producte.

### 3.2. Índex de proves citades — paths i hashes verificats a main

L'índex següent fixa els **19 fitxers diferents** trobats a la matriu sobre `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. `Blob SHA` és **identitat de font**, no acreditació d'execució o resultat. En els sis casos d'integració inspeccionats, s'han revisat noms de mètodes per ajustar l'escenari (vegeu 3.1); no es dona per PASS cap prova.

| Fitxer de prova citat | Blob SHA de main (abreujat) | Existent | Resultat en aquesta auditoria |
| --- | --- | --- | --- |
| [`RedsysCallbackTest.php`](../../../sif/tests/Integration/RedsysCallbackTest.php) | `30a56aaa4111` | Sí | NO EXECUTAT |
| [`RedsysSignedCallbackEvidenceTest.php`](../../../sif/tests/Integration/RedsysSignedCallbackEvidenceTest.php) | `b2579dc802b4` | Sí | NO EXECUTAT |
| [`RedsysAsyncFlowTest.php`](../../../sif/tests/Integration/RedsysAsyncFlowTest.php) | `c122c906926c` | Sí | NO EXECUTAT |
| [`run-uc003-notification-order-exact-no-db.php`](../../../sif/tests/run-uc003-notification-order-exact-no-db.php) | `e93b394bb9c6` | Sí | NO EXECUTAT |
| [`RedsysCallbackWorkerTest.php`](../../../sif/tests/Integration/RedsysCallbackWorkerTest.php) | `03f2d9deca07` | Sí | NO EXECUTAT |
| [`RedsysIngressRecoveryTest.php`](../../../sif/tests/Integration/RedsysIngressRecoveryTest.php) | `7186cee8d2d1` | Sí | NO EXECUTAT |
| [`run-uc003-queue-terminal-contract.php`](../../../sif/tests/run-uc003-queue-terminal-contract.php) | `dcabeed5965f` | Sí | NO EXECUTAT |
| [`run-uc003-result-classifier.php`](../../../sif/tests/run-uc003-result-classifier.php) | `c4cf00220a0b` | Sí | NO EXECUTAT |
| [`IncidentOpenJournalAtomicTest.php`](../../../sif/tests/Integration/IncidentOpenJournalAtomicTest.php) | `b3ee45ad2c86` | Sí | NO EXECUTAT |
| [`ReviewedCourseReceiptSettlementTest.php`](../../../sif/tests/Integration/ReviewedCourseReceiptSettlementTest.php) | `f6b65ee3c041` | Sí | NO EXECUTAT |
| [`run-uc003-postterminal-release-no-db.php`](../../../sif/tests/run-uc003-postterminal-release-no-db.php) | `e8d3e0154932` | Sí | NO EXECUTAT |
| [`run-uc052-inspect-cli-no-db.php`](../../../sif/tests/run-uc052-inspect-cli-no-db.php) | `4dbee4c4cd92` | Sí | NO EXECUTAT |
| [`run-uc052-health-cli-no-db.php`](../../../sif/tests/run-uc052-health-cli-no-db.php) | `b8cf02e2e33d` | Sí | NO EXECUTAT |
| [`run-uc052-health-config-error-no-db.php`](../../../sif/tests/run-uc052-health-config-error-no-db.php) | `2a5986a36aae` | Sí | NO EXECUTAT |
| [`run-uc052-preflight-exact-tables-no-db.php`](../../../sif/tests/run-uc052-preflight-exact-tables-no-db.php) | `bc183dfd1287` | Sí | NO EXECUTAT |
| [`run-uc052-worker-cli-errors-no-db.php`](../../../sif/tests/run-uc052-worker-cli-errors-no-db.php) | `c4d708b575a6` | Sí | NO EXECUTAT |
| [`run-uc052-release-manifest-contract.php`](../../../sif/tests/run-uc052-release-manifest-contract.php) | `b8a59eff5674` | Sí | NO EXECUTAT |
| [`run-uc052-release-manifest-no-db.php`](../../../sif/tests/run-uc052-release-manifest-no-db.php) | `d9eabc94a9ee` | Sí | NO EXECUTAT |
| [`run-uc047-redsys-optin-wiring-no-db.php`](../../../sif/tests/run-uc047-redsys-optin-wiring-no-db.php) | `483be5d79e88` | Sí | NO EXECUTAT |

### 3.3. Orígens opcionals que no es poden deduir del desenvolupament base

**CQ-23/CQ-24** són criteris addicionals per a funcionalitat **condicionada a flags**, no una afirmació que aquestes vies estiguin operatives. El runner UC-047 revisa només el cablejat; no acredita cap connexió, usuari, snapshot ni emissió fiscal en TEST/PRE/PROD. Per al deute de baixa, manca evidència de prova dedicada de la combinació flag+snapshot+F1 en aquest tall. Les dades del servidor no s'han inspeccionat.

### 3.4. Fallada d'audit inicial abans d'efectes — criteri transversal de recuperació

**Escenari complementari d'acceptació (sense canviar IDs CQ-01..CQ-24):** el worker ha fet commit del claim `PROCESSING`, però `PaymentActionGateway::begin` falla mentre registra l'intent d'auditoria `REQUESTED`, **abans** de `GET_LOCK` i del handler. El resultat esperat és **cap handler fiscal/econòmic executat**, cap marca terminal falsa; el job pot quedar en `PROCESSING` i ha de ser recuperable amb el reaper/fencing existent i nova evidència. **Prova de fallada dirigida NO EXECUTADA / NO ACREDITADA en aquest dossier.** Codi: [`RedsysCallbackWorker::processClaimedJob`](../../../sif/src/Service/RedsysCallbackWorker.php). És un cas límit dels criteris CQ-07/CQ-08 i no s'ha d'inferir que tot error tècnic produeix `RETRY` immediat.

## 4. Criteris de tancament de la matriu

**DOCUMENTAT:** 24 casos amb expectativa i component, test o dependència indicats. **IMPLEMENTAT:** segons el codi de `main` en l'abast base, però la variant i el replay opcional no es certifiquen per aquesta fitxa. **PROVAT/VERIFICAT/DESPLEGAT:** aquesta auditoria **no executa** suites ni desplega; només documenta el resultat històric i el risc. Abans d'acceptació funcional, marcar individualment cada cas PASS/FAIL/NO EXECUTAT amb evidència de SHA i entorn; no tancar per existència de les files.
