# UC-03 · Processar un cobrament Redsys asíncron — fitxa i UML integrats

**Estat revalidat 08/10/2026:** reconciliat sobre el `main` actual. Callback, cua, worker, cinc handlers, fencing obligatori, contracte de resultat complet, reutilització de factura UC-004 per CURS, guard fail-closed UC-004 per PACK/GRUP/USOC, mutex `invoice_origin_guard`, asset JS candidat, health de cua, plantilles `systemd` i runbook de cutover formen part del paquet de lliurament. CURS, PACK, GRUP, REGAL i USOC_ALUMNE tenen com a autoritat de processament la intenció amb `SNAPSHOT_JSON`; els scripts auxiliars de preproducció han quedat alineats amb aquest mateix model. El workflow dedicat `UC-003 Redsys async checks` i les suites compartides s'activen, però els jobs acaben abans de qualsevol step amb `runner_id=0` i `steps=[]`; per tant la verificació CI executable i la preproducció/cutover Redsys real continuen pendents.

**Paquet detallat revalidat 08/10:** [classes ACTUAL/FINAL](uc-003-classes-actual-final.md) · [seqüències ACTUAL/FINAL](uc-003-sequencies-actual-final.md) · [activitats per superfície](uc-003-activitats-actual-final.md) · [inventari PHP/JS](uc-003-inventari-codi-php-js-actual-final-2026-10-03.md) · [auditoria i traçabilitat](uc-003-auditoria-tracabilitat-2026-10-03.md) · [runbook preproducció/worker/cutover](uc-003-runbook-preproduccio-worker-cutover.md).

## 1. Fitxa de cas d'ús

| Camp | Regla/acció específica |
| --- | --- |
| Actor iniciador | Redsys, com a sistema extern que envia la notificació HTTP; després, `RedsysCallbackWorker` com a actor automàtic. |
| Precondició de negoci | Existeix una intenció de pagament `redsys_payment_intent` amb `DS_ORDER`, import, divisa, terminal, tipus d'origen i snapshot del moment pre-TPV. |
| Precondició de seguretat | `RedsysSignatureValidator` verifica la signatura de `Ds_MerchantParameters`; si falla, el callback és rebutjat abans d'entrar a `receiveCallback()`. |
| Dades comprovades al callback | `ds_order`, `amount`, `response_code`, `currency`, `terminal`; s'exigeix coincidència d'import, divisa i terminal amb la intenció trobada per `DS_ORDER`. |
| Autorització de la notificació | El servei només encua quan el codi de resposta és numèric i comprès entre 0 i 99, amb estat `VALIDATED`. Altrament desa la notificació en estat `ERROR` i no crea job. |
| Postcondició inicial | Persistència de la notificació i, si és autoritzada, job a `redsys_callback_queue`; **no es crea cap factura durant la petició HTTP del callback**. |
| Postcondició asíncrona | El worker reclama el job, selecciona el handler segons `SOURCE_TYPE`, utilitza `SNAPSHOT_JSON`, invoca la generació fiscal/econòmica del SIF i marca `PROCESSED`, `RETRY` o `INCIDENT`. |

### 1.1. Flux principal, separat per responsabilitats

**Fase A · Abans del TPV (UC-63, condició de UC-03).** `RedsysPaymentIntentService::create()` valida `ds_order`, `source_type` (`CURS`, `PACK`, `GRUP`, `REGAL`, `USOC_ALUMNE`), import positiu, divisa, terminal, identificador d'origen i snapshot no buit; insereix o reutilitza la intenció quan `DS_ORDER` i dades coincideixen. Una mateixa ordre amb dades diferents produeix conflicte.

**Fase B · Recepció HTTP.**

1. `sif/public/api/redsys/callback.php` inicialitza el validador de signatura i `RedsysCallbackService`, verifica `$_POST` i lliura el payload validat.
2. El servei inicia una transacció; cerca i bloqueja la intenció per `DS_ORDER` i verifica import, divisa i terminal.
3. Classifica la resposta com a `VALIDATED` o `ERROR`; `RedsysNotificationRepository::recordReceived()` crea la notificació o reconeix el duplicat exacte.
4. Si és `VALIDATED`, `RedsysCallbackQueueRepository::enqueue()` crea o reutilitza el job associat a la notificació. Confirma la transacció i retorna `status`, `duplicate`, `queue_status` i `uuid_job` si n'hi ha.
5. La resposta HTTP **no espera el processament de factura i pagament**.

