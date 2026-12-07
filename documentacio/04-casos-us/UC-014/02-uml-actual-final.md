# UC-014 · UML auditat: ORIGINAL, desenvolupat MAIN i FINAL objectiu

> **CONTROL DE VIGÈNCIA (17/10/2026):** aquest document és l'auditoria UML del tall `main@a3f576f8cd0b55eb55b566a14543aaab14440860` (09/10). Els apartats «MAIN» i «FINAL» següents reflecteixen **aquell tall històric**, no l'estat de `main` del 17/10. En particular, token WEB, worker amb fencing, liquidació de factura prèvia/rebut mixt i retorn consultable ja tenen peces integrades, i #959 va corregir el formulari de fraccionament. **Per al model vigent, consultar [UML revalidat 17/10](18-uml-vigent-2026-10-17.md)** i la [fitxa funcional](01-fitxa-funcional-vigent-2026-10-17.md). Els diagrames ORIGINAL es conserven per comparació, no descriuen producció comprovada. No s'han renderitzat els diagrames en aquesta revisió.


**Font examinada:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860`; originals `original/web/`, codi SIF `sif/` i PR #227 com a **CANDIDAT NO FUSIONAT**. Els diagrames ORIGINAL representen només el codi original conservat, **mai una afirmació de producció**. Els noms de classes dels diagrames MAIN provenen del codi identificat; les millores pendents de #227 es dibuixen només a FINAL.

## 1. Casos d'ús i actors — abast

```plantuml
@startuml
left to right direction
actor "Alumne / comprador" as A
actor "Redsys" as R
actor "Worker SIF" as W
rectangle "UC-014 CURS ordinari" {
 usecase "P-CUR-01\nConfirmar inscripció" as U1
 usecase "P-CUR-02\nTriar pagament" as U2
 usecase "P-CUR-03\nPreparar TPV" as U3
 usecase "P-CUR-04\nRebre callback" as U4
 usecase "P-CUR-05\nConsultar resultat" as U5
 usecase "P-CUR-06\nProcessar, facturar i conciliar" as U6
}
A --> U1
A --> U2
A --> U3
A --> U5
R --> U4
W --> U6
U3 ..> U2 : <<include>>
U6 ..> U4 : <<include>>
@enduml
```

## 2. Classes ORIGINAL conservades (no certifiquen el desplegament)

```plantuml
@startuml
class PagamentCursAutomatic {
 +mostrar()
 +mostrarPaginaConfirmacio()
}
class pagina_confirmacio_inscripcio_automatic
class pagina_pagament_automatic
class pagina_efectuar_pagament_automatic
class realitzaPagamentAutomatic
database "inscripcions" as Ins
database "factures" as Fac
pagina_confirmacio_inscripcio_automatic --> PagamentCursAutomatic
pagina_pagament_automatic --> PagamentCursAutomatic
pagina_efectuar_pagament_automatic --> realitzaPagamentAutomatic : MerchantURL (notificació)
realitzaPagamentAutomatic --> Ins : UPDATE PAGAMENT / FRACCIO
realitzaPagamentAutomatic --> Fac : INSERT factura llegada
@enduml
```

**Traça ORIGINAL:** `original/web/pagina_efectuar_pagament_automatic.php:112-133`; `original/web/realitzaPagamentAutomatic.php:247-310`. Es tracta de *flux original identificat*, no del runtime vigent.

## 3. Classes DESENVOLUPAT — estat de main

```plantuml
@startuml
class "RedsysCoursePaymentIntentService" as Intent {
 +create(PDO, PDO, input)
}
class "CoursePaymentCommercialStager" as Stage {
 +stage(PDO, context, ...)
 +attachIntent(PDO, uuidOperation, uuidIntent)
}
class "RedsysPaymentIntentService" as BaseIntent {
 +create(PDO, input)
}
class "RedsysCallbackService" as Callback {
 +receiveCallback(PDO, payload, signatureValid)
 +receiveAuthorizedCallback(PDO, signedData)
}
class "RedsysCallbackQueueRepository" as Queue {
 +claimNext(PDO, workerId, now)
 +markProcessed(PDO, id, result, now)
 +markRetry(PDO, id, availableAt, error)
 +markIncident(PDO, id, error)
}
class "RedsysCallbackWorker" as Worker {
 +runOne(PDO, workerId, now)
}
class "RedsysCourseInvoiceService" as Invoice {
 +issueFromValidatedNotification(...)
}
class "CourseEnrollmentFundAllocationService" as Fund
class "CourseLegacyPaymentSyncService" as Legacy
class "CoursePaymentNotificationService" as Outbox
class "RedsysCoursePaymentStatusService" as Status {
 +status(PDO, dsOrder, idpag)
}
Intent --> Stage
Intent --> BaseIntent
Callback --> Queue
Worker --> Queue
Worker ..> Invoice : a través del processor/dispatcher
Invoice --> Fund
Worker ..> Legacy : sincronització post-commit
Worker ..> Outbox : producció durable
Status --> Queue
@enduml
```

**Precisió:** les dependències de `Worker` cap a invoice/sync/outbox són via `RedsysJobProcessor` i el seu processor concret, **no atributs injectats directament al worker** (`RedsysCallbackWorker.php:11-16`). La classe `Queue` de MAIN **no** té fencing per worker/intent.

## 4. Classes FINAL — canvi proposat, encara no incorporat

```plantuml
@startuml
class CourseCheckoutToken <<PR227>> {
 +issue(idpag, inscriptionId)
 +verify(token)
}
class "RedsysCallbackQueueRepository FINAL" as Queue {
 +claimNext(db, workerId, now)
 +markProcessed(db, id, result, now, workerId, claimAttempt)
 +markRetry(db, id, availableAt, error, workerId, claimAttempt)
 +markIncident(db, id, error, workerId, claimAttempt)
}
class "RedsysCallbackWorker FINAL" as Worker {
 +runOne(db, workerId, now)
 -assertCompleteCourseResult(job, result)
 -staleAttemptResult(job)
}
class "RedsysPaymentIntentService" as Intent <<UC063 PR293>>
CourseCheckoutToken ..> Queue : no acoblament; frontera navegador/SIF
Worker --> Queue : fencing LOCKED_BY + ATTEMPTS
Intent ..> Queue : DS_ORDER transversal; no dependència directa
note right of Queue
  PR #227 draft. No donar per
  implementat a main ni verificat.
