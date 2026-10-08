# UC-008 · Inventari de codi PHP/JS ACTUAL/FINAL · revalidat 08/10/2026

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Branca de hardening:** `fix/uc-008-preproduction-boundary-final-2026-10-08`  
**Base `main` del PR #236:** `8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Estat CI del PR:** workflows abortats en 3–4 s sense steps; no constitueixen una regressió funcional acreditada.

## 1. Objectiu

Aquest inventari respon de forma explícita a la pregunta de si l'UC-008 disposa del **codi real** que correspon a la fitxa funcional i als diagrames ACTUAL/FINAL.

**Conclusió:** sí. Les superfícies i serveis necessaris per a l'abast documentat existeixen al repositori. No s'ha detectat cap fitxer PHP/JS obligatori absent per completar el lifecycle UC-008. El que continua pendent és desplegament/acceptació d'entorn, no implementació.

## 2. Backend SIF · lifecycle i persistència

| Peça | Fitxer real | Blob SHA verificat | Estat |
| --- | --- | --- | --- |
| Servei lifecycle | `sif/src/Service/IncidentLifecycleService.php` | `1def8ffda4662433af23926052ef1bdc07a8b629` | IMPLEMENTAT |
| Capçalera incidència | `sif/src/Repository/IncidentRepository.php` | `5f94aa0d98dfdbdc10b1471abe15539714e850a4` | IMPLEMENTAT |
| Journal append-only | `sif/src/Repository/IncidentActionRepository.php` | `6adebadef1ee4990d306c52a7c8137343581f57c` | IMPLEMENTAT |
| Lifecycle + alta journalitzada | `sif/src/Service/IncidentLifecycleService.php` | `80cbf954172f839bfa480548b0b057e5a560be56` | IMPLEMENTAT |
| Document worker → incident OPEN | `sif/src/Service/FiscalDocumentJobProcessor.php` | `1377b24dfd826572e508c05e224333f5eb5fb642` | IMPLEMENTAT |
| AEAT worker → incident OPEN | `sif/src/Service/FiscalQueueProcessor.php` | `2a786e7c8482281aca991efd4f219785e596f155` | IMPLEMENTAT |
| API interna | `sif/public/api/incidents/manage.php` | `0cdb49140f8eaa9ae5c45febd11a4bc3bde55773` | IMPLEMENTAT |
| Migració lifecycle | `sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql` | `f46960e3f1e831b1bda3584bd7b0ccf26fda1703` | IMPLEMENTAT |

El servei real exposa:

- `list()`;
- `summary()`;
- `view()`;
- `open()`;
- `assign()`;
- `addEvidence()`;
- `resolve()`;
- `dismiss()`;
- `reopen()`.

La implementació aplica rols de lectura/gestió fail-closed, transaccions, idempotència, correlació, `FOR UPDATE`, recuperació de cursa per duplicate key tant a la capçalera com al journal d'accions, evidència obligatòria per `RESOLVE`, criteri de tancament i journal amb rol gestor efectiu. La reauditoria 08/10 ha alineat `IncidentActionRepository` amb `IncidentRepository`: després d'un duplicate concurrent força un current locking read per evitar l'snapshot antic de MySQL `REPEATABLE READ`.

## 3. Panell oficial SIF · P-INC-01/P-INC-02/P-INC-03

