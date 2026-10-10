# UC-016 — Auditoria contrastada amb main (9-10-2026)

> **Estat: PARCIAL / NO-GO PREPRODUCCIÓ I PRODUCCIÓ.** Aquesta fitxa només acredita presència i contrast estàtic de codi GitHub; no s'ha inspeccionat cap desplegament, base real, callback Redsys real ni resultat E2E. Tall de referència: `main@a3f576f8cd0b55eb55b566a14543aaab14440860`. Documentació elaborada a la branca exclusiva `audit/uc-016-main-consolidacio-2026-10-09`.

## 1. Continuïtat real (no reiniciar l'auditoria)

- **PR #247: F-118 integrat a main**, merge commit `a29395060aa1cc1bb0cb44bc2a3b2c9268f95cc7` (08-10); 31 fitxers: staging comercial, intenció SIF signada, un sol receptor/factura GRUP per IDPAG, múltiples fraccions Redsys, sincronització legacy acumulada, cutover/drain i proves definides. Això és **IMPLEMENTAT al repositori**, no desplegat ni validat a preproducció.
- **PR #232: tancada sense merge**; font de F-118 posteriorment extreta a #247. No reinstal·lar-la.
- **PR #240: oberta/draft, alternativa F-119**; solapa checkout, intents, worker i preflight amb #247. **No fusionar ni traslladar** sense reavaluació línia per línia; arquitectures no intercanviables.
- **PR #210: oberta/draft, base anterior**; #234 (UC-016A/B) està apilada sobre #210 via #237 (merge tècnic només entre branques, no a main). No fusionar directament #210/#234 a main, ara divergent.
- **PR #147: audit antiga**, no és la versió autoritativa d'implementació a main. Recuperar només decisions contrastables.
- Fitxes i diagrames històrics a `documentacio/06-fitxes-funcionals/` i `documentacio/07-uml-integrat/` de branques anteriors; **aquestes rutes no existeixen a main** després de la reorganització. Conservar els originals en la seva procedència, no reintroduir en bloc.
- **Aquest tall no modifica** `original/`, `sif/`, `codi-drive/`, `web/` ni cap intranet. El material consolidat va només a `documentacio/04-casos-us/UC-016/`.

## 2. Els quatre estats sense extrapolacions

