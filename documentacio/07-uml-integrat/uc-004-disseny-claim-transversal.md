# UC-004 · Disseny del claim/lock transversal de cobertura fiscal

**Data:** 2026-10-08  
**Estat:** DISSENY PREPARAT · NO APLICAR MIGRACIÓ FINS VALIDAR EXCEPCIONS DE NEGOCI  
**Relacionat:** `uc-004-matriu-cobertura-transversal.md`

## 1. Problema que resol

El classificador actual detecta cobertura fiscal prèvia abans d'emetre UC-004, però una comprovació prèvia no elimina aquesta cursa:

1. canal A comprova l'origen → lliure;
2. canal B comprova el mateix origen → lliure;
3. A emet;
4. B emet.

El claim específic `invoice_before_payment_coverage` evita aquesta cursa **entre dues UC-004**, però no entre UC-004 i Redsys/manual/empresa/USOC/altres canals.

No és segur posar una UNIQUE global a `fact_rels(SOURCE_TYPE,SOURCE_ID)`, perquè el model admet casos que poden requerir més d'una operació relacionada amb el mateix origen.

## 2. Infraestructura existent que NO substitueix el claim fiscal

### `invoice_before_payment_coverage`

- exclusiu d'UC-004;
- útil i transaccional;
- no serialitza altres canals.

### `CourseEnrollmentFundAllocationService`

- assigna un cobrament confirmat a una línia/inscripció;
- exigeix correspondència d'import;
- actua **després** de tenir factura i pagament.

### `PackEnrollmentFundAllocationService`

- distribueix un cobrament entre diverses inscripcions d'un pack;
- controla ordinals/imports;
- no resol si dues factures poden reclamar fiscalment el mateix origin.

### `ClaimPaymentInvoiceLinkRepository`

- resol una factura existent per `INSCRIPCIO/ORIGIN`;
- exigeix unicitat;
- si la factura té múltiples origins, obliga a una assignació explícita;
- és un consumidor de la topologia fiscal, no un lock d'emissió.

## 3. Model proposat

No crear una única taula amb UNIQUE rígida que impedeixi qualsevol segon claim.

Proposta en dues capes:

### 3.1 `fiscal_origin_lock`

Una fila serialitza les decisions sobre cada origen.

Camps proposats:

| Camp | Funció |
| --- | --- |
| `SOURCE_TYPE` | `INSCRIPCIO` inicialment |
| `SOURCE_ID` | ID de l'origen |
| `LOCK_VERSION` | optimistic/version control |
| `COVERAGE_MODE` | `EXCLUSIVE` o `ALLOCATED` |
| `CAPACITY_CENTS` | import màxim assignable quan el mode sigui parcial |
| `STATUS` | `ACTIVE`, `CLOSED`, `REVIEW` |
| `UPDATED_AT` | auditoria tècnica |

Clau única:

`UNIQUE(SOURCE_TYPE, SOURCE_ID)`

Aquesta UNIQUE només serialitza **la fila de lock**, no prohibeix per si mateixa diverses allocations legítimes.

### 3.2 `fiscal_origin_allocation`

Una o més allocations sota el lock.

Camps proposats:

| Camp | Funció |
| --- | --- |
| `UUID_ALLOCATION` | identitat immutable |
| `SOURCE_TYPE`, `SOURCE_ID` | origen |
| `UUID_FACTURA` | factura propietària |
| `IDEMPOTENCY_KEY` | reús |
| `SOURCE_CHANNEL` | canal |
| `ALLOCATION_KIND` | `FULL`, `PARTIAL`, `REFERENCE` |
| `COVERED_CENTS` | import cobert si és parcial |
| `BILLING_NIF_CIF` | receptor/pagador fiscal |
| `STATUS` | `ACTIVE`, `SUPERSEDED`, `REVIEW` · no hi ha `RELEASED` automàtic: una cobertura fiscal rectificada/cancel·lada conserva genealogia i no converteix l'origen en lliure |
| `REASON_CODE` | justificació de l'excepció |
| `CREATED_BY` | actor |
| `CORRELATION_ID` | traça |
| `CREATED_AT` | timestamp |