| Superfície | Fitxer real | Blob SHA | Estat |
| --- | --- | --- | --- |
| Entrada/HTML del panell | `sif/public/sif/incidencies/index.php` | `8c51643eef075b3b879d4b8e569f0e8771659029` | IMPLEMENTAT |
| Endpoint de sessió/accions | `sif/public/sif/incidencies/actions.php` | `a3b3d80685a3ce9562b38441fe6f266640d201f7` | IMPLEMENTAT |
| JS de llistat/detall/lifecycle | `sif/public/sif/incidencies/app.js` | `ee249a2619b11eaf5a6ab9816ecc57785b9a8c8b` | IMPLEMENTAT |
| Sessió del panell | `sif/src/Http/IncidentPanelSession.php` | `d1a3ecf6c3f222f3649f7c9bc11379cf7e768ba4` | IMPLEMENTAT |
| Autenticació del launch | `sif/src/Service/PanelLaunchAuthenticator.php` | `a794fe86c41fd37abfeb4ee9ca323d72a4d906ca` | IMPLEMENTAT |
| Configuració panell/retorn intranet | `sif/config/sif.php` | `e1c8cd7781c378562234635b1053243837673621` | IMPLEMENTAT · ENV-BOUND |

Correspondència amb activitats:

- **P-INC-01 · llistat:** `index.php + app.js + actions.php → list/summary`;
- **P-INC-02 · detall:** `app.js + actions.php → view`, timeline de `sif_incident_action`;
- **P-INC-03A · assignació:** `app.js → assign → IncidentLifecycleService::assign()`;
- **P-INC-03B · evidència:** `app.js → evidence → addEvidence()`;
- **P-INC-03C · resolve/dismiss:** formulari de tancament → `resolve()/dismiss()`;
- **P-INC-03D · reopen:** formulari de reobertura → `reopen()`.

El JS genera identificadors d'operació amb Web Crypto, crea claus idempotents per mutació, mostra els errors retornats per mutacions i no delega la decisió d'autorització al navegador. Els deep-links/retorns a intranet es construeixen des de `SIF_INTRANET_BASE_URL`, sense host de producció hardcoded.

## 4. Intranet VERI*FACTU · P-INC-04

| Peça | Fitxer real | Blob SHA | Estat |
| --- | --- | --- | --- |
| Pantalla resum read-only | `codi-drive/intranet-actual/sif-verifactu.php` | `2fd8df0bd7cf4475f52717c4db4f09fb45ee0641` | IMPLEMENTAT |
| JS resum/launch | `codi-drive/intranet-actual/js/sif-verifactu.js` | `17fc401500ad96c636547168d5e2f430f7127276` | IMPLEMENTAT |
| Client intern HMAC | `codi-drive/intranet-actual/SifInternalIncidentClient.php` | `db5bb00df901318913c9876b4a72ab010a6a6557` | IMPLEMENTAT · ENV-BOUND |
| Token handoff panell | `codi-drive/intranet-actual/SifPanelLaunchToken.php` | `1953b3387d849233172a2a1e0cccf5a48c6dd9d2` | IMPLEMENTAT · ENV-BOUND |
| AJAX read-only | `codi-drive/intranet-actual/ajax/sif/sifIncidents.php` | `87aa720f9d4b8aab102a29baacdc75cf2732d20a` | IMPLEMENTAT |
| AJAX launch panell | `codi-drive/intranet-actual/ajax/sif/sifPanelLaunch.php` | `482a98e77402cdb9a45fc75c22410ecbc471ca26` | IMPLEMENTAT |
| Preflight bridge/config | `codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php` | `7c9fd37c367ce227c616501315ba161c7fef854d` | IMPLEMENTAT |
| Preflight menú BD | `codi-drive/intranet-actual/preflight-sif-verifactu-menu.php` | `3962674f58994c8447be2f44a59a61cae2be8f64` | IMPLEMENTAT |

La frontera està ben separada:

- intranet → **consulta/resum + launch**;
- SIF → **mutacions del lifecycle**;
- HMAC inclou actor, rols, timestamp, request id i hash del body;
- HTTP insegur només és admissible explícitament per localhost de proves;
- no hi ha mutació UC-008 directa des de la pàgina resum de la intranet;
- AJAX, assets i navegació interna de `sif-verifactu.php` són same-origin;
- `SifPanelLaunchToken` exigeix host exacte per entorn: `production→pay`, `preproduction→pay-pre`, `test→pay-test`, `development/dev→pay-dev`;
- `SifInternalIncidentClient` aplica el mateix binding exacte al trànsit servidor→servidor, només admet hosts `pay*.prisma.cat` per HTTPS, rebutja credentials/query/fragment/ports no previstos i exigeix que el path real coincideixi amb el path HMAC signat; l'excepció HTTP queda limitada a localhost de proves i continua validant el path.

