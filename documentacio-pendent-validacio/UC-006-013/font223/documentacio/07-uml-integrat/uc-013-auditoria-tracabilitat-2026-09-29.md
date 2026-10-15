# UC-013 · Auditoria detallada i matriu de traçabilitat

**Data:** 29/09/2026 · actualització d'implementació 30/09/2026  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Branca d'auditoria:** `audit/uc-013-usoc-2026-09-29`

## 1. Llegenda d'estats

- **DOCUMENTAT**: existeix documentació específica del comportament.
- **IMPLEMENTAT**: existeix codi executable corresponent.
- **VERIFICAT**: contrast estàtic contra codi real del repositori.
- **PROVAT**: execució acreditada amb resultat.
- **PENDENT**: falta implementació, prova o decisió.

## 2. Matriu principal

| Acció | Pàgina/canal | JS/endpoint | PHP/servei | BD/efecte | UC relacionat | DOC | IMP | VER | TEST |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Consultar condicions USOC | web | `mostrarDescomptesUsoc.min.js` | `PaginaDescomptesUsoc.php` | lectura preus/descomptes | UC-013 | Sí | Sí | Sí | No |
| Sol·licitar USOC | web inscripció | `mostrarInscripcionsAfiliats.min.js` | `enviarInscripcioAfiliat.php` | `inscripcions`, TIPUS_DESC=4, VALID_DESC pendent | UC-019/013 | Sí | Sí | Sí | No |
| Comunicar a FEUSOC | web backend | endpoint alta | `enviarInscripcioAfiliat.php` | correu extern | UC-019 | Sí | Sí | Sí | No |
| Mostrar pendents | intranet | `alumnes-validar-descomptes.js` | `Intranet.php` | SELECT VALID_DESC=0 | UC-019 | Sí | Sí | Sí | No |
| Validar afiliació | intranet | POST `sendMsgValidatCurosDescomptes.php` + CSRF + requestId | `sendMsgValidatCurosDescomptes()` + `ROLS_EDITAR` | VALID_DESC=1 | UC-019/013 | Sí | Sí | Sí | test de regressió existent |
| Denegar afiliació | intranet | mateix endpoint | mateix mètode | VALID_DESC=2 i possible canvi A_PAGAR | UC-019 | Sí | Sí | Sí | No |
| Emetre/cobrar alumne | worker/SIF | callback UC-03 | `RedsysUsocInvoiceService` | factura + payment + allocation | UC-019a/013 | Sí | Sí | Sí | Tests existeixen |
| Persistir pendent entitat | SIF | resposta + checkpoint | `RedsysUsocInvoiceService` + `UsocFinancingCaseRepository` | `usoc_financing_case=PENDING_ENTITY_INVOICE` | UC-013 | Sí | Sí | Sí | VERIFICAT CI · run 36657971568 |
| Emetre factura entitat | UI autònoma + panell Consulta/Modifica alumne + API signada | `SifInternalUsocClient` / `/api/usoc/manage.php` | `UsocEntityInvoiceService` + `UsocFinancingCaseRepository::requireForEntityInvoice()` + `UsocStudentInvoiceLinkRepository` | valida checkpoint abans d'emetre; factura PENDING + `fact_rels` + `ENTITY_INVOICED` | UC-019b/013 | Sí | Sí | Sí | tests de servei/checkpoint i contractes UI PASS en CI |
| Cobrar entitat | UI autònoma + panell contextual + API signada + ruta preproducció | `register_entity_payment` / `process-usoc-entity-payment.php` | `UsocEntityPaymentService` → `PaymentService` → `UsocCaseReconciler` | payment/allocation + actualització immediata `usoc_financing_case` | UC-002/022/024/013 | Sí | Sí | Sí | VERIFICAT CI · run 36657971568 |
| Conciliar dues parts | CLI/preproducció | `reconcile-usoc-case.php` | `UsocCaseReconciler` | actualitza `usoc_financing_case` segons estats de factura i imports | UC-013 | Sí | Sí | Sí | Test afegit, execució no acreditada |
| Canvi/baixa | intranet + preview/planner USOC | `LegacyUsocLifecycleGuard` / `lifecycle_guard` / `lifecycle_plan` | guard + planner | bloqueig fail-closed + snapshot/pla separat per pagador | UC-013/026/027 | Sí | Sí | Sí | 744/744 als runs previs |
| Executar baixa USOC | modal intranet + API signada | `execute_cancellation` + checkpoint sessió | `UsocCancellationExecutionService` → rectificativa/refund per pagador | `usoc_lifecycle_execution`, `operational_event`, `enrollment_cancellation_event`, factures/payment | UC-013/027/005/002 | Sí | Sí | Sí | **run `36942709607`: 838/838 servei**; contracte handoff **PASS · run 36943206570** |
| Executar canvi de curs USOC | modal intranet + preview/prepare + API signada | `sifUsocCourseChangePreview.php`, `sifUsocCourseChangePrepare.php`, endpoint legacy | `UsocCourseChange*` + adaptador legacy SIF-managed | `usoc_lifecycle_execution`, factures/rectificacions, payments/allocations, `enrollment_fund_movement`, `usoc_financing_case` | UC-013/026/005/002 | Sí | **PR #223** | Verificació estàtica/contractual | CI/preproducció pendent |