Índexs:

- `UNIQUE(UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, ALLOCATION_KIND)`;
- índex per `SOURCE_TYPE,SOURCE_ID,STATUS`;
- índex per `IDEMPOTENCY_KEY`.

## 4. Semàntica transaccional proposada

### UC-004 normal

Demana `FULL/EXCLUSIVE`.

Dins la mateixa transacció fiscal:

1. `SELECT fiscal_origin_lock ... FOR UPDATE`;
2. si no existeix → crear `EXCLUSIVE`;
3. si existeix sense allocations incompatibles → validar;
4. si allocation activa d'una altra operació → `409 NEEDS_REVIEW`;
5. si és la mateixa idempotency key/UUID → reús;
6. crear allocation `FULL`;
7. crear factura/graf fiscal;
8. COMMIT conjunt.

### Canal amb cobertura parcial

És obligatori per al curs Redsys fraccionat i reutilitzable per futurs split payer només quan una política explícita ho permeti:

1. lock `FOR UPDATE`;
2. exigir `COVERAGE_MODE=ALLOCATED`;
3. congelar/validar `CAPACITY_CENTS` des d'un context de coverage autoritatiu. `CourseFiscalOriginCoverageContextResolver` ja crea `COURSE_ORIGIN_COVERAGE_V1` **fora del payload fiscal** amb `enforcement=OBSERVABILITY_ONLY`, `source_id`, `IDPAG`, `DS_ORDER`, import cobert, `A_PAGAR` com a límit legacy, senyals de fraccionament i mode `EXCLUSIVE/ALLOCATED/REVIEW_REQUIRED`. Això evita alterar hashes idempotents històrics i deixa explícit que encara no existeix lock transaccional compartit. `A_PAGAR` continua sent un **límit superior legacy**, no necessàriament la capacitat fiscal exacta quan hi ha descomptes/promocions;
4. calcular suma `COVERED_CENTS` activa; mentre el claim compartit no existeixi, `CrossChannelCoverageClassifier.existing_total` serveix només com a diagnòstic de les factures ja detectades, no com a capacitat autoritzada;
5. exigir `sum + new <= CAPACITY_CENTS`;
6. persistir allocation parcial amb `COVERED_CENTS = factura.TOTAL`;
7. auditar `REASON_CODE` i referència de la fracció (`DS_ORDER`/operació quan existeixi).

### Rectificativa i canvi de curs

Una rectificativa no crea un nou claim d'`INSCRIPCIO/ORIGIN`.

La relació fiscal és:

`RECTIFICATIVA/RECTIFIES → factura original`.

La cobertura original continua pertanyent a la família fiscal de la factura original i pot passar a `SUPERSEDED`, però **no** a origin genèricament disponible. Si un canvi de curs requereix `RECTIFY_AND_REISSUE`, la factura reemesa ha de crear un nou `INSCRIPCIO/ORIGIN` sobre la inscripció destí. El codi de canvi de curs ja valida aquesta relació abans de completar la fase acadèmica.

## 5. Política inicial segura

Fins tenir regles executables:

| Cas | Política |
| --- | --- |
| UC-004 sense cobertura | FULL/EXCLUSIVE |
| Retry exacte UC-004 | REUSE |
| altra factura directa sobre origin | NEEDS_REVIEW |
| rectificativa | REFERENCE, sense nou claim |
| PARTICIPANT | no claim |
| quotes manuals sobre una factura existent | no nou claim; múltiples cobraments sobre mateix UUID |
| curs Redsys fraccionat | `ALLOCATED`; múltiples factures sobre el mateix origin, cada una consumeix `COVERED_CENTS`; capacitat = total autoritatiu congelat de la inscripció |
| split payer amb dues factures parcials i receptors diferents | NEEDS_REVIEW fins definir receptor/capacitat; reutilitzarà `ALLOCATED` quan hi hagi política explícita |
| USOC alumne | FULL/EXCLUSIVE sobre `INSCRIPCIO/ORIGIN` |
| USOC entitat | REFERENCE/AUXILIARY via `USOC_ENTITY`, sense segon claim `ORIGIN` |
| grup/empresa amb participants | FULL/EXCLUSIVE per cada `INSCRIPCIO/ORIGIN` participant |
| pack | FULL/EXCLUSIVE per cada component `INSCRIPCIO/ORIGIN`; la relació `PACK` és agregadora |
| migració/històric directe | NEEDS_REVIEW |