## 5. Obertura automàtica · A-INC-05

| Origen | Fitxer principal | Blob SHA verificat / estat |
| --- | --- | --- |
| Redsys retries/conflictes | `sif/src/Service/RedsysCallbackWorker.php` | `af7550872bb1a36eddfa392954435ba3481b31f6` · IMPLEMENTAT |
| AEAT/review/dead-letter | `sif/src/Service/FiscalQueueProcessor.php` | IMPLEMENTAT i cobert per la documentació/CI UC-008/UC-009 |
| Reconciliació AEAT review | `sif/src/Service/AeatReviewReconciliationService.php` | `d47c97e227558e4092b3f001b1f2e458975a0656` · IMPLEMENTAT · stale-cycle fail-closed |
| Repositori incidència / legacy AEAT | `sif/src/Repository/IncidentRepository.php` | `5f94aa0d98dfdbdc10b1471abe15539714e850a4` · IMPLEMENTAT · stale-cycle fail-closed |

`RedsysCallbackWorker` ha estat revalidat i ara usa la via canònica `openDetailedWithJournal()` per garantir capçalera + `OPEN` immutable. Les proves de regressió afegides comproven:

- retry tècnic;
- rollback si falla la inserció de la incidència;
- redacció de dades sensibles;
- conversió a `INCIDENT` després d'esgotar intents.

Els canvis Redsys posteriors al PR #116 afecten peces compartides de validació/callback, però no han substituït ni eliminat el mecanisme UC-008 d'obertura d'incidència.

## 6. Reparació · A-INC-06

UC-008 **no implementa un `RepairRouter` genèric**. Aquesta absència és deliberada i coherent amb la frontera funcional:

- la incidència conserva recurs, correlació, evidència i estat;
- el panell ofereix deep-links cap al cas responsable;
- la reparació fiscal/econòmica real correspon a l'UC específic;
- UC-008 no repeteix automàticament cobraments ni modifica factures emeses.

Per tant, `A-INC-06 FINAL` és una derivació traçable, no una mutació genèrica dins del lifecycle d'incidències.

## 7. Tooling de preproducció i tancament

| Eina | Fitxer real | Blob SHA | Estat |
| --- | --- | --- | --- |
| Preflight panell | `sif/scripts/preflight-incidents-panel.php` | `950727405204da4df6e58441aacd2bd468c51ba5` | IMPLEMENTAT |
| E2E read-only | `sif/scripts/e2e-incidents-panel.php` | `b120c2aa965889fc2e638626dbcffa02b1a16e84` | IMPLEMENTAT |
| Verificador preproducció | `sif/scripts/verify-incidents-panel-preproduction.php` | `2019751f1fb5eb3107592f52fcf0da91a80d10f2` | IMPLEMENTAT |
| Preparador gestor | `sif/scripts/prepare-incident-manager-e2e.php` | `43ee53b4c032844c6f09efa12cb860668a37fdcb` | IMPLEMENTAT |
| Verificador evidència gestor | `sif/scripts/verify-incident-manager-evidence.php` | `e4d4c7cc3aeba23604c8f081c8d0a1c9b3239a10` | IMPLEMENTAT |
| Gate final d'evidències | `sif/scripts/validate-uc008-evidence.php` | `278053e5e84201794630dfda193304b7a84d139d` | IMPLEMENTAT |

Aquest tooling està implementat; `uc-008-menu-evidence.json` incorpora també el contracte del bridge intranet i el gate final el tracta com a obligatori. El pendent és executar-lo **contra preproducció real** amb rols/secrets/BD reals i conservar-ne les sortides.

