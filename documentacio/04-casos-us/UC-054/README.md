# UC-054 — Operar la cua fiscal i tractar les respostes AEAT

**Tall d'auditoria:** 2026-10-15 · **main consultat:** `6f72def5b5b638e0582733a174190da7717bd9c6`  
**Estat:** AUDITADA PARCIALMENT / CORRECCIÓ EN BRANCA / **NO-GO PRE I PROD**. Ni el dossier ni les proves offline acrediten enviament real a l'AEAT, hosting ni cutover.

## Regla i límit funcional vigents

- UC-001 i els emissors fiscals creen factura, registre immutable, petjada i tasca de `fiscal_queue` dins de la seva transacció. UC-054 **no crea ni renumera** factures, no registra cobraments i no repara una resposta remota reemetent a cegues.
- UC-009 cobreix la remissió individual; UC-054, l'operació i seguiment de la cua; UC-077, la gestió de reintents, enviaments i `DEAD_LETTER`. UC-008/081 gestionen incidències; UC-030/031/005 només s'invoquen després d'una classificació fiscal separada.
- `SENT` vol dir finalització local de la tasca de transport: **no** implica `ACCEPTED`. Llegir també `factura_registres.ESTAT_AEAT` i la resposta persistent (`ACCEPTED`, `ACCEPTED_WITH_ERRORS`, `REJECTED`).
- `REVIEW` reté el job sense autoreenviament; un capçal en `REVIEW`, `PROCESSING` o `DEAD_LETTER` impedeix saltar-lo en l'ordre fiscal. Un timeout, una caiguda o una resposta pendent de commit **no demostren** que l'AEAT no hagi rebut la petició.
- El preflight CLI ha d'informar `AEAT_REVIEW_REQUIRED` i marcar `ready_to_send=false` si existeix qualsevol `REVIEW`; és una **alerta operativa conservadora**, no una autorització de reintent ni una modificació del worker. `AeatPreflight::check` continua comprovant prerequisits locals, no acceptació remota.

## Traça real a main (SHA indicat)

1. **Creació i persistència:** emissor SIF → `factura_registres` + `fiscal_queue.PENDING` amb payload congelat, claus de factura i `fiscal_order`; la traça de l'operació d'origen és separada de la remissió.
2. **Operació CLI:** `sif/scripts/preflight-aeat-worker.php` comprova esquema amb `MigrationRunner::inspect` (sense migrar), política fiscal F3, configuració i mètriques `FiscalQueueMetricsRepository`. `run-aeat-worker.php` requereix `--send-test` o `--send-production`, combinació d'entorn/mode i gate de release per al destí productiu.
3. **Serialització i claim:** `Aeat\SerialWorker` obté `GET_LOCK` per BD i comprova el primer job no `SENT`. `FiscalQueueRepository::claimNext` utilitza `FOR UPDATE`, `CLAIM_TOKEN` i increment d'`ATTEMPTS`; no avança davant un capçal retingut ni davant un `RETRY` no vençut.
4. **Comprovació prèvia al transport:** `FiscalQueueProcessor` compara cua i registre fiscal immutable i recalcula la petjada; comprova la dependència AEAT de la rectificativa. Integritat fallida → quarantena i incidència, mai enviament.
5. **Intent, transport i prova:** `AeatSubmissionAttemptRepository::begin` fixa intent/evidència abans de xarxa; `SoapTransport` usa certificat, XML, evidència privada i parseig de la resposta correlacionada. L'endpoint productiu existeix **amb gate explícit**; això no acredita activació ni prova de transport real.
6. **Completat:** `FiscalQueueRepository::complete` verifica el token de claim, posa la cua en `SENT`, grava XML i resposta a `factura_registres` pel parell `UUID_FACTURA + FISCAL_ORDER` i actualitza l'estat-resum de `factura`. Respostes no acceptades/amb errors poden generar `AEAT_REVIEW` sense transformar-se en retry automàtic.
7. **Errors:** fallada tècnica acreditadament recuperable → `RETRY` amb backoff o `DEAD_LETTER` en esgotar intents. Resultat remot incert, evidència inconsistent, commit local fallit o dependència fiscal no validada → `REVIEW` i incidència. `recoverStaleLocks` passa `PROCESSING` caducat a `REVIEW`, amb traça, no a `RETRY`.
8. **Conciliació:** `AeatReviewReconciliationService` reconcilia un resultat terminal ja ancorat; `AeatEvidenceReconciliationService` valida parell privat de petició/resposta i hash independent abans de resoldre un `UNCERTAIN`. No s'ha acreditat una consulta genèrica d'estat remot que autoritzi autoreintentar qualsevol resposta incerta.
9. **Lectura i control:** `sif/public/api/aeat/operations.php` exposa `summary/list/detail/preflight/reconcile/reconcile_evidence` amb autenticació HMAC i permisos de lectura/conciliació separats. `intranet/SifInternalAeatClient.php` és consumidor; **la pantalla canònica `intranet/sif-registres-aeat.php` retorna 503 intencionadament** i no és un panell actiu.

## Contrast de procedència i classificació del lot

| Fitxer o família | Estat al tall | Contrast / acció |
| --- | --- | --- |
| `sif/src/Aeat/SerialWorker.php`, `sif/src/Service/FiscalQueueProcessor.php`, `sif/src/Repository/FiscalQueueRepository.php` | **Ja consolidat** a main | Serialització, fencing, `REVIEW` i incidències; no restaurar comportament antic |
| `sif/src/Repository/AeatSubmissionAttemptRepository.php`, `sif/src/Service/AeatReviewReconciliationService.php`, `sif/src/Service/AeatEvidenceReconciliationService.php` | **Ja consolidat** a main | Historial durable i reconciliació protegida; no confondre amb verificació externa executada |
| `sif/src/Repository/FiscalQueueMetricsRepository.php`, `sif/src/Repository/AeatOperationsReadRepository.php`, `sif/public/api/aeat/operations.php` | **Ja consolidat** a main | Mètriques/lectura i accions restringides; permisos d'entorn no verificats |
| `sif/scripts/preflight-aeat-worker.php` | **Adaptat en aquesta branca** | Alertar `REVIEW` i impedir preflight verd amb retenció fiscal |
| `sif/src/Service/AeatQueueOperationalAlerts.php`, `sif/tests/run-uc054-queue-alerts-pure.php`, prova de contracte del script | **Nous/adaptats en aquesta branca** | Política d'alertes pura i regressions sense BD/AEAT |
| `intranet/SifInternalAeatClient.php` vs. `codi-drive/intranet-actual/SifInternalAeatClient.php` | **Substituït per versió endurida de main** | Main exigeix secret mínim i frontera URL/entorn/TLS més estricta; no sobreescriure amb l'origen |
| `intranet/sif-registres-aeat.php` vs. `codi-drive/intranet-actual/sif-registres-aeat.php` | **Candidat no activat; promoció ajornada** | La diferència principal és el 503 protector inicial a main. No retirar-lo sense aprovació |
| `original/intranet/`, `codi-drive/pay-prisma-cat-canvis-verifactu/` | **Sense equivalent verificat de worker fiscal canònic; altres fitxers pendents de determinar** | Fonts històriques de contrast, no un worker SIF promocionable en bloc |
| Fitxa `uc-054.md`, UML `uc-054-operar-cua-fiscal-respostes.md` i `uc-077-operar-enviament-aeat-retry-dead-letter.md` històrics | **Parcialment superats** | Mantenir l'històric; veure la precisió de vigència següent |

### Vigència i SUPERADA PER

Les afirmacions antigues «un lock obsolet torna automàticament a `RETRY`», «`SoapTransport` només pot usar TEST» i «no existeix historial persistent per intent» estan **SUPERADES PER** el codi verificat al baseline: `FiscalQueueRepository::recoverStaleLocks`, `SoapTransport` amb `AeatReleaseGate` i `AeatSubmissionAttemptRepository`/serveis de reconciliació. No implica que el destí de producció estigui autoritzat. Es preserven les fitxes/UML originals, sense promoció documental automàtica.

## Proves i límits de verificació

**Execució real al tall:** PHP 8.4.24 CLI, font i runner reproduïts localment i contrastats amb els **Git blob SHA exactes de la branca** (`501e24078e7c695eb0543430e4b481ad2055c2a6` i `dffa1fdd6f5482605f545abd75188618c00a638f`). `php -l` **PASS 4/4** (política, runner, script preflight i prova de contracte, amb blobs iguals a GitHub). `php sif/tests/run-uc054-queue-alerts-pure.php` **PASS 5/5**. `AeatWorkerPreflightScriptTest::testPreflightReportsReadinessMetricsAndAlertsWithoutSending` **PASS** executat aïlladament amb els blobs canònics de la prova, script, política i helper Assert (SHA contrastats). **No executats:** segon mètode d'aquesta classe, runner integrat `run-uc009-tests.php`, DB/MySQL, xarxa AEAT, host, UI/rols reals ni concurrència. L'execució aïllada no certifica el repositori complet ni l'entorn.

**CI de PR #924 (SHA `876cdbd8f06ebb3d67ab2aefb83ca089f095610b`): FAIL / no evidència de proves de codi executades.** GitHub marca 11 checks com a `failure`, inclosos `uc009-aeat` i `sif-tests`. Els jobs consultats retornen **zero passos**, i la descàrrega de logs respon `BlobNotFound` (404). Un check similar de `main` (`uc014-tests` al mateix baseline) també consta `failure`. Això no permet concloure que la correcció PHP hagi fallat ni afirmar que tota la suite passi. **Bloqueig d'infraestructura/execució pendent de diagnòstic**, sense rerun ni canvis de workflow en aquest lot.

