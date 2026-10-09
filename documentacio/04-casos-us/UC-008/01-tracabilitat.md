# UC-008 · Matriu de traçabilitat i inventari de superfícies

**Tall de codi contrastat:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`, 09/10/2026. **SHA de la columna «blob» = contingut Git del fitxer**, no commit ni SHA-256. La prova indicada és una *suite present al repositori*, no pas una execució acreditada per aquesta auditoria.

## Superfícies i accions

| Acció | Pàgina / selector | Endpoint i mètode | Servei / repositoris | Persistència | Fitxer de prova existent | Estat |
|---|---|---|---|---|---|---|
| Resum llistat SIF | `sif/public/sif/incidencies/index.php`, `#summary`, `#incident-rows`, `#filter-*` | `POST sif/incidencies/actions.php`: `summary`, `list` (l. 51–69) | `IncidentLifecycleService::summary()` l. 39, `list()` l. 27; `IncidentRepository::summary()/list()` | Lectura `errors_verifactu` | `IncidentPanelUiContractTest.php` | Implementat a main; no PROD verificada |
| Detall i timeline | `#detail`, `#timeline`, `#repair-links` | `POST actions.php`: `view` (l. 70–73) | `IncidentLifecycleService::view()` l. 49; `IncidentActionRepository::listForIncident()` | Lectura `errors_verifactu` i `sif_incident_action` | `IncidentPanelUiContractTest.php`, `IncidentLifecycleTest.php` | Implementat a main |
| Obrir una incidència | Origen manual/integració; no hi ha formulari d'obertura en el panell SIF examinat | `POST sif/public/api/incidents/manage.php`, `action=open` (l. 85–88) | `IncidentLifecycleService::open()` l. 64; `IncidentRepository::openDetailed()` l. 41 | INSERT a `errors_verifactu`, acció `OPEN` al journal | `IncidentLifecycleTest.php`, `IncidentConcurrencyTest.php` | Implementat; delta atòmic candidat a #236 |
| Assignar | `#assign-form`: `assignee_id`, `severity`, `reason_code` (index.php l. 139–145) | `POST actions.php` `assign` (l. 80–83) | `IncidentLifecycleService::assign()` l. 127, `IncidentActionRepository::append()` l. 16 | Actualitza capçalera + INSERT `ASSIGN` | `IncidentLifecycleTest.php` | Implementat |
| Afegir evidència | `#evidence-form`, `evidence_ref` (index.php l. 148–153) | `POST actions.php` `evidence` (l. 84–87) | `IncidentLifecycleService::addEvidence()` l. 192, `append()` | INSERT `ADD_EVIDENCE`; manté estat | `IncidentLifecycleTest.php` | Implementat |
| Resoldre | `#close-form` `close_action=resolve`, `evidence_ref` (l. 156–163) | `POST actions.php` `resolve` (l. 88–91) | `IncidentLifecycleService::resolve()` l. 244, `close()` l. 313 | `RESOLVED_AT`, criteris i INSERT `RESOLVE` | `IncidentLifecycleTest.php` | Implementat; evidència requerida |
| Descartar | `#close-form` `close_action=dismiss` (l. 156–163) | `POST actions.php` `dismiss` (l. 92–95) | `IncidentLifecycleService::dismiss()` l. 249, `close()` l. 313 | Actualitza a `DISMISSED`, journal | `IncidentLifecycleTest.php` | Implementat |
| Reobrir | `#reopen-form`, `reason_code` (l. 166–170) | `POST actions.php` `reopen` (l. 96–99) | `IncidentLifecycleService::reopen()` l. 254 | `OPEN` + journal `REOPEN` | `IncidentLifecycleTest.php` | Implementat; només després de tancament |
| Consultar intranet | `codi-drive/intranet-actual/sif-verifactu.php`: `#sif-verifactu-summary` / `#sif-verifactu-incidents` (l. 79–91) | `POST ajax/sif/sifIncidents.php`, només `summary/list/view` (l. 45–51) | `SifInternalIncidentClient::request()` → HMAC → `POST api/incidents/manage.php` | Read-only al SIF | `IncidentPanelIntranetBoundaryTest.php` | Implementat a còpia desenvolupada, deploy no verificat |
| Launch panell | Botó `#sif-open-incidents` i `#sif-open-versions` (intranet l. 74–77) | `POST ajax/sif/sifPanelLaunch.php` (l. 1–98); form signat SIF | `SifPanelLaunchToken::create()` + `PanelLaunchAuthenticator` + `IncidentPanelSession` | Sessió/replay + permisos | `IncidentPanelLaunchAuthenticatorTest.php`, `PanelLaunchSecurityTest.php` | Implementat; separació d'entorn #236 pendent |
| Obertura automàtica | Worker sense pantalla | Callback/cua | `RedsysCallbackWorker` i `FiscalQueueProcessor` / `AeatReviewReconciliationService` | `errors_verifactu`, journal quan pertoqui, registres de subsistema | `RedsysCallbackWorkerTest.php`, `FiscalQueueProcessorTest.php`, `AeatReviewReconciliationServiceTest.php` | Codi existent; interaccions amb #236 pendents de revalidar |
| Preflight/acceptació | Scripts operatius | CLI read-only i E2E sintètic | `sif/scripts/preflight-incidents-panel.php`, `validate-uc008-evidence.php`, `verify-incident-manager-evidence.php` | Evidència JSON, no altera factures | `IncidentPanelPreflightScriptTest.php`, `IncidentPanelEvidenceValidationScriptTest.php` | Scripts existeixen; acceptació real NO VERIFICADA |

