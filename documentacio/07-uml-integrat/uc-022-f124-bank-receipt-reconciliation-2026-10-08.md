# UC-022 / UC-105 / UC-001 · F-124 · identitat global d'ingrés bancari i repartiment multifactura — 2026-10-08

**Branca:** `fix/uc-022-105-bank-receipt-reconciliation-2026-10-08`  
**Base:** `main`

## 1. Problema

El SIF ja protegia la idempotència de cada `payment_transaction`, però existien
diverses famílies de claus per un mateix fet econòmic:

- `TRANSFERENCIA|REF:<ref>`;
- `CLAIM|REF:<ref>`;
- `CLAIM|RECEIPT:...`;
- `DS_ORDER`;
- `PROVIDER_REF`.

Una clau idempotent de canal no és suficient per demostrar que l'ingrés real no
s'hagi registrat des d'un altre cas d'ús.

A més, UC-22 només podia crear una assignació a una factura. Una única
transferència real destinada a dues factures obligava conceptualment a crear dos
moviments ficticis, o quedava sense contracte executable.

## 2. Frontera econòmica global

La taula existent `payment_external_receipt_claim` és la frontera global del fet
extern.

Aquest tall normalitza les identitats:

- `BANK_REFERENCE|<valor>`;
- `PROVIDER_REF|<valor>`;
- `DS_ORDER|<valor>`.

### Compatibilitat històrica

Els registres creats sota la clau antiga:

`BANK_REF|<valor>`

continuen sent reconeguts com el mateix fet extern. No es requereix una migració
destructiva immediata.

## 3. `PaymentRepository`

`findByExternalReceipt()`:

1. busca totes les aliases compatibles de la claim;
2. rebutja que una mateixa identitat apunti a més d'un `UUID_PAYMENT`;
3. si no hi ha claim, cerca el camp econòmic original a
   `payment_transaction`;
4. suporta:
   - `REFERENCIA_BANCARIA`;
   - `PROVIDER_REF`;
   - `DS_ORDER`;
5. si troba una fila històrica inequívoca, en crea la claim global.

Per tant `PROVIDER_REF` ja no queda fora del fencing transversal.

## 4. Una transferència, N factures — UC-105

S'afegeix `BankReceiptPaymentService`.

Entrada autoritativa:

- `external_receipt_type = BANK_REFERENCE | PROVIDER_REF`;
- `external_receipt_id`;
- import total real;
- data de moviment;
- banc opcional;
- actor;
- N assignacions.

Cada assignació identifica exactament una factura per:

- `uuid_factura`; o
- `num_visible`.

El servidor resol les factures. No accepta UUID + número alhora ni factures
duplicades dins el mateix repartiment.

Es crea:

- **1** `payment_transaction`;
- **N** `payment_allocation`.

La suma de les assignacions ha de coincidir exactament amb l'import real, gràcies
a `PaymentPayloadValidator`.

El control de pendent de cada factura continua centralitzat a
`PaymentRepository::assertAllocationsWithinOutstanding()`. Un excés no es
força com a pagament: retorna conflicte i s'ha de tramitar per UC-104.

## 5. Dedupe transversal

Si el mateix ingrés torna per:

- UC-22;
- CLAIM;
- una altra clau idempotent;
- un altre adaptador que conservi el mateix receipt extern;

`PaymentService` recupera el `UUID_PAYMENT` existent abans de crear-ne un de
nou.

Només és reús vàlid si coincideixen:

- tipus de moviment;
- import total;
- conjunt de factures;
- import assignat a cadascuna.

Una distribució 70/50 no es pot reobrir silenciosament com 60/60.

## 6. Endpoint intern

Nou endpoint:

`POST /api/payments/bank-receipt.php`

Garanties:

- `InternalApiAuthenticator`;
- anti-replay;
- path signat propi;
- rols de `payments.reconcile_roles`;
- `created_by` sempre deriva de l'actor autenticat;
- `PaymentActionGateway`;
- `PaymentActionEventRepository`;
- claim externa + moviment + assignacions + event terminal dins la mateixa
  transacció.

Path configurat:

`SIF_INTERNAL_BANK_RECEIPT_SIGNED_PATH`

