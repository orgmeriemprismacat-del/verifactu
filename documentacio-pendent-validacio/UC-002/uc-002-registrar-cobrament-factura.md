# UC-002 · Registrar un pagament sobre factura existent — dossier integrat

**Revalidació:** 2026-10-08  
**Tall base auditat:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca de tancament:** `audit/uc-002-closeout-2026-10-07`  
**PR de validació:** #215 (draft)

## 1. Objectiu i límit del cas

UC-002 registra un **fet econòmic confirmat** sobre una **factura SIF ja existent** sense tornar-la a emetre.

### Precondició canònica

- existeix `UUID_FACTURA` SIF;
- la factura és cobrable en aïllat;
- existeix evidència/referència estable del cobrament;
- actor, rols i request estan autenticats;
- import, mètode i destinació són coherents;
- la comanda és idempotent.

### Handoffs explícits

Aquests casos **no són desenvolupament pendent d’UC-002**:

| Situació | Destí |
|---|---|
| No existeix factura SIF | UC-001 / UC d’origen |
| Família fiscal rectificada | UC-005 |
| Excés sobre pendent | UC-104 |
| Reassignació/repartiment no determinista | UC-105 |
| Pagament parcial d’inscripció | UC-023 |
| Cobrament de reclamació | UC-024; endpoint específic, mai writer genèric UC-002 |
| TPV/Redsys | UC-025 conciliació; bloquejat també a l’API genèrica |
| Compensació/saldo | UC-006; bloquejat també a l’API genèrica |
| Devolució | flux específic de devolució; `payments/register.php` UC-002 és `CHARGE`-only |

La pantalla pot consumir un `draft_id` preparat per un flux d’emissió, però **produir aquest draft no forma part de la precondició ni del tancament d’UC-002**.

## 2. Estat consolidat

| Àrea | Documentat | Implementat branca | Verificació estàtica | Runtime |
|---|---:|---:|---:|---:|
| Adaptador intranet → SIF | ✅ | ✅ | ✅ | ⏳ |
| POST JSON / same-origin / permís | ✅ | ✅ | ✅ | ⏳ |
| HMAC + replay guard | ✅ | ✅ | ✅ | ⏳ |
| Allowlist de rols | ✅ | ✅ | ✅ | ⏳ |
| Idempotència payload v1/v2 | ✅ | ✅ | ✅ | ⏳ |
| Dedupe per DS_ORDER/referència | ✅ | ✅ | ✅ | ⏳ |
| PaymentActionGateway | ✅ | ✅ | ✅ | ⏳ |
| Auditoria de rebuigs autenticats | ✅ | ✅ | ✅ | ⏳ |
| Invariants monetaris | ✅ | ✅ | ✅ | ⏳ |
| Bloqueig d’excés | ✅ | ✅ | ✅ | ⏳ |
| Ledger per ID_INSC determinista | ✅ | ✅ | ✅ | ⏳ |
| Resultat tipificat `outcome` | ✅ | ✅ | ✅ | ⏳ |
| CI/MySQL | ✅ | — | — | ❌ runner sense steps |
| E2E preproducció | ✅ | — | — | ❌ pendent |

**Conclusió de codi:** no queda cap buit funcional intern obligatori d’UC-002 identificat en aquesta auditoria.  
**Conclusió d’entrega:** pendent de verificació runtime i configuració real.

## 3. Frontera intranet ACTUAL

~~~mermaid
sequenceDiagram
autonumber
actor O as Operador
participant JS as alumnes-pagaments.js
participant I as efectuarPagament.php
participant C as SifInternalApiClient
participant S as SIF API

O->>JS: Confirma cobrament
JS->>I: POST JSON + command_id + import + data + referència
I->>I: sessió + same-origin + permís edició
I->>C: viewInvoice(UUID)
C->>S: consulta signada
S-->>I: estat canònic
I->>I: SifPaymentWorkspace::decide()
alt UC-002 executable
  I->>C: registerPayment(payload)
  C->>S: POST HMAC
  S-->>I: CREATED/REUSED o error tipificat
  I->>C: viewInvoice(UUID)
  C-->>I: estat nou
  I-->>JS: JSON + workspace
else handoff
  I-->>JS: mutation_performed=false + route
end
~~~

### Propietats acreditades

- el navegador no aporta rols autoritatius;
- no hi ha mutació econòmica per GET;
- `Intranet::efectuarPagament()` no és writer d’UC-002;
- el `command_id` UUIDv4 produeix una clau durable:
  `INTRANET|PAGAMENT|COMMAND:<uuid>`;