## Fitxers i SHA de codi contrastat en main

| Fitxer | Blob SHA | Línies / funcions útils |
|---|---|---|
| `sif/src/Service/IncidentLifecycleService.php` | `1def8ffda4662433af23926052ef1bdc07a8b629` | `list` 27, `summary` 39, `view` 49, `open` 64, `assign` 127, `addEvidence` 192, `resolve` 244, `dismiss` 249, `reopen` 254, `close` 313 |
| `sif/src/Repository/IncidentRepository.php` | `f10abc38d1048dfb19e360e2499a6b98331b956f` | `openDetailed` 41, `findById` 185, `list` 202, `summary` 242, `updateLifecycle` 283, `resolveAeatQueueReview` 332 |
| `sif/src/Repository/IncidentActionRepository.php` | `afab9cae71f585526c7c27835f4a0385c9b9d786` | `append` 16, hash+validació idempotent l. 54–80, INSERT l. 85–109 |
| `sif/public/api/incidents/manage.php` | `0cdb49140f8eaa9ae5c45febd11a4bc3bde55773` | POST-only l. 16; autenticació HMAC l. 37–51; router d'accions l. 67–116 |
| `sif/public/sif/incidencies/index.php` | `c85255ee5df1937e11043533c868e9b387939c6b` | filtres l. 106–116, detall l. 127–135, formularis l. 139–170 |
| `sif/public/sif/incidencies/actions.php` | `a3b3d80685a3ce9562b38441fe6f266640d201f7` | POST l. 15, sessió/CSRF l. 23–27, operacions l. 52–99 |
| `sif/public/sif/incidencies/app.js` | `fbc5a23ef80e5dfee913f16beeb5091ce6820e9f` | `call()` l. 53, `summary` 82, `list` 105, `view` 125; formularis l. 239–292 |
| `codi-drive/intranet-actual/sif-verifactu.php` | `a9c685846f6400be26d351dd24b15c20ff431ca6` | pàgina intranet, assets absoluts; `#sif-open-incidents` l. 74 |
| `codi-drive/intranet-actual/js/sif-verifactu.js` | `026de8c82f1aa47f87d9173263fa40a86d524877` | endpoints absoluts PROD l. 8–9; consulta l. 129–145; launch l. 153–180 |
| `codi-drive/intranet-actual/ajax/sif/sifIncidents.php` | `87aa720f9d4b8aab102a29baacdc75cf2732d20a` | POST/sessió/CSRF; allow-list read-only l. 45–51; rol/actor l. 53–71 |
| `codi-drive/intranet-actual/ajax/sif/sifPanelLaunch.php` | `482a98e77402cdb9a45fc75c22410ecbc471ca26` | POST/sessió/CSRF, panell i launch signat |
| `sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql` | `f46960e3f1e831b1bda3584bd7b0ccf26fda1703` | Capçalera additiva `errors_verifactu`, hash payload, claus úniques i índexs; `sif_incident_action` clau/hash d'acció |

## Deltas importants de la PR #236 (no integrats)

| Fitxer | SHA candidat #236 | Diferència rellevant |
|---|---|---|
| `sif/src/Service/IncidentLifecycleService.php` | `80cbf954172f839bfa480548b0b057e5a560be56` | `open()` delega `openDetailedWithJournal()`; llistat segura dades públiques; reintents després de rollback |
| `sif/src/Repository/IncidentRepository.php` | `5f94aa0d98dfdbdc10b1471abe15539714e850a4` | `openDetailedWithJournal()` (l. 185) i `aeatQueueReviewIncidentsForUpdate()` (l. 402) |
| `sif/public/sif/incidencies/index.php` | `dddabb2c5f3a805bc57bac786594cd1e31d4948f` | binding intranet depenent d'entorn i navegació |
| `sif/public/sif/incidencies/app.js` | `ee249a2619b11eaf5a6ab9816ecc57785b9a8c8b` | `intranetUrl()` l. 12; links d'entorn; UX/errors |
| `codi-drive/intranet-actual/SifInternalIncidentClient.php` | `8fb9b8d9e9e4084adcf0916f2e62d6877ad76ecb` | TLS/host/path/query/port/entorn; 32 bytes secret; validació l. 147–206 |
| `codi-drive/intranet-actual/SifPanelLaunchToken.php` | `69d9de368ee0aaa576abc360c503b7568e43c259` | binding `production/pay`, `preproduction/pay-pre`, `test/pay-test` i `dev/pay-dev` (l. 16–78) |

## Dependències i criteris de prova

- **UC-081** comparteix lifecycle i journal; no duplicar cap servei.
- **UC-003 / UC-063 (Redsys)**, **UC-009 / UC-010 (AEAT)**, **UC-001 / UC-004 (facturació)**: qualsevol canvi a repositoris, workers, reconciliació o documents fiscals necessita regressió dirigida i revisió de PR actives.
- Dades: `errors_verifactu` (capçalera), `sif_incident_action` (journal), referències opcionals `UUID_FACTURA` / `UUID_PAYMENT`, `RESOURCE_TYPE` / `RESOURCE_ID`. La migració està versionada, però **execució en producció no verificada**.
- Criteri: no marcar «PROVAT» per tenir un `*Test.php`; cal anotar comandament, SHA, runtime, BD, sortida i run executat. Vegeu [proves](03-proves-evidencies.md).

**Traçabilitat pendent:** comprovació de totes les rutes de `original/` versus copies, consumidors de menú i CSS intranet, proves en SQL real de l'estat final i fingerprint de deploy. No elevar aquesta matriu a verificació de producció.
