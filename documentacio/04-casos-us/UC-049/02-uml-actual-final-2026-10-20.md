# UC-049 — UML revalidat sobre el recorregut real (20/10/2026)

**Base:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **NOTA:** els diagrames de «canònic observat» mostren dependències que existeixen al codi. El diagrama «desitjat no integrat» és **requisit pendent**, no una API que es pugui cridar. Les fonts PlantUML històriques continuen a `documentacio-pendent-validacio/07-uml-integrat/uc-049-enviar-factura-document-avis-correu.md`; el seu diagnòstic de falta total de motor queda **SUPERAT PARCIALMENT** per la revisió actual.

## 1. Casos i responsabilitats (no barrejar UC-049 amb UC-058)

```plantuml
@startuml
left to right direction
actor "Procés de cobrament confirmat" as Pago
actor "Secretaria / Gestió autoritzada" as Gestio
actor "Receptor validat" as R
rectangle "UC-049 · Comunicació específica" {
  usecase "Determinar fet i estat real" as Fet
  usecase "Resoldre destinatari concret" as Recep
  usecase "Preparar contingut / document" as Cont
  usecase "Sol·licitar notificació tipificada" as Sol
  usecase "Enviament manual genèric" as Manual
}
rectangle "Dependències existents" {
  usecase "UC-058 · Outbox i intents SMTP" as Outbox
  usecase "UC-055/078 · PDF/QR i custòdia" as PDF
  usecase "UC-080 · Autoritzar lectura PDF" as ACL
}
Pago --> Fet
Fet --> Recep
Recep --> Cont
Cont --> Sol
Sol --> Outbox
Cont ..> PDF : només si requereix PDF
PDF ..> ACL : si la ruta es de descàrrega
Gestio --> Manual
Manual ..> Fet : requerit, NO INTEGRAT
Manual ..> Recep : requerit
Manual ..> Cont : requerit
R --> ACL : consulta amb permisos
note right of Manual
  PENDENT: API/acció de rol, previsualització,
  selecció de contacte fiscal i outbox general.
  No hi ha endpoint UC-049 genèric acreditat.
end note
@enduml
```

## 2. Seqüència de correu de cobrament existent (recorregut tipificat)

```plantuml
@startuml
title UC-049 / UC-058 · CURS vs PACK/GRUP/REGAL, sense barrejar workers
participant "UC productora (CURS, PACK, GRUP, REGAL)" as P
database "SIF: factura / payment_transaction" as SIF
participant "NotificationOutboxRepository" as O
database "notification_outbox / delivery_attempt" as N
participant "CLI CURS o CLI PACK/GRUP/REGAL" as W
participant "Legacy WEB: email / IDPAG" as Web
participant "NotificationMailComposer (PACK/GRUP/REGAL)" as C
database "factura_documents / custòdia" as D
participant "NotificationOutboxDeliveryService" as Delivery
participant "PHPMailer privat" as SMTP
P -> SIF : consultar fet confirmat
P -> O : enqueue(clau, template, recipient hash)
O -> N : INSERT PENDING o reús idempotent
W -> N : llegeix PENDING / estat terminal
alt SENT/SENDING/FAILED/CANCELLED
  W --> W : estat terminal, cap SMTP
else PENDING
  W -> Web : revalida email / pertinença
  alt PACK/GRUP/REGAL
    W -> C : prepare(row, legacy, root privat)
    C -> SIF : valida CHARGE CONFIRMED / DS_ORDER
    opt factura adjuntable en plantilla autoritzada
      C -> D : READY + ruta privada + SHA-256 dels bytes
    end
    C --> W : missatge verificat o WAIT_DOCUMENT
  else CURS
    W -> W : render curs / config + sink DEV
  end
  alt plantilla/destinatari/document no apte
    W --> W : REVIEW_REQUIRED / WAIT_DOCUMENT / FAILED_PRE_SEND
  else enviament real autoritzat
    W -> Delivery : claim() amb FOR UPDATE
    Delivery -> N : SENDING + intent, COMMIT
    Delivery --> W : claim positiu
    W -> SMTP : send() només després de claim
    alt acceptació confirmada i ACK BD possible
      W -> Delivery : complete(true, provider_ref)
      Delivery -> N : SENT + intent i referència
    else timeout/caiguda/ACK perdut
      W --> W : AMBIGUOUS_REVIEW / ACCEPTED_UNRECORDED_REVIEW
      note right : No requeue automàtic d'un SENDING ambigu
    end
  end
end
@enduml
```