- `TRANSFERENCIA` i `MANUAL` exigeixen referència externa estable;
- la factura es rellegeix abans i després de la mutació.

## 4. Frontera SIF ACTUAL

~~~mermaid
sequenceDiagram
autonumber
participant C as Client intern
participant API as payments/register.php
participant H as InternalApiAuthenticator
participant RQ as InternalApiRequestRepository
participant A as PaymentActionGateway
participant P as PaymentService
participant PR as PaymentRepository
participant F as Enrollment fund allocator
participant DB as MySQL SIF

C->>API: POST signat
API->>H: HMAC + timestamp + actor + rols + request_id
H->>RQ: claim request_id
RQ-->>H: no replay
API->>API: allowlist SIF_PAYMENT_WRITE_ROLES
API->>A: REQUESTED
A->>P: registerPaymentInTransaction(payload)
P->>PR: clau idempotent / external receipt
alt reintent equivalent
  PR-->>P: payment existent
  P-->>A: reused
else nou
  P->>PR: crear CHARGE + allocations
  PR->>DB: payment_transaction + payment_allocation
end
opt enrollment plan determinista
  A->>F: allocate same UUID_PAYMENT
  F->>DB: enrollment_fund_movement
end
A->>DB: terminal SUCCEEDED/REUSED
A-->>API: resultat
API-->>C: JSON + outcome
~~~

## 5. Seguretat i autorització

### Intranet

- sessió obligatòria;
- `LegacyInvoiceReadAuthorization`;
- same-origin / referer / XHR;
- permís d’edició de `/alumnes/pagaments/`;
- actor i rols deriven de sessió.

### SIF

- `InternalApiAuthenticator`;
- HMAC SHA-256 sobre mètode/path/timestamp/request/actor/rols/body;
- desviació temporal limitada;
- `request_id` UUIDv4;
- replay guard amb `internal_api_request`;
- `SIF_PAYMENT_WRITE_ROLES` fail-closed;
- en actors multirole, `payment_action_event.ACTOR_ROLE` conserva el rol efectiu que ha intersectat l’allowlist, no simplement el primer rol presentat;
- l’endpoint UC-002 és `CHARGE`-only i rebutja rutes TPV/Redsys, reclamació, devolució i compensació abans d’entrar al writer econòmic;
- per cobrament intranet manual/transferència s’exigeix referència externa estable; la transferència exigeix també banc.

### Rebuigs

Després d’autenticació HMAC:

- JSON invàlid → `VALIDATION_REJECTED / REJECTED`;
- rol denegat → `ACCESS_DENIED / REJECTED`.

Una petició no autenticada **no escriu events funcionals de pagament**.

## 6. Idempotència i identitat del fet econòmic

### Primera capa — comanda

`PaymentService` usa `IDEMPOTENCY_KEY` i `PAYLOAD_HASH_VERSION`.

- mateixa clau + mateix payload → `REUSED`;
- mateixa clau + payload diferent → `409 CONFLICT`;
- v1 conserva serialització històrica;
- v2 usa payload canònic.

### Segona capa — fet extern

`PaymentRepository` reclama:

- `DS_ORDER`, o
- `reference` bancària/manual.

Mitjançant `payment_external_receipt_claim`:

- mateixa referència + mateixa economia i mateixa semàntica d’assignació → reutilització/reconciliació;
- si existeixen `DS_ORDER` i referència, tots dos es reclamen atòmicament pel mateix `UUID_PAYMENT`;
- dos identificadors externs que apunten a pagaments diferents → conflicte;
- mateixa referència + import/moviment/factura/`allocation_type` incompatible → conflicte.

Per tant, dues claus d’interfície diferents no creen silenciosament dos CHARGE pel mateix fet extern acreditat.

## 7. Invariants monetaris

`PaymentPayloadValidator` exigeix:

1. import del moviment > 0;
2. cada assignació > 0;
3. màxim dos decimals;
4. almenys una assignació;
5. `SUM(payment_allocation)=payment.amount`;
6. `enrollment_allocations`, si existeix, ha de ser un array i només pot acompanyar un `CHARGE`;
7. `INSTALLMENT_PAYMENT` exigeix exactament una assignació de factura, `inscription_id > 0` enter estricte i no pot coexistir amb `enrollment_allocations`;
8. `CLAIM_PAYMENT` no és admissible a l’endpoint genèric UC-002: retorna conflicte auditable i deriva a UC-024;
9. `movement_date` ha de ser una data real no futura (`Y-m-d` o `Y-m-d H:i:s`) i `source_channel` ha de pertànyer al catàleg controlat;
10. imports i assignacions han de cabre en `DECIMAL(12,2)`; no es permet overflow ni arrodoniment silenciós;
11. una factura amb cobertura `INSCRIPCIO` exigeix fracció explícita o pla `enrollment_allocations` abans de crear el cobrament.

