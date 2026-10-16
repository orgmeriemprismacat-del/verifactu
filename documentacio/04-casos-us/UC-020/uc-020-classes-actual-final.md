# UC-020 — Diagrames de classes ACTUAL i FINAL

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-020.** Elegibilitat Alumne PrisMa i oferta congelada són anteriors al cobrament. El fallback després de denegar un altre descompte té PR oberta i no es pot donar per integrat.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Data d'auditoria:** 30/09/2026 · revalidació 06/10/2026  
**Abast:** aplicació del descompte «Alumne PrisMa» en alta web, P05 intranet, preparació de pagament i facturació SIF posterior. Revalidat contra `main` i reconciliat el 06/10/2026.  
**Regla d'evidència:** ACTUAL = executable llegat inspeccionat. FINAL = codi existent a la branca quan s'indica `IMPLEMENTAT`; `PENDENT` quan encara falta integració runtime.

## 1. Classes/components ACTUALS

```mermaid
classDiagram
direction LR

class MostrarInscripcionsJS {
  <<JS legacy>>
  +calcularPreu()
  +calcularPreuSenseCodiPromo()
  +enviarInscripcio()
  tipusPreuAplicat
  preuCurs
  preuInscripcio
}

class CalcularPreuPHP {
  <<PHP legacy>>
  +consulta preu
  +consulta descomptes
  +inclou buscarAlumnePrisMa
  +retorna TIPUS|PREU|MISSATGE
}

class BuscarAlumnePrisMaPHP {
  <<PHP legacy>>
  +consulta inscripcions per DNI
  +retorna boolea alumnePrisma
}

class EnviarInscripcioPHP {
  <<PHP legacy hardenitzat>>
  +rep valors comercials proposats pel client
  +revalida AP server-side si TIPUS_DESC=1
  +deriva TIPUS_CURS de servidor
  +substitueix preu AP per tarifa servidor
  +insereix inscripcio
}

class LegacyDiscountValidationLookup {
  <<PHP legacy hardenitzat>>
  +enrollment(idInsc) array
  +isUsoc(idInsc) bool
}

class IntranetDiscountValidation {
  <<Intranet PHP legacy>>
  +sendMsgValidatCurosDescomptes(idInsc,verificat) string
}

class InscripcionsLegacy {
  <<table>>
  ID
  DNI
  A_PAGAR
  PAGAMENT
  GENERAT
  IDPAG
  FACTURA_RELACIONADA
  TIPUS_DESC
  VALID_DESC
}

MostrarInscripcionsJS --> CalcularPreuPHP : AJAX preview
CalcularPreuPHP --> BuscarAlumnePrisMaPHP : TIPUS=1
BuscarAlumnePrisMaPHP --> InscripcionsLegacy : historial
MostrarInscripcionsJS --> EnviarInscripcioPHP : confirma valors client
EnviarInscripcioPHP --> InscripcionsLegacy : INSERT
LegacyDiscountValidationLookup --> InscripcionsLegacy : llegir TIPUS_DESC/VALID_DESC
IntranetDiscountValidation --> InscripcionsLegacy : persistir resolució P05
```

### Riscos ACTUALS revalidats

- el navegador manté import i tipus de descompte com a globals i encara els envia al backend;
- per a `TIPUS_DESC=1`, `enviarInscripcio.php` ja no els tracta com a autoritat: rellegeix historial, `TIPUS_CURS`, tarifa base i tarifa AP, i conserva el preu servidor fins a l'INSERT;
- la drecera de `FACTURA_RELACIONADA != NULL` era una fotografia històrica i s'ha eliminat del preview amb UC020-98;
- el preview continua reduint l'evidència a un booleà i no conserva la inscripció concreta que acredita el dret;
- preview i confirmació continuen sense compartir una oferta servidor immutable/`offer_id`; aquesta és una migració transversal pendent.

## 2. Classes FINAL — estat executable a la branca de tancament

