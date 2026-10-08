# UC-001 · Matriu de cobertura comercial per caller — 2026-10-08

Aquesta matriu respon una sola pregunta:

> Quan el caller arriba a `InvoiceService`, existeix una `uuid_operation` autoritativa que permet aplicar F-114 abans de numerar?

| Caller / flux | Construeix `commercial_operation` | La intenció queda vinculada | `RedsysInvoicePayloadBuilder` pot propagar `uuid_operation` | Coverage F-114 actual |
| --- | --- | --- | --- | --- |
| Alumne PrisMa / UC-020 curs | **Sí** · `PrismaStudentCourseCheckoutService` | **Sí** · `linkIntent()` | **Sí** | **FORT / EXECUTABLE** |
| Curs Redsys normal | **Sí** · `CoursePaymentCommercialStager` | **Sí** · `RedsysCoursePaymentIntentService` | **Sí**, inclosa línia comercial única | **FORT / EXECUTABLE amb F-114** |
| Pack Redsys | **Sí** · `PackPaymentCommercialStager` | **Sí** · `RedsysPackPaymentIntentService` | **Sí** · `operation.uuid` + línies per ordinal al snapshot | **FORT / EXECUTABLE amb F-114** |
| Grup Redsys | **Sí** · `GroupInvoiceCommercialStager` crea una obligació per `IDPAG` | **Sí per al primer intent**; les fraccions posteriors conserven `operation.uuid` al snapshot | **Sí** · línia comercial per participant; primers callbacks facturen i següents passen a UC-002 | **FORT / EXECUTABLE amb F-114** |
| Regal Redsys | **Sí** · `GiftPurchaseCommercialStager` crea/reutilitza `GIFT_PURCHASE` per `regal.ID` | **Sí** · intent vinculat abans de Redsys | **Sí** · `operation.uuid` + `operation.line_uuid` al snapshot | **FORT / EXECUTABLE amb F-114** |
| USOC alumne Redsys | **Sí** · `UsocCommercialStager::stageStudent()` amb `USOC_ALUMNE` per `ID_INSC+IDPAG` | **Sí si existeix intent** · `attachIntent()` fail-closed | **Sí** · operació + línia comercial única abans d'`InvoiceService` | **FORT / EXECUTABLE amb F-114** · cutover web encara pendent |
| USOC entitat | **Sí** · `UsocCommercialStager::stageEntity()` amb `USOC_ENTITAT` per `ID_INSC+IDPAG+FACT_ALUMNE` | N/A · factura sense cobrament inicial | **Sí** · operació + línia comercial única abans d'`InvoiceService` | **FORT / EXECUTABLE amb F-114** |
| Curs manual | **Sí** · reutilitza `CoursePaymentCommercialStager` amb `CURS_PAYMENT` i `source_channel=INTRANET` | N/A; si hi ha `UUID_INTENT` Redsys -> 409/reconciliació | **Sí** · 1 línia comercial → 1 línia fiscal | **FORT / EXECUTABLE amb F-114** · UI legacy pendent |
| Pack manual | **Sí** · reutilitza `PackPaymentCommercialStager` amb `PACK_PAYMENT` per `IDPAG+PACK` | N/A; intenció Redsys en vol -> 409 | **Sí** · N línies comercials per ordinal | **FORT / EXECUTABLE amb F-114** · UI legacy pendent |
| Grup manual | **Sí** · reutilitza `GroupInvoiceCommercialStager` amb `GRUP_INVOICE+IDPAG` | N/A · si ja hi ha factura, deriva a `PaymentService` | **Sí** · N línies comercials i reutilització UC-004 compatible | **FORT / EXECUTABLE amb F-114** · UI legacy pendent |
| Regal manual | **Sí** · reutilitza `GiftPurchaseCommercialStager` amb `GIFT|PURCHASE|REGAL:<id>` | N/A; intenció Redsys en vol -> 409 | **Sí** · línia comercial + entitlement sobre la mateixa operació | **FORT / EXECUTABLE amb F-114** · UI legacy pendent |
| UC-004 factura abans de cobrar | Té coverage propi per INSCRIPCIO amb `InvoiceBeforePaymentCoverageRepository` | N/A | N/A | **FORT PER UC-004**, independent de F-114 |
| Rectificativa UC-005 | Cobertura per relació fiscal amb factura original; no és una nova obligació comercial equivalent | N/A | N/A | **TRACTAMENT ESPECÍFIC UC-005** |
| Històric UC-011/47/97 | Migració històrica, no emissió nova | N/A | N/A | **FORA D'ABAST F-114** |

## Conclusions

### 1. F-114 no és universal només perquè el core l'implementi

`InvoiceService` pot protegir qualsevol caller que aporti una `uuid_operation`, però no pot inventar una operació comercial autoritativa a partir de `fact_rels` o d'un `IDPAG`.

### 2. La intenció Redsys no equival a una operació comercial

`RedsysPaymentIntentService` crea una intenció amb `SOURCE_TYPE/SOURCE_ID` i snapshot, però això no crea per si mateix una fila a `commercial_operation`.

`RedsysInvoicePayloadBuilder` fa:

```text
DS_ORDER
 -> redsys_payment_intent.UUID_INTENT
 -> CommercialOperationRepository::findByIntentUuid()
 -> uuid_operation només si existeix
```

Per tant, l'absència d'operació es conserva; el builder no en fabrica una.

### 3. Regal té guards útils però diferents

El circuit de regal ja:
- serialitza creació d'intenció;
- rebutja regal ja facturat al llegat;
- rebutja notificació validada prèvia;
- rebutja certes operacions SIF de regal ja pagades.

Això redueix risc de doble cobrament, però no substitueix la traçabilitat universal `commercial_operation -> invoice`.

### 4. UC-004 ja té una protecció pròpia

La factura abans de cobrar no ha d'esperar F-114 per quedar protegida: utilitza `InvoiceBeforePaymentCoverageRepository` i reclama les inscripcions abans de completar l'emissió.

## Treball que correspon als UC de canal/producte

No convé implementar-lo cegament dins UC-001:

1. completar el **cutover web USOC** perquè `entity_amount` i la identitat de la pota alumne quedin congelats abans de Redsys;
2. substituir definitivament l’adaptador legacy de `Passar pagaments` per POST/autorització/CSRF i serveis SIF;
3. completar la conciliació bancària transversal UC-22/23/56/105;
4. completar el cutover web USOC;
5. executar E2E de preproducció i conservar evidències.

## Estat d'UC-001

El core queda preparat per aplicar coverage fort quan el caller aporta identitat comercial autoritativa.

**Pendent transversal fora del core:** completar aquesta identitat als canals que la taula marca com PENDENT.
