# UC-052 — procediment d'operació, diagnòstic i recuperació segura

**Versió documental:** 29/10/2026. **Codi contrastat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Estat:** procediment preparatori **NO EXECUTAT** ni aprovat com a runbook productiu; no habilita flags, cron, migracions, replay, enviaments ni cobraments.

**Fonts canòniques:** [contractes HTTP/CLI/transaccions 27](27-contractes-api-cli-i-fronteres-2026-10-29.md), [matriu de 22 proves](26-matriu-acceptacio-proves-2026-10-29.md), [UC-003](../UC-003/README.md) per worker i concurrència, [UC-051](../UC-051/README.md) per rebut signat/quarantena, [UC-008](../UC-008/README.md) per incidències, [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139) per l'opció manual encara pendent de decisió.

## 1. Abast i autorització de l'operació

- **Només diagnòstic**: inspeccionar l'estat de la cua, identificar bloquejos, feina endarrerida, errors terminals i diferència entre cobrament, factura i projecció. Es poden proposar passos, però **no** executar comandes sobre BD real sense gate específic.
- **Accions econòmiques**: `process-redsys-callback-queue.php` pot invocar handlers amb efectes de factura/CHARGE; executar-la no és equivalent a consultar health. **Cap ordre operativa d'aquest document no autoritza executar el worker a producció.**
- **Límit d'INCIDENT**: l'UC-052 no disposa de replay manual aprovat. La gestió d'una incidència a `/api/incidents/manage.php` no torna a `QUEUED` ni `RETRY` el job. Si no hi ha una única acció idempotent verificable, deixar en revisió/conciliació.
- **No accés SSH/CLI en hosting**: no inferir que les eines CLI poden executar-se via FTP o navegador. Un fitxer PHP privat no s'ha de publicar com a endpoint web. El responsable d'entorn ha de proporcionar un mecanisme controlat per al seu ús, o mantenir l'estat `NO VERIFICABLE`.

## 2. Algoritme de diagnòstic (sense alterar cua ni efectes econòmics)

### A. Fixar la identitat del release

1. Recollir `SHA` del codi **realment publicat**, versió PHP, `SIF_ENV`, esquema de BD que utilitza PAY, estat del manifest `sif/config/pay-domain-deployment.json`, migracions aplicades i dependències de WEB. Si no es poden acreditar, registrar `NO VERIFICABLE`.
2. Distingir `sif_dev`, `sif_test`, `sif_pre` i `factures`; els valors de les credencials mai van al repositori ni al report. No dirigir una prova de cobrament a `factures` ni a BD compartides.
3. Comprovar que l'intent, la notificació i la custòdia es troben al mateix perímetre SIF de l'entorn; `DS_ORDER` és una identitat **exacta i sensible a majúscules/minúscules**.

### B. Comprovar estructura sense executar DDL

4. En un entorn amb **CLI privada autoritzada**, el preflight comprova sis taules exactes (intenció, revocació, notificació, cua, custòdia signada i `notification_outbox`), columnes, `UNIQUE`, FK, índex de jobs elegibles, extensions PHP, claus/configuració i connectivitat SIF+legacy. Només fa lectures sobre informació d'esquema/connexions. Si falla, **NO GO** d'execució de worker; escalar a migracions i release, **no** corregir DDL ad hoc.
5. En `production`, el preflight comparteix el check `environment_safe_for_worker` i pot marcar-lo negatiu si el worker no està autoritzat. **No habilitar `SIF_REDSYS_WORKER_ALLOW_PRODUCTION` només per aconseguir un preflight verd.**

### C. Consulta de salut i un ordre concret

6. Health (CLI, si està disponible) mostra recomptes d'estat, `due_backlog`, antiguitat del job elegible, `stale_processing`, `processing_without_owner`, `processed_without_invoice_or_payment` i `incidents`. `ok=true` només verifica els **tres** comptadors de salut definits al codi; pot coexistir amb backlog/incidències. **No** és conciliació bancària, fiscal o acadèmica.
7. Inspect amb un `DS_ORDER` exacte consulta com a màxim 50 jobs i marca `requires_review` per casos terminals/inconsistents. `settlement_verified=false` sempre impedeix considerar-la prova de cobrament. **Nota d'efecte lateral:** `PaymentCliReportAudit::start` registra un `payment_action_event` per l'exportació abans de lliurar el JSON; és consulta read-only **sobre negocis i cua**, no una operació de BD absolutament sense escriptures.
8. No imprimir ni conservar `SIGNED_PAYLOAD_JSON`, MAC, clau de comerç, snapshot sencer, errors crus o dades del receptor fiscal en logs de diagnòstic. Si es conserva `DS_ORDER` o UUID, tractar-los com a identificadors operatius amb accés controlat.

