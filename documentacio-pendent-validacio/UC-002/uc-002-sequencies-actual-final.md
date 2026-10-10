# UC-002 · Seqüències ACTUAL / FINAL — Registrar pagament

**Revalidació:** 2026-10-08 · **Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92` · **Tancament:** PR #215 (`audit/uc-002-closeout-2026-10-07`)

## 1. ACTUAL — `/alumnes/pagaments/` → SIF

```mermaid
sequenceDiagram
autonumber
actor Op as Operador
participant JS as alumnes-pagaments.js
participant EP as efectuarPagament.php
participant Ctx as LegacyInvoiceReadContext
participant Authz as LegacyInvoiceMutationAuthorization
participant Client as SifInternalApiClient
participant Q as API factura/query
participant API as API payments/register
participant H as InternalApiAuthenticator
participant Audit as PaymentActionGateway
participant P as PaymentService
participant R as PaymentRepository
participant DB as MySQL SIF

Op->>JS: confirma cobrament
JS->>EP: POST JSON + uuid_factura + command_id + import + data + mètode + referència
EP->>Ctx: open(/alumnes/pagaments/)
Ctx-->>EP: sessió + usuari + intranet
EP->>Authz: same-origin + permís d'edició
EP->>Client: viewInvoice(UUID)
Client->>Q: POST signat HMAC
Q-->>Client: factura + relacions + moviments
EP->>EP: SifPaymentWorkspace::decide()
alt REGISTER_PAYMENT
  EP->>Client: registerPayment(payload idempotent)
  Client->>API: POST signat + request_id + actor + rols
  API->>H: authenticate + replay guard
  H-->>API: actor autoritzat
  API->>API: allowlist SIF_PAYMENT_WRITE_ROLES
  API->>API: CHARGE-only + handoffs especials + rebut extern
  API->>Audit: REQUESTED + operació
  Audit->>API: transacció oberta
  API->>API: assertAttributionContract()
  API->>P: registerPaymentInTransaction()
  P->>R: idempotència / referència externa / create
  R->>DB: payment_transaction + payment_allocation + estat
  API->>DB: enrollment_fund_movement si aplica
  P-->>Audit: UUID_PAYMENT + reused?
  Audit->>DB: payment_action_event terminal
  Audit-->>API: resultat
  API-->>Client: JSON
  Client-->>EP: resultat
  EP->>Client: viewInvoice(UUID) de nou
  EP-->>JS: JSON + resolution + workspace
  JS-->>Op: resultat canònic
else APPLY_CREDIT
  EP->>Client: applyCredit(...)
else ISSUE_AND_PAY
  EP->>Client: issueInvoiceWithPayment(...)
else ruta específica
  EP-->>JS: mutation_performed=false + UC-104/105/25...
end
```

## 2. ACTUAL — idempotència i fet extern

```mermaid
sequenceDiagram
autonumber
actor C as Caller autoritzat
participant P as PaymentService
participant R as PaymentRepository
participant I as PayloadIdempotencyValidator
participant DB as MySQL
C->>P: key K + payload A + reference/DS_ORDER
P->>R: findByIdempotencyKey(K, FOR UPDATE)
alt mateixa K
 R-->>P: payment existent
 P->>I: assertMatches(payload A, hash v1/v2)
 alt equivalent
  P-->>C: reused=true, mateix UUID_PAYMENT
 else diferent
  P--xC: CONFLICT
 end
else K nova
 P->>R: findByExternalReceipt(payload, FOR UPDATE)
 alt reference/DS_ORDER ja reclamat
  R-->>P: payment existent
  P->>P: assertSameEconomicReceipt()
  P-->>C: reused=true + reconciled_existing=true
 else fet extern nou
  P->>R: createPayment(payload)
  R->>DB: INSERT claim + transaction + allocations
  P-->>C: UUID_PAYMENT nou
 end
end
```

## 3. ACTUAL — excés, rectificació i reassignació

```mermaid
flowchart TD
A[Rellegir factura SIF] --> B{Rectificada o rectificativa?}
B -- sí --> X[Fail closed: família fiscal / ruta específica]
B -- no --> C{Operació REALLOCATE/SPLIT/UNALLOCATE?}
C -- sí --> Y[UC-105; no crear segon CHARGE]
C -- no --> D{TPV/Redsys?}
D -- sí --> Z[UC-25 conciliació; workspace i API genèrica no creen diners]
D -- no --> E{Reclamació o compensació?}
E -- reclamació --> V[UC-24 dedicat]
E -- compensació --> W[UC-06 dedicat]
E -- no --> F{Import > pendent?}
F -- sí --> U[UC-104; no persistir cobrament normal]
F -- no --> G[REGISTER_PAYMENT UC-002]
```

## 4. ACTUAL — fraccionament

Per `INSTALLMENT_PAYMENT`, `PaymentRepository` exigeix `inscription_id`, comprova que la inscripció estigui relacionada amb la factura via `fact_rels` i impedeix superar el pendent. La UI obliga a seleccionar inscripció quan n’hi ha més d’una.

**Actualització 2026-10-08:** `INSTALLMENT_PAYMENT` ja persisteix una `EXTERNAL_ALLOCATION` a `enrollment_fund_movement` dins la mateixa transacció, i un reintent reutilitza la mateixa atribució. La `inscription_id` es valida com enter positiu estricte abans dels casts de la UI/builders.

## 5. ACTUAL — atribució determinista per inscripció

```mermaid
sequenceDiagram
autonumber
actor Op as Operador
participant UI as Adaptador SIF
participant API as Payment API
participant P as PaymentService
participant Funds as PaymentEnrollmentFundAllocationService
participant DB as SIF
Op->>UI: registrar cobrament
UI->>API: comanda signada/idempotent
API->>API: exigir contracte d’atribució si la factura cobreix INSCRIPCIO
API->>P: registrar/reutilitzar
P->>DB: payment + allocation
alt fracció explícita
  P->>Funds: atribuir inscription_id seleccionada
  Funds->>DB: enrollment_fund_movement
else cobrament inicial complet i línies INSCRIPCIO inequívoces
  P->>Funds: persistir pla derivat de factura_linia
  Funds->>DB: N EXTERNAL_ALLOCATION
else repartiment ambigu
  API-->>UI: no mutar; UC-23/UC-105
end
P-->>API: resultat
API-->>UI: contracte final documentat
UI-->>Op: estat
```

Queden fora de l’abast funcional d’UC-002: emissió/draft quan no existeix factura (UC-001/origen), orquestradors UC-104/105 i consolidació de família fiscal (UC-005). L’API UC-002 ja retorna `outcome` tipificat i audita JSON/rol rebutjats després d’autenticació HMAC.

## 6. Verificació

- Proves específiques UC-002 cobreixen frontera intranet/API, idempotència, referència externa, ledger per inscripció i contracte `outcome`.
- Els workflows del PR #215 del 2026-10-08 fallen abans d’exposar el primer step, inclosos workflows sense MySQL; no hi ha evidència que una prova UC-002 s’hagi executat i fallat.
- `preflight-uc002-payment.php` i `verify-uc002-payment-evidence.php` deixen preparada una ruta de verificació controlada en `sif_test*`/preproducció.
- Per tant els diagrames ACTUAL són **verificats estàticament al repositori**, però encara no `runtime accepted`.