## 8. Proves específiques localitzades

| Suite | Fitxer | Blob SHA | Cobertura |
| --- | --- | --- | --- |
| Lifecycle | `sif/tests/Integration/IncidentLifecycleTest.php` | `2ad4d13c84d70136216778c46091bdeda220b648` | transicions, idempotència, evidència, rols |
| Concurrència | `sif/tests/Integration/IncidentConcurrencyTest.php` | `96170e571a4ecc9b98322fb997caa615c9db9a8f` | obertura/assignació concurrent + mateixa key/payload amb reuse |
| API/HMAC | `sif/tests/Integration/IncidentInternalApiSecurityTest.php` | `d23237a9abd40863cd052395cddcbb3412e288ec` | signatura, timestamp, replay, permisos |
| UI contract | `sif/tests/Integration/IncidentPanelUiContractTest.php` | `e6b2dcb372759543a6ff04027b33eb09fe34d48b` | HTML/JS/API del panell + defaults runtime |
| Reconciliació AEAT | `sif/tests/Integration/AeatReviewReconciliationServiceTest.php` | `331f6b08a3aa9d85a5c0ecf4340b502d7ad14f99` | review persisted result + rollback stale journal |
| Frontera intranet | `sif/tests/Integration/IncidentPanelIntranetBoundaryTest.php` | `34271cac45f82a4367d6c1981ca4b86da0a33ca6` | read-only/launch |
| Launch auth | `sif/tests/Integration/IncidentPanelLaunchAuthenticatorTest.php` | `fca5155b56577c9e61ce7ab949b7a572c696f09e` | HMAC launch |
| Aïllament host launch | `sif/tests/Integration/PanelLaunchSecurityTest.php` | `c1a8b98bfd58b918851e0cafeb4bf7aaef3b8811` | prod/preprod/test/dev, host/path allowlist |
| Seguretat client intern | `sif/tests/Unit/SifInternalIncidentClientSecurityTest.php` | `41e9cbe4afd711f524d4a42c0a818dc3c5f57566` | prod/preprod/test/dev, HTTPS/localhost, host/path/query/port |
| Preflight SIF | `sif/tests/Integration/IncidentPanelPreflightScriptTest.php` | `7f61c2f6514351caac54ea39455965c0acd0b073` | rols, secrets, superfície, base intranet per entorn |
| Preflight bridge intranet | `sif/tests/Integration/IncidentPanelIntranetBridgePreflightScriptTest.php` | `96d2c5fbf279c483da7e33c9b486eeb65a7688bb` | API/launch prod-preprod, path signat, same-origin |
| Contracte menú + bridge | `sif/tests/Integration/IncidentPanelIntranetMenuPreflightContractTest.php` | `b44b8bb6fb48f352a0f0863efac32d664f773ef7` | menú read-only incorpora bridge contract + entorn/hosts segurs |
| Gate evidències | `sif/tests/Integration/IncidentPanelEvidenceValidationScriptTest.php` | `2fb3407cabddb333e1431e621183b59123734961` | closure JSON + bridge obligatori + pay-pre explícit + ordre/cicle/actor gestor |
| Evidència gestor | `sif/tests/Integration/IncidentPanelManagerEvidenceScriptTest.php` | `8cadf7ce572f64a27f2b4a33321c13dd15ecb209` | ASSIGN→ADD_EVIDENCE→RESOLVE mateix cicle/actor, verifier read-only |
| E2E tècnic | `sif/tests/Integration/IncidentPanelE2eScriptTest.php` | `02b57dc28c5cd9b2cf7fa05b83343775f8e4a054` | fail-closed + read-only |

| Verificació preprod | `sif/tests/Integration/IncidentPanelPreproductionVerificationScriptTest.php` | `3ca6c88d6ea2463404bd7857a0b5ccbcdaa3278d` | bundle de preproducció |