**Fase C · Execució asíncrona.**

6. `RedsysCallbackWorker::runOne()` recupera locks caducats i reclama un job amb estat `QUEUED` o `RETRY`, disponible segons `AVAILABLE_AT`. El repositori bloqueja el registre i passa l'estat a `PROCESSING`, incrementant `ATTEMPTS`.
7. `RedsysCallbackDispatcher` llegeix `SOURCE_TYPE` i `SNAPSHOT_JSON` i invoca el handler implementat de curs, pack, grup, regal o USOC. CURS resol primer una possible cobertura UC-004 i registra el CHARGE sobre la factura existent; sense cobertura emet protegint l'origen. PACK, GRUP i USOC_ALUMNE també passen pel guard UC-004 i fallen tancat si alguna relació `INSCRIPCIO` ja està coberta. REGAL no aplica aquest guard perquè el seu origen és `REGAL`.
8. Si el processament retorna resultat, la cua marca `PROCESSED`, conserva `RESULT_JSON`, `UUID_FACTURA` i `UUID_PAYMENT`.
9. Davant error funcional `409`/`422` o intents exhaurits, la cua marca `INCIDENT` i obre una incidència; altrament programa `RETRY` segons el retard definit al worker.

### 1.2. Alternatives i límits verificats

| Escenari | Comportament del codi consultat |
| --- | --- |
| Signatura incorrecta | `RedsysSignatureValidator` rebutja el callback abans que el servei creï notificació o job en aquest camí. |
| Ordre desconeguda | El servei rebutja una notificació sense intenció preexistent. |
| Import, divisa o terminal diferents | Error de validació abans de registrar la notificació. |
| Resposta no autoritzada | Es guarda amb estat `ERROR` i no s'encua cap feina fiscal. |
| Callback duplicat exacte per `DS_ORDER` | El repositori retorna `duplicate=true` i la notificació existent; un encolat repetit reutilitza el job corresponent. |
| Callback contradictori pel mateix `DS_ORDER` | El repositori retorna conflicte 409; el servei desfà la transacció i intenta obrir una incidència `REDSYS_CALLBACK` abans de propagar l'error. |
| Job sense handler admès o snapshot invàlid | El despatxador retorna error funcional; el worker el deriva a incidència. |
| Error transitori del worker | `RETRY` amb esperes de 1, 5, 15 o 60 minuts en funció de l'intent, segons el codi. |
| Job bloquejat més de 15 minuts | `recoverStaleLocks()` el torna a posar en `RETRY`; la idempotència d'emissió i pagament és essencial si l'execució anterior ja havia fet commits. |
| Límits pendents | CI executable del SHA actual, preproducció Redsys real, evidència de worker/timer instal·lat, drain/cutover i decisió de negoci sobre reutilització d'una factura UC-004 multiorigen per PACK/GRUP/USOC. |

**Dades afectades:** `redsys_payment_intent` (precondició), `redsys_notifications`, `redsys_callback_queue`, `errors_verifactu` o taules utilitzades pel repositori d'incidències segons l'esquema real, i, un cop executat el handler, `factura`, `factura_linia`, `factura_registres`, `fiscal_queue`, `payment_transaction`, `payment_allocation` i relacions d'origen.

**Proves al SHA actual, però no executades per Actions:** flux asíncron, doble claim, callback/dedupe, worker/fencing, factura UC-004 CURS, guard multivariant, asset JS, health de cua, previews/processadors per snapshot i handlers específics. Hi ha evidència històrica parcial al PR #156, però no substitueix la reexecució del SHA de lliurament.

### 1.3. Revisió: recepció, cobrament i atribució a participants — PARCIALMENT IMPLEMENTAT

El callback validat i l'encuat **no** són encara un assentament de diners per inscripció. El cobrament es materialitza quan el handler crea/reutilitza `UUID_PAYMENT` i `UUID_FACTURA`.

El repositori conté atribució quantitativa explícita per:
- **CURS:** `CourseEnrollmentFundAllocationService` → `enrollment_fund_movement`, idempotent per `DS_ORDER + ID_INSC`;
- **PACK:** `PackEnrollmentFundAllocationService`, amb suma exacta dels items i una assignació per inscripció.