## 3. Evidència específica

### A. Sol·licitud USOC
`enviarInscripcioAfiliat.php` força `TIPUS_DESC=4`, usa `anticipi-preu-usoc`, crea la inscripció i envia petició de confirmació a FEUSOC.

### B. Validació
`Intranet.php` conté:
- `cnsAlumnDescNoValidat` → `VALID_DESC=0`;
- `updValidDescByInsc`;
- `updValidDescByInscPreu`;
- lògica específica per `TIPUS_DESC==4`.

### C. Factura alumne
`RedsysUsocInvoiceService`:
- exigeix import entitat positiu;
- emet factura alumne;
- incorpora el cobrament Redsys;
- retorna `entity_invoice_pending`.

### D. Factura entitat
`UsocEntityInvoiceService`:
- exigeix dades fiscals explícites;
- emet sense payment;
- retorna `payment_registered=false`.

### E. Idempotència
`InvoiceService` reutilitza només després de:
`PayloadIdempotencyValidator::assertMatches(payload, IDEMPOTENCY_PAYLOAD_HASH)`.

Per tant el conflicte semàntic d'una mateixa clau amb payload diferent queda protegit al nucli.

## 4. Mancances tècniques prioritzades

### P0 — implementats en repositori el 30/09/2026
1. **Identitat de la inscripció — TANCAT EN CODI:** `LegacyUsocSnapshotRepository` exigeix `ID_INSC` i consulta `IDPAG + ID`; s'ha eliminat `ORDER BY ID LIMIT 1`.
2. **Relació factura alumne — TANCAT EN CODI:** `UsocStudentInvoiceLinkRepository` valida UUID, `ID_INSC`, `IDPAG`, canal/tipus Redsys USOC i total de la factura alumne.
3. **Checkpoint durable — IMPLEMENTAT:** `usoc_financing_case` + `UsocFinancingCaseRepository` persisteixen factura alumne, factura entitat, imports i estat.
4. **Conciliació — IMPLEMENTADA EN LA RUTA USOC:** `UsocEntityPaymentService` registra el cobrament i invoca `UsocCaseReconciler`; `reconcile-usoc-case.php` queda com a eina controlada de recuperació. L'endpoint genèric de pagaments no té aquest hook específic.

### P1
4. Validació legacy via POST + CSRF + `ROLS_EDITAR` — IMPLEMENTADA; traça persistent SIF en dues fases també IMPLEMENTADA amb `usoc_validation_decision`.
5. `IDPAG` legacy — IMPLEMENTAT allocator compartit amb named lock MySQL als fluxos actuals identificats.
6. Adaptador/pantalla final — IMPLEMENTAT EN REPOSITORI: pantalla autònoma + panell contextual a Consulta/Modifica alumne, sobre API interna HMAC i `capabilities.manage`.
7. Menú implementat de forma fail-closed a `mostrarSideBarMenu.php` amb `SIF_USOC_MENU_ROLES`. Pendent validar configuració/rols/secrets amb `preflight-usoc-intranet.php` i desplegament real.
8. E2E de servei amb reintent alumne, reintent entitat, pagament parcial i pagament complet — **PROVAT CI** al run `36660979100`; resta E2E navegador/preproducció i canvi/baixa.

