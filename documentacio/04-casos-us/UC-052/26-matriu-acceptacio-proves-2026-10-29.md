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
| CQ-13 | Crash després de commit econòmic i abans de `PROCESSED` | Reutilitzar mateix efecte/UUID per `DS_ORDER`, sense segon F1/CHARGE | Worker, handlers de variant, repositoris econòmics | `Integration/RedsysCourseSettlementHandlerTest.php`, `Integration/RedsysIngressRecoveryTest.php` | **PENDENT E2E MySQL real** |
| CQ-14 | `RELEASE_LOCK` falla abans/després de terminal | Si terminal ja persistent, no retrocedir-lo a `RETRY/INCIDENT` | `RedsysCallbackWorker` (#1043) | `run-uc003-postterminal-release-no-db.php` | Codi main; prova prèvia en SHA anterior, no reexecutada |
| CQ-15 | `INCIDENT` terminal i operador el resol a panell | **NO** reencuar ni reemetre; revisió bancària/seguretat i decisió #1139 | `/api/incidents/manage.php`, cap executor de replay aprovat | Criteris de #1139 (NO EXECUTATS) | **PENDENT DE DECISIÓ; NO IMPLEMENTAR REPLAY** |
| CQ-16 | Consulta exacta `--ds-order` | Només un ordre, màxim 50 files, dades mínimes, `ok` reflecteix consulta no cobrament; **audit privilegiat `PaymentCliReportAudit` abans de lliurar JSON** | `inspect-redsys-callback-queue.php` | `run-uc052-inspect-cli-no-db.php` | Codi main; runner històric |
| CQ-17 | Operador consulta health o preflight | CLI privada, sense canvis de cua ni dades sensibles; errors neutres | `verify-redsys-callback-queue-health.php`, `preflight-redsys-callback-queue.php` | `run-uc052-health-cli-no-db.php`, `run-uc052-health-config-error-no-db.php` | Codi main; no execució actual |
| CQ-18 | Preflight en esquema amb taula/columna/index/FK crític absent | `ok=false` i error controlat; **no** donar fals GO; no executar DDL | `preflight-redsys-callback-queue.php` | `run-uc052-preflight-exact-tables-no-db.php` | 38 casos PHP **preparats**, no PASS del blob nou; 15 checks estàtics antics |
| CQ-19 | CLI worker sense `worker-id`, flags desconeguts/duplicats o `DS_ORDER` invàlid | Fail-closed abans de config/connexió, exit no zero | `process-redsys-callback-queue.php` | `run-uc052-worker-cli-errors-no-db.php` | Codi main; resultat nou NO EXECUTAT |
| CQ-20 | Entorn production sense `SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1` | Rebutja processament abans d'efectes | CLI worker | `run-uc052-worker-cli-errors-no-db.php` | Codi guard main; configuració real no verificada |
| CQ-21 | Construcció del paquet PAY | Les quatre CLI i SQL revocació hi són un cop i totes les dependències resolen | `pay-domain-deployment.json`, builder PAY | `run-uc052-release-manifest-contract.php`, `run-uc052-release-manifest-no-db.php` | Manifest main comprovat; **build físic pendent** |
| CQ-22 | Cobraments confirmats amb projecció WEB, PDF, AEAT o correu pendents | No repetir cobrament Redsys; derivar recuperació a consumidor propi | `RedsysLegacySyncingProcessor`, serveis de variant | Tests UC-003/047/053/054/055 | Cobertura compartida, NO validada aquí |

## 2. Contractes tècnics i límits de verificació

- **HTTP receptor:** `POST /api/redsys/callback.php`; `GET`/altres mètodes són refusats amb 405 al controlador. La resta dels codis/respostes particulars d'anomalies s'han de consultar a [UC-051](../UC-051/README.md) i al codi. **No inferir codis detallats sense executar un test HTTP real de la variant.**
- **CLI worker:** `php sif/scripts/process-redsys-callback-queue.php --worker-id=ID [--limit=N] [--ds-order=ORDER]`, amb `N` d'1 a 100 i `ORDER` alfanumèric de 4 a 40. Error de bootstrap general `REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED`. La ruta dirigida no autoritza reanimar un `INCIDENT`.
- **CLI inspect:** `--ds-order=ORDER` únic; `ok=true` indica lectura correcta; `settlement_verified=false`; el resultat no exposa rebut signat o dades de pagament crues.
- **CLI preflight:** consulta de `information_schema`, comprova identitat binària de les taules, columnes essencials, índexs i FKs. No migra dades ni prova esquema del hosting fins a executar-lo en aquell entorn.
- **Mètodes i permisos d'operació:** no existeix un endpoint HTTP públic de replay de job UC-052. Només el mecanisme d'incidències [UC-008](../UC-008/README.md) pot gestionar els seus estats, **sense mutar la cua per resolució**.

## 3. Evidència preexistent i reproducció futura segura

- [Evidència UC-052 18/10](evidencia-indexos-identitat-2026-10-18.json): 15/15 comprovacions **estàtiques** sobre els blobs d'aquell lot; 38 casos sintètics PHP identificats al runner final de #1042, **sense execució nativa acreditada del SHA nou**. Els 24/24 + 11/11 PASS de versions anteriors pertanyen a blobs anteriors.
- [Workflow UC-052](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml) disposa de matriu PHP 8.2/8.4, però una CI antiga reportada `failure` amb zero passos no és defecte funcional demostrat.
- **Fase documental** (aquesta PR): lectura GitHub, recompte dels scripts, mapes codi/SQL i coherència; **no hi ha PHP/MySQL/HTTP ni dades de prova executades ara**.
- **Fase de verificació** (fora d'aquesta PR): bloquejar un SHA concret, comprovar paquet, executar tests sense BD, després MySQL8 aïllat (`sif_test`/fixtures sintètiques), dues sessions i crash/recovery, HTTP sandbox Redsys, integracions de variants i comprovació de flags/cron al hosting. Conservar evidència identificada SHA, estat, runner, BD, timestamp i resultats.
- **Prohibit inferir:** no executar DDL, producció o cobrament real per aquest document; tampoc usar un `PROCESSED` de Redsys com a prova d'acceptació AEAT, PDF/QR READY o matriculació.

## 4. Criteris de tancament de la matriu

**DOCUMENTAT:** 22 casos amb expectativa i component, test o dependència indicats. **IMPLEMENTAT:** segons el codi de `main` en l'abast base, però la variant i el replay opcional no es certifiquen per aquesta fitxa. **PROVAT/VERIFICAT/DESPLEGAT:** aquesta auditoria **no executa** suites ni desplega; només documenta el resultat històric i el risc. Abans d'acceptació funcional, marcar individualment cada cas PASS/FAIL/NO EXECUTAT amb evidència de SHA i entorn; no tancar per existència de les files.
