# UC-054 — Reauditoria de paritat i recorregut executable (20/10/2026)

**Tall immutable de consulta:** main `2e896a69ed75921cf65d157b1264f8590341eec5`, font [#924](https://github.com/orgmeriemprismacat-del/verifactu/pull/924) `c034f93a19641e6efd4a215a75f6943739363d84`, integradora [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147) `384c722423a8ed010c1704bd5fe3fd680086b57d` **abans d'aquest addendum**. `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`; registre de decisions `fd9149ae82170c54cc174c7e6f7acbd4b96b0712`. **OPEN/DRAFT, NO MERGED, NO DESPLEGAT.**

## 1. Reconciliació efectiva, sense segon port competidor

- S'han comparat les llistes de fitxers canviats: **20/20 rutes de #924 estan incloses entre les 90 de #1147**. Els 20 blobs de la font es corresponen exactament amb els de la integradora al tall pinat; els detalls i SHA més rellevants figuren a l'evidència JSON germana.
- L'estratègia continua sent **un únic candidat integrador #1147**; no fusionar separadament #924. A main falta `sif/src/Service/AeatQueueOperationalAlerts.php`. A #1147 existeix (blob `e1f290136e8928edf46c903c0681d0cc4cf9fd2a`) i `sif/config/pay-domain-deployment.json` la declara: 968 SIF / 124 WEB / 676 WEB-runtime (blob `79c091920828b57bf8abb20568887ca0dbd646d1`). Main conserva 964 SIF sense aquesta classe; el manifest antic #924 (856 SIF) no s'ha de restaurar.
- Blobs principals idèntics entre les dues PR: política `e1f290136e8928edf46c903c0681d0cc4cf9fd2a`, mètriques `b31f3d26d35e59d8a092f059c22c2ac6cb8bcf66`, preflight CLI `a0374b1ca12b8f51f51ac845cc8eb34c1b9f2ec8`, API `596ba0a0fc0f4cf7bdc4d071623e184fe2345874`. **Integrat a la branca, no integrat a main.**
- Les 20 rutes inclouen 4 fonts PHP de diagnòstic/API, 3 fitxers de prova de contracte/integ., 4 runners offline, workflow, README, UML, criteri de HOLD i 5 evidències JSON. El fitxer nou de caracterització d'esgotament d'intents d'aquesta reauditoria no canvia cap runtime ni s'afegeix a CI.

## 2. Recorregut, persistència, errors i recuperació

| Etapa | Entrada i ruta real | Efecte, límit i error |
|---|---|---|
| Origen fiscal (UC-001 i emissors) | SIF emet `factura`, `factura_registres`, `fiscal_queue.PENDING` i hash immutable | UC-054 no emet ni renumera, no escriu cobraments |
| Gate CLI | `sif/scripts/run-aeat-worker.php` valida `--send-test`/`--send-production`, SIF_ENV, SIF_AEAT_MODE, endpoint, release i F3 | Fail-closed abans de SOAP; cap prova d'entorn acreditada |
| Diagnòstic separat | `sif/scripts/preflight-aeat-worker.php` i `sif/public/api/aeat/operations.php` | `MigrationRunner::inspect` SELECT, F3 exclòs, `AeatPreflight`, `FiscalQueueMetricsRepository::snapshot`, `AeatQueueOperationalAlerts`; sense claims, SOAP ni migracions |
| Serialització (UC-009) | `SerialWorker::runOnce` amb `GET_LOCK`, `aeat_worker_state`, primer `STATUS <> SENT ORDER BY ID` | `WORKER_BUSY`, `EMPTY`, `WAIT`, `HEAD_REQUIRES_REVIEW` o `FLOW_CONTROL_HOLD_REQUIRES_REVIEW`; no saltar capçal |
| Claim | `FiscalQueueRepository::claimNext` amb `FOR UPDATE`, CLAIM_TOKEN i ATTEMPTS | Només PENDING/RETRY vençut sota límit; capçal REVIEW/PROCESSING/DEAD_LETTER bloqueja |
| Transport i resultat | `FiscalQueueProcessor`, `AeatSubmissionAttemptRepository`, `FlowControlledTransport`, `SoapTransport`, custòdia d'evidència privada | Persistir intent abans de xarxa, sentinella HOLD durador i resposta correlacionada; timeout/incertesa no prova no-recepció |
| Completat | `FiscalQueueRepository::complete` grava `fiscal_queue.SENT`, XML/resposta a `factura_registres`, estat agregat i intents | `SENT` és transport local; ACCEPTED/REJECTED/ACCEPTED_WITH_ERRORS es llegeixen per separat; incidència quan correspon |
| Error tècnic acreditat | `fail` amb backoff i màxim intents | RETRY o DEAD_LETTER. Cap reemissió fiscal automàtica |
| Error remot incert o commit local fallit | `holdForReview`, incident, `AeatEvidenceReconciliationService` / `AeatReviewReconciliationService` | REVIEW, resposta/evidència ancorades, actor/rol; no segon SOAP de recuperació |
| Lock obsolet | `FiscalQueueProcessor::recoverStaleLocks`, `FiscalQueueRepository::recoverStaleLocks` | PROCESSING -> REVIEW i traça/intent UNCERTAIN; **mai PROCESSING -> RETRY automàtic** |
| Consumidor | `intranet/SifInternalAeatClient.php`, pàgina, bridge, JS del panell | #1147 té vista read-only i modal de queue_alerts/head; pàgina i bridge retenen **HTTP 503 incondicional**, no és panell actiu |
| Notificació | `IncidentRepository` i circuits UC-008/081; dependències de missatgeria | Creació de registre d'incidència identificada, però **no consta prova E2E d'entrega SMTP o notificació a l'operador** |

**Escenaris negatius acreditats per codi i tests offline:** REVIEW fins i tot amb due=0; capçal DEAD_LETTER per sota llindar; HOLD persistent `9999-12-31 23:59:59`; valors/counters o llindars invàlids fail-closed; stale locks del diagnòstic comparats amb `DATE_SUB(NOW(), INTERVAL ? SECOND)` de MySQL. Les lectures SELECT no formen snapshot transaccional: el worker és l'única autoritat de claim.

## 3. Procedència, original i codi-drive

| Fitxer o grup | Comparació i classificació |
|---|---|
| `sif/src/Aeat/SerialWorker.php`, `sif/src/Service/FiscalQueueProcessor.php`, `sif/src/Repository/FiscalQueueRepository.php`, `sif/src/Aeat/FlowControlledTransport.php` | **Ja consolidats en main** en el recorregut bàsic. No portar cap variant antiga; UC-077 és propietari de recuperació stale. |
| Política nova, mètriques, CLI, API, proves UC-054 i UML | **Pendents de promoció a main**, però **ja incorporats selectivament a #1147**; no un segon port. A `codi-drive`/`original` no consta el mateix nucli SIF modern com a origen d'execució. |
| `codi-drive/intranet-actual/SifInternalAeatClient.php` versus `intranet/SifInternalAeatClient.php` | **Substituït/endurit:** origen blob `c35d809407e77726e2b64aae0e55f109458c4719`, canònic/main i #1147 `f2f4923f4712184a82bd7f3a22aac42d89b4ebc5`. Conserva HMAC, restriccions d'entorn/URL i TLS estricte: diferència intencionada. |
| `codi-drive/intranet-actual/sif-registres-aeat.php` i `ajax/sif/sifAeat.php` | **Adaptats a #1147, pendents de promoció i activació autoritzada.** La pàgina/bridge de main i branca inicien amb 503. No copiar el codi-drive en bloc ni retirar 503. |
| `sif/config/pay-domain-deployment.json` | **Adaptat/pendent de promoció** des de #1147, respectant les 964 fonts SIF de main; **substitueix** el manifest antic de #924. Comprovar closure efectiva en release separat. |
| Missatgeria d'incidències i notificacions d'operador | **Pendent de determinar/verificar** la distribució real als consumidors d'intranet; no declarar-la integrada per l'existència d'una classe. |

**Històric conservat i no promocionat:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-054.md` (draft) i `documentacio-pendent-validacio/07-uml-integrat/uc-054-operar-cua-fiscal-respostes.md`. Les seves afirmacions sobre `PROCESSING -> RETRY` i SOAP només TEST queden **SUPERADES PARCIALMENT PER** el dossier i l'UML de #1147: el main actual fa `PROCESSING -> REVIEW` i disposa d'endpoint PROD amb release gate; no equival a producció activada. Respectar les decisions canòniques DEC-AEAT-F3-2026-10-04 i DEC-GOV-UC-DEV-2026-10-16-01.

## 4. Troballa nova caracteritzada: pressupost d'intents al capçal

**Fitxers propietat del front existent #1147 / #924, sense correcció competidora:** `sif/src/Service/AeatQueueOperationalAlerts.php`, `sif/scripts/preflight-aeat-worker.php`, `sif/public/api/aeat/operations.php`. Contrast amb `sif/src/Aeat/SerialWorker.php::runOnce()` de main, blob `e909da264a039b3a75da8f39d1af03299cd16080`.

Amb capçal `PENDING` o `RETRY`, `ATTEMPTS=3`, `due=1`, cap REVIEW/DEAD_LETTER/HOLD, llindars per defecte, la política pura retorna **alertes buides**. Però el worker, amb `maxAttempts=3`, converteix el mateix capçal a `DEAD_LETTER` i obre incidència **sense enviar-lo**. És un desajust de semàntica entre la lectura `ready_to_send` i el gate real; el preflight ja adverteix que readiness no garanteix enviament immediat, de manera que cal confirmar el criteri operatiu abans de canviar-lo.

**Prova reproduïble no destructiva:** `php sif/tests/run-uc054-attempt-budget-gap-no-db.php` imprimeix `[KNOWN_GAP]` per PENDING i RETRY i `[PASS]` per REVIEW; exit 0 vol dir **troballa reproduïda, NO bug corregit ni GO**. El test no s'incorpora als workflows. Per corregir-ho en el front integrador cal propagar un llindar d'intents coherent amb configuració real, decidir si representa alerta de readiness o només informativa i afegir contracte CLI/API, sense canviar `SerialWorker` ni obrir retries. Aquesta revisió **no pressuposa aprovat cap canvi de política**.

**Dependència UC-077 ja oberta:** `FiscalQueueProcessor::recoverStaleLocks()` encara calcula `$lockedBefore` amb rellotge PHP mentre `LOCKED_AT` s'escriu amb MySQL NOW. Defecte i prova MySQL associats a [#922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922), sense segon fix des d'aquí. Contràriament, `FiscalQueueMetricsRepository` de #1147 **ja té** diagnòstic sanejat per DB clock; no repetir el port.

## 5. Execució real, límits i decisions

- **PASS offline amb blobs Git exactes:** PHP 8.4.24 `run-uc054-queue-alerts-pure.php` **45/45**, `run-uc054-queue-head-no-db.php` **6/6** amb PDO sintètic, Node 22.16.0 `run-uc054-release-manifest-no-db.cjs --self-test` **5/5**; suma **56/56**, exit 0. PHP lint de 5 fonts reproduïdes i node --check PASS. Test nou de caracterització: 2 casos **KNOWN_GAP** + 1 control REVIEW PASS, PHP lint PASS.
- **Revisió estàtica:** llistes 20/20 i blobs, `AGENTS.md`, protocol de decisions, dossier/fitxa històrica, política, consumidors, worker i manifests; això no és execució de tot el repositori.
- **NO EXECUTAT:** runner PHP complet de vuit contractes sobre checkout íntegre, `run-uc009-tests.php`, MySQL/locks/concurrència/dues sessions, HTTP/HMAC/RBAC/CSRF, UI/navegador, AEAT TEST/PROD, SMTP, release real, hosting PRE/PROD, canvis DDL o flags. Les incidències històriques d'Actions amb `steps=[]` no són PASS ni prova de fallada funcional del codi; CI d'aquest nou HEAD no està qualificat.
- **PENDENT DE RATIFICACIÓ:** `PROP-UC054-QUEUE-HEAD-2026-10-18-01` per DEAD_LETTER fora del capçal, i criteri d'intents esgotats del preflight. Les decisions no s'infereixen d'una PR draft. Dependències #1147 (integració), #922 UC-077 (recuperació), #995/#975/#877 (accés/UI), #1026 (reconciliació), #979 (runner MySQL), #864 (incidències), #723 (compliance).
- **Estat independent:** DOCUMENTAT = sí en #1147; DESENVOLUPAT = parcial en main, consolidat candidat en #1147; PROVAT = només els offline atribuïts a SHA; VERIFICAT ENTORN = no; DESPLEGAT = no. **NO-GO PRE/PROD**. No merge, FTP, migracions, flags, secrets o SOAP executats.

**Evidència d'aquesta passada:** [manifest JSON 20/10](../../05-proves-i-evidencies/UC-054/2026-10-20-reauditoria-offline.json). El dossier anterior i les proves del 18/10 es conserven com a història, amb els seus SHA particulars.

## Superació posterior del defecte d'intents — 20/10/2026

La caracterització de `KNOWN_GAP` descrita en aquesta fotografia és **SUPERADA PER** [`2026-10-20-correccio-pressupost-intents.md`](2026-10-20-correccio-pressupost-intents.md), que corregeix el preflight CLI/API a **#1147** i conserva el codi fiscal serial. El runner `sif/tests/run-uc054-attempt-budget-gap-no-db.php` s'ha convertit en regressió positiva (9/9 PASS), no és un permís d'enviament. L'històric queda intacte.