| Peça | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT / main | FINAL desitjat |
|---|---|---|---|---|
| Checkout P01-P04 | `original/web/pagina_efectuar_pagament_grup_automatic.php` rep imports de POST i construeix Redsys; JS interactiu al web original | **NO VERIFICAT** | `codi-drive/{web-actual,pay-prisma-cat-canvis-verifactu}/pagina_efectuar_pagament_grup_automatic.php` introdueix cutover + `SifRedsysGroupIntentClient`; còpies de procedència, **no migrades a web/** | Integrar/adaptar als mòduls web/pay realment executables només després d'inventari de rutes, paritat i proves |
| Callback P05 | `original/web/realitzaPagamentGrupAutomatic.php` grava `factures` i modifica inscripcions | **NO VERIFICAT** | Còpia a codi-drive amb guard 410 sota **CUTOVER && DRAIN**; nou callback SIF `sif/public/api/redsys/callback.php` | Cap nova ordre GRUP al callback antic; mantenir drain i auditar antigues ordres |
| Obligació/factura P06 | Factura legacy amb imports de grup al callback | **NO VERIFICAT** | `GroupInvoiceCommercialStager`: `GRUP_INVOICE / IDPAG`, vincula cobertura UC-004; `RedsysGroupInvoiceService`: primera notificació emet una factura, altres només `PaymentService` | Una factura fiscal immutable, N línies i N relacions, no duplicar per DS_ORDER |
| Cobrament parcial P06 | Actualització legacy de `PAGAMENT` al callback | **NO VERIFICAT** | `RedsysGroupPaymentIntentService` `GRUP/IDPAG/PAID_BEFORE`; rebutja pagament anterior sense factura i divergència SIF/legacy; reutilitza intenció | Provar 80+120/200, replay, retards, imports divergents i concurrència real |
| Assignació comptable per participant P07 | Absència de ledger SIF en snapshot original | **NO VERIFICAT** | **NO IMPLEMENTAT A MAIN**: `sif/src/Service/GroupEnrollmentFundAllocationService.php` no existeix a main; existeix en branca anterior #210/#234. La projecció `inscripcions.PAGAMENT` **no és** `enrollment_fund_movement` | Una atribució/reversió comptable fiable per ID_INSC, reconciliable per cada payment, especialment fraccions |
| Sincronització P08 | Callback antic modifica inscripcions | **NO VERIFICAT** | `LegacySyncService::syncGroupPaymentProjection` projecta total acumulat, no suma cegament; `RedsysLegacySyncingProcessor` l'invoca després del resultat SIF | Retry idempotent, atòmic dins BD legacy i incident/reintents traçables entre BD |
| Factura manual P09 | Diversos canals històrics | **NO VERIFICAT** | `ManualGroupInvoiceService` present, diferenciar cobrament inicial de factura abans de cobrar (UC-004) | No generar pagament fictici; cobertura fiscal/funcional de manual i banc |
| Alta/baixa després emissió P10-P11 | Formularis i baixes acadèmiques llegades | **NO VERIFICAT** | #234 conté preview/plan/coordinadors i pont UC-027/072, però `sif/public/api/groups/participants.php` i coordinadors **NO EXISTEIXEN A MAIN** | Integrar per PRs independents amb gateway acadèmic auditat, repricing per trams i confirm segur; no activar ara |

**Producció**: cap fitxer de `original/`, `codi-drive/` ni `main` acredita per si mateix la versió desplegada.

## 3. Font, ruta, mètode, línies i blob GitHub

Les línies són del blob indicat, no d'un desplegament.

| Evidència revisada | Referència tècnica |
|---|---|
| Checkout original — import/identitat de POST, callback legacy, form Redsys | `original/web/pagina_efectuar_pagament_grup_automatic.php:69-74,103-109,125-152`, blob `340b05b79de4a94e8868890ccb2605d38ee3c26d` |
| Callback original — notificació, INSERT factura, actualització membres | `original/web/realitzaPagamentGrupAutomatic.php:156-170,361-369,381-395`, blob `4e78c6f7f1b495d5b6e27c968e5057363fbe8a74` |
| Checkout web desenvolupat — flag, intenció i ordre SIF, callback SIF | `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php:14-19,132-203`, blob `dc9f6b9976409fbc38d501fe1b4141f811b9eb31` |
| Checkout pay desenvolupat | `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php:132-203`, blob `4cdc1443a2dfef4e2b37989cde773ffad5f27561` |
| HMAC intern del client | `codi-drive/web-actual/inc/SifRedsysGroupIntentClient.php:3-5,15-18,59-91`, blob `bdebf2b329dd01e6265bf7f3c355517c4ac6ee81` |
| Callback antic / drain | `codi-drive/web-actual/realitzaPagamentGrupAutomatic.php:1-13`, blob `1bf577644a8c1600946671b602f067e1933d581c` |
| API SIF i rol/cutover | `sif/public/api/redsys/group-intent.php:19-70`, blob `8d77c02ff45287bb358a60dc1f9b58662feb4057` |
| Snapshot de BD llegat | `sif/src/Repository/LegacyGroupSnapshotRepository.php:9-49,49-101`, blob `d864120d3389c01780b12a59e333dade6f890158` |
| Operació, participants i coverage UC-004 | `sif/src/Service/GroupInvoiceCommercialStager.php:38-165,165-387,388-569`, blob `52325e893fe5d7950b2d434cbed865c3abbe1205` |
| Intent, clau del pendent i comprovacions | `sif/src/Service/RedsysGroupPaymentIntentService.php:32-243`, blob `076aed24d37909bbee7f45f0259615c1637c643d` |
| Builder factura/relacions amb visibilitat | `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php:16-67,90-195`, blob `b7e01963387bf44e6a3c8a8701a56909e2ca2672` |
| Primera factura vs nous pagaments | `sif/src/Service/RedsysGroupInvoiceService.php:53-193`, blob `9e9b58d747de0c310900f050162f7bd9370cbbcf` |
| Sync legacy (no ledger SIF) | `sif/src/Service/LegacySyncService.php:14-115`, blob `a8f323bf0cf33d29dcdb07662e061d46092898a1` |
| Worker/sync | `sif/src/Service/RedsysLegacySyncingProcessor.php:18-121`, blob `ce1768529b8223aaf0d2c21ed0978b89a23a92ec` |
| Preflight / verificador | `sif/scripts/preflight-redsys-group.php`, blob `ab8859fd4ab995e796c20e92b93167c427a624f2`; `sif/scripts/verify-redsys-group-preproduction.php`, blob `60ccb5fca8d2a4ba695f72ed40da4777ad0bdd70` |

## 4. Desviacions i riscos que no s'han d'ocultar

1. **P0 — Traçabilitat econòmica per membre:** no hi ha `GroupEnrollmentFundAllocationService` a main; el sync distribuït per ID_INSC al llegat no substitueix ledger ni propietat dels fons, sobretot per UC-016B, rectificatives i refunds. Revisar contra les primitives compartides `EnrollmentCancellation*` i el candidat #234 abans d'escriure codi.
2. **P0 — Preproducció/CI:** els tests de main són fitxers, no proves passades aquí; sense dues notificacions reals sobre una mateixa factura, concurs de callbacks i respostes Redis/Redsys no hi ha GO. El run GitHub de branques històriques fallava sense steps; no etiquetar-lo com a error funcional demostrat.
3. **P0 — Cutover dual:** dues superfícies del checkout continuen a `codi-drive`, no s'ha acreditat el desplegament real ni totes les URLs d'entrada. Mantenir flags 0 fins prova i drain d'ordres.
4. **P1 — Autorització dels documents:** `VISIBLE_ALUMNE=0` en el builder no substitueix RBAC/control del servidor (UC-007). Receptor empresa vs particular; no filtrar altres participants.
5. **P1 — Tram comercial històric:** `LegacyGroupSnapshotRepository` a main no llegeix explícitament `descomptes_grup`, `ID_PREU` ni `rule_hash`; el camí #210 havia previst la verificació. Cal decidir si és responsabilitat d'un punt anterior i provar preu d'origen; no deduir conformitat només del camp `A_PAGAR`.
6. **P1 — A/B divergents:** #234 defineix preview/plan i coordinadors, però el confirm acadèmic productiu no està acreditat; reutilitzar UC-027/072 sense segon motor de refund.
7. **P2 — Precisió:** builder històric sumaritza línies mitjançant `float`; comprovar rodoniments per grups nombrosos i IVA abans d'aprovar fiscalment.

## 5. Decisió de reorganització per família de fitxers

| Ruta | Decisió | Condició |
|---|---|---|
| `original/**` | PRESERVAR SENSE CANVIS | Snapshot immutable; ni substituir ni donar per PROD |
| `sif/**` a main | CONSERVAR AL LLOC | No traslladar ni reconstruir; correccions només després de test de regressió/PR específica |
| `codi-drive/**` checkout/client/callback | PRESERVAR COM A CÒPIA | No copiar de forma automàtica a `web/`; inventari de dependències/includes/entorn i prova de ruta abans |
| `documentacio-pendent-validacio/**` | PRESERVAR HISTÒRIC | Sense reclassificació automàtica |
| #210/#234 — allocator, gateway, coordinadors, migració, API | CANDIDATS / NO MERGE | Comparar cada fitxer amb main, incloses UC-002/003/004/027/072; després PRs petites |
| `documentacio/04-casos-us/UC-016/**` | **CREAR VIGENT CONTRASTADA** | Història separada i enllaços a SHA i tests; no declarar E2E |

## 6. Revisió/observabilitat

- Acreditat ara: consulta de main, PRs #147/#210/#232/#234/#237/#240/#247, inventaris de carpetes, blobs i línies enumerats; comprovacions estàtiques de presència de gate API/role, reús d'intent, reús de factura, projecció acumulada i retir 410.
- **No executat**: `php -l` de tots els fitxers, tests PHP/MySQL, migracions, Redsys real, seguretat navegador, preproducció, rollout, comprovació factura PDF real, confirm acadèmic ni evidències de deployed SHA. No utilitzar la presència de tests com PASS.
- **Següent gate de codi:** caracteritzar ledger per fraccions i replantejar #234 sobre la base main actual sense copiar tota la branca; tests dirigits de reversals, UC-002/004 i concurrència. Aquest document és un increment documental segur, no tancament de la UC.

**Fonts GitHub:** [main](https://github.com/orgmeriemprismacat-del/verifactu/tree/a3f576f8cd0b55eb55b566a14543aaab14440860) · [PR #247](https://github.com/orgmeriemprismacat-del/verifactu/pull/247) · [PR #234](https://github.com/orgmeriemprismacat-del/verifactu/pull/234) · [PR #240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240).
