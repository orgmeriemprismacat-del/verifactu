# UC-002 · Activitats ACTUAL / FINAL per pàgina i apartat

**Revalidació:** 2026-10-08  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Tancament auditat:** PR #215 (`audit/uc-002-closeout-2026-10-07`)

## P-PAG-01 · `/alumnes/pagaments/` — cerca

### ACTUAL
```mermaid
flowchart TD
A[Obrir Pagaments] --> B[Indicar DNI/NIF, codi regal o factura]
B --> C{exactament un criteri?}
C -- no --> X[Error UI]
C -- sí --> D[POST JSON buscarInfomacioPagament.php]
D --> E[Sessió + same-origin + actor]
E --> F[SifInternalApiClient::searchInvoices]
F --> G[Factures SIF canòniques]
G --> H[Render resultats]
```

El legacy només ajuda a resoldre `ID_INSC` o relació de regal; no és la font econòmica final.

### FINAL
Mateix flux, amb evidència E2E i política de minimització/traça de lectura validada en preproducció.

## P-PAG-02 · Workspace de factura

### ACTUAL
```mermaid
flowchart TD
A[Obrir situació econòmica] --> B[POST mostrarModalInfoPag.php]
B --> C[viewInvoice SIF]
C --> D[projectInvoiceView]
D --> E[Mostrar total/cobrat/pendent/AEAT/cronologia]
E --> F[Generar command_id UUIDv4]
```

La UI mostra explícitament `EMESA_ABANS_COBRAMENT`, moviments, referència, banc, import i, quan correspon, inscripció del fraccionament.

## P-PAG-03 · `ajax/alumnes/efectuarPagament.php`

### ACTUAL
```mermaid
flowchart TD
A[POST JSON] --> B[Sessió / lectura autoritzada]
B --> C[Same-origin + permís edició]
C --> D[Actor + rols]
D --> E[Rellegir factura SIF]
E --> F[SifPaymentWorkspace::decide]
F --> G{Acció}
G -- REGISTER_PAYMENT --> H[registerPayment SIF]
G -- APPLY_CREDIT --> I[applyCredit SIF]
G -- ISSUE_AND_PAY --> J[issueInvoiceWithPayment SIF]
G -- UC específica --> K[No mutar; retornar route/resolution]
H --> L[Rellegir factura]
I --> L
J --> L
L --> M[JSON final]
```

**Retirat:** `Intranet::efectuarPagament()` i resposta HTML/text com a writer econòmic UC-002.

## P-PAG-04 · `/api/payments/register.php`

### ACTUAL
```mermaid
flowchart TD
A[POST signat] --> B[InternalApiAuthenticator]
B --> C[Replay guard internal_api_request]
C --> D[Allowlist SIF_PAYMENT_WRITE_ROLES]
D --> E{Ruta UC-002 admissible?}
E -- no --> X[REJECTED + handoff UC-006/024/025 o flux devolució]
E -- sí --> F[PaymentAuditContextFactory]
F --> G[PaymentActionGateway REQUESTED]
G --> H[assertAttributionContract]
H --> I[PaymentService::registerPaymentInTransaction]
I --> J[Idempotència + external receipt]
J --> K[PaymentRepository]
K --> L[payment_transaction + allocations + estat]
L --> M[Ledger ID_INSC si aplica]
M --> N[PaymentActionGateway terminal]
N --> O[JSON]
```

**Actual:** JSON invàlid o rol denegat després d’HMAC deixa `REJECTED`; una petició no autenticada no escriu ledger funcional. L’endpoint és `CHARGE`-only, rebutja TPV/Redsys, reclamacions i compensacions directes, exigeix rebut extern estable per cobrament intranet i comprova l’atribució d’inscripció abans de l’INSERT. Continua pendent només l’evidència runtime.

## P-PAG-05 · Persistència i invariants

