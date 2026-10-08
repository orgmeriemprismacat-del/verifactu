# UC-014 / UC-001 · F-116 · staging comercial de CURS Redsys normal — 2026-10-08

**Branca:** `fix/uc-014-course-commercial-staging-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

El checkout CURS normal creava directament `redsys_payment_intent` a partir del snapshot legacy.

A diferència d'Alumne PrisMa, no existien:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line`;
- vincle `commercial_operation.UUID_INTENT`.

Per tant, el core UC-001 no podia aplicar el coverage comercial F-114 a aquests pagaments.

## 2. Particularitat del fraccionament

No és correcte definir la cobertura només per `INSCRIPCIO`.

El codi actual factura l'import del **pagament actual**, i una matrícula fraccionada pot produir diversos pagaments/factures legítims.

Per això la unitat comercial és:

```text
CURS_PAYMENT
  + ID_INSC
  + IDPAG
  + PAGAMENT_ABANS
```

Exemple:

```text
ID_INSC:710|IDPAG:700|PAID_BEFORE:2000
```

Això significa:

- retries mentre el legacy continua a 20,00 € pertanyen al mateix esdeveniment;
- dues quantitats diferents sobre el mateix estat pendent entren en conflicte;
- quan el pagament s'ha reconciliat i `PAGAMENT` passa, per exemple, a 70,00 €, la següent fracció obté una nova identitat legítima.

## 3. Implementació

### `CoursePaymentCommercialStager`

Abans de crear la intenció Redsys:

1. deriva la clau estable de l'estat pendent;
2. crea o reutilitza `commercial_operation`;
3. congela l'import del pagament;
4. crea/revalida participant;
5. crea/revalida una línia comercial única;
6. rebutja una operació que ja tingui factura;
7. retorna `uuid_operation` i `uuid_operation_line`.

La clau d'idempotència és:

```text
UC014|CURS_PAYMENT|ID_INSC:<id>|IDPAG:<idpag>|PAID_BEFORE:<cents>
```

### `RedsysCoursePaymentIntentService`

Per CURS normal:

- staging comercial i intenció es fan dins la mateixa transacció SIF;
- el snapshot de la intenció conté:
  - `operation.uuid`;
  - `operation.line_uuid`;
- retry sense DS_ORDER explícit reutilitza la intenció existent;
- retry amb DS_ORDER diferent entra en conflicte;
- si ja existeix callback per aquella intenció, no es crea/reobre un cobrament: 409 fins que es reconciliï l'estat;
- una intenció caducada no es reemplaça silenciosament: requereix reconciliació.
- una intenció amb `STATUS` diferent de `PENDING` (per exemple `FAILED`) no es reutilitza encara que no existeixi callback local: 409 fins reconciliació.

Alumne PrisMa manté el seu staging especial existent.

### `RedsysInvoicePayloadBuilder`

Quan una intenció està vinculada a una operació comercial:

- recupera `uuid_operation`;
- si la factura és d'una sola línia i existeix ordre comercial 1, recupera també `uuid_operation_line`.

Això cobreix el path worker que recarrega el snapshot legacy i no depèn que el browser conservi `operation.line_uuid`.

No es fa aquest guessing en PACK/GRUP multillínia.

## 4. Efecte amb F-114

Aquest PR materialitza la identitat comercial CURS.

Quan s'integra amb #225 / candidata #229:

```text
checkout
 -> CURS_PAYMENT operation
 -> Redsys intent
 -> callback
 -> InvoiceService
 -> coverage lock de CURS_PAYMENT
 -> numeració fiscal
 -> materialització operation_line -> factura_linia
```

Així un retry fiscal o una segona clau no pot facturar dues vegades el mateix esdeveniment de pagament.

## 5. Proves afegides

- CURS normal crea operació + participant + línia abans de la intenció.
- el snapshot de la intenció conserva els UUID comercials.
- retry sense DS_ORDER reutilitza operació/intenció.
- mateix estat pendent + import diferent -> 409.
- callback ja rebut + legacy encara no avançat -> 409.
- després que `PAGAMENT` avança, una nova fracció crea una nova operació/intenció.
- DS_ORDER invàlid fa rollback també del staging comercial.
- intenció ja marcada `FAILED`, sense callback local, no pot tornar a utilitzar-se.
- `RedsysInvoicePayloadBuilder` recupera la línia comercial des de la intenció i crea `operation_line_invoice_link`.

## 6. Abast

**Cobert:**
- CURS Redsys normal;
- curs complet;
- curs fraccionat basat en l'estat `PAGAMENT` autoritatiu.

**No cobert aquí:**
- PACK;
- GRUP;
- REGAL;
- USOC;
- pagament manual;
- reemplaçament automàtic d'una intenció expirada/error.

Aquests canals necessiten la seva identitat comercial pròpia.

## 7. Dependència

Per obtenir el guard **abans de numerar**, aquest staging s'ha de combinar amb F-114 (#225 / #229).

Sense F-114, la traçabilitat comercial existeix i la factura queda vinculada, però el guard pre-seqüència encara depèn del merge del core.

## 8. Estat

**CODI IMPLEMENTAT EN BRANCA / CI REAL PENDENT.**
