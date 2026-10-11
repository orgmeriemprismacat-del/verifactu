# UC-002 — Runbook de validació en test/preproducció

**Objectiu:** obtenir evidència reproduïble que UC-002 registra un cobrament sobre una factura SIF existent sense duplicar diners, factura ni registre fiscal, amb autenticació, idempotència, auditoria i atribució per `ID_INSC` quan és determinista.

**Abast:** UC-002 només comença quan ja existeix una `UUID_FACTURA` SIF cobrable. Emissió de factura, família fiscal rectificada, excés i reassignació no determinista són handoffs fail-closed a UC-001/origen, UC-005, UC-104 i UC-105.

## 1. Condicions prèvies

Executar només amb `SIF_ENV=test` o `SIF_ENV=preproduction`.

Han d’estar configurats, sense conservar-ne els valors a l’evidència:

- `SIF_INTERNAL_API_KEY_ID`;
- `SIF_INTERNAL_API_SECRET`;
- `SIF_INTERNAL_PAYMENT_SIGNED_PATH=/api/payments/register.php`;
- `SIF_PAYMENT_WRITE_ROLES`;
- URL server-to-server del SIF utilitzada per la intranet;
- mateix key id/secret als dos extrems;
- migracions SIF aplicades.

No utilitzar dades productives ni secrets reals en captures o JSON d’evidència.

## 2. Migracions i preflight

Aplicar migracions:

```bash
php sif/scripts/run-migrations.php
```

Executar:

```bash
php sif/scripts/preflight-uc002-payment.php
```

Resultat exigible:

```json
{
  "ok": true,
  "evidence_type": "UC002_PREFLIGHT"
}
```

No continuar si falla qualsevol control d’HMAC, rols, esquema, claim de rebut extern, auditoria o `enrollment_fund_movement`.

El preflight ha de confirmar específicament que són **índexs únics
d'una sola columna** i no només parts d'un índex compost:
`payment_transaction.IDEMPOTENCY_KEY`,
`payment_external_receipt_claim.RECEIPT_KEY` i
`enrollment_fund_movement.IDEMPOTENCY_KEY`. Cal mantenir també la
restricció d'unicitat tipus+valor de rebut extern.


## 3. Preparació de dades de prova

Preparar almenys:

1. una factura SIF existent, pendent i no rectificada;
2. una factura `EMESA_ABANS_COBRAMENT=1`;
3. una factura d’una sola inscripció;
4. una factura amb dues inscripcions i línies fiscals separades;
5. una factura o família rectificada per provar el bloqueig;
6. una referència bancària de test única per cada fet econòmic.

Abans de cada cas conservar:

- `UUID_FACTURA` i `NUM_VISIBLE`;
- `TOTAL`, `ESTAT_COBRAMENT`, `ESTAT_FACTURA`, `ESTAT_AEAT`;
- nombre de `factura_registres`;
- nombre de `payment_transaction`, `payment_allocation` i `enrollment_fund_movement` associats.

## 4. Cas A — cobrament nominal sobre factura existent

Des de `/alumnes/pagaments/`:

1. cercar la factura;
2. obrir la situació econòmica SIF;
3. seleccionar `TRANSFERENCIA` o `MANUAL`;
4. informar data, banc quan pertoqui i una referència externa estable, per exemple `UC002-TRF-A-001`;
5. registrar l’import admès pel workspace.

Esperat:

- HTTP 200;
- `ok=true`;
- `outcome=CREATED`;
- un únic `UUID_PAYMENT`;
- `payment_transaction.TIPUS_MOVIMENT=CHARGE`;
- `ESTAT=CONFIRMED`;
- suma de `payment_allocation` igual a l’import;
- estat de cobrament de factura recalculat;
- cap factura fiscal nova;
- cap registre fiscal nou pel simple cobrament;
- `payment_action_event`: `REQUESTED` + terminal `SUCCEEDED`;
- `internal_api_request` pel `request_id`.

Conservar evidència:

```bash
php sif/scripts/verify-uc002-payment-evidence.php \
  --reference="UC002-TRF-A-001"
```

El verificador ha de retornar `ok=true`.

## 5. Cas B — reintent / mateix fet econòmic

Repetir el Cas A contra la mateixa factura amb la mateixa referència externa. El reintent pot portar un nou `request_id`; la identitat econòmica continua sent la referència del cobrament.

Esperat:

- mateix `UUID_PAYMENT`;
- `outcome=REUSED`;
- `idempotency_reused=true`;
- si la reutilització és cross-channel o amb una altra clau interna, `reconciled_existing=true`;
- cap segon `payment_transaction`;
- cap segona atribució econòmica del mateix moviment;
- nou intent auditable, sense duplicar diners.

## 6. Cas C — mateixa referència amb contingut contradictori

