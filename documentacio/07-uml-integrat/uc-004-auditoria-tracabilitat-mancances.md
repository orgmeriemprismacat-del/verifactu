# UC-004 · Auditoria detallada, traçabilitat i mancances

**Cas d'ús:** UC-004 — Emetre factura abans de cobrar  
**Data de tall actualitzada:** 2026-10-08 · PR #221 sobre `main@8beb42d9582febcaacebf6aea1b50a69f8478c92` · merge-base original `a26e58f4959b41bea76d11e500c77c524067a331`  
**Branca de continuació:** `audit/uc-004-tancament-2026-10-08`  
**Tipus de verificació:** revisió estàtica del codi/documentació versionats + contrast d'evidència CI històrica. Hi ha commits UC-004 amb `SIF checks`, `SIF PHP MySQL tests`, `UC-004 SIF secure flow checks` i `Intranet AO batch checks` verds. Els runs nous del PR #221 es creen però fallen abans d'executar cap step (`runner_id=0`, `steps=[]`), de manera que encara no hi ha certificació del SHA final ni E2E/preproducció.

## 1. Conclusió de l'auditoria

UC-004 té **dos circuits diferents** que no s'han de fusionar documentalment:

1. **ACTUAL històric llegat:** el codi antic emetia via JS + `generaFacturaElectronica_Factures.php` + `Intranet.php`, amb numeració “últim + 1”, escriptura a `factures` llegades i PDF temporal.
2. **FINAL SIF al codi versionat actual:** la pantalla ja usa `sifFacturaAbansPagar.php` amb sessió/permís/CSRF; `SifInternalApiClient` signa HMAC servidor-servidor; el SIF rellegeix selecció/receptor, fa preview/confirmació amb fingerprint, idempotència, cobertura UC-004 i `operational_event`. En aquesta branca, l'endpoint fiscal llegat retorna `410 Gone` i ja no pot emetre.

Per tant, l'estat correcte del cas és:

- **Documentat:** SÍ, ara amb ACTUAL/FINAL i activitats separades.
- **Circuit ACTUAL llegat:** LOCALITZAT però **RETIRAT COM A ENTRADA FISCAL** en aquesta branca.
- **Implementat backend FINAL SIF:** SÍ per command intern, autenticació, preview/confirmació, emissió, cobertura i auditoria operacional.
- **Integrat pantalla → FINAL:** **SÍ al codi versionat**: JS → `sifFacturaAbansPagar.php` → HMAC → endpoint SIF. **No verificat encara en preproducció/producció.**
- **Verificat estàticament:** SÍ.
- **Proves en aquesta punta:** GitHub Actions ho ha intentat però el runner no ha arrencat; no hi ha PASS/FAIL funcional del SHA final. Sí que existeix evidència CI verda en commits UC-004 previs.
- **Preproducció/producció:** NO verificada.
- **Tancable com a UC complet:** ENCARA NO.

## 2. Fitxa funcional existent — revisió

Fitxer existent: `documentacio/06-fitxes-funcionals/uc-004.md`.

### 2.1 Punts correctes

- La factura abans de cobrar es tracta com a emissió fiscal real, no com una proforma.
- El cobrament és independent i posterior.
- El SIF és l'autoritat objectiu per factura, línies, registre encadenat i cua AEAT.
- Es requereixen idempotència, concurrència, auditoria i immutabilitat.
- Es considera imprescindible congelar dades fiscals de receptor, línies i imports.

### 2.2 Punts històrics detectats i reconciliats en aquesta tanda

1. No descriu amb prou concreció la pantalla llegada real de tres passos.
2. No identifica que el POST actual rep `empresa`, `preu`, conceptes, cursos, edicions i IDs des del navegador.
3. No explicita la numeració llegada “últim + 1”.
4. No explicita la manca de transacció observada entre INSERT de factura i UPDATE de totes les inscripcions.
5. No separa prou “permís de visualització servidor” de “permís d'edició calculat al client”.
6. `operational_event` queda **implementat en aquesta branca** dins de la mateixa transacció de l'emissió UC-004. `sif_audit_event`, si es manté com a requisit separat, s'ha de justificar contra el model real perquè no s'ha localitzat com a taula/writer específic d'aquest flux.
7. La fitxa funcional 2.0 d'aquesta branca ja incorpora els scripts UC-004 de preview/preflight/process, les proves de flow/preproducció i els nous guards de cobertura.
8. L'endpoint genèric `issue.php` continua sense ser UC-004, però el `main` ja disposa de l'endpoint específic `sif/public/api/factures/before-payment.php`, que sí passa per `InvoiceBeforePaymentCommandService` i `InvoiceBeforePaymentService`.

**Decisió documental actual:** la fitxa funcional, els UML, l'inventari i aquesta matriu s'han reconciliat conjuntament a la branca `audit/uc-004-tancament-2026-10-08`; aquestes observacions es conserven com a traça del diagnòstic històric.

