# UC-063 · UML ACTUAL/FINAL per superfície i acció

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-063.** Crear intenció congela dades, però no cobra. Les validacions DS_ORDER, terminal i canal dels productors tenen dependències en PR que no s'integren per documentar-les.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

Referència: main 3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078 · Revisió 2026-10-09.

**Convenció:** ACTUAL_DESENVOLUPAT = estructura vista en main/codi-drive, **no** desplegament acreditat. FINAL = comportament objectiu pendent. No representar com a classes PHP les entitats proposades només en disseny. La fitxa històrica sota documentacio-pendent-validacio és font de contrast, no documentació vigent.

## 1. Catàleg de superfícies

| Superfície | Secció/acció | Estat documental |
| --- | --- | --- |
| original/web/PagamentCursAutomatic.php | mostrar() / __mostrarPagamentTargeta(): import, fraccionat, titular, botó de pagar | ORIGINAL |
| original/web/pagina_efectuar_pagament_automatic.php | Construcció del formulari DS_MERCHANT_* i signatura | ORIGINAL |
| codi-drive/pay-prisma-cat-canvis-verifactu/PagamentCursAutomatic.php | Idèntica família de formularis amb canvis parcials | ACTUAL_DESENVOLUPAT, no es declara desplegat |
| codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php | Valida entorn, mode tall, demana intenció i signa TPV | ACTUAL_DESENVOLUPAT |
| sif/public/api/redsys/course-intent.php | POST signat PAYMENT_CHANNEL, consulta llegat | ACTUAL_DESENVOLUPAT |
| sif/public/api/redsys/intents/create.php | POST signat + rols configurats, crea PACK o intenció genèrica | ACTUAL_DESENVOLUPAT |
| sif/public/api/redsys/group-intent.php | POST signat, gate de cutover i GRUP | ACTUAL_DESENVOLUPAT |
| sif/public/api/redsys/gift-intent.php | POST signat i REGAL | ACTUAL_DESENVOLUPAT |
| sif/public/api/redsys/callback.php | Frontera posterior; fora de l'èxit de creació | Dependent UC-003 |

## 2. Casos d'ús i límit amb UC-003

~~~mermaid
flowchart LR
  Buyer["Comprador o pagador"]
  Staff["Canal servidor ecommerce"]
  SIF["SIF"]
  Bank["Redsys"]
  Buyer --> C["UC-014/015/016/017/019 confirmar compra o deute"]
  C --> F["UC-063 congelar intenció"]
  Staff --> F
  F --> V["Validar origen, quantitat, abonaments, autorització"]
  V --> W["Cercar/reutilitzar o persistir DS_ORDER"]
  W --> SIF
  W --> FORM["Preparar formulari signat Redsys"]
  FORM --> Bank
  Bank -.->|Callback posterior| CB["UC-003/051/052, conciliació, factura i CHARGE"]
  CB --> SIF
~~~

## 3. Classes — ACTUAL_DESENVOLUPAT

Correspondència de noms, dependències i signatures amb fitxers consultats. La classe web SifRedsysCourseIntentClient viu a codi-drive; no es declara dins web/.

~~~mermaid
classDiagram
  direction LR
  class SifRedsysCourseIntentClient {
    +create(idPag, requestedAmount, terminal) array
    -uuidV4() string
  }
  class InternalApiAuthenticator {
    +authenticate(server, rawBody, method, path) array
  }
  class RedsysCoursePaymentIntentService {
    +create(sifDb, legacyDb, input) array
  }
  class RedsysPackPaymentIntentService {
    +create(db, input) array
  }
  class RedsysGroupPaymentIntentService {
    +create(sifDb, legacyDb, input) array
  }
  class RedsysGiftPaymentIntentService {
    +create(sifDb, legacyDb, input) array
  }
  class RedsysPaymentIntentService {
    +create(db, input) array
    -sameIntent(existing, intent) bool
    -canonicalJson(value) string
    -sourceType(value) string
    -dsOrder(value) string
  }
  class RedsysPaymentIntentRepository {
    +findByDsOrder(db, dsOrder, forUpdate) array
    +findByUuid(db, uuid, forUpdate) array
    +insert(db, intent) array
  }
  class RedsysDsOrderGenerator {
    +generate() string
  }
  class LegacyCourseSnapshotRepository {
    +loadCourseContextByIdpag(db, idpag) array
  }
  SifRedsysCourseIntentClient ..> InternalApiAuthenticator : POST HMAC via HTTP
  InternalApiAuthenticator ..> RedsysCoursePaymentIntentService : endpoint course-intent
  RedsysCoursePaymentIntentService --> LegacyCourseSnapshotRepository
  RedsysCoursePaymentIntentService --> RedsysDsOrderGenerator
  RedsysCoursePaymentIntentService --> RedsysPaymentIntentService
  RedsysPackPaymentIntentService --> RedsysPaymentIntentService
  RedsysGroupPaymentIntentService --> RedsysDsOrderGenerator
  RedsysGroupPaymentIntentService --> RedsysPaymentIntentService
  RedsysGiftPaymentIntentService --> RedsysPaymentIntentService
  RedsysPaymentIntentService --> RedsysPaymentIntentRepository
