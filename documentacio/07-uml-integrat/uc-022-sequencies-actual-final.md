# UC-022 — Diagrames de seqüència ACTUAL i FINAL

> **Frontera de routing 05/10/2026:** el canal especialitzat UC-022 s’aplica només a `CURS/INVOICE_PAYMENT` i `EMPRESA_RESPONSABLE/COMPANY_PAYMENT`. `PACK`, `GRUP`, `REGAL`, `USOC` i `RECLAMACIO` continuen pels casos d’ús específics de `main` i una crida directa a l’endpoint UC-022 es rebutja amb conflicte.

**Data base:** 03/10/2026  
**Reconciliació:** 05/10/2026 — les seqüències ACTUAL inicials són snapshot històric; `main` ja conté el workspace SIF de pagaments i la branca #170 hi porta només la ruta especialitzada UC-022.

## 1. ACTUAL 03/10 — pantalla «Pagaments» i endpoint llegat (històric)

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant Page as alumnes-pagaments.php
participant JS as alumnes-pagaments.js
participant Search as buscarInfomacioPagament.php
participant EP as efectuarPagament.php
participant L as Intranet::efectuarPagament
O->>Page: Obre Pagaments
Page->>Page: comprovarSessio.php
Page-->>O: UI
O->>JS: Cerca per DNI/codi regal/factura
JS->>Search: GET criteri únic
Search-->>JS: HTML files
O->>JS: Introdueix import/data/banc
JS->>JS: valida client-side
opt efact=1
 JS->>JS: previsualització/confirmació
end
JS->>EP: GET id,numFact,tipus,pagament,dataPag,banc,obs,efact
EP->>EP: session_start + unserialize
EP->>L: efectuarPagament(...)
L-->>EP: text resultat
EP-->>JS: HTML/text
JS-->>O: èxit si resposta no conté "error"
```

## 2. ACTUAL — nucli SIF manual disponible

```mermaid
sequenceDiagram
autonumber
participant C as Canal no acreditat
participant M as ManualPaymentService
participant IR as ManualPaymentInvoiceRepository
participant B as ManualPaymentPayloadBuilder
participant PS as PaymentService
participant PR as PaymentRepository
participant DB as BD SIF
C->>M: registerByNumVisible/Uuid(input)
M->>IR: find invoice
IR->>DB: SELECT factura
alt No existeix
 IR-->>M: null
 M--xC: 422
else Existeix
 M->>B: forExistingInvoice(uuid,input)
 B-->>M: CHARGE + allocation + idempotency key
 M->>PS: registerPayment(payload)
 PS->>PR: findByIdempotencyKey(... FOR UPDATE)
 alt Clau existent
  PR-->>PS: existing + PAYLOAD_HASH
  PS->>PS: assertSamePayload
  alt equivalent
   PS-->>M: reused UUID_PAYMENT
  else contradictori
   PS--xM: CONFLICT
  end
 else nova
  PS->>PR: createPayment()
  PR->>DB: INSERT payment_transaction
  PR->>DB: INSERT payment_allocation
  PR->>DB: UPDATE factura.ESTAT_COBRAMENT
  PS-->>M: UUID_PAYMENT
 end
 M-->>C: resultat + factura
end
```

## 3. FINAL — transferència d'una sola factura

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as Pagaments
participant Auth as InternalApiAuthenticator [IMPLEMENTAT]
participant Bank as ID bancari de l'extracte [MANUAL IMPLEMENTAT]
participant M as ManualPaymentService
participant PS as PaymentService
participant Audit as PaymentActionAudit [IMPLEMENTAT]
participant Sync as ManualTransferLegacyProjectionService [IMPLEMENTAT]
O->>UI: Selecciona entrada bancària i factura
UI->>Auth: POST signat HMAC + request UUID + actor/roles
Auth-->>UI: actor autenticat + anti-replay
O->>UI: Copia external_bank_event_id de l'extracte/detall/export
UI->>Bank: Conserva banc + ID com identitat externa
Bank-->>UI: identitat bancària namespaced
UI->>M: registerByUuid(uuidFactura,input normalitzat)
M->>PS: registerPayment()
alt reintent equivalent
 PS-->>M: REUSED
else mateixa clau/payload diferent
 PS--xM: CONFLICT
else nou
 PS-->>M: CREATED
end
M-->>UI: UUID_PAYMENT + UUID_FACTURA
M->>Audit: REQUESTED + terminal + operational/sif audit
M->>Sync: projectar post-commit des del SIF
Sync-->>UI: SYNCED o PENDING_RETRY
UI-->>O: JSON tipificat
```

