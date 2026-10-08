# UC-017 / UC-001 · F-119 · staging comercial autoritatiu de REGAL — 2026-10-08

**Branca:** `fix/uc-017-gift-commercial-staging-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

El circuit REGAL ja tenia bones garanties de pagament:

- snapshot legacy server-side;
- lock MySQL per `gift.ID`;
- una única intenció pendent;
- rebuig si `FACT_REL` ja existeix;
- rebuig després d'una notificació Redsys validada;
- entitlement idempotent després de factura/pagament.

Però `commercial_operation(GIFT_PURCHASE)` es creava **després**
d'`InvoiceService::issueInvoice()`, dins `GiftEntitlementIssuerService`.

Això significa que UC-001/F-114 no podia bloquejar la cobertura comercial
abans de reservar número fiscal.

## 2. Identitat comercial

La compra és única per fila legacy `regal.ID`.

```text
IDEMPOTENCY_KEY = GIFT|PURCHASE|REGAL:<gift_id>
OPERATION_TYPE  = GIFT_PURCHASE
SOURCE_TYPE     = REGAL
SOURCE_ID       = <gift_id>
PRODUCT_TYPE    = REGAL
CLASSIFICATION  = BILLABLE
```

Aquesta és deliberadament la mateixa clau que ja utilitzava
`GiftEntitlementIssuerService`. Per tant no es crea una segona operació:
la que abans naixia tard ara es materialitza abans del pagament.

## 3. `GiftPurchaseCommercialStager`

Abans de crear la intenció Redsys:

1. valida `gift.ID`, codi, import, curs i comprador;
2. crea/reutilitza `commercial_operation`;
3. congela import, curs, hash del codi regal i règim fiscal;
4. crea/revalida el payer;
5. crea/revalida una línia comercial única;
6. rebutja si ja hi ha factura, pagament o estat fiscal final;
7. retorna `uuid_operation` i `uuid_operation_line`.

No es persisteix el codi regal en clar dins el snapshot comercial: només
`gift_code_hash`.

## 4. Intenció Redsys

`RedsysGiftPaymentIntentService` manté el lock per `gift.ID` i afegeix
una transacció SIF per:

```text
stage operation + payer + line
 -> create/reuse Redsys intent
 -> link operation.UUID_INTENT
 -> STATUS=INTENT_CREATED
 -> COMMIT
```

El snapshot persistent de la intenció incorpora:

```text
operation.uuid
operation.line_uuid
```

### Retry

- mateixa compra + mateixa intenció pendent -> reutilitza operació/intenció;
- DS_ORDER diferent mentre existeix una intenció pendent -> 409;
- intenció caducada -> 409 + reconciliació;
- la caducitat explícita de la nova intenció queda limitada pel TTL configurat (`SIF_REDSYS_GIFT_INTENT_TTL_SECONDS`, entre 300 i 7200 segons); una data més llunyana rep 422, i no es crea cap operació/intenció;
- callback validat -> 409;
- `FACT_REL>0` -> 409.

### Cutover

Si existeix una intenció pendent anterior al desplegament del staging però
l'operació encara no està vinculada a ella:

- 409;
- la nova operació staged es desfà per rollback;
- l'intent pre-cutover queda intacte per reconciliació.

No s'adopta silenciosament un intent antic amb un snapshot que no conté la
identitat comercial immutable.

## 5. Payload fiscal

`LegacyGiftInvoicePayloadBuilder` transporta:

- `payload.uuid_operation`;
- `lines[0].uuid_operation_line`.

Amb F-114 integrat, UC-001 bloqueja la mateixa compra REGAL abans de numerar.

`InvoiceRepository` valida que:

- la línia comercial pertany a la mateixa operació;
- `NET_AMOUNT` coincideix amb el total fiscal;
- es crea `operation_line_invoice_link`.

## 6. Finalització de la compra i entitlement

Després que `issueInvoice()` hagi confirmat factura + cobrament:

1. `commercial_operation.UUID_FACTURA` ja ha estat vinculada pel core;
2. `GiftEntitlementIssuerService` bloqueja la mateixa operació;
3. comprova gift/import/factura;
4. vincula `UUID_PAYMENT`;
5. passa `STATUS` a `PAID`;
6. només després emet/reutilitza l'entitlement GIFT.

En replay:

- mateixa factura + mateix payment + operació PAID -> reutilització;
- factura o payment diferents -> 409.

Es conserva el fallback anterior si un flux compatible invoca l'issuer sense
operació staged, per no trencar migracions/manuals fora d'aquest cutover.

## 7. Relació amb UC-018

F-119 no altera el model de redempció.

```text
GIFT_PURCHASE (billable)
  -> factura + payment
  -> entitlement GIFT
  -> claim/reserve/consume UC-018
  -> destination ENROLLMENT operation (non-billable)
