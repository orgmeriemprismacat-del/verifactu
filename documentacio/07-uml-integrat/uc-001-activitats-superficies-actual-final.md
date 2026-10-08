# UC-001 · Activitats i superfícies ACTUAL / FINAL

## 1. Superfícies

| ID | Superfície | ACTUAL | FINAL / límit |
| --- | --- | --- | --- |
| P-UC001-01 | `/api/factures/issue.php` | POST intern signat, rol, actor servidor, no Redsys/no UC-004; el caller no aporta estructures AEAT natives. El snapshot fiscal, emissor i `SistemaInformatico` es congelen server-side dins el SIF. | Operació comercial transversal i acceptació de preproducció. |
| P-UC001-02 | `/api/factures/before-payment.php` | UC-004 amb auth, rol, selecció servidor i coverage. | No saltar-lo via P-UC001-01. |
| P-UC001-03 | Worker Redsys | Handlers especialitzats després de callback/intenció validats; resolució server-side `DS_ORDER → UUID_INTENT → UUID_OPERATION`. Alumne PrisMa conserva també `operation.line_uuid`. | Estendre operació/línies comercials a la resta de productes i completar fencing. |
| P-UC001-04 | Serveis manuals | Builders + idempotència del nucli. | Identificador d'operació comercial independent. |
| P-UC001-05 | Cua/worker AEAT | Procés postcommit separat, `aeat_submission_attempt`, fencing `CLAIM_TOKEN`, `REVIEW` i reconciliació sense reenviament cec. | Resolució operativa dels casos realment `UNCERTAIN`. |
| P-UC001-06 | `alumnes-factura.php` | Consulta SIF read-only + fallback llegat; mutacions llegades amb guards. | Activar/provar flags de cutover; correccions SIF per flux dedicat. |
| P-UC001-07 | `alumnes-genera-factura-abans-pagar.php` | UC-004: selecció, preview/fingerprint, confirmació i resultat. | UC-004 prepara l’ordre; UC-001 emet/reutilitza. |

## 2. Activitat ACTUAL del generic endpoint

```mermaid
flowchart TD
A[POST intern] --> B{HMAC timestamp REQUEST_ID vàlids?}
B -- No --> X[401/409]
B -- Sí --> C{Rol escriptura?}
C -- No --> Y[403]
C -- Sí --> D[Decodificar JSON]
D --> E{REDSYS o invoice-before-payment?}
E -- Sí --> Z[422: flux dedicat]
E -- No --> F[Actor autenticat + emissor servidor si AEAT]
F --> G[Validar clau estructura sumes i traça]
G --> G2[Rebutjar aeat_fields aeat_header aeat del caller]
G2 --> H{Clau existent?}
H -- Sí --> I[Comparar fingerprint i reutilitzar]
H -- No --> J[Numeració + lock cadena]
J --> J1[Freeze snapshot fiscal + Aeat FiscalMapper central]
J1 --> K[Factura línies registre cua relacions]
K --> K1{uuid_operation_line?}
K1 -- Sí --> K2[Validar mateixa operació + import i materialitzar operation_line_invoice_link]
K1 -- No --> K3{uuid_operation?}
K2 --> K3
K3 -- Sí --> K4[linkInvoice operació → factura]
K3 -- No --> L[Enllaçar relació amb línia si unívoca]
K4 --> L
L --> M{Payment inicial?}
M -- No --> N[COMMIT]
M -- Sí --> M1{movement_date estable?}
M1 -- No --> X3[422 + ROLLBACK]
M1 -- Sí --> M2[Validar payment + transaction + allocation]
M2 --> N
```

## 3. Activitat FINAL comuna

```mermaid
flowchart TD
A[Ordre facturació] --> B[Actor/procés + correlació]
B --> C[Lock operació comercial]
C --> D{Obligació coberta?}
D -- Equivalent --> E[Reutilitzar]
D -- Conflictiva --> X[Incidència/correcció]
D -- No --> F[Receptor línies descomptes totals]
F --> G[Snapshot fiscal servidor]
G --> H[Emissió transaccional]
H --> I[Links operació↔línies↔factura]
I --> J[Auditoria append-only]
J --> K[AEAT document sync correus]
K --> L[Resposta amb estats independents]
```

El FINAL continua parcial: audit writer, projecció d’estats, snapshot/mapping fiscal central i la cadena comercial completa d'Alumne PrisMa ja són ACTUAL; resten coverage/creació d'operació i línies per la resta de productes i l'acceptació real de preproducció.