### P2 · Traça durable de la decisió legacy — IMPLEMENTADA EN REPOSITORI

La decisió `VALID_DESC=0→1/2` afecta la BD legacy però ha de quedar auditable també al SIF. No s'ha d'afegir una simple inserció posterior a `sif_audit_event`, perquè això aparentaria una atomicitat entre dues BDs que no existeix.

Protocol definit:

1. **REQUESTED al SIF abans de mutar legacy**
   - actor autenticat del backend;
   - `ID_INSC`;
   - decisió sol·licitada (APPROVE/REJECT);
   - `requestId` estable del gest de secretaria;
   - `correlationId = USOC|VALIDATION|ID_INSC:<id>`;
   - cap factura ni cobrament.
2. Si el SIF no pot persistir `REQUESTED`, la mutació legacy no s'executa.
3. El legacy aplica `VALID_DESC=1/2` i la seva comunicació.
4. **COMMITTED al SIF** amb la decisió efectivament aplicada i hash de l'estat.
5. Si el pas 4 falla, el `REQUESTED` persistent permet detectar/reconciliar l'operació sense repetir cegament el correu o la mutació legacy.
6. El reconciliador ha de poder llegir `REQUESTED` sense `COMMITTED`, contrastar el `VALID_DESC` legacy real i completar o marcar `REVIEW_REQUIRED`.
7. Un reintent amb mateix `requestId` i mateixa decisió és idempotent; mateixa identitat amb decisió contradictòria requereix un nou esdeveniment auditat, mai sobreescriptura.

Aquesta peça està **IMPLEMENTADA I PROVADA EN CI** mitjançant `UsocValidationDecisionService`, `UsocValidationDecisionRepository`, la migració `000031`, les accions internes `begin_validation_decision` / `complete_validation_decision`, la classificació local `LegacyDiscountValidationLookup` i el reconciliador `reconcile-usoc-validation-decisions.php`. Run `36663075293`: **666 passed, 0 failed**, inclosa la prova de deriva post-commit.

### Decisió funcional
9. Variant curs gratuït USOC / alumne=0.
10. Consolidar percentatge comercial vigent.
11. Confirmar classificació fiscal de totes les variants que utilitzen el builder EXEMPT.

## 5. Matriu de proves

| ID | Escenari | Esperat | Estat |
| --- | --- | --- | --- |
| US13-01 | VALID_DESC=0 | no emissió USOC | PENDENT EXECUCIÓ |
| US13-02 | validació positiva | snapshot coherent | PENDENT EXECUCIÓ |
| US13-03 | callback alumne duplicat | mateixa factura/payment | TEST EXISTENT, EXECUCIÓ NO ACREDITADA |
| US13-04 | factura entitat repetida equivalent | reús | TEST EXISTENT |
| US13-05 | mateixa clau, amount diferent | CONFLICT | TEST AFEGIT EN AQUESTA BRANCA |
| US13-06 | mateixa clau, NIF diferent | CONFLICT | TEST AFEGIT EN AQUESTA BRANCA |
| US13-07 | UUID alumne aliè | bloqueig | TEST AFEGIT · CODI IMPLEMENTAT |
| US13-08 | IDPAG ambigu | `ID_INSC` obligatori; no fallback | TEST AFEGIT · CODI IMPLEMENTAT |
| US13-09 | factura entitat sense ingrés | PENDING, 0 payments | TEST EXISTENT |
| US13-10 | cobrament entitat parcial real via PaymentService | `ENTITY_PARTIAL` | PASS CI · run 36657971568 |
| US13-11 | reintents alumne/entitat + 10 € + 15 € sobre factura entitat de 25 € | `FINANCING_RECONCILED` | **PROVAT E2E CI · run 36660979100** |
| US13-12 | alumne=0 | circuit especial o bloqueig explícit | **BLOQUEIG PROVAT** · `testRejectsZeroStudentAmountUntilFreeUsocCircuitIsDefined`, run `36730189405`; decisió funcional/fiscal pendent |

## 6. Fitxers del paquet UC-013

- `documentacio/06-fitxes-funcionals/uc-013.md`
- `documentacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md`
- `documentacio/07-uml-integrat/uc-013-activitats-pagines-actual-final.md`
- `documentacio/07-uml-integrat/uc-013-auditoria-tracabilitat-2026-09-29.md`