## 6. Migració des de l'estat actual

Quan s'aprovi el model:

1. crear `fiscal_origin_lock`;
2. crear `fiscal_origin_allocation`;
3. backfill des de `fact_rels INSCRIPCIO/ORIGIN`;
4. marcar conflictes històrics com `REVIEW`, no decidir-los automàticament;
5. backfill `invoice_before_payment_coverage` com allocations `FULL` UC-004;
6. comparar totals i detectar:
   - més d'una factura directa;
   - pagadors diferents;
   - imports divergents;
   - històrics/migracions;
7. no eliminar `invoice_before_payment_coverage` fins haver completat cutover i proves.

## 7. Integració de serveis

L'objectiu és que **tots els fluxos que emeten factura amb `INSCRIPCIO/ORIGIN`** passin pel mateix component des del domini comú d'emissió, amb política explícita per canal. Això és necessari perquè `ManualInvoicePayloadBuilder` accepta `relations` arbitràries i `ManualInvoiceService` delega directament a `InvoiceService`; per tant un guard només a UC-004/Redsys deixaria una escletxa manual.

Interfície proposada:

```php
interface FiscalOriginCoverageServiceInterface
{
    public function claim(
        PDO $db,
        array $relations,
        array $coverageContext
    ): array;
}
```

`coverageContext` ha d'incloure:

- idempotency key;
- source channel;
- billing NIF;
- mode requerit;
- import/capacity quan correspongui;
- operation/correlation ID;
- reason code.

## 7.1. Punt exacte d'integració a `InvoiceService`

L'ordre actual de `InvoiceService::createOrReuseInvoice()` és:

1. `findByIdempotencyKey(..., FOR UPDATE)`;
2. si existeix, validar payload i reutilitzar;
3. `FiscalSequenceRepository::next()`;
4. `InvoiceRepository::lockChainState()`;
5. `createInvoiceGraph()`;
6. claim específic `invoice_before_payment_coverage` només per UC-004;
7. payment inicial, projecció i auditoria;
8. COMMIT.

El claim transversal compartit **no** ha d'entrar al punt 6. Ha d'entrar entre els punts 2 i 3:

```text
lookup idempotent
  ├─ existent → validar/reusar
  └─ nou
      → reserve/lock fiscal origins
      → reserve fiscal sequence
      → lock fiscal chain
      → create invoice graph
      → bind reserved origins to UUID_FACTURA
      → payment/audit
      → COMMIT
```

### Per què abans de la seqüència/cadena

- serialitza la cobertura abans d'adquirir locks fiscals globals;
- evita que dos canals arribin simultàniament a numeració/cadena amb el mateix origin;
- redueix contenció i risc de deadlock;
- un conflicte de coverage falla abans de construir el graf fiscal;
- tot continua dins la mateixa transacció, de manera que rollback desfà reserva de coverage, seqüència, cadena, factura, payment i auditoria.

### Reserva abans de tenir UUID

Com que l'UUID de factura es crea actualment dins `createInvoiceGraph()`, el repositori compartit ha de suportar dues fases **dins la mateixa transacció**:

1. `reserve(..., idempotency_key, coverage_context)` → retorna token/reserva;
2. `bindInvoice(reservation, uuid_factura)` després de crear el graf.

Alternativament es podria generar l'UUID abans, però això canviaria responsabilitats existents de `InvoiceRepository`; la reserva per idempotency key és menys invasiva.

### Retry idempotent

Si el lookup inicial troba la factura existent:

- no crear una nova reserva;
- validar el payload amb `IDEMPOTENCY_PAYLOAD_HASH`;
- comprovar que l'allocation/claim existent correspon al mateix `IDEMPOTENCY_KEY + UUID_FACTURA`;
- reutilitzar.

