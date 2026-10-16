# UC-107 · Detectar una inscripció duplicada i evitar efectes econòmics dobles

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-107.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-107/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-107/README.md).

Definir identitat persona/producte/edició, bloquejar abans de generar efectes i recuperar doble POST és el flux requerit; idempotència per la mateixa DS_ORDER no cobreix dues ordres diferents.

**Frontera funcional:** inscripcioDuplicada.php accepta GET/POST i consulta DNI/curs/edició, sense autorització ni CSRF localitzats al handler; pot retornar ID i invoca num_rows() com a mètode. No aporta lock/unicitat per dues DS_ORDER diferents. És una bretxa documental i de codi pendent, no un flux corregit.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-107 classes · contrast parcial](../../documentacio/04-casos-us/UC-107/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-107/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-107/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-107 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-107/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-107/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-107/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-107 activitats · contrast parcial](../../documentacio/04-casos-us/UC-107/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-107/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-107/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Escenari FINAL conservat i delimitat, sense acreditació d’execució completa. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** DISSENY_PARCIAL.

Definir identitat persona/producte/edició, bloquejar abans de generar efectes i recuperar doble POST és el flux requerit; idempotència per la mateixa DS_ORDER no cobreix dues ordres diferents.

**Correspondència amb la fitxa:** `UC107-FLOW-001`, `UC107-COMP-001`, `UC107-FISC-001`, `UC107-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-107.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-107.** Idempotència pel mateix DS_ORDER no evita dues altes amb ordres diferents. La PR de precheck/mutex és parcial i no s'atribueix al writer local.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-107/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** comparar **persona, producte i edició** abans de crear o recuperar una reserva. Una petició equivalent reutilitza l'operació/inscripció anterior i no crea un segon `IDPAG`, enllaç de pagament, factura, cobrament ni comunicació contradictòria. **Decisió pendent al catàleg:** combinació exacta de document/correu/persona, producte i edició que defineix duplicat, i estats que permeten una nova alta.

**Estat:** `RedsysPaymentIntentService::create()` compara dades i snapshot en reutilitzar **el mateix `DS_ORDER`**; `InvoiceService` i `PaymentService` disposen de claus d'idempotència pròpies, però **cap d'aquestes defenses comprova per si sola que una persona no hagi creat dues inscripcions diferents a la mateixa edició**. `LegacyCourseSnapshotRepository::findInscriptionByIdpag()` recupera la primera inscripció d'un `IDPAG` sense un contracte universal de detecció de duplicats. La unicitat comercial per persona/producte/edició és **orquestració pendent**.

## 1. Fitxa funcional específica

| Element | Regla |
| --- | --- |
| Actors | Persona que es vol inscriure, ecommerce, gestió i procés d'importació en lot UC-113; els processos asíncrons també han de respectar l'operació d'origen. |
| Clau funcional objectiu | Identitat de la persona acreditada, producte/curs i **edició** i estats rellevants. No convertir el mateix correu electrònic en identitat jurídica universal ni considerar una mateixa `IDPAG` prova absoluta de duplicació de cobrament. |
| Existències a comparar | Reserva provisional/expirada, inscripció acadèmica activa/baixa, intenció TPV pendent/confirmada, factures existents, `UUID_PAYMENT` real, assignacions i snapshots de canvi de curs. |
| Efecte de reintent equivalent | Tornar `UUID_OPERATION`, `ID_INSC`, reserva i `DS_ORDER` anterior quan sigui apropiat; **no crear una segona intenció amb dades contradictòries**. |
| Efecte d'inscripció realment nova | Quan la política comercial permet una segona inscripció (nova edició, substitució autoritzada o baixa prèvia segons regla), és una **nova operació traçada**, no un reintent de la primera amb una clau forçada. |
| Persistència pendent | `commercial_operation` i `capacity_reservation` estan definides; falta el comparador i una regla d'unicitat/lock de negoci sobre persona+producte+edició+estat que tingui en compte el llegat. |
| Efecte monetari | Detectar dos registres no significa dos ingressos: només `payment_transaction`/referència bancària permet saber si hi ha un o dos `CHARGE` reals. No esborrar, refundar o duplicar diners per una detecció acadèmica automàtica. |

### 1.1. Flux objectiu

1. Abans de confirmar UC-106, el canal normalitza identitat, producte i edició amb la política acordada; no exposa a un tercer si una altra persona té matrícula per coincidència de correu o document.
2. El detector **pendent** cerca en `commercial_operation`, l'alta llegada, les reserves i les relacions fiscals si existeix una operació equivalent, en curs, ja completada, cancel·lada o canviada. La consulta es fa amb control de concurrència perquè dues peticions paral·leles no superin ambdues la comprovació.
3. Si és un **retry equivalent**, retorna la mateixa reserva i intenció quan escau; `RedsysPaymentIntentService` sí que rebutja reús de `DS_ORDER` amb import, origen, snapshot, terminal o venciment diferents.
4. Si s'ha cobrat una operació anterior, retorna el resultat de factura/pagament ja emesos al titular autoritzat i no crea nova `payment_transaction`; si només existeix una reserva vençuda, aplica UC-121/115 abans de crear una nova.
5. Si hi ha dues sol·licituds diferents però legítimes segons estats i edicions, crea un **nou** `UUID_OPERATION` amb causa i snapshots propis, sense reutilitzar una clau de l'altra compra.
6. Si la BD llegada mostra doble inscripció però només un cobrament, inicia incidència i conciliació UC-53/105; no duplica l'entrada bancària per quadrar els dos registres acadèmics.
7. El resultat correlaciona `ID_INSC`, `IDPAG`, `UUID_OPERATION`, `UUID_INTENT`, `UUID_FACTURA` i `UUID_PAYMENT` que realment existeixin, sense donar-los per creats en una reserva provisional.

### 1.2. Matriu de proves

| Entrada | Resultat |
| --- | --- |
| Mateixa persona, curs i edició: doble clic simultani | Una operació/reserva/inscripció, reús o conflicte, mai dues places confirmades; cal clau/lock de negoci. |
| Mateixa persona i curs, edició diferent | No deduir duplicat; són serveis/edicions potencialment diferents. |
| Mateix correu, dos docents diferents | No fusionar matrícules només pel correu; verificar identitat legítima i privacitat. |
| Inscripció antiga donada de baixa i nova petició | Seguir la regla de reobertura/nova alta per estat, encara pendent de decisió; no reutilitzar una reserva caducada silenciosament. |
| Mateixa `DS_ORDER`, snapshot fiscal diferent | El servei d'intencions **existent** rebutja contradicció; no crear factura sobre els nous imports. |
| Dos `DS_ORDER` diferents per una única persona/edició | La deduplicació per `DS_ORDER` no és suficient; cal comparar clau funcional abans del checkout. |
| Dues matrícules llegades, un `UUID_PAYMENT` real | No fabricar segon `CHARGE`; reparar l'alta i l'atribució mitjançant expedient, preservant factures immutables. |

**Pendents:** política de clau funcional per persona/edició, estats de reingrés, comprovació sobre BD llegada, lock/unicitat concurrent, importacions en lot, permisos, divergències acadèmiques i proves de callbacks duplicats.

### 1.3. Duplicació funcional a les pantalles llegades i cobertura fiscal diferent

**Origen d'una duplicació no detectada per Redsys.** El procediment `Generar factura abans de pagar` acumula `idsInsc` al JS en repetir el pas de selecció, i en el circuit de `Passar pagaments` no hi ha un control idempotent visible contra el doble clic. Això dona dues classes d'error: **la mateixa inscripció repetida en el payload d'una factura** i **dues files diferents d'inscripció per la mateixa persona/edició**. S'han de comprovar separadament. Normalitzar i deduplicar `ID_INSC` al servidor abans de construir línies evita la primera, però no resol la segona si s'han creat dos `ID_INSC` vàlids sintàcticament.

**Idempotència per nivell, amb abast estricte.** `RedsysPaymentIntentService::create()` compara snapshot, import, origen i venciment quan ja existeix **el mateix `DS_ORDER`**; no garanteix una sola reserva per persona/edició quan dos intents tenen ordres diferents. `InvoiceService` deduplica per clau d'emissió i `PaymentService` per clau econòmica: tampoc substitueixen la comprovació de matrícula comercial. `IDPAG` pot compartir-se entre membres de grup o entre intents/fraccions, de manera que **no és una clau global d'identitat de persona ni de moviment bancari**.

**Decisió prèvia i reparació posterior.** En detectar dues altes de la mateixa edició, recuperar curs, edició, subjecte real, estat acadèmic, `DS_ORDER`, `UUID_FACTURA` i `UUID_PAYMENT` de cadascuna. Una reserva vençuda i una matrícula activa no són necessàriament dues compres indegudes; un canvi de curs o una baixa pot fer legítima una nova alta segons una política que **continua pendent**. Si ja hi ha dos cobraments bancaris, no esborrar-ne cap per fusionar matrícules: classificar sobrant/devolució/assignació amb UC-104/28/105. Si hi ha un ingrés i dues files acadèmiques, reparar la inscripció que correspongui sense crear un segon `CHARGE`.

### 1.4. Proves de deduplicació en dos nivells (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| DU-107-01 | El navegador envia `idsInsc=[11,11]` per repetir el pas | Una sola línia per `ID_INSC`, total reconstruït al servidor. |
| DU-107-02 | Dues altes diferents per la mateixa persona/edició amb dues `DS_ORDER` | Detector funcional/decisió sobre estats; no suposar que Redsys les deduplica. |
| DU-107-03 | Dos membres del grup comparteixen `IDPAG` | Dues persones/inscripcions legítimes, sense fusió per identificador de pagament. |
| DU-107-04 | Una matrícula de baixa i una altra alta posterior | Aplicar política de reobertura/nova alta, sense conclusió automàtica de duplicat. |
| DU-107-05 | Dues inscripcions, un sol cobrament real | Conciliar l'alta i un únic `UUID_PAYMENT`; no fabricar ingrés addicional. |
| DU-107-06 | Dues inscripcions i dos cobraments reals | Conservar ambdós fets i resoldre el segon fons amb expedient econòmic específic. |

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Alumne/comprador" as A
actor "Gestió autoritzada" as G
rectangle "SIF · control d'inscripcions duplicades" {
 usecase "UC-107\nComprovar inscripció duplicada" as Main
 usecase "Comparar identitat, producte, edició i estats" as Match
 usecase "Reutilitzar operació equivalent" as Reuse
 usecase "UC-106\nCrear reserva només si és nova" as New
 usecase "UC-53\nConciliar duplicat acadèmic o econòmic" as Reconcile
}
A --> Main
G --> Main
Main ..> Match : <<include>>
Reuse ..> Main : <<extend>> (retry equivalent)
A --> New
G --> Reconcile
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Alumne/comprador"]
  a_1["Gestió autoritzada"]
  subgraph SIF_BOUNDARY["SIF · control d'inscripcions duplicades"]
    u_0(["UC-107<br/>Comprovar inscripció duplicada"])
    u_1(["Comparar identitat, producte, edició i estats"])
    u_2(["Reutilitzar operació equivalent"])
    u_3(["UC-106<br/>Crear reserva només si és nova"])
    u_4(["UC-53<br/>Conciliar duplicat acadèmic o econòmic"])
  end
  a_0 --> u_0
  a_1 --> u_0
  u_0 -.->|include| u_1
  u_2 -.-> u_0
  a_0 --> u_3
  a_1 --> u_4
```

## 3. Classes: validador de checkout existent vs detector pendent

```mermaid
classDiagram
direction LR
class EnrollmentDuplicateDetectionService {
 <<DISSENY: no implementada>>
 +findMatching(person,product,edition,statuses) matches
 +reuseOrBlock(command) result
}
class LegacyEnrollmentLookupGateway {
 <<DISSENY: integració de llegat pendent>>
 +findByIdentityAndEdition(criteria) rows
}
class CommercialOperationRepository {
 <<DISSENY: SQL existent, writer no acreditat>>
 +findByBusinessKey(db,key) operation
}
class RedsysPaymentIntentService {
 <<PHP existent: dedup per DS_ORDER>>
 +create(db,input) array
}
class RedsysPaymentIntentRepository {
 <<PHP existent>>
 +findByDsOrder(db,dsOrder) array
}
class PaymentService {
 <<PHP existent: dedup per IDEMPOTENCY_KEY>>
 +registerPayment(payload) array
}
EnrollmentDuplicateDetectionService --> LegacyEnrollmentLookupGateway : persona i edició
EnrollmentDuplicateDetectionService --> CommercialOperationRepository : estats de reserva
RedsysPaymentIntentService --> RedsysPaymentIntentRepository : comparació de DS_ORDER
```

**No** existeix una dependència PHP demostrada de `RedsysPaymentIntentService` al detector de duplicats acadèmics; el mateix `DS_ORDER` és un altre nivell d'idempotència.

## 4. Seqüència — dos clics i una sola matrícula (DISSENY)

```mermaid
sequenceDiagram
autonumber
actor A as Alumne
participant UI as Ecommerce [pendent]
participant D as EnrollmentDuplicateDetectionService [DISSENY]
participant L as Inscripcions llegades
participant O as commercial_operation [SQL, writer pendent]
participant R as EnrollmentReservationService [DISSENY]
participant I as RedsysPaymentIntentService [PHP]
A->>UI: Comprar curs/edició (primer clic)
UI->>D: reuseOrBlock(persona,producte,edició,requestId)
D->>L: Cercar inscripció amb estats rellevants i lock
D->>O: Cercar operació comercial equivalent
alt Reserva anterior activa i mateixa comanda
 O-->>D: UUID_OPERATION original
 D-->>UI: Reutilitzar ID_INSC/operació/intenció quan existeixi
else Matrícula anterior contradictòria o pagada
 D-->>UI: Bloqueig/incidència, no crear segon pagament
else Sense operació equivalent
 D->>R: reserve(command) amb clau de negoci única
 R-->>D: UUID_OPERATION i ID_INSC nous
 D-->>UI: Reserva única
 A->>UI: Confirmar pagament
 UI->>I: create(DS_ORDER,snapshot congelat)
 I-->>UI: UUID_INTENT PENDING o reús equivalent
end
Note over D,I: Per a dos clics paral·lels, les consultes objectiu requereixen unicitat/lock, el codi actual només deduplica DS_ORDER.
```

## 5. Traçabilitat

[UC-107 original](../06-fitxes-funcionals/uc-107.md) · [UC-106 reserva](uc-106-crear-reserva-abans-pagament.md) · [UC-115 aforament original](../06-fitxes-funcionals/uc-115.md) · [UC-25a IDPAG](uc-025a-comprovar-idpag-duplicats.md) · [UC-53 conciliació](uc-053-detectar-resoldre-divergencies.md) · [RedsysPaymentIntentService](../../sif/src/Service/RedsysPaymentIntentService.php) · [Migració comercial](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql).


</details>