```mermaid
classDiagram
direction LR

class PrismaStudentDiscountPolicy {
  <<IMPLEMENTAT>>
  +RULE_VERSION ALUMNE_PRISMA_WEB_LEGACY_V2
  +evaluate(history) array
}

class LegacyPrismaStudentHistoryRepository {
  <<IMPLEMENTAT>>
  +findByDocument(db,document,excludeEnrollmentId,evaluationAt) array
}

class DiscountDecisionService {
  <<PENDENT TRANSVERSAL>>
  +evaluate(type,context) DiscountDecision
}

class DiscountValidationRepository {
  <<IMPLEMENTAT>>
  +append(decision) uuid
}

class CommercialOperationRepository {
  <<IMPLEMENTAT>>
  +stage(operation) uuid
  +attachIntent(operation,intent)
}

class CourseIntentSnapshotValidator {
  <<IMPLEMENTAT>>
  +validate(snapshot,idpag,sourceId,expectedAmount) void
}

class RedsysPaymentIntentService {
  <<IMPLEMENTAT>>
  +create(db,input) array
}

class RedsysPaymentIntentRepository {
  <<IMPLEMENTAT>>
  +findByDsOrder(db,dsOrder,forUpdate) array
  +insert(db,intent) array
}

class PaymentLinkService {
  <<IMPLEMENTAT INFRA>>
  +issue(input) array
  +resolve(token,accessedAt) array
  -assertPayableOperation(operation) void
}

class RedsysCourseInvoiceService {
  <<IMPLEMENTAT>>
  +issueFromIntentSnapshot(db,dsOrder,snapshot) array
}

class LegacyCourseInvoicePayloadBuilder {
  <<IMPLEMENTAT>>
  +build(snapshot) array
}

class InvoiceService {
  <<IMPLEMENTAT>>
  +issueInvoice(payload) array
}

LegacyPrismaStudentHistoryRepository --> PrismaStudentDiscountPolicy : fets legacy
PrismaStudentDiscountPolicy --> DiscountDecisionService : decisio normalitzada
DiscountDecisionService --> DiscountValidationRepository : regla/evidencia
DiscountDecisionService --> CommercialOperationRepository : oferta comercial
CommercialOperationRepository --> PaymentLinkService : BILLABLE + estat pagable
CommercialOperationRepository --> RedsysPaymentIntentService : snapshot pagable
RedsysPaymentIntentService --> CourseIntentSnapshotValidator : SOURCE_TYPE=CURS
RedsysPaymentIntentService --> RedsysPaymentIntentRepository : persistencia
RedsysCourseInvoiceService --> LegacyCourseInvoicePayloadBuilder : snapshot congelat
RedsysCourseInvoiceService --> InvoiceService : factura + cobrament
```

## 3. Responsabilitats

| Component | Responsabilitat | Estat |
| --- | --- | --- |
| `LegacyPrismaStudentHistoryRepository` | Recuperar fets d'historial sense decidir la política | IMPLEMENTAT |
| `PrismaStudentDiscountPolicy` | Reproduir explícitament la regla web legacy sota versió `ALUMNE_PRISMA_WEB_LEGACY_V2` | IMPLEMENTAT |
| `DiscountDecisionService` | Motor comú transversal per UC-020/020a/020b/020c/020d | PENDENT TRANSVERSAL; UC-020 ja usa `PrismaStudentDiscountPolicy` |
| `discount_validation` | Persistència de regla/evidència | IMPLEMENTAT via `DiscountValidationRepository` / `CommercialOfferService` / checkout AP |
| `commercial_operation` | Oferta comercial immutable; AP usa `CLASSIFICATION=BILLABLE` i `STATUS=READY_FOR_PAYMENT` abans de crear la intenció | IMPLEMENTAT via `CommercialOperationRepository` / `CommercialOfferService` / checkout AP |
| `CourseIntentSnapshotValidator` | Blindar coherència CURS abans del TPV | IMPLEMENTAT |
| `RedsysPaymentIntentService` | Crear/reutilitzar intenció | IMPLEMENTAT |
| `PaymentLinkService` | Emetre/resoldre token opac i bloquejar operacions no `BILLABLE` o fora de `READY_FOR_PAYMENT/PAYMENT_PENDING` | IMPLEMENTAT INFRA; ADOPCIÓ CANÒNICA UC-020 PENDENT |
| `LegacyCourseInvoicePayloadBuilder` | Transformar snapshot en payload fiscal | IMPLEMENTAT |

## 4. Límits de la policy legacy

La policy implementada materialitza les decisions UC20-DEC-001…006 sota la versió explícita de compatibilitat `ALUMNE_PRISMA_WEB_LEGACY_V2`: pagament positiu acredita, `GENERAT=1` acredita, factura només emesa/no cobrada no acredita i la matrícula actual no s'autoacredita. Qualsevol canvi futur s'ha de publicar amb una nova `RULE_VERSION`.

## 5. Traçabilitat

- [Fitxa UC-020](uc-020.md)
- [UML integrat](uc-020-aplicar-alumne-prisma.md)
- [Seqüències ACTUAL/FINAL](uc-020-sequencies-actual-final.md)
- [Activitats ACTUAL/FINAL](uc-020-activitats-pagines-actual-final.md)
- [Auditoria i traçabilitat](uc-020-auditoria-tracabilitat-2026-09-29.md)
- [Evidència CI 03/10/2026](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020-evidencia-ci-2026-10-03.md)

## 6. Reconciliació 02/10/2026

- `PrismaStudentCourseCheckoutService` és codi SIF implementat i és consumit pel **pont candidat** via `course-intent`; el desplegament del pont a `pay.prisma.cat` no està acreditat pel repositori.
- Aquesta revisió fa que l'orquestrador reutilitzi `CommercialOperationRepository` i `DiscountValidationRepository` dins de la seva transacció.
- `DiscountDecisionService` continua sent una abstracció transversal possible; no bloqueja UC-020 perquè la policy específica ja existeix i està versionada.
- `PaymentLinkService` és infraestructura implementada però encara no és la ruta canònica del pagament AP actiu.


