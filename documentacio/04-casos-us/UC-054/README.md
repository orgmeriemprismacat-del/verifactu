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