Per tant, la frase antiga "el nou ledger és disseny pendent" ja no és correcta per CURS/PACK. GRUP, REGAL i USOC_ALUMNE tenen efectes específics diferents i s'han de verificar segons el seu contracte; no es declara una assignació equivalent si el handler no la implementa. Una repetició de callback/worker ha de reutilitzar tant el cobrament com les atribucions disponibles.

[Model de moviments per inscripció](00-revisio-moviments-inscripcions.md).

### 1.4. El callback antic, la factura ja emesa i la sincronització acadèmica — contrast amb el xat original

**C-LEGACY — recorregut antic acreditat.** `realitzaPagamentAutomatic.php` rebia `Ds_MerchantParameters` i `Ds_Signature`, cercava la inscripció per `IDPAG`, creava una factura local `A{any}/{ordre}` amb `NUM_COMANDA=Ds_Order`, actualitzava `inscripcions.PAGAMENT`, `DATA PAG`, `FACTURA_RELACIONADA` i `FRACCIO`, i enviava correus de confirmació. El projecte indica que la signatura es calculava, però cal **verificar que el codi productiu la comparés abans de modificar BD**; no donar per segura la ruta antiga perquè en contingués el càlcul. El callback final del SIF valida signatura i ordre, persisteix notificació i encua, **sense generar numeració a l'endpoint HTTP**.

**C-FACTURA — deute facturat abans de Redsys.** Per CURS, `RedsysCourseInvoiceService::issueFromIntentSnapshot()` passa primer per `RedsysCoveredInvoicePaymentService`. Si `invoice_before_payment_coverage` resol una única factura UC-004 compatible, el resolver bloqueja `invoice_origin_guard`, cobertura, factura i línia dins la mateixa transacció i `PaymentService::registerPaymentInTransaction()` crea/reutilitza el CHARGE sobre el `UUID_FACTURA` existent, inclosos parcials. Sense cobertura, `InvoiceService::issueInvoiceRespectingBeforePaymentCoverage()` revalida abans d'emetre. PACK, GRUP i USOC_ALUMNE no reutilitzen encara una factura UC-004 multiorigen, però ja fallen tancat davant qualsevol cobertura per evitar doble emissió. REGAL té origen propi. Resta verificar-ho al CI executable i a preproducció real.

**C-FONS — estat del pagament vs estat de matrícula.** Una notificació autoritzada pot precedir a l'emissió pel worker; el resultat `VALIDATED` no equival encara a `UUID_FACTURA` ni a accés acadèmic. Quan el SIF confirma, l'adaptador sincronitza `PAGAMENT`, `DATA PAG`, `FRACCIO` i relacions del llegat **com a resum**, i tracta la concessió d'accés com a fase independent. Una fallada d'aquesta sincronització **no** reobre la venda fiscal ni autoritza un segon CHARGE. El correu de factura/PDF/QR s'envia quan el document corresponent està disponible i el receptor és autoritzat; si hi ha incidència documental, comunicar l'estat sense prometre un document encara inexistent.

**C-ESTAT CANVIAT — callback després de baixa/curs modificat.** El snapshot fiscal original roman intacte, però abans d'executar els efectes acadèmics del cobrament cal consultar si la inscripció continua vigent, ha canviat de curs, està cancel·lada o ha estat assumida per una factura de grup. Si el banc ja ha ingressat els diners, preservar `DS_ORDER` i `UUID_PAYMENT` i classificar-ne la destinació/retorn o incidència (UC-51/71/72); no reactivar la matrícula ni assignar-los automàticament al curs antic.

### 1.5. Proves d'integració específiques pendents (no executades)

| ID | Escenari | Evidència esperada |
| --- | --- | --- |
| RC-03-01 | Callback correcte per venda sense factura | Un CHARGE i una factura SIF, cap numeració fiscal al callback HTTP antic. |
| RC-03-02 | Callback per factura prèvia existent | Un CHARGE sobre el UUID_FACTURA anterior, sense una segona factura. |
| RC-03-03 | Doble callback mateixa DS_ORDER | Un moviment extern i una emissió/assignacions internes idempotents. |
| RC-03-04 | Callback denegat i després acceptat amb IDPAG compartit però ordres diferents | Només CHARGE de l'intent acceptat. |
| RC-03-05 | Commit fiscal correcte, sincronització acadèmica o PDF fallits | UUIDs conservats, incidència/reintent de fase, cap nova emissió fiscal. |
| RC-03-06 | Callback confirmat després de baixa o canvi de curs | Cap alta acadèmica automàtica sobre estat obsolet; cobrament reconciliat. |