```

Per tant:

- compra del regal = obligació fiscal;
- entitlement = dret;
- inscripció de destí = operació comercial no billable.

No es creen dues factures.

## 8. Evidència i gates

### Preflight REGAL

Ara exigeix:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line`;
- `operation_line_invoice_link`;
- `GiftPurchaseCommercialStager.php`.

### Verificador de preproducció

`verify-redsys-gift-preproduction.php` exigeix:

- snapshot d'intent amb `operation.uuid/line_uuid`;
- operació `GIFT_PURCHASE` vinculada al mateix `UUID_INTENT`;
- operació `PAID`;
- factura i payment coincidents;
- línia comercial materialitzada a la factura;
- entitlement originat per aquella mateixa operació.

Això impedeix que una operació creada tard després de facturar passi
falsament com a staging comercial previ.

### Go/no-go global

`redsys_gift_circuit_present` exigeix `GiftPurchaseCommercialStager.php`.

## 9. Proves

- la creació d'intent materialitza operació + payer + línia;
- snapshot persistent conserva els UUID comercials;
- retry reutilitza la mateixa operació i línia;
- intenció pre-cutover sense vincle comercial -> 409 + rollback de l'operació;
- worker E2E parteix del servei staged;
- després del worker l'operació té:
  - mateix `UUID_INTENT`;
  - `UUID_FACTURA`;
  - `UUID_PAYMENT`;
  - `STATUS=PAID`;
- existeix un únic `operation_line_invoice_link`;
- l'entitlement apunta a la mateixa `ORIGIN_UUID_OPERATION`;
- replay continua amb 1 factura, 1 payment, 1 operació i 1 entitlement;
- el builder fiscal conserva `uuid_operation/uuid_operation_line`;
- preflight/verifier/go-no-go exigeixen staging;
- es corregeix també l'ús no qualificat de `DateTimeImmutable` al retry
  d'intencions REGAL.

## 10. Dependència

Per obtenir el guard **abans de numerar** cal combinar F-119 amb F-114
(#225 / candidata #229).


## 10b. Correccions d'auditoria del 08/10/2026 (sense Actions)

- Corregida sintaxi PHP invàlida de `\\DateTimeImmutable` a `\DateTimeImmutable` a `RedsysGiftPaymentIntentService::newExpiry()`. Cal acreditar `php -l` i PHP/MySQL per considerar-ho verificat, però el defecte era visible al fitxer font.
- Ara el límit de TTL s'aplica a qualsevol caducitat, inclosa la data explícita proporcionada per un client signat; abans aquesta via podia acceptar una data excessivament llunyana.
- Proves afegides: `testExplicitGiftIntentExpiryCannotExceedConfiguredTtl` (422 + rollback sense registres) i `testExplicitGiftIntentExpiryWithinTtlIsStoredAndCanBeReused` (reutilització de la mateixa operació/intenció).
- Les GitHub Actions estan inoperatives. Aquestes correccions estan **implementades a la branca**, però les noves proves **no han estat executades** amb resultat acreditat. Necessitem `php -l`, MySQL 8 aïllat, worker E2E, reintents Redsys i un verificador de preproducció real.
- Per al merge fiscal, segueix pendent la dependència de F-114 (#225), no el semàfor d'Actions.

## 11. Estat

**CODI IMPLEMENTAT EN BRANCA / GATES IMPLEMENTATS / CI REAL PENDENT /
E2E PREPRODUCCIÓ PENDENT.**