## 3. Taula de diagnòstic → decisió segura

| Observació | Possibles causes, no diagnòstic concloent | Què s'ha de contrastar | Què NO fer |
| --- | --- | --- | --- |
| `QUEUED/RETRY` amb `AVAILABLE_AT` passat | Worker no iniciat, indisponibilitat/guard d'entorn, error repetit | Estat de procés/cron, `preflight`, disponibilitat i errors controlats | Executar worker en producció sense gate |
| `PROCESSING` antic | Worker caigut, lent o lock viu; timestamp per si sol no prova abandonament | Lock de sessió `DS_ORDER`, `LOCKED_BY`, `ATTEMPTS`, activitat d'altre worker | `UPDATE ... SET STATUS='RETRY'` manual |
| `PROCESSING` sense propietari | Claim parcial/inconsistència de persistència | Logs sanitzats, transaccions i concurrència | Esborrar la fila o forçar `PROCESSED` |
| `PROCESSED` sense UUIDs | Registre terminal inconsistent | Repositori, `RESULT_JSON`, registre de cobrament i factura | Reemetre F1/CHARGE sense conciliació |
| `PROCESSED` amb PDF o AEAT pendent | Cues documentals/fiscals independents | `factura_documents`, cua de documents, `fiscal_queue`, enviament AEAT | Reprocessar Redsys per generar PDF/QR |
| `INCIDENT` | Error funcional 409/422, intents esgotats o altre resultat terminal | Journal i evidència, notificació bancària, `redsys_payment_intent`, factura, `payment_transaction` i assignacions | Reencuar com a acció del panell |
| `REVIEW` de custòdia/notificació | Clau retirada, ordre absent, discrepància o intenció revocada | Rebut signat i condicions de quarantena amb procés de conciliació autoritzat | Modificar el rebut o crear job automàtic |
| `health ok=true` amb `incidents>0` | Cap dels tres defectes de salut està present, però hi ha incidents | Revisar comptadors, incidents i conciliació | Anunciar «tots els cobraments correctes» |
| `inspect` falla en registrar auditoria | `PaymentCliReportAudit` no pot persistir el resultat | `payment_action_event`, permisos de BD, errors sanitzats | Desactivar el registre privilegiat per obtenir JSON |

## 4. Recuperació d'interrupcions — fronteres comprovades

**Reaper automàtic integrat (no una ordre humana):** `RedsysCallbackWorker::runOne` crida `recoverStaleLocks` abans del claim. Detecta `PROCESSING` amb `LOCKED_AT` > 15 min d'antiguitat, pren **el mateix lock `DS_ORDER`** que el callback i el worker, i només si queda lliure torna el job elegible a `RETRY`. El reaper no ha d'arrabassar un lock d'una sessió viva; `ATTEMPTS` es conserva en recuperar i s'incrementa en el claim següent. La implementació requereix autocommit abans de recuperar.

**Fallada de l'audit `REQUESTED` després del claim:** `RedsysCallbackWorker::beginAudit` s'executa abans del bloc de classificació d'errors i abans d'invocar el handler. Si el registre inicial no queda durable, **no s'inicia l'efecte econòmic**, però el job pot romandre en `PROCESSING` fins que el reaper amb lock i generació el recuperi. No interpretar aquesta observació com una factura o un CHARGE emesos; tampoc forçar una transició SQL directa. Aquesta excepció està confirmada per la posició de `beginAudit` al PHP i els comentaris del worker, no per una prova de crash executada.

**Crash abans del commit econòmic:** després d'una recuperació amb claim nou, els guards han de revalidar custòdia, revocació i propietat abans de processar. Sense prova de no-efecte, no donar per fet que el cobrament es va revertir.

**Crash després del commit econòmic però abans de `PROCESSED`:** comprovar en SIF, per clau de negoci/correlació `DS_ORDER`, si ja existeixen F1, `payment_transaction`, `payment_allocation` i resultat de variant. Només un executor idempotent ja existent i verificat pot reutilitzar-los; **no** registrar un segon rebut bancari ni una segona factura.