**Matís:** en GRUP, el missatge és de **rebut només**; les factures individuals no s'adjunten per defecte. Al `main` fixat existeix una ruta compartida de `UUID_FACTURA` que podria saltar aquesta restricció si el camp arribés no nul. Guard i relectura de ledger **en PR #1017, no main**. Cap test d'exposició de correu real executat.

## 3. Màquina d'estats i recuperació UC-058 (implementació canònica)

```plantuml
@startuml
title Outbox mail · estats persistents independents de l'economia
[*] --> PENDING : enqueue idempotent
PENDING --> PENDING : WAIT_DOCUMENT / NEXT_ATTEMPT_AT
PENDING --> SENDING : claim + delivery_attempt + commit
PENDING --> CANCELLED : cancelPending(raó)
SENDING --> SENT : accepted + complete(true)
SENDING --> FAILED : PRE_SEND_CONFLICT detectat i registrat
SENDING --> SENDING : SMTP timeout / crash / provider incert
FAILED --> PENDING : requeue MANUAL només si pre-SMTP provat
SENDING --> SENT : conciliació MANUAL amb prova del provider
SENT --> [*]
CANCELLED --> [*]
note right of SENT : ACCEPTACIÓ SMTP, no prova de lectura
note right of SENDING : no retry automàtic ni cancel·lació falsa
note right of FAILED : no requeue genèric o cec
@enduml
```

No s'hi representa cap transició que generi `CHARGE`, `REFUND`, `factura_registres`, `ESTAT_AEAT` ni una factura nova: el correu és un efecte posterior independent.

## 4. Descàrrega documental (no equival a enviar adjunts per email)

```plantuml
@startuml
title UC-080 / UC-078 · Consulta autoritzada, separada del SMTP
actor "Actor Intranet amb sessió" as A
participant "Intranet SifInternalDocumentClient" as I
participant "SIF POST /api/documents/download.php" as API
participant "InternalApiAuthenticator" as Auth
participant "InvoiceDocumentAccessService" as Access
participant "DocumentAuthorizationPolicy" as ACL
database "factura_documents + factura + relacions" as DB
participant "PrivateDocumentStore" as Bytes
A -> I : document_id + rol/actor real
I -> API : POST HMAC + request_id
API -> Auth : verifica signatura/replay
Auth --> API : actor HMAC
API -> Access : download(actor, document_id)
Access -> DB : document + factura + relacions
Access -> ACL : canDownload(actor, factura, relacions, document)
alt no autoritzat
  ACL --> Access : false
  Access --> API : FORBIDDEN + traça DENIED
else autoritzat però no READY/ARCHIVED
  Access --> API : UNAVAILABLE + traça FAILED
else autoritzat i bytes físics verificables
  Access -> Bytes : readVerified(path, HASH_FITXER)
  Bytes --> Access : PDF íntegre
  Access --> API : bytes amb traça d'accés
  API --> I : PDF
end
@enduml
```

Per adjuntar un PDF en un missatge SMTP cal una **política de destinatari fiscal del correu**, diferent i no derivable automàticament del permís d'aquest endpoint; mai copiar URLs internes ni paths privats a un email.

## 5. Classes reals (relació funcional, no herència inventada)