## 3. Codi ACTUAL — evidència funcional

### 3.1 Pantalla i permisos

- `alumnes-genera-factura-abans-pagar.php`: shell de la pàgina, sessió/configuració i càrrega de JS.
- `ajax/mostrarMain.php`: resol l'URL, consulta `ROLS_VISUALITZAR` i aplica `Usuari::tePermisVisualitzacio()`.
- `Intranet::mostrarPage()`: mapeja exactament `/alumnes/genera-factura-abans-pagar/` a `__mostrarPage_Alumnes_GeneraFacturaAbansPagar()`.
- `general.js`: consulta rols d'edició/usuari via AJAX i calcula `tePermisEdicio` al navegador.
- `__mostrarPage_Alumnes_GeneraFacturaAbansPagar()`: crea PAS 1 (cerca/selecció), PAS 2 (entitat/concepte/preu/observacions) i PAS 3 (dades factura).

### 3.2 Cerca i selecció

- `mostrarInformacioInscripcio_generaFactura.php` delega a `mostrarInformacioInscripcio_generaFactura_Alumnes($dni)`.
- El mètode retorna HTML amb IDs i valors del domini (`any-`, `mes-`, `curs-`, `titol-`, `hores-`, `apagar-`).
- El JS copia/gestiona aquestes dades al DOM.
- En continuar, reinicia `cursos`, `edicions` i `preuTotal`, però `idsInsc` és global i no s'ha observat un reset equivalent en aquest punt.
- El total es calcula sumant `parseFloat($('#apagar-'+idInsc).html())`.
- El text de convocatòria depèn de crides AJAX a `calcularTextData.php`.

### 3.3 Emissió llegada

**Traça històrica llegada:** `generaFacturaElectronica_Factures.php` rebia el POST i invocava `Intranet::generarFacturaElectronica_Alumnes(...)`. **Tall actual d'aquesta branca:** aquest endpoint retorna `410 Gone` i no carrega dependències; el JS actual ja no el crida.

El mètode:

1. cerca entitat per `RAO LIKE ?`;
2. usa el primer resultat recuperat;
3. calcula `ordreFact = lastOrdreFact + 1`;
4. calcula `factura = lastFactRel + 1`;
5. inserta la factura a la BD llegada;
6. recorre IDs rebuts del client i actualitza cada inscripció;
7. retorna HTML.

No s'ha observat en aquest mètode una transacció comuna, lock de seqüència, clau idempotent, hash de payload o registre SIF.

### 3.4 Consulta i document

- `mostraDadesFacturaElectronica_Alumnes()` i `mostraInscripcionsFacturaElectronica_Alumnes()` consulten la BD llegada.
- `modalConsultaFactura_Factures()` reutilitza `generaFactura(..., false)`.
- `generaFactura(..., true)` marca `GENERAT`, renderitza Dompdf i escriu un fitxer temporal.
- El document inclou un text d'exempció d'IVA codificat al generador llegat; el FINAL no ha de derivar el règim fiscal d'una frase fixa.
- `eliminarArxiu.php` fa `unlink($filename)` amb `filename` rebut per GET; aquesta interfície no és acceptable com a patró FINAL de custòdia documental.

## 4. Nucli FINAL SIF — evidència implementada

### 4.1 Servei específic

`InvoiceBeforePaymentService::issueBeforePayment()`:

1. passa l'entrada per `InvoiceBeforePaymentPayloadBuilder`;
2. delega l'emissió a `InvoiceService::issueInvoice()`.

### 4.2 Builder UC-004

`InvoiceBeforePaymentPayloadBuilder`:

- rebutja un bloc `payment` no nul;
- usa clau explícita o la deriva d'una referència;
- força `source_channel=INTRANET`;
- força `emesa_abans_cobrament=1`;
- elimina `payment`.

### 4.3 Idempotència

`PayloadIdempotencyValidator`:

- canonicalitza mapes ordenant claus;
- calcula SHA-256 del payload canònic;
- rebutja hash històric absent/invàlid;
- rebutja mateixa clau amb payload diferent.

`InvoiceService`:

- consulta la clau `FOR UPDATE`;
- en duplicat SQL `23000`, fa una segona transacció i rellegeix la factura;
- en reús comprova `IDEMPOTENCY_PAYLOAD_HASH`.

### 4.4 Persistència SIF

`InvoiceRepository::createInvoiceGraph()` persisteix:

- `factura`;
- `factura_linia`;
- `factura_registres`;
- actualització de `fiscal_chain_state`;
- `fiscal_queue`;
- `fact_rels`.