end note
@enduml
```

La línia de punts a FINAL indica **dependència de governança**, no una crida PHP real: els tokens del navegador i la idempotència UC-063 no depenen directament de la cua. El graf executable s'ha de revalidar quan es portin els candidats al MAIN.

## 5. Seqüència ORIGINAL vs MAIN

```plantuml
@startuml
title ORIGINAL preservat / producció NO VERIFICADA
actor Comprador
participant "Pàgina PHP original" as Web
participant Redsys
participant "realitzaPagamentAutomatic.php" as Callback
database "BD llegada" as DB
Comprador -> Web : seleccionar import i confirmar
Web -> Redsys : formulari i MerchantURL amb query original
Redsys -> Callback : notificació
Callback -> DB : INSERT factures, UPDATE inscripcions
Callback --> Redsys : resultat servidor
Redsys --> Comprador : retorn navegador
@enduml
```

```plantuml
@startuml
title DESENVOLUPAT a MAIN / no equival a runtime
actor Comprador
participant "Ecommerce / pont candidat" as Web
participant "course-intent.php" as Api
participant "RedsysCoursePaymentIntentService" as Intent
participant "CoursePaymentCommercialStager" as Stage
participant Redsys
participant "RedsysCallbackService" as Callback
database "redsys_callback_queue" as Queue
participant "RedsysCallbackWorker" as Worker
participant "InvoiceService / CURS handler" as Fiscal
participant "Sync / outbox" as Sync
Comprador -> Web : pagar curs
Web -> Api : petició interna HMAC; PAYMENT_CHANNEL
Api -> Intent : create()
Intent -> Stage : stage() participant + línia
Intent -> Intent : crear o reutilitzar intent / DS_ORDER
Api --> Web : intenció / import autoritatiu
Web -> Redsys : redirecció
Redsys -> Callback : callback signat
Callback -> Queue : encolar notificació VALIDATED
Worker -> Queue : claimNext()
Worker -> Fiscal : factura / CHARGE
Fiscal --> Worker : UUID_FACTURA + UUID_PAYMENT
Worker -> Sync : atribució, sync, outbox
Worker -> Queue : markProcessed()
Web -> Api : consulta d'estat (endpoint separat)
Api --> Web : PENDING / PROCESSING / REVIEW / CONFIRMED
@enduml
```

La seqüència MAIN és una vista de components i passos, **no** garanteix atomicitat inter-BD ni execució correcta. `RedsysCourseInvoiceService::issueFromValidatedNotification` i `::afterCommittedCourseInvoice` fan part dels efectes; la ruta concreta per tipus de job s'ha de provar en execució.

## 6. Activitats per pàgina/acció — ORIGINAL i FINAL

| ID | Activitat ORIGINAL identificada | Activitat FINAL exigida | Estat |
|---|---|---|---|
| P-CUR-01 A–E | AJAX → inscripció → preu/identitat/opcions → formulari | Resoldre usuari/enllaç, rellegir curs, saldo, permís; no confiar en JS | Validació browser candidata #227 |
| P-CUR-02 A–F | SELECT per IDPAG, calcular pendent, targeta/transferència/fraccionat | Token d'enllaç amb `purpose` i expiració; relectura del saldo | Pendent d'integrar a `web/` |
| P-CUR-03 A–F | Rebre POST, generar ordre, MerchantURL, confirmar/cancel·lar | Verificar token `IDPAG + ID_INSC`, revalidar import, stage+intent i límits de fase | SIF implementat; token candidat #227 |
| P-CUR-04 A–E | Callback llegat escriu factura/pagament a BD | Validar firma/order/amount/currency/terminal/merchant, dedupe, revisar tardanes | SIF desenvolupat; proteccions addicionals #227 |
| P-CUR-05 A–D | Retorn OK/KO + JS presentacional | Consultar SIF; mai `CONFIRMED` només pel retorn | Implementat al `main` |
| P-CUR-06 A–G | No existeix SIF al snapshot original | Intent → callback → worker → factura/CHARGE → assignació → sync/outbox → resultat; fencing | Parcial: falta hardening #227 + proves runtime |

```plantuml
@startuml
title P-CUR-03 FINAL | Confirmació checkout
start
:Rebre POST navegador;
:Verificar token, actor, purpose, expiració;
:Rellegir IDPAG, ID_INSC, CURS i A_PAGAR/PAGAMENT;
if (Permès, pendent i entorn segur?) then (sí)
  if (DRAIN?) then (sí)
    :503; bloquejar nou checkout;
    stop
  endif
  :Crear/reutilitzar operació comercial + participant + línia;
  :Crear/reutilitzar intent SIF idempotent;
  :Redirigir Redsys amb dades signades;