### 1.6. Integració de la proposta v2: validar notificació i deduplicar efectes en fases diferents

El document Redsys v2 dibuixa RedsysCallbackController::handleNotification() com si calculés/validés un hash igual al de la intenció pre-TPV i, **en la mateixa petició HTTP**, registrés un pagament, marqués la intenció COMPLETADA i emetés factura abans de retornar 200. **Aquest no és el recorregut executable de main**. L'endpoint callback.php utilitza RedsysSignatureValidator per verificar la signatura entrant i invoca RedsysCallbackService; receiveAuthorizedCallback() comprova intenció per DS_ORDER, import, divisa i terminal, desa redsys_notifications i encola el job de resposta autoritzada en una transacció local. **No** crida PaymentService ni InvoiceService, no canvia l'estat de la intenció a COMPLETADA i no espera el worker per respondre.

RedsysSignatureValidator genera payload_hash = SHA-256 dels bytes Ds_MerchantParameters **de la notificació entrant**, que RedsysNotificationRepository utilitza per contrastar una repetició del mateix DS_ORDER juntament amb import, codi de resposta, moneda, terminal i versió de signatura. No és el hash immutable de la intenció/compra UC-63; les peticions tenen continguts diferents i una comparació de hash complet entre les dues donaria un desacord legítim. PayloadIdempotencyValidatorInterface de main **no es crida** al servei de callback. El duplicat signat equivalent reutilitza notificació/job; el contradictori origina conflicte i el servei intenta obrir incidència. Un retorn HTTP correcte acredita recepció/encuat, no pagament/alta fiscal completats.

El worker `RedsysCallbackWorker::runOne()` reclama el job i el dispatcher tria el handler. Per CURS, el handler pot reutilitzar una factura UC-004 existent i invocar `PaymentService`; sense cobertura emet via `InvoiceService`. La idempotència de factura i payment continua sent específica de cada petició i no substitueix la validació de saldo, cobertura, ordre o propietat del job.

| Prova pendent v2 | Evidència exigible |
| --- | --- |
| RV2-03-01 | Recepció signada VALIDATED: una notificació/job, zero factura o CHARGE abans d'executar el worker. |
| RV2-03-02 | Mateix DS_ORDER i callback exacte repetit: una notificació i un job; el worker no duplica moviment ni factura. |
| RV2-03-03 | Callback de mateixa intenció amb Ds_Response diferent: conflicte de notificació, no forçar coincidència amb hash del formulari inicial ni deduir frau només del desacord de payloads diferents. |
| RV2-03-04 | PaymentService/InvoiceService amb mateixa clau i payload diferent: conflicte semàntic del seu propi hash de petició, no comparació del callback amb UC-63. |
| RV2-03-05 | Duplicat HTTP mentre el job està QUEUED/PROCESSING: resposta d'encuat sense declarar pagament ni factura confirmats. |

## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Redsys" as R
actor "Worker SIF" as W
rectangle "SIF PrisMa" {
  usecase "UC-03\nProcessar cobrament\nRedsys asíncron" as U3
  usecase "Validar signatura\ni intenció" as V
  usecase "Registrar notificació\ni encuar" as E
  usecase "Processar snapshot\ni emetre factura/pagament" as P
  usecase "UC-51\nTractar callback anòmal" as U51
  usecase "UC-52\nOperar cua i reintents" as U52
  usecase "UC-01\nEmetre factura" as U1
}
R --> U3
W --> U52
U3 ..> V : <<include>>
U3 ..> E : <<include>>
U52 ..> P : <<include>>
P ..> U1 : <<include>>
U51 ..> U3 : <<extend>>
@enduml
```

### Vista Mermaid del circuit asíncron general

```mermaid
flowchart LR
  a_0["Redsys"]
  a_1["Worker SIF"]
  subgraph SIF_BOUNDARY["SIF PrisMa"]
    u_0(["UC-03<br/>Processar cobrament<br/>Redsys asíncron"])
    u_1(["Validar signatura<br/>i intenció"])
    u_2(["Registrar notificació<br/>i encuar"])
    u_3(["Processar snapshot<br/>i emetre factura/pagament"])
    u_4(["UC-51<br/>Tractar callback anòmal"])
    u_5(["UC-52<br/>Operar cua i reintents"])
    u_6(["UC-01<br/>Emetre factura"])
  end
  a_0 --> u_0
  a_1 --> u_5
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_5 -.->|include| u_3
  u_3 -.->|include| u_6
  u_4 -.->|extend| u_0