La migració base té `IDEMPOTENCY_KEY` i `NUM_VISIBLE` únics i una única seqüència per sèrie/any. En aquesta branca, `2026_09_29_000009_guard_uc004_inscription_coverage.sql` crea `invoice_before_payment_coverage`. `InvoiceBeforePaymentCoverageRepository` reclama els `SOURCE_ID` dins la mateixa transacció fiscal i la UNIQUE `uq_invoice_before_payment_source` impedeix dues claus **UC-004** diferents sobre el mateix origen. La migració també fa backfill de factures SIF existents `EMESA_ABANS_COBRAMENT=1` a partir de `fact_rels INSCRIPCIO/ORIGIN`; qualsevol doble reclamació històrica fa fallar el backfill i s'ha de reconciliar. No s'imposa una UNIQUE global a `fact_rels`: la classificació funcional coneguda ja està documentada/testejada i confirma casos legítims multi-factura com el curs Redsys fraccionat. Continua pendent un claim/lock transversal amb mode `ALLOCATED` i la política genèrica de split payer.

### 4.5 Scripts específics UC-004

Existeixen:

- `sif/scripts/preview-invoice-before-payment.php`: dry-run del builder; no emet factura; refusa `SIF_ENV=production`.
- `sif/scripts/preflight-invoice-before-payment.php`: comprova entorn no productiu, connexió i taules/seed necessaris; no muta dades.
- `sif/scripts/process-invoice-before-payment.php`
- `sif/scripts/preflight-invoice-before-payment-from-legacy.php`
- `sif/scripts/preview-invoice-before-payment-from-legacy.php`
- `sif/scripts/process-invoice-before-payment-from-legacy.php`
- `sif/tests/Integration/InvoiceBeforePaymentLegacyPreparationServiceTest.php`
- `sif/tests/Integration/InvoiceBeforePaymentLegacyScriptsTest.php`: construeix `InvoiceBeforePaymentService` i emet via CLI en entorn no productiu; no registra pagament ni sincronitza llegat.

Això augmenta la maduresa del nucli, però no acredita el flux de la pantalla productiva.

## 5. Proves localitzades

| Prova | Cobertura observada al codi de test | Executada aquí? |
| --- | --- | --- |
| `InvoiceBeforePaymentServiceTest` | emissió sense cobrament; reintent; flags; rebuig de `payment`; relations obligatòries; origen INSCRIPCIO; deduplicació; conflicte de cobertura entre claus | NO |
| `InvoiceBeforePaymentFlowTest` | factura PENDING; cobrament posterior marca PAID sense nou registre fiscal | NO |
| `InvoiceBeforePaymentPreviewScriptTest` | preview CLI no emet | NO |
| `InvoiceBeforePaymentPreflightScriptTest` | preflight SIF no muta ni depèn de llegat/Redsys | NO |
| `InvoiceBeforePaymentPreproductionScriptTest` | processador CLI usa servei UC-004 i no registra payment | NO |
| `PayloadIdempotencyFlowTest` | flux de fingerprint/idempotència transversal | NO |

**Interpretació:** “test existent” ≠ “test executat” ≠ “integració productiva verificada”.

## 6. Matriu de traçabilitat UC-004