### ACTUAL
- imports i assignacions positius, dos decimals, suma exacta;
- `FOR UPDATE` sobre la factura abans de validar saldo pendent;
- al repositori, CHARGE/COMPENSATION no poden superar el pendent; a `/api/payments/register.php` UC-002 només s’admet CHARGE;
- original rectificada o factura R* queda bloquejada per cobrament aïllat;
- `payment_external_receipt_claim` evita duplicar el mateix `DS_ORDER`/referència externa;
- recàlcul de `ESTAT_COBRAMENT` després de cada assignació sense conversió intermèdia a `float` i comptant només `payment_transaction.ESTAT='CONFIRMED'`;
- imports limitats al rang de `DECIMAL(12,2)`;
- `REFUND_EXIT` de la mateixa factura+inscripció reobre capacitat de línia per a un recobrament posterior, sense permetre finançament net negatiu.

## P-PAG-06 · Fraccionament / inscripció

### ACTUAL
La UI resol `enrollment_ids`; el fraccionament exigeix una inscripció quan n’hi ha més d’una i `PaymentRepository` valida cobertura per `fact_rels`.

### ACTUAL
`INSTALLMENT_PAYMENT` persisteix la inscripció explícita. Per un primer cobrament del 100%, si totes les línies fiscals són `INSCRIPCIO`, úniques i sumen exactament el moviment, es genera i persisteix un pla determinista. A més, la frontera SIF comprova abans de crear el cobrament que tota factura amb cobertura `INSCRIPCIO` porti fracció o pla explícit. Parcials o repartiments ambigus es deriven a UC-23/UC-105 sense mutació.

## P-PAG-07 · Auditoria operacional

### ACTUAL
`PaymentActionGateway` està connectat al registre genèric i conserva `REQUESTED` + `SUCCEEDED/REUSED/FAILED`, amb actor, rol, request i correlació.

### POLÍTICA ACTUAL
Amb HMAC vàlida, JSON invàlid i rol denegat queden a `payment_action_event` com `VALIDATION_REJECTED`/`ACCESS_DENIED` amb resultat `REJECTED`. Si HMAC falla no s’escriu event funcional: no hi ha actor autenticat fiable.

## P-PAG-08 · TPV / Redsys

### ACTUAL
`analitzarFitxerTPV.php` rep CSV, calcula SHA-256, parseja les files, deriva a `reconcileTpvFile()` i retorna explícitament `creates_payments=false` i `creates_invoices=false`.

### ACCEPTACIÓ RUNTIME PENDENT
Validar capçalera, variants i devolucions amb una mostra representativa i sanititzada en test/preproducció. No és necessari ni desitjable usar dades productives reals per tancar UC-002; l’invariant a demostrar és que el CSV només concilia i no crea `payment_transaction` ni factures.

## P-PAG-09 · Confirmació legacy

### ACTUAL
`mostrarModalConfPag.php` retorna HTTP 410 `LEGACY_PAYMENT_CONFIRMATION_RETIRED`. No és una superfície executable de cobrament.

## P-PAG-10 · Errors i recuperació

### ACTUAL
El registre SIF és transaccional i els reintents equivalents reutilitzen el moviment. Una referència externa repetida amb economia incompatible produeix conflicte; una fallada de validació no persisteix el cobrament.

### ACTUAL
La resposta conserva els camps existents i afegeix `outcome = CREATED | REUSED | CONFLICT | PENDING_RETRY | ERROR`.

## P-PAG-11 · Handoffs fora de l’abast UC-002

- factura inexistent: UC-001/cas d’origen;
- excés: UC-104;
- repartiment/reassignació no determinista: UC-105;
- família fiscal rectificada: UC-005;
- TPV/Redsys: UC-25 abans de registrar diners, amb bloqueig també a l’API genèrica;
- reclamació: UC-24;
- compensació/saldo: UC-06;
- devolució: flux específic de devolució; UC-002 és `CHARGE`-only.

A UC-002 aquests casos estan tancats quan la detecció és fail-closed i no hi ha mutació econòmica, que és el comportament actual.

## P-PAG-12 · Acceptació runtime

- `preflight-uc002-payment.php` valida entorn, HMAC, rols, esquema, claims, auditoria i ledger.
- `verify-uc002-payment-evidence.php` reconstrueix read-only pagament, assignacions, referència externa, `payment_action_event`, `internal_api_request` i `enrollment_fund_movement`.
- `uc-002-runbook-preproduccio.md` defineix nominal, reintent, conflicte, fracció, multiinscripció, handoffs i GO/NO-GO.
- Continua pendent executar aquestes proves en `sif_test*`/preproducció.
