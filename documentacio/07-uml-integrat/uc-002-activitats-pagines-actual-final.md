# UC-002 · Activitats ACTUAL / FINAL per pàgina i apartat

**Revalidació:** 2026-10-07  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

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
D --> E[PaymentAuditContextFactory]
E --> F[PaymentActionGateway REQUESTED]
F --> G[PaymentService::registerPaymentInTransaction]
G --> H[Idempotència + external receipt]
H --> I[PaymentRepository]
I --> J[payment_transaction + allocations + estat]
J --> K[PaymentActionGateway terminal]
K --> L[JSON]
```

**Actual:** JSON invàlid o rol denegat després d’HMAC deixa `REJECTED`; una petició no autenticada no escriu ledger funcional. Continua pendent només l’evidència runtime.

## P-PAG-05 · Persistència i invariants

### ACTUAL
- imports i assignacions positius, dos decimals, suma exacta;
- `FOR UPDATE` sobre la factura abans de validar saldo pendent;
- CHARGE/COMPENSATION no poden superar el pendent;
- original rectificada o factura R* queda bloquejada per cobrament aïllat;
- `payment_external_receipt_claim` evita duplicar el mateix `DS_ORDER`/referència externa;
- recàlcul de `ESTAT_COBRAMENT` després de cada assignació.

## P-PAG-06 · Fraccionament / inscripció

### ACTUAL
La UI resol `enrollment_ids`; el fraccionament exigeix una inscripció quan n’hi ha més d’una i `PaymentRepository` valida cobertura per `fact_rels`.

### ACTUAL
`INSTALLMENT_PAYMENT` persisteix la inscripció explícita. Per un primer cobrament del 100%, si totes les línies fiscals són `INSCRIPCIO`, úniques i sumen exactament el moviment, es genera i persisteix un pla determinista. Parcials o repartiments ambigus es deriven a UC-23/UC-105 sense mutació.

## P-PAG-07 · Auditoria operacional

### ACTUAL
`PaymentActionGateway` està connectat al registre genèric i conserva `REQUESTED` + `SUCCEEDED/REUSED/FAILED`, amb actor, rol, request i correlació.

### FINAL PENDENT
Decidir si `ACCESS_DENIED`/`VALIDATION_REJECTED` han de quedar també a `payment_action_event` quan la petició falla abans del gateway.

## P-PAG-08 · TPV / Redsys

### ACTUAL
`analitzarFitxerTPV.php` rep CSV, calcula SHA-256, parseja les files, deriva a `reconcileTpvFile()` i retorna explícitament `creates_payments=false` i `creates_invoices=false`.

### FINAL PENDENT
Validar capçalera, variants i devolucions amb CSV productiu real.

## P-PAG-09 · Confirmació legacy

### ACTUAL
`mostrarModalConfPag.php` retorna HTTP 410 `LEGACY_PAYMENT_CONFIRMATION_RETIRED`. No és una superfície executable de cobrament.

## P-PAG-10 · Errors i recuperació

### ACTUAL
El registre SIF és transaccional i els reintents equivalents reutilitzen el moviment. Una referència externa repetida amb economia incompatible produeix conflicte; una fallada de validació no persisteix el cobrament.

### ACTUAL
La resposta conserva els camps existents i afegeix `outcome = CREATED | REUSED | CONFLICT | PENDING_RETRY | ERROR`.

## P-PAG-11 · Elements fora del tancament UC-002 estricte

- UC-104: detecció i bloqueig implementats; orquestrador del sobrant és un cas relacionat.
- UC-105: detecció fail-closed implementada; reassignació append-only és un cas relacionat.
- família fiscal rectificada: bloqueig implementat; situació consolidada encara pendent.
- emissió + cobrament: infraestructura existent; falten productors de draft server-side per tots els orígens.
- E2E/preproducció i CI/MySQL verd: pendents d’evidència.