| Requisit / responsabilitat | Documentat | Implementat | Verificat estàtic | Prova executada | Pendent |
| --- | --- | --- | --- | --- | --- |
| Pantalla real UC-004 | Sí | **FINAL SIF integrat al codi** · JS→bridge→endpoint SIF; mutador llegat 410 | Sí | CI final/E2E pendent | executar preproducció |
| Permís de visualització | Sí | **Sí** · sessió/rol vigent | Sí | CI final/E2E pendent | executar endpoint/preproducció |
| Autorització d'emissió al servidor | Sí | **Sí end-to-end al codi** · sessió/permís intranet + CSRF + HMAC + anti-replay + rol SIF | Sí | No | executar E2E/preproducció |
| Cerca inscripcions | Sí | **UI llegada + loader servidor autoritatiu connectats** | Sí | CI final/E2E pendent | executar preproducció |
| Deduplicació selecció | Sí FINAL | **Implementada i consumida per la UI** | Sí | CI final pendent | executar tests/E2E |
| Validació curs/edició al servidor | Sí FINAL | **Implementada a l'assembler i connectada via preview/confirm** | Sí | CI final pendent | executar tests/E2E |
| Receptor per ID intern | Sí FINAL | **Implementat i connectat a la UI per `entityId`** | Sí | CI final pendent | executar tests/E2E |
| Recalcular línies/total al servidor | Sí FINAL | **Implementat per al contracte UC-004 vigent** · `A_PAGAR`, `discount=0`, `EXEMPT/E1` | Sí | CI final/E2E pendent | motor comercial/fiscal general és transversal i no bloqueja aquest contracte |
| Emissió sense payment | Sí | **Sí, SIF + pantalla integrada** | Sí | CI final/E2E pendent | executar preproducció |
| Idempotència mateixa clau/payload | Sí | Sí, SIF | Sí | No | executar proves |
| Conflicte mateixa clau/payload diferent | Sí | Sí, SIF | Sí | No | executar proves |
| Cobertura entre claus UC-004 diferents | Sí FINAL | **Implementada amb claim transaccional específic** | Sí | No | executar migració/proves |
| Cobertura transversal entre canals | Sí FINAL | **CLASSIFICADOR + MATRIU IMPLEMENTATS / FAIL-CLOSED:** `CLEAR`, `SAME_OPERATION`, `NEEDS_REVIEW`; USOC, grups, packs, fraccionament, rectificatives, històrics, canvi de curs i lifecycle de cancel·lació resolts; `COURSE_ORIGIN_COVERAGE_V1` separat del payload fiscal | Sí estàtic + tests afegits | CI/entorn pendent | claim/lock compartit intercanal; split payer genèric queda NO SUPORTAT/REVIEW |
| Seqüència fiscal segura | Sí | **Sí; la UI UC-004 ja usa el SIF** | Sí | CI final/E2E pendent | executar preproducció |
| Cadena / registre / cua | Sí | **Sí; ruta UC-004 integrada** | Sí | CI final/E2E pendent | executar preproducció |
| `fact_rels` | Sí | Sí | Sí | No | **UC-004 ja exigeix relations INSCRIPCIO/ORIGIN; falta executar proves** |
| `operational_event` UC-004 | Sí | **IMPLEMENTAT EN AQUESTA BRANCA dins la mateixa transacció** | Sí | No | executar suite i inspeccionar event |
| Cobrament posterior separat | Sí | **Sí, canal `/alumnes/pagaments/` + bridge `efectuarPagament.php` + `SifPaymentWorkspace` + API payments** | Sí estàtic + prova transversal afegida | CI bloquejat per runner | E2E HTTP/preproducció |
| Preview segur abans d'emetre | Sí FINAL | **Implementat en CLI + HTTP + pantalla** amb fingerprint, relectura i comprovació prèvia de coverage UC-004 | Sí | No | executar E2E |
| Document per UUID | Sí FINAL | **IMPLEMENTAT BACKEND + UI UC-004:** cua + worker + stale recovery + lease per intent + snapshot fiscal verificat + PDF v3 + QR AEAT + storage privat + `factura_documents READY` + polling/download amb scope UC-004. `InvoiceBeforePaymentDocumentProjectionService` impedeix servir un PDF antic si existeix una generació més nova PENDING/RETRY i només permet el document vinculat al job PDF actual COMPLETED | **Sí estàtic + tests unitaris/contract + contrast normatiu 08/10/2026** | tests de projector/endpoint/renderer/QR/storage definits; CI actual bloquejat per runner | render real/E2E preproducció |
| Sincronització llegada post-commit | Sí FINAL | **NO REQUERIDA PER AL FLUX UC-004:** cerca/cobrament consumeixen SIF per receptor/origin/num_visible/UUID | Sí estàtic + contract test | CI/entorn pendent | només projecció no fiscal si algun consumidor residual ho exigeix |
| Preproducció | Sí | scripts disponibles | estàtic | No | **executar i evidenciar** |

## 7. Mancances prioritzades

### P0 — bloquegen integració segura/fiscal

