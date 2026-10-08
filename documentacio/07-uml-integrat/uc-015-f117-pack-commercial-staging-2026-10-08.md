# UC-015 / UC-001 · F-117 · staging comercial autoritatiu de PACK — 2026-10-08

**Branca:** `fix/uc-015-pack-commercial-staging-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

El checkout PACK ja reconstruïa un snapshot autoritatiu des de la BD legacy mitjançant
`PackPaymentGate`, però enviava aquest snapshot directament a
`RedsysPaymentIntentService`.

Això deixava el circuit sense:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line` per cada component del pack;
- vincle `commercial_operation.UUID_INTENT`;
- materialització explícita `commercial_operation_line -> factura_linia`.

Per tant, F-114 d'UC-001 no podia aplicar coverage comercial abans de numerar.

## 2. Identitat comercial

El checkout SIF actual de PACK té una propietat explícita:

> només admet el cobrament complet d'un pack amb `PAGAMENT=0`.

Els packs parcials/històrics es deriven al circuit de reconciliació i no entren en aquest checkout.

Per això la unitat comercial segura és la compra concreta:

```text
PACK_PAYMENT
  + IDPAG
  + ID_PACK
```

Exemple:

```text
SOURCE_TYPE = PACK_PAYMENT
SOURCE_ID   = IDPAG:910|PACK:77
IDEMPOTENCY = UC015|PACK_PAYMENT|IDPAG:910|PACK:77
```

No s'utilitza només `ID_PACK`, perquè un mateix pack de catàleg pot ser comprat per moltes persones.

## 3. `PackPaymentCommercialStager`

Abans de crear la intenció:

1. valida pack, billing, IDPAG i ordinals;
2. comprova que el billing coincideix amb totes les inscripcions;
3. calcula per component:
   - import base;
   - descompte;
   - net;
4. reconcilia suma neta amb l'import esperat;
5. crea/reutilitza una `commercial_operation`;
6. crea/revalida el payer;
7. crea una `commercial_operation_line` per ordinal;
8. rebutja una compra que ja tingui `UUID_FACTURA`.

La línia comercial conserva explícitament:

- `INSCRIPCIO source_id`;
- ordinal;
- curs;
- edició;
- base/descompte/net;
- règim exempt E1.

## 4. `RedsysPackPaymentIntentService`

L'endpoint comú `/api/redsys/intents/create.php` desvia `source_type=PACK`
al servei dedicat.

Staging + creació d'intent formen una única transacció SIF.

El snapshot persistent incorpora:

```text
operation.uuid
items[n].operation_line_uuid
```

### Retry

Si la compra ja té una intenció PENDING sense callback:

- es reutilitza la mateixa operació;
- es reutilitza la mateixa intenció;
- es retorna el `DS_ORDER` canònic del servidor.

Per això les dues superfícies de checkout PACK deixen de exigir que el nou
ordre aleatori local coincideixi amb el retornat: adopten el `DS_ORDER`
canònic.

### Fail closed

No es reobre automàticament el cobrament si:

- ja existeix callback;
- l'intent no és PENDING;
- l'intent ha caducat;
- import/snapshot/terminal divergeixen.

Aquests casos requereixen reconciliació.

## 5. Mapping multillínia

No es fa guessing per posició a `RedsysInvoicePayloadBuilder`.

El mapping queda congelat al snapshot:

```text
ordinal 1 -> operation_line_uuid A
ordinal 2 -> operation_line_uuid B
...
```

`LegacyPackInvoicePayloadBuilder` ordena els items per ordinal i transporta
el UUID de cada línia a la línia fiscal corresponent.

Així `InvoiceRepository` pot verificar:

- línia comercial pertany a la mateixa operació;
- import net comercial = total fiscal;
- `operation_line_invoice_link` és explícit.

## 6. Evidència i gates

### Preflight PACK

Ara exigeix:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line`;
- `operation_line_invoice_link`;
- `PackPaymentCommercialStager.php`;
- `RedsysPackPaymentIntentService.php`.

### Go/no-go global

`redsys_pack_circuit_present` també requereix els dos serveis de staging.

### Evidència persistent

`RedsysPackEvidenceVerifier` exigeix:

- intenció PACK;
- operació comercial vinculada a la intenció;
- operació vinculada a la factura;
- nombre de línies comercials = línies fiscals;
- totes les línies amb `operation_line_invoice_link` i **una línia fiscal diferent per línia comercial**;
- cada `LINKED_AMOUNT` és exactament igual a `commercial_operation_line.NET_AMOUNT` i `factura_linia.TOTAL`;
- suma dels imports vinculats = total de factura (control complementari, no suficient per si sol);
- resta d'evidències econòmiques, fiscals, outbox i legacy ja existents.

## 7. Proves

S'afegeixen/actualitzen proves per:

- staging d'operació + payer + dues línies;
- totals 240,00 - 30,00 = 210,00;
- snapshot persistent amb UUID d'operació i UUID de cada línia;
- retry amb un nou ordre aleatori -> reutilitza el `DS_ORDER` canònic;
- callback existent -> 409;
- import divergent sobre la mateixa compra -> 409;
- builder PACK conserva mapping per ordinal encara que els items arribin desordenats;
- worker E2E parteix d'una intenció staged i crea dos links comercials;
- evidència completa exigeix els links comercials;
- eliminar els links fa fallar el verifier;
- alterar dos imports vinculats amb errors compensats (+1,00 €/−1,00 €) fa fallar el verifier encara que el total global segueixi sent correcte;
- checkout web adopta l'ordre canònic;
- endpoint PACK usa el servei dedicat;
- preflight i go/no-go exigeixen staging comercial.

## 8. Relació amb F-114

Aquest PR crea la identitat comercial autoritativa de PACK.

Quan es combina amb F-114 (#225 / candidata #229):

```text
PackPaymentGate
 -> PACK_PAYMENT commercial operation + lines
 -> Redsys intent
 -> callback/worker
 -> InvoiceService
 -> commercial coverage lock
 -> fiscal sequence
 -> invoice graph
 -> operation_line_invoice_link
```

Per tant, una segona clau fiscal no pot tornar a facturar la mateixa compra
PACK abans de reservar número.

## 9. Abast

**Cobert:**

- PACK Redsys nou;
- pagament complet;
- multillínia;
- retry de checkout;
- retry del worker;
- evidència comercial.

**Fora d'aquest tall:**

- packs parcials/històrics;
- facturació manual de PACK;
- GRUP;
- REGAL;
- USOC.

## 10. Estat

**CODI CORREGIT EN BRANCA / PROVES AFEGIDES / CI I E2E PENDENTS.**

La suite GitHub continua mostrant el patró d'infraestructura sense steps en les
branques auditades; no marcar VERIFICAT fins que existeixi execució PHP/MySQL real.