Si existeix una reserva sense factura per una transacció viva, el lock transaccional ha de serialitzar l'accés. Una reserva abandonada no ha de persistir després de rollback.

### Compatibilitat amb UC-004 actual

`invoice_before_payment_coverage` es manté durant el cutover com a guard específic addicional. Només s'ha de retirar quan:

- el claim compartit estigui desplegat i backfilled;
- UC-004, Redsys, manual, grups, packs i USOC passin pel mateix guard;
- les proves de concurrència intercanal siguin verdes;
- s'hagi conservat evidència de preproducció.

## 8. Condicions abans de codificar la migració

Cal resposta explícita per:

1. **curs Redsys fraccionat:** confirmat que admet diverses factures fiscals parcials sobre la mateixa inscripció; el claim ha de suportar `ALLOCATED` i suma d'imports.
2. **split payer amb receptors/pagadors diferents:** no hi ha circuit dedicat suportat avui. Si es vol permetre, cal definir abans suma màxima, receptors admissibles, evidència i mode `ALLOCATED`; fins llavors qualsevol cas detectat és `NEEDS_REVIEW`.
3. **USOC:** resolt per al flux actual: factura alumne=`ORIGIN`; factura entitat=`USOC_ENTITY` auxiliar i vinculada a la factura alumne.
4. **grups/empresa:** resolt per al flux actual: cada participant és `INSCRIPCIO/ORIGIN` i la factura de grup cobreix íntegrament aquell origin.
5. **packs:** resolt per al flux actual: cada component és `INSCRIPCIO/ORIGIN`; la relació `PACK` és agregadora i no reemplaça el claim dels components.
6. **canvi de curs:** resolt per al flux `RECTIFY_AND_REISSUE`: l'origin original conserva genealogia i la factura reemesa ha de reclamar la nova inscripció destí.
7. **cancel·lació — RESOLT:** una cancel·lació funcional, un refund o la baixa acadèmica **no alliberen** el claim fiscal. Si hi ha factura, `EnrollmentCancellationExecutionService` exigeix resolució fiscal abans de completar la cancel·lació; una rectificativa pot marcar la cobertura com `SUPERSEDED`, però l'origen continua amb genealogia fiscal i no torna a estat lliure.
8. **migracions històriques:** quines s'han de tractar com a cobertura activa?

Sense aquestes respostes, una UNIQUE global podria impedir operacions legítimes o, pitjor, permetre duplicació fiscal amb una excepció massa ampla.

## 9. Proves obligatòries del futur claim

- dos canals diferents, mateix origin, simultanis;
- mateixa operació repetida;
- UC-004 vs Redsys;
- UC-004 vs manual;
- rectificativa després d'UC-004;
- històric + nova emissió;
- split payer dins capacitat;
- split payer excedint capacitat;
- rollback després del claim;
- timeout després de COMMIT + retry;
- backfill amb conflictes històrics.

## 10. Estat

- classificador previ: **IMPLEMENTAT**;
- matriu fail-closed: **DOCUMENTADA + TESTEJADA PARCIALMENT**;
- model de lock/allocation: **DISSENYAT EN AQUEST DOCUMENT**;
- regles de negoci d'excepcions: **PRÀCTICAMENT TANCADES** · USOC, grups, packs, quotes manuals, fraccionament fiscal Redsys, canvi de curs/reemissió i lifecycle de cancel·lació ja tenen semàntica executable; split payer genèric queda explícitament **NO SUPORTAT / NEEDS_REVIEW** fins definir contracte;
- `coverage_context` Redsys curs: **IMPLEMENTAT COM A METADADA SEPARADA + TESTS**, sense modificar el payload fiscal ni el seu hash;
- migració i repositori compartit: **NO IMPLEMENTAR ENCARA** fins validar en preproducció la capacitat exacta dels casos `ALLOCATED/REVIEW_REQUIRED` i resoldre split payer genèric;
- concurrència intercanal real: **PENDENT**.