| ID | Mancança | Evidència / impacte |
| --- | --- | --- |
| UC004-GAP-001 | **TANCAT AL CODI:** pantalla real connectada al SIF | `alumnes-genera-factura-abans-pagar.js` usa `sifFacturaAbansPagar.php`; el mutador llegat queda 410 |
| UC004-GAP-002 | **TANCAT AL CODI:** autorització d'acció fiscal | `SifInvoiceBeforePaymentAccess` refresca rols vigents i exigeix permís d'edició; `InternalInvoiceBeforePaymentScopeResolver` torna a exigir rol SIF |
| UC004-GAP-003 | **TANCAT AL CODI:** CSRF + contracte intern signat | la UI envia `X-CSRF-Token` al bridge; el bridge signa HMAC amb secret només servidor i el SIF aplica anti-replay |
| UC004-GAP-004 | **TANCAT AL CODI:** receptor per `entityId` | la UI carrega entitats amb ID intern i el backend resol el snapshot fiscal autoritatiu |
| UC004-GAP-005 | **TANCAT AL CODI:** total reconstruït des del servidor | el JS mostra el total del preview SIF; `concepte1` i `preu` són només lectura i no són autoritat fiscal |
| UC004-GAP-006 | **TANCAT AL CODI:** reconstrucció autoritativa | la UI només envia IDs/entityId/observacions; selecció, curs, receptor, línies i total es rellegeixen/recalculen al servidor |
| UC004-GAP-007 | **TANCAT AL CODI:** selecció recalculada sense acumulació | la UI actual usa `selectedInscriptionIds()` amb `seen`, assigna de nou `idsInsc` i ordena IDs abans de preview/confirm |
| UC004-GAP-008 | **TANCAT AL BACKEND:** deduplicació d'IDs | `InvoiceBeforePaymentSelectionRepository` rebutja IDs duplicats abans de consultar |
| UC004-GAP-009 | **TANCAT:** mateix curs/edició revalidat | `InvoiceBeforePaymentServerPayloadAssembler` rebutja seleccions mixtes i la UI ja consumeix preview/confirmació sobre aquesta preparació autoritativa |
| UC004-GAP-010 | **TANCAT PER DOBLE EMISSIÓ UC-004:** preview + guard transaccional | `preview` consulta `invoice_before_payment_coverage` i falla 409 si ja hi ha claim; `confirm` manté UNIQUE `uq_invoice_before_payment_source` dins la transacció. Un retry de la mateixa K reutilitza UUID. La detecció transversal contra altres canals s'ha afegit com a fail-closed previ. |
| UC004-GAP-011 | **TANCAT PER CUTOVER UC-004:** numeració llegada “últim + 1” | el writer llegat continua només com a codi històric; l'endpoint d'emissió retorna 410 i el flux executable usa `FiscalSequenceRepository` |
| UC004-GAP-012 | **TANCAT PER CUTOVER UC-004:** ID llegat “últim + 1” | UC-004 ja no crea factura fiscal a la taula llegada; la identitat fiscal és `UUID_FACTURA` SIF |
| UC004-GAP-013 | **TANCAT PER CUTOVER UC-004:** mutació llegada no atòmica | aquest writer no és una entrada autoritzada; el graf fiscal FINAL es crea dins la transacció SIF |
| UC004-GAP-014 | **TANCAT PER CUTOVER UC-004:** circuit llegat sense idempotència | la ruta executable genera K estable i valida `IDEMPOTENCY_PAYLOAD_HASH`; el mutador antic retorna 410 |
| UC004-GAP-015 | **TANCAT PER CUTOVER UC-004:** camí llegat sense cadena/cua | la pantalla ja no l'utilitza; `InvoiceService` crea registre, cadena, relacions i `fiscal_queue` |
| UC004-GAP-016 | **NO ÉS GAP DEL FINAL:** `issue.php` continua genèric | UC-004 usa explícitament `before-payment.php` → `InvoiceBeforePaymentCommandService` → `InvoiceBeforePaymentService`; el genèric no s'ha d'usar per aquest cas |
| UC004-GAP-017 | **TANCAT PER AL SERVEI UC-004:** `InvoiceBeforePaymentPayloadBuilder` exigeix relations `INSCRIPCIO/ORIGIN` úniques | l'endpoint genèric `issue.php` continua sent genèric i no substitueix l'adaptador UC-004 |
| UC004-GAP-018 | **TANCAT AL CODI:** doble traça d'auditoria | `InvoiceService` escriu `ISSUE_INVOICE_BEFORE_PAYMENT` a `operational_event` i també usa `SifAuditEventRepository` dins la transacció d'emissió; falta només evidència d'entorn |
| UC004-GAP-019 | **PARCIALMENT TANCAT:** mapper fiscal central + PDF F1 v3 | `AeatFiscalMapper`/snapshot centralitzen fiscalitat; UC-004 exigeix domicili complet del receptor abans del preview/commit. El PDF v3 mostra domicili de les parts, descripció, preu, descompte, base, IVA/quota, total i exempció E1 amb article 20 LIVA. El QR es posa al principi, 35 mm, nivell M, zona blanca mínima de 2 mm, `QR tributario:` a sobre i `VERI*FACTU` a sota; `numserie` queda restringit a ASCII 32–126 i 60 caràcters. `operation_date` ja segueix política de curs finalitzat. Pendent configuració real d'emissor i render/E2E visual. |
| UC004-GAP-020 | **TANCAT AL CODI DE CANAL:** cobrament posterior separat | `/alumnes/pagaments/` rellegeix factura per UUID, `SifPaymentWorkspace` construeix `allocations[uuid_factura]` i `efectuarPagament.php` crida `registerPayment()`; una UC-004 es mostra com “emesa abans del cobrament” i no s'executa una nova emissió. |
| UC004-GAP-040 | **PARCIALMENT TANCAT · ÚNIC GAP ARQUITECTÒNIC P0:** claim transversal compartit | Classificador fail-closed + matriu + auditoria read-only implementats/testejats. Semàntica resolta per USOC, grups, packs, quotes manuals, fraccionament Redsys, rectificatives, reemissió i cancel·lació sense release. `CourseFiscalOriginCoverageContextResolver` crea `COURSE_ORIGIN_COVERAGE_V1` fora del payload fiscal. `preflight-fiscal-origin-claim.php` separa `semantic_model_ready` de `claim_model_ready` i retorna exit 2 mentre existeixin candidats fraccionats pendents de capacity audit. **Pendent:** implementar lock/allocation transaccional compartit al nucli d'emissió després de validar capacitat `ALLOCATED`; split payer genèric continua NO SUPORTAT/REVIEW. |
| UC004-GAP-041 | **TANCAT AL CODI:** `operation_date` UC-004 | per al flux actual de formació, el servidor congela `DATAI`/`DATAF` i aplica `operation_date=DATAF` únicament quan `DATAF` és anterior al dia d'emissió; si el curs acaba el mateix dia o després, no envia `FechaOperacion`. La regla es basa en art. 75 LIVA (serveis quan es presten; cobrament anticipat només quan es cobra) i art. 6.1.i RD 1619/2012 (data d'operació si difereix de l'expedició). Tests cobreixen futur, finalitzat i mateix dia. |