```plantuml
@startuml
hide empty members
class NotificationOutboxRepository {
  +enqueue(PDO, array)
  +findByIdempotencyKey(PDO, key)
}
class CoursePaymentNotificationService {
  +enqueue(PDO, DS_ORDER, snapshot, invoice, sync)
}
class PackPaymentNotificationService {
  +enqueueSharedReceipt(PDO, DS_ORDER, snapshot, settled)
}
class GroupPaymentNotificationService {
  +enqueueSharedReceipt(PDO, DS_ORDER, snapshot, settled)
}
class GiftPaymentNotificationService {
  +enqueue(PDO, DS_ORDER, snapshot, invoice, entitlement)
}
class NotificationOutboxDeliveryService {
  +claim(PDO, UUID, channel)
  +cancelPending(PDO, UUID, reason)
  +complete(PDO, UUID, attempt, accepted)
}
class NotificationMailComposer {
  +prepare(PDO, PDO, row, documentRoot)
}
class PrivatePaymentNotificationWorker {
  +runBatch(PDO, PDO, root, limit, sendReal)
  +processOne(PDO, PDO, UUID, root, sendReal)
}
class NotificationPhpMailerTransport {
  +send(message, messageKey)
}
class NotificationPreSendRetryService {
  +requeue(PDO, UUID, operator, reason)
}
class NotificationManualAcceptanceReconciliationService {
  +markAccepted(PDO, UUID, attempt, operator, provider, evidence)
}
CoursePaymentNotificationService --> NotificationOutboxRepository
PackPaymentNotificationService --> NotificationOutboxRepository
GroupPaymentNotificationService --> NotificationOutboxRepository
GiftPaymentNotificationService --> NotificationOutboxRepository
PrivatePaymentNotificationWorker --> NotificationMailComposer
PrivatePaymentNotificationWorker --> NotificationOutboxDeliveryService
PrivatePaymentNotificationWorker --> NotificationPhpMailerTransport
NotificationPreSendRetryService ..> NotificationOutboxDeliveryService : recuperació manual
NotificationManualAcceptanceReconciliationService ..> NotificationOutboxDeliveryService : conciliació manual
note bottom of NotificationMailComposer
  Per GRUP, no adjuntar factura de tercers.
  Guard pendent d'integrar des de PR #1017.
end note
@enduml
```

## 6. Activitat pendent (NO representa codi implementat)

```plantuml
@startuml
start
:Sol·licitud manual d'avís, factura o document;
if (Actor i rol autoritzats?) then (sí)
  :Llegir fet SIF i identitat de factura/pagament;
  if (Fet existent i estat apte?) then (sí)
    :Identificar receptor fiscal / pagador / contacte;
    if (Dret específic a la comunicació?) then (sí)
      :Triar plantilla i política d'adjunt o link;
      if (Document requerit READY, íntegre i autoritzat?) then (sí)
        :Previsualització i confirmació;
        :Enqueue idempotent després del fet;
        :Lliurament a UC-058;
      else (no)
        :PENDING_DOCUMENT o denegació auditable;
      endif
    else (no)
      :403 i auditoria, cap outbox;
    endif
  else (no)
    :409, cap afirmació falsa de pagament;
  endif
else (no)
  :403, sense exposar informació fiscal;
endif
stop
@enduml
```

**PENDENT D'IMPLEMENTAR I DE DECISIÓ FUNCIONAL:** el punt de confirmació manual, categories exactes, permisos, enllaç temporal i proves d'acceptació. No inventar una ruta `POST /api/uc049/send` ni presentar aquesta activitat com a integrada.

Proves en entorn / render PlantUML: **NO EXECUTAT**. Les fonts han estat revalidades manualment contra classes i rutes del SHA indicat, però no s'ha generat ni inspeccionat una renderització gràfica.

## 7. Implementació additiva de la PR #1188 — inspecció sense cap enviament