- **Revisió estàtica al baseline:** comprovats script, processador, repositori, mètriques, transport, ledger, reconciliació, API, client i tall HTTP 503.
- **Prova offline nova:** `php sif/tests/run-uc054-queue-alerts-pure.php` — base sense alerts, `REVIEW=1` amb `due=0`, diversos bloquejos simultanis, llindar configurable i llindar invàlid.
- **Regressió de contracte actualitzada:** `AeatWorkerPreflightScriptTest` comprova que el CLI usa la política nova, dins `php sif/tests/run-uc009-tests.php` (runner existent dependent de MySQL). La prova del contracte no substitueix l'E2E.
- **Pendent d'execució d'entorn:** MySQL amb migracions, verificació de `REVIEW` i primer job bloquejant, dos workers/caiguda, resposta `REJECTED` i `ACCEPTED_WITH_ERRORS`, evidència privada/hash, reconciliació `UNCERTAIN`, permisos d'intranet, fixtures, certificat real en TEST/PRE, observació del panell i prova de no duplicació.
- **No executat ni autoritzat:** AEAT real, migracions, activacions de flags, FTP, desplegament, reobertura manual de `DEAD_LETTER`, tall de la pantalla, merge.

## Dependències i altres fronts

- PR [#877](https://github.com/orgmeriemprismacat-del/verifactu/pull/877): diagnòstic de menú UC-009 en branca; **no modificar-ne fitxers ni donar la pantalla per activada**.
- PR [#864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864): panell d'incidències UC-008 en branca; no duplicar.
- UC-030/031/005: classificació fiscal posterior a resposta; una retenció o rebuig no decideix per si sola una subsanació o rectificació.
- Decisions del `00-control/01-governanca/registre-decisions.md` i protocol del 11/10: la correcció d'alertes implementa el comportament fail-closed, **no aprova** nous fluxos de reenviament.
- Operació posterior: verificar llindars `SIF_AEAT_DEAD_LETTER_ALERT`, `SIF_AEAT_DUE_ALERT`, `SIF_AEAT_STALE_LOCK_SECONDS` per entorn i registre de `aeat_submission_attempt`, sense exposar secrets.

**Criteri de tancament:** el lot corregeix un fals positiu del diagnòstic i documenta l'estat tècnic; UC-054 **no es declara acabada** fins a verificacions d'entorn, operació de revisió/recuperació, interfície autoritzada i decisió de desplegament.


## Revalidació de concurrència entre fronts — 2026-10-16

**Base de contrast observada:** `main` a `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; aquesta revalidació **no** afirma que #924 estigui integrada. El defecte `REVIEW > 0` que permetia un preflight verd continua a `main`; la correcció i els tests segueixen en aquesta branca.

**Propietat dels fitxers i no-duplicació:** la PR #924 és propietària de `sif/scripts/preflight-aeat-worker.php`, `sif/src/Service/AeatQueueOperationalAlerts.php`, `sif/tests/Integration/AeatWorkerPreflightScriptTest.php`, `sif/tests/run-uc054-queue-alerts-pure.php` i aquest dossier. No s'ha proposat un worker alternatiu, ni una nova via d'enviament, ni un reenviament automàtic de `REVIEW`.

**Dependències addicionals identificades:**
- [#975](https://github.com/orgmeriemprismacat-del/verifactu/pull/975) (UC-009) modifica `intranet/js/sif-registres-aeat.js` per separar `SENT` de l'acceptació AEAT. No duplicar-la en UC-054 ni considerar la pantalla activada.
- [#979](https://github.com/orgmeriemprismacat-del/verifactu/pull/979) (UC-009) treballa el runner `run-uc009-tests.php` i el workflow de la regressió del release gate. Les comprovacions de CI de #924 no es poden donar per superades per això.
- [#995](https://github.com/orgmeriemprismacat-del/verifactu/pull/995) (UC-009) treballa `AeatReleaseGate.php` i els controls de metadades; la revisió d'aquest gate correspon al seu front.
- [#922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922) (UC-077) tracta la visibilitat dels conflictes d'integritat a `AeatOperationsReadRepository.php`. Cap canvi duplicat aquí.

**Contracte comprovat per lectura:** `FiscalQueueMetricsRepository::snapshot` ja proporciona `counts.REVIEW`; `SerialWorker::runOnce` no salta el primer registre no `SENT` i retorna `HEAD_REQUIRES_REVIEW` per un capçal retingut. `AeatQueueOperationalAlerts` aporta el tall conservador `AEAT_REVIEW_REQUIRED`, sense alterar la cua ni la decisió de reintent. La verificació és estàtica; no acredita execució MySQL ni AEAT.

**Límits:** la pantalla `intranet/sif-registres-aeat.php` segueix amb HTTP 503 a `main`. No s'ha fet merge, migració, desplegament, reexecució del worker ni activació de flags en aquesta revalidació. El tancament real de UC-054 requereix codi integrat, CI/proves reproduïbles i verificació d'operació/reconciliació en entorn autoritzat; la prova pura 5/5 declarada a #924 no substitueix aquestes portes.

## Regressions addicionals — 2026-10-16

Commit `7b0b47720dce2641fb7f50f11468ea35444799be`: el runner pur de UC-054 afegeix tres comprovacions negatives (`counts` no-array, llindar `due` zero i llindar `DEAD_LETTER` negatiu). Aquest lot no modifica transport, processador, dades ni configuració. Validació local separada: PHP 8.4.24, sintaxi de política i harness de prova, 8/8 casos PASS en reconstrucció local de la política (no checkout complet ni comprovació de SHA de la reproducció). **La suite exacta de la branca i MySQL/AEAT no han estat reexecutats en aquest lot**; no substituir les evidències anteriors ni extrapolar PASS a CI.

## Enduriment de mètriques — 2026-10-16 (tall posterior)

`main` consultat: `d86dbe48e24dc3156296b071f99cc0354ad4f418`. La política `AeatQueueOperationalAlerts` en aquesta branca rebutja ara, abans d'avaluar alertes, comptadors absents, negatius o no numèrics als camps `counts.DEAD_LETTER`, `counts.REVIEW`, `due` i `stale_locks`; conserva valors enters i cadenes decimals procedents del connector PDO. Això evita reportar un preflight verd amb mètriques parcials o corruptes. Els comptadors proporcionats per `FiscalQueueMetricsRepository::snapshot` continuen compatibles. Commit de correcció `cda4f978e23e86c32cbe1baba615a86b883b64f9`, i proves negatives afegides amb `77d5ca0ce40c784a30f1456d9018aa54ad110994`.

**Proves:** les quatre regressions noves són en codi però la seva execució exacta després d'aquests commits és **NO EXECUTAT** en aquest tall. La política no fa escriptures fiscals. No confondre proves locals anteriors amb PASS dels canvis nous. Continuen NO EXECUTAT els E2E MySQL, AEAT i hosting. Cap merge ni desplegament.


## Reauditoria i consolidació additiva — 18/10/2026 (PR #924)

**Revalidació nova:** `main@569ab4a566a066a446ffef265636c451f74da4ee` (no equival a PROD) i PR #924 existent, base inicial `6f72def5b5b638e0582733a174190da7717bd9c6`. Aquesta secció **SUPERa les fotografies històriques** del 15–16/10 quan parlen de proves, vigència de main o abast de la correcció, però conserva el dossier anterior com a procedència.

### Defecte addicional verificat i correcció publicada en la mateixa PR

La correcció original de #924 resoldria l'alerta `REVIEW` només a `sif/scripts/preflight-aeat-worker.php`. El consumidor HMAC de l'API `sif/public/api/aeat/operations.php`, acció `preflight`, encara basava `data.ready` en configuració, esquema i F3 sense fer `snapshot()` de `fiscal_queue`. La vista `intranet/js/sif-registres-aeat.js::showPreflight` interpreta aquesta resposta com «Preflight preparat», de manera que **un REVIEW podia coexistir amb un green API**, encara que la pantalla continués 503. És una incoherència de codi (no un incident observat a hosting).

- Commit `4d81b16d98d6f057365e4a39d72a770b86ed00cd`: l'API llegeix les mètriques via `FiscalQueueMetricsRepository::snapshot(PDO)` quan esquema/F3 són vàlids i utilitza la **mateixa política pura** `AeatQueueOperationalAlerts` del CLI. Exposa `queue_operationally_ready` com a check requerit, `queue_alerts` i limita `ready` a `aeatPreflight.ready && schemaReady && scopeReady && queueReady`. L'operació és lectura i manté HMAC+READ.
- Commit `7fa2b8255c38635620be61763ae4b766b33b68d7`: regressió de contracte de la ruta API, incloses les dependències, l'ordre de comprovació i prohibició d'enviament/migració. Complementa el test existent sense alterar el runner UC009 compartit, propietat de #979.
- Commit `3d9e3a818634f254493bcef7cf67b96c4c57fdc7`: `sif/tests/run-uc054-preflight-contract-no-db.php`, runner independent sense serveis externs que invoca cinc mètodes de contracte (dos del CLI/worker i tres de l'API).

**Sense canvis de regles fiscals ni reenviament:** `AeatPreflight::check()` conserva el significat de prerequisits locals; la resposta de l'API ara incorpora també la disponibilitat operativa de la cua. La funció `SerialWorker` i els repositoris de persistència no s'han alterat. Un `REVIEW` obliga a investigar/conciliar amb evidència, mai autoritza un segon SOAP. `SENT` continua sense equivaldre a `ACCEPTED`.

### Matriu de procedència i propietat després de l'actualització

| Família/fitxer | Main@tall | Branca #924 / resultat | Límits |
| --- | --- | --- | --- |
| `sif/src/Aeat/SerialWorker.php`, `sif/src/Service/FiscalQueueProcessor.php`, `sif/src/Repository/FiscalQueueRepository.php` | **Ja consolidats** (main) | No editats | CLAIM_TOKEN, ordre global, REVIEW sense retry; execució MySQL pendent |
| `sif/src/Repository/AeatSubmissionAttemptRepository.php`, reconciliacions i custòdia | **Ja consolidats** (main) | No editats | Intent anterior al transport, resposta/evidència privada, no acreditació remota |
| `sif/src/Repository/FiscalQueueMetricsRepository.php` | **Ja consolidat** (main; blob `55e7018f4c55ff71228ebc6ff9a944322a407ea9`) | Reutilitzat | SELECT per estat/due/locks, no diu quin ID és el bloqueig exacte |
| `sif/scripts/preflight-aeat-worker.php` | Antic diagnòstic (blob `e90824edf6c8d5787c58956077bd8858fcf97ae1`) | **Adaptat en branca** (blob `2db32a55f9ccda82af52b152e8e6512586b4caea`) | Alerta REVIEW, no enviar |
| `sif/src/Service/AeatQueueOperationalAlerts.php` | Absent | **Nou en branca** (blob `1ecfe872af6c9d8866e05a3025d41642dffa9f40`) | Validació estricta mètriques, no recuperació |
| `sif/public/api/aeat/operations.php` | API READ/RECONCILE integrada (blob `47373efa16bc032e05dd2a1904c6e9aad6e27bb7`) | **Adaptat en branca** (blob `4eebcb599067a928f9230cfc70ebb0e22de72af3`) | Check read-only que ja reflecteix `REVIEW`, sense tocar bridge |
| `sif/tests/Integration/AeatWorkerPreflightScriptTest.php` | Contracte estàtic (main) | **Adaptat #924** | Regressió del wiring CLI |
| `sif/tests/Integration/AeatOperationsPreflightContractTest.php` | Contracte API integrat (blob `403f0605b79143936730ea3a9569bf079663ed71`) | **Adaptat #924** (blob `9b98e12a45bb426f83fa6c66e27fbf3b4f6c3d85`) | Prova estàtica, no E2E |
| Runners UC054 sense BD | Absent | **Nous en #924** | CLI offline i contractes, no certifiquen CI/AEAT |
| `intranet/SifInternalAeatClient.php` | **Substitueix amb enduriment** la còpia `codi-drive/intranet-actual/` | No importar font antiga | HMAC, TLS i frontera target a preservar |
| `intranet/sif-registres-aeat.php`, `intranet/ajax/sif/sifAeat.php` | **Pàgina i bridge 503 abans de sessió**, verificat estàticament | **Pendent d'activació al front UC009 #995** | No alterar ni activar |
| `sif/src/Repository/AeatOperationsReadRepository.php`, UI JS, menú | Lectura/shell a main, inactius | **No duplicar** #922, #975, #877 | Canvis en PR propietàries; cap merge tàcit |
| `codi-drive/` i `original/` | Fonts històriques no deployables | **Substituïdes o pendents de determinar**, no promocionades | Cap worker fiscal canònic d'origen a restaurar |

### UML i recorregut revalidats

[UC-054 · UML actual/branques, seqüències, classes, activitat operativa, estats, rutes i matriu de dades](2026-10-18-uml-recorregut-cua-fiscal.md). Els UML històrics de `documentacio-pendent-validacio/07-uml-integrat/uc-054-operar-cua-fiscal-respostes.md` i de UC077 **queden SUPERATS PARCIALMENT PER** l'estat de main pel tractament de locks `PROCESSING -> REVIEW`, ledger d'intents i destí SOAP subjecte al release gate (ja no únicament TEST en codi). La fitxa històrica UC054 tampoc substitueix el circuit real. No s'han reubicat fonts històriques, no s'ha aprovat una nova política fiscal.

**Errors i recuperació:** integritat/petjada o dependència fiscal fallida → quarantena/REVIEW i incidència; caiguda del worker → lock obsolet retingut en REVIEW; AEAT incerta → evidència pendent de conciliació; esgotament tècnic → DEAD_LETTER; resultat terminal → SENT i estat AEAT de línia independent. `sif/public/api/aeat/operations.php` ofereix accions de lectura, `reconcile` per resultat terminal ancorat i `reconcile_evidence` per prova privada verificable, sempre sense segon enviament. La UI i notificacions segueixen pendents de qualificació i activació; `errors_verifactu` no demostra per si sola un correu lliurat.

### Evidència d'aquesta sessió i estats independents

- **PASS, execució local PHP 8.4.24:** `php -l` de `src/autoload.php`, `AeatQueueOperationalAlerts.php` i `run-uc054-queue-alerts-pure.php` reconstruïts fora del checkout però amb **Git blob SHA exactes** (`90a706911186688d3f4e81cdcd3ef137dddadbd8`, `1ecfe872af6c9d8866e05a3025d41642dffa9f40`, `bca66ab936948a6b580cab88803e68fafc9b04f0`).
- **PASS, execució PHP local sobre aquests blobs exactes:** `run-uc054-queue-alerts-pure.php`: **12/12** casos (REVIEW amb due=0, diversos bloquejos, llindars i mètriques corruptes).
- **PASS, comprovació estàtica de fonts Git exactes en branca:** **11/11** asserts de propietat API/CLI, HMAC/READ, política, ordre schema/F3/queue, absència de SOAP/migració, 503 a pàgina i bridge. No són 11 tests PHP ni prova HTTP.
- **PASS, execució local PHP 8.4.24 sobre blobs exactes:** `php sif/tests/run-uc054-preflight-contract-no-db.php`: **5/5** mètodes de contracte CLI/API, sense BD ni SOAP. `php -l` **11/11** fonts rellevants: scripts, API, tests, bootstrap/autoload, política i runners, tots amb SHA Git verificat.
- **NO EXECUTAT sobre HEAD nou:** `php sif/tests/run-uc009-tests.php` amb MySQL, efectes reals sobre BD, concurrència, evidència SOAP/AEAT, CI funcional d'aquest HEAD i E2E UI. No confondre 5 proves de contracte de font amb proves HTTP/BD.
- **Manifest d'evidència reproduïble:** [`documentacio/05-proves-i-evidencies/UC-054/2026-10-18-offline-exact-blobs.json`](../../05-proves-i-evidencies/UC-054/2026-10-18-offline-exact-blobs.json), amb versions PHP, SHA de 11 fonts, resultats 12/12+5/5 i absència de dades reals.
- **CI històric de #924 abans d'aquests commits:** 11 checks amb conclusió `failure` (incloent `uc009-aeat`); jobs/logs antics sense evidència de proves de codi executades. Estat **FAIL reportat per GitHub / causa no determinada**, no declarar green ni atribuir automàticament la fallada al patch.
- **DOCUMENTAT:** dossier/UML en branca, sí. **IMPLEMENTAT:** codi de correcció en branca, sí; **integrat a main:** no. **PROVAT:** només la regressió pura exacta i inspecció citades. **VERIFICAT EN ENTORN / DESPLEGAT:** no.

### Gates posteriors i decisions/dependències

1. Revisar #924 respecte del HEAD contemporani de `main`, amb CI funcional, sintaxi, contractes CLI/API i integració efectiva abans de qualsevol merge autoritzat. Cap competidor conegut dels nous paths API/contracte; #979 és propietària de `run-uc009-tests.php`.
2. Provar amb **BD MySQL de proves aïllada i prescindible** (`sif_test*`, no dades de PRE/PROD): primera fila REVIEW, REVIEW amb `due=0`, blocatge de la cadena, dos workers, `PROCESSING` caducat, reconciliació amb/ sense evidència, intents idempotents, `DEAD_LETTER`, resposta `REJECTED` i `ACCEPTED_WITH_ERRORS`. El runner UC009 **reinicialitza taules**.
3. Revisar la configuració real i llindars `SIF_AEAT_DEAD_LETTER_ALERT`, `SIF_AEAT_DUE_ALERT`, `SIF_AEAT_STALE_LOCK_SECONDS` amb la responsable abans del GO; la política conserva els llindars existents. **Punt de decisió operativa pendent:** llindar DEAD_LETTER superior a 1 pot deixar una fila bloquejant sense alerta d'aquest tipus, encara que el worker no salti la fila. Cal decidir si l'aptitud ha de bloquejar incondicionalment qualsevol DEAD_LETTER o només el llindar configurat; no canviar silenciosament la regla.
4. Qualificar separadament sessió/READ/RECONCILE, bridge HMAC, CSRF, notificacions i UX de `queue_alerts` als fronts #995/#975/#877/#864, sense retirar els 503. No confondre capa de consulta amb alliberament de la cua.
5. Certificat i endpoint AEAT **TEST** amb autorització, persistència i verificació privada de hash/CSV/resultat fiscal, recuperació postcaiguda sense duplicats; validar permisos/ritmes/release gate i decidir formalment GO/NO-GO. No executar PRODUCCIÓ ni aplicar DDL/FTP/flags per aquest dossier.

**Criteri de sortida:** la correcció de codi ha de fusionar-se només amb autorització expressa, després de revisar integració, contractes i dependències. La UC-054 global no es pot donar per verificada, desplegada o operativament tancada només amb aquest lot.


### Comprovació final del tall de main i de CI (18/10/2026)

- El `main` ha avançat del SHA inicial `569ab4a566a066a446ffef265636c451f74da4ee` a `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` (2 commits, només `documentacio/04-casos-us/UC-069/README.md` al diff). **Cap dels fitxers de codi UC-054 auditats ha canviat** en aquest interval. La PR #924 segueix **open/DRAFT, mergeable=true** com a metadada GitHub; no equival a apta per integrar ni a verificació.
- La CI del HEAD de #924 `c1a112123a48b7bf63edccc9d3b42bcd25367319` informa **13 checks fallits**, inclosos `uc009-aeat` i `static-contract`. Els dos jobs consultats tenen `steps=[]` i els logs retornen `404 BlobNotFound`. Classificació: **FAIL de CI reportat, causa no aïllada**; no demostra un `FAIL` d'assert de codi. Els **12/12 + 5/5 PHP locals** estan ancorats als blobs de codi idèntics al HEAD comprovat.
- `sif/tests/run-uc054-preflight-contract-no-db.php` i `sif/tests/run-uc054-queue-alerts-pure.php` han passat en l'entorn aïllat amb els 11 blobs exactes indicats al manifest d'evidència. Aquesta prova no substitueix el check de GitHub sobre un checkout complet ni qualifica l'entorn.


## Continuació de desenvolupament — 18/10/2026 · capçal de cua i mètriques completes

**Revalidació posterior, que SUPERa els recomptes i classificacions de fitxers del tall anterior:** `main@bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653` i codi propi `#924@2a466347044efebca93f0136ea41a44aa976243d`, abans d'aquest afegit documental. El canvi de `main` respecte del tall anterior correspon a UC-051 (callback Redsys i documentació); no modifica les rutes UC-054 revisades. **PR #924 OPEN/DRAFT, NO MERGED.**

### Defectes funcionals i correcció codificada

1. `AeatQueueOperationalAlerts::evaluate()` verificava inicialment només els comptadors `REVIEW` i `DEAD_LETTER`. Una instantània sense `PENDING/PROCESSING/RETRY/SENT`, amb un estat desconegut, valors booleans o cadenes decimals fora de rang podia acabar sense cap alerta. **CORREGIT EN BRANCA:** exigeix exactament els sis estats coneguts, comptadors no negatius, `due` i `stale_locks` vàlids, accepta cadenes decimals PDO representables com a enter i rebutja overflow.
2. `FiscalQueueMetricsRepository::snapshot()` donava agregats i `due` però no identificava el primer `fiscal_queue.STATUS <> 'SENT'` que `SerialWorker` i `claimNext` han de respectar. **CODIFICAT EN BRANCA:** SELECT read-only ordenat per `ID`, projecció `head: {queue_id,status,attempts,next_retry_at,locked_at}` o `null`. Sense `UUID_FACTURA`, `PAYLOAD_JSON`, XML, credencials, noms ni identificadors de pagadors; no modifica ni reclama tasques.
3. Els agregats i el capçal es llegeixen amb SELECT separats; el primer recompte podia ser `REVIEW=0` i el segon trobar el capçal ja en `REVIEW` a causa d'una recuperació concurrent. **CORREGIT EN BRANCA:** la política observa tots dos senyals i emet `AEAT_REVIEW_REQUIRED` encara que `due=0` i el recompte anterior sigui zero. També detecta `DEAD_LETTER` al capçal quan el llindar configurat és 1. El snapshot **no és transaccional ni certificat com a atòmic**, i no substitueix els locks del worker.
4. `sif/public/api/aeat/operations.php` exposa ara `data.queue_head` al `preflight` HMAC/READ i la resposta de `summary` incorpora `queue.head` via el repositori de mètriques. Els consumidors d'intranet encara no presenten explícitament el nou detall i continuen amb la barrera 503: **integració de la UI al front #975/#995**, no una activació feta aquí.

**No s'ha alterat** `SerialWorker`, el claim, reintents, backoff, conciliacions o transport, ni els criteris fiscals. Els llindars `SIF_AEAT_DEAD_LETTER_ALERT`, `SIF_AEAT_DUE_ALERT` continuen vigents. Una configuració de `DEAD_LETTER` superior a 1 encara podria mostrar `ready=true` amb un sol capçal `DEAD_LETTER`: continua **PENDENT DE DECISIÓ OPERATIVA**. Mostrar el capçal no equival a aprovar-ne un reenviament.

### Classificació de fitxers del lot revisat

| Ruta | Procedència main i situació nova |
| --- | --- |
| `sif/src/Repository/FiscalQueueMetricsRepository.php` | **ADAPTAT EN #924**, main blob anterior `55e7018f4c55ff71228ebc6ff9a944322a407ea9` → candidata `958e13dc6aff54bc75d125b0db959b727d91b4ff` |
| `sif/src/Service/AeatQueueOperationalAlerts.php` | **NOU / ENDURIT EN #924**, blob vigent `c227e60bdd9a84d523e60b1d7a23c38eca436ab3`; absent a main |
| `sif/public/api/aeat/operations.php` | **ADAPTAT EN #924** `a31e8f58e19897fdc930879592b29d5a0cc14979`; conserva autenticació HMAC, READ i conciliació RECONCILE |
| `sif/tests/Integration/FiscalQueueMetricsRepositoryTest.php` | **ADAPTAT EN #924** `122cf53d5d5cb9719e194e5f835dd11276aef6e4`, expectatives de capçal amb MySQL; prova no executada ara |
| `sif/tests/run-uc054-queue-alerts-pure.php` | **ADAPTAT EN #924** `0b9251a772ba8f5cb9a5fb3fc78b8fa828782eda` |
| `sif/tests/run-uc054-queue-head-no-db.php` | **NOU EN #924** `c2c407ddddbae2ff6b00f9d332946cf821cf7ddb`, PDO simulat |
| `sif/tests/Integration/AeatOperationsPreflightContractTest.php`, `run-uc054-preflight-contract-no-db.php` | **ADAPTATS EN #924** (6 mètodes), capçal i read-only verificables per inspecció; runner PHP complet del HEAD NO EXECUTAT en aquesta continuació |
| `sif/src/Aeat/SerialWorker.php`, `sif/src/Repository/FiscalQueueRepository.php` | **JA CONSOLIDATS A MAIN**, no editats; són l'origen del contracte d'ordre fiscal |
| `intranet/js/sif-registres-aeat.js`, pàgina/bridge, `AeatOperationsReadRepository.php` | **PENDENT EN ALTRES FRONTS** #975/#995/#922; no tocar ni donar-los per integrats |
| `original/`, `codi-drive/` | **REFERÈNCIA HISTÒRICA IMMUTABLE / SUBSTITUÏDA**; cap còpia en bloc ni retorn a escriptures antigues |

### Proves reproduïbles i límits

**PASS executat amb PHP 8.4.24 i SHA de Git blob exacte:**
- `php sif/tests/run-uc054-queue-alerts-pure.php`: **30/30 PASS**, 10 casos positius (inclosa una transició concurrent `REVIEW` al capçal) i 20 negatius de mètriques, llindars i capçal.
- `php sif/tests/run-uc054-queue-head-no-db.php`: **4/4 PASS** amb `PDO`/statement dobles; cobertura de `REVIEW`, `RETRY`, `PROCESSING` i cua sense capçal, SELECT i absència de mutacions.
- `php -l`: **5/5 PASS** sobre els cinc fitxers PHP exactes del manifest (`autoload`, política, runner pur, repositori i runner PDO). La resta de fitxers del HEAD no s'han sotmès a lint complet en aquest lot.

[Manifest de continuació amb cinc SHA i resultats exactes](../../05-proves-i-evidencies/UC-054/2026-10-18-continuacio-head-fail-closed-no-db.json).

**NO EXECUTAT ara:** runner complet de 6 contractes CLI/API, tests de MySQL, `run-uc009-tests.php` amb BD aïllada, serialització i GET_LOCK multiprocés, certificat/AEAT, HMAC/CSRF/rols reals, E2E d'intranet, logs funcionals dels checks Actions, ni cap prova sobre PRE/PROD. Els FAIL d'infraestructura GitHub anteriors no són evidència de prova PHP fallida.

**Pendents reals de desenvolupament:** el nou `queue_head` necessita consumidor visual en el front UC-009, criteri aprovat per `DEAD_LETTER` amb llindar major que 1, revisió de la integració selectiva de la PR #924 a main i resolució independent dels deutes #732 (UC009) i #733 (UC008). Fins aleshores **NO CERTIFICAR DESENVOLUPAMENT COMPLET DE UC-054** ni retirar cap barrera 503.

**Configuració i entorn posteriors:** comprovar `SIF_AEAT_STALE_LOCK_SECONDS` (mínim 60), `SIF_AEAT_DUE_ALERT`, `SIF_AEAT_DEAD_LETTER_ALERT`; BD `sif_test*` descartable per a proves, després TEST AEAT/amb evidència, entorns i permisos explícitament autoritzats. Cap merge, DDL, FTP, SMTP, flag ni desplegament executat.


## Continuació executiva del 18/10/2026 — capçal DEAD_LETTER i HOLD de flux AEAT

**SUPERADA PARCIALMENT** la frase anterior «un DEAD_LETTER de capçal amb llindar superior a 1 pot donar ready=true»: a la PR #924 això ja queda **corregit en codi de la branca**, però **NO integrat a main**. No s'ha canviat el llindar global, no s'ha decidit forçar NO-GO per un DEAD_LETTER posterior que encara no és el capçal, ni s'ha autoritzat activar el SIF.

- `AeatQueueOperationalAlerts.php` (blob `ff5a4bb05dc595a8d15009b721a23e9693e29487`): introdueix `AEAT_DEAD_LETTER_HEAD_BLOCKED` quan el primer registre no `SENT` és `DEAD_LETTER` però el recompte agregat continua per sota del llindar; conserva `DEAD_LETTER_THRESHOLD` quan aquest ja s'activa. La política continua advertint `REVIEW` fins i tot si el capçal canvia durant les consultes independents.
- `FiscalQueueMetricsRepository.php` (blob `dc238160b92ff5ad92592bac650c758e9d8f6cc7`): consulta **sense mutació** `aeat_worker_state.NEXT_SEND_AT` per `ID=1`; només exposa `flow_control_hold: bool`. El sentinel persistent `9999-12-31 23:59:59`, ja utilitzat per `FlowControlledTransport` i `SerialWorker`, impedeix readiness mitjançant `AEAT_FLOW_CONTROL_HOLD`. No fa `UPDATE`, `INSERT`, recuperació ni SOAP.
- `sif/tests/run-uc054-queue-alerts-pure.php` (blob `d68a0054deef99879399052c5c66028032a52ba1`): hi ha 14 escenaris de resultats esperats i 22 entrades invàlides negatives **codificades**. El test complet d'aquest HEAD encara no s'ha executat en aquesta continuació.
- `sif/tests/run-uc054-queue-head-no-db.php` (blob `e5fd98de8e9e7126aadb295c21e615f1692fb508`): sis casos simulats amb `PDO` del capçal i `HOLD`, encara **no executats** per aquesta continuació.
- `sif/tests/Integration/AeatOperationsPreflightContractTest.php` (blob `1d5a57bcbd871190fb3963dc87359c4cd192271e`) i runner de set mètodes (blob `5c2c508b632858d4aa829ef7bc3127423ec7ff17`): inclouen checks de no-mutació, `FLOW_CONTROL_HOLD` i capçal; **NO EXECUTAT** aquest runner íntegre en aquesta sessió.
- Workflow **nou només en branca** `.github/workflows/uc054-queue-preflight.yml`: PHP 8.4, 10 `php -l` i els tres runners offline, sense BD/AEAT/FTP/flags. Que el workflow existeixi no significa CI verda.

**PASS real d'aquesta continuació:** PHP 8.4.24, `php -l` i smoke **13/13** contra una reproducció local exacta del blob Git `ff5a4bb05dc595a8d15009b721a23e9693e29487`. Inclou retenció DEAD_LETTER amb llindar 3, coincidència de llindar, `REVIEW` i HOLD persistent, sol/combinat, fallada per manca de mètrica de HOLD, estat desconegut i overflow. [Manifest precís de proves i omissions](../../05-proves-i-evidencies/UC-054/2026-10-18-head-block-hold-smoke.json). Sense MySQL, transport, AEAT TEST, navegador ni autorització d'entorn.

**Decisió identificada (NO APROVADA):** [PROP-UC054-QUEUE-HEAD-2026-10-18-01](2026-10-18-criteri-operatiu-capcal-i-flow-hold.md), amb regles, exemples i alternatives; cal ratificació/registre canònic posterior quan correspongui, sense atribuir autoritat a una PR DRAFT.

**Coordinació real, sense duplicar fronts:** el propietari del JS `intranet/js/sif-registres-aeat.js` és [PR #975](https://github.com/orgmeriemprismacat-del/verifactu/pull/975). Hi ha un [comentari amb el defecte, contracte d'API, proposta de prova i dependència](https://github.com/orgmeriemprismacat-del/verifactu/pull/975#issuecomment-6243638329). **No hem editat el JS**, ni la pàgina/bridge 503 de #995; una alerta exposada a l'API no implica que la UI ja la mostri. #922 i #1026 continuen responsables del read-model i la integritat de conciliació.

**Estats independents:** codi UC054 en #924 DRAFT, sí; integrat a `main`, NO; proves pures parcials, sí; suite global/CI funcional/MySQL/AEAT/UI, NO EXECUTAT; desplegat, NO. No es modifica `original/` ni `codi-drive/`. Cap merge, DDL, FTP, flag ni enviament real.


### Revalidació d'execució PDO sintètica (18/10/2026) — SUPERADA PARCIALMENT la nota «NO EXECUTAT»

La nota anterior que identificava `run-uc054-queue-head-no-db.php` com a no executat **queda SUPERADA PER aquesta execució real**. S'han reconstruït amb SHA Git idèntic i sense checkout complet `sif/src/autoload.php` (`90a706911186688d3f4e81cdcd3ef137dddadbd8`), `sif/src/Repository/FiscalQueueMetricsRepository.php` (`dc238160b92ff5ad92592bac650c758e9d8f6cc7`) i `sif/tests/run-uc054-queue-head-no-db.php` (`e5fd98de8e9e7126aadb295c21e615f1692fb508`). PHP 8.4.24: `php -l` **3/3 PASS** i runner **6/6 PASS** (`REVIEW`, `RETRY`, `PROCESSING`, cua buida, `HOLD` persistent amb `REVIEW`, `HOLD` persistent sense capçal). No hi ha connexions de MySQL reals, SOAP ni accions d'escriptura. [Evidència actualitzada](../../05-proves-i-evidencies/UC-054/2026-10-18-head-block-hold-smoke.json).

**Manté NO EXECUTAT:** runner pur complet 14+22, set contractes CLI/API exactes del HEAD, suite MySQL i `GET_LOCK` real, HTTP/RBAC/CSRF/HMAC, AEAT TEST, CI funcional i entorns. No extrapolar PASS als passos que no s'han fet. Les vies d'intranet segueixen 503 i #975 conserva la propietat del JS. Cap merge, bandera, DDL o desplegament.


### Execució addicional exacta de la política — 18/10/2026

**SUPERADA PER aquest resultat** la qualificació anterior `run-uc054-queue-alerts-pure.php` **NO EXECUTAT**: s'ha reconstruït de GitHub amb SHA de blob idèntic `d68a0054deef99879399052c5c66028032a52ba1`, juntament amb `AeatQueueOperationalAlerts.php` (`ff5a4bb05dc595a8d15009b721a23e9693e29487`) i `src/autoload.php` (`90a706911186688d3f4e81cdcd3ef137dddadbd8`). PHP 8.4.24, `php -l` del runner PASS i `php tests/run-uc054-queue-alerts-pure.php` **36/36 PASS, exit 0, stderr buit** (14 escenaris de resultat + 22 entrades negatives). La prova PDO de capçal/HOLD és igualment **6/6 PASS** amb blobs exactes. Evidència [JSON actualitzat](../../05-proves-i-evidencies/UC-054/2026-10-18-head-block-hold-smoke.json).

**Pendent real després d'aquesta execució:** set contractes PHP CLI/API sobre el HEAD, MySQL/concurrència/transaccions, HTTP/ACL/HMAC/CSRF, certificat/AEAT TEST, CI funcionant i panell #975/#995 amb gates 503. Proves locals dels helpers `36/36 + 6/6` no acrediten aquestes integracions ni `main`, i la política de `DEAD_LETTER` fora del capçal continua **PENDENT DE RATIFICACIÓ**. No s'ha fet merge, desplegament, migració, SMTP ni activació.


## Continuació 18/10/2026 — parser estricte de llindars i bloqueig real del paquet PAY

**Revalidació de codi:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`, PR [#924](https://github.com/orgmeriemprismacat-del/verifactu/pull/924) DRAFT. Les fotografies d'aquest dossier que citen només 36 proves pures o declaren el manifest complet queden **SUPERADES PARCIALMENT PER aquesta addenda**. L'existència de la classe a #924 encara **NO** significa integració a `main`, paquet PAY complet o desplegament.

### Codi desenvolupat en aquesta mateixa PR

- `AeatQueueOperationalAlerts::positiveThreshold(string|false,int)`: funció pura que manté defaults només quan `getenv` retorna **false** (variable absent). Rebutja zero explícit, buit, signe negatiu, decimal, cadena no numèrica i overflow; accepta enters decimals positius representables, incloses cadenes amb zeros a l'esquerra. Blob `e1f290136e8928edf46c903c0681d0cc4cf9fd2a`.
- `sif/scripts/preflight-aeat-worker.php` (blob `a0374b1ca12b8f51f51ac845cc8eb34c1b9f2ec8`) i `sif/public/api/aeat/operations.php` (blob `596ba0a0fc0f4cf7bdc4d071623e184fe2345874`) ara passen tots tres overrides `SIF_AEAT_DEAD_LETTER_ALERT`, `SIF_AEAT_DUE_ALERT` i `SIF_AEAT_STALE_LOCK_SECONDS` al parser. Defaults vigents **1 / 100 / 900**; el repositori exigeix mínim 60 segons per a stale locks. Configuració invàlida bloqueja el diagnòstic i mai autoritza enviament.
- Contracte d'API/CLI `AeatOperationsPreflightContractTest` i runner de 8 mètodes actualitzats. `sif/tests/run-uc054-queue-alerts-pure.php` blob `8056fbc95385cc1cdf1ac81ee20a1c2fc298e502`.
- **Dependència de paquet real NO PROMOCIONADA EN AQUESTA BRANCA:** `src/Service/AeatQueueOperationalAlerts.php` està absent del `sifFiles` del manifest `sif/config/pay-domain-deployment.json`, tant al `main` llegit (963 entrades, blob `2baaa37e0c4ff285035df63fb8f01d74091ce966`) com a la còpia antiga de #924 (856 entrades). El builder `sif/scripts/build-pay-dev-overlay.cjs` exigeix totes les fonts PHP de `src/` declarades i fallarà en faltar aquesta classe. **No substituir el manifest nou pel de la branca antiga.** La reconciliació del manifest és propietat del front integrador/release, amb totes les dependències modernes de main conservades.
- Nou test de contracte de paquet **sense mutacions**: `sif/tests/run-uc054-release-manifest-no-db.cjs` (`--self-test` i `--check-current`) amb 5 fixtures PASS, blob `0d4ee0cd80ae99d8e4af4d9c7dca45b65c0cc7a7`. La comprovació sobre el manifest actual és **NO-GO esperat**, no un PASS inventat. El workflow de la PR inclou aquesta porta i no s'ha de declarar verd abans que el manifest integri la classe.

### Proves i traçabilitat d'aquest lot

**Executat PHP 8.4.24 i Node 22.16 amb blobs Git exactes:**
- Política pura: `php tests/run-uc054-queue-alerts-pure.php` **45/45 PASS**, zero stderr, exit 0.
- Lectura sintètica de cua/HOLD: `php tests/run-uc054-queue-head-no-db.php` **6/6 PASS** (mateixos blobs del lot anterior).
- Manifest Node: `node tests/run-uc054-release-manifest-no-db.cjs --self-test` **5/5 PASS**, sintaxi PASS.
- Lint PHP de la classe i el runner modificats **2/2 PASS**; **9/9 comprovacions estàtiques de cablejat** del CLI, API i contracte sobre GitHub.
- **NO EXECUTAT:** runner de vuit contractes PHP sobre checkout íntegre, lint complet de CLI/API, suite MySQL/concurrència, integració HTTP/HMAC/CSRF, AEAT TEST, CI funcional amb passos i proves DEV/PRE/PROD. GitHub Actions amb jobs sense passos no és evidència de PASS ni de fallada d'assert.

[Manifest d'evidència i SHA](../../05-proves-i-evidencies/UC-054/2026-10-18-operational-thresholds-and-release.json).

### Integració propietària i NO-GO

La [PR #1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147) d'UC-009 ja havia incorporat una **versió antiga** d'UC-054, però sense el nou repositori de capçal/HOLD ni el parser estricte. [Dependència i deltes anotats al mateix front](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147#issuecomment-6244035702), no una implementació competidora. `intranet/js/sif-registres-aeat.js` és propietat de #1147/#975: pendent mostrar `queue_alerts` i `queue_head`. La pàgina i el bridge continuen amb 503 abans de sessió. No s'ha fet merge, migració, FTPS, secret, flag, SMTP, AEAT real o desplegament.


### Reconsulta del front integrador #1147 — 18/10/2026, correcció de la fotografia de manifest

**SUPERADA PARCIALMENT** la referència anterior que deia que #1147 no disposava del nou lector del capçal/HOLD ni de l'entrada de manifest. La integradora #1147 ha avançat fins al SHA `1c356a26c1f4dde706639bd86efce3d8ea80c050` i **ja conté** el repositori `dc238160b92ff5ad92592bac650c758e9d8f6cc7`, la política anterior a llindars `ff5a4bb05dc595a8d15009b721a23c38eca436ab3`, l'API de capçal `a31e8f58e19897fdc930879592b29d5a0cc14979` i un manifest PAY de **967 entrades SIF** (blob `d6e6c55844d6f794e8126568e77a18984e52d45c`) que **ja declara** `src/Service/AeatQueueOperationalAlerts.php`. Això **soluciona la manca declarativa del manifest dins la candidata #1147**, no a `main` ni a la branca antiga #924; no equival a build ni release qualificats.

**Delta pendent d'integració al front #1147:** només el nou parser `positiveThreshold()` i les seves crides CLI/API, runner i contracte d'aquest últim lot UC054 encara requereixen reconciliació. No copiar les versions velles de #1147 sobre les darreres fonts de #924 ni fusionar les dues PR sense contrast de blobs. [Nota al front propietari, amb fonts i SHA](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147#issuecomment-6244035702). En canvi, el gate `--check-current` de #924 continua retornant NO-GO sobre el **manifest antic de la pròpia branca**, cosa esperada fins que es composi el release sobre main/#1147.

**Estat:** la feina de manifests/UC009 es manté al front #1147, sense edició competidora d'aquest JSON ni merge/deploy.


### Revalidació actualitzada de la vista UC009 a #1147

**SUPERADA PARCIALMENT la nota «UI sense consumir `queue_alerts` / `queue_head`»:** a `#1147@1c356a26c1f4dde706639bd86efce3d8ea80c050`, `intranet/js/sif-registres-aeat.js` (blob `ce8547b45990a88285efaa0d73a2e84d0f93291a`) ja representa aquests camps en el modal `showPreflight`, escapant codis i capçal i mantenint la distinció `SENT`/acceptació. Això és **codi de branca**, no panell activat: els 503 de la pàgina i del bridge, RBAC i proves d'entorn continuen pendents. No s'ha desenvolupat cap segona vista a #924 ni modificat la PR #1147. El delta de parser estricte 1/100/900 continua pendent de promoció selectiva per la integradora.


## Addenda de desenvolupament — 18/10/2026 · rellotge coherent per a locks obsolets

**Nou tall revalidat:** `main@ad46034fa540eb50013149d2db46b833623e7eac`; propietària **#924 DRAFT, sense integrar a main**. La integradora UC-009 #1147 havia absorbit els blobs del parser estricte, API, capçal, HOLD, tests i manifest; aquesta addenda és **un delta UC-054 posterior** que #1147 encara ha de seleccionar, juntament amb la prova de MySQL. No considerar la PR font fusionada.

### Defecte corregit, fitxer i prova

La columna `fiscal_queue.LOCKED_AT` s'actualitza amb `NOW()` de MySQL en el claim. Fins ara, `FiscalQueueMetricsRepository::snapshot()` seleccionava `PROCESSING` obsolets amb `LOCKED_AT < ?`, calculant el llindar mitjançant `new DateTimeImmutable('now')` a PHP. Si el procés PHP i la sessió MySQL tenien fusos horaris diferents, el diagnòstic `stale_locks` podia ser anticipat o endarrerit.

**CORREGIT EN BRANCA #924:** `sif/src/Repository/FiscalQueueMetricsRepository.php` passa a fer exclusivament **SELECT**:
```sql
SELECT COUNT(*) FROM fiscal_queue
WHERE STATUS = 'PROCESSING'
  AND LOCKED_AT IS NOT NULL
  AND LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND)
```
El valor `$staleLockSeconds` queda lligat com a dada numèrica; no s'introdueixen SQL dinàmic, mutacions ni alteracions de `CLAIM_TOKEN`. El predicat conserva les consultes d'ordre fiscal i els camps `head`/`flow_control_hold`. `DATE_SUB(NOW(), INTERVAL ? SECOND)` contrasta el mateix rellotge de sessió DB que genera `LOCKED_AT`. Blob canònic anterior `dc238160b92ff5ad92592bac650c758e9d8f6cc7`, blob nou `b31f3d26d35e59d8a092f059c22c2ac6cb8bcf66`, commit `d0c8444cf6c75c0a82de916c213eacd42f8c84dd`.

**Tests CODIFICATS:** `sif/tests/run-uc054-queue-head-no-db.php` blob `0f3bb8d4c923fbe43794bcf120f63da04e34aa7b` verifica SELECT i paràmetre `[900]` amb PDO simulat, i `FiscalQueueMetricsRepositoryTest::testStaleLocksUseDatabaseClockAcrossPhpTimezone` blob `f87ffe80d8958e0796dd054d4050e93241f46b11` prepara dos locks de **3600 s i 60 s** utilitzant `NOW()` de MySQL i canvia el fus PHP a `Pacific/Honolulu`, restaurant-lo amb `finally`. Aquest segon test és **NO EXECUTAT**; no s'ha utilitzat cap BD real.

**EXECUCIÓ REAL:** amb PHP **8.4.24** s'han reconstruït `src/autoload.php`, el repositori i el runner PDO des dels **tres blobs Git exactes**, contrastats per `git hash-object`. `php -l` **PASS 2/2** (repositori i runner); `php sif/tests/run-uc054-queue-head-no-db.php` **PASS 6/6, zero fallades**. És una prova PDO sintètica, no MySQL o concurrència real. [Manifest amb SHA i límits](../../05-proves-i-evidencies/UC-054/2026-10-18-stale-lock-mysql-clock-offline.json).

### Dependència externa que NO s'ha duplicat

**UC-077/UC-009:** `sif/src/Service/FiscalQueueProcessor.php::recoverStaleLocks()` continua derivant `$lockedBefore` amb el rellotge PHP i consultant `LOCKED_AT < ?`. És una ruta de **recuperació amb efectes**, no un simple diagnòstic; no s'ha alterat des d'UC-054, perquè cal preservar els intents `STARTED/UNCERTAIN`, la transacció i el pas a `REVIEW`. [Defecte i prova comunicats a #922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922#issuecomment-6252773379) i [delta de font comunicat a #1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147#issuecomment-6244035702). No fer un segon worker o un segon flux de recovery.

**Continua NO-GO:** validació MySQL 8 del predicat/bind amb dues sessions, runner de vuit contractes PHP, REST/HMAC/rols, AEAT TEST, integració coordinada a main i posterior verificació PRE. La decisió `PROP-UC054-QUEUE-HEAD-2026-10-18-01` segueix PENDENT DE RATIFICACIÓ. Cap merge, DDL, FTP, flags, certificats o desplegament.


### Regressió negativa sobre la versió anterior — 18/10/2026

Per no donar per reproduït un defecte només amb una revisió de font, s'ha executat **el mateix runner PHP PDO** `run-uc054-queue-head-no-db.php@0f3bb8d4c923fbe43794bcf120f63da04e34aa7b` sobre dos blobs exactes del repositori:

| Repositori de mètriques | Prova offline executada | Interpretació |
| --- | --- | --- |
| **Abans:** `dc238160b92ff5ad92592bac650c758e9d8f6cc7` | **6/6 FAIL esperats** | Passa un timestamp de PHP, no `[900]`, i no usa el rellotge SQL |
| **Després:** `b31f3d26d35e59d8a092f059c22c2ac6cb8bcf66` | **6/6 PASS**, exit 0 | SQL `DATE_SUB(NOW(), INTERVAL ? SECOND)`, bind `[900]`, sense DML |

Els dos blobs s'han contrastat amb `git hash-object`; s'ha restaurat la versió corregida i se n'han reexecutat els sis casos correctament. **No confondre els sis FAIL del control negatiu amb una fallada del nou codi.** [Evidència versionada](../../05-proves-i-evidencies/UC-054/2026-10-18-stale-lock-mysql-clock-offline.json).

La regressió de MySQL amb fus horari PHP diferent s'ha fet robusta davant retards de CI: `LOCKED_AT` s'inicialitza amb 3.600 s d'antiguitat (stale) i 60 s (fresh), llindar 900 s; test `FiscalQueueMetricsRepositoryTest::testStaleLocksUseDatabaseClockAcrossPhpTimezone` blob `f87ffe80d8958e0796dd054d4050e93241f46b11`. **CODIFICADA, NO EXECUTADA** amb MySQL. El contracte estàtic CLI/API també exigeix ara SQL amb rellotge DB i prohibeix el cutoff PHP (blob `a9e2d706f45a76c78fa6c50e92ba43fcbedb5fb0`), però el seu runner de vuit mètodes continua NO EXECUTAT sobre el HEAD final.

**Requisit d'entorn:** verificar també que les connexions MySQL que escriuen i consulten `LOCKED_AT` utilitzen una zona horària coherent. La discrepància de la recuperació real del worker és responsabilitat UC-077 i no s'ha duplicat dins aquest lot.

## Reauditoria del 20/10/2026 — paritat #924/#1147 i prova d'intents esgotats

**SUPERADA PARCIALMENT** la fotografia intermèdia d'una integradora #1147 sense el parser/SQL de #924: al tall `#1147@384c722423a8ed010c1704bd5fe3fd680086b57d` ja s'han verificat **20/20 rutes i blobs idèntics** de #924, incloent `positiveThreshold`, consulta de capçal/HOLD i stale locks amb el rellotge MySQL. L'estat de main continua pendent de merge.

Nova [reauditoria amb matriu, recorregut i errors](2026-10-20-auditoria-paritat-i-recuperacio.md) i [evidència de tests offline](../../05-proves-i-evidencies/UC-054/2026-10-20-reauditoria-offline.json). S'ha codificat una prova de **caracterització, no de solució**, d'una possible discrepància entre preflight i pressupost d'intents del worker, sense tocar codi que tenen #1147/#924. **NO-GO PRE/PROD**; ratificació operativa i proves d'entorn pendents.

## Continuació de desenvolupament — 20/10/2026 · pressupost d'intents esgotat

**SUPERADA PER [correcció de pressupost d'intents](2026-10-20-correccio-pressupost-intents.md)** la troballa `KNOWN_GAP` del dossier del 20/10: el head `PENDING` o `RETRY` amb `ATTEMPTS >= SIF_AEAT_MAX_ATTEMPTS` genera ara `AEAT_HEAD_ATTEMPTS_EXHAUSTED` als preflight CLI/API, i `ready=false` sense cap escriptura ni segon SOAP. Aquesta correcció és **codi en la PR integradora #1147, no a main**. No canvia el worker, la política `REVIEW` ni la decisió pendent sobre DEAD_LETTER posterior al capçal.

**Evidència offline exact-blob:** PHP 8.4.24 **54/54** política + **9/9** regressió límit + **6/6** PDO capçal/HOLD, Node 22.16.0 **5/5** manifest fixtures, **total 83/83 PASS** (inclou 9/9 contractes de font CLI/API). Fonts contrastades amb `git hash-object`; veja [manifest del 20/10](../../05-proves-i-evidencies/UC-054/2026-10-20-intents-esgotats-offline.json). CI de UC-054 run `39365292879` figura FAILURE amb `steps=null` i `logs_url=null`: **no acredita execució de tests ni FAIL funcional**.

**NO EXECUTAT:** checkout íntegre complet (els 9 contractes CLI/API s'han executat en subconjunt reconstruït exact-blob), comprovació real de manifest en paquet PAY, MySQL/locks, HTTP/HMAC/RBAC/CSRF, AEAT TEST, navegadors, SMTP i PRE/PROD. HTTP 503 d'intranet intacte. **NO-GO PRE/PROD**; sense merge, migració, flags o desplegament.

## Reconciliació read-only del nou main — 20/10/2026

**Main actual consultat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` contra l'anterior `2e896a69ed75921cf65d157b1264f8590341eec5`: GitHub retorna **7 commits posteriors i 21 rutes canviades**. Cap ruta coincideix amb les 14 rutes modificades per la continuació UC-054 des de `#1147@d82658eb439f32f3c10e728c76ae10a5f027f2e0`. Les rutes noves inclouen `sif/src/Aeat/FiscalSnapshotFactory.php`, `InvoicePayloadValidator.php` i WEB/UC-087, que són **dependències de l'emissió fiscal**, no codi per substituir des de UC-054. **No s'han rebasat ni fusionat les branques**.

La desconnexió de paths és **revisió estàtica**, no compatibilitat integrada provada sobre el nou main. Aquesta prova offline de 83/83 continua vàlida només als blobs de #1147 documentats; cal reconciliar el HEAD conjunt abans del merge autoritzat. Les rutes d'UC-054 de main no s'han donat per integrades per haver avançat main.


## Continuació 20/10/2026 — Gate de límits explícits AEAT

**SUPERADA PARCIALMENT** la descripció anterior dels límits de worker com a «validats» únicament pel valor int ja construït: el `getenv('SIF_AEAT_MAX_ATTEMPTS') ?: 3` existent podia silenciar un `'0'` explícit. Ara `AeatPreflight::check` incorpora un check obligatori `aeat_worker_limits_valid`, que compara els valors crus dels tres paràmetres AEAT amb el config efectiu. Els entrypoints CLI d'enviament i el preflight CLI/API el consumeixen sense canviar la cua ni afegir SOAP.

- [Regla, escenaris, dependències i límits](2026-10-20-guard-config-raw-worker.md).
- [Evidència offline per SHA](../../05-proves-i-evidencies/UC-054/2026-10-20-worker-config-guard-offline.json): **19/19** config + **9/9** regressió intents **PASS**, llibreria PHP 8.4.24, quatre lint PHP PASS; control estàtic preflight → guard → transport PASS; tests MySQL/HTTP/AEAT i runner PHP complet **NO EXECUTATS**.
- La lògica d'emissió i `sif/config/sif.php` romanen sense canvis; directes `SerialWorker` sense preflight són dependència de l'altre front UC-009, no s'infereix una porta universal.
- **NO-GO PRE/PROD**, sense merge/desplegament. `PROP-UC054-QUEUE-HEAD-2026-10-18-01` continua pendent de ratificació.


**UC-054 — configuració estricta d'intents i backoff (20/10/2026):** [contracte, prova offline i límits](2026-10-20-validacio-configuracio-reintents.md). Evita defaults silenciosos per a valors AEAT de reintent explícits invàlids. Candidat #1147, no main; no altera enviament fiscal ni implica GO d'entorn.

## Consolidació del parser AEAT únic — 20/10/2026, conciliació entre fronts

**SUPERADA PER [configuració de reintents fail-closed](2026-10-20-validacio-configuracio-reintents.md)** la indicació de l'addenda anterior que `sif/config/sif.php` no canviava i que `AeatPreflight::check` tenia un guard propi `aeat_worker_limits_valid`. La integradora #1147 ha incorporat un parser **autoritatiu** a `sif/config/sif.php` (bloc $positiveAeatRetrySetting): els tres valors crus són verificats abans de retornar la configuració a worker/CLI/API. Per evitar duplicar la mateixa validació, els helpers i tests del guard auxiliar s'han retirat **sense force-push ni oblidar els commits històrics**. El test de contracte CLI preserva l'ordre obligatori preflight → gate → SoapTransport i comprova que no hi ha fallback silenciós `getenv(... ) ?: 3`.

El runner real `sif/tests/run-uc054-retry-config-no-db.php` del front integrador té **16 casos codificats, NO EXECUTATS en aquesta revalidació**. Els 19 casos PASS del guard auxiliar es conserven com a **evidència històrica, no cobertura del codi candidat vigent**. No s'ha alterat `SerialWorker`, no s'ha activat el panell (503), cap DDL, FTP, flag, AEAT ni merge. La proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01` segueix pendent de ratificació.

## Traçabilitat de reconciliació de fronts i proves reexecutades (20/10/2026)

L'estat canònic de configuració de retry és [parser únic i revalidació offline](2026-10-20-consolidacio-parser-unic.md), amb [evidències delimitades](../../05-proves-i-evidencies/UC-054/2026-10-20-postreconciliacio-parser-unic.json). El guard alternatiu de preflight està **SUPERAT I RETIRAT DEL CODI ACTUAL**; el parser vigent és `sif/config/sif.php` de la PR #1147. La prova real del carregador de 16 escenaris continua **NO EXECUTADA** en aquesta passada; la prova de 16 escenaris sobre la funció exacta aïllada és una verificació parcial, no una acreditació d'entorn. Es mantenen el 503 d'intranet, les dependències UC-077 i la proposta fiscal pendent. **NO-GO PRE/PROD**.

## Continuació 20/10/2026 — Recuperació de la prova MySQL del rellotge (sense execució BD)

**Defecte corregit a la candidata #1147:** `sif/tests/Integration/FiscalQueueMetricsRepositoryTest.php::testStaleLocksUseDatabaseClockAcrossPhpTimezone` contenia els caràcters literals `\\n` en una línia comentada, en lloc de salts reals. El comentari engolia l'assignació `$previousTimezone = date_default_timezone_get();`; el `finally` posterior intentava restaurar una variable no inicialitzada. La prova ja està reparada textualment perquè guardi el fus horari abans de posar `Pacific/Honolulu`, i el restauri sempre. **No s'ha executat MySQL**.

**Protecció nova:** el contracte sense BD `testMysqlTimezoneRegressionRestoresPhpTimezoneInExecutableCode` examina els tokens PHP *fora de comentaris* i exigeix la inicialització, canvi i restauració en l'ordre correcte, així com `DATE_SUB(NOW(), INTERVAL ? SECOND)` en la prova de BD. S'ha incorporat al runner `run-uc054-preflight-contract-no-db.php`; el workflow UC054 existent ja executa aquest runner. L'evidència d'execució local i els SHA de Git s'anoten a [la regressió de rellotge](../../05-proves-i-evidencies/UC-054/2026-10-20-correccio-test-rellotge-php.json).

**Estat:** prova de BD CODIFICADA/CORREGIDA, NO EXECUTADA. Panell 503, AEAT/SMTP/hosting/DDL/flags no tocats. La recuperació activa `FiscalQueueProcessor::recoverStaleLocks()` continua sota UC-077/#922; aquest canvi no corregeix ni substitueix aquell worker.

## Enduriment del lector PDO de mètriques — 20/10/2026

**CANVI EN BRANCA #1147, NO A MAIN:** [contracte de mètriques fail-closed](2026-10-20-metrics-fail-closed.md) i [evidències exactes](../../05-proves-i-evidencies/UC-054/2026-10-20-metrics-fail-closed-offline.json). `FiscalQueueMetricsRepository` valida ara `COUNT(*)`, `due`, `stale_locks`, status i `head.ID/ATTEMPTS` *abans* de convertir-los a enters, evitant false readiness per conversions `(int)` silencioses. **PASS** local de 18/18 casos amb PDO doble i 6/6 regressions del runner anterior; tres lint PHP PASS. Són proves offline: MySQL/locks reals, AEAT, HMAC/RBAC, SMTP i hosting NO EXECUTATS. No canvia worker, SOAP, 503, flags, dades ni proposta DEAD_LETTER encara pendent de ratificació.


## Preflight CLI — errors de configuració redactats (20/10/2026)

La [correcció del bootstrap del preflight CLI](2026-10-20-preflight-cli-config-fail-closed.md) encapsula l'error de configuració en una resposta JSON `CONFIGURATION_INVALID` i `ready_to_send=false`, abans de BD o SOAP, sense stack trace. Regressió amb subprocessos CLI sense serveis externs. Desenvolupat en #1147; proves i qualificació d'entorn separades. No modifica les decisions fiscals.


## Validació dels DATETIME al diagnòstic AEAT — 20/10/2026

**Nou canvi en #1147, no a main:** el [repositori de mètriques](2026-10-20-datetime-diagnostics.md) valida dates de capçal, data accionable mínima i `aeat_worker_state.NEXT_SEND_AT` abans de retornar un preflight. `0000-00-00`, dies/hora inexistents i valors no textuals produeixen error fail-closed, mentre que `9999-12-31 23:59:59` continua representant el HOLD persistent. [SHA i proves acotades](../../05-proves-i-evidencies/UC-054/2026-10-20-datetime-diagnostics-no-db.json). Els 16/16 PASS corresponen a **l'algorisme PHP aïllat**; el runner PDO de 34 casos és **CODIFICAT, NO EXECUTAT**, com MySQL/AEAT/HTTP/PRE. Cap canvi d'operació fiscal, de 503 ni de decisions pendents.


## CLI d'enviament AEAT — bootstrap redactat (21/10/2026)

S'ha protegit `sif/scripts/run-aeat-worker.php` davant excepcions del carregador privat, la configuració dels reintents, el gate de release i el preflight, **abans del transport**. [Contracte i tests sense BD](2026-10-21-worker-bootstrap-fail-closed.md). Aquest és un enduriment de gestió d'errors en la candidata #1147, no un canvi de semàntica de cua ni una autorització per enviar AEAT. Cap merge/entorn acreditat.


## Control de desenvolupament de la candidata — 21/10/2026

[Estat d'implementació del codi UC-054 a #1147, SHA, proves, propietats i bloquejos independents](2026-10-21-estat-implementacio-branca.md). Aquesta nota separa el desenvolupament en branca del criteri fiscal pendent, la recuperació d'UC-077 i les proves/autoritzacions d'entorn. El codi només en branca no és `main` ni desplegament.


## Coherència del lock de la cua en PROCESSING — 21/10/2026

[Regla i regressió en la candidata](2026-10-20-metrics-fail-closed.md#addenda-de-coherència-del-capçal-processing--21102026): un capçal `PROCESSING` sense `LOCKED_AT` és inconsistència i el lector UC-054 rebutja el diagnòstic com a preparat; cap mutació fiscal. Proves de BD/AEAT i decisió DEAD_LETTER separades.


## Noves proves realment executades — 21/10/2026

[Manifest exact-source del runner oficial de mètriques: 38/38 PASS amb PDO simulat, política 27/27 i mètriques complementàries 19/19](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json). Hashes Git i `php -l` 4/4 PASS. Els tests addicionals se solapen i no equivalen a un E2E ni a MySQL real. La integradora #1147 continua sense merge/GO; UC-077 i la proposta DEAD_LETTER mantenen els seus pendents.


**Evidència d'execució actualitzada 21/10/2026:** [tres runners oficials UC-054: 38/38 mètriques, 9/9 intents i 5/5 fixtures de manifest, total 52/52 PASS](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json) sobre blobs Git exactes. MySQL, manifest real --check-current, E2E i CI continuen pendents; cap merge, flags, FTP ni desplegament.


**Evidència completa del subconjunt offline UC-054 (21/10/2026):** [5 runners oficials, 112/112 PASS, 8 SHA coincidents i 7 PHP lint + 1 Node check PASS](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json). Resultat parcial de desenvolupament, no E2E ni criteri de GO. Polítiques/recuperació UC-077 i decisió DEAD_LETTER pendents.


## Reconciliació de codi i manifest amb main — 21/10/2026

[Conciliació de les 120 rutes de #1147 i verificació física de 1.768/1.768 entrades SIF/WEB](2026-10-21-reconciliacio-candidata-main.md), amb [matriu de SHA tres-vies](../../05-proves-i-evidencies/UC-054/2026-10-21-reconciliacio-tres-vies-i-closure.json). Manifest de PAY adaptat de manera additiva a main, sense substitució. **Codi desenvolupat en PR draft, NO merge, NO-GO PRE/PROD**; validació d'entorn, UC-077 i política DEAD_LETTER pendents.


## Gate coherent del llindar de lock obsolet — 21/10/2026

**Correcció desenvolupada a #1147:** `SIF_AEAT_STALE_LOCK_SECONDS` es validava només amb un enter positiu al CLI/API, però `FiscalQueueMetricsRepository::snapshot` exigeix un mínim de **60 s**. Això feia que un valor explícit 1–59 arribés al lector i es classifiqués com a error d'accés a la base de dades, quan és configuració invàlida. `AeatQueueOperationalAlerts::staleLockSeconds` centralitza ara el mateix mínim del lector, rebutja zero, no numèrics, overflow i 1–59. El default absent continua sent 900.

El **preflight CLI** valida el llindar en el seu `try/catch` de configuració, abans de `ConnectionFactory::make`, i retorna `CONFIGURATION_INVALID` sense tocar la BD. L'**API interna HMAC** utilitza el mateix parser dins la seva branca `preflight`, amb error genèric en una configuració invàlida, sense executar cap SOAP. Només canvia la classificació primerenca del diagnòstic; `SerialWorker`, `FiscalQueueProcessor`, l'algorisme de stale lock, els retries i els estats fiscals queden intactes.

**Regressions:** deu casos purs nous al runner existent `run-uc054-queue-alerts-pure.php` (mínim 60 vàlid, 59 invàlid, absència 900 i entrades malformades), i reforç del contracte de font CLI/API. **No confondre la codificació d'aquests tests amb la seva execució:** proves PHP del nou commit pendents de certificar; també MySQL real, concurrència, HTTP i entorns. `PROP-UC054-QUEUE-HEAD-2026-10-18-01` continua pendent de ratificació. No merge, DDL, flags, SOAP ni desplegament.


### Evidència executada del llindar mínim de 60 segons — 21/10/2026

La correcció de `SIF_AEAT_STALE_LOCK_SECONDS` del commit [`1434c04f`](https://github.com/orgmeriemprismacat-del/verifactu/commit/1434c04f38fbd8501098ef7db94948fd4ac1088d) està verificada amb els **5 runners oficials** reproduïts amb SHA Git exactes: **64/64 alertes (10 nous casos del llindar), 38/38 mètriques, 9/9 intents, 6/6 capçal i HOLD, 5/5 fixtures del manifest = 122/122 PASS** (PHP 8.4.24 / Node 22.16.0). PHP lint **7/7** i Node sintaxi **1/1 PASS**. Verificació estàtica CLI/API del cablejat **8/8**; el runner de contracte PHP complet encara NO EXECUTAT. [Evidència amb SHA i límits](../../05-proves-i-evidencies/UC-054/2026-10-21-stale-threshold-minimum-60-offline.json).

Les proves no inclouen MySQL real, HTTP, certificat ni enviament AEAT. Es manté la proposta DEAD_LETTER pendent de ratificació, el front UC-077 propi, 503 Intranet i NO-GO PRE/PROD. Cap merge, migració, FTP, flags ni desplegament.

## Implementació continuada · 26/10/2026 · #1297

[Recorregut, correccions runtime, procedència i proves de la composició](2026-10-26-implementacio-recuperacio-i-retry.md). **SUPERADA PER aquesta implementació en candidata** la dependència de codi pendent del rellotge de recuperació: #922 aporta cutoff de MySQL i deadline RETRY amb el mateix rellotge, portats sense duplicació a #1297. 192 assercions + 1 invariant offline PASS; entorn/MySQL/AEAT ajornats. La proposta operativa segueix pendent, main sense merge i les dues entrades Intranet 503. No declaració de UC global acabada ni desplegada.

### Entrada directa al worker · continuació 26/10/2026

[Constructor SerialWorker fail-closed abans de BD](2026-10-26-constructor-worker-fail-closed.md): validació de política retry també per a consumidors que no passen pel CLI, amb regressió negativa/positiva i sense canvi de configuració vàlida. Desenvolupament en #1297, no a main; proves d'entorn i decisió operativa pendents.

## Regla preexistent confirmada i rectificació · 26/10/2026

[Regla vigent de tres intents de cua i incidència](2026-10-26-regla-vigent-reintents.md). **SUPERADA PARCIALMENT** la conclusió del dictamen global anterior que exigia una nova decisió per aquest recorregut: es manté el contracte ja documentat i no es promou la proposta d'alertes a nou requisit essencial. La família fiscal posterior #723 segueix independent; vegeu el nou dictamen de composició per al resultat actual de certificació i merge.

## Dictamen vigent de desenvolupament · 26/10/2026

[Certificació completa de la implementació UC054 i autorització condicional d'integració complerta](2026-10-26-certificacio-implementacio-completa.md). **SUPERADA PER aquest dictamen** la conclusió global negativa anterior: regla de tres intents ja documentada, fronteres amb correcció fiscal posterior traçades, fallada de lectura SQL corregida i composició amb main reconciliada. UC054 completa en el codi candidat compost; integració efectiva a main segons l'estat verificable de #1297. Entorn/activació i altres UC segueixen separats; 503 i PROD OFF preservats.
