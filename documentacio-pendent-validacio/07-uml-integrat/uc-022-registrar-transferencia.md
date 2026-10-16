# UC-22 · Registrar una transferència rebuda — fitxa i UML integrats

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-022.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-022/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-022/README.md).

ManualPaymentService consulta factura per UUID o número i construeix pagament d'ingrés acreditat; PaymentService valida data/import/assignacions i compara reús; la consulta bancària externa no la fa el builder.

**Frontera funcional:** Hi ha 11 superfícies HTTP relacionades al tall local, amb 3 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-022 classes · contrast parcial](../../documentacio/04-casos-us/UC-022/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-022/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-022/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-022 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-022/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-022/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-022/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-022 activitats · contrast parcial](../../documentacio/04-casos-us/UC-022/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-022/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-022/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

ManualPaymentService consulta factura per UUID o número i construeix pagament d'ingrés acreditat; PaymentService valida data/import/assignacions i compara reús; la consulta bancària externa no la fa el builder.

**Correspondència amb la fitxa:** `UC22-FLOW-001`, `UC22-COMP-001`, `UC22-FISC-001`, `UC22-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-022.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-022.** Registrar transferència és declarar i atribuir un ingrés ja acreditat. El builder no consulta el banc; el nucli sí valida import, data i conservació de les assignacions.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-022/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu:** vincular un cobrament bancari confirmat amb una factura SIF preexistent. És una especialització de UC-02, diferent d'emetre factura (UC-01/04), d'un pagament fraccionat consignat manualment (UC-23) i d'una devolució (UC-28).

**Codi revisat:** `ManualPaymentService`, `ManualPaymentPayloadBuilder`, `ManualPaymentInvoiceRepository`, `PaymentService` i `PaymentRepository`. L'endpoint genèric `public/api/payments/register.php` construeix `PaymentService` directament; no acredita, per si sol, la connexió de la pantalla d'intranet amb el servei manual.

## 1. Fitxa del cas d'ús

| Camp | Dades i comportament |
| --- | --- |
| Actor principal | Operador de gestió amb permisos, encara pendents d'acreditar en la integració de la pantalla. |
| Disparador | S'ha verificat l'ingrés d'una transferència i cal aplicar-lo a una factura identificada. |
| Precondició | Factura existent; confirmació bancària de l'entrada econòmica i identificació inequívoca de l'operació. **El servei no consulta el banc per verificar-la.** |
| Identificadors acceptats | UUID o número visible de la factura, localitzats amb `ManualPaymentInvoiceRepository`. |
| Entrades obligatòries del constructor | `amount`/`import`/`pagament` numèric positiu i `movement_date`/`data_pag`/`dataPag` no buida. |
| Entrades addicionals | `method=TRANSFERENCIA` per defecte (el builder també admet `MANUAL`); `reference`/`referencia`/`referencia_bancaria`, `bank`/`banc`, `notes` i `allocation_type`. |
| Efecte | Moviment `CHARGE`, `source_channel=INTRANET`, assignació `INVOICE_PAYMENT` per defecte i recàlcul de `factura.ESTAT_COBRAMENT`. |

### 1.1. Flux principal concret

1. L'operador confirma externament que l'abonament bancari existeix, en comprova l'import, la referència i el pagador, i determina a quina factura correspon. **Aquests controls de conciliació són requisits del procés objectiu, no comprovacions automàtiques presents al builder.**
2. `ManualPaymentService::registerByUuid()` o `registerByNumVisible()` rebutja un identificador buit i consulta la factura en BD; si no existeix, no passa cap moviment a `PaymentService`.
3. `ManualPaymentPayloadBuilder` normalitza l'import a dues decimals, força `movement_type=CHARGE`, `source_channel=INTRANET` i crea una única assignació per l'import a la factura.
4. Amb referència, genera `TRANSFERENCIA|REF:<referència>` com a clau idempotent; sense referència, usa mètode + factura + dia + import + banc. La **unicitat real** de la referència ha de quedar validada al circuit bancari.
5. `PaymentService::registerPayment()` valida el payload, cerca la clau en transacció i, si és nova, enregistra el moviment i l'assignació a `payment_transaction`/`payment_allocation`. Si ja existeix, retorna el mateix `uuid_payment`.
6. `PaymentRepository` calcula l'import cobrat net i actualitza l'estat de la factura; el servei manual retorna UUID de pagament i identificadors de factura.

### 1.2. Alternatives, errors i punts de control

| Escenari | Regla documentada |
| --- | --- |
| T1. Transferència parcial | L'estat de cobrament passa a `PARTIAL` si el net és positiu i inferior al total. |
| T2. Transferència que completa l'import pendent | Estat `PAID` quan el net equival al total. |
| T3. Transferència superior al pendent | El calculador pot marcar `OVERPAID`; la gestió de l'excés requereix el cas específic UC-104. |
| T4. Reintent mateixa clau | **A main**, PaymentService comprova el hash V1/V2 de la petició completa, incloses factura/assignacions; mateixa K amb import/destí diferents → CONFLICT, no reús. Identitat del fet bancari entre K diferents, prova del pagador i saldo disponible continuen pendents. |
| E1. Factura absent o identificador buit | Rebuig abans del registre econòmic. |
| E2. Import no positiu, mètode invàlid o data absent | Rebuig pel builder. |
| **P1. Diverses factures en una transferència** | El builder manual genera una assignació a una sola factura. El validador/repositori genèrics accepten diverses assignacions, però el repartiment d'una transferència entre factures necessita un cas/contracte específic (UC-105); **no està resolt per aquest constructor**. |
| **P2. Referència coincident entre operacions diferents** | Una clau per només referència pot recuperar un moviment d'una altra factura si la referència no és globalment única. Cal conciliació per import, emissor i factura i bloqueig del conflicte. |
| **P3. Canals i auditoria** | El servei no valida permisos d'usuari ni executa la conciliació bancària; el contracte final de pantalla, l'auditoria funcional i el procediment de revisió estan pendents. |

**Proves localitzades, no executades:** `ManualPaymentServiceTest::testRegistersManualPaymentAgainstExistingInvoiceByUuid`, `testRegistersManualPaymentByVisibleInvoiceNumber`, `testRejectsUnknownInvoiceBeforeRegisteringPayment`.

### 1.3. Revisió: identificar l'ingrés i les inscripcions — PENDENT

Una transferència bancària pot cobrir una o diverses inscripcions; `ManualPaymentPayloadBuilder` actual fa **una assignació a una factura**, sense `ID_INSC`. Abans de confirmar-la com a distribuïda cal validar import bancari i titular, decidir imports per participant i registrar **una atribució per inscripció** vinculada a la mateixa `UUID_PAYMENT` i, si pertoca, a l'assignació per factura. L'import atribuït per una transferència no ha de superar l'import real disponible ni repetir-se en una reclamació o un callback ja registrat. La distribució a diverses factures requereix contracte propi i no es pot deduir de les relacions `fact_rels`.

[Model i invariants de conciliació](00-revisio-moviments-inscripcions.md).

### 1.4. Contrast amb «Passar pagaments» i transferència multifactura — integració pendent

**Flux real de la intranet (xat original i documentació del procediment):** la persona operadora obre `/alumnes/pagaments/`, tria ALUMNE o GRUP i cerca amb **un sol criteri** entre NIF/NIE, codi regal i número de factura. La fila mostra `A PAGAR`, `PAGAT`, import nou `PAGAMENT`, `DATA PAG`, `BANC`, observacions, fracció i accions. El JS valida visualment import, data i banc i crida per `GET` a `ajax/alumnes/efectuarPagament.php`; aquest crida `efectuarPagament(...)` al llegat. Si hi ha una factura anterior, el llegat pot entrar a `efectuarPagamentFacturaGenerada(...)` i actualitzar `factures`/inscripcions. **Aquests passos són el circuit antic, no l'adaptador SIF ja implementat.** El canal final ha de passar a POST autoritzat, validació al servidor i sincronització del llegat després del commit SIF; no ha de modificar les dades fiscals de la factura emesa.

**T-MULTI — una transferència real paga diverses factures ja emeses (confirmat al xat original):** després d'identificar l'ingrés bancari una sola vegada, l'operador selecciona cadascuna de les factures vigents i indica l'import exacte que se li assigna. La suma de `payment_allocation.IMPORT_ASSIGNAT` ha de coincidir amb l'import real destinat a factures; si hi ha excés o import encara no assignat, cal tramitar UC-104 sense falsejar el repartiment. Es registra **un sol `payment_transaction`** amb referència bancària original i N assignacions, evitant N cobraments bancaris ficticis. `ManualPaymentPayloadBuilder` només produeix una assignació: la distribució multifactura és un contracte objectiu d'UC-105, no una capacitat acreditada de la ruta manual UC-22. La distribució entre inscripcions d'una factura de grup, quan existeixi, també necessita l'atribució monetària detallada; `fact_rels` per si sola no la quantifica.

**T-PRE — factura anterior detectada:** tant si és ordinària com `EMESA_ABANS_COBRAMENT=1`, la transferència es registra amb `registerPayment()` contra l'UUID de factura existent. Buscar per CIF, IDPAG o número visible no autoritza crear-ne una de nova quan ja hi ha cobertura de les inscripcions. Si la venda facturable encara no té factura, el circuit d'emissió simultània amb `payment` és un altre camí (UC-01), **no** una crida que faci aquest builder de factura existent.

**T-DEDUP — referència i conciliació global:** abans de seleccionar el tipus `INVOICE_PAYMENT`, `INSTALLMENT_PAYMENT` o `CLAIM_PAYMENT`, cal buscar el **fet bancari original** en tots els canals i en les operacions de cobrament ja registrades. Les claus actuals `TRANSFERENCIA|REF:<ref>` i `CLAIM|REF:<ref>` poden ser diferents per al mateix ingrés; una cerca només dins la família de claus no impedeix duplicar-lo. Amb referència absent, factura+dia+import+banc és una heurística de reintent, no prova d'unicitat bancària: exigir confirmació humana/identificador propi d'entrada bancària si hi ha col·lisió possible. Una clau igual amb factures o imports nous és conflicte, no reintent equivalent; la comparació completa del payload encara no està acreditada en PaymentService.

**T-FALLA — integració i correus:** si el SIF confirma `UUID_PAYMENT` però fallen els updates de resum al llegat, conservar el moviment i obrir incidència de sincronització/reintent idempotent. No tornar a registrar l'ingrés ni enviar una altra factura. Quan el pagament s'ha aplicat, el correu ha de donar accés autoritzat al document/PDF/QR de la factura corresponent; si hi ha una incidència documental, no prometre un PDF disponible.

### 1.5. Proves d'acceptació addicionals (no executades)

| ID | Escenari | Resultat a acreditar |
| --- | --- | --- |
| TR-01 | Transferència sobre factura ordinària i sobre factura prèvia d'empresa | Únic moviment associat a UUID_FACTURA existent; cap emissió fiscal repetida. |
| TR-02 | Una entrada bancària reparteix imports entre dues factures | Un UUID_PAYMENT real, dues assignacions explícites, suma reconciliada; variant multifactura pendent d'implementar. |
| TR-03 | Mateix ingrés cercat primer com a transferència i després com a reclamació | Detecció transversal i cap segon CHARGE, encara que canviï el prefix de la clau. |
| TR-04 | Referència bancària igual per imports o factures diferents | Conflicte i revisió, no retorn idempotent silenciós. |
| TR-05 | Transferència sense referència, mateix dia/import/banc | Dues operacions legítimes no es fusionen per una heurística; exigir identificador de banc o revisió. |
| TR-06 | Transferència superior al pendent o assignacions que no sumen import disponible | No marcar pagada la factura per força; excés/pendent explicitat i UC-104. |
| TR-07 | Error de sincronització després del commit del cobrament SIF | Moviment preservat, incidència i reintent de resum sense duplicar cobrament. |
| TR-08 | Operador sense permís o data/import modificats al navegador | Rebuig al servidor abans de registrar cap moviment. |
## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Operador autoritzat" as O
rectangle "SIF PrisMa" {
 usecase "UC-22\nRegistrar transferència" as Tr
 usecase "Identificar factura\ni referència bancària" as Match
 usecase "UC-02\nRegistrar cobrament\nsobre factura" as Pay
 usecase "UC-105\nRepartir una transferència\nentre factures" as Split
}
O --> Tr
Tr ..> Match : <<include>>
Tr ..> Pay : <<include>>
O --> Split
note bottom of Split
  Variant no implementada
  pel builder manual d'una factura
end note
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Operador autoritzat"]
  subgraph SIF_BOX["SIF PrisMa"]
    uc_0(["UC-22<br/>Registrar transferència"])
    uc_1(["Identificar factura<br/>i referència bancària"])
    uc_2(["UC-02<br/>Registrar cobrament<br/>sobre factura"])
    uc_3(["UC-105<br/>Repartir una transferència<br/>entre factures"])
  end
  actor_0 --> uc_0
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  actor_0 --> uc_3
```

## 3. Diagrama de classes — adaptador de transferència

```mermaid
classDiagram
direction LR
class ManualPaymentService {
 +registerByUuid(sifDb,uuidFactura,input) array
 +registerByNumVisible(sifDb,numVisible,input) array
 -registerForInvoice(invoice,input) array
}
class ManualPaymentInvoiceRepository {
 +findByUuid(db,uuid,forUpdate) array
 +findByNumVisible(db,number,forUpdate) array
}
class ManualPaymentPayloadBuilder {
 +forExistingInvoice(uuidFactura,input) array
}
class PaymentService {
 +registerPayment(payload) array
}
class PaymentPayloadValidator {
 +validate(payload) array
}
class PaymentRepository {
 +findByIdempotencyKey(db,key,forUpdate) array
 +createPayment(db,payload) array
}
class PaymentStatusCalculator {
 +calculate(total,charges,refunds) string
}
ManualPaymentService --> ManualPaymentInvoiceRepository : localitza factura
ManualPaymentService --> ManualPaymentPayloadBuilder : prepara CHARGE
ManualPaymentService --> PaymentService : registra
PaymentService --> PaymentPayloadValidator : valida
PaymentService --> PaymentRepository : transacció de pagament
PaymentRepository --> PaymentStatusCalculator : estat factura
```

## 4. Diagrama de seqüència — transferència identificada per número visible

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as Pantalla/conciliació bancària [pendent]
participant M as ManualPaymentService
participant IR as ManualPaymentInvoiceRepository
participant B as ManualPaymentPayloadBuilder
participant PS as PaymentService
participant PR as PaymentRepository
participant DB as BD SIF
O->>UI: Confirmar ingrés bancari i identificar factura
Note over O,UI: Comprovació bancària efectiva fora del servei analitzat
UI->>M: registerByNumVisible(db,numVisible,input)
M->>IR: findByNumVisible(db,numVisible)
IR->>DB: SELECT factura
alt Factura absent
 IR-->>M: null
 M--xUI: Error de validació
else Factura existent
 IR-->>M: factura
 M->>B: forExistingInvoice(UUID,input)
 alt Import/data/mètode invàlids
  B--xM: Error de validació
  M--xUI: Error
 else Payload admès
  B-->>M: CHARGE, TRANSFERENCIA, reference, allocations
  M->>PS: registerPayment(payload)
  PS->>PR: findByIdempotencyKey(key,true)
  alt Reintent
   PR-->>PS: Pagament anterior
  else Moviment nou
   PS->>PR: createPayment(payload)
   PR->>DB: INSERT payment_transaction i payment_allocation
   PR->>DB: UPDATE factura.ESTAT_COBRAMENT
  end
  PS-->>M: UUID pagament i indicador reutilització
  M-->>UI: UUID pagament i factura
  UI-->>O: Resultat registrat
 end
end
```

### 4.1. Seqüència — una transferència, dues factures (OBJECTIU; no implementada pel builder manual)

```mermaid
sequenceDiagram
autonumber
actor O as Gestió
participant UI as Passar pagaments [adaptador pendent]
participant Bank as Evidència ingrés bancari
participant Rec as Conciliació intercanal [DISSENY]
participant Pay as PaymentService [existent]
participant DB as payment_transaction/payment_allocation
O->>UI: Registrar transferència per dues factures
UI->>Bank: Verificar una entrada, titular, import i referència
UI->>Rec: Buscar ingrés també en CLAIM/FRACCIO/Redsys
alt Moviment real ja registrat
 Rec-->>UI: UUID_PAYMENT existent o conflicte a revisar
 UI-->>O: Reutilitzar/conciliar sense duplicar CHARGE
else Ingrés nou i dues factures vigents
 UI->>UI: Validar imports parcials i suma total disponible
 UI->>Pay: registerPayment(CHARGE, allocations=[factura A, factura B])
 Pay->>DB: Un CHARGE i dues assignacions en transacció
 Pay-->>UI: UUID_PAYMENT únic
 UI-->>O: Cobraments atribuïts, sincronització llegada posterior
end
Note over UI,Rec: La verificació bancària, la conciliació transversal i l'adaptador multifactura encara no consten com a codi integrat.
```
### 4.2. Acció independent: identificar una transferència única abans de registrar-la per factura — DISSENY/LECTURA

**Actor/disparador:** gestió rep una línia bancària per import total, referència, compte i pagador, possiblement destinada a diverses factures. **Precondicions:** prova externa d'**una entrada real**, identitat de l'operació bancària independent de la referència lliure del remitent i permís sobre els recursos. **Postcondició:** ingrés reconegut per identitat externa, amb `UUID_PAYMENT` SIF existent o estat pendent de registre, i conjunt de factures candidates encara **sense marcar-les pagades**. Si la mateixa transferència ja consta assignada només a A, seleccionar B **no** registra un segon ingrés ni garanteix que existeixi saldo per B.

**Límit PHP contrastat:** `ManualPaymentPayloadBuilder::idempotencyKey()` usa `TRANSFERENCIA|REF:<reference>` en qualsevol factura quan `reference` és present. **A main, PaymentService comprova el hash de la petició completa per clau i rebutja la segona assignació B/100 quan K continua sent TRANSFERENCIA|REF:TRF-1 i l'original correspon a A/100**: retorna CONFLICT i no afegeix tram B, en lloc de l'UUID aliè aparentment correcte possible a la branca documental antiga. Aquest control no resol una única entrada bancària repartida entre factures ni les dues transferències reals diferents amb la mateixa referència textual. Vegeu [UC-02, 5.3](uc-002-registrar-cobrament-factura.md).

```plantuml
@startuml
left to right direction
actor "Gestió de cobraments" as G
actor "Banc / extracte verificat" as B
rectangle "SIF PrisMa — UC-22 / IDENTIFICAR ENTRADA (DISSENY)" {
 usecase "Identificar transferència externa única" as Identify
 usecase "Comprovar import total, compte,\nidentificador bancari i titular" as Bank
 usecase "Cercar UUID_PAYMENT i totes\nles assignacions ja registrades" as Search
 usecase "UC-02\nRegistrar un CHARGE només si és entrada nova" as New
 usecase "UC-56/105\nAssignar o repartir l'entrada ja existent" as Existing
}
G --> Identify
B --> Bank
Identify ..> Bank : <<include>>
Identify ..> Search : <<include>>
G --> New
G --> Existing
@enduml
```

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant Bank as Banc / extracte [EVIDÈNCIA EXTERNA]
participant R as ExternalBankReceiptResolver [DISSENY]
participant DB as payment_transaction + payment_allocation [LECTURA]
participant N as UC-02 registre ingrés nou [PHP/guard PENDENT]
participant A as UC-56/105 assignació ingrés existent [DISSENY]
G->>R: identificarTransferència(externalEventId,reference,amount,bank,holder)
R->>Bank: Comprovar operació bancària única, import i pagador
alt No existeix prova de l'abonament o titular incompatible
 Bank-->>R: NOT_VERIFIED/CONFLICT
 R-->>G: No registrar CHARGE, no atribuir cap factura
else Entrada real confirmada
 Bank-->>R: Event bancari E, import total i titular
 R->>DB: Cercar UUID_PAYMENT per identitat externa i totes les assignacions
 alt No existeix entrada SIF i referència no col·lideix amb una altra operació
  DB-->>R: Cap moviment previ
  R-->>G: Entrar per UC-02/105 segons factures/import total [OBJECTIU]
  opt Gestió confirma import total i factures
   G->>N: Registrar UNA entrada amb assignacions justificades
   N-->>G: UUID_PAYMENT únic o incidència
  end
 else Existeix entrada SIF amb el mateix event bancari
  DB-->>R: UUID_PAYMENT preexistent, import registrat i trams actuals
  alt Import SIF no coincideix amb import total bancari
   R-->>G: CONFLICT de quantia: reconciliar original abans de repartir res
  else Import SIF coincideix
   R-->>G: Reutilitzar UUID_PAYMENT i mostrar trams assignats/pending
   opt Hi ha quantia real restant i factura destí validada
    G->>A: UC-56/105 sobre UUID_PAYMENT existent [writer PENDENT]
    A-->>G: Nova assignació o incidència, mai nou CHARGE
   end
  end
 else Mateixa referència lliure però distint event bancari
  DB-->>R: Clau textual coincident, però una altra entrada real
  R-->>G: CONFLICT de clau actual, desambiguar event, no fusionar els ingressos
 end
end
Note over R,A: El resolvedor de fet bancari i l'assignació de moviment existent no estan implementats als serveis PHP revisats.
```

| Prova pendent | Escenari | Resultat exigible |
| --- | --- | --- |
| TR-09 | Entrada externa de 200 €, registre SIF `CHARGE=200` amb assignació A/100 i B pendent | Repartir els 100 restants sobre el mateix UUID després de controlar saldo; no tornar a registrar CHARGE. |
| TR-10 | Entrada bancària 200 € però registre SIF original `CHARGE=100` assignat íntegrament a A | Incidència de quantia banc/SIF; no afirmar que els 100 restants ja són un saldo del moviment de 100 fins a conciliar el registre inicial. |
| TR-11 | Alta A/100, després B/100 amb mateixa referència TRF-1 | **PHP main:** segon payload amb factura B → CONFLICT per hash V1/V2; no marcar B pagada, ni crear CHARGE nou sobre el mateix fet extern. |
| TR-12 | Dues transferències diferents tenen la mateixa referència lliure `MATRICULA` | Contrastar dos events bancaris reals; la clau textual actual no els desambigua i no s'ha de declarar que són un únic ingrés. |

## 5. Traçabilitat

[Fitxa anterior UC-22](../06-fitxes-funcionals/uc-022.md) · [UC-02 pagament](uc-002-registrar-cobrament-factura.md) · [ManualPaymentService](../../sif/src/Service/ManualPaymentService.php) · [ManualPaymentPayloadBuilder](../../sif/src/Service/ManualPaymentPayloadBuilder.php) · [PaymentRepository](../../sif/src/Repository/PaymentRepository.php) · [ManualPaymentServiceTest](../../sif/tests/Integration/ManualPaymentServiceTest.php).

**Pendent:** conciliació bancària, permisos, política de referències, comprovació de peticions idempotents contradictòries i assignacions múltiples.


</details>