```

La frontera HTTP/worker apareix explícita al diagrama de seqüència: aquest diagrama de casos d'ús mostra l'abast funcional conjunt, **no** que el callback emeti immediatament.

## 3. Subdiagrama de classes del circuit Redsys

```mermaid
classDiagram
direction LR
class RedsysSignatureValidator {
 +decodeAndVerify(request,context) array
}
class PayloadIdempotencyValidatorInterface {
 <<PHP main; factures/pagaments, NO callback>>
 +calculateHash(payload) string
 +assertMatches(payload,storedHash) void
}
class PayloadIdempotencyValidator {
 <<PHP main>>
 +calculateHash(payload) string
 +assertMatches(payload,storedHash) void
}
PayloadIdempotencyValidator ..|> PayloadIdempotencyValidatorInterface

class RedsysCallbackService {
 +receiveCallback(db,payload,signatureValid) array
 +receiveAuthorizedCallback(db,signedData) array
}
class RedsysPaymentIntentRepository {
 +findByDsOrder(db,dsOrder,forUpdate) array
}
class RedsysNotificationRepository {
 +recordReceived(db,dsOrder,idpag,amount,response,valid,payload,status) array
}
class RedsysCallbackQueueRepository {
 +enqueue(db,notificationId,uuidIntent) array
 +claimNext(db,workerId,now) array
 +markProcessed(db,id,result,now,workerId) void
 +markRetry(db,id,availableAt,error,workerId) void
 +markIncident(db,id,error,workerId) void
 +recoverStaleLocks(db,now) int
}
class RedsysCallbackWorker {
 +runOne(db,workerId,now) array
}
class RedsysJobProcessor {
 <<interface>>
 +process(db,job) array
}
class RedsysCallbackDispatcher {
 +process(db,job) array
}
class RedsysIntentHandler {
 <<interface>>
 +sourceType() string
 +issueFromIntentSnapshot(db,dsOrder,snapshot) array
}
class RedsysCourseInvoiceService
class RedsysPackInvoiceService
class RedsysGroupInvoiceService
class RedsysGiftInvoiceService
class RedsysUsocInvoiceService
class InvoiceService {
 +issueInvoice(payload) array
}
class IncidentRepository
RedsysCallbackService --> RedsysPaymentIntentRepository : valida intenció
RedsysCallbackService --> RedsysNotificationRepository : persisteix notificació
RedsysCallbackService --> RedsysCallbackQueueRepository : encua
RedsysCallbackService --> IncidentRepository : obre incidència
RedsysCallbackWorker --> RedsysCallbackQueueRepository : reclama/actualitza
RedsysCallbackWorker --> RedsysJobProcessor : executa
RedsysCallbackWorker --> IncidentRepository : errors
RedsysCallbackDispatcher ..|> RedsysJobProcessor
RedsysCallbackDispatcher --> RedsysIntentHandler : selecciona per origen
RedsysCourseInvoiceService ..|> RedsysIntentHandler
RedsysPackInvoiceService ..|> RedsysIntentHandler
RedsysGroupInvoiceService ..|> RedsysIntentHandler
RedsysGiftInvoiceService ..|> RedsysIntentHandler
RedsysUsocInvoiceService ..|> RedsysIntentHandler
RedsysCourseInvoiceService --> InvoiceService
InvoiceService --> PayloadIdempotencyValidatorInterface : reús de petició fiscal [main]