## 4. FINAL — una transferència, diverses factures

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as Pagaments
participant Bank as BankReceiptResolver [PENDENT]
participant Multi as UC-105 MultiInvoiceTransferService [PENDENT]
participant PS as PaymentService
participant DB as Ledger SIF
O->>UI: Selecciona transferència i trams A/B
UI->>Bank: validar entrada única i import total
Bank-->>UI: receipt immutable
UI->>UI: validar suma allocations <= import disponible
UI->>Multi: registerOrAllocate(receipt,[A,B])
Multi->>PS: registerPayment(CHARGE, N allocations)
PS->>DB: 1 payment_transaction + N allocations
PS-->>Multi: UUID_PAYMENT
Multi-->>UI: CREATED/REUSED/CONFLICT
UI-->>O: Resultat sense duplicar l'ingrés
```


**Nota d'implementació:** el SIF exigeix `external_bank_event_id` i el persisteix com `PROVIDER_REF`. La UI d'intranet ja el captura manualment; la política exigeix copiar l'ID únic del banc de l'extracte/detall/export. L'automatització de la importació bancària queda fora del tall.


## FINAL implementat en branca — factura ja generada

```mermaid
sequenceDiagram
    actor U as Usuari intranet
    participant JS as alumnes-pagaments.js
    participant I as registrarTransferenciaSif.php
    participant G as SifPaymentSessionGuard
    participant C as SifInternalApiClient
    participant A as InternalApiAuthenticator
    participant M as ManualTransferCommandService
    participant PA as PaymentActionGateway
    participant P as PaymentService
    participant LP as ManualTransferLegacyProjectionService
    participant L as GeneratedInvoiceLegacyPaymentSyncService
    participant N as ManualTransferNotificationService

    U->>JS: confirma TRANSFERENCIA estàndard + ID moviment bancari
    JS->>I: POST JSON + CSRF
    I->>G: sessió + rols vigents + CSRF
    G-->>I: actor/roles
    I->>C: comanda UC-022
    C->>A: POST HMAC + request UUID
    A-->>M: actor signat / anti-replay
    M->>PA: CREATE / REQUESTED
    PA->>P: registre dins transacció existent
    P-->>PA: CREATED o REUSED
    PA-->>M: event terminal atòmic
    M-->>I: payment CREATED/REUSED
    I->>LP: projectar des del SIF
    LP->>L: recalcular total confirmat i actualitzar només inscripcions
    alt projecció OK
        L-->>LP: PARTIALLY_PAID/PAID
        LP->>N: enqueue notification_outbox
        N-->>I: bundle preparat
        I-->>JS: CREATED/REUSED + SYNCED
    else projecció/notificació falla
        LP--xI: error recuperable
        I-->>JS: 202 PENDING_RETRY
        Note over JS,I: mateix external_bank_event_id reintenta sense duplicar payment
    end
```

**Frontera vigent:** el JS del workspace de `main` deriva a UC-022 només `TRANSFERENCIA` sense fraccionament UC-23 ni reclamació UC-24. La resta continua per l'orquestrador SIF general. Una factura absent del SIF es bloqueja i es deriva a migració/reconciliació; no s'autoemet cap substitut.


### Triple auditoria del commit

En el tram `ManualTransferCommandService → PaymentActionGateway`, el cobrament no es confirma fins que dins la mateixa transacció s'han escrit `operational_event` i `sif_audit_event`; després el gateway afegeix el terminal de `payment_action_event` i fa commit. Un 403/422 previ segueix un camí separat `ACCESS_DENIED|VALIDATION_REJECTED → REJECTED` sense `payment_transaction`.


**Invariant de seqüència:** `registrarTransferenciaSif.php` no executa cap escriptura al legacy. Tota projecció és responsabilitat de l'endpoint SIF després del commit econòmic.
