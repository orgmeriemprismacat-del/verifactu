# UC-008 · Revalidació i hardening de la frontera d'entorn · 08/10/2026

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base main observada:** `8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca:** `fix/uc-008-preproduction-boundary-final-2026-10-08`  
**PR:** #236 (draft)  
**Objectiu:** tancar els buits detectats en la reauditoria UC-008 abans d'executar l'acceptació real de preproducció.

## 1. Veredicte

El nucli del UC-008 continua implementat: lifecycle, persistència, idempotència, concurrència, API interna, panell, bridge read-only, Redsys→incident i AEAT→incident.

La reauditoria ha detectat un buit a la frontera d'entorn: diverses superfícies d'UI contenien URLs absolutes de producció incompatibles amb una validació real a `intranet-pre` / `pay-pre`.

Aquest buit s'ha corregit al PR #236. L'estat correcte després del hardening és:

`AUDIT_REVALIDATED + CORE_CODE_COMPLETE + ENVIRONMENT_BOUNDARY_HARDENED + CURRENT_CI_INFRA_BLOCKED + ENVIRONMENT_ACCEPTANCE_PENDING`

## 2. Canvis de codi

### 2.1. Intranet UC-008 same-origin

`codi-drive/intranet-actual/js/sif-verifactu.js`:

- `/ajax/sif/sifIncidents.php`;
- `/ajax/sif/sifPanelLaunch.php`;
- elimina dependència explícita de `https://intranet.prisma.cat`.

`codi-drive/intranet-actual/sif-verifactu.php`:

- assets PrisMa en rutes relatives;
- navegació AEAT same-origin;
- retorn d'error de sessió same-origin.

### 2.2. API interna i launch vinculats a entorn

`SifInternalIncidentClient` restringeix l'API d'incidències a hosts `pay*.prisma.cat` per HTTPS, aplica la correspondència d'entorn i exigeix que la URL real coincideixi amb el path HMAC signat, sense credentials/query/fragment ni ports no HTTPS. `SifPanelLaunchToken` manté la mateixa allowlist i afegeix la regla:

- `SIF_ENV=preproduction` → únicament `pay-pre.prisma.cat`;
- `SIF_ENV=production` → únicament `pay.prisma.cat`;
- `SIF_ENV=test` → únicament `pay-test.prisma.cat`;
- `SIF_ENV=development|dev` → únicament `pay-dev.prisma.cat`.

Un host incompatible provoca error abans de fer la crida interna o abans de generar el handoff. L'excepció HTTP de tests queda limitada a localhost explícit i continua validant que el path real coincideixi amb el path HMAC signat. En entorns sense configuració explícita, el launch ja no cau silenciosament al host productiu.

### 2.3. Retorns i deep-links del panell

`sif/config/sif.php` incorpora `SIF_INTRANET_BASE_URL` amb default per entorn.

`sif/public/sif/incidencies/index.php` valida:

- HTTPS;
- host `intranet*.prisma.cat` permès;
- absència de credentials/query/fragment.

`app.js` construeix a partir d'aquesta base:

- retorn a `/sif-verifactu.php`;
- deep-link de factura;
- deep-link de registre AEAT.

### 2.4. Feedback d'errors de lifecycle

Les mutacions del panell passen per `runMutation()`. Errors `409/422/500` queden visibles a l'operador en lloc de quedar només com una Promise rejection.

### 2.5. Preflights d'entorn

- el preflight SIF valida ara també `SIF_INTRANET_BASE_URL` contra l'entorn;
- s'ha afegit `preflight-sif-verifactu-bridge.php` a la intranet: CLI-only, read-only i sense xarxa;
- el bridge preflight valida API interna, launch, paths HMAC, secrets i contracte same-origin abans de menú/E2E.

## 3. Proves afegides

- `PanelLaunchSecurityTest`: aïllament prod/preprod i absència de fallback implícit a producció;
- `IncidentPanelIntranetBoundaryTest`: client servidor→servidor preprod→pay-pre i rebuig de pay productiu;
- `IncidentPanelIntranetBridgePreflightScriptTest`: preflight intranet correcte, rebuig de targets productius/path divergent/secrets febles i garantia read-only;
- `IncidentPanelPreflightScriptTest`: base d'intranet coherent amb preproducció;
- `IncidentPanelIntranetBoundaryTest`: endpoints/assets same-origin;
- `IncidentPanelUiContractTest`: base d'intranet configurable, absència de hardcodes productius i feedback d'errors.

## 4. Evidència CI

L'últim baseline global verd anterior al hardening és:

- run `37240661111`;
- 04/10/2026;
- `1343 passed / 0 failed`;
- inclou lifecycle, concurrència, HMAC, panell, preflight, evidence gate, manager E2E, Redsys i AEAT vinculats al UC-008.

