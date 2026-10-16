# UC-03 · Processar un cobrament Redsys asíncron — fitxa i UML integrats

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-003.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-003/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-003/README.md).

El callback valida signatura i coherència amb intenció; persisteix notificació i només encua autorització nova vigent; el worker reclama job, comprova propietat, executa el processor i valida resultat abans de PROCESSED o deriva a RETRY/INCIDENT.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-003 classes · contrast parcial](../../documentacio/04-casos-us/UC-003/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-003/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-003/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-003 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-003/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-003/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-003/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-003 activitats · contrast parcial](../../documentacio/04-casos-us/UC-003/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-003/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-003/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

El callback valida signatura i coherència amb intenció; persisteix notificació i només encua autorització nova vigent; el worker reclama job, comprova propietat, executa el processor i valida resultat abans de PROCESSED o deriva a RETRY/INCIDENT.

**Correspondència amb la fitxa:** `UC03-FLOW-001`, `UC03-COMP-001`, `UC03-FISC-001`, `UC03-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-003.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-003.** Recepció de notificació, execució del worker i resultat econòmic són etapes diferents. Un callback rebut no acredita una factura ni una projecció acadèmica completades.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-003/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Estat:** codi de recepció, cua, worker i despatxador present al repositori consultat; les proves d'integració existeixen però **no s'han executat en aquesta revisió**. La integració productiva de tots els canals i la supervisió operativa continuen subjectes a verificació. **Relacions:** UC-63 (crear intenció pre-TPV), UC-14/15/16/17/19a (tipus de venda), UC-01 (factura), UC-02 (pagament), UC-51 (callbacks anòmals), UC-52 (operar cua), UC-08/81 (incidències). `redsys_callback_queue` i `fiscal_queue` són cues diferents.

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
7. `RedsysCallbackDispatcher` llegeix `SOURCE_TYPE` i `SNAPSHOT_JSON` i invoca el handler implementat de curs, pack, grup, regal o USOC; el flux del curs, per exemple, construeix el payload des del snapshot i la notificació validada i crida `InvoiceService::issueInvoice()` amb cobrament inicial.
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
| Límits pendents | Traçabilitat final d'inscripció i sincronització llegat, proves de producció, controls d'autorització de les operacions posteriors i recuperació d'incidències requereixen evidència addicional. |

**Dades afectades:** `redsys_payment_intent` (precondició), `redsys_notifications`, `redsys_callback_queue`, `errors_verifactu` o taules utilitzades pel repositori d'incidències segons l'esquema real, i, un cop executat el handler, `factura`, `factura_linia`, `factura_registres`, `fiscal_queue`, `payment_transaction`, `payment_allocation` i relacions d'origen.

**Proves localitzades, no executades:** `RedsysAsyncFlowTest::testAuthorizedCallbackIsProcessedAsynchronouslyFromSnapshot` i `testTwoConnectionsCannotClaimSameJob`, a més de proves de callback, worker, despatxador, signatura i handlers específics.

### 1.3. Revisió: recepció, cobrament i atribució a participants — PENDENT

El callback validat i l'encuat **no** són un assentament de diners per inscripció. Quan un handler del worker confirma una factura amb cobrament inicial, ha de conservar `DS_ORDER`, `IDPAG`, `UUID_PAYMENT` i, **per cadascuna de les inscripcions del snapshot**, l'import realment atribuït. El pagament extern és únic; el detall intern pot tenir diverses files per curs, pack, grup o finançament mixt. Una repetició de callback/worker ha de reutilitzar **tant** el cobrament **com** totes les atribucions, sense inserir línies econòmiques noves. El repositori actual crea `payment_allocation` per **factura**, no el registre quantitatiu per participant; la distribució i el control de reintents del nou ledger són **disseny pendent**.

[Model de moviments per inscripció](00-revisio-moviments-inscripcions.md).

### 1.4. El callback antic, la factura ja emesa i la sincronització acadèmica — contrast amb el xat original

**C-LEGACY — recorregut antic acreditat.** `realitzaPagamentAutomatic.php` rebia `Ds_MerchantParameters` i `Ds_Signature`, cercava la inscripció per `IDPAG`, creava una factura local `A{any}/{ordre}` amb `NUM_COMANDA=Ds_Order`, actualitzava `inscripcions.PAGAMENT`, `DATA PAG`, `FACTURA_RELACIONADA` i `FRACCIO`, i enviava correus de confirmació. El projecte indica que la signatura es calculava, però cal **verificar que el codi productiu la comparés abans de modificar BD**; no donar per segura la ruta antiga perquè en contingués el càlcul. El callback final del SIF valida signatura i ordre, persisteix notificació i encua, **sense generar numeració a l'endpoint HTTP**.

**C-FACTURA — deute facturat abans de Redsys.** El contracte llegat exigeix: si ja hi ha una factura fiscal real per la inscripció o factura d'empresa, `registerPayment()` sobre aquesta; només si no hi ha cobertura i la venda és facturable, `issueInvoice()` amb pagament inicial. El handler actual `RedsysCourseInvoiceService::issueFromIntentSnapshot()` construeix payload i crida `InvoiceService::issueInvoice()`; en la ruta consultada **no hi ha un branch acreditat de consulta de factura prèvia per inscripció**. La reutilització per clau Redsys no resol una factura real prèvia emesa amb **una altra** clau. Integrar aquest control abans de posar en producció el circuit de factura prèvia pagada per TPV; si el callback arriba i no es pot determinar una factura única, conservar l'ingrés real i obrir conciliació, no emetre una segona factura alternativa.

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

El worker RedsysCallbackWorker::runOne() reclama el job; RedsysCallbackDispatcher tria el handler de producte i, segons el cas, InvoiceService::issueInvoice() amb pagament inicial crea el resultat fiscal/econòmic. **Aquí** és on InvoiceService i PaymentService de main utilitzen PayloadIdempotencyValidatorInterface per a la petició d'emissió/pagament que els correspon. Aquest hash **no** substitueix la validació del cobrament extern únic, la factura prèvia, la correspondència de UUID_PAYMENT amb la factura ni els controls pendents de propietat del job UC-52.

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
 +markProcessed(db,id,result,now) void
 +markRetry(db,id,availableAt,error) void
 +markIncident(db,id,error) void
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
  W->>Q: markProcessed(id,result,now)
  Q->>DB: UPDATE job PROCESSED
  W-->>Scheduler: ok i identificadors
 else Error funcional o transitori
  D--xW: Excepció
  alt Conflicte/validació o intents exhaurits
   W->>Q: markIncident(id,error)
   W->>Inc: open(REDSYS_CALLBACK,...)
   W-->>Scheduler: INCIDENT
  else Recuperable
   W->>Q: markRetry(id,availableAt,error)
   W-->>Scheduler: RETRY
  end
 end
end
```

**Observació de fiabilitat:** el resultat fiscal i el marcador `PROCESSED` són operacions separades. Si s'ha confirmat la factura/pagament però falla el canvi d'estat del job, la repetició depèn de la idempotència i dels mecanismes de recuperació, no d'un rollback únic de tot el circuit.

### 5.1. Acció independent: constatar que el callback cobrat ha generat un resultat fiscal i econòmic complet — PHP parcial / DISSENY

**Actor/disparador:** després que el handler del worker retorni un array, es vol donar per completat el processament d'un **cobrament TPV validat**. **Precondicions objectiu:** `DS_ORDER` i intenció/notificació verificats; `UUID_FACTURA` real, cobertura i receptor coherents; `UUID_PAYMENT` del moviment `CHARGE` original amb assignació a la factura apropiada; estat de resultat i propietat de l'intent de cua verificats. **Postcondició:** confirmació de la fase fiscal/econòmica o incidència de conciliació; la disponibilitat del PDF, el resultat AEAT i la sincronització de matrícula són fases **independents**.

**Límit de codi comprovat:** `RedsysCallbackWorker::runOne()` considera que el retorn de `RedsysJobProcessor::process()` és suficient per cridar `markProcessed()`. No valida `result['ok']` ni exigeix que existeixin `uuid_factura`/`uuid_payment`. `markProcessed()` accepta `result['uuid_factura'] ?? null` i `result['uuid_payment'] ?? null`. Per tant, `redsys_callback_queue.STATUS=PROCESSED` **no és, per si sol, prova que s'hagi persistit un ingrés atribuït a la factura**; s'ha d'anar a les taules de factura/pagament/assignacions. A més, recuperar un lock de més de 15 minuts no garanteix que hagi mort el primer worker: les marques finals només exigeixen `STATUS=PROCESSING`, sense contrast de `LOCKED_BY` o generació (UC-52).

```plantuml
@startuml
left to right direction
actor "Worker Redsys" as W
actor "Gestió d'incidències" as G
rectangle "SIF PrisMa — UC-03 / COMPROVAR EFECTES" {
 usecase "Comprovar resultat de callback processat" as Check
 usecase "Contrastar factura fiscal i\nDS_ORDER de l'intent" as F
 usecase "Contrastar CHARGE, UUID_PAYMENT\ni assignació real a factura" as P
 usecase "Marcar PROCESSED només amb\nresultat íntegre i token vigent" as Finish
 usecase "UC-52/53\nConciliar efectes incomplets" as Review
}
W --> Check
Check ..> F : <<include>>
Check ..> P : <<include>>
Check ..> Finish : <<include>> [DISSENY]
G --> Review
@enduml
```

### Vista Mermaid de verificació d'efectes del job Redsys

```mermaid
flowchart LR
  a_0["Worker Redsys"]
  a_1["Gestió d'incidències"]
  subgraph SIF_BOUNDARY["SIF PrisMa — UC-03 / COMPROVAR EFECTES"]
    u_0(["Comprovar resultat de callback processat"])
    u_1(["Contrastar factura fiscal i<br/>DS_ORDER de l'intent"])
    u_2(["Contrastar CHARGE, UUID_PAYMENT<br/>i assignació real a factura"])
    u_3(["Marcar PROCESSED només amb<br/>resultat íntegre i token vigent"])
    u_4(["UC-52/53<br/>Conciliar efectes incomplets"])
  end
  a_0 --> u_0
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_0 -.->|include| u_3
  a_1 --> u_4
```

```mermaid
sequenceDiagram
autonumber
actor W as Worker
participant H as RedsysCallbackDispatcher/handler [PHP]
participant V as RedsysJobResultValidator [DISSENY]
participant F as factura + fact_rels + registres [LECTURA]
participant P as payment_transaction/allocation [LECTURA]
participant Q as RedsysCallbackQueueRepository [PHP]
W->>H: process(J amb DS_ORDER validat)
H-->>W: result array
W->>V: verify(J,result,claimToken) [PENDENT]
alt result.ok absent/false o no hi ha factura
 V-->>W: ERROR/RECONCILE; no marcar pagat
else Factura aparentment emesa
 V->>F: Verificar UUID_FACTURA, receptor/cobertura i ordre original
 V->>P: Verificar UUID_PAYMENT, CHARGE i assignacions coherents
 alt Cobrament absent, assignat a altra factura o quantia discrepant
  P-->>V: PAYMENT_MISSING/CONFLICT
  V-->>W: UC-02/56/53, cap PROCESSED econòmic fals
 else Resultat íntegre i propietat del job vigent
  P-->>V: UUID_FACTURA i UUID_PAYMENT verificats
  W->>Q: markProcessed(J,result,temps de finalització) [token PENDENT]
  Q-->>W: Job PROCESSED; AEAT/PDF/sync llegada continuen independents
 end
end
Note over V,Q: El PHP actual fa markProcessed directament en rebre qualsevol array. Validació d'efectes i fencing són objectiu.
```

| Prova pendent | Escenari | Resultat exigible |
| --- | --- | --- |
| RA-03-07 | El processador retorna `ok=true` sense `uuid_payment` per una venda TPV cobrada | Job pendent de conciliació, no resultat de cobrament complet per la sola marca PROCESSED. |
| RA-03-08 | El processador retorna `uuid_payment` aliè a `uuid_factura` de la mateixa ordre | Detectar assignació contradictòria abans de donar èxit al circuit. |
| RA-03-09 | El worker A supera 15 minuts i B reclama el mateix job, però A retorna abans que B | Resultat terminal només de l'intent vigent, o incidència controlada per intent obsolet; no sobrescriure B amb A. |
| RA-03-10 | Factura prèvia amb clau diferent existeix abans de processar el callback | Comprovar cobertura abans d'emetre; assignar ingrés únic a factura real original o obrir incidència, sense duplicar-la. |

## 6. Traçabilitat i punts pendents

[Fitxa anterior UC-03](../06-fitxes-funcionals/uc-003.md) · [Catàleg d'actors i casos](../04-estat-final/33-casos-us-sif.md) · [Diagrames generals](../04-estat-final/31-diagrames-classes-sif.md) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php) · [RedsysSignatureValidator](../../sif/src/Service/RedsysSignatureValidator.php) · [RedsysNotificationRepository](../../sif/src/Repository/RedsysNotificationRepository.php) · [RedsysCallbackQueueRepository](../../sif/src/Repository/RedsysCallbackQueueRepository.php) · [RedsysCallbackWorker](../../sif/src/Service/RedsysCallbackWorker.php) · [RedsysCallbackDispatcher](../../sif/src/Service/RedsysCallbackDispatcher.php) · [RedsysAsyncFlowTest](../../sif/tests/Integration/RedsysAsyncFlowTest.php).

**Pendent:** verificar signatures i notificacions reals de Redsys amb el terminal de l'entorn, coherència de cada snapshot d'origen, permisos, execució del cron/worker, reconciliació amb llegat i registre d'auditoria operativa complet.


</details>
