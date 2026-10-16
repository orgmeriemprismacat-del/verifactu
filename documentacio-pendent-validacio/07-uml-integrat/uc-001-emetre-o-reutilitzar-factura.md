# UC-01 · Emetre o reutilitzar una factura — fitxa i UML integrats

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-001.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-001/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-001/README.md).

InvoiceService valida el payload; dins TransactionRunner bloqueja orígens, cerca reús i comprova cobertura; reserva número i cadena només en emissió nova; crea graf, pagament inicial si existeix, job PDF i auditoria abans de retornar projeccions separades.

**Frontera funcional:** Hi ha 8 superfícies HTTP relacionades al tall local, amb 2 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-001 classes · contrast parcial](../../documentacio/04-casos-us/UC-001/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-001/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-001/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-001 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-001/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-001/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-001/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-001 activitats · contrast parcial](../../documentacio/04-casos-us/UC-001/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-001/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-001/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

InvoiceService valida el payload; dins TransactionRunner bloqueja orígens, cerca reús i comprova cobertura; reserva número i cadena només en emissió nova; crea graf, pagament inicial si existeix, job PDF i auditoria abans de retornar projeccions separades.

**Correspondència amb la fitxa:** `UC01-FLOW-001`, `UC01-COMP-001`, `UC01-FISC-001`, `UC01-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-001.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Estat:** revalidat fins al 07/10/2026. Nucli d'emissió/reús i invariants F-110/F-111 integrats; mapper fiscal central #186/#187 integrat; F-112 (doble mapper executable) aïllat i corregit a PR #207, pendent del seu CI final. **Relacions:** UC-04 (abans de cobrar), UC-05 (rectificativa), UC-14/15/16/17 (orígens de venda), UC-02 (pagament sobre factura existent), UC-09/54/77 (remissió AEAT).

## 1. Fitxa del cas d'ús

| Element | Definició específica |
| --- | --- |
| Actors | Ecommerce, intranet o procés automàtic **a través d'un adaptador autoritzat**. L'endpoint genèric no demostra que tots els canals finals estiguin connectats. |
| Disparador | Un canal demana emetre una factura per una operació facturable, o reintenta una emissió prèvia. |
| Entrada mínima verificada al validador | `idempotency_key`, `series`, `type`, `source_channel`, `billing`, `totals`, `lines`; la branca de hardening rebutja clau idempotent buida/sobredimensionada, canal buit i totals de capçalera incompatibles amb les línies. |
| Identificació fiscal verificada | `billing.name` i `billing.nif` no buits. El validador accepta sèries `A` i `R`, tipus `F1`, `F2`, `R1`…`R5` i exigeix coherència de família (`A` amb `F1/F2`; `R` amb `R1…R5`). **Això no decideix per si sol quin tipus rectificatiu concret correspon ni demostra conformitat fiscal completa**. |
| Imports i línies verificats | `totals.import_base`, `taxable_base`, `total` numèrics; almenys una línia amb `concept`, `quantity`, `unit_price`, `base` i `total` i imports numèrics. |
| Cobrament inicial opcional | Si hi ha bloc `payment`, el servei necessita `PaymentPayloadValidator` i `PaymentRepository`, exigeix `movement_date` explícita/no buida i crea el moviment dins la mateixa transacció d'emissió. |
| Resultat | `ok`, `uuid_factura`, `num_visible`, `idempotency_reused` i, si es registra un pagament inicial, `uuid_payment`. |

### 1.1. Flux principal executable

1. El canal específic ha d'haver determinat receptor, línies, imports, sèrie, tipus i origen; el nucli rep el payload.
2. `InvoiceService::issueInvoice()` crida `InvoicePayloadValidator::validate()`.
3. `TransactionRunner` obre la transacció. `InvoiceRepository::findByIdempotencyKey(..., true)` cerca una factura amb la mateixa clau.
4. Si no existeix, `FiscalSequenceRepository::next()` reserva el número per sèrie i any; `InvoiceRepository::lockChainState()` bloqueja l'estat de cadena.
5. `InvoiceRepository::createInvoiceGraph()` crea `factura`, `factura_linia`, registre fiscal, actualitza la cadena, crea l'entrada de `fiscal_queue` i incorpora les relacions d'origen aportades.
6. **Només si el payload inclou `payment` no nul**, el servei valida el bloc econòmic i crea `payment_transaction` i `payment_allocation` en la mateixa transacció.
7. Es confirma la transacció i es retorna el resultat. La inserció a `fiscal_queue` no significa acceptació de l'AEAT.

### 1.2. Alternatives, errors i fronteres

| Situació | Resultat documentat en el codi |
| --- | --- |
| A1. Clau d'emissió ja existent | Retorna identificador i número preexistents amb `idempotency_reused=true`, sense consumir un altre número. Si el nou payload inclou pagament, només recupera el pagament inicial existent per la seva clau; **no crea un pagament nou en aquesta branca**. |
| A2. Col·lisió de clau concurrent | El servei captura l'excepció SQL de duplicat (`23000`) i rellegeix la factura en una nova transacció; si no la pot localitzar, propaga l'error. |
| E1. Dades mínimes absents o malformades | El validador rebutja la petició abans de crear la factura. |
| E2. Bloc `payment` invàlid o dependències econòmiques absents | L'operació falla i no s'hauria de confirmar parcialment la transacció. |
| E3. Creació del document o enviament AEAT després de l'emissió | **No es confonen** amb l'emissió: són processos posteriors, amb estats i recuperació propis. |
| Límits | Classificació fiscal real de cada venda, autorització, congelació de dades fiscals completes i configuració del canal final requereixen anàlisi específica: no es dedueixen de `InvoicePayloadValidator`. |

**Persistència principal:** `factura`, `factura_linia`, `factura_registres`, `fiscal_sequence`, `fiscal_chain_state`, `fiscal_queue`, `fact_rels` quan hi ha relacions; opcionalment `payment_transaction`, `payment_allocation` i actualització de l'estat de cobrament.

**Proves localitzades i executades:** a GitHub Actions del commit `88e5c922…` passen `IssueInvoiceTest::testIssueInvoiceCreatesFiscalRecordAndQueue`, `testIssueInvoiceReusesExistingInvoiceForSameIdempotencyKey`, `testIssueInvoiceWithPaymentCreatesPaymentTransactionAndAllocation` i la resta de guards UC-001. El run global és 960/6 per fallades alienes a UC-001. Al commit `276fb390…`, la prova que un payment inicial sense `movement_date` falla 422 i no deixa factura, registre, cobrament ni seqüència consumida és **PASS**. El job queda 961 pass / 6 fail; les sis fallades observades són alienes a UC-001.

### 1.3. Revisió de la traçabilitat dels fons per inscripció — PENDENT

**Emetre una factura no és ingressar diners.** UC-01 només crea una atribució monetària per inscripció si el payload conté un cobrament inicial real i validat; si `payment=null`, el ledger proposat no rep cap `RECEIPT_ALLOCATION`. Amb cobrament inicial, l'operació ha de registrar **un sol** `payment_transaction` i atribuir-ne la quantitat exacta a cadascuna de les inscripcions d'origen, fins i tot si diverses comparteixen una factura. El camí actual d'`InvoiceService` no fa aquests assentaments per inscripció. La creació fiscal, l'assignació per factura i el detall per inscripció han de confirmar-se conjuntament quan comparteixin BD; si el canal no pot identificar el desglossament, no s'ha de suposar un repartiment equitatiu.

Vegeu [revisió i model proposat de moviments per inscripció](00-revisio-moviments-inscripcions.md).

### 1.4. Reutilització d'una factura davant cobertura existent i contingut canviat

**Unicitat fiscal diferent de la clau de petició.** El circuit històric de «Generar factura abans de pagar» agrupa diverses inscripcions del mateix curs/edició en una factura real d'empresa/responsable. El TPV i «Passar pagaments» poden arribar **més tard** amb una altra `DS_ORDER`, un `IDPAG` compartit o una referència manual. El fet que `InvoiceRepository::findByIdempotencyKey()` no localitzi la **nova** clau no acredita que les mateixes inscripcions no estiguin ja cobertes per una factura anterior. L'adaptador ha de comprovar `fact_rels`, `ID_INSC`, obligació, receptor, estat fiscal i composició exacta abans de decidir entre `issueInvoice()`, `registerPayment()` o incidència, incloent l'eventual rectificativa si ha canviat el servei/import.

**Límit verificat del reús.** `InvoiceService::issueInvoice()`, si troba factura per `idempotency_key`, retorna el UUID i número existents; en la branca de `payment` només cerca un pagament inicial **ja existent** per la clau econòmica i el retorna si hi és. **A main sí que compara el hash de la petició completa amb IDEMPOTENCY_PAYLOAD_HASH, però no crea un cobrament posterior nou per aquesta branca de reús.** Per tant, (a) una repetició exacta amb hash original disponible reutilitza el mateix resultat fiscal, (b) igual clau amb receptor, total, línies, participants o bloc payment diferents origina conflicte i (c) una factura real emesa abans de cobrar requereix UC-02 per a un ingrés posterior. El hash no acredita cobertura d'inscripcions entre dues claus diferents ni l'existència real de l'ingrés bancari.

**Línies i identitat d'inscripció.** Un pack pot incloure dues inscripcions amb el 25 % descomptat només al segon curs; un grup de participants té una línia/inscripció per persona en el circuit de facturació acordat. Cal validar identitat de cada `ID_INSC`, descompte i quantitat de cada línia, total i `UUID_FACTURA` afectat. La simple coincidència de `IDPAG` o `FACTURA_RELACIONADA` no demostra que una factura única sigui correcta, ni autoritza emetre una segona factura per la part que ja existeix.

**Èxit local i fases posteriors.** Un resultat `uuid_factura/num_visible` indica que s'ha confirmat el nucli d'emissió; la cua AEAT encara pot estar pendent o en incidència i el PDF/QR pot no estar generat. Quan falli una sincronització llegat, URL, correu o document després del commit fiscal, recuperar **el UUID existent** i reexecutar només la fase fallida. Si un import encara no s'ha ingressat, no afegir bloc `payment` per fer que la factura aparegui cobrada.

### 1.5. Proves d'unicitat comercial i contingut (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| EI-01 | Factura d'empresa ja emesa, després arriba Redsys amb una altra DS_ORDER | Registrar pagament sobre UUID existent; cap nova factura. |
| EI-02 | Mateixa clau d'emissió amb import o CIF diferent | Detectar conflicte de contingut abans de donar per reutilitzada l'operació. |
| EI-03 | Una inscripció ja coberta per factura de grup i nova petició individual | Denegar la segona emissió/derivar a revisió, no deduplicar només per IDPAG. |
| EI-04 | Pack de dos cursos i grup de N participants | Línies i imports/beneficiaris reals congelats; no repartiment automàtic per IDPAG. |
| EI-05 | Emissió confirmada però PDF/AEAT/sync fallits | Mantenir UUID i número; recuperar la fase fallida sense recrear factura. |
| EI-06 | Factura existent amb nou cobrament posterior i clau de factura repetida | UC-02 crea/reutilitza només el CHARGE real; UC-01 no crea un nou ingrés a la branca de reús. |


### 1.6. Actualització v3: el reús fiscal compara tota la petició i falla tancat si falta el payment original

A main, InvoiceService rep opcionalment PayloadIdempotencyValidatorInterface i l'inicialitza amb PayloadIdempotencyValidator. InvoiceRepository::insertInvoice() desa IDEMPOTENCY_PAYLOAD_HASH de la **petició completa validada**, inclòs el bloc payment quan hi és, i InvoiceService::existingResultWithPaymentIfPresent() crida assertMatches(payload,hashOriginal) **abans de retornar una factura existent**. La migració 2026_09_21_000007_add_idempotency_payload_hashes.sql incorpora aquesta columna nullable: les factures prèvies sense fingerprint original **fallaran tancat** en reús, perquè no és possible reconstruir tota la petició des del registre fiscal. Dues peticions amb la mateixa clau i receptor/import/línies/bloc payment diferents es rebutgen amb conflicte; no consumir una nova seqüència fiscal.

**Canvi explícit respecte a la branca documental anterior:** el subtítol 4.2 i les seves frases que diuen que el PHP actual pot reutilitzar K sense comparar el payload només descrivien la versió anterior i **no són certs a main**. El guard contra dos identificadors comercials diferents per una mateixa inscripció, l'autenticació de l'adaptador i la comprovació de cobertura fiscal entre claus **continuen pendents**. El hash de petició d'InvoiceService no és HASH_FACT de la cadena fiscal ni PAYLOAD_HASH de la notificació Redsys.

**Hardening incorporat a la branca UC-001:** una petició idèntica que originalment contenia `payment` ha de recuperar el moviment inicial per la seva clau idempotent. Si el moviment no existeix, `InvoiceService::existingResultWithPaymentIfPresent()` retorna **CONFLICT** i no presenta la factura com a reús econòmic correcte. Si existeix, també es contrasta el fingerprint del payload econòmic, els camps materials del `payment_transaction`, l'estat `CONFIRMED` i que hi hagi exactament una assignació a la mateixa `UUID_FACTURA` amb import i tipus originals. Qualsevol divergència falla tancada; el servei no recrea silenciosament el CHARGE. Reintentar una factura inicialment emesa sense `payment` amb la mateixa clau però afegint-ne un de nou continua produint CONFLICT per payload diferent; un ingrés real posterior correspon a UC-02.

| Prova v2 localitzada a main o pendent | Expectativa |
| --- | --- |
| PayloadIdempotencyFlowTest::testInvoiceRetryComparesFullOriginalInputAndPreservesFiscalSequence | Mateixa clau amb payload diferent rebutjat, sense nou número fiscal [PASS al run UC-001 de `88e5c922…`]. |
| PayloadIdempotencyFlowTest::testRetryCannotAddAnInitialPaymentToAnAlreadyIssuedInvoice | Reintent que intenta afegir payment al payload original, rebutjat [PASS al run UC-001 de `88e5c922…`]. |
| PayloadIdempotencyFlowTest::testOriginalInvoiceWithoutFingerprintFailsClosed | Factura pre-migració sense hash complet no accepta un reús no verificable [PASS al run UC-001 de `88e5c922…`]. |
| PayloadIdempotencyFlowTest::testRetryWithOriginalPaymentFailsClosedWhenPaymentRecordIsMissing | Mateix payload i clau amb `payment` original absent a BD: CONFLICT, cap `uuid_payment` inventat ni recreació silenciosa [PASS al run UC-001 de `88e5c922…`]. |
| PayloadIdempotencyFlowTest::testRetryWithOriginalPaymentFailsClosedWhenPaymentTransactionWasTampered | El moviment existeix però els camps materials divergeixen del payload original: CONFLICT [PASS al run UC-001 de `88e5c922…`]. |
| PayloadIdempotencyFlowTest::testRetryWithOriginalPaymentFailsClosedWhenAllocationTargetsAnotherInvoice | El moviment existeix però l'assignació ja no apunta a la factura original: CONFLICT [PASS al run UC-001 de `88e5c922…`]. |

## 2. Diagrama UML de casos d'ús

Font UML editable PlantUML; l'emissió abans de cobrar i les rectificatives utilitzen el nucli d'emissió però tenen fitxes diferenciades.

```plantuml
@startuml
left to right direction
actor "Canal autoritzat\n(ecommerce/intranet)" as Canal
actor "Procés automàtic SIF" as Worker
rectangle "SIF PrisMa" {
  usecase "UC-01\nEmetre o reutilitzar factura" as U1
  usecase "Validar payload fiscal" as Val
  usecase "Reservar número i\nregistrar emissió" as Reg
  usecase "Registrar cobrament inicial\n(si existeix)" as Pay
  usecase "UC-04\nEmetre abans de cobrar" as U4
  usecase "UC-05\nEmetre rectificativa" as U5
}
Canal --> U1
Worker --> U1
U1 ..> Val : <<include>>
U1 ..> Reg : <<include>>
Pay ..> U1 : <<extend>>
U4 ..> U1 : <<include>>
U5 ..> U1 : <<include>>
@enduml
```

### Vista Mermaid del cas general d'emissió

```mermaid
flowchart LR
  a_0["Canal autoritzat<br/>(ecommerce/intranet)"]
  a_1["Procés automàtic SIF"]
  subgraph SIF_BOUNDARY["SIF PrisMa"]
    u_0(["UC-01<br/>Emetre o reutilitzar factura"])
    u_1(["Validar payload fiscal"])
    u_2(["Reservar número i<br/>registrar emissió"])
    u_3(["Registrar cobrament inicial<br/>(si existeix)"])
    u_4(["UC-04<br/>Emetre abans de cobrar"])
    u_5(["UC-05<br/>Emetre rectificativa"])
  end
  a_0 --> u_0
  a_1 --> u_0
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_3 -.->|extend| u_0
  u_4 -.->|include| u_0
  u_5 -.->|include| u_0
```

## 3. Subdiagrama UML de classes

Representa **classes PHP comprovades**, no pantalles imaginades ni taules SQL convertides en classes.

```mermaid
classDiagram
direction LR
class InvoiceService {
 +issueInvoice(payload) array
 -createOrReuseInvoice(payload) array
 -reuseInvoiceAfterDuplicateKey(payload) array
}
class InvoicePayloadValidator {
 +validate(payload) array
}
class TransactionRunner {
 +run(callback) mixed
}
class FiscalSequenceRepository {
 +next(db,series,year) int
}
class InvoiceRepository {
 +findByIdempotencyKey(db,key,forUpdate) array
 +lockChainState(db) array
 +createInvoiceGraph(db,payload,seq,chainState) array
}
class PaymentPayloadValidator {
 +validate(payload) array
}
class PaymentRepository {
 +findByIdempotencyKey(db,key,forUpdate) array
 +createPayment(db,payload) array
}
class HashCalculator {
 +calculate(payload,previousHash) string
}
class UuidGenerator {
 +generate() string
}
InvoiceService --> InvoicePayloadValidator : valida
InvoiceService --> TransactionRunner : transacció
InvoiceService --> FiscalSequenceRepository : número
InvoiceService --> InvoiceRepository : factura
InvoiceService --> PaymentPayloadValidator : bloc payment opcional
InvoiceService --> PaymentRepository : payment opcional
InvoiceRepository --> HashCalculator : calcula hash
InvoiceRepository --> UuidGenerator : UUID
PaymentRepository --> UuidGenerator : UUID
```

## 4. Diagrama de seqüència — emissió i reutilització

```mermaid
sequenceDiagram
autonumber
actor Canal as Canal autoritzat
participant IS as InvoiceService
participant IV as InvoicePayloadValidator
participant TR as TransactionRunner
participant IR as InvoiceRepository
participant FS as FiscalSequenceRepository
participant PV as PaymentPayloadValidator
participant PR as PaymentRepository
participant DB as BD SIF
Canal->>IS: issueInvoice(payload)
IS->>IV: validate(payload)
alt Payload invàlid
 IV--xIS: Error de validació
 IS--xCanal: Error
else Payload vàlid
 IV-->>IS: payload
 IS->>TR: run(callback)
 TR->>DB: BEGIN
 IS->>IR: findByIdempotencyKey(key,true)
 IR->>DB: SELECT factura FOR UPDATE
 alt Factura existent
  IR-->>IS: Factura anterior
  opt Bloc payment inicial en el reintent
   IS->>PV: validate(paymentPayload)
   IS->>PR: findByIdempotencyKey(paymentKey,true)
   PR->>DB: SELECT payment_transaction
   Note over IS,PR: Reutilitza el pagament només si ja consta
  end
  IS->>IS: Prepara resultat reutilitzat
 else Factura nova
  IS->>FS: next(series,year)
  FS->>DB: Bloqueig i increment de fiscal_sequence
  IS->>IR: lockChainState()
  IR->>DB: SELECT fiscal_chain_state FOR UPDATE
  IS->>IR: createInvoiceGraph(payload,seq,chainState)
  IR->>DB: INSERT factura, línies, registre i cua
  IR->>DB: UPDATE fiscal_chain_state
  opt Payment inicial
   IS->>PV: validate(paymentPayload)
   IS->>PR: createPayment(paymentPayload)
   PR->>DB: INSERT pagament, assignacions i estat cobrament
  end
  IS->>IS: Prepara resultat nou
 end
 TR->>DB: COMMIT
 IS-->>Canal: UUID, número i UUID pagament opcional
end
```

**Incidència de concurrència:** si la inserció falla per clau duplicada, el servei rellegeix la factura existent en una nova transacció. Els errors de BD diferents d'aquest cas es propaguen.

### 4.1. Acció independent: consultar l'estat de reús d'una factura amb possible cobrament posterior — PHP existent i contracte de canal pendent

**Actor/disparador:** un adaptador de venda intenta afegir a `issueInvoice(K)` un bloc `payment` posterior que no figurava a la petició inicial; cal rebutjar el canvi de petició i tramitar l'ingrés per UC-02 sobre la factura existent. **Precondicions de negoci objectiu:** contrastar el payload fiscal original, la seva cobertura d'inscripcions/receptor i la identitat bancària de l'entrada nova; si la factura ja està emesa, una entrada real posterior correspon a **UC-02** i no a una segona emissió. **Postcondició de la branca hardening:** amb `payment` nou, `assertMatches()` detecta payload diferent i retorna `CONFLICT`, sense reutilització ni cobrament nou. Amb petició **idèntica** que ja contenia un bloc `payment`, el reús retorna `uuid_payment` només després de comprovar fingerprint, camps del moviment i assignació exacta a la factura original. Si falta o divergeix qualsevol peça, retorna `CONFLICT`.

```plantuml
@startuml
left to right direction
actor "Canal de venda autoritzat" as C
actor "Procés de cobrament" as B
rectangle "SIF PrisMa — UC-01 / REÚS DE FACTURA" {
 usecase "Recuperar factura existent\nper la clau d'emissió" as Reuse
 usecase "Validar equivalència fiscal\nde payload original i nou" as Eq
 usecase "Comprovar si pagament inicial\nja existeix per clau pròpia" as FindPay
 usecase "UC-02\nRegistrar un ingrés posterior real" as Charge
}
C --> Reuse
Reuse ..> Eq : <<include>> [hash petició per K PHP main]
Reuse ..> FindPay : <<include>> [si el payload inclou payment]
B --> Charge
C --> Charge
note bottom of Charge
 Si el payload original tenia payment però
 el moviment falta, el reús falla amb CONFLICT.
 Un cobrament posterior real correspon a UC-02.
end note
@enduml
```

### Vista Mermaid de recuperació de factura davant pagament posterior

```mermaid
flowchart LR
  a_0["Canal de venda autoritzat"]
  a_1["Procés de cobrament"]
  subgraph SIF_BOUNDARY["SIF PrisMa — UC-01 / REÚS DE FACTURA"]
    u_0(["Recuperar factura existent<br/>per la clau d'emissió"])
    u_1(["Validar equivalència fiscal<br/>de payload original i nou"])
    u_2(["Comprovar si pagament inicial<br/>ja existeix per clau pròpia"])
    u_3(["UC-02<br/>Registrar un ingrés posterior real"])
  end
  a_0 --> u_0
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  a_1 --> u_3
  a_0 --> u_3
```

```mermaid
sequenceDiagram
autonumber
actor C as Canal autoritzat
participant S as InvoiceService [PHP main]
participant T as TransactionRunner [PHP]
participant F as InvoiceRepository [PHP main]
participant H as PayloadIdempotencyValidatorInterface [PHP main]
participant P as PaymentRepository [PHP]
participant DB as factura + payment_transaction [SQL]
C->>S: issueInvoice(K, payload fiscal F sense payment)
S->>T: run(callback) i lock de K
S->>F: findByIdempotencyKey(K,true)
F-->>S: No existeix
S->>DB: INSERT factura F amb IDEMPOTENCY_PAYLOAD_HASH complet, registre i job
T->>DB: COMMIT
S-->>C: UUID_FACTURA F1 sense UUID_PAYMENT
C->>S: issueInvoice(K, F amb bloc payment P2 afegit posteriorment)
S->>F: findByIdempotencyKey(K,true)
F-->>S: F1 amb hash de petició original sense payment
S->>H: assertMatches(F+payment P2,hashOriginal)
H--xS: CONFLICT per payload diferent [PHP main]
S-->>C: No crear P2 ni tornar a emetre F1
C->>C: UC-02: cercar F1 i prova real de l'ingrés P2 [adaptador pendent]
C->>S: issueInvoice(K, payload original F sense payment) [reintent equivalent]
S->>H: assertMatches(F,hashOriginal)
H-->>S: Coincidència
S-->>C: UUID_FACTURA F1, idempotency_reused=true
Note over S,P: El reús amb payment exigeix moviment i assignació originals coherents; qualsevol absència/divergència és CONFLICT. El reús no crea CHARGE nou.
```

### 4.2. Acció independent: rebutjar un reintent d'emissió amb mateix identificador però contingut fiscal diferent — PHP main amb guard de petició completa; cobertura comercial entre claus pendent

**Actor/disparador:** dues peticions del mateix canal reutilitzen una clau fiscal `K` amb receptor, total, línies, inscripcions o sèrie diferents. **Postcondició exigible:** `CONFLICT` amb referència a la factura original i revisió de possible correcció fiscal UC-74/05; sense nova factura ni mutació de la primera. **PHP a `main`:** `InvoiceService::existingResultWithPaymentIfPresent()` crida `PayloadIdempotencyValidatorInterface::assertMatches()` amb la petició completa i `factura.IDEMPOTENCY_PAYLOAD_HASH` original **abans** del reús; no compara fila a fila contra `factura_linia` ni `fact_rels`, sinó el fingerprint de la petició d'emissió guardat al crear-la. Una factura anterior a la migració sense fingerprint retorna conflicte i no es reutilitza a cegues. **Pendent:** un guard funcional entre dues claus fiscals diferents que representen una mateixa operació/inscripció i un control d'atribució econòmica real.

```plantuml
@startuml
left to right direction
actor "Canal emissor" as C
actor "Responsable fiscal" as R
rectangle "SIF PrisMa — UC-01 / CONFLICTE D'EMISSIÓ" {
 usecase "Reintentar emissió identificada\nper clau K" as Retry
 usecase "Comparar receptor, sèrie, línies,\nimports i inscripcions originals" as Compare
 usecase "Classificar canvi després\nd'emissió UC-74/05" as Fix
}
C --> Retry
Retry ..> Compare : <<include>> [hash de petició PHP main; cobertura entre claus pendent]
R --> Fix
@enduml
```

### Vista Mermaid de conflicte de petició d'emissió

```mermaid
flowchart LR
  a_0["Canal emissor"]
  a_1["Responsable fiscal"]
  subgraph SIF_BOUNDARY["SIF PrisMa — UC-01 / CONFLICTE D'EMISSIÓ"]
    u_0(["Reintentar emissió identificada<br/>per clau K"])
    u_1(["Comparar receptor, sèrie, línies,<br/>imports i inscripcions originals"])
    u_2(["Classificar canvi després<br/>d'emissió UC-74/05"])
  end
  a_0 --> u_0
  u_0 -.->|include| u_1
  a_1 --> u_2
```

```mermaid
sequenceDiagram
autonumber
actor C as Canal
participant G as Cobertura comercial entre claus [DISSENY]
participant H as PayloadIdempotencyValidatorInterface [PHP main]
participant F as Consulta factura/línies/fact_rels [LECTURA]
participant S as InvoiceService [PHP]
participant DB as factura/factura_registres/fiscal_queue
C->>G: issueIfEquivalent(K, nou receptor E2/import 90, requestId)
G->>F: Cercar cobertura d'operació també per altres claus fiscals [PENDENT]
G->>S: issueInvoice(K,payload validat) [PHP main]
S->>H: assertMatches(payload,stored IDEMPOTENCY_PAYLOAD_HASH) si K existeix [PHP main]
alt K existeix amb receptor E1/import 100
 F-->>G: CONFLICT de payload
 G-->>C: Rebuig, UC-74/05 decideix correcció, cap nova emissió ni reús com E2/90
else K inexistent i cobertura d'operació no duplicada
 F-->>G: Preparació autoritzada
 G->>S: issueInvoice(payload)
 S->>DB: BEGIN, emetre i registrar fiscalment
 S->>DB: COMMIT
 S-->>C: UUID_FACTURA nou, número i estat AEAT independent
else K existeix amb contingut exactament equivalent
 F-->>G: UUID_FACTURA existent
 G-->>C: Reús fiscal validat sense nova emissió
end
Note over G,S: Comparació de petició completa per K és PHP main. El guard comercial entre claus/inscripcions és DISSENY; el diagrama combina ambdues responsabilitats.
```

| Prova pendent | Escenari | Resultat objectiu i comportament actual a contrastar |
| --- | --- | --- |
| EI-07 | F1 emesa sense payment, posteriorment `issueInvoice(K,payment=P2)` amb la mateixa K | **PHP main: conflicte 409 pel payload complet diferent**; el nou ingrés real s'ha de tractar per UC-02 sobre F1, no afegir payment a la mateixa petició fiscal. |
| EI-08 | F1 emesa amb `paymentKey=P1`; reús de K amb `paymentKey=P2` inexistent | **PHP main: conflicte 409 per petició diferent**, sense crear P2 ni segona factura; UC-02 si es tracta d'un cobrament real posterior. |
| EI-09 | Mateixa K però receptor/total/línies/inscripcions diferents | **PHP main: assertMatches() rebutja la petició diferent** (o hash històric absent); el control de cobertura entre claus diferents i la classificació UC-74/05 continuen pendents. |
| EI-10 | Un `paymentKey` preexistent apunta a un pagament/assignació incompatible amb la factura | **Branca hardening:** fingerprint i camps materials del moviment + una única `payment_allocation` a la `UUID_FACTURA` original amb import/tipus esperats; divergència = CONFLICT. |

## 5. Traçabilitat

[Catàleg UC-01](../04-estat-final/33-casos-us-sif.md) · [Model de classes](../04-estat-final/31-diagrames-classes-sif.md) · [Seqüències existents](../04-estat-final/32-diagrames-sequencia-sif.md) · [Fitxa base](../06-fitxes-funcionals/uc-001.md) · [InvoiceService](../../sif/src/Service/InvoiceService.php) · [InvoicePayloadValidator](../../sif/src/Service/InvoicePayloadValidator.php) · [InvoiceRepository](../../sif/src/Repository/InvoiceRepository.php) · [FiscalSequenceRepository](../../sif/src/Repository/FiscalSequenceRepository.php) · [IssueInvoiceTest](../../sif/tests/Integration/IssueInvoiceTest.php).

**No acreditat:** conformitat fiscal integral de tots els builders, configuració/cutover de preproducció ni posada en producció. La reconciliació de #145 amb `main` sí que es va completar i fusionar. Sí hi ha evidència d’execució específica UC-001 als runs `88e5c922…` i `276fb390…`; HARD-017 passa al segon. El CI global continua vermell per sis fallades alienes.


## 6. Paquet d'auditoria ACTUAL/FINAL revalidat 2026-10-03

- [Classes ACTUAL/FINAL](uc-001-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-001-sequencies-actual-final.md)
- [Activitats i superfícies ACTUAL/FINAL](uc-001-activitats-superficies-actual-final.md)
- [Auditoria i traçabilitat](uc-001-auditoria-tracabilitat-2026-10-02.md)
- [Inventari PHP/JS ACTUAL/FINAL](uc-001-inventari-codi-php-js-actual-final-2026-10-02.md)
- [Revalidació exhaustiva 03/10](uc-001-revalidacio-2026-10-03.md)

**Criteri:** ACTUAL només atribueix responsabilitats acreditades al PHP/SQL; FINAL mostra contracte objectiu i no és prova d'implementació.

### 1.7. Contracte nou del payment inicial — 03/10/2026

Un cobrament inicial forma part del mateix contracte idempotent que la factura. `movement_date` no pot ser implícita a partir de l’hora del servidor: el caller ha d’aportar la data real/estable del moviment. Si falta o és buida, UC-001 retorna 422 i la transacció es desfà. Redsys ja aporta `CREATED_AT`; els serveis manuals han de preservar la data real del cobrament.


## Revalidació comercial PR #145 — 03/10/2026

El nucli d'UC-001 accepta ara `uuid_operation` validat i el vincula transaccionalment a `commercial_operation.UUID_FACTURA`. En Redsys, el UUID no es pren del browser: `RedsysInvoicePayloadBuilder` resol `DS_ORDER → UUID_INTENT → UUID_OPERATION` des de persistència.

Per al flux Alumne PrisMa, `PrismaStudentCourseCheckoutService` crea/reutilitza una `commercial_operation_line` a partir del snapshot trusted de preu/impost, congela `operation.line_uuid` a l'intent, `LegacyCourseInvoicePayloadBuilder` el propaga i `InvoiceRepository` crea `operation_line_invoice_link`. La prova d'integració cobreix la cadena checkout → intent → callback validat → factura → operació → línia de factura.

Aquesta cobertura **no és encara universal**: pack, grup, regal, USOC, manual i altres fluxos que no creen una operació/línia comercial autoritativa continuen marcats com a FINAL pendent. El mapper fiscal transversal server-side ja existeix via #186: el caller no pot aportar estructures AEAT natives i el SIF congela/mapeja el snapshot centralment.


## 7. Revalidació 04/10/2026 — base final `main@53975091…`

La fotografia exhaustiva actual és [UC-001 · Revalidació 04/10](uc-001-revalidacio-2026-10-04.md).

### 7.1. Correccions noves

- **F-110:** PREPRODUCTION/PRODUCTION ja no accepta `aeat_fields => null` com si existís snapshot oficial. El guard es resol abans de numerar/persistir.
- **F-111:** `uuid_operation_line` exigeix `uuid_operation`; abans de crear `operation_line_invoice_link` es valida que la línia pertanyi a la mateixa operació i que `NET_AMOUNT` coincideixi amb el total fiscal de la línia.

### 7.2. Evolució AEAT posterior a #145

L'ACTUAL inclou `FiscalQueueProcessor`, intents d'enviament amb evidence id/response hash, estat `UNCERTAIN` i reconciliació des d'evidència privada verificada. **F-109 queda supersedit/resolt al core per #186** amb `FiscalSnapshotFactory -> Aeat\\FiscalMapper -> RegistrationSnapshot`; resta l'acceptació E2E de preproducció.

### 7.3. Estat de les superfícies

- `alumnes-factura.php`: consulta/descàrrega SIF + fallback llegat; no emet.
- `alumnes-genera-factura-abans-pagar.php`: UC-004, preview/fingerprint/confirmació server-side.
- `issue.php`: servidor-servidor, HMAC/anti-replay/rol, sense JS públic emissor.
- Redsys: callback/worker/builder dedicats; fencing fort de la cua Redsys continua pendent al seu àmbit.
- Manual: builders server-side; payment inicial amb data estable obligatòria.
- AEAT: postcommit, evidència i reconciliació; acceptació d'entorn pendent.

### 7.4. Criteri actual

**Documentat:** sí.  
**Implementat core:** sí; F-110/F-111 estan integrades i verificades via #178.  
**Verificat:** #178, #186 i #187 tenen gates SIF/MySQL exitosos en els seus heads.  
**Pendent:** F-112 a PR #207 fins a CI verd, preproducció, F-107 any fiscal, coverage comercial transversal i extensió d'operació/línies a tots els callers.

## 8. Revalidació 07/10/2026 — mapper fiscal únic

Després de fusionar #186 i #187, `InvoiceService` encara invocava `Service\\AeatFiscalMapper::sealAndMap()` abans d'entrar al repositori, mentre `FiscalSnapshotFactory` prohibeix `aeat_fields`, `aeat_header` i `aeat` aportats al payload. Amb identitat AEAT completa en un entorn qualificat, aquesta coexistència podia convertir-se en una incompatibilitat de runtime.

La PR #207 elimina la crida intermèdia i deixa un únic pipeline canònic:

`InvoicePayloadValidator -> InvoiceService -> InvoiceRepository -> FiscalSnapshotFactory -> Aeat\\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

La prova `IssueInvoiceTest::testQualifiedEnvironmentBuildsOfficialSnapshotServerSide` cobreix PREPRODUCTION amb identitat AEAT completa i verifica que el registre oficial es construeix server-side sense estructures natives aportades pel caller. F-112 només passarà a **VERIFICAT** quan el CI del head final #207 sigui verd.


</details>