**Crash després de `PROCESSED`:** preservar terminal, recuperar projecció/outbox/document/AEAT als circuits respectius. Si falla `RELEASE_LOCK` després de la transició persistent, la correcció #1043 evita tornar a `RETRY/INCIDENT`. No intentar reparar per SQL directe.

**Incidència terminal:** `INCIDENT` es manté al journal. La recuperació manual nova és una *decisió pendent* (#1139) i requereix actor/rol, revisió bancària, evidència signada, lock/CAS, detecció de factura/CHARGE previs i registre d'operació abans de dissenyar cap endpoint. `Passar pagaments` és un front diferent, no una via implícita de replay de UC-052.

### 4.1. Fallada de projecció UC-047 després del commit — diferenciació obligatòria

Si apareix `UC047_WEB_SUMMARY_WRITER_NOT_READY` o un error de resums WEB, **no** confondre'l amb una fallada de cobrament. El codi del [processador postcommit](../../../sif/src/Service/RedsysLegacySyncingProcessor.php) ja ha invocat el handler econòmic quan comprova l'escriptor. Cal separar:

1. `SIF_UC047_WEB_WRITE_ENABLED` i l'estat de l'escriptor independent. **No activar el flag per poder passar el test**: el factory [Uc047LegacyWebWriterConnection](../../../sif/src/Database/Uc047LegacyWebWriterConnection.php) rebutja `production` i només admet `development/test/preproduction` amb BD i usuari diferenciats.
2. Evidències de `DS_ORDER` exacte, `UUID_FACTURA`, `UUID_PAYMENT`, assignacions i rastre del commit SIF **abans** de decidir sobre cap represa.
3. Identitat/completitud de la projecció WEB i de l'outbox. La fallada posterior no implica rollback del CHARGE ni autoritza una segona F1. Les recuperacions acadèmiques i de resums són propietat dels [UC-047](../UC-047/README.md) / [UC-053](../UC-053/README.md) i del handler de variant.
4. Si l'origen és `WITHDRAWN_COURSE_DEBT`, recordar que el handler només s'ha registrat quan `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`, i que treballa sobre una factura F1 original existent, amb snapshot i autorització propis. No tractar-lo com a venda ordinària de curs ni inferir que l'opció és activa.

**Contracte verificat estàticament:** [27 — flags i límit de transacció](27-contractes-api-cli-i-fronteres-2026-10-29.md). **Proves i flags d'entorn real:** NO EXECUTATS / NO VERIFICATS per aquesta PR.

## 5. Gates, execució de proves i evidències

Per cada prova o intervenció autoritzada posteriorment cal un registre amb: `timestamp`, entorn i servidor, SHA del paquet desplegat, versió PHP, versió/migracions de BD, `test_id` (CQ-01..CQ-22), tipus de fixture sintètica, ordre sintètic, resultat esperat, resultat observat, `PASS/FAIL/NO EXECUTAT/BLOQUEJAT`, logs sanitzats, operador/rol i issues d'incidència. Les dades i secrets bancaris no s'adjunten. **No traslladar PASS del blob antic a una release nova**.

Ordre de gates recomanat, **sense executar-los dins d'aquesta PR**: (a) paritat de manifest i dependències, (b) lint i runners sense BD, (c) preflight contra **`sif_test`** aïllada, (d) MySQL8 i dos workers reals amb dades sintètiques, (e) crash abans/després del commit, (f) callback HTTP sandbox, (g) variants CURS/PACK/GRUP i consumidors, (h) validació TEST/PRE i operativa de hosting/cron. Les [issues #1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135) i [#1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085) conserven aquestes validacions ajornades; **no obrir un segon front E2E competidor**.

## 6. Criteris per declarar GO/NO-GO

- **NO-GO** si no es pot acreditar esquema físic, lock/concurrència, identitat de cada rebut, zero duplicats F1/CHARGE en crash, resolució de dependències o paritat de package, o si es requereix una acció manual sense decisió aprovada.
- **No és GO** el resultat favorable d'una única CLI health/inspect/preflight, ni la fusió d'una PR ni la mera existència dels diagrames.
- **No és NO-GO de desenvolupament automàtic** que hi hagi proves físicament ajornades: desenvolupament, proves, verificació d'entorn i desplegament són dimensions diferents ([DEC-GOV-UC-DEV](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md)).