~~~

**Límit important:** no s'ha comprovat que la classe RedsysPaymentIntentService cridi PayloadIdempotencyValidatorInterface. El servei ja fa comparació semàntica de snapshot via sameIntent(); NO inventar columna PAYLOAD_HASH.

## 4. Seqüència ACTUAL_DESENVOLUPAT — CURS / pantalla abans de Redsys

~~~mermaid
sequenceDiagram
  autonumber
  actor U as Pagador
  participant P as pagina_efectuar_pagament_automatic.php
  participant C as SifRedsysCourseIntentClient
  participant A as /api/redsys/course-intent.php
  participant AU as InternalApiAuthenticator
  participant CS as RedsysCoursePaymentIntentService
  participant L as LegacyCourseSnapshotRepository
  participant I as RedsysPaymentIntentService
  participant R as RedsysPaymentIntentRepository
  participant DB as BD SIF
  participant TPV as Redsys
  U->>P: Confirmar curs / import fraccionat
  alt Cutover no habilitat
    P->>P: Flux legacy sense intenció SIF
  else Cutover habilitat
    P->>P: Validar URL, host i credencials
    P->>C: create(idpag, amount, terminal)
    C->>A: POST HMAC signat
    A->>AU: authenticate(POST, path, body)
    AU-->>A: Actor amb PAYMENT_CHANNEL
    A->>CS: create(sifDb, legacyDb, idpag, terminal...)
    CS->>L: loadCourseContextByIdpag()
    L-->>CS: Estat inscripció i preu
    CS->>CS: Verificar pendent, fraccions i modalitat descompte
    CS->>I: create(ds_order, source, amount, snapshot)
    I->>R: findByDsOrder(ds_order)
    alt Mateixa ordre, dades equivalents
      R-->>I: UUID existent
      I-->>CS: idempotency_reused
    else Ordre diferent o absència
      I->>R: insert(snapshot, PENDING)
      R->>DB: INSERT redsys_payment_intent
      I-->>CS: UUID i PENDING
    end
    CS-->>A: Intenció validada
    A-->>C: JSON
    C-->>P: ds_order, amount, terminal
    P->>P: Preparar DS_MERCHANT_*; signar V2
    P-->>U: Formulari cap al TPV
    U->>TPV: Enviar dades signades
  end
  Note over I,DB: Cap CHARGE ni factura confirmada en aquesta seqüència
~~~

## 5. Seqüència ACTUAL_DESENVOLUPAT — PACK, GRUP i REGAL

~~~mermaid
sequenceDiagram
  autonumber
  actor U as Pagador
  participant W as Adaptador web per canal [no validat E2E]
  participant API as API interna SIF
  participant H as InternalApiAuthenticator
  participant S as Orquestrador PACK/GRUP/REGAL
  participant I as RedsysPaymentIntentService
  participant R as RedsysPaymentIntentRepository
  participant DB as BD SIF
  U->>W: Confirmar pack/grup/regal
  W->>API: POST signat amb dades de canal
  API->>H: authenticate()
  H-->>API: Actor/rol
  alt PACK
    API->>S: RedsysPackPaymentIntentService::create
    S->>S: Validar snapshot pack i etapa comercial
  else GRUP
    API->>S: RedsysGroupPaymentIntentService::create
    S->>S: Llegat + pending + cobertura de grup
  else REGAL
    API->>S: RedsysGiftPaymentIntentService::create
    S->>S: Context de regal i estat pendent
  end
  S->>I: create(ds_order, source, amount, snapshot)
  I->>R: findByDsOrder / insert
  R->>DB: SELECT / INSERT PENDING
  I-->>S: UUID, estat, camps econòmics
  S-->>API: Resultat
  API-->>W: JSON
  W-->>U: Continuar a TPV [prova del canal pendent]
