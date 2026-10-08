# UC-001 · Revalidació exhaustiva contra `main` — 2026-10-04

> **SUPERSEDIT PER LA REVALIDACIÓ 07/10/2026:** aquest document es conserva com a evidència històrica del tall anterior. Per a l'estat canònic actual d'UC-001, inclòs el mapper fiscal central #186/#187 i F-112/PR #207, vegeu [uc-001-revalidacio-2026-10-07.md](uc-001-revalidacio-2026-10-07.md).

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base auditada inicialment:** `main@464cd16f9b3bb317ec1425cf55d3ba42d1276dd6`  
**Base final reconciliada:** `main@539750918b48d6c861d233237f26edc7563b3130`  
**Auditoria anterior integrada:** PR #145, merge `04a4847037735df3892008a62b108ebe77c98941`  
**Branca d'aquesta revalidació:** `audit/uc-001-revalidation-2026-10-04`

## 1. Resposta de cobertura

UC-001 **sí disposa de totes les peces documentals principals** demanades. No cal reconstruir-lo des de zero.

| Peça | Existeix | Contrastada 04/10 | Estat |
| --- | --- | --- | --- |
| Fitxa funcional | Sí — `06-fitxes-funcionals/uc-001.md` | Sí | Actualitzable amb F-110/F-111 |
| Fitxa + UML integrat | Sí | Sí | Revalidada |
| Classes ACTUAL/FINAL | Sí | Sí | Actualitzada amb AEAT postcommit i guard comercial |
| Seqüències ACTUAL/FINAL | Sí | Sí | Actualitzada amb evidència/reconciliació AEAT |
| Activitats ACTUAL/FINAL per superfície | Sí | Sí | Revalidada |
| Inventari PHP/JS | Sí | Sí | Actualitzat amb peces creades després de #145 |
| Auditoria/traçabilitat | Sí | Sí | Ampliada amb F-110/F-111 |
| Codi PHP del nucli | Sí | Sí | Revisat contra `main` |
| JS emissor genèric | No aplica | Sí | L'endpoint UC-001 és servidor-servidor |
| Proves UC-001 | Sí | Sí per inspecció | Reexecució del head 04/10 pendent del gate CI |
| Acceptació preproducció | No | No | Pendent |
| Acceptació producció | No | No | Bloquejada pels pendents transversals |

## 2. Diferència real respecte del tancament de PR #145

El nucli UC-001 integrat a #145 continua estable a `main`: `InvoiceService`, `InvoicePayloadValidator`, `InvoiceRepository`, `issue.php`, policy/scope i idempotència no han estat substituïts per una implementació alternativa.

Des del merge `04a484…`, `main` ha incorporat canvis transversals, especialment:

- ledger d'intents AEAT amb evidència preassignada;
- ancoratge immutable del hash de resposta AEAT i HTTP status;
- reconciliació de `UNCERTAIN` des d'evidència privada verificada;
- reconciliació de resultats terminals en `REVIEW`;
- noves peces de model comercial, inclòs `CommercialOperationLineRepository`;
- evolució de callers i casos adjacents.

Per tant, la documentació de 03/10 que encara deia «CI #145 pendent» o descrivia només la cua AEAT anterior ha quedat parcialment històrica.

## 3. Estat per dimensió

| Dimensió | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Emissió/reús transaccional | Sí | Sí | Sí al gate específic de #145; reexecució 04/10 pendent | Preprod |
| Idempotència clau + payload complet | Sí | Sí | Sí | Dades històriques sense hash continuen fail-closed |
| Numeració/cadena/registre/control/cua | Sí | Sí | Sí | Acceptació d'entorn |
| Payment inicial estable | Sí | Sí | Sí | Cap |
| HMAC/anti-replay/rol/actor servidor | Sí | Sí | Sí específicament | Config real preprod |
| Operació comercial → factura | Sí | Sí quan arriba `uuid_operation` | Sí específicament | Cobertura obligatòria transversal |
| Línia comercial → línia factura | Sí | Sí quan arriba `uuid_operation_line` | Sí específicament | Propagació a tots els builders |
| Coherència operació ↔ línia comercial | Sí, des d'aquesta revalidació | **Corregida F-111** | Proves noves afegides; gate CI pendent | Reexecució |
| Snapshot AEAT requerit PRE/PROD | Sí | **Endurit F-110** | Prova nova afegida; gate CI pendent | Builders complets |
| Cua AEAT / incertesa remota | Sí | Sí | Tests d'integració existents; gate del main actual pendent | Exercici preprod amb evidència real |
| Any fiscal separat de l'acadèmic | Sí | UC-004 sí; resta no | No transversal | **Pendent F-107** |
| Assembler AEAT server-side transversal | Sí com a FINAL | No | No | **Pendent F-109** |
| Rectificatives R1–R5 | Sí per família | Parcial en fluxos específics | No complet des d'UC-001 | Pendent flux rectificatiu |
| Mutació llegada després de cutover | Sí | Guard implementat | No en configuració real | Activar/provar flags |
| Producció | Sí com a criteri | No acreditada | No | Bloquejada |