> **NOU EN BRANCA, NO INTEGRAT A MAIN.** Les seqüències anteriors descriuen el codi canònic de correus automàtics; aquesta peça nova no inicia cap notificació i no tracta una autorització de destinatari com a resolta.

```plantuml
@startuml
title UC-049 · Inspecció privada implementada en PR #1188 (read-only)
actor "Operador CLI DEV/TEST (shell QA)" as O
participant "inspect-uc049-invoice-email.php" as CLI
participant "InternalInvoiceScopeResolver" as Roles
participant "Uc049InvoiceMailInspectionService" as Inspection
database "factura_documents / factura / fact_rels" as SIF
participant "PrivateDocumentStore" as Bytes
participant "Uc049InvoiceEmailPreflight" as Policy
O -> CLI : document-id, actor-id i rol QA
alt flag OFF o entorn no DEV/TEST
  CLI --> O : exit 2, DISABLED (cap DB)
else inspecció habilitada temporalment per QA autoritzada
  CLI -> Roles : resol FULL amb rol configurat
  Roles --> CLI : actor amb invoice_scope INTERNAL_ROLE
  CLI -> Inspection : inspect(actor, document-id)
  Inspection -> Policy : assertInternalFullReader(actor)
  Inspection -> SIF : SELECT document by ID
  Inspection -> SIF : SELECT factura by UUID
  Inspection -> SIF : loadFrozen via InvoiceDocumentSnapshotRepository
  SIF --> Inspection : ALTA immutable hash+snapshot validat
  Inspection -> Inspection : comprova num_visible + billing.email congelat
  Inspection -> SIF : SELECT fact_rels
  Inspection -> Bytes : readVerified(path privat, hash)
  Bytes --> Inspection : bytes verificats o error
  Inspection -> Policy : inspect(actor, factura, rels, document, bytes)
  alt dades o bytes invàlids / àmbit no autoritzat
    Policy --> CLI : 403 / 409 / 422 / 503
    CLI --> O : INSPECTION_FAILED (sense PII)
  else dades tècniques vàlides
    Policy --> Inspection : REQUIRES_REVIEW, send_allowed=false
    Inspection --> CLI : resum no sendable
    CLI --> O : estat/reason/qualificació, sense email ni PDF
  end
end
note bottom
  NO HTTP, NO NotificationOutboxRepository,
  NO claim, NO SMTP, NO pagaments o AEAT.
  L'actor CLI declarat no autentica una sessió HTTP.
end note
@enduml
```

**Estat de classes i proves:** `Uc049InvoiceEmailPreflight` i `Uc049InvoiceMailInspectionService` són nous i **no substitueixen** `NotificationMailComposer` ni `NotificationOutboxDeliveryService`; [proves i SHA](03-prevalidacio-documental-executable-2026-10-20.md). El procés de confirmació/encolat/relliurament manual continua sense implementació funcional aprovable.

## 8. Recurs HTTP nou de previsualització signada (branca #1188, NO activat)

Aquesta és la seqüència **implementada en branca** a `sif/public/api/notifications/uc049-preview.php`, no una ordre per enviar emails. **L'escriptura del journal d'HMAC és preexistent i transversal**; no correspon a un cobrament/factura/outbox nou. El client Intranet encara no està connectat.

