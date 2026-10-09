# UC-001 — Inventari, diferències de codi i traçabilitat (09/10/2026)

**Tall immutable inspeccionat:** `main@3951b6a0d2e4513b7b65e92f855929c87371e8f8`. SHA a continuació = **blob SHA de Git**, no hash SHA-256 del fitxer. Estat actual de producció: **NO VERIFICAT**. La presència de proves no implica que hagin passat en aquest commit.

## 1. Decisió sobre cada fitxer candidat

| Fitxer / superfície | ORIGINAL (blob SHA o absència exacta) | DESENVOLUPAT (blob SHA a main) | Diferència inspeccionada | Destinació / decisió |
| --- | --- | --- | --- | --- |
| `original/intranet/js/alumnes-factura.js` → `codi-drive/intranet-actual/js/alumnes-factura.js` | `4bbe64ccd7434c8aa907d04cb26c8a096be58422` | `967395873d063b2b6564c331878c4b9e6a7a02bf` | 755 → 1266 línies; cerca UC-007 `sifFactures.php` per POST, consulta SIF + fallback, modal de UC-005 i documents | **CANDIDAT intranet/**; no copiar fins validar rutes UI, el consumidor, conflictes UC-005/007 i dependències |
| `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` → còpia `codi-drive` homònima | `bf502220098c3f5151bc28c80b36c27ec0dc77b2` | `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` | 43 → 130 línies. Original: `session_start` i crida `Intranet::guardarDadesFactura_Factures`. Desenvolupat: POST, `inc/comprovarSessio.php`, `LegacyInvoiceMutationAuthorization::assertSameOrigin/assertCanEdit`, `SifLegacyInvoiceMutationGuard`, lectura de relació per actualitzar | **CANDIDAT intranet/** condicionat a dependències completes, prova de rol/guard i integritat del flux llegat. No duplicar a `sif/` |
| `original/intranet/ajax/alumnes/anularFactura_Factures.php` → còpia `codi-drive` homònima | `3b619093356a8de0f20f68bd71b4d93fb5ae20f9` | `3b9828ad37771a1b465dd14e0188f2107472ddeb` | 35 → 81 línies. Original crida `Intranet::anularFactura`. Desenvolupat afegeix POST, sessió, same-origin, autorització i guard SIF | **CANDIDAT intranet/**, bloquejar copy/merge fins E2E 409 i regressió de factura no migrada |
| `original/intranet/alumnes-factura.php` | **ABSENT a aquesta ruta** | `codi-drive/intranet-actual/alumnes-factura.php@46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc` | Pantalla de consulta, habilitació UC-005 per flag, carrega `/js/alumnes-factura.js?ver=1.5` (línia 61) | **CANDIDAT intranet/**, manca baseline ORIGINAL a la mateixa ruta i evidència del deploy |
| `original/intranet/alumnes-genera-factura-abans-pagar.php` | **ABSENT a aquesta ruta** | `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php@e3cc579fab0baaa30196362c03fa769c3b404320` | Pertany a UC-004; preview i confirmació com a via d'entrada especialitzada a UC-001 | **NO TRASLLADAR DES D'UC-001**; creuar amb UC-004 |
| `sif/public/api/factures/issue.php` | SIF desenvolupat; no se'n busca còpia al llegat | `cc3d2cbb112459745ab16c2b3775b39fa5d22a11` | POST, HMAC, scope i actor, error 500 genèric (línies 26–83) | **CONSERVAR sif/** sense duplicar |
| `sif/src/Service/InvoiceService.php` | No correspon a baseline llegat | `4aeade7dd04290d1cb8fd815e40679f7f05cb52d` | `issueInvoice:46`; coverage :138; year :93; payment :227; audit :404 | **CONSERVAR sif/**; F-107/F-114 fusionades; dependències transversals pendents |
| `sif/src/Repository/InvoiceRepository.php` | No correspon a baseline llegat | `8979d8dfd4e1b231488620634d10ee557b4cf4f7` | `createInvoiceGraph:105`; materialització:264; registre:306; control:323; cua:370 | **CONSERVAR sif/** |
| `sif/src/Service/FiscalYearResolver.php` | No correspon a baseline llegat | `74970ea0cb520aefefc75c4e6d9ccca82ad98172` | `currentIssueYear:14`, `resolveNewInvoiceYear:26` | **CONSERVAR sif/**; prova real no executada en aquest tall |
| `sif/src/Aeat/FiscalMapper.php` | No correspon a baseline llegat | `9eeb87a74590af24df8d2ff5b486a3977e57cae1` | `map:18`, `desglose:102`, rectificativa:232 | **CONSERVAR sif/**; no introduir un segon mapper |
| `sif/scripts/preflight-invoice-issue.php` | No correspon a baseline llegat | `ea27b5e030cc8ef05f0c69715316dd6dd0f63527` | Verifica flags, identitat, DB, taules i estat de cadena, sense emetre | **CONSERVAR sif/** |
| `sif/scripts/verify-invoice-issue-preproduction.php` | No correspon a baseline llegat | `c25c84d1423a573eb7b2e8923c2c0714e3b10a1e` | Validació read-only sobre UUID d'una factura real | **CONSERVAR sif/**; pendent execució en entorn |
| `original/` en conjunt | **IMMUTABLE** | no reescriure | Baseline històric independent de la producció | **CONSERVAR íntegre** |
| `documentacio-pendent-validacio/07-uml-integrat/uc-001-*.md` | — | historial auditat 02–07/10 | Ruta i conclusió anterior a les fusions #207/#244 | **CONSERVAR historial**; no copiar a cegues com a vigent |

`intranet/` conté els dos tombstones UC-002 **i quatre helpers compartits d'UC-001 ja fusionats** (#281 i #283): `LegacyInvoiceMutationAuthorization`, `SifAuthenticatedActor`, `SifInternalApiClient` i `SifLegacyInvoiceMutationGuard` (amb el guard endurit). **Cap pantalla, JS, modal o endpoint AJAX de factures UC-001 no s'ha promocionat encara a `intranet/`.** `web/`, `intranet-alumne/` i `intranet-tutor/` no reben còpies per UC-001 sense modificació justificada ni dependències resoltes.

## 2. Matriu de traçabilitat funcional → artefactes

| Acció | Superfície / acció UI | Funció codi i dades principals | Diagrama vigent | Proves presents | Estat demostrat |
| --- | --- | --- | --- | --- | --- |
| A001-01 Emissió interna | POST `sif/public/api/factures/issue.php` | `InternalApiAuthenticator::authenticate` → scope → policy; `internal_api_request` | D-01 seqüència API; D-04 activitat | `InvoiceIssueHttpEndpointTest`; `InternalInvoiceIssue*Test` | Implementat; CI actual NO EXECUTAT |
| A001-02 Validar factura | Sense formulari SIF públic genèric | `InvoicePayloadValidator::validate`; línies, capçalera, AEAT natiu prohibit | D-01, D-03 classes | `InvoicePayloadValidatorTest` | Implementat; prova del head pendent |
| A001-03 Reutilitzar | Retry intern amb mateixa key | `InvoiceService::createOrReuseInvoice`, `existingResultWithPaymentIfPresent`; `factura`, `payment_transaction`, `payment_allocation` | D-01; D-04 | `IssueInvoiceTest`, `PayloadIdempotencyFlowTest` | Implementat; prova del head pendent |
| A001-04 Cobertura comercial | Adaptadors Redsys/manual/UC-004 | `InvoiceService::assertCommercialCoverageAvailable` → `CommercialOperationRepository::findBySource`; `commercial_operation` | D-01; D-04 | `IssueInvoiceTest` | Parcial: només amb `uuid_operation` |
| A001-05 Any i número fiscal | Automàtic al SIF | `FiscalYearResolver::resolveNewInvoiceYear` → `FiscalSequenceRepository::next`; `fiscal_sequence` | D-01; D-03; D-04 | `FiscalYearResolverTest`, `IssueInvoiceTest` | Implementat; CI no acreditat |
| A001-06 Registre immutable i AEAT | Automàtic al SIF | `InvoiceRepository::createInvoiceGraph` → `FiscalSnapshotFactory::freeze` → `RegistrationSnapshot::invoice` / `FiscalMapper::map`; `factura_linia`, `factura_registres`, `factura_registre_control`, `fiscal_chain_state`, `fiscal_queue` | D-01; D-02 components; D-03 | `IssueInvoiceTest` | Implementat; enviament/acceptació real no verificats |
| A001-07 Enllaç línia comercial | Checkout trusted/handler | `InvoiceRepository::assertOperationLineMaterialization`; `commercial_operation_line`, `operation_line_invoice_link` | D-03; D-04 | `IssueInvoiceTest` | Parcial segons caller; proves no executades avui |
| A001-08 Cobrament inicial | Canal intern autoritzat | `InvoiceService::requiredInitialPaymentMovementDate`; `payment_transaction`, `payment_allocation` | D-01; D-04 | `IssueInvoiceTest` | Implementat, conciliació UC-002 |
| A001-09 Consulta i modal | `alumnes-factura.php` / cerca, modal, document | JS `uc007SifSearch`; POST `sifFactures.php`, document `sifDocument.php` | D-05 activitat UI | `InvoiceQueryServiceTest` (SIF), E2E UI no acreditat | Còpia desenvolupada; carpeta definitiva pendent |
| A001-10 Protegir mutacions llegades | Endpoints AJAX de possible consum extern; el JS de consulta examinat elimina controls d'edició del modal i botons d'anul·lació dels resultats | `guardarDadesFactura_Factures.php`, `anularFactura_Factures.php`; `LegacyInvoiceMutationAuthorization` / `SifLegacyInvoiceMutationGuard` | D-05 | `LegacyInvoiceMutationGuardBoundaryTest` | Còpia desenvolupada; activació i E2E no verificats |
| A001-11 Factura abans de cobrar | `alumnes-genera-factura-abans-pagar.php` | UC-004 preview/confirmació → `InvoiceService`; coverage específica | D-02 | `InvoiceBeforePayment*Test` | Frontera UC-004; no integrar des d'UC-001 |
| A001-12 Redsys/altres comercials | Callback/worker, no JS fiscal genèric | Handler i builder → `InvoiceService` → cua AEAT | D-02; D-06 estat | `Redsys*InvoiceServiceTest` | Paritat multi-producte NO VERIFICADA |
| A001-13 Evidència d'acceptació | CLI sense modificació | `preflight-invoice-issue.php`, `verify-invoice-issue-preproduction.php UUID` | D-06 estat | `InvoiceIssuePreproductionVerificationTest` | Eina implementada, prova i evidència real pendents |

## 3. Comprovació de dependències abans de promocionar intranet

Per a cada candidat exigir conjunt complet: `ConnexioIntranet.php`, `ConnexioWeb.php`, `Intranet.php`, `Usuari.php`, `inc/comprovarSessio.php`, `LegacyInvoiceMutationAuthorization.php`, `SifLegacyInvoiceMutationGuard.php`, `SifInternalApiClient.php`, configuració de rols, tokens, endpoints SIF i JS consumidor. Qualsevol PHP mutador llegat no pot entrar a `intranet/` de forma aïllada si això substitueix controls o trenca la consulta.

**No s'ha identificat ni contrastat un SHA de desplegament de cap dels quatre portals.** Aquest inventari és de **codi Git**. No és un inventari de producció.

## 4. Deutes i criteris de resolució

- **B001:** inventari de dependències i diff semàntic complet de cada endpoint i cada consumidor UI abans de promoció; prova d'edició/autenticació/anul·lació amb sessió real de preproducció.
- **B002:** coverage autoritatiu per pack/grup/regal/USOC/manual (font comercial, ID de lifecycle, línies, compatibilitat amb altres UC).
- **B003:** runner PHP/MySQL 8 i CI verd **al head final**; no extrapolar les proves històriques.
- **B004:** preflight i verificador de UUID real, evidència sense dades sensibles, validació d'AEAT/QR/document postcommit.
- **B005:** manifest per portal del commit realment desplegat, sense identificar `original/`, `codi-drive/` o `main` com a producció per suposició.
- **B006:** revisar concurrència del guard comercial amb dades i índexs MySQL 8 en transaccions competidores i escenaris lifecycle legítims abans d'afirmar cobertura universal.

## 5. Avanç de migració acotat posterior a la fotografia inicial

A la branca `fix/uc-001-legacy-invoice-auth-origin-2026-10-09` s'ha afegit **únicament** `intranet/LegacyInvoiceMutationAuthorization.php`, amb control `Origin`/`Referer` fail-closed, i `intranet/tests/test-uc001-legacy-invoice-authorization.php`. La migració té una **diferència semàntica de seguretat justificada** respecte del blob `codi-drive@ecaa201...`; no equival a traslladar l'endpoint ni a activar-lo. Prova local PHP CLI 8.4.24: **13 pass/0 fail**, sintaxi vàlida i blob SHA dels dos fitxers contrastat. Vegeu [lot d'autorització](04-lot-autoritzacio-intranet-2026-10-09.md).

**A001-10 després del lot:** helper `DOCUMENTAT + IMPLEMENTAT + PROVAT LOCALMENT`; servei AJAX/guard SIF `PENDENT` de migració integrada, autorització CSRF de sessió i E2E. L'estat de producció segueix `NO VERIFICAT`.

## 6. Lot 2 de components compartits

La branca `feat/uc-001-shared-intranet-sif-boundary-2026-10-09` ha afegit a `intranet/` les classes `SifAuthenticatedActor.php`, `SifInternalApiClient.php` (SHA idèntics als desenvolupats) i `SifLegacyInvoiceMutationGuard.php` (nou fail-closed sobre `ok` i `has_more`). No s'han traslladat endpoints. Proves del guard amb client simulat: **23/23**; amb el primer lot **36/36** a PHP CLI local. El client SIF real no s'ha executat localment. [Procedència i UML detallats](05-frontera-compartida-intranet-sif-2026-10-09.md). **A001-10 continua pendent d'integració HTTP i producció.**

## 5. Inventari posterior de consumidors i porta AJAX

El contrast del 09/10 al `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078` identifica les crides de `alumnes-factura.js`, `alumnes-mostrar-alumne.js`, els dos mutadors, dos modals, `sifFactures.php`, `sifDocument.php` i el contracte UC-005. També registra els bloquejos CSRF, concurrència i dependències abans del cutover: [lot 3 (06)](06-consumidors-ajax-i-gate-cutover-2026-10-09.md). **No equival a proves E2E ni a promoció de codi.**

## 7. Lot 4 — CSRF de sessió preparatori, sense cutover

| Acció / gap | Pàgina/JS | PHP candidat | Nou component / prova | Quatre estats i gate |
|---|---|---|---|---|
| A001-10 · G-001/G-002, editar/anul·lar | `codi-drive/intranet-actual/alumnes-factura.php` + `js/alumnes-factura.js` (**NO migrats**) | `guardarDadesFactura_Factures.php` + `anularFactura_Factures.php` (**NO migrats**) | `intranet/IntranetMutationCsrf.php` (`token`, `assertValid`; blob `6eba1e1...`); `intranet/tests/test-uc001-intranet-mutation-csrf.php` (blob `61646c9...`, 17 PASS locals) | ORIGINAL GET sense CSRF; PROD **NO VERIFICAT**; DESENVOLUPAT helper pur no connectat; FINAL token sessió + POST + origen + rol + guard + atomicitat. **NO-GO** fins P-01..P-10. |

Traça detallada i UML DESENVOLUPAT/FINAL: [07 — Lot 4](07-csrf-preparacio-i-integracio-2026-10-09.md). No tocar `original/`, `codi-drive/`, SIF ni l'endpoint/JS encara; preservar UC-005/007 i resoldre TOCTOU G-003.
