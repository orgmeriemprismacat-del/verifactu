# UC-001 · F-121 · coverage comercial compartit pels canals manuals — 2026-10-08

## 1. Objectiu

Els circuits manuals CURS, PACK, GRUP i REGAL podien arribar a `InvoiceService`
sense `commercial_operation`, de manera que F-114 no tenia una identitat comercial
autoritzativa abans de reservar numeració fiscal.

La correcció no crea un model manual paral·lel. Els quatre canals reutilitzen les
**mateixes identitats comercials que Redsys**.

Això és necessari perquè la mateixa obligació no pugui facturar-se una vegada per
WEB/Redsys i una segona vegada per INTRANET amb una clau fiscal diferent.

## 2. Principi transversal

```text
mateix fet comercial
  -> mateixa SOURCE_TYPE + SOURCE_ID comercial
  -> mateix scope F-114
  -> com a màxim una cobertura fiscal per aquell fet
```

El canal (`WEB`, `REDSYS`, `INTRANET`) és metadada de l'origen, no forma part
de la identitat comercial.

## 3. CURS manual

Reutilitza `CoursePaymentCommercialStager`.

Identitat:

```text
CURS_PAYMENT
ID_INSC + IDPAG + PAID_BEFORE
```

Aquesta és la mateixa identitat de F-116.

Flux:

1. es recarrega inscripció i curs des de legacy;
2. es construeix el payload fiscal manual;
3. es deriva l'estat autoritatiu `PAGAMENT` previ;
4. es stageja `CURS_PAYMENT` amb `source_channel=INTRANET`;
5. s'injecten `uuid_operation` i `uuid_operation_line`;
6. `InvoiceService` aplica F-114 abans de numerar;
7. el cobrament manual queda com a payment inicial.

Una matrícula fraccionada pot generar diverses factures legítimes si `PAID_BEFORE`
ha avançat. Dues claus de factura diferents sobre el mateix estat comercial no poden
generar dues cobertures.

## 4. PACK manual

Reutilitza `PackPaymentCommercialStager`.

Identitat:

```text
PACK_PAYMENT
IDPAG + ID_PACK
```

El billing no es pren del navegador. El payload fiscal el deriva de les inscripcions
legacy i el servei el passa al stager.

El stager crea/reutilitza:

- PAYER;
- una `commercial_operation_line` per component;
- UUID de línia per ordinal.

Cada UUID de línia comercial es materialitza després a la seva `factura_linia`.

El builder manual continua exigint que el cobrament cobreixi el total del PACK.

## 5. GRUP manual

Reutilitza `GroupInvoiceCommercialStager`.

Identitat:

```text
GRUP_INVOICE + IDPAG
```

Aquesta és la mateixa obligació fiscal de F-118.

El stager pot detectar que l'operació ja està vinculada a una factura:

- reintent exacte de la factura manual;
- o factura UC-004 compatible emesa abans del cobrament.

En aquest cas `ManualGroupInvoiceService` **no torna a cridar `InvoiceService`**.
Registra/reutilitza el cobrament via `PaymentService` contra la factura existent.

Resultat:

- una factura de grup;
- N línies;
- múltiples cobraments possibles;
- cap segon número fiscal per un nou canal de cobrament.

## 6. REGAL manual

Reutilitza `GiftPurchaseCommercialStager`.

Identitat:

```text
GIFT|PURCHASE|REGAL:<gift_id>
SOURCE_TYPE = REGAL
```

Abans d'emetre:

1. es stageja la compra amb `source_channel=INTRANET`;
2. el payload rep `uuid_operation` i `uuid_operation_line`;
3. F-114 protegeix la factura;
4. després del cobrament, `GiftEntitlementIssuerService` finalitza **la mateixa**
   operació i crea/reutilitza l'entitlement;
5. `commercial_entitlement.ORIGIN_UUID_OPERATION` apunta a la compra facturada.

## 7. Reintents manuals

Els stagers CURS/PACK/REGAL accepten `allowAlreadyInvoiced=true` exclusivament
perquè el servei manual pugui reconstruir la mateixa operació en un retry.

Això no desactiva F-114:

- mateixa clau de factura + mateix payload -> `InvoiceService` entra primer pel
  reús idempotent;
- clau de factura diferent + mateixa operació coberta -> F-114 retorna conflicte
  abans de numerar.

GRUP resol el cas d'operació ja coberta via `PaymentService`, perquè la seva
semàntica és una factura única amb cobraments posteriors.

## 8. Fencing cross-channel

CURS, PACK i REGAL retornen conflicte si l'operació ja té `UUID_INTENT` Redsys.

Això evita que una persona operadora emeti manualment mentre un checkout Redsys
del mateix fet comercial és en vol.

Cal reconciliar primer l'intent/callback.

GRUP té una semàntica diferent: l'operació de factura és estable per IDPAG i els
intents de cobrament són esdeveniments separats per `PAID_BEFORE`. F-118 +
`PaymentRepository` impedeixen doble factura i sobreassignació econòmica.

## 9. Gates de preproducció

Els quatre preflights manuals exigeixen ara:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line`;
- `operation_line_invoice_link`;
- el stager corresponent.

REGAL exigeix, a més:

- `commercial_entitlement`;
- `commercial_entitlement_event`.

El `go-no-go-preproduction.php` inclou els stagers dins dels circuits:

- `manual_course_circuit_present`;
- `manual_pack_circuit_present`;
- `manual_group_circuit_present`;
- `manual_gift_circuit_present`.

## 10. Proves

Els tests de servei manuals exigeixen ara:

- factura i cobrament;
- reintent exacte;
- una operació comercial;
- `operation_line_invoice_link`:
  - CURS: 1;
  - PACK: 2 al fixture;
  - GRUP: 2 al fixture;
  - REGAL: 1;
- REGAL conserva una única operació `GIFT_PURCHASE` i entitlement actiu.

Els tests de preflight CURS/PACK/GRUP/REGAL exigeixen les taules i stagers
comercials.

## 11. Fora d'abast

Aquest tall no acredita encara:

- la substitució definitiva del GET legacy de la pantalla `Passar pagaments`;
- autorització/CSRF i adaptador UI final d'aquella pantalla;
- conciliació bancària transversal UC-22/23/56/105;
- transferència multifactura;
- E2E de preproducció real.

Aquests punts són d'integració de canal i conciliació econòmica; ja no són un buit
de coverage fiscal del core manual.

## 12. Estat

**IMPLEMENTAT A LA CANDIDATA #229.**

**CI REAL / E2E PREPRODUCCIÓ: PENDENT**, perquè els workflows actuals del repositori
continuen retornant jobs sense steps executables (`steps=null`).