## 4. Activitats ACTUAL per pàgina i apartat real

### 4.1. `alumnes-factura.php`

| Apartat | Codi real | ACTUAL | FINAL / criteri |
| --- | --- | --- | --- |
| Cerca | `alumnes-factura.js` → `sifFactures.php` | POST SIF read-only; fallback llegat. | SIF autoritatiu per factura migrada. |
| Resultats/modal SIF | `search/view` | Estats i dades només lectura. | Cap edició fiscal directa. |
| Documents | `sifDocument.php` | POST i descàrrega. | Custòdia UC-036/78. |
| Edició llegada | `guardarDadesFactura_Factures.php` | Sessió, rol, same-origin i guard SIF. | Bloquejada si governada pel SIF. |
| Anul·lació llegada | `anularFactura_Factures.php` | Mateixos guards; no és anul·lació fiscal SIF. | Derivar al flux fiscal. |

**Càrrega JS actual (07/10):** `alumnes-factura.php` carrega només `js/alumnes-factura.js?ver=1.5`. La cerca/consulta SIF read-only, documents i fallback llegat estan consolidats en aquest únic fitxer; `alumnes-factura-sif.js` ja no es carrega.

### 4.2. `alumnes-genera-factura-abans-pagar.php` — UC-004

```mermaid
flowchart TD
A[Pas 1 cercar/seleccionar inscripcions] --> B[Pas 2 resoldre entitat]
B --> C[POST preview + CSRF]
C --> D[Servidor reconstrueix receptor/imports]
D --> E[Fingerprint autoritatiu]
E --> F{Confirmar mateix preview?}
F -- No/canvi --> C
F -- Sí --> G[POST confirm + expected_fingerprint]
G --> H[UC-004 CommandService]
H --> I[InvoiceService UC-001]
I --> J[Pas 3 UUID + número + cobrament PENDING]
```

El browser envia identificadors, entitat, observacions i fingerprint; no decideix lliurement `series/year/type/totals/lines/aeat_fields`.

### 4.3. Generic endpoint, Redsys i manual

- `/api/factures/issue.php`: frontera interna signada, sense JS públic emissor.
- Redsys: notificació/snapshot validats → `RedsysInvoicePayloadBuilder` resol l'intent i, si existeix, la seva operació comercial → handler → `InvoiceService`; la data del payment ve de la notificació.
- Alumne PrisMa: checkout server-side → operació + `commercial_operation_line` + validació → intent; al callback es recupera `uuid_operation`, el snapshot aporta `line_uuid`, i la factura materialitza tots dos links.
- Manual: builder/servei intern → `InvoiceService`; si hi ha cobrament inicial ha d’aportar `movement_date` real/estable.

## 5. Estat verificat / pendent

- **Inspecció:** superfícies i guards revisats.
- **Tests:** core, endpoint, UC-004 i callers Redsys/manuals PASS a `88e5c922…`.
- **Corregit i verificat 03/10:** `movement_date` obligatòria; la prova nova és PASS a `276fb390…` (961/6 global; fallades alienes a UC-001).
- **Integrat via #145:** link operació→factura, resolució per intent Redsys i materialització de línia comercial Alumne PrisMa. La revalidació 04/10 afegeix la comprovació operació↔línia↔import.
- **Pendent preprod:** flags llegats, HMAC/rol/identitat emissor-SIF, extensió comercial a altres productes i evidència E2E sobre entorn qualificat. El mapper fiscal central ja està implementat; F-112 queda aïllat a PR #207.


## 6. Activitat 04/10–07/10 — mapping AEAT central i línia comercial

- El caller no pot aportar `aeat_fields`, `aeat_header` ni `aeat`; el validador els rebutja abans de numerar.
- `FiscalSnapshotFactory` congela snapshot + identitat runtime i `Aeat\\FiscalMapper` genera l'estructura oficial dins el SIF.
- PREPROD/PROD sense identitat runtime obligatòria → fail-closed abans de persistir.
- `uuid_operation_line` sense `uuid_operation` → 422 abans de transacció fiscal.
- línia comercial inexistent, d'una altra operació o amb import net divergent → CONFLICT i rollback.
- cua AEAT: evidència preassignada/ancorada; resultat incert → `REVIEW/UNCERTAIN`; reconciliació només amb evidència verificada.
- cua Redsys: continua com a superfície adjacent amb fencing fort pendent.
