# UC-022 — Diagrames de classes/components ACTUAL i FINAL

**Data:** 03/10/2026  
**Regla:** ACTUAL = codi executable inspeccionat. FINAL = arquitectura objectiu; cada peça indica si existeix o és pendent.

## 1. ACTUAL HISTÒRIC — canal intranet llegat

```mermaid
classDiagram
direction LR
class AlumnesPagamentsPage {
  <<PHP legacy>>
  +include comprovarSessio.php
}
class AlumnesPagamentsJS {
  <<JS legacy>>
  +buscar()
  +mostrarModalConfirmacioPagament()
  +aplicarPagament()
  +dataEsValida()
  +suma()
}
class EfectuarPagamentEndpoint {
  <<PHP legacy>>
  +GET id,tipus,pagament,dataPag,banc,obs,numFact,efact
  +session_start()
}
class IntranetLegacy {
  <<PHP legacy>>
  +efectuarPagament(...)
}
AlumnesPagamentsPage --> AlumnesPagamentsJS
AlumnesPagamentsJS --> EfectuarPagamentEndpoint : GET amb efectes
EfectuarPagamentEndpoint --> IntranetLegacy : delega
```

**Riscos verificats:** dades econòmiques enviades pel client, verb GET per mutació, endpoint sense comprovació CSRF específica localitzada i sense adaptador SIF acreditat.

## 2. ACTUAL BASE — nucli SIF inicial (posteriorment connectat pel tall FINAL)

```mermaid
classDiagram
direction LR
class ManualPaymentService {
 +registerByUuid(PDO,uuid,input) array
 +registerByNumVisible(PDO,numVisible,input) array
}
class ManualPaymentInvoiceRepository {
 +findByUuid(PDO,uuid,forUpdate) array?
 +findByNumVisible(PDO,numVisible,forUpdate) array?
}
class ManualPaymentPayloadBuilder {
 +forExistingInvoice(uuid,input) array
}
class PaymentService {
 +registerPayment(payload) array
 -assertSamePayload(payload,existing)
}
class PaymentPayloadValidator {
 +validate(payload) array
}
class PaymentRepository {
 +findByIdempotencyKey(db,key,forUpdate) array?
 +createPayment(db,payload) array
}
class PaymentStatusCalculator {
 +calculate(total,charges,refunds) string
}
ManualPaymentService --> ManualPaymentInvoiceRepository
ManualPaymentService --> ManualPaymentPayloadBuilder
ManualPaymentService --> PaymentService
PaymentService --> PaymentPayloadValidator
PaymentService --> PaymentRepository
PaymentRepository --> PaymentStatusCalculator
```

## 3. FINAL — adaptador autoritzat i identitat bancària

```mermaid
classDiagram
direction LR
class ManualTransferCommandService {
 <<IMPLEMENTAT EN BRANCA>>
 +postRegister(request,user) JsonResponse
}
class InternalApiAuthenticator {
 <<IMPLEMENTAT>>
 +authenticate(server,rawBody,method,path)
}
class ExternalBankReceiptResolver {
 <<POLÍTICA FONT DECIDIDA / IMPORT AUTOMÀTIC PENDENT>>
 +resolve(externalEventId,reference,amount,bank,holder) BankReceipt
}
class ManualPaymentService {
 <<IMPLEMENTAT BASE>>
 +registerByUuid()
 +registerByNumVisible()
}
class MultiInvoiceTransferService {
 <<PENDENT UC-105>>
 +registerOrAllocate(receipt,allocations)
}
class PaymentService {
 <<IMPLEMENTAT>>
 +registerPayment()
}
class PaymentActionAudit {
 <<IMPLEMENTAT>>
 +requested()
 +completed()
 +failed()
}
class ManualTransferLegacyProjectionService {
 <<IMPLEMENTAT EN BRANCA>>
 +project(legacyDb,actor,payload,paymentResult)
}
ManualTransferCommandService --> ManualPaymentService
InternalApiAuthenticator --> ManualTransferCommandService : actor signat + anti-replay
ExternalBankReceiptResolver --> ManualTransferCommandService : import automàtic futur
ManualTransferCommandService --> ManualPaymentService : external_bank_event_id manual verificat
ManualTransferCommandService --> MultiInvoiceTransferService : UC-105 futur
ManualPaymentService --> PaymentService
MultiInvoiceTransferService --> PaymentService
ManualTransferCommandService --> PaymentActionAudit : commit econòmic auditat
ManualTransferCommandService --> ManualTransferLegacyProjectionService : post-commit via endpoint
```