## 7. Reconciliació final de classes — 02/10/2026

- `CommercialOperationPartyRepository` torna a formar part del checkout UC-020.
- `CommercialOperationRepository` concentra també l'actualització d'estat.
- `RedsysPaymentIntentRepository` resol intencions per UUID per validar reintents.
- `LegacyPrismaStudentHistoryRepository` aplica exclusió de matrícula actual i tall temporal.
- `PrismaStudentCourseCheckoutService` conserva `OperationalEventRepository` de #112 i elimina SQL directe que ja havia estat encapsulat a #110.


## 8. Revalidació de classes — 03/10/2026

No apareix cap classe UC-020 principal absent. El `main` nou amplia sobretot el tall Redsys compartit (cutover, callback, worker, factura, sincronització llegada i notificació), sense canviar la responsabilitat de `PrismaStudentDiscountPolicy`, `LegacyPrismaStudentHistoryRepository`, `LegacyPrismaStudentPriceSnapshotResolver` ni `PrismaStudentCourseCheckoutService`.

La nova prova `LegacyPrismaStudentEnrollmentAuthorityBoundaryTest` protegeix la frontera llegada d'alta: després de fixar `$preuDescompte = (float) $preuApServidor`, cap reassignació des del valor client pot aparèixer abans de l'INSERT, i `TIPUS_CURS` ha de provenir de `informacio` abans del branch que pot forçar preu zero.


## 9. Reconciliació de model comercial — continuació 03/10/2026

El checkout AP crea `commercial_operation.CLASSIFICATION=BILLABLE` i `STATUS=READY_FOR_PAYMENT`, i després passa a `INTENT_CREATED` en vincular la intenció. `PaymentLinkService` valida també classificació i estat comercial a emissió i resolució. Això implementa el guard de pagabilitat de la infraestructura; la substitució efectiva de les rutes llegades P03/P04 pel `payment_link` continua pendent.


## 10. Revalidació FINAL de classes — 04/10/2026

La revisió de PR #158 ha detectat una millora útil però no integrable en bloc. El FINAL canònic manté els guards de #112 i afegeix repositoris/validacions de reintent:

```mermaid
classDiagram
direction LR
class PrismaStudentCourseCheckoutService {
  <<IMPLEMENTAT>>
  +stageAndCreateIntent(...)
  -ensureParticipant(...)
  -ensureOperationLine(...)
}
class LegacyPrismaStudentHistoryRepository {
  <<IMPLEMENTAT>>
  +findByDocument(db,document,excludeEnrollmentId,evaluationAt)
}
class CommercialOperationRepository {
  <<IMPLEMENTAT>>
}
class CommercialOperationPartyRepository {
  <<IMPLEMENTAT>>
  +findByOperationAndRole(...)
  +insert(...)
}
class CommercialOperationLineRepository {
  <<IMPLEMENTAT 04/10>>
  +findByOperationAndOrder(...)
  +insert(...)
}
class DiscountValidationRepository {
  <<IMPLEMENTAT>>
}
class RedsysPaymentIntentRepository {
  <<IMPLEMENTAT>>
}
PrismaStudentCourseCheckoutService --> LegacyPrismaStudentHistoryRepository
PrismaStudentCourseCheckoutService --> CommercialOperationRepository
PrismaStudentCourseCheckoutService --> CommercialOperationPartyRepository
PrismaStudentCourseCheckoutService --> CommercialOperationLineRepository
PrismaStudentCourseCheckoutService --> DiscountValidationRepository
PrismaStudentCourseCheckoutService --> RedsysPaymentIntentRepository
```

**Invariant nou:** una operació idempotent UC-020 no es pot reutilitzar si el participant congelat divergeix. També es rebutgen múltiples participants amb rol `PARTICIPANT` o línies duplicades amb el mateix `ORDRE` dins d'aquest flux.


## 11. Límits de desplegament — 04/10/2026

Les classes SIF FINAL existeixen i el pont candidat les orquestra, però `web-actual` encara no conté `SifRedsysCourseIntentClient`. Per tant, **IMPLEMENTAT** descriu codi disponible al SIF/pont; no equival a **DESPLEGAT**.

### 1.1. P05 — classes reals de la frontera ACTUAL

L'endpoint `ajax/alumnes/sendMsgValidatCurosDescomptes.php` és procedimental i, per tant, no es força dins del diagrama de classes. Orquestra `LegacyDiscountValidationLookup` i `Intranet::sendMsgValidatCurosDescomptes()` després de validar sessió, permís, CSRF i requestId. Des del 06/10, el lookup també permet el guard de resolució ja persistent (`ALREADY_APPLIED`/409). La serialització atòmica multioperador continua pendent.