RedsysPackInvoiceService --> InvoiceService
RedsysGroupInvoiceService --> InvoiceService
RedsysGiftInvoiceService --> InvoiceService
RedsysUsocInvoiceService --> InvoiceService
```

**Precisió:** `callback.php` és un script/endpoint, no una classe PHP. La creació de la intenció (`RedsysPaymentIntentService`) és UC-63, una operació anterior que no s'ha d'ocultar dins la recepció.

## 4. Diagrama de seqüència A — notificació HTTP i encuat

```mermaid
sequenceDiagram
autonumber
actor R as Redsys
participant EP as callback.php [endpoint]
participant Sig as RedsysSignatureValidator
participant CS as RedsysCallbackService
participant IR as RedsysPaymentIntentRepository
participant NR as RedsysNotificationRepository
participant Q as RedsysCallbackQueueRepository
participant DB as BD SIF
Note over EP,Q: payload_hash entrant prové dels Ds_MerchantParameters del callback, NO del snapshot/intent original
R->>EP: POST paràmetres i signatura
EP->>Sig: decodeAndVerify(POST)
alt Signatura no vàlida
 Sig--xEP: Error de verificació
 EP-->>R: Resposta d'error
else Signatura vàlida
 Sig-->>EP: Payload verificat
 EP->>CS: receiveCallback(db,payload,true)
 CS->>DB: BEGIN
 CS->>IR: findByDsOrder(dsOrder,true)
 IR->>DB: SELECT intenció FOR UPDATE
 alt Intenció absent o import/divisa/terminal incompatibles
  CS->>DB: ROLLBACK
  CS--xEP: Error
 else Intenció coherent
  CS->>NR: recordReceived(...)
  NR->>DB: INSERT o cerca duplicat per DS_ORDER
  alt Resposta autoritzada VALIDATED
   CS->>Q: enqueue(notificationId,uuidIntent)
   Q->>DB: INSERT job QUEUED o reutilitza existent
  else Resposta no autoritzada ERROR
   Note over CS,DB: Desada sense job fiscal
  end
  CS->>DB: COMMIT
  CS-->>EP: status, duplicate, queue_status, uuid_job
  EP-->>R: Resposta HTTP
 end
end
Note over EP,DB: Cap factura es crea durant la recepció HTTP
Note over CS,Q: PayloadIdempotencyValidatorInterface NO participa en la recepció HTTP; deduplicació de notificació per DS_ORDER i camps/hash entrants
```

**Excepció separada:** si arriba una notificació contradictòria pel mateix `DS_ORDER`, es desfà la transacció; el servei intenta obrir una incidència i retorna conflicte. No s'ha dibuixat com a simple duplicat correcte.

## 5. Diagrama de seqüència B — consum asíncron del job

```mermaid
sequenceDiagram
autonumber
actor Scheduler as Llançador de worker
participant W as RedsysCallbackWorker
participant Q as RedsysCallbackQueueRepository
participant D as RedsysCallbackDispatcher
participant H as RedsysIntentHandler específic
participant IS as InvoiceService
participant Inc as IncidentRepository
participant DB as BD SIF
Scheduler->>W: runOne(db,workerId,now)
W->>Q: recoverStaleLocks(now)
W->>Q: claimNext(workerId,now)
Q->>DB: SELECT job FOR UPDATE i UPDATE PROCESSING
alt No hi ha job disponible
 Q-->>W: null
 W-->>Scheduler: null
else Job reclamat
 Q-->>W: job amb SOURCE_TYPE i SNAPSHOT_JSON
 W->>D: process(db,job)
 D->>D: Seleccionar handler i decodificar snapshot
 alt Handler vàlid i processament correcte
  D->>H: issueFromIntentSnapshot(db,dsOrder,snapshot)
  H->>IS: issueInvoice(payload + payment)
  IS->>DB: COMMIT factura, registre fiscal i pagament
  IS-->>H: UUID factura i pagament
  H-->>D: resultat
  D-->>W: resultat
  W->>Q: markProcessed(id,result,now,workerId)
  Q->>DB: UPDATE job PROCESSED
  W-->>Scheduler: ok i identificadors
 else Error funcional o transitori
  D--xW: Excepció
  alt Conflicte/validació o intents exhaurits
   W->>Q: markIncident(id,error,workerId)
   W->>Inc: open(REDSYS_CALLBACK,...)
   W-->>Scheduler: INCIDENT
  else Recuperable
   W->>Q: markRetry(id,availableAt,error,workerId)
   W-->>Scheduler: RETRY
  end
 end
