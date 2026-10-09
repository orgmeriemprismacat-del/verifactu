# UC-009 — Auditoria reconciliada sobre `main` (09/10/2026)

> **Abast:** remetre registres fiscals a l'AEAT i operar/reconciliar la cua. **No és una acreditació de producció.**  
> **Referència de codi contrastada:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.  
> **Branca d'aquesta reconciliació:** `audit/uc-009-reconciliacio-selectiva-2026-10-09`.  
> **PR de desenvolupament anterior:** [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213), HEAD `9a583db69eeaddf02b343050e1c833fdc752df71`, oberta en esborrany i **divergida** (214 commits ahead / 193 behind respecte de main a l'inici de l'auditoria). **No fusionar íntegrament**.

## 1. Recuperació de feina ja feta

- Fusionats a `main`: PR [#17](https://github.com/orgmeriemprismacat-del/verifactu/pull/17) (fencing/intents), [#23](https://github.com/orgmeriemprismacat-del/verifactu/pull/23) (panell/REVIEW), [#24](https://github.com/orgmeriemprismacat-del/verifactu/pull/24) (coherència), [#133](https://github.com/orgmeriemprismacat-del/verifactu/pull/133) (revalidació/UML/CI històric).
- PR #213 conté GAP09-29…52: env i release del ledger, schema/F3 gates, conciliació de l'evidència, preflight, plantilles, tests i documentació. **Implementat només a la branca #213**, llevat de components preexistents a main.
- Històric preservat a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-009.md` i `documentacio-pendent-validacio/07-uml-integrat/uc-009-*.md`. Les rutes antigues `documentacio/06-fitxes-funcionals/` i `documentacio/07-uml-integrat/` **no són rutes vigents a main**.
- La documentació de #213 es compara, **no es copia automàticament**: refereix `documentacio/` anterior a la reorganització, no acredita desplegament i no reflecteix necessàriament el main nou.
- Aquesta és una **reconciliació incremental** amb el codi disponible; el paquet complet de #213 continua pendent de port selectiu, revisió de compatibilitat i proves.

## 2. Quatre estats, sense inferències de producció

| Estat | Evidència i conclusió |
| --- | --- |
| **ORIGINAL** | `original/intranet/` té codi històric en subcarpetes; `original/intranet/ajax/` no exposa un bridge `sifAeat.php` en l'inventari directe. No atribuir una pantalla UC-009 antiga a `original/` sense comparació addicional; `original/` **immutable**. |
| **ACTUAL PRODUCCIÓ** | **NO VERIFICAT**: sense comprovació del servidor desplegat, rutes, hash executiu, secrets, rols, certificats, menú, migracions ni evidència d'enviament AEAT TEST real. |
| **DESENVOLUPAT / main** | Worker TEST/PROD amb comprovació de mode i release gate; cua/attempts amb fencing, resposta i evidència; API HMAC amb rols; UI a `codi-drive/intranet-actual/`. Però manca hardening de #213 al HEAD main consultat. |
| **DESENVOLUPAT / PR #213** | Codi proposat per a schema/F3 gates i release-id ancorat, entre altres mesures; **NO integrat**, **NO validat al HEAD actual**. |
| **FINAL** | Codi #213 portat per peces compatibles amb main, provat amb PHP/MySQL, CI real, PRE acceptada amb certificat, enviament AEAT TEST i proves de roles/REVIEW/UNCERTAIN; PROD **NO-GO** fins aprovació expressa. |

## 3. Fitxa funcional contrastada

**Objectiu:** enviar en ordre fiscal un registre immutable a l'AEAT, enregistrar cada intent i resultat, i permetre consulta/reconciliació estrictament autoritzades sense segon enviament SOAP per a intents amb resultat incert.

**Actors:** worker SIF (emissor), operador intern amb rol READ, operador amb READ + RECONCILE (conciliació) i servei AEAT remot. Els rols exactes i l'assignació operativa depenen de la configuració d'entorn, no acreditada.

**Precondicions:** registre fiscal ja persistent i encadenat, cua/attempt amb dades vàlides, certificat privat, configuració d'entorn i endpoint canònics, `AeatPreflight` acceptable, origen i autorització de l'operador. **FINAL** exigeix també schema/migracions i política F3 validades abans de xarxa.

**Flux worker main:** CLI amb exactament un de `--send-test` o `--send-production` → comprovar mode i entorn → endpoint corresponent → `AeatReleaseGate` per a PROD → `AeatPreflight` → `SoapTransport` + `SerialWorker::runOnce()` → cua i intent → evidència/resposta/estat. El resultat remot incert no autoritza retry cec; cua `REVIEW`.

**Flux operador:** sessió a `sif-registres-aeat.php` → consultes `summary/list/detail/preflight` → bridge JSON same-origin → signatura HMAC al client servidor → API interna, que aplica READ i doble permís per `reconcile/reconcile_evidence` → transacció de reconciliació sense segon SOAP. Per a mutacions, el bridge exigeix CSRF.

**Alternatives:** cap rol READ (denegat), sense permís RECONCILE (denegat), CSRF invàlid (denegat), `REVIEW` amb última attempt terminal (conciliació controlada), `UNCERTAIN` amb evidència verificable (conciliació d'evidència), `PENDING/RETRY` sota serialització, lock obsolet i `DEAD_LETTER` sota política de cua.

**Postcondicions:** attempt i resposta/punts d'evidència persistits; estat de cua i registre coherents o incidència; acció humana auditada. No mutar una factura ja emesa ni reenviar SOAP durant una conciliació.

**Seguretat observada:** `SifInternalAeatClient::request()` signa la petició, `operations.php` autentica, verifica rols i mètode POST, `ajax/sif/sifAeat.php` comprova sessió + CSRF per mutacions. **NO VERIFICAT**: desplegament real de TLS, secrets, perfil de rols, CSRF/menú en runtime productiu ni proves E2E.

## 4. Contrast de codi amb referències verificables (blobs de main)

| Fitxer / línia | Troballa al main | SHA de blob |
| --- | --- | --- |
| `sif/scripts/run-aeat-worker.php:20-60, 62-96` | Selector TEST/PROD i release gate; **no fa MigrationRunner ni audit F3** abans del `SerialWorker` | `0c672b13edff11e6296d120f5fa5ebf88ef0e8a5` |
| `sif/scripts/preflight-aeat-worker.php:16-21, 31-69` | `ready_to_send` pren prematurament `preflight.ready`, errors `Throwable::getMessage()`; no gate de migració | `3cd35bf41e56ddd7690790cd842c787c61f1d729` |
| `sif/src/Repository/AeatSubmissionAttemptRepository.php:9-54` | `begin()` persisteix literalment `ENVIRONMENT='preproduction'`; no `RELEASE_ID` | `6066a1533e882659eb2490e3aa496a8b458ea98f` |
| `sif/src/Aeat/SerialWorker.php:13-30` | Crea processador amb repositori d'intents; interfície actual sense entorn/release passats explícitament | `5fbac5da8d9d99f610ea316f02fc7c84bdd1897d` |
| `sif/public/api/aeat/operations.php:1-149` | POST + HMAC + READ/RECONCILE; `preflight` no inclou schema/F3; `catch` crida `JsonResponse::fromThrowable` | `e2308f9a613177ac17e45f42e8d4417064d8c89a` |
| `codi-drive/intranet-actual/sif-registres-aeat.php:13,38-41,65-176` | Shell de sessió + CSRF; resum, filtre, detall, preflight, modal | `30608ac6bade61f2192743ebb5ffaa575b951300` |
| `codi-drive/intranet-actual/js/sif-registres-aeat.js:41-54,68-115,179-233` | Fetch same-origin, llista/detall, conciliació terminal/evidència, preflight | `7c3cfbabfa1ab472c1d29429ea0500493969b141` |
| `codi-drive/intranet-actual/ajax/sif/sifAeat.php:34-69` | Sessió, actor, CSRF per reconcile i pas al client intern | `402c67bf92838c0bcc339e7a35c0f135f5206b3c` |
| `codi-drive/intranet-actual/SifInternalAeatClient.php:33-87,119-143` | HMAC i URL HTTPS exigida | `c35d809407e77726e2b64aae0e55f109458c4719` |
| `.github/workflows/uc-009-audit.yml:3-43` | Triggers documentalment antics; no cobreixen nou `UC-009/` ni migració #213 | `50d9a1e0d60a495bedd40d690cf688327c59357e` |

## 5. Mancances contrastades que no s'han de marcar resoltes

- **P0 — ENVIRONMENT incorrecte en PROD:** `AeatSubmissionAttemptRepository::begin()` posa `preproduction` fins i tot en worker PROD. La #213 conté proposta, no al main.
- **P0 — schema/F3 bypass:** worker main no executa els gates que sí proposa la #213. Hi ha risc de passar del preflight directament a xarxa amb BD/esquema o política fiscal no qualificats.
- **P0 — RELEASE_ID sense persistència:** la migració `sif/database/migrations/2026_10_08_000001_add_aeat_attempt_release_id.sql` **no existeix al main**. Present a la #213; provar migració/rollback/compatibilitat abans d'aplicar.
- **P1 — preflight inconsistent:** CLI `ready_to_send` potencialment contradictori amb `ok=false`, error intern visible; API no reflecteix schema/F3 en `ready`. #213 proposa fix i tests.
- **P1 — evidència/conciliació:** revisar contracte `ENVIRONMENT/ENDPOINT_CODE/RELEASE_ID`, hash HTTP, latest attempt i conciliació sense SOAP en portar les peces de la #213. No acceptar migració sola sense serveis i tests.
- **P1 — codi de la pantalla:** encara a `codi-drive/` com a procedència. **No traslladar tot el directori** a `intranet/` sense diferències, dependències de sessió/plantilles, menu i comprovació d'E2E.
- **P1 — CI:** el run [37795455758](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37795455758) va acabar `failure` amb `steps=null`: **no es va executar PHP ni MySQL**. No equival a prova funcional fallida ni passada.
- **P0 operatiu — PRE real:** manca evidència de desplegament, certificat, request/response TEST, rols, menú, migracions i reconciliació amb MySQL d'entorn.

## 6. Reorganització i decisions per fitxer

- `original/**`: **conservar intocat**; ampliar comparació d'entrades/menús si hi ha equivalents històrics.
- `sif/**`: **conservar al lloc original**; integrar per commits petits els canvis de #213 que superin compatibilitat i proves; no duplicar en altres carpetes.
- `codi-drive/intranet-actual/{sif-registres-aeat.php,js/sif-registres-aeat.js,css/sif-registres-aeat.css,SifInternalAeatClient.php,ajax/sif/sifAeat.php,preflight-sif-registres-aeat-menu.php}`: **fonts de contrast**, candidat a extracció selectiva cap a `intranet/`; pendent inventari de dependències/consumidors i prova del menú real. No atribuir desplegament.
- `intranet/`: conservar components ja compartits d'altres UC; no substituir-los per còpies.
- `web/`, `intranet-alumne/`, `intranet-tutor/`: sense fitxer específic a traslladar derivat de l'evidència revisada.
- `documentacio-pendent-validacio/**`: conservar històric; nous documents contrastats només a `documentacio/04-casos-us/UC-009/`.
- `00-control/`: mantenir el control global; no reescriure inventaris compartits mentre altres UC treballen.
- `.github/workflows/uc-009-audit.yml`: corregir triggers de documents UC-009 i incloure dependències de runtime en una PR petita; això **no resol** el problema d'assignació de runners.

## 7. Proves, evidències i criteri de sortida

**Proves locals executades en aquesta reconciliació:** cap prova PHP/MySQL E2E (el connector GitHub permet llegir codi i PR, no ofereix runner de projecte ni secrets AEAT). **Comprovacions efectives:** llistats GitHub, SHA de blobs, comparació `main...#213`, lectura de mètodes, run i jobs de CI, inventari documental. No declarar tests com a PASS.

**Tests escrits a revisar/executar:** `sif/tests/run-uc009-tests.php`, `AeatWorkflowTest`, `AeatWorkerPreflightScriptTest`, `AeatEvidenceReconciliationServiceTest`, `AeatReviewReconciliationServiceTest`, `AeatIntranetUiContractTest`, `SifSchemaTest`, `AeatReleaseGateTest` i `AeatPreflightTest`. A la #213 hi ha proves noves; han de passar contra la branca portada **amb MySQL controlat**, a més de lint PHP/JS.

**Dependències:** UC-001/004 (factura/registres fiscals), UC-008 (configuració/entorn), UC-010 (operació/integritat) i PR #180/#229 (canvis fiscals compartits). Evitar xocs amb PR de Redsys/altres UC en repositoris i configuració comuns.

**Criteri de tancament tècnic:** hardening selectiu integrat, cap divergència accidental amb main, CI amb passos reals PASS al HEAD, matríus/UML coincidents amb codi. **Criteri operatiu:** preproducció real, certificat privat, enviament AEAT TEST i conciliació/autorització evidenciades. **PROD:** NO-GO fins a aprovació específica.

**Estat d'aquest tall:** **AUDITAT PARCIALMENT / DOCUMENTAT INCREMENTALMENT / NO VERIFICAT A PREPRODUCCIÓ / NO ENTREGABLE OPERATIVAMENT**.