## 4. Codi PHP real revisat

### 4.1. Nucli UC-001

- `sif/src/Service/InvoiceService.php`: validació, fail-closed AEAT, idempotència, transacció, numeració, enllaç comercial, payment, projecció d'estats i audit events.
- `sif/src/Service/InvoicePayloadValidator.php`: estructura, família sèrie/tipus, imports, exempció, identitats d'operació i traça.
- `sif/src/Repository/InvoiceRepository.php`: factura/línies, registre fiscal, `factura_registre_control`, cadena, `fiscal_queue`, `fact_rels`, materialització de línia comercial.
- `sif/src/Repository/FiscalSequenceRepository.php`: numeració per sèrie/any.
- `sif/src/Service/PayloadIdempotencyValidator.php`: fingerprint canònic de negoci excloent metadades de traça.
- `sif/public/api/factures/issue.php`: POST intern signat, rol, policy i emissor/SIF server-owned.

### 4.2. AEAT actual

- `RegistrationSnapshot` congela l'alta només quan hi ha `aeat_fields`.
- `FiscalQueueProcessor` separa l'enviament postcommit i envia a `REVIEW` els resultats incerts.
- `AeatSubmissionAttemptRepository` persisteix intent, evidence id i ancoratge de resposta.
- `AeatEvidenceReconciliationService` resol un intent `UNCERTAIN` només si l'evidència privada, hashes, HTTP 200, identitat d'intent i payload immutable coincideixen.
- `AeatReviewReconciliationService` reconcilia un resultat terminal ja persistit sense reenviament cec.

Això millora l'ACTUAL respecte del document 03/10, però **no crea l'assembler fiscal transversal que encara falta als builders**.

### 4.3. Builders/callers

- Curs, pack, grup i USOC continuen derivant `year` de `inscription.ANY`.
- Regal usa `gift.ANY` o any actual.
- UC-004 ja separa `fiscal_year` del curs/edició.
- Alumne PrisMa crea operació + línia comercial trusted i les propaga fins a la factura.
- Pack/grup/regal/USOC/manual no acrediten encara la mateixa cobertura comercial transversal.
- Els serveis manuals exigeixen `movement_date` real/estable si creen payment inicial.

## 5. PHP/JS per pàgina i apartat

### 5.1. `alumnes-factura.php`

**ACTUAL:** consulta SIF read-only, vista i documents; fallback llegat. Els endpoints d'edició/anul·lació llegats tenen sessió/rol/same-origin i `SifLegacyInvoiceMutationGuard`.

**No és UC-001 emissor.** El JS no construeix un payload fiscal complet cap a `issue.php`.

**Pendent:** provar a preproducció que els flags de cutover bloquegin realment la mutació llegada d'una factura governada pel SIF.

### 5.2. `alumnes-genera-factura-abans-pagar.php`

És UC-004 i reutilitza UC-001. El browser selecciona IDs/entitat i conserva el fingerprint; el servidor reconstrueix imports/receptor i emet via command service.

**ACTUAL:** preview → fingerprint → confirmació → `InvoiceService` → cobrament `PENDING`.

### 5.3. Redsys

Callback validat → cua → worker → builder específic → `InvoiceService`. Alumne PrisMa resol `DS_ORDER → UUID_INTENT → UUID_OPERATION` i conserva `line_uuid`.

**Pendent adjacent:** la cua Redsys encara usa `LOCKED_BY`/temps però no un token de fencing equivalent al de la cua AEAT; un worker antic podria intentar finalitzar després d'una recuperació de lock. Es manté com a deute transversal Redsys, no es declara resolt des d'UC-001.

### 5.4. Manual

Builders especialitzats → payload servidor → `InvoiceService`. No hi ha JS públic amb autoritat fiscal plena.

### 5.5. Worker AEAT

El worker és postcommit i no forma part de la transacció d'emissió. La cua conserva el payload fiscal congelat i qualsevol incertesa remota passa a revisió/reconciliació; no s'ha de reenviar a cegues.

## 6. Troballes noves de la revalidació 04/10

### F-110 · `aeat_fields => null` podia saltar el fail-closed del nucli

**Abans:** `InvoiceService` comprovava només `array_key_exists('aeat_fields', payload)`.  
**Problema:** en PREPROD/PROD, un caller directe podia aportar la clau amb valor `null`; el guard passava, però `RegistrationSnapshot` usa `isset()` i ho interpretava com a «sense snapshot oficial».  
**Impacte:** emissió sense snapshot AEAT tot i estar en entorn qualificat.  
**Correcció 04/10:** el nucli exigeix que `aeat_fields` existeixi i sigui un array abans de numerar/persistir.  
**Prova:** `IssueInvoiceTest::testQualifiedEnvironmentRejectsNullOfficialAeatSnapshotBeforeMutation`; espera 422 i zero factura/registre/seqüència consumida.  
**Estat:** **IMPLEMENTAT; EXECUCIÓ CI DEL HEAD PENDENT**.