## 7. Estat de tancament

**DOC:** ampliada i específica.  
**IMP:** parcial.  
**VERIFICACIÓ ESTÀTICA:** sí.  
**TEST EXECUTAT:** sí, amb evidència CI històrica UC-013; regressió del SHA de la branca de tancament pendent.  
**PREPRODUCCIÓ:** no acreditada.  
**PRODUCCIÓ:** no acreditada.

Els P0 estructurals estan implementats. El run `36660979100` acredita l'E2E de doble facturació; la decisió durable `VALID_DESC` també està implementada/provada. Per la baixa USOC, el run `36942709607` acaba **SUCCESS, 838 passed / 0 failed** i acredita l'executor per pagador, límits de refund, retry idempotent i decisions diferides. El UC-013 encara no es marca TANCAT perquè falta CI executable del SHA final, preproducció/navegador i resolució de les decisions funcionals/fiscals pendents. La implementació específica del canvi de curs USOC ja està reconciliada al PR #223. El handoff de **baixa** sí està implementat i acreditat històricament.


### Evidència addicional · regla comercial no codificada al SIF

El run `36730189405` acaba **SUCCESS, 730 passed / 0 failed** i incorpora:
- `testUsesExplicitAmountsWithoutFixedUsocPercentage`: un snapshot 73,00 € alumne + 27,00 € entitat es construeix sense cap regla 20/25 hardcoded;
- `testRejectsZeroStudentAmountUntilFreeUsocCircuitIsDefined`: 0,00 € per la part alumne es rebutja amb validació fins que existeixi un circuit funcional/fiscal específic.

Per tant, la discrepància 20 %/25 % queda com a decisió de negoci, no com a constant tècnica del SIF.


## 8. Revalidació 08/10/2026 · inici del tancament sobre main actual

**Branca nova:** `audit/uc-013-tancament-2026-10-08`. No es reutilitza ni es fusiona directament el PR #152, perquè havia quedat fortament divergit de `main`.

### Mancances tancades en codi/documentació de la branca

| ID | Troballa | Estat 08/10 |
| --- | --- | --- |
| UC13-GAP-DOC-CLASSES | Falta classes ACTUAL/FINAL separades a main | **TANCAT EN BRANCA** |
| UC13-GAP-DOC-SEQUENCES | Falta seqüències ACTUAL/FINAL separades | **TANCAT EN BRANCA** |
| UC13-GAP-COURSE-CONTRACT | Falta contracte FINAL separat del canvi de curs | **TANCAT DOCUMENTALMENT I IMPLEMENTAT AL PR #223**; evidència CI/preproducció pendent |
| UC13-GAP-MONEY-FLOAT | Imports UC-013 comparats/calculats amb float | **TANCAT EN NUCLI AUDITAT DE LA BRANCA** amb `DecimalAmount`; CI pendent |
| UC13-GAP-PREPROD-ASSET-HOST | JS/CSS carregats des de producció en preproducció | **TANCAT EN BRANCA** a superfícies auditades; contract-test afegit |
| UC13-GAP-MENU-FLAG | Menú podia aparèixer amb UI deshabilitada | **TANCAT EN BRANCA** |
| UC13-GAP-PREFLIGHT-INTRANET-RUNTIME | No hi havia preflight del host intranet | **TANCAT EN CODI**; execució real pendent |
| UC13-GAP-CROSS-HOST-CONFIG | Sense comparació SIF ↔ intranet | **TANCAT EN CODI**; evidència real pendent |
| UC13-GAP-COURSE-EXEC | Canvi de curs específic USOC executiu | **TANCAT EN CODI AL PR #223**; CI/preproducció pendent |

### Estat d'acceptació

- **DOCUMENTAT:** avançat; paquet ACTUAL/FINAL completat a la branca.
- **IMPLEMENTAT:** nucli de doble facturació + baixa a `main`; canvi de curs específic implementat al PR #223.
- **VERIFICAT ESTÀTICAMENT:** sí per les peces revisades.
- **CI SHA BRANCA:** workflows creats però sense runner/steps; no acrediten execució del suite.
- **PREPRODUCCIÓ/NAVEGADOR:** pendent.
- **PRODUCCIÓ:** no acreditada.
