# UC-112 · Congelar preu, descompte, places i classificació fiscal abans del TPV

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-112.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-112/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-112/README.md).

CommercialOfferService persisteix operació/oferta i el guard lliga fiscalitat al payload; la intenció conserva snapshot i compara reús; aquests controls no acrediten plaça reservada ni totes les variants/receptors.

**Frontera funcional:** No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-112 classes · contrast parcial](../../documentacio/04-casos-us/UC-112/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-112/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-112/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-112 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-112/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-112/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-112/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-112 activitats · contrast parcial](../../documentacio/04-casos-us/UC-112/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-112/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-112/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

CommercialOfferService persisteix operació/oferta i el guard lliga fiscalitat al payload; la intenció conserva snapshot i compara reús; aquests controls no acrediten plaça reservada ni totes les variants/receptors.

**Correspondència amb la fitxa:** `UC112-FLOW-001`, `UC112-COMP-001`, `UC112-FISC-001`, `UC112-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-112.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-112.** El snapshot pre-TPV congela imports i classificació als canals coberts; no demostra aforament, legitimitat del receptor ni caducitat de tots els productes.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-112/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** abans de crear una intenció Redsys s'ha de persistir un snapshot **versionat** de producte, edició, places, import, descompte, pagador, receptor i tractament fiscal; el callback no recalcula dades vives. La fitxa base deixa pendent **quan es bloquegen plaça i preu, quant dura el snapshot i quina divergència obre incidència**.

**Codi comprovat:** `RedsysPaymentIntentService::create()` requereix un array `snapshot` no buit i serialitzable, desa `SNAPSHOT_JSON` amb `DS_ORDER`, `EXPECTED_AMOUNT`, `CURRENCY`, `TERMINAL`, `SOURCE_TYPE/ID`, `CREATED_BY` i `EXPIRES_AT`. Si es rep una altra petició amb **el mateix `DS_ORDER`**, compara import, origen, snapshot JSON canònic i altres dades i rebutja contradiccions. `RedsysCallbackService::assertMatchesIntent()` verifica **import, divisa i terminal** del callback, però **no comprova per si sol plaça, preu base, descompte ni classificació fiscal**. `commercial_operation` defineix `PRICE_SNAPSHOT_JSON`, `CAPACITY_SNAPSHOT_JSON` i `TAX_SNAPSHOT_JSON`. Els fluxos Redsys de curs, pack, regal, grup, USOC i Alumne PrisMa ja disposen de stagers que persisteixen l'operació comercial abans de crear la intenció. A més, `CommercialTaxSnapshotGuard` vincula l'emissió posterior al `TAX_SNAPSHOT_JSON` congelat abans de reservar numeració fiscal. Continuen parcials la confirmació del receptor, la reserva/capacitat i l'esquema/versionat uniforme de tots els snapshots.

## 1. Fitxa específica

| Element | Contracte i límit |
| --- | --- |
| Actors | Canal de venda, comprador/pagador, responsable tècnica de classificació i worker de callback. Les dades fiscals provisionals del receptor no s'han de confondre amb les definitives per emetre. |
| Entrada congelada objectiu | `UUID_OPERATION`, producte/edició, participants, reserva/places, base/descompte/total amb regla i versió, pagador, receptor fiscal, tractament impositiu revisat, moneda, terminal i data/expiració de vigència de l'oferta. |
| Persistència real de la intenció | `redsys_payment_intent.SNAPSHOT_JSON`, `DS_ORDER`, `EXPECTED_AMOUNT`, `CURRENCY`, `TERMINAL`, origen i venciment opcional. `RedsysPaymentIntentService` **no imposa schema complet** del JSON per producte/places/descompte/receptor/impostos. |
| Persistència comercial executable per canals Redsys coberts | `CoursePaymentCommercialStager`, `PackPaymentCommercialStager`, `GiftPurchaseCommercialStager`, `GroupInvoiceCommercialStager`, `UsocCommercialStager` i `PrismaStudentCourseCheckoutService` persisteixen `commercial_operation`/línies amb `PRICE_SNAPSHOT_JSON` i `TAX_SNAPSHOT_JSON` abans de crear o vincular la intenció. `CAPACITY_SNAPSHOT_JSON` i la confirmació completa del receptor no tenen la mateixa cobertura en tots els canals. |
| Idempotència de la intenció | Mateix `DS_ORDER` amb snapshot/total/origen/terminal/venciment equivalents → reús; diferència → `SifException::conflict`. **No evita** per si sola dues vendes del mateix inscrit amb dues ordres diferents (UC-107). |
| Resposta de Redsys | `RedsysCallbackService` exigeix signatura validada, intenció existent i coincidència exacta d'import, divisa i terminal; només després desarà notificació i encuarà feina autoritzada. **No** reserva plaça ni comprova fiscalitat comercial en aquesta funció. |
| Efecte fiscal/econòmic | Congelar snapshot i crear intenció **no** equival a facturar, cobrar o inscriure. Només el registre de la resposta real/worker ha de generar el moviment monetari i la factura que corresponguin, segons classificació aprovada. |

### 1.1. Flux objectiu amb nucli TPV existent

1. El canal reuneix dades del producte/edició, titular de la plaça, quantitat, receptor/pagador i règim fiscal que correspon. En els checkouts Redsys coberts, el servidor reconstrueix imports i classificació abans de la intenció; la comprovació uniforme de **capacitat/plaça i receptor legítim** continua sent parcial i no s'ha d'inferir del frontend.
2. Els stagers específics de canal creen/reutilitzen `commercial_operation` i les seves línies, persisteixen preu i `TAX_SNAPSHOT_JSON`, i incorporen `UUID_OPERATION`/`UUID_LINE` al snapshot de la intenció. Per als cursos PrisMa, la classificació fiscal congelada és `EXEMPT + E1`. La reserva de plaça/versionat homogeni de tots els blocs continua sent un treball separat.
3. Un cop hi ha una oferta comercial validada, construeix l'entrada a `RedsysPaymentIntentService::create()` amb `DS_ORDER`, `SOURCE_TYPE/ID`, `EXPECTED_AMOUNT` i `SNAPSHOT_JSON`. El servei existent **sí** valida presència/serialització del snapshot, import positiu, moneda de tres caràcters i terminal.
4. Si es reutilitza la mateixa ordre, el servei compara snapshot canònic i la resta de dades; si són diferents, rebutja. Si s'ha modificat el preu comercial, el canal ha de decidir una **nova oferta/ordre autoritzada**, no reescriure la intenció anterior.
5. Redsys confirma o denega; `RedsysCallbackService` comprova import/divisa/terminal de la notificació signada contra la intenció i desa resultat/worker, sense recalcular els imports de l'edició viva.
6. El worker utilitza el snapshot de la intenció i el builder específic del producte. Quan el payload porta `uuid_operation`, `InvoiceService` rellegeix/ bloqueja l'operació comercial i `CommercialTaxSnapshotGuard` exigeix que règim, causa, tipus, quota i —quan consta— base coincideixin amb `TAX_SNAPSHOT_JSON` **abans de reservar numeració fiscal**. `InvoiceRepository` comprova també la fiscalitat de cada `commercial_operation_line` abans de materialitzar-la. Si manca classificació o hi ha deriva, l'emissió falla tancada.
7. Una vegada confirmats factura i `UUID_PAYMENT`, l'import d'entrada real queda relacionat a `ID_INSC` via el ledger individual proposat, independentment dels imports de descompte que constin al snapshot.

### 1.2. Alternatives i riscos

| Cas | Efecte |
| --- | --- |
| Preu del curs canvia després de crear intenció | Conservació de l'oferta acceptada segons termini/regla; no reconstruir la factura amb el preu nou al callback. |
| Mateix `DS_ORDER` amb snapshot diferent | **Rebuig actual del PHP** a `RedsysPaymentIntentService`, no un reintent equivalent. |
| Dos `DS_ORDER` sobre la mateixa reserva | UC-107/115 ha d'evitar cobrament/inscripció dobles; comparar ordres no substitueix clau de negoci per alumne/edició. |
| Callback d'import/terminal/divisa diferent | `RedsysCallbackService` rebutja, sense considerar la notificació com a cobrament coincident. |
| Callback amb import coincident però fiscalitat/receptor/places inconsistents | El callback bancari continua sense validar aquests dominis. **Fiscalitat:** ja queda bloquejada abans d'emetre per `CommercialTaxSnapshotGuard` i per la conciliació de `commercial_operation_line`. **Receptor/places:** continuen requerint les guardes funcionals UC-069/115; no confondre un callback correcte amb aquesta validació. |
| Snapshot vençut i cobrament confirmat | No destruir l'ingrés real ni concedir plaça fictícia; reconciliar temporalitat, dret acadèmic i eventual devolució o nova oferta. |
| Un pagament de grup amb N inscripcions | Snapshot conté participants/quantitats explícits i un únic cobrament extern; els N imports interns no són N `CHARGE`. |

**Cobertura de proves en codi:** s'han afegit proves perquè un `EXEMPT` sense causa, una deriva `E1 -> E6`, una classificació comercial incompleta o una discrepància fiscal de línia bloquegin l'emissió abans de materialitzar el registre. Continuen pendents d'evidència runtime en aquesta revisió: venciment, reserva caducada, confirmació de receptor, segon intent sobre la mateixa oferta i cobertura homogènia del schema/versionat entre canals.

### 1.3. Contingut comercial del snapshot i límit exacte del callback

**El JSON obligatori no té un esquema comercial obligatori.** `RedsysPaymentIntentService::create()` rebutja un `snapshot` buit/no serialitzable, però **no obliga** a incloure-hi `ID_INSC` de tots els participants, producte/edició, regla de descompte, versió del preu, `UUID_CAPACITY_RESERVATION`, receptor fiscal confirmat o classificació tributària. La validació de negoci ha d'efectuar-se **abans** de crear `DS_ORDER`: la comparació posterior de JSON canònic només prova que no s'ha substituït aquella fotografia per una altra, **no** que la primera fotografia fos completa o correcta.

**Canals amb composició diferent.** A `/alumnes/genera-factura-abans-pagar/`, el llegat permet escollir **diversos `ID_INSC`** del mateix curs/edició i una entitat receptora. En pack i grup, una mateixa intenció pot representar diverses línies/inscrits, amb descomptes o preus individuals; conservar-ne l'ordre i els imports acordats i evitar un `snapshot` reduït al primer `IDPAG`. Si ja existeix factura emesa abans de cobrar, el snapshot ha d'enllaçar-ne el `UUID_FACTURA` i el procés posterior ha de registrar **el cobrament**, sense tornar a emetre per recomputar línies a partir de dades vives.

**Comprovació real del callback.** `RedsysCallbackService::receiveAuthorizedCallback()` localitza la intenció per `DS_ORDER` i `assertMatchesIntent()` compara **EXPECTED_AMOUNT, CURRENCY i TERMINAL**; després registra la notificació i, si `VALIDATED`, encola el job. No compara en aquesta funció **data `EXPIRES_AT`**, estat de la reserva de plaça, versió de producte o receptor fiscal. Una notificació bancària signada i d'import correcte **no és una aprovació acadèmica ni comercial**: el worker/coordinador pendent ha de preservar el cobrament real i revisar disponibilitat/contracte, sobretot si l'edició s'ha cancel·lat o la reserva s'ha alliberat.

**Canvi de preu després de l'oferta.** El servei compara `EXPIRES_AT`, `SNAPSHOT_JSON`, import, origen i terminal per al **mateix `DS_ORDER`** i rebutja una variació. Això impedeix mutar una ordre, però **no impedeix** que el frontend n'obri una segona amb preu nou per la mateixa inscripció. UC-107/115/121 han de resoldre duplicat, dret de plaça i nova acceptació; no donar per caducada l'ordre primera només perquè existeixi la segona.

### 1.4. Proves de completesa i límits del callback (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| SN-112-01 | JSON no buit que només conté un IDPAG però representa un grup | Validació comercial el rebutja fins identificar participants, imports i receptor; no acceptar la mera serialització. |
| SN-112-02 | Factura prèvia d'empresa amb `UUID_FACTURA` i intenció de pagament | Callback assignat a factura existent, no segon `issueInvoice()`. |
| SN-112-03 | Callback signat correcte per import però plaça alliberada | Conservar l'ingrés extern i obrir revisió de plaça, no donar matrícula per confirmada. |
| SN-112-04 | Mateix `DS_ORDER` amb preu/snapshot nou | Conflicte actual del servei d'intencions; no modificar la fotografia original. |
| SN-112-05 | Dos `DS_ORDER` amb la mateixa inscripció i versions de preu diferents | Detector funcional i decisió de vigència, no assumir deduplicació per la intenció. |

### 1.5. Política fiscal acreditada per als cursos PrisMa

Per als serveis de formació inclosos en l'abast fiscal acreditat de PrisMa, la classificació no és pendent: el snapshot ha de conservar explícitament `iva_regim = EXEMPT` i `exemption_reason = E1` (article 20.1.9 LIVA), amb tipus i quota interna d'IVA a zero.

`E1` **no es dedueix posteriorment** perquè un builder hagi informat només `EXEMPT`. El contracte del snapshot ha de portar la causa aprovada i el mapper central és l'únic responsable de transformar-la en `OperacionExenta = E1`. En aquest `DetalleDesglose` no s'emeten `CalificacionOperacion`, `TipoImpositivo` ni `CuotaRepercutida`.

La decisió fiscal està tancada. En els principals canals Redsys de formació ja s'escriu `TAX_SNAPSHOT_JSON` abans de la intenció i, quan existeix `uuid_operation`, l'emissió queda vinculada a aquest snapshot. El pendent d'UC-112 es redueix ara a completar la mateixa disciplina per qualsevol canal encara fora d'aquesta operació comercial i a unificar receptor, capacitat, vigència i schema/versionat.

Vegeu [política fiscal canònica de cursos exempts E1](../01-compliment-aeat/politica-fiscal-cursos-exempts-e1.md).

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Comprador" as A
actor "Ecommerce / adaptador" as UI
actor "Redsys" as Bank
rectangle "SIF · congelació prèvia al TPV" {
 usecase "UC-112\nCongelar oferta i classificació" as Main
 usecase "UC-115\nComprovar reserva real" as Cap
 usecase "Validar imports/receptor/règim" as Check
 usecase "Persistir snapshot i versió" as Freeze
 usecase "UC-63\nCrear intenció per oferta acceptada" as Intent
 usecase "UC-03\nComprovar resposta amb intenció" as Callback
}
A --> Main
UI --> Main
Main ..> Cap : <<include>> (si reserva plaça)
Main ..> Check : <<include>>
Main ..> Freeze : <<include>>
UI --> Intent
Bank --> Callback
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Comprador"]
  a_1["Ecommerce / adaptador"]
  a_2["Redsys"]
  subgraph SIF_BOUNDARY["SIF · congelació prèvia al TPV"]
    u_0(["UC-112<br/>Congelar oferta i classificació"])
    u_1(["UC-115<br/>Comprovar reserva real"])
    u_2(["Validar imports/receptor/règim"])
    u_3(["Persistir snapshot i versió"])
    u_4(["UC-63<br/>Crear intenció per oferta acceptada"])
    u_5(["UC-03<br/>Comprovar resposta amb intenció"])
  end
  a_0 --> u_0
  a_1 --> u_0
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_0 -.->|include| u_3
  a_1 --> u_4
  a_2 --> u_5
```

## 3. Classes — implementació actual i límits pendents

```mermaid
classDiagram
direction LR
class ChannelCommercialStager {
 <<PHP existent · diversos serveis>>
 +stage(...) operation
 +attachIntent(...) void
}
class CommercialOperationRepository {
 <<PHP existent>>
 +insert(db,operation) result
 +findByUuid(db,uuid,forUpdate) row
 +linkIntent(db,operation,intent) void
}
class CommercialTaxSnapshotGuard {
 <<PHP existent>>
 +bind(operation,payload) payload
}
class InvoiceService {
 <<PHP existent>>
 +issueInvoice(payload) result
}
class FiscalSnapshotFactory {
 <<PHP existent>>
 +freeze(payload,number,issuedAt) snapshot
}
class RedsysPaymentIntentService {
 <<PHP existent>>
 +create(db,input) array
}
class RedsysCallbackService {
 <<PHP existent>>
 +receiveAuthorizedCallback(...) array
}
ChannelCommercialStager --> CommercialOperationRepository : PRICE/TAX snapshot abans TPV
ChannelCommercialStager --> RedsysPaymentIntentService : snapshot + UUID_OPERATION
RedsysCallbackService --> RedsysPaymentIntentService : valida intent bancari
InvoiceService --> CommercialOperationRepository : rellegeix/lock
InvoiceService --> CommercialTaxSnapshotGuard : concilia fiscalitat
InvoiceService --> FiscalSnapshotFactory : congela evidència fiscal
```

**Límit:** la classe abstracta `CommercialSnapshotService` dels esbossos antics no és la implementació real. La responsabilitat està distribuïda entre stagers específics de canal. Encara cal unificar schema/versionat i completar receptor/capacitat on no hi hagi una guarda equivalent.

## 4. Seqüència — snapshot fiscal comercial fins al registre immutable

```mermaid
sequenceDiagram
autonumber
actor U as Comprador / Gestió
participant S as Stager de canal [PHP]
participant O as commercial_operation [SQL]
participant Intent as RedsysPaymentIntentService [PHP]
participant Bank as Redsys
participant C as RedsysCallbackService [PHP]
participant W as Worker / Invoice handler [PHP]
participant I as InvoiceService [PHP]
participant G as CommercialTaxSnapshotGuard [PHP]
participant F as FiscalSnapshotFactory [PHP]
participant R as factura_registres [SQL]

U->>S: Confirmar oferta/preu/classificació
S->>O: INSERT/REUSE PRICE_SNAPSHOT + TAX_SNAPSHOT
S->>Intent: create(snapshot amb UUID_OPERATION/UUID_LINE)
Intent-->>U: DS_ORDER / UUID_INTENT
U->>Bank: Pagament
Bank->>C: Callback signat
C->>C: Validar import/divisa/terminal contra intent
C-->>W: Notificació VALIDATED / job
W->>I: issueInvoice(payload des del snapshot)
I->>O: Lock operació comercial
I->>G: bind(TAX_SNAPSHOT_JSON,payload)
alt Deriva fiscal o snapshot incomplet
 G-->>I: 409/422 abans de numerar
else Coincidència fiscal
 G-->>I: payload + snapshot/hash comercial
 I->>F: freeze(payload,número,data)
 F-->>I: fiscal_snapshot + commercial_tax evidence
 I->>R: registre immutable + hash/cua AEAT
end
Note over C,G: El callback valida el banc; la guarda d'emissió valida la continuïtat fiscal. Receptor i capacitat tenen controls separats.
```

## 5. Traçabilitat

[UC-112 original](../06-fitxes-funcionals/uc-112.md) · [UC-106 reserva](uc-106-crear-reserva-abans-pagament.md) · [UC-107 duplicat](uc-107-detectar-inscripcio-duplicada.md) · [UC-63 intenció](uc-063-crear-intencio-redsys.md) · [RedsysPaymentIntentService](../../sif/src/Service/RedsysPaymentIntentService.php) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php) · [Migració operació/snapshots](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql).


</details>