### F-111 · incoherència possible `uuid_operation` ↔ `uuid_operation_line`

**Abans:** la FK garantia que `UUID_LINE` existís, però no que aquesta línia pertanyés a l'operació que `InvoiceService` enllaçava amb la factura. Tampoc es contrastava el `NET_AMOUNT` de la línia comercial amb el total de la línia fiscal.

**Risc:** un payload intern incorrecte podia deixar:
- `commercial_operation A → factura`;
- `commercial_operation_line B → factura_linia`.

Això trencava la traçabilitat operació → línia → factura.

**Correcció 04/10:**
1. `InvoicePayloadValidator` rebutja `uuid_operation_line` si no hi ha `uuid_operation`;
2. `InvoiceRepository` bloqueja i llegeix la línia comercial;
3. comprova que `UUID_OPERATION` coincideixi;
4. comprova que `NET_AMOUNT == line.total`;
5. qualsevol divergència produeix CONFLICT i rollback complet.

**Proves noves:**
- `InvoicePayloadValidatorTest::testRejectsCommercialOperationLineWithoutOperationUuid`;
- `IssueInvoiceTest::testRejectsCommercialLineFromDifferentOperationAndRollsBack`;
- `IssueInvoiceTest::testRejectsCommercialLineAmountMismatchAndRollsBack`.

**Estat:** **IMPLEMENTAT; EXECUCIÓ CI DEL HEAD PENDENT**.

## 7. Troballes anteriors que canvien d'estat

| ID | Estat 03/10 | Estat 04/10 |
| --- | --- | --- |
| F-106 operació comercial | Core + Alumne PrisMa implementat, «CI pendent» | **Integrat a main via #145; cobertura altres callers continua pendent** |
| F-108 operation line | Alumne PrisMa E2E, «CI pendent» | **Integrat; F-111 afegeix invariant operació/línia/import** |
| F-109 AEAT assembler | Pendent | **Continua pendent** |
| F-107 any fiscal | Migració pendent | **Continua pendent** |
| Incertesa AEAT | REVIEW/reconciliació parcial | **Mecanisme d'evidència ancorada + reconciliació UNCERTAIN implementat; exercici d'entorn pendent** |
| CI #145 | Pendent en alguns documents | **Històricament executat/acceptat per UC-001 i PR fusionada** |
| CI de la branca 04/10 sobre `main@539750…` | No aplicava | **Gate del PR de revalidació pendent d'execució/resultat** |

## 8. FINAL que encara no existeix complet

El FINAL d'UC-001 continua requerint:

1. `ServerFiscalSnapshotAssembler` o equivalent que construeixi server-side tot el bloc AEAT oficial per tots els callers;
2. regla explícita d'any fiscal independent de l'any acadèmic i pla de migració/històric;
3. coverage guard comercial global abans de numerar, també entre claus diferents;
4. operació/línies comercials autoritatives per pack, grup, regal, USOC, manual i resta de variants;
5. classificació completa R1–R5 als fluxos rectificatius;
6. configuració i evidència de preproducció: HMAC, rols, issuer, identitat SIF, flags de cutover, BD segregada i rollback;
7. prova de punta a punta en preproducció amb worker AEAT, evidència privada i reconciliació d'incertesa;
8. tancament del fencing de la cua Redsys al seu UC/àrea corresponent.

## 9. Criteri de tancament

### Auditoria documental i de codi

**COBERTA.** No hi ha una fitxa/UML principal d'UC-001 que falti crear. Aquesta revalidació corregeix dues invariants reals i actualitza la fotografia documental.

### Implementació core

**SUBSTANCIALMENT IMPLEMENTADA I ENDURIDA**, incloses F-110/F-111 en aquesta branca.

### Verificació

- evidència específica anterior de #145: disponible i integrada;
- proves noves de F-110/F-111: incorporades;
- **no declarar PASS d'aquesta branca fins que finalitzi el gate CI del head**.

### Preproducció/producció

**PENDENT / BLOQUEJADA** pels gaps transversals i d'entorn enumerats a §8.

## 10. Fitxers modificats en aquesta revalidació

### Codi

- `sif/src/Service/InvoiceService.php`
- `sif/src/Service/InvoicePayloadValidator.php`
- `sif/src/Repository/InvoiceRepository.php`

### Proves

- `sif/tests/Unit/InvoicePayloadValidatorTest.php`
- `sif/tests/Integration/IssueInvoiceTest.php`

### Documentació

- aquesta revalidació;
- fitxa funcional;
- classes ACTUAL/FINAL;
- seqüències ACTUAL/FINAL;
- activitats/superfícies ACTUAL/FINAL;
- inventari PHP/JS;
- auditoria/traçabilitat;
- fitxa UML integrada;
- índex UML.

**Regla de lectura:** «documentat» no equival a «implementat»; «implementat» no equival a «verificat»; «verificat en CI» no equival a «acceptat en preproducció» ni «llest per producció».