## 7. Preflight i go/no-go

`preflight-bank-receipt.php` exigeix:

- credencials API internes;
- path signat;
- rols de conciliació;
- servei i endpoint;
- `factura`;
- `payment_transaction`;
- `payment_allocation`;
- `payment_external_receipt_claim`;
- `payment_action_event`;
- `internal_api_request`;
- `PAYLOAD_HASH_VERSION`;
- `BANK_NAME`;
- `PROVIDER_REF`.

El go/no-go global exigeix el circuit `bank_receipt_reconciliation_circuit_present`.

## 8. Proves

### Multifactura

Una entrada de 120 €:

- 70 € -> factura A;
- 50 € -> factura B.

Esperat:

- 1 payment;
- 2 allocations;
- 1 external receipt claim;
- A i B passen a PARTIAL.

### Retry exacte

Mateix receipt + mateixa distribució:

- mateix `UUID_PAYMENT`;
- cap segona assignació.

### Distribució divergent

Mateix receipt, 60/60 en lloc de 70/50:

- 409;
- cap mutació.

### CLAIM ↔ transferència

Una transferència registrada primer per UC-105 i després presentada com CLAIM
amb la mateixa `BANK_REFERENCE`:

- recupera el mateix payment;
- `reconciled_existing=true`;
- no crea un segon CHARGE.

### PROVIDER_REF

Dues claus idempotents diferents amb el mateix provider receipt:

- un sol payment global.

### Compatibilitat `BANK_REF`

Una claim històrica `BANK_REF|X` és trobada per la forma canònica
`BANK_REFERENCE|X`.

### Suma incorrecta

Import extern 120 € amb assignacions que sumen 110 €:

- 422;
- cap payment;
- cap claim.

## 9. Límit explícit: verificació bancària

Aquest canvi **no inventa una connexió bancària**.

La prova que l'ingrés existeix realment, el titular, el compte i la data segueix
sent una precondició humana/externa fins que existeixi una font bancària
autoritzada integrada.

El SIF garanteix què passa **després que un operador autoritzat declara un fet
bancari inequívoc**.

## 10. UI legacy pendent

La pantalla antiga `/alumnes/pagaments/` encara té fluxos legacy GET i
`efectuarPagament.php`.

Per tant:

- el core UC-22/105 queda implementat;
- el cutover de la UI “Passar pagaments” encara s'ha de fer a POST intern signat;
- no s'ha de declarar la pantalla legacy com a adaptador SIF complet fins aquest
  cutover.

## 10b. Auditoria incremental (08/10/2026) — validació de la longitud del receipt

El límit físic de `payment_external_receipt_claim.RECEIPT_VALUE` és **VARCHAR(120)** a la migració `2026_10_04_000033_add_payment_external_receipt_claim.sql`. Abans, `BankReceiptPaymentService::register()` acceptava identificadors externs sense límit explícit i podia acabar en una excepció SQL en crear la claim, després d'haver resolt factures.

Ara es rebutja el rebut amb `external_receipt_id` de més de **120 caràcters UTF-8** mitjançant error de validació 422 abans de qualsevol escriptura.

Proves noves a `BankReceiptPaymentServiceTest`:
- `testRejectsExternalReceiptIdsBeyondGlobalClaimSchemaLimit`: BANK_REFERENCE i PROVIDER_REF de 121 caràcters, error 422, zero payments i zero claims.
- `testAcceptsExternalReceiptAtGlobalClaimSchemaBoundary`: 120 caràcters, creació normal d'un únic moviment i claim.

Aquesta revisió és **estàtica**: GitHub Actions està temporalment inoperatiu. Cal executar localment PHP/MySQL 8, verificar concurrència sobre el mateix receipt en dues connexions, reintents cross-channel, auditories atòmiques, endpoint HMAC i permisos. El registre bancari real continua sent una verificació externa/humana. L'UI legacy GET encara no s'ha migrat.

## 11. Estat

**CORE IMPLEMENTAT EN BRANCA / API + AUDITORIA + PREFLIGHT IMPLEMENTATS /
UI LEGACY PENDENT / CI REAL PENDENT / E2E PREPRODUCCIÓ PENDENT.**