end
```

**Observació de fiabilitat:** el resultat fiscal i el marcador `PROCESSED` són operacions separades. Si s'ha confirmat la factura/pagament però falla el canvi d'estat del job, la repetició depèn de la idempotència i dels mecanismes de recuperació, no d'un rollback únic de tot el circuit.

### 5.1. Acció independent: constatar resultat fiscal/econòmic complet — IMPLEMENTAT; EVIDÈNCIA HISTÒRICA + REVALIDACIÓ ACTUAL PENDENT

**Troballa original:** `RedsysCallbackWorker::runOne()` marcava `PROCESSED` davant qualsevol array retornat pel processador, i el repositori permetia `UUID_FACTURA`/`UUID_PAYMENT` nuls. A més, les transicions terminals només comprovaven `STATUS='PROCESSING'`, de manera que un worker caducat podia intentar tancar un job ja reclamat per un altre.

**Correcció aplicada a la branca d'auditoria:**
1. `RedsysCallbackWorker::assertCompletedResult()` exigeix `ok === true`, `uuid_factura` i `uuid_payment` no buits.
2. `markProcessed`, `markRetry` i `markIncident` accepten `workerId`; el camí real del worker exigeix `LOCKED_BY = workerId`.
3. Un conflicte de pèrdua de propietat es propaga i no intenta reclassificar el job del worker nou.
4. S'han afegit proves per resultat incomplet i worker A caducat després del reclaim de B.

```mermaid
sequenceDiagram
autonumber
actor W as Worker vigent
participant H as Dispatcher/handler
participant Q as RedsysCallbackQueueRepository
participant I as IncidentRepository
W->>H: process(job)
H-->>W: result
alt ok=true + UUID_FACTURA + UUID_PAYMENT
 W->>Q: markProcessed(job,result,workerId)
 Q->>Q: UPDATE ... WHERE STATUS=PROCESSING AND LOCKED_BY=workerId
else resultat incomplet/funcional
 W->>Q: markIncident(job,error,workerId)
 W->>I: open incident
end
Note over W,Q: si el lock ja pertany a un altre worker, la transició retorna 409 i no toca el job nou
```

| Prova | Estat a la branca |
| --- | --- |
| RA-03-07 · `ok=true` sense `uuid_payment` | **EVIDÈNCIA HISTÒRICA PR #156; REVALIDACIÓ PR ACTUAL PENDENT** com `testIncompleteSuccessfulResultBecomesIncident` |
| RA-03-08 · payment aliè a factura | encara requereix contrast de relació/ledger més profund; pendent específic |
| RA-03-09 · worker A stale i B reclama | **EVIDÈNCIA HISTÒRICA PR #156; REVALIDACIÓ PR ACTUAL PENDENT** com `testPreviousWorkerCannotFinalizeReclaimedJob` |
| RA-03-10 · factura prèvia amb clau diferent | **IMPLEMENTAT CURS/UC-004 · CI EXECUTABLE PENDENT** amb resolver, `PaymentService` i guard d'origen |

**Límit revalidat:** exigir UUIDs evita un `PROCESSED` buit. CURS té reutilització executable de factura UC-004; PACK/GRUP/USOC tenen protecció fail-closed contra doble emissió però no reutilització funcional multiorigen; REGAL no comparteix origen `INSCRIPCIO`. Encara cal evidència CI/preproducció.

## 6. Traçabilitat i punts pendents

[Fitxa anterior UC-03](../06-fitxes-funcionals/uc-003.md) · [Catàleg d'actors i casos](../04-estat-final/33-casos-us-sif.md) · [Diagrames generals](../04-estat-final/31-diagrames-classes-sif.md) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php) · [RedsysSignatureValidator](../../sif/src/Service/RedsysSignatureValidator.php) · [RedsysNotificationRepository](../../sif/src/Repository/RedsysNotificationRepository.php) · [RedsysCallbackQueueRepository](../../sif/src/Repository/RedsysCallbackQueueRepository.php) · [RedsysCallbackWorker](../../sif/src/Service/RedsysCallbackWorker.php) · [RedsysCallbackDispatcher](../../sif/src/Service/RedsysCallbackDispatcher.php) · [RedsysAsyncFlowTest](../../sif/tests/Integration/RedsysAsyncFlowTest.php).

**Pendent:** executar el CI del SHA real, verificar signatures/notificacions Redsys a preproducció, instal·lar i observar el worker/timer amb el health de cua, executar els casos del runbook, acreditar drain/cutover i conservar l'evidència operativa. La decisió de reutilització UC-004 multiorigen per PACK/GRUP/USOC continua oberta.
