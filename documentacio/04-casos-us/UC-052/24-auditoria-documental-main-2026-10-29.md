# UC-052 — auditoria documental i traçabilitat al main (29/10/2026)

**Tipus:** auditoria/consolidació documental; cap canvi funcional.  
**Repositori:** `orgmeriemprismacat-del/verifactu`.  
**SHA fixat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.  
**Abast:** cua de notificacions Redsys, claim, reaper, reintents, incidents, diagnòstic i manifest PAY. **No** certifica vendes per variant ni funcionament real del hosting.  
**Estats independents:** codi base a main; proves antigues limitades a SHA/fixtures; MySQL8, Redsys HTTP, TEST/PRE, paquet físic i desplegament **NO VERIFICATS** en aquesta auditoria. No s'han executat noves proves ni migracions.

## 1. Fonts de veritat, precedència i decisions

Llegir [AGENTS.md](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-GOV-UC-DEV](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md) i [criteri de classificació documental](../../00-governanca-documental/README.md). El dossier canònic [UC-052/README.md](README.md) conserva fotografies històriques datades: la nota superior postmerge 18/10 preval sobre frases antigues només per als fets contrastats.

PR **fusionades** (estat comprovat a GitHub): [#919](https://github.com/orgmeriemprismacat-del/verifactu/pull/919) diagnòstic (merge `e0e3a7e4`), [#994](https://github.com/orgmeriemprismacat-del/verifactu/pull/994) contracte terminal (`523c4583`), [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) RELEASE_LOCK (`2d963806`), [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968) receptor UC-051 (`bdc13ab8`), [#1042](https://github.com/orgmeriemprismacat-del/verifactu/pull/1042) preflight/gate (`05c581e1`) i [#1157](https://github.com/orgmeriemprismacat-del/verifactu/pull/1157) nota postmerge (`2d5d1005`). [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), integració de GRUP UC-016, **continua oberta i no fusionada** al tall revisat. No s'assumeix el seu codi com a main.

**Decisió oberta:** [issue #1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139). No hi ha autorització de replay manual de `INCIDENT`, segon CHARGE, nova factura, botó o UPDATE directe sobre la cua. Resoldre una incidència de panell **no** és reencuar. La futura pantalla «Passar pagaments» té un altre front ([#1233](https://github.com/orgmeriemprismacat-del/verifactu/issues/1233)); les seves PR no s'incorporen a UC-052 per inferència.

## 2. Contracte funcional actual (comparat amb codi)

**Identificador i objectiu:** UC-052 — *Operar la cua Redsys*. Consumir de forma controlada una notificació **ja validada**, preservar una única execució lògica de liquidació per ordre i donar diagnòstic segur de la cua.

**Actors i sistemes:** Redsys (emissor de notificació), endpoint SIF receptor, repositoris d'intenció/custòdia/notificació, worker privat PAY, handler de la variant (CURS/PACK/GRUP/REGAL/USOC segons registre i desplegament, més `WITHDRAWN_COURSE_DEBT` únicament sota flag), operador tècnic de CLI i sistema d'incidències. WEB i la intranet només intervenen a les UCs productores/consumidores, no tenen autoritat per reencuar `INCIDENT`.

**Precondicions:** ordre `DS_ORDER` exacte; callback autenticat i coherent amb intenció vigent, import, divisa i terminal; custòdia de rebut signat; bases i índexs necessaris disponibles; identitat de worker no buida; permisos/flag de producció habilitats quan correspongui. Un retorn del navegador no és prova bancària.

**Flux principal:** (1) `POST /api/redsys/callback.php` comprova l'envelope i la signatura; (2) sota exclusió per `DS_ORDER` preserva evidència signada; (3) `RedsysCallbackService` persisteix notificació i un job per notificació `VALIDATED`; (4) el worker recupera claims realment caducats i reclama `QUEUED/RETRY` amb `FOR UPDATE`, `LOCKED_BY`, `ATTEMPTS` i commit del claim; (5) abans de qualsevol efecte comprova claim i `assertWorkerMaySettle` sota lock per ordre; (6) el dispatcher revalida snapshot i delega al handler; (7) només un resultat `ok=true` amb `uuid_factura`, `uuid_payment` i classificació terminal compatible permet `PROCESSED`; (8) efectes postcommit (projecció, correus, documents, AEAT) segueixen els seus propis circuits i no es dedueixen de `PROCESSED`.

**Alternatives i errors:** KO bancari: `ERROR` de notificació sense job automàtic; dades contradictòries, revocació, intent no elegible, rebut ambigu: `REVIEW`/aturada segura segons el component receptor; no hi ha liquidació implícita. Error tècnic de worker: `RETRY` amb 1/5/15/60 minuts segons intent. Error funcional `409/422` o màxim d'intents (configurat a 5 a la CLI): `INCIDENT` i obertura atòmica del journal `OPEN`. Claim superat: `StaleRedsysJobClaimException`, cap transició del propietari antic. Error de `RELEASE_LOCK` després de terminal: conservar `PROCESSED`, no retrocedir a `RETRY`. Crash postcommit: reconciliar identitats i efectes existents abans de repetir de forma idempotent; **no acreditar E2E sense prova**.

**Dades d'entrada:** `DS_ORDER`, `UUID_INTENT`, `NOTIFICATION_ID`, `SOURCE_TYPE`, `SOURCE_ID`, snapshot immutable, timestamps, estat de custòdia, import/divisa/terminal, `worker-id` i opcionalment `--ds-order`/ `--limit`.  
**Sortides:** estats `QUEUED`, `PROCESSING`, `RETRY`, `PROCESSED`, `INCIDENT`, `RESULT_JSON`, UUID factura/cobrament, timestamps i errors sanitzats. Les CLI de consulta retornen `ok` com a resultat de consulta, **no** com a confirmació econòmica.

**Regles de negoci i postcondicions:** un mateix `DS_ORDER` no genera nova venda per reentrada equivalent; `NOTIFICATION_ID` únic al job; el processement preserva files terminals; cap refund, rectificativa, anul·lació fiscal o nou registre AEAT pel simple reintent de cua. Tot efecte fiscal derivat és responsabilitat dels serveis d'emissió i de la variant; el worker no altera factures històriques directament.

**Seguretat i límits:** CLI privada abans de carregar configuració, `--worker-id` obligatori, `--limit` d'1 a 100, `--ds-order` alfanumèric de 4 a 40 caràcters; refusar opcions duplicades/desconegudes. En producció el worker exigeix `SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1`. Diagnòstics de només lectura, SQL preparat, dades mínimes i codis d'error neutres; no incloure PAN, secrets, callbacks signats ni `SNAPSHOT_JSON` a la sortida. La disponibilitat efectiva de rol/cron/flags al hosting resta **NO VERIFICABLE**.

**Casos límit d'acceptació:** duplicat exacte, contradicció signada, ordre absent o amb només canvi de caixa, intent revocat, resposta denegada, claim caducat amb A encara viu, dos workers simultanis, error abans/després de commit econòmic i abans/després de `PROCESSED`, PDF/AEAT/projecció pendents. Els criteris existeixen, però no tots disposen de prova física executada.

## 3. Inventari executable, contractes i persistència

| Component a main | Responsabilitat verificada |
| --- | --- |
| [Receptor POST](../../../sif/public/api/redsys/callback.php) | Validació envelope/MAC i derivació segura a custòdia i servei |
| [RedsysCallbackService](../../../sif/src/Service/RedsysCallbackService.php) | Validació de negoci, notificació i enqueue |
| [RedsysSignedCallbackEvidenceRepository](../../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php) | Rebut signat, `REVIEW`, guard pre-settlement i revocació |
| [RedsysCallbackQueueRepository](../../../sif/src/Repository/RedsysCallbackQueueRepository.php) | Claim, `FOR UPDATE`, fencing, reaper, terminals |
| [RedsysCallbackWorker](../../../sif/src/Service/RedsysCallbackWorker.php) | Lock d'ordre, resultat, retry, incidència+journal |
| [RedsysCallbackDispatcher](../../../sif/src/Service/RedsysCallbackDispatcher.php) | Selecció de handler i snapshot |
| [RedsysLegacySyncingProcessor](../../../sif/src/Service/RedsysLegacySyncingProcessor.php) | Frontera de projecció posterior al commit per variant |
| [CLI worker](../../../sif/scripts/process-redsys-callback-queue.php) | Execució privada i resultat sanitzat |
| [CLI health](../../../sif/scripts/verify-redsys-callback-queue-health.php) | Observabilitat agregada, read-only |
| [CLI inspect](../../../sif/scripts/inspect-redsys-callback-queue.php) | Inspecció limitada d'un `DS_ORDER` exacte; no replay |
| [CLI preflight](../../../sif/scripts/preflight-redsys-callback-queue.php) | 6 taules exactes, columnes/índexs/FK; lectura d'`information_schema` |
| [Manifest PAY](../../../sif/config/pay-domain-deployment.json) | Conté les 4 CLI i la migració de revocació; build físic no acreditat |

**Contracte HTTP:** receptor `POST` exclusiu (mètode diferent: 405); no és API pública per operar la cua. La consulta operativa disponible és **CLI** i no exposa una ruta HTTP nova per reencuar.

**Esquema i migracions — fitxers versionats, no aplicació física demostrada:** [intenció](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), [cua](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql), [enduriment notificacions](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql), [custòdia signada](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql), [revocació](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql), [lifecycle incidències](../../../sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql). Claus importants: `UNIQUE DS_ORDER` a intenció/notificació, `UNIQUE(DS_ORDER,PAYLOAD_HASH)` al rebut signat, `UNIQUE NOTIFICATION_ID` al job, `INDEX(STATUS,AVAILABLE_AT)` i dues FK de job. `errors_verifactu` i journal d'incidència són suport d'operació. `payment_transaction`, `payment_allocation`, `factura`, `factura_registres` i `fiscal_queue` són efectes **delegats**, no estat propi d'aquesta cua.

**Transaccions:** claim amb commit abans del handler; transició de `INCIDENT` i journal en una transacció; liquidació fiscal del handler i projeccions postcommit no constitueixen una sola transacció distribuïda WEB/SIF. Recuperació: fer reconciliació, mai afirmar rollback de cobrament per un error posterior.

**Dependències opcionals corroborades en el worker:** el handler `WITHDRAWN_COURSE_DEBT` només es registra quan `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`, i no emet una F1 nova sinó que cobra una factura original existent amb precondicions de la baixa. La projecció addicional UC-047 s'activa exclusivament amb `SIF_UC047_WEB_WRITE_ENABLED=1` i exigeix un escriptor WEB separat; [`Uc047LegacyWebWriterConnection`](../../../sif/src/Database/Uc047LegacyWebWriterConnection.php) rebutja `production` i només permet development/test/preproduction. Si falla el writer després del commit, **no** és rollback del CHARGE. Vegeu [27 — contractes](27-contractes-api-cli-i-fronteres-2026-10-29.md) i [28 — recuperació](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md); cap flag ha estat verificat al hosting.

## 4. Requisits fiscals aplicables i fonts

**Classificació UC-052: impacte fiscal INDIRECTE.** L'execució d'una notificació pot provocar que els serveis dels altres casos emetin factures o apliquin cobrament; UC-052 governa la cua, no la numeració fiscal, emissió, hash, XML, PDF/QR ni la comunicació AEAT. Per aquests requisits, referenciar els dossiers [UC-003](../UC-003/README.md), [UC-051](../UC-051/README.md), [UC-008](../UC-008/README.md), [UC-054](../UC-054/README.md) i la documentació fiscal transversal; no duplicar un SIF dins de cada UC.

- **Norma exigible al sistema global:** [RD 1007/2023, art. 8 i següents](https://www.boe.es/eli/es/rd/2023/12/05/1007), integritat, inalterabilitat, traçabilitat i conservació de registres de facturació; [Ordre HAC/1177/2024](https://boe.es/buscar/act.php?id=BOE-A-2024-22138), especificacions i declaració responsable per sistema/versió. La pròpia cua d'operacions Redsys no és el registre fiscal AEAT.
- **Mode:** segons [AEAT, modalitats de compliment](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html), els controls de remissió VERI*FACTU i de NO VERI*FACTU són diferents. El registre reglamentari d'esdeveniments de l'art. 8.3 és exigible al **NO VERI*FACTU**, no s'ha de confondre amb el journal intern de worker ([FAQ AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html?faqId=f00777fe52572910VgnVCM100000dc381e0aRCRD)).
- **Declaració responsable:** obligació del **SIF global i la seva versió**, no una declaració per UC; [AEAT — certificació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/certificacion-sistemas-informaticos_.html). L'existència/vigència/signatura definitiva per a una versió desplegada no queda acreditada per aquesta revisió.
**Declaració responsable general contrastada a GitHub:** [esborrany SIF PrisMa](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) identifica la **versió candidata 1.0.0** i diu expressament **BORRADOR / NO SUSCRIBIR TODAVÍA**; [índex de compliment](../../00-governanca-documental/02-compliment-fiscal.md) també el classifica com a no signable. És la font general compartida a vincular amb UC-052, **no** una declaració independent per a la cua, ni prova de versió instal·lada/conformitat. El [dossier de sistema històric](../../../documentacio-pendent-validacio/01-compliment-aeat/documentacio-sif-aeat.md) encara recull un calendari legal datat 16/09/2026: qualsevol termini normatiu que s'hi citi ha de revalidar-se contra BOE/AEAT abans d'usar-lo com a estat vigent.

- **Decisions internes / recomanacions:** fencing `LOCKED_BY+ATTEMPTS`, cinc intents CLI, reaper 15 min, diagnòstics i matriu UML són enginyeria del projecte, no requisits reglamentaris AEAT amb aquests noms. L'existència de `PROCESSED` no prova acceptació AEAT ni PDF READY.

## 5. Matriu requisit → document → UML → codi → prova → estat

| Requisit | Documentació | UML | Codi / SQL | Prova / evidència | Estat al tall |
| --- | --- | --- | --- | --- | --- |
| Delimitar UC-052 i actors | README i aquest dossier | [UML 25](25-uml-actual-main-2026-10-29.md) | worker/CLI | Revisió estàtica | Documentat; prova d'entorn NO |
| Entrada signada i intenció | UC-051/003 | Seqüència README | callback, EvidenceRepo, Service | RedsysCallbackTest / RedsysSignedCallbackEvidenceTest | Codi main; E2E pendent |
| Una notificació, un job | README, migracions | ER UML 25 | QueueRepo, UNIQUE NOTIFICATION_ID | RedsysAsyncFlowTest i DDL | Codi main; BD aplicada no verificada |
| Claim i concurrència | README, dossier 17/10 | Estats UML 25 | FOR UPDATE + `LOCKED_BY/ATTEMPTS` | RedsysCallbackWorkerTest / RedsysIngressRecoveryTest | Codi main; MySQL concurrent pendent |
| Revocació / `REVIEW` | UC-051, #1042 | Seqüència README | assertWorkerMaySettle + migració | 15/15 comprovacions estàtiques antigues | PHP nou / MySQL no acreditats |
| Terminal i resultat | UC-003 20/21/23 | Estats UML 25 | WorkerResultClassifier, Worker | UC-003 runners no-DB | Codi main; proves per SHA anteriors |
| Retry / `INCIDENT` | README, #1139 | Activitat README, estats UML 25 | Worker, IncidentRepository | RedsysCallbackWorkerTest / IncidentOpenJournalAtomicTest | Codi main; proves físiques pendents |
| Diagnòstics privats | README, #919 | Components README | health / inspect / preflight | 48 casos sintètics històrics | Main; cap execució nova |
| Configuració i release | #1042 i manifest | No es requereix desplegament específic | JSON PAY, 4 CLI | run-uc052-release-manifest-contract | Main; bundle real pendent |
| Replay manual INCIDENT | #1139 pendent | Explicitament exclòs | **Cap executor autoritzat** | Criteris eventuals, NO executats | **PENDENT DE DECISIÓ** |
| No duplicar fiscalitat | UC-003/008/054 + norma | Seqüència README | handlers → Invoice/Payment SIF | Tests de variants, no acreditats aquí | Risc transversal / no GO |
| Històric, QR, AEAT, PDF | Docs transversals | Fora del perímetre específic | Cues de serveis propis | Validació global pendent | No atribuir cobertura a UC-052 |

**Matriu detallada d'acceptació:** [26-matriu-acceptacio-proves-2026-10-29.md](26-matriu-acceptacio-proves-2026-10-29.md) defineix 24 escenaris amb precondició, efecte esperat, component, prova candidata i estat de verificació; cap PASS nou inferit.

**Proves inventariades, NO executades ara:** `sif/tests/run-uc052-health-cli-no-db.php`, `run-uc052-inspect-cli-no-db.php`, `run-uc052-health-config-error-no-db.php`, `run-uc052-worker-cli-errors-no-db.php`, `run-uc052-preflight-exact-tables-no-db.php`, `run-uc052-release-manifest-contract.php`, `run-uc052-release-manifest-no-db.php` i [workflow UC-052](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml). Històric de [15/15 checks estàtics](evidencia-indexos-identitat-2026-10-18.json); el runner PHP preflight de **38 casos preparats** no acreditava execució nativa al blob nou. CI amb `steps=[]` **no** és prova de fallada funcional. [#1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135) conserva l'E2E TEST/PRE pendent.

## 6. Incoherències trobades i resolució documental

1. [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-052-operar-cua-redsys.md) afirma que les marques terminals no comparen `LOCKED_BY`/generació i que la incidència no té commit atòmic. **DESACTUALITZAT**: a main `markProcessed/markRetry/markIncident` comparen `STATUS`, `LOCKED_BY`, `ATTEMPTS`, i `moveToIncident` registra el journal en transacció. No modificar l'històric; nou [UML vigent](25-uml-actual-main-2026-10-29.md).
2. [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md) és `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW / NOT_COMPLETE` i barreja control de pagaments general amb la cua específica. **PARCIAL/DESACTUALITZAT**; aquest contracte explicita el perímetre.
3. Les notes antigues del [README](README.md) i del [dossier 17/10](postmerge-revalidacio-gate-release-2026-10-17.md) situen #919/#994/#1042 com a pendents, però els merges GitHub són reals. Conservar com a fotografies, citar la nota postmerge 18/10.
4. L'evidència JSON de 18/10 de #1042 té `merged_to_main=false` perquè descriu la **branca abans del merge**. El merge posterior #1042 i la PR #1157 prevalen; no editar el JSON antic.
5. No hi ha evidència actual de migracions aplicades, configuració cron/flags efectiva, execució PHP actual, MySQL real ni conciliació bancària post-crash; **NO VERIFICABLE**, no declarar defecte de codi per simple absència de test.
6. #976 té codi GRUP no integrat; no extrapolar-ne la cobertura ni substituir el manifest de main.
7. Replay manual `INCIDENT` és decisió pendent #1139; no «completar documentació» inventant una funcionalitat.
8. **Criteri CQ-13 precisat**: la prova de recuperació després d'un commit econòmic és `ReviewedCourseReceiptSettlementTest::testFailureAfterCommitRecoversWithPersistedReceipt`, complementada pels tests del reaper; no atribuïm aquesta cobertura específicament a `RedsysCourseSettlementHandlerTest` només perquè existeixi. La [matriu 26](26-matriu-acceptacio-proves-2026-10-29.md) ha estat corregida.
9. **Dos variants condicionats no inventariats anteriorment:** l'opt-in UC-047 i el handler `WITHDRAWN_COURSE_DEBT` s'han delimitat com a **CQ-23 i CQ-24**, amb cobertura i flags pendents de verificar. No presentar-los com a operatius simplement perquè el PHP els pot registrar.
10. **CI UC-052 parcial**: els 19 fitxers de test citats existeixen a main, però [el workflow dedicat](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml) només invoca sis runners no-DB; no inclou `run-uc052-worker-cli-errors-no-db.php`. És un seguiment per al front de proves/CI, no una prova de comportament funcional defectuós ni un canvi autoritzat en aquesta PR.

## 7. Cobertura i criteri de tancament

**Complements d'aquesta consolidació (PR #1418):** [27 — contractes API/CLI i transaccions](27-contractes-api-cli-i-fronteres-2026-10-29.md), [28 — operació i recuperació segura](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md), [29 — frontera legal SIF i matriu normativa](29-frontera-verifactu-i-matriu-compliment-2026-10-29.md), i [30 — verificació documental i límits](30-control-qualitat-documental-i-tancament-2026-10-29.md). Són documents de la **branca** mentre no es fusioni la PR; aquesta incorporació **no canvia** la cobertura integrada calculada a l'auditoria de main, ni executa cap prova de les matrius. La revisió de fitxers ha aclarit que `inspect-redsys-callback-queue.php` és read-only **sobre cua i cobrament**, però executa `PaymentCliReportAudit::start` i pot escriure una traça d'auditoria a `payment_action_event`: no classificar-la com a zero escriptures.


**Mesura prèvia d'aquest tall (14 unitats documentals definides en aquesta auditoria):** 7 coherents i completes (identitat/actors; flux principal; errors i alternatives; regles/estats; components; model SQL; UML classe/seqüència/activitat compartits), 6 parcials (pre/postcondicions i casos límit; API/CLI; permisos; matriu de proves; evidències i release; frontera fiscal transversal) i 1 desactualitzada (UML de casos/estats/dades vigent absent i versió històrica contradictòria). **Cobertura a main abans d'aquesta PR: 7/14 = 50%**, sobre unitats documentals i consistència, **no** percentatge de desenvolupament ni d'execució de proves.

**Dossier i UML nous:** preparen el tractament documental de les set unitats deficients sense declarar com a executades les proves pendents. Una PR oberta **no** augmenta la cobertura integrada a main. La integritat documental s'ha de recalcular després del merge, revisant canvis concurrents. **Estat ara: DOCUMENTACIÓ PREPARADA EN BRANCA, pendent integració; VALIDACIÓ FUNCIONAL/GO NO ACREDITATS.**

**UML necessari:** cas d'ús, activitat, seqüència, estat, components/classes i ER. Reutilitzar els 3 diagrames actuals del README; els 3 pendents es fixen a [UML 25](25-uml-actual-main-2026-10-29.md). No cal desplegament UML propi perquè la UC no incorpora infraestructura exclusiva diferent del PAY general.

**Criteri de sortida:** verificar que PR documental modifica només docs nous i no altera runtime; revisar fitxes i diagrames quan hi hagi canvis funcionals; mantenir #1139 obert fins a decisió, #1135/#1085 per validació i #976 per GRUP. **Cap merge automàtic; cap desplegament.**