### P1 — robustesa, documents i operació

| ID | Mancança | Evidència / impacte |
| --- | --- | --- |
| UC004-GAP-021 | **TANCAT AL CODI:** concepte de convocatòria determinista | el preview SIF omple els camps només lectura; ja no usa `calcularTextData.php` |
| UC004-GAP-022 | **TANCAT AL CODI:** entitat resolta per ID | `sifFacturaAbansPagarEntitats.php` carrega IDs interns i el repositori SIF valida entitat/responsable |
| UC004-GAP-023 | **TANCAT AL CODI:** resposta JSON tipificada | la pantalla consumeix JSON del bridge i renderitza el resultat SIF amb UUID/número/PENDING |
| UC004-GAP-024 | **TANCAT AL CODI:** request, correlació i versió de contracte | `InternalApiAuthenticator` registra `request_id`; la correlació és estable i `SifInternalApiClient`/endpoint exigeixen explícitament `contract_version=UC004-V1` |
| UC004-GAP-025 | **DECISIÓ TANCADA:** no crear factura shadow llegada ni falsificar `FACTURA_RELACIONADA` | `FACTURA_RELACIONADA` és un ID enter de `factures` llegades; representar-hi un UUID/sentinel reintroduiria doble autoritat. Les lectures que encara ho necessitin s'han d'adaptar a SIF/read-model; només projeccions no fiscals i idempotents són admissibles |
| UC004-GAP-026 | **TANCAT PER CUTOVER UC-004:** PDF llegat des de dades vives | la pantalla FINAL usa `document_job` + snapshot immutable + renderer fiscal; el PDF llegat queda fora de la ruta UC-004 |
| UC004-GAP-027 | **TANCAT PER CUTOVER UC-004:** flag `GENERAT` llegat | el download UC-004 FINAL és lectura autoritzada del document custodiat i no redefineix l'estat fiscal |
| UC004-GAP-028 | **TANCAT PER A UC-004:** `unlink(filename)` llegat fora de ruta | la pantalla UC-004 no invoca `eliminarArxiu.php`; el document FINAL està en storage privat i no accepta paths arbitraris del client |
| UC004-GAP-029 | **TANCAT ESTÀTICAMENT CONTRA NORMATIVA VIGENT:** text fiscal/QR | revisió 08/10/2026 contra art. 6 RD 1619/2012, arts. 20–21 Ordre HAC/1177/2024 i especificació AEAT QR v0.5.0. S'han corregit ubicació inicial del QR, quiet zone i ASCII de `numserie`. Continua pendent render visual real/preproducció, que no pot substituir-se per inspecció de codi. |
| UC004-GAP-030 | **FORA DE LA RUTA UC-004 FINAL:** defecte del generador documental llegat | no bloqueja UC-004 perquè la UI FINAL no utilitza `generaFactura()` per previsualitzar/descarregar |
| UC004-GAP-031 | **DECISIÓ TANCADA:** no mapar `E_FACT` llegat com a autoritat fiscal | UC-004 FINAL usa estats SIF (`ESTAT_FACTURA`, `ESTAT_COBRAMENT`, `ESTAT_AEAT`) i no crea una shadow invoice llegada; qualsevol read-model haurà de projectar semàntica, no copiar el flag |
| UC004-GAP-032 | **TANCAT AL CODI / PENDENT E2E:** estat documental post-COMMIT | `document_job`, worker, retries, stale recovery, ownership per intent, snapshot immutable, renderer PDF/QR, storage verificat, `READY/ERROR`, polling i download UC-004 amb scope específic estan implementats. El projector documental prioritza l'últim job PDF i bloqueja representacions obsoletes quan hi ha una generació nova no completada; tests dedicats cobreixen v1 READY + v2 PENDING, latest COMPLETED i document absent/no READY. Falta validar E2E/normativa |

### P2 — evidència i tancament