## 4. Invariants FINAL

- cap CHARGE sense prova d'entrada bancària;
- un fet bancari = una identitat externa estable;
- mateixa clau + payload diferent = CONFLICT;
- una entrada multifactura = un `payment_transaction` + N `payment_allocation`;
- sincronització llegada sempre després del commit SIF;
- el navegador no decideix import fiscal/econòmic autoritatiu;
- auditar actor, request/correlation id, factura/es, import, identitat externa i resultat.


**Tall vigent:** endpoint SIF, `ManualTransferCommandService`, caller intranet, CSRF i signatura HMAC estan implementats. La font manual de l'event bancari està definida com l'ID únic de l'extracte/detall/export; només l'import automàtic d'extractes resta pendent.


## Components implementats en la continuació

```mermaid
classDiagram
    class SifPaymentSessionGuard {
      +actor()
      +csrfToken()
      +assertCsrf(token)
    }
    class SifInternalApiClient {
      +post(path,payload,actorId,roles)
    }
    class SifManualTransferGateway {
      +register(...)
    }
    class InternalApiAuthenticator {
      +authenticate(...)
    }
    class ManualTransferCommandService {
      +register(db,actor,payload)
    }
    class PaymentActionGateway {
      +run(context,operation)
    }
    class PaymentService {
      +registerPayment(payload)
      +registerPaymentInTransaction(db,payload)
    }
    class GeneratedInvoiceLegacyPaymentSyncService {
      +sync(sifDb,legacyDb,uuidFactura,numVisible,movementDate)
    }

    SifPaymentSessionGuard --> SifManualTransferGateway : actor + rols, CSRF validat
    SifManualTransferGateway --> SifInternalApiClient
    SifInternalApiClient --> InternalApiAuthenticator : HMAC / anti-replay
    InternalApiAuthenticator --> ManualTransferCommandService
    ManualTransferCommandService --> PaymentActionGateway
    PaymentActionGateway --> PaymentService : transacció compartida
    ManualTransferCommandService --> ManualTransferLegacyProjectionService : endpoint post-commit
    ManualTransferLegacyProjectionService --> GeneratedInvoiceLegacyPaymentSyncService : només inscripcions
```

La notificació de confirmació queda separada de la projecció llegada mitjançant `ManualTransferNotificationService` + `notification_outbox`; resta verificar-ne el delivery real a test/preproducció.


## Auditoria transversal implementada

```mermaid
classDiagram
    class ManualTransferCommandService
    class PaymentActionGateway
    class PaymentActionEventRepository
    class OperationalEventRepository
    class SifAuditEventRepository
    class PaymentService

    ManualTransferCommandService --> PaymentActionGateway
    PaymentActionGateway --> PaymentActionEventRepository : REQUESTED + terminal
    ManualTransferCommandService --> OperationalEventRepository : mateix tx del payment
    ManualTransferCommandService --> SifAuditEventRepository : mateix tx del payment
    ManualTransferCommandService --> PaymentService
```

Els errors previs de permís/validació passen per `PaymentActionGateway::reject()` i queden com `REJECTED` sense obrir mutació de domini.


**Invariant de propietat:** la intranet no projecta cap estat al legacy. El SIF és l'únic propietari de `ManualTransferLegacyProjectionService`, i `GeneratedInvoiceLegacyPaymentSyncService` no executa cap `UPDATE factures`.