Repetir una referència ja utilitzada canviant import, factura o repartiment.

Esperat:

- HTTP 409;
- `outcome=CONFLICT`;
- cap segon `CHARGE`;
- cap canvi de saldo;
- cap nova atribució al ledger.

## 7. Cas D — fraccionament explícit d’una inscripció

Sobre una factura que cobreixi una `ID_INSC`:

1. marcar pagament parcial/fracció;
2. seleccionar la inscripció si n’hi ha més d’una;
3. indicar una referència nova;
4. registrar un import inferior o igual al pendent admissible de la línia.

Esperat:

- `allocation_type=INSTALLMENT_PAYMENT`;
- un nou `UUID_PAYMENT` si és un fet econòmic nou;
- un `EXTERNAL_ALLOCATION` a `enrollment_fund_movement`;
- `UUID_PAYMENT`, `UUID_FACTURA`, `ID_FACTURA_LINIA` i `ID_INSC_DESTI` coherents;
- suma atribuïda a la línia no superior al total de la línia;
- reintent equivalent reutilitza també el moviment del ledger.

Verificar amb `verify-uc002-payment-evidence.php`.

## 8. Cas E — mateix ingrés no es pot reatribuir a una altra inscripció

Crear o reutilitzar un ingrés real ja atribuït a `ID_INSC=A` i intentar representar-lo després com a fracció de `ID_INSC=B`.

Esperat:

- 409 `CONFLICT`;
- el mateix `UUID_PAYMENT` no canvia de destí;
- continua existint una sola atribució externa;
- no es crea un segon `CHARGE`.

## 9. Cas F — factura multiinscripció amb repartiment determinista

Utilitzar una factura pendent al 100% on:

- totes les línies són `SOURCE_TYPE=INSCRIPCIO`;
- cada inscripció apareix una sola vegada;
- la suma de línies coincideix amb l’import complet del cobrament.

Registrar el cobrament complet.

Esperat:

- la intranet construeix `enrollment_allocations`;
- `PaymentEnrollmentFundAllocationService` valida el pla dins la transacció;
- un sol `payment_transaction`;
- una o més `payment_allocation` de factura;
- una `EXTERNAL_ALLOCATION` per destinació determinista;
- suma del ledger per inscripció = import del cobrament;
- reintent no duplica moviments.

## 10. Cas G — repartiment ambigu o parcial multiinscripció

Sobre una factura amb diverses inscripcions intentar:

- un cobrament parcial sense repartiment explícit; o
- una factura amb línies mixtes/no atribuïbles; o
- una mateixa inscripció repetida en diverses línies quan el repartiment no és inequívoc.

Esperat:

- `mutation_performed=false`;
- handoff a UC-105 o UC-23 segons el cas;
- zero nous `payment_transaction`;
- zero nous `enrollment_fund_movement`;
- UC-002 no inventa proporcions.

## 11. Cas H — import superior al pendent

Intentar un cobrament superior al pendent vigent.

Esperat:

- `mutation_performed=false`;
- `resolution=ROUTE_UC104`;
- handoff UC-104;
- cap nou moviment econòmic;
- estat anterior intacte.

## 12. Cas I — factura emesa abans del cobrament

Sobre `EMESA_ABANS_COBRAMENT=1`, registrar el cobrament posterior.

Esperat:

- s’utilitza la mateixa `UUID_FACTURA`;
- no s’executa `issueInvoice()`;
- no apareix una segona factura;
- no apareix un segon `factura_registres` per causa del cobrament;
- el canvi és exclusivament econòmic/auditoria.

## 13. Cas J — factura rectificada / rectificativa

Intentar cobrar una original amb estat rectificat o una factura rectificativa aïllada.

Esperat:

- `mutation_performed=false`;
- `resolution=ROUTE_FISCAL_FAMILY`;
- handoff UC-005;
- zero nous cobraments.

## 14. Cas K — TPV/Redsys

Des de la pantalla, una operació identificada com TPV/Redsys ha d’anar primer a conciliació.

Esperat:

- `RECONCILIATION_REQUIRED`;
- el CSV de TPV no crea `payment_transaction`;
- `analitzarFitxerTPV.php` retorna `creates_payments=false` i `creates_invoices=false`;
- si un `DS_ORDER` equivalent ja està registrat, la posterior operació legítima reutilitza el `UUID_PAYMENT`;
- divergència d’import/factura → conflicte.

Fer també una crida controlada HMAC vàlida a `/api/payments/register.php` amb `method=REDSYS` o `source_channel=TPV/REDSYS*`.

Esperat:

- HTTP 409;
- `outcome=CONFLICT`;
- `payment_action_event` terminal `REJECTED`;
- `error_code=UC002_RECONCILIATION_ROUTE_REQUIRED`;
- zero nous `payment_transaction`.