~~~

El mateix diagrama agrupa el contracte de serveis, no afirma que una sola pantalla resolgui les tres variants. Cal verificar els adaptadors finals independents.

## 6. Activitat ACTUAL_DESENVOLUPAT — validació, idempotència i error

~~~mermaid
flowchart TD
  A(["Petició de nova intenció"]) --> B{"POST i HMAC correctes?"}
  B -- No --> X["Rebuig d'autenticació"]
  B -- Sí --> C{"Rol/canal autoritzat?"}
  C -- No --> F["403 Forbidden"]
  C -- Sí --> D{"Origen i snapshot vàlids?"}
  D -- No --> V["Error de validació/conflicte"]
  D -- Sí --> E["Normalitzar import, tipus i DS_ORDER"]
  E --> G["Cercar per DS_ORDER"]
  G --> H{"Ja existeix?"}
  H -- Sí --> J{"sameIntent equivalent?"}
  J -- Sí --> K["Reusar UUID existent"]
  J -- No --> L["Conflicte sense modificar intent"]
  H -- No --> M["INSERT PENDING"]
  M --> N{"INSERT correcte?"}
  N -- Sí --> O["Retornar UUID i dades mínimes"]
  N -- No --> Q["Error BD / possible col·lisió concurrent: NO VERIFICAT"]
  K --> O
  O --> T(["Ecommerce pot preparar el TPV"])
  X --> Z(["Fi"])
  F --> Z
  V --> Z
  L --> Z
  Q --> Z
~~~

## 7. Classes i seqüència FINAL — objectius, NO implementació acreditada

~~~mermaid
classDiagram
  direction LR
  class CheckoutAuthorizationBoundary {
    <<OBJECTIU>>
    +assertBuyerScope(context, source) void
  }
  class CommercialEligibilityGuard {
    <<OBJECTIU>>
    +assertPayable(source, balance, invoiceCoverage) void
  }
  class CheckoutIntentOrchestrator {
    <<OBJECTIU>>
    +prepareSourceSpecificIntent(context) array
  }
  class RedsysPaymentIntentService {
    <<EXISTENT; necessita prova concurrent>>
    +create(db, input) array
  }
  class IntentConcurrencyRecovery {
    <<OBJECTIU; NO IMPLEMENTAT>>
    +resolveDuplicateOrderAfterInsert(db, input) array
  }
  class SignedMerchantFormBuilder {
    <<CAPA EXISTENT en còpia web; FUTURA centralització>>
    +buildForFrozenIntent(intent, config) array
  }
  class RedsysPaymentIntentRepository {
    <<EXISTENT>>
    +findByDsOrder(db, dsOrder, forUpdate) array
    +insert(db, intent) array
  }
  CheckoutIntentOrchestrator --> CheckoutAuthorizationBoundary
  CheckoutIntentOrchestrator --> CommercialEligibilityGuard
  CheckoutIntentOrchestrator --> RedsysPaymentIntentService
  CheckoutIntentOrchestrator --> SignedMerchantFormBuilder
  RedsysPaymentIntentService --> RedsysPaymentIntentRepository
  RedsysPaymentIntentService ..> IntentConcurrencyRecovery : requerit, pendent
~~~

~~~mermaid
sequenceDiagram
  autonumber
  actor U as Pagador
  participant W as web/ checkout segur [FINAL]
  participant G as Guards comercials i autorització [OBJECTIU]
  participant S as SIF intenció compartida
  participant DB as BD SIF
  participant V as Signador formulari Redsys
  U->>W: Enviar pagament amb context verificable
  W->>G: Verificar titular/reserva, sessió i anti-CSRF si escau
  G->>G: Deute, factura existent, vigència, imports i permisos
  alt No pagable, factura coberta o dades alterades
    G-->>W: Rebuig tipificat sense TPV
  else Pagable
    W->>S: Crear o reusar intenció amb snapshot autoritatiu
    S->>DB: SELECT/INSERT amb control de concurrència
    alt Duplicat simultani
      DB-->>S: Clau única DS_ORDER
      S->>DB: Rellegir vista actual i comparar payload [PENDENT]
    end
    S-->>W: UUID / DS_ORDER / import / terminal
    W->>V: Signar només camps derivats d'intenció vigent
    V-->>W: Formulari signat
    W-->>U: Continuar al TPV
  end
  Note over U,DB: Factura, cobrament, retorn i callback són passos separats