A més, `RedsysCallbackWorkerTest.php` cobreix la derivació Redsys→incidència i la suite AEAT cobreix la derivació de cues/review/dead-letter.

## 9. Matriu DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT

| Bloc | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Model i lifecycle | Sí | Sí | Sí, CI | — |
| Idempotència/concurrència | Sí | Sí | baseline MySQL/CI; recovery current-read i prova same-key noves pendents de CI executable | — |
| API interna HMAC | Sí | Sí | baseline CI sí; guard env/path nou pendent de CI executable | secrets reals d'entorn |
| Panell SIF | Sí | Sí | baseline contractes/E2E sí; hardening 08/10 pendent de CI executable | navegador real preprod |
| Intranet read-only | Sí | Sí | baseline CI sí; same-origin/env-bound nou pendent de CI executable | menú BD real |
| Redsys→incident | Sí | Sí | últim baseline executable verd + regressió OPEN nova pendent de runner | observabilitat real preprod |
| AEAT→incident | Sí | Sí | suite transversal + regressió OPEN/stale-cycle nova pendent de runner | evidència real preprod |
| Gestor ASSIGN→EVIDENCE→RESOLVE | Sí | Sí | preparador/verificador + ordre mateix cicle/actor escrit; CI del hardening pendent | execució humana/real |
| Gate final d'evidències | Sí | Sí | tests | quatre JSON reals |
| Reparació genèrica | N/A deliberadament | No | frontera verificada | es deriva a UC responsable |

## 10. Veredicte

No falta cap fitxa de codi imprescindible ni cap superfície executable UC-008 identificada per l'auditoria.

**ACTUAL:** coincideix amb el codi PHP/JS real localitzat.  
**FINAL:** difereix únicament en activació/configuració i evidència d'entorn real, no en una arquitectura pendent d'implementar.

Vegeu també:

- [fitxa funcional](../06-fitxes-funcionals/uc-008.md);
- [classes ACTUAL/FINAL](uc-008-classes-actual-final.md);
- [seqüències ACTUAL/FINAL](uc-008-sequencies-actual-final.md);
- [activitats ACTUAL/FINAL](uc-008-activitats-pagines-incidencies-actual-final.md);
- [revalidació contra main](uc-008-revalidacio-main-2026-10-03.md).


## 11. Addenda de revalidació · 08/10/2026

La reauditoria posterior ha detectat URLs absolutes de producció incompatibles amb l'acceptació de `intranet-pre`. El PR #236 les elimina, vincula tant el host de launch com el client intern d'incidències a `SIF_ENV`, falla tancat si manca un host de launch en entorns no configurats i configura els retorns/deep-links del panell mitjançant `SIF_INTRANET_BASE_URL`.

L'últim baseline global verd anterior al hardening continua sent el run `37240661111` del 04/10/2026, amb **1343 passed / 0 failed**. Els workflows del PR #236 han finalitzat en pocs segons sense cap step disponible, igual que els workflows recents de `main`; per tant, l'estat correcte és **CI no executable / pendent de reexecució**, no `UC-008 regression failed`.

Continuen pendents les quatre evidències reals de preproducció i `ENVIRONMENT_CLOSED`.


### Addenda inventari · OPEN automàtic journalitzat

Proves noves pendents d'execució CI per manca de runner:

- `DocumentsAndIncidentsTest.php` · blob `4eba3861ee9c62bd6e8aea6a9281fbeb2fd39d14`;
- `FiscalDocumentJobProcessorTest.php` · blob `672737ce456959943707d24310d8b132117560d8`;
- `FiscalQueueProcessorTest.php` · blob `9b3e0363344ef0a36204ed81e96bab7ab67f192d`;
- `RedsysCallbackWorkerTest.php` · blob `ec30c7980108a83c77c78cc4fc28b6b600b49112`.