## 15. Cas L — reclamació / UC-024 no pot usar el writer genèric

Provar des del workspace una factura/context de reclamació o una comanda amb `is_claim=true`.

Esperat:

- `mutation_performed=false`;
- `resolution=ROUTE_CLAIM_PAYMENT`;
- `route=UC-24`;
- zero nous `payment_transaction` des del writer UC-002.

Fer també una prova controlada contra `/api/payments/register.php` amb HMAC vàlida i `allocation_type=CLAIM_PAYMENT`.

Esperat:

- HTTP 409;
- `outcome=CONFLICT`;
- `payment_action_event` terminal `REJECTED` amb `UC002_CLAIM_ROUTE_REQUIRED`;
- zero mutació econòmica.

El cobrament real de reclamació s’ha de provar únicament amb `/api/claim-payments/register.php` sota UC-024.

## 16. Cas M — writer genèric no pot saltar fluxos dedicats

### Compensació

Fer una crida HMAC vàlida a `/api/payments/register.php` amb:

- `method=COMPENSACIO`; o
- `allocation_type=CREDIT_COMPENSATION`.

Esperat:

- HTTP 409;
- `outcome=CONFLICT`;
- `UC002_COMPENSATION_ROUTE_REQUIRED`;
- zero moviment econòmic;
- la compensació real només passa pel flux UC-006.

### Moviment no CHARGE

Intentar `movement_type=REFUND` o `COMPENSATION` al writer UC-002.

Esperat:

- HTTP 409;
- `UC002_MOVEMENT_ROUTE_REQUIRED`;
- zero `payment_transaction` nou.

### Intranet sense evidència externa estable

Intentar un `CHARGE` intranet `MANUAL/TRANSFERENCIA` sense `reference`.

Esperat:

- HTTP 422;
- `UC002_EXTERNAL_RECEIPT_REQUIRED`;
- zero mutació.

Per `TRANSFERENCIA`, repetir amb referència però sense `bank`.

Esperat:

- HTTP 422;
- `UC002_TRANSFER_BANK_REQUIRED`;
- zero mutació.

### Factura d’inscripció sense atribució

Contra una factura amb línies/relacions `INSCRIPCIO`, enviar un CHARGE genèric sense `INSTALLMENT_PAYMENT` ni `enrollment_allocations`.

Esperat:

- conflicte;
- zero `payment_transaction`;
- zero `enrollment_fund_movement`;
- el guard `assertAttributionContract()` falla abans de l’INSERT.

## 17. Cas N — recobrament després de devolució

Preparar una factura d’una inscripció amb:

1. cobrament inicial complet de 120,00;
2. devolució confirmada de 40,00 amb `REFUND_EXIT` sobre la mateixa factura + `ID_INSC`;
3. nou cobrament legítim de 40,00.

Esperat:

- després de la devolució: factura parcialment retornada i saldo d’inscripció reduït;
- el nou cobrament de 40,00 és admès;
- la línia fiscal no queda sobreassignada;
- el finançament net de línia torna a 120,00, no a 160,00;
- factura final `PAID`;
- si els `REFUND_EXIT` deixessin finançament net negatiu de línia, el recobrament ha de fallar tancat.

## 18. Cas O — seguretat i rebuigs auditables

### Actor autenticat però rol no autoritzat

Esperat:

- HTTP 403;
- cap cobrament;
- `payment_action_event` terminal `ACCESS_DENIED / REJECTED`.

### HMAC vàlida però JSON invàlid

Esperat:

- error de validació;
- cap cobrament;
- `VALIDATION_REJECTED / REJECTED`.

### HMAC invàlida o absent

Esperat:

- 401;
- cap mutació econòmica;
- cap event funcional de pagament, perquè no existeix actor autenticat fiable;
- la petició queda fora del ledger de negoci per política explícita.

## 18A. Verificació d'identitats i concurrència real

La verificació es pot seleccionar pel pagament, referència bancària,
identificador de proveïdor o ordre Redsys (sense executar cap cobrament):

```bash
php sif/scripts/verify-uc002-payment-evidence.php --reference=UC002-TRF-A-001
php sif/scripts/verify-uc002-payment-evidence.php --provider-ref=PSP-TEST-01
```