`PaymentRepository` afegeix:

- lock `FOR UPDATE` de factura;
- recàlcul del pendent dins transacció;
- al `PaymentRepository` compartit, CHARGE/COMPENSATION no poden superar el pendent; la frontera `/api/payments/register.php` d’UC-002 només admet CHARGE;
- `INSTALLMENT_PAYMENT` requereix `inscription_id` coberta per `fact_rels`;
- una original rectificada o factura rectificativa aïllada queda fail-closed.

## 8. Atribució per inscripció

### 8.1 Fracció explícita

`InstallmentEnrollmentFundAllocationService`:

- treballa dins la mateixa transacció del pagament;
- exigeix `inscription_id`;
- resol exactament una línia fiscal `INSCRIPCIO`;
- vincula el mateix `UUID_PAYMENT`;
- impedeix reatribuir el mateix cobrament a una altra inscripció;
- impedeix superar el total de la línia;
- reintents equivalents reutilitzen el moviment de fons.

### 8.2 Cobrament inicial complet determinista

`SifPaymentWorkspace` genera `enrollment_allocations` només si:

- encara no hi ha import cobrat;
- el cobrament cobreix exactament total i pendent;
- totes les línies són `SOURCE_TYPE=INSCRIPCIO`;
- cada `SOURCE_ID` és únic;
- els IDs coincideixen amb les relacions resoltes;
- la suma de les línies coincideix exactament amb el cobrament.

`PaymentEnrollmentFundAllocationService` torna a validar al servidor:

- suma del pla = moviment;
- suma del pla per factura = `payment_allocation`;
- cada inscripció té una sola línia fiscal;
- una mateixa `ID_INSC` no pot aparèixer dues vegades al mateix pla, ni repartida entre factures diferents;
- cap línia queda sobreassignada;
- el límit de línia és net de `REFUND_EXIT` de la mateixa factura+inscripció: una devolució reobre només l’import retornat;
- un finançament net negatiu de línia és conflicte i no es compensa automàticament;
- un `UUID_PAYMENT` existent només es reutilitza amb el mateix pla.

### 8.3 Cas ambigu

No es reparteix per percentatges, ordre, `IDPAG` ni heurístiques.

- una inscripció + pagament parcial → UC-023;
- diverses inscripcions + parcial/posterior/mixt → UC-105;
- cap CHARGE normal es confirma sense l’atribució requerida.

## 9. Auditoria

El camí autoritzat conserva:

- `REQUESTED`;
- `SUCCEEDED`;
- `REUSED`;
- `FAILED`.

Context:

- request_id;
- correlation_id;
- actor;
- rol efectiu d’autorització;
- canal;
- entorn;
- idempotency key;
- UUID_PAYMENT quan existeix.

Els rebuigs autenticats de frontera deixen `REJECTED`.

## 10. Contracte de resposta

La branca manté compatibilitat amb:

- `ok`;
- `idempotency_reused`;
- `uuid_payment`;
- HTTP status;
- `resolution` / `route` a la intranet.

I afegeix:

| outcome | Significat |
|---|---|
| `CREATED` | moviment nou |
| `REUSED` | reintent/reconciliació equivalent |
| `CONFLICT` | HTTP 409 |
| `PENDING_RETRY` | dependència no disponible / 503 |
| `ERROR` | resta d’errors |

## 11. TPV

`analitzarFitxerTPV.php`:

- rep CSV per POST;
- calcula SHA-256;
- limita mida i files;
- normalitza autoritzacions/devolucions;
- envia a reconciliació SIF;
- retorna expressament:
  - `creates_payments=false`;
  - `creates_invoices=false`;
  - `legacy_txt_written=false`.

El CSV no és una font que creï diners.

## 12. Persistència

### Econòmica

- `payment_transaction`;
- `payment_allocation`;
- `payment_external_receipt_claim`;
- `factura.ESTAT_COBRAMENT`.

### Atribució

- `enrollment_fund_movement`.

### Auditoria