```plantuml
@startuml
title UC-049 · POST preview intern signat (NO enviament)
actor "Client intern futur" as Client
participant "Endpoint UC049 PREVIEW" as API
participant "Uc049PreviewRequest" as Input
participant "InternalApiAuthenticator" as HMAC
database "internal_api_request" as Replay
participant "InternalInvoiceScopeResolver" as Scope
participant "Uc049InvoiceMailInspectionService" as Read
participant "InvoiceDocumentSnapshotRepository" as Frozen
participant "PrivateDocumentStore" as PDF
participant "Uc049InvoiceEmailPreflight" as Policy
Client -> API : POST + body document_id + HMAC actor/roles
alt DEV/TEST flag OFF o PRE/PROD
  API --> Client : 503 UNAVAILABLE, sense SQL
else incorrecte method / tipus / mida / JSON
  API --> Client : 405 / 415 / 413 / 422, sense SQL
else petició canònica
  API -> Input : documentId({document_id})
  Input --> API : ID verificat, sense recipient override
  API -> HMAC : validate method,path,bodyHash,actor,roles,request_id
  HMAC -> Replay : claim anti-replay HMAC existent
  HMAC --> API : actor autenticat
  API -> Scope : resolve(actor) FULL / INTERNAL_ROLE
  alt actor no FULL
    Scope --> API : 403
    API --> Client : REVIEW_UNAVAILABLE
  else actor full
    API -> Read : inspect(actor,documentId)
    Read -> Frozen : loadFrozen(ALTA,hash,billing congelat)
    Read -> PDF : readVerified(root,path,hash)
    Read -> Policy : inspect(factura,relacions,PDF)
    Policy --> API : REVIEW_REQUIRED; send_allowed=false
    API --> Client : status, text neutre, sense bytes/email/UUID/hash
  end
end
note right of API
 Cap NotificationOutboxRepository.enqueue,
 cap NotificationOutboxDeliveryService.claim,
 cap SMTP ni pagament, factura o AEAT.
end note
@enduml
```

**Per provar la superfície sense entorns:** `php sif/tests/run-uc049-preview-api-no-db.php` comprova 17 fronteres pre-DB; `php sif/tests/run-uc049-preview-input-pure.php` 27 casos; `node sif/tests/Contract/uc049-preview-api-boundary-no-db.cjs` 20 invariants de font. El camí HMAC/MySQL/PDF físic després del flag està expressament **NO EXECUTAT**. [Dossier 05](05-api-privada-previsualitzacio-2026-10-20.md).

## 9. Auditoria durable de PREVIEW (nova en branca, no integrada)

```plantuml
@startuml
title UC-049 · audit PREVIEW before private PDF bytes (branch #1188)
participant "UC049 signed endpoint" as H
participant "Uc049PreviewAuditService" as A
database "factura_documents" as D
database "fiscal_document_access" as L
participant "Uc049InvoiceMailInspectionService" as R
participant "PrivateDocumentStore" as F

H -> A : inspect(signed FULL actor, documentId)
A -> D : SELECT by document_id
alt missing or inconsistent document FK
  A --> H : 404 / 409, no private PDF accessed
else valid document identity
  A -> L : APPEND PREVIEW REQUESTED + request_id
  alt initial audit fails
    L --> A : INSERT failure
    A --> H : 503, no private read
  else REQUESTED persisted
    A -> R : inspect(actor, documentId)
    R -> R : check frozen ALTA and fiscal recipient snapshot
    R -> F : readVerified(private path, SHA-256)
    alt private preview invalid or reader fails
      R --> A : exception
      A -> L : APPEND PREVIEW DENIED/FAILED
      A --> H : error sanitized
    else technical REVIEW_REQUIRED
      R --> A : no SEND, no OUTBOX, recipient NOT_PROVEN
      A -> L : APPEND PREVIEW ALLOWED (technical only)
      alt terminal audit fails
        A --> H : 503; previous REQUESTED remains ambiguous
      else terminal audit persisted
        A --> H : safe text/status, no PDF/email/token
      end
    end
  end
end
note right of L
Append-only; NOT SMTP SENT,
not a fiscal document delivered.
No automatic retry of ambiguous PREVIEW.
end note
@enduml
```

**Decisió i release:** acció `PREVIEW` encara pendent d'aprovació i MySQL/HTTP reals; cap activació. [Dossier nou](06-auditoria-preview-abans-bytes-2026-10-20.md). L'antic diagrama 8 que llegia bytes sense audit queda **SUPERAT PARCIALMENT** per aquesta seqüència en branca, no pel codi de main.