else (no)
  :Rebutjar sense crear efecte fiscal;
endif
stop
@enduml
```

```plantuml
@startuml
title P-CUR-04 i P-CUR-06 FINAL | Callback i worker
start
:Verificar firma Redsys i coherència amb intent;
if (Callback vàlid?) then (sí)
  :Dedupe notificación + registrar;
  if (Tardà/no conciliable?) then (sí)
    :REVIEW + incidència; cap factura ni CHARGE;
    stop
  endif
  :Encolar job;
  :Worker fa claim amb ID + LOCKED_BY + ATTEMPTS;
  :Emetre/reutilitzar factura o registrar CHARGE sobre factura prèvia;
  :EXTERNAL_ALLOCATION + sync llegada + outbox;
  if (UUID_FACTURA i UUID_PAYMENT presents?) then (sí)
    :markProcessed amb fencing de claim;
  else (no)
    :RETRY o INCIDENT / REVIEW;
  endif
else (no)
  :Rebutjar sense efectes;
endif
stop
@enduml
```

## 7. Diagrama d'estats de pagament/retorn (objectiu)

```plantuml
@startuml
[*] --> PENDING
PENDING --> PROCESSING : notificació signada VALIDATED i job
PENDING --> REJECTED : resposta rebutjada
PROCESSING --> CONFIRMED : PROCESSED + dos UUID
PROCESSING --> REVIEW : incidència / job inconsistent
PROCESSING --> PROCESSING : retry idempotent
REVIEW --> PROCESSING : resolució expressa + nou processament
CONFIRMED --> [*]
REJECTED --> [*]
@enduml
```

**Advertiment:** REVIEW per callback tardà i fencing `STALE_ATTEMPT` formen part de l'objectiu/#227, NO de les garanties verificades a MAIN. No s'ha fet render de PlantUML en aquest tall; sintaxi/semàntica visual requereixen validació específica abans d'impressió.