| ID | Mancança | Evidència / impacte |
| --- | --- | --- |
| UC004-GAP-033 | **PARCIAL:** evidència CI històrica disponible; rerun de la punta bloquejat per runner | commits UC-004 previs tenen suites verdes; els runs del PR #221 es creen però fallen abans de cap step (`runner_id=0`, `steps=[]`), per tant no són una fallada funcional ni un PASS de la punta |
| UC004-GAP-034 | **PREPARAT AL CODI / PENDENT EXECUCIÓ:** preflight + migració + audit post-backfill | abans de migrar cal executar `preflight-uc004-coverage-backfill.php` i exigir `safe_for_backfill=true`; després de migrar, `preflight-invoice-before-payment.php` exigeix `missing_claims=0`, `orphaned_claims=0` i `idempotency_mismatches=0`. Falta evidència sobre l'entorn objectiu |
| UC004-GAP-042 | **CONTROLS IMPLEMENTATS / PENDENT EXECUCIÓ:** configuració real SIF + bridge intranet | `preflight-invoice-before-payment.php` exigeix key-id, secret HMAC >=32, skew 30–900, signed paths UC-004 exactes, write roles, identitat/domicili emissor, storage i runtime PDF; `preflight-uc004-sif-bridge.php` exigeix URL HTTPS, coincidència URL↔signed path, document URL derivable/segur i el mateix contracte de secret/key-id. Els clients i `InternalApiAuthenticator` rebutgen secrets <32 també en runtime. Falta executar els preflights amb secrets/configuració reals de preproducció |
| UC004-GAP-035 | Processador CLI refusa production | és útil per preproducció, no acredita desplegament productiu |
| UC004-GAP-036 | **PARCIALMENT TANCAT A NIVELL DE SERVEIS:** falta E2E HTTP/UI/preproducció | `InvoiceBeforePaymentDocumentPaymentEndToEndTest` cobreix emissió UC-004 → job PENDING → worker → document READY → lectura/hash/auditoria → cobrament posterior sobre el mateix UUID i exigeix 1 factura/1 ALTA/1 cua/1 job/1 document/1 ordre fiscal. Encara falta pantalla/bridge HTTP + entorn real |
| UC004-GAP-037 | **TANCAT A NIVELL DE CODI/TEST, PENDENT EXECUCIÓ REAL:** UC-004 → workspace/document → cobrament | `InvoiceBeforePaymentPaymentWorkspaceFlowTest` cobreix read-model/workspace i `InvoiceBeforePaymentDocumentPaymentEndToEndTest` afegeix document worker/download abans del cobrament. Ambdues mantenen el mateix UUID sense segon ALTA. Pendent executar suite de la punta i E2E HTTP/sessió real en preproducció. |
| UC004-GAP-038 | **TANCAT A NIVELL DE SUITE / PENDENT EXECUCIÓ I UI REAL:** concurrència de dos operadors | `InvoiceBeforePaymentConcurrencyTest` + `ConcurrentInvoiceBeforePaymentWorker` executen dos processos reals: claus diferents mateix origen → només una factura; mateixa clau → mateix UUID amb un reús. Falta executar la suite de la punta i, com a acceptació, prova de pantalla/preproducció. |
| UC004-GAP-039 | **TANCAT AL CODI UI + SIF:** optimistic concurrency per fingerprint | la UI guarda el fingerprint del preview i la confirmació rellegeix servidor i exigeix coincidència |

## 8. Fitxers UML que faltaven i s'han creat en aquesta branca

- `documentacio/07-uml-integrat/uc-004-cas-us-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-classes-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-sequencies-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-activitats-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-inventari-artefactes.md`
- `documentacio/07-uml-integrat/uc-004-matriu-cobertura-transversal.md`
- aquest fitxer de traçabilitat i mancances.

El fitxer existent `uc-004-emetre-factura-abans-cobrar.md` continua sent una bona síntesi integrada, però ja no ha d'assumir la càrrega d'explicar per si sol totes les diferències ACTUAL/FINAL.

## 9. Proves mínimes per passar de PARCIAL a VERIFICAT

1. Invocació directa del mutador actual sense permís: ha de quedar bloquejada.
2. Doble clic i retry exacte: mateix UUID/número.
3. Mateixa clau amb receptor/import/línies diferents: CONFLICT.
4. Clau diferent sobre una inscripció ja coberta: CONFLICT/NEEDS_REVIEW.
5. Tornar enrere i seleccionar de nou: IDs únics.
6. DOM manipulat amb preu diferent: el servidor recalcula i no l'accepta.
7. Entitat visible manipulada: el servidor resol per ID i snapshot.
8. Dos operadors concurrents: una sola emissió vàlida per operació.
9. Error després del COMMIT però abans del PDF: factura conserva UUID/número i document es reprèn.
10. AEAT/doc fallits: no reemissió.
11. Cobrament posterior: `PaymentService` sobre UUID existent, cap segon registre ALTA.
12. Reconciliació llegada: repetible i recuperable després del COMMIT SIF.
13. Auditoria: actor, request/correlation, snapshots i resultat reconstruïbles.
14. Endpoint/document: sense eliminació arbitrària de paths; bridge intranet i SIF han de superar els seus preflights HMAC/URL/path/rols.
15. Executar `InvoiceBeforePaymentDocumentPaymentEndToEndTest` + suite UC-004 sobre el SHA final; després repetir E2E pantalla/HTTP en preproducció amb evidència conservada.

## 10. Ordre recomanat d'implementació

