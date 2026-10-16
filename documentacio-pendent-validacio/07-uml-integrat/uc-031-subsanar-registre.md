# UC-31 · Subsanar un registre fiscal — fitxa i UML integrats

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-031.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-031/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-031/README.md).

FiscalRecordService resol factura i registre anterior, construeix SUBSANACIO i compara clau/hash; valida transició i afegeix nou registre/cua preservant l'anterior. No és una factura rectificativa nova d'import.

**Frontera funcional:** No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-031 classes · contrast parcial](../../documentacio/04-casos-us/UC-031/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-031/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-031/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-031 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-031/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-031/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-031/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-031 activitats · contrast parcial](../../documentacio/04-casos-us/UC-031/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-031/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-031/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

FiscalRecordService resol factura i registre anterior, construeix SUBSANACIO i compara clau/hash; valida transició i afegeix nou registre/cua preservant l'anterior. No és una factura rectificativa nova d'import.

**Correspondència amb la fitxa:** `UC31-FLOW-001`, `UC31-COMP-001`, `UC31-FISC-001`, `UC31-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-031.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-031.** Subsanar afegeix un registre i conserva l'anterior. La correcció del registre no constitueix automàticament canvi de receptor o d'import de la factura.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-031/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Àmbit:** generar **un nou registre de subsanació** sobre la mateixa factura fiscal, conservant l'anterior i l'encadenament. **No** equival a emetre una rectificativa econòmica (UC-05), anul·lar registre improcedent (UC-30), donar de baixa una inscripció (UC-27) ni retornar diners (UC-28). La decisió sobre la via procedent és un control funcional i fiscal **pendent de verificar al canal**.

**Estat de codi:** `FiscalRecordService::createSubsanationByUuid()`/`createSubsanationByNumVisible()`, `FiscalRecordPayloadBuilder::subsanation()` i `FiscalRecordRepository::create()` existeixen; aquest recorregut genera i encua un registre local. La remissió real és UC-09 separada, i el transport disponible al codi consultat està restringit a proves.

## 1. Fitxa específica

| Element | Regla |
| --- | --- |
| Actor principal | Responsable amb permís fiscal per decidir/classificar i confirmar correcció; autorització servidor/pantalla no acreditada pel servei. |
| Disparador | Es detecta una incidència en un registre que s'ha classificat com a subsanable sense una factura rectificativa. |
| Identitat | UUID o número visible de la **factura preexistent**; el nou registre no consumeix número de factura ni canvia `NUM_VISIBLE`. |
| Entrades requerides pel builder | `reason`/`motiu` no buit, `subsanation_kind`/`tipus_subsanacio` un de `SUBSANACION`, `RECHAZO_PREVIO`, `SIN_REGISTRO_PREVIO` (admet àlies `SUBSANACIO` i `SUBSANATION` → `SUBSANACION`). |
| Entrades opcionals | `correction_summary`/`resum_correccio`, `detail`, `created_by`, `reference`. |
| Persistència | Un nou `factura_registres` amb `TIPUS_REGISTRE=SUBSANACIO`, nou `FISCAL_ORDER` i hash; actualització de cadena i fila nova `fiscal_queue`. La factura original i el seu registre anterior no s'eliminen. |
| Resultat | Mateix UUID/número de factura, `record_type=SUBSANACIO`, `fiscal_order`, `hash`, clau de cua i reutilització idempotent. |

### 1.1. Flux principal verificat

1. La responsable determina el motiu, tipus de subsanació i informació que s'ha de corregir. El codi consultat **no conté** un classificador que decideixi de forma automàtica entre UC-05/30/31.
2. `FiscalRecordService` obre transacció, cerca i bloqueja la factura, i rebutja històriques `HISTORICAL`/`NO_VERIFACTU` o factura inexistent.
3. Consulta l'últim registre fiscal per a la factura; sense registre preexistent, falla.
4. `FiscalRecordPayloadBuilder::subsanation()` construeix payload d'identitat factura, context de l'últim registre, motiu i `subsanation_kind`; si el tipus no és reconegut, rebutja.
5. El servei forma `IDEMPOTENCY_KEY` des de la referència o el número/motiu/tipus i cerca un resultat fiscal ja en cua. Si existeix, retorna el mateix registre.
6. Si la factura té `ESTAT_FACTURA=CANCELLED`, no crea subsanació nova.
7. `FiscalRecordRepository::create()` bloqueja `fiscal_chain_state`, assigna nou ordre, calcula nou hash, crea registre `SUBSANACIO` i job de cua. No marca la factura `CANCELLED` ni modifica l'import cobrat.
8. Confirma i retorna el nou registre, **encara pendent de remissió UC-09**. No s'ha provat aquí l'adequació de la forma de payload emesa al transport AEAT per cada classe de subsanació.

### 1.2. Alternatives i observacions

| Cas | Comportament o pendent |
| --- | --- |
| Factura absent, històrica o sense registre previ | Rebuig sense afegir registre fiscal. |
| Factura ja marcada `CANCELLED` | Rebuig de subsanació nova. |
| Tipus de subsanació desconegut | Rebuig del constructor. |
| Mateixa referència/clau idempotent | Retorna el registre existent. |
| Mateix motiu però dades de correcció diferents, sense referència nova | **Risc de col·lisió semàntica:** la clau per defecte considera factura, motiu i tipus, però no necessàriament el contingut real corregit. Cal comparar payloads i registrar un identificador estable de correcció per distingir dos casos legítims. |
| `correction_summary` informat però cap camp fiscal corregit al payload | El builder consultat incorpora el resum i la identitat/registres previs, però no s'ha acreditat un mecanisme complet per reconstruir i congelar tots els camps fiscals corregits. No donar la subsanació per fiscalment resolta només perquè s'ha encuat. |
| Estat rebutjat per AEAT | UC-09 desa l'estat i resposta; la classificació de la reparació posterior és un cas separat, no reintentar una subsanació arbitràriament. |
| Incidència econòmica subjacent | UC-31 **no** registra ni reassigna diners; si cal retorn/traspàs, iniciar i correlacionar UC-28/71/72. |

**Proves localitzades, no executades:** `FiscalRecordServiceTest::testCreatesSubsanationWithSameInvoiceIdentifier`, `testAcceptsAllSupportedSubsanationKinds`, `testRejectsHistoricalNoVerifactuInvoice`.

### 1.3. Distingir subsanació registral de corregir la factura des d'intranet

El xat original descriu canvis històrics de raó/CIF, concepte i import mitjançant el llapis de «Consulta - Edita - Anul·la factura», i també factures R negatives per anul·lació funcional. Aquestes operacions **no demostren per si soles una incidència de registre** que es resolgui amb UC-31. La subsanació del registre conserva UUID/número de factura i afegeix `factura_registres` nou; la correcció del document/receptor/obligació que calgui facturar s'ha de classificar per UC-05/74 o pel cas fiscal adequat, no justificar un UPDATE de les dades fiscals emeses amb el pretext de «subsanar».

**S-PROVA — descripció exacta del problema registral:** abans d'UC-31, identificar registre afectat, error/estat de tramesa, `subsanation_kind`, motiu i diferència concreta a corregir. La consulta de l'estat AEAT en la pantalla és una **dimensió independent** del motiu comercial de la factura. Si la mateixa clau idempotent deriva del número/motiu/tipus i arriba una nova petició amb `correction_summary` diferent, el servei ha de detectar el conflicte de contingut abans de reutilitzar el registre, no presentar una nova correcció com si ja s'hagués executat.

**S-SEGUIMENT — no inferir èxit remot:** un nou `factura_registres` i un job `fiscal_queue` demostren que el SIF ha preparat la subsanació localment, **no** que AEAT l'hagi rebut o acceptat. La intranet ha de mostrar estat d'enviament, resposta i incidència de forma separada. UC-31 no registra `REFUND`, no reactiva una matrícula i no genera per si sola una rectificativa R del document original.

**Proves addicionals no executades:** error de nom/CIF de factura emesa no deriva automàticament a UC-31; correcció real d'un registre conserva UUID/número i afegeix nou registre; dues correccions de contingut diferent amb la mateixa clau generen conflicte; cua pendent/rebutjada no es mostra com a ACCEPTED; factura històrica NO_VERIFACTU no admet subsanació SIF retroactiva amb aquesta ruta.
## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Responsable autoritzada" as T
rectangle "SIF PrisMa" {
 usecase "UC-31\nSubsanar registre" as Sub
 usecase "Localitzar factura i\nregistre precedent" as Find
 usecase "Identificar causa i\ntipus de subsanació" as Class
 usecase "Afegir nou registre\ni encadenament" as Append
 usecase "UC-09\nRemetre registre\na AEAT" as Send
 usecase "UC-05\nRectificar factura\n(via diferent)" as Rect
 usecase "UC-30\nAnul·lar registre\n(via diferent)" as Cancel
}
T --> Sub
T --> Rect
T --> Cancel
Sub ..> Find : <<include>>
Sub ..> Class : <<include>>
Sub ..> Append : <<include>>
T --> Send
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Responsable autoritzada"]
  subgraph SIF_BOX["SIF PrisMa"]
    uc_0(["UC-31<br/>Subsanar registre"])
    uc_1(["Localitzar factura i<br/>registre precedent"])
    uc_2(["Identificar causa i<br/>tipus de subsanació"])
    uc_3(["Afegir nou registre<br/>i encadenament"])
    uc_4(["UC-09<br/>Remetre registre<br/>a AEAT"])
    uc_5(["UC-05<br/>Rectificar factura<br/>(via diferent)"])
    uc_6(["UC-30<br/>Anul·lar registre<br/>(via diferent)"])
  end
  actor_0 --> uc_0
  actor_0 --> uc_5
  actor_0 --> uc_6
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  actor_0 --> uc_4
```

## 3. Subdiagrama de classes — nucli de subsanació existent

```mermaid
classDiagram
direction LR
class FiscalRecordService {
 +createSubsanationByUuid(uuidFactura,input) array
 +createSubsanationByNumVisible(numVisible,input) array
}
class FiscalRecordPayloadBuilder {
 +subsanation(invoice,previous,input) array
 +idempotencyKey(type,invoice,payload,input) string
}
class ManualPaymentInvoiceRepository {
 +findByUuid(db,uuid,forUpdate) array
 +findByNumVisible(db,numVisible,forUpdate) array
}
class FiscalRecordRepository {
 +latestForInvoice(db,uuidFactura,forUpdate) array
 +findQueuedResult(db,key,forUpdate) array
 +create(db,invoice,type,key,payload,markCancelled) array
}
class TransactionRunner {
 +run(callback) mixed
}
class HashCalculator {
 +calculate(payload,previousHash) string
}
FiscalRecordService --> TransactionRunner : transacció
FiscalRecordService --> ManualPaymentInvoiceRepository : mateixa factura
FiscalRecordService --> FiscalRecordPayloadBuilder : payload SUBSANACIO
FiscalRecordService --> FiscalRecordRepository : registre i cua
FiscalRecordRepository --> HashCalculator : hash nou
```

## 4. Diagrama de seqüència — crear un registre nou de subsanació

```mermaid
sequenceDiagram
autonumber
actor T as Responsable autoritzada
participant UI as Panell segur [pendent]
participant S as FiscalRecordService
participant IR as ManualPaymentInvoiceRepository
participant RR as FiscalRecordRepository
participant B as FiscalRecordPayloadBuilder
participant DB as BD SIF
T->>UI: Identificar factura, motiu i subsanation_kind
UI->>S: createSubsanationByNumVisible(numVisible,input)
S->>DB: BEGIN
S->>IR: findByNumVisible(numVisible,true)
IR->>DB: SELECT factura FOR UPDATE
alt Factura absent o històrica
 S--xUI: Error / ROLLBACK
else Factura SIF present
 S->>RR: latestForInvoice(uuidFactura,true)
 alt Registre previ absent
  S--xUI: Error / ROLLBACK
 else Registre previ disponible
  S->>B: subsanation(invoice,previous,input)
  alt Tipus/motiu invàlid
   B--xUI: Error / ROLLBACK
  else Payload preparat
   B-->>S: SUBSANACIO i referència al registre precedent
   S->>RR: findQueuedResult(idempotencyKey,true)
   alt Ja existeix el mateix registre
    RR-->>S: resultat preexistent
   else Factura marcada CANCELLED
    S--xUI: Conflicte
   else Nova subsanació
    S->>RR: create(db,invoice,SUBSANACIO,key,payload,false)
    RR->>DB: Lock cadena, INSERT registre i fiscal_queue
    RR->>DB: UPDATE fiscal_chain_state
    RR-->>S: UUID factura, nou fiscal_order i hash
   end
   S->>DB: COMMIT
   S-->>UI: Resultat, remissió UC-09 pendent
  end
 end
end
Note over S,DB: Cap nou pagament o moviment entre inscripcions
```

## 5. Traçabilitat

[Fitxa original UC-31](../06-fitxes-funcionals/uc-031.md) · [UC-30 anul·lació](uc-030-anul-lar-registre-improcedent.md) · [UC-05 rectificativa](uc-005-rectificar-factura.md) · [UC-09 remissió](uc-009-remetre-registre-aeat.md) · [FiscalRecordService](../../sif/src/Service/FiscalRecordService.php) · [FiscalRecordPayloadBuilder](../../sif/src/Service/FiscalRecordPayloadBuilder.php) · [FiscalRecordRepository](../../sif/src/Repository/FiscalRecordRepository.php) · [FiscalRecordServiceTest](../../sif/tests/Integration/FiscalRecordServiceTest.php).

**Pendent:** classificador fiscal, dades de correcció completes, autorització de panell, compatibilitat amb el transport i proves d'enviament reals.


</details>