Els workflows del PR #236 han acabat en aproximadament 3–4 segons sense cap step disponible. En concret, el run `37746294071` de **SIF PHP MySQL tests** sobre `2768a2e21f0bf5b1d79955fe90ff05d9d20de14b` crea el job `113208462556`, però GitHub retorna `runner_id=0`, `runner_name=""`, `runner_group_id=0` i `steps=[]`. En el re-run de `SIF PHP MySQL tests`, el job retorna `runner_id=0`, `runner_name=""` i `steps=[]`, és a dir, no arriba a assignar-se cap runner ni a executar codi. Han fallat simultàniament workflows independents (SIF, Intranet AO i diversos UC), reproduint el patró observat al main. No hi ha evidència per atribuir aquest error al codi UC-008.

Per tant:

- **última regressió executable UC-008:** PASS;
- **CI del SHA del PR #236:** no executable per infraestructura en aquesta passada;
- **no s'ha de marcar UC-008 com a regressió funcional fallida**.

## 4 bis. Reauditoria del delta posterior del 08/10

En la revisió dels commits posteriors del mateix PR s'han detectat i corregit tres incoherències addicionals abans de l'acceptació d'entorn:

1. **Límit de consulta del panell:** l'UI i el preflight havien quedat alineats a 100, però `sif/config/sif.php` mantenia default 50. El runtime queda ara a 100 per defecte.
2. **Fallback d'intranet en entorn desconegut:** `local/unknown` rebia implícitament `https://intranet-test.prisma.cat`. Ara el default és buit i el panell falla tancat si no hi ha un entorn/configuració remota explícita.
3. **Journal AEAT stale després d'un nou cicle d'incidència:** tant el camí legacy com `AeatReviewReconciliationService` podien trobar una acció `RESOLVE` idempotent d'un cicle anterior mentre la incidència estava de nou `OPEN/IN_PROGRESS`. Ara aquest cas retorna conflicte i força rollback; no es declara una incidència resolta si no s'ha escrit un journal del cicle actual.

S'han afegit regressions específiques per al default 100/fallback fail-closed i per als dos camins de reconciliació AEAT.

### 4 ter. Journal d'obertura automàtica

La reauditoria de traçabilitat ha detectat que els productors automàtics documentats creaven la capçalera amb `openDetailed()` però no sempre una acció inicial `OPEN`. El contracte queda unificat amb `openDetailedWithJournal()`.

A partir d'aquest tall, lifecycle manual, documents, AEAT i Redsys escriuen una alta nova com **capçalera + OPEN append-only**; els retries idempotents reutilitzen l'expedient sense duplicar el journal. Les proves de cada productor exigeixen explícitament aquesta acció.

### 4 quater. Cerca estructural de bypassos d'obertura

S'ha revisat la superfície executable del SIF buscant referències a `IncidentRepository`, `open()`, `openDetailed()` i `openDetailedWithJournal()`:

- **206** fitxers de `sif/src/Service`;
- **32** superfícies PHP de `sif/public`;
- **110** scripts PHP de `sif/scripts`.

No s'ha localitzat cap productor executable que continuï obrint una incidència nova mitjançant `openDetailed()` cru. Els productors trobats entren per `openDetailedWithJournal()`, `IncidentLifecycleService::open()` o `IncidentRepository::open()`, i aquests dos últims desemboquen també en la via journalitzada.

## 5. Pendent obligatori

Abans de `ENVIRONMENT_CLOSED` cal:

1. reexecutar CI sobre el SHA final quan els jobs tornin a iniciar steps;
2. desplegar/configurar `pay-pre` i `intranet-pre`;
3. confirmar `SIF_INTRANET_BASE_URL=https://intranet-pre.prisma.cat`;
4. comprovar handoff `intranet-pre -> pay-pre`;
5. comprovar retorns/deep-links `pay-pre -> intranet-pre`;
6. validar menú `/sif-verifactu.php` i exigir que el seu JSON incorpori `bridge.ok=true` amb client intern, launch i same-origin en verd;
7. executar read-only E2E;
8. executar gestor sintètic `ASSIGN -> ADD_EVIDENCE -> RESOLVE`;
9. conservar:
   - `uc-008-preproduction-evidence.json`;
   - `uc-008-menu-evidence.json`;
   - `uc-008-manager-e2e-evidence.json`;
   - `uc-008-closure-validation.json`.

## 6. Criteri final

No declarar:

`ENVIRONMENT_CLOSED`

fins que `uc-008-closure-validation.json` contingui `ok=true` sobre les tres evidències d'entrada reals de preproducció —inclòs el contracte del bridge dins de `uc-008-menu-evidence.json`— i el codi final disposi d'una regressió executable satisfactòria.