~~~

## 8. Activitats FINAL — pantalla CURS i variants PACK/GRUP/REGAL

~~~mermaid
flowchart TD
  A(["Comprador arriba a pàgina d'import"]) --> B["Mostrar deute i possibilitat de pagar"]
  B --> C{"Acció pagar confirmada?"}
  C -- No --> END(["Sense efecte econòmic"])
  C -- Sí --> D["Verificació servidora identitat i permisos"]
  D --> E{"Origen?"}
  E -- CURS/USOC --> FC["Rellegir inscripció + descompte + factura prèvia"]
  E -- PACK --> FP["Rellegir components i reserva del pack"]
  E -- GRUP --> FG["Rellegir grup, participants i pagaments"]
  E -- REGAL --> FR["Rellegir regal, titular i no pagat"]
  FC --> G["Congelar fotografia i saldo pagable"]
  FP --> G
  FG --> G
  FR --> G
  G --> H{"Disponible i no cobert?"}
  H -- No --> HOLD["Bloqueig/conciliació/secretaria"]
  H -- Sí --> I["Crear/reusar intenció SIF amb DS_ORDER"]
  I --> J{"Resposta coherent?"}
  J -- No --> HOLD
  J -- Sí --> K["Construir formulari segons import i terminal SIF"]
  K --> L{"Firma i configuració Redsys correctes?"}
  L -- No --> HOLD
  L -- Sí --> M["Presentar enviament TPV"]
  M --> N(["UC-003 posterior, no cobrat encara"])
  HOLD --> END
~~~

## 9. Estats de la intenció i integració posterior

~~~mermaid
stateDiagram-v2
  [*] --> PENDING: INSERT redsys_payment_intent
  PENDING --> PENDING: Reintent idèntic amb DS_ORDER
  PENDING --> PendingReview: Fallada/abandonament sense notificació [operativa]
  PENDING --> CallbackReceived: Redsys envia callback [UC-003]
  CallbackReceived --> Validated: Signatura, import i terminal acceptats [UC-003]
  CallbackReceived --> Anomaly: Signatura o payload invàlid [UC-051]
  Validated --> Processed: Worker i cobrament posterior [UC-003/002]
  Validated --> Anomaly: Conciliació fallida
  PendingReview --> Anomaly: Anomalia detectada
  note right of PENDING
    Únic estat de creació afirmat aquí;
    PendingReview, CallbackReceived, Validated,
    Processed i Anomaly són estats de
    procés, no necessàriament valors SQL
    de redsys_payment_intent.
  end note
~~~

## 10. Components i dades

~~~mermaid
flowchart LR
  WEB["Pantalles web / pagament per canal"]
  CLIENT["Clients SIF interns amb HMAC"]
  API["/api/redsys/{course-intent,group-intent,gift-intent,intents/create}"]
  SERVICE["Orquestradors + RedsysPaymentIntentService"]
  INTENT[("redsys_payment_intent; UNIQUE DS_ORDER; SNAPSHOT_JSON")]
  COMM[("Operació comercial i línies")]
  REDSYS["TPV extern Redsys"]
  CALLBACK["callback / queue / worker [UC-003]"]
  PAY[("payment_transaction / payment_allocation [posterior]")]
  WEB --> CLIENT --> API --> SERVICE
  SERVICE --> INTENT
  SERVICE --> COMM
  WEB --> REDSYS
  REDSYS -. "Resposta asíncrona" .-> CALLBACK
  CALLBACK --> PAY
  CALLBACK --> INTENT
~~~

## 11. Validació de diagrames

**Contrastat estàticament:** classes i mètodes etiquetats ACTUAL, endpoints, recerca/INSERT i camp DS_ORDER amb SHA detallats a 01-fitxa-inventari-tracabilitat.md.

**NO VERIFICAT:** producció; flux browser-to-SIF de PACK/GRUP/REGAL; proves concurrents; equivalència de dades runtime; event final Redsys; totes les classes marcades OBJECTIU.

**No donar per VALIDAT com a E2E:** aquests UML són traçables al codi visible però no substitueixen el banc de proves ni les evidències funcionals.