1. **FET AL MAIN:** bridge intranet + endpoint UC-004 amb sessió/rol, CSRF, HMAC, anti-replay, request ID i resposta JSON.
2. **FET AL MAIN:** Selection/Billing/Pricing preflight amb `InvoiceBeforePaymentSelectionRepository`, `InvoiceBeforePaymentBillingPartyRepository`, `InvoiceBeforePaymentServerPayloadAssembler` i `InvoiceBeforePaymentLegacyPreparationService`.
3. **FET EN AQUESTA BRANCA:** el preview consulta coverage UC-004 abans de retornar una confirmació; el confirm manté el guard UNIQUE transaccional i els retries idempotents reutilitzen UUID.
4. **FET AL CODI VERSIONAT:** pantalla connectada al command intern i mutador fiscal llegat retirat amb `410 Gone`.
5. **FET EN AQUESTA BRANCA:** auditoria operacional atòmica de l'emissió.
6. **DECIDIT:** no crear factura shadow ni sentinel a `FACTURA_RELACIONADA`; adaptar read-models llegats a SIF quan calgui.
7. **FET AL CODI:** cua + worker + renderer PDF/QR + custòdia privada verificada + metadata READY + polling/download UC-004 autoritzats; pendent validació E2E/normativa.
8. **FET A NIVELL DE CODI/TEST:** workspace de cobrament posterior per UUID sense reemissió; pendent E2E HTTP/preproducció.
9. **DISSENYAT, NO IMPLEMENTAR A CEGUES:** claim/lock transversal `EXCLUSIVE/ALLOCATED`; `COURSE_ORIGIN_COVERAGE_V1` ja existeix fora del payload fiscal i el preflight bloqueja fins capacity audit. Abans del DDL cal validar candidats reals amb `audit-cross-channel-origin-coverage.php` i `audit-redsys-course-fraction-capacity.php`, inclosos multi-NIF/split payer.
10. Executar proves i preflight/preproducció; conservar evidències.
11. La fitxa funcional està consolidada; marcar UC-004 com verificat només després de l'E2E.

## 11. Artefactes relacionats

- `documentacio/06-fitxes-funcionals/uc-004.md`
- `documentacio/07-uml-integrat/uc-004-emetre-factura-abans-cobrar.md`
- `documentacio/07-uml-integrat/uc-004-cas-us-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-classes-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-sequencies-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-activitats-actual-final.md`
- `documentacio/07-uml-integrat/uc-004-inventari-artefactes.md`
- `documentacio/07-uml-integrat/uc-004-matriu-cobertura-transversal.md`
- `documentacio/07-uml-integrat/uc-004-disseny-claim-transversal.md`
- `documentacio/07-uml-integrat/uc-004-runbook-preproduccio.md`
- `sif/src/Service/CrossChannelOriginCoverageAuditService.php`
- `sif/scripts/audit-cross-channel-origin-coverage.php`
- `sif/scripts/audit-redsys-course-fraction-capacity.php`
- `sif/src/Service/InvoiceBeforePaymentService.php`
- `sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php`
- `sif/src/Service/InvoiceService.php`
- `sif/src/Service/PayloadIdempotencyValidator.php`
- `sif/src/Repository/InvoiceRepository.php`
- `sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php`
- `sif/src/Repository/InvoiceBeforePaymentSelectionRepository.php`
- `sif/src/Repository/InvoiceBeforePaymentBillingPartyRepository.php`
- `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php`
- `sif/src/Service/InvoiceBeforePaymentLegacyPreparationService.php`
- `sif/src/Service/InvoiceBeforePaymentCommandService.php`
- `sif/src/Service/InternalApiAuthenticator.php`
- `sif/src/Service/InternalInvoiceBeforePaymentScopeResolver.php`
- `sif/src/Repository/InternalApiRequestRepository.php`
- `sif/src/Repository/OperationalEventRepository.php`
- `sif/public/api/factures/before-payment.php`
- `sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql`
- `sif/scripts/preview-invoice-before-payment.php`
- `sif/scripts/preflight-invoice-before-payment.php`
- `sif/scripts/process-invoice-before-payment.php`
- `sif/tests/Integration/InvoiceBeforePaymentServiceTest.php`
- `sif/tests/Integration/InvoiceBeforePaymentFlowTest.php`
- `sif/tests/Integration/InvoiceBeforePaymentPreviewScriptTest.php`
- `sif/tests/Integration/InvoiceBeforePaymentPreflightScriptTest.php`
- `sif/tests/Integration/InvoiceBeforePaymentPreproductionScriptTest.php`

**Criteri final d'auditoria:** la pantalla ja abandona l'escriptura fiscal llegada, l'endpoint vell queda 410 i el flux documental UC-004 està implementat fins a renderer PDF/QR, storage privat, polling READY i download segur amb scope específic. La matriu d'excepcions està pràcticament resolta; UC-004 encara no és `VERIFICAT OPERATIU` fins executar la suite sobre el SHA final, l'E2E/preproducció, validar la capacitat `ALLOCATED` i implementar el claim transversal compartit al nucli d'emissió.