- `payment_action_event`;
- `internal_api_request`.

UC-002 **no crea** un nou `factura_registres` per un pagament posterior.

## 13. Proves

Cobertura localizada:

- `RegisterPaymentTest`;
- `PayloadIdempotencyFlowTest`;
- `PaymentPayloadValidatorTest`;
- `PaymentStatusCalculatorTest`;
- `Uc002LegacyPaymentBoundaryTest`;
- `Uc002PaymentApiBoundaryTest`;
- `ManualPaymentServiceTest`;
- `ManualInstallmentPaymentServiceTest`;
- `InternalInstallmentPaymentGatewayTest`;
- `PaymentEnrollmentFundAllocationServiceTest`;
- `PaymentOutcomeMapperTest`;
- `SifPaymentWorkspaceTest`.

### Escenaris incorporats a la branca

- pagament complet d’una inscripció → pla determinista;
- pagament complet de diverses inscripcions → imports de les línies fiscals;
- parcial d’una inscripció sense marcar fracció → UC-023;
- parcial/multi no determinista → UC-105;
- factura amb línia no atribuïble → no mutació;
- reintent de fracció → mateix ledger;
- referència cross-channel existent → mateix UUID_PAYMENT;
- mateix cobrament no es pot reatribuir a una altra inscripció;
- pla amb suma diferent del pagament → rollback;
- pla que excedeix línia → rollback;
- outcome tipificat;
- frontera HMAC/rols/replay/auditoria.

## 14. Estat de CI observat

Al `main` i al PR #215 els workflows creen job però acaben `failure` amb `steps=null`.

Exemples del PR sobre la branca:

- `SIF PHP MySQL tests` run `37705819619`, job `113079805082`;
- `SIF checks` run `37705819598`, job `113079804735`;
- `UC-004 SIF secure flow checks` run `37705819601`, job `113079805322`.

Aquesta situació passa **abans d’una execució observable de tests**. No es classifica com a regressió UC-002 ni com a suite verda.

## 15. Matriu final DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT

| Element | Documentat | Implementat | Verificat estàtic | Verificat runtime |
|---|---:|---:|---:|---:|
| Registre cobrament | ✅ | ✅ | ✅ | ⏳ |
| Idempotència | ✅ | ✅ | ✅ | ⏳ |
| Dedupe fet extern | ✅ | ✅ | ✅ | ⏳ |
| Autorització API | ✅ | ✅ | ✅ | ⏳ |
| Auditoria | ✅ | ✅ | ✅ | ⏳ |
| Ledger determinista ID_INSC | ✅ | ✅ | ✅ | ⏳ |
| Fail-closed casos ambigus | ✅ | ✅ | ✅ | ⏳ |
| Contracte outcome | ✅ | ✅ | ✅ | ⏳ |
| Handoffs UC relacionats | ✅ | ✅ | ✅ | ⏳ |
| MySQL/CI | ✅ | — | — | ❌ |
| E2E preproducció | ✅ | — | — | ❌ |

## 16. Criteri de tancament

### Implementació

**COMPLETA EN BRANCA segons l’abast UC-002.**

### Verificació

Encara cal:

1. executar la suite MySQL en un runner que arribi a executar steps;
2. conservar resultat verd de proves UC-002 i regressió;
3. executar E2E/preproducció:
   - CREATED;
   - REUSED;
   - CONFLICT;
   - parcial/UC-23;
   - multiinscripció determinista;
   - handoff UC-104/105;
   - factura abans del cobrament;
4. verificar configuració real:
   - HMAC key/secret;
   - signed path;
   - payment write roles;
   - URLs HTTPS;
   - connexions DB/migracions.

**Estat final actual:** `IMPLEMENTED / STATICALLY_AUDITED / RUNTIME_ACCEPTANCE_PENDING`.

## 17. Documents relacionats

- [Fitxa funcional UC-002](../06-fitxes-funcionals/uc-002.md)
- [Classes ACTUAL/FINAL](uc-002-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-002-sequencies-actual-final.md)
- [Activitats per pàgina](uc-002-activitats-pagines-actual-final.md)
- [Inventari PHP/JS](uc-002-inventari-codi-php-js-actual-final-2026-10-03.md)
- [Auditoria 2026-10-07](uc-002-auditoria-tracabilitat-2026-10-07.md)
- [Auditoria/refactor 2026-10-04](uc-002-pagaments-sif-auditoria-refactor-2026-10-04.md) — evidència històrica del refactor.