`all_external_receipt_identifiers_claimed=true` és obligatori quan existeixin
`DS_ORDER`, `PROVIDER_REF` o `REFERENCIA_BANCARIA`: **no** n'hi ha prou amb
una única claim si el pagament informa diversos identificadors. També
s'exigeix `fund_attribution_present_when_required` als cobraments
**parcials** d'una factura d'inscripció; el verificador reutilitza
`invoiceHasEnrollmentCoverage` (línies i relacions d'origen).

La suite `php sif/tests/run-tests.php` incorpora ara:

- `Uc002LedgerAtomicityTest`: alta, retry, reutilització de referència,
  reatribució conflictiva i rollback de cobrament, claim i ledger;
- `Uc002ConcurrentPaymentIdentityTest`: **dues connexions físiques MySQL**
  sobre `sif_test*`. La primera reté sense `COMMIT` un cobrament i
  l'atribució; la segona troba contenció amb `innodb_lock_wait_timeout=1`,
  i després del `COMMIT` ha de reutilitzar el mateix `UUID_PAYMENT`
  sense segon `EXTERNAL_ALLOCATION`. Inclou mateixa clau d'idempotència
  i referència bancària igual amb claus diferents.

**Cap d'aquestes proves s'ha acreditat com a PASS.** No executar el
runner destructiu ni les migracions sobre `factures`, `sif_pre` ni altres
BD: `TestDatabase` exigeix `SIF_ENV=test`, servidor local i base
`sif_test*`. Qualsevol bloqueig o regressió és **NO-GO**.

## 18B. Integritat de les evidències i reintents

El verificador d'evidències ha de retornar resultats veritables per a
\`all_external_receipt_identifiers_claimed\`,
\`fund_targets_match_invoice_lines\`,
\`fund_per_invoice_matches_payment_allocations\` i
\`all_completed_requests_have_requested_event\`.

Això implica que:

- els identificadors bancaris, de proveïdor i Redsys informats apunten
  cadascun al mateix \`UUID_PAYMENT\`, amb una claim verificable;
- cada \`EXTERNAL_ALLOCATION\` correspon a una \`UUID_FACTURA\` assignada
  al pagament, i \`factura_linia.UUID_FACTURA\` coincideix amb aquesta factura;
- l'import atribuït al ledger per cada factura equival a l'import
  \`payment_allocation\` d'aquella factura; no n'hi ha prou amb igualar
  la suma global de diverses factures;
- cada intent de cobrament completat (\`SUCCEEDED\` o \`REUSED\`)
  té el seu registre \`REQUESTED\` vinculable pel \`REQUEST_ID\`.
  El verificador consulta ara tots els intents completats d'un pagament,
  no només la correlació més recent.

L'endpoint de registre ordinari exigeix també una identitat econòmica
externa estable (\`reference\`, \`provider_ref\` o \`ds_order\`)
per a \`MANUAL/TRANSFERENCIA\`, fins i tot quan el canal no és
\`INTRANET\`. Per al canal \`INTRANET\`, la referència bancària o
manual específica continua essent obligatòria, igual que el banc
en cas de transferència.

La suite de regressió UC-002 inclou també el conflicte creuat de dos
cobraments parcials legítims en què es barreja la referència bancària
del primer amb la referència de proveïdor del segon.
Qualsevol nova mutació en aquest cas és **NO-GO**.

## 19. Evidència a conservar

Per cada cas:

- data/hora i entorn;
- commit desplegat;
- `UUID_FACTURA`, `NUM_VISIBLE` i, si aplica, `ID_INSC`;
- referència o `DS_ORDER`;
- resposta JSON completa sense secrets;
- `outcome`, `uuid_payment`, `request_id` i correlació;
- sortida de `verify-uc002-payment-evidence.php`;
- recompte de `factura_registres` abans/després;
- estat econòmic abans/després;
- `payment_action_event`;
- `internal_api_request`;
- `payment_external_receipt_claim`;
- `enrollment_fund_movement` quan pertoqui;
- captura de la UI només si aporta evidència funcional addicional.

No conservar secrets HMAC, contrasenyes ni dades personals reals.

## 20. Go / No-Go

**GO UC-002** només si:

- `preflight-uc002-payment.php` retorna `ok=true`;
- Cas A nominal passa;
- reintent i conflicte preserven un únic fet econòmic;
- fraccionament manté `ID_INSC` i no sobreassigna;
- multiinscripció només s’atribueix quan el repartiment és determinista;
- ambigu, excés, família fiscal, reclamació, compensació i TPV/Redsys fallen tancats amb handoff correcte;
- factura abans de cobrament no es reemet;
- TPV no crea diners des del CSV ni des del writer genèric;
- una factura d’inscripció no pot crear un CHARGE sense atribució de ledger;
- una devolució reobre exactament la capacitat retornada i permet recobrament sense sobreassignació;
- auditoria i replay claim són reconstruïbles;
- `factura_registres` no augmenta pel simple cobrament;
- la suite MySQL és verda **o**, si GitHub Actions continua fallant abans del primer step, s’adjunta una execució controlada equivalent sobre el mateix commit i una incidència separada d’infraestructura CI.

**NO-GO** si qualsevol invariant econòmic, idempotent, d’autorització o d’immutabilitat no es pot demostrar.
