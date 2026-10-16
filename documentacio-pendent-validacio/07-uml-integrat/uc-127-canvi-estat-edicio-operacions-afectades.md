# UC-127 · Canviar l'estat d'una edició i resoldre totes les operacions afectades

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-127.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-127/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-127/README.md).

Enumerar totes les operacions afectades pel canvi d'edició, classificar-ne resultat i executar/registrar cada cas són requisits; el writer d'estats per inscripció no és orquestrador del lot complet.

**Frontera funcional:** Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-127 classes · contrast parcial](../../documentacio/04-casos-us/UC-127/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-127/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-127/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-127 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-127/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-127/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-127/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-127 activitats · contrast parcial](../../documentacio/04-casos-us/UC-127/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-127/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-127/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Enumerar totes les operacions afectades pel canvi d'edició, classificar-ne resultat i executar/registrar cada cas són requisits; el writer d'estats per inscripció no és orquestrador del lot complet.

**Correspondència amb la fitxa:** `UC127-FLOW-001`, `UC127-COMP-001`, `UC127-FISC-001`, `UC127-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-127.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-127.** Hi ha writer d'estats per inscripció; no acredita orquestrador que resolgui totes les operacions d'una edició. Una cancel·lació d'edició pot afectar grups, packs, regals i deutes diferents.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-127/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** l'activació, ajornament, tancament o cancel·lació d'una edició ha de produir un **event massiu identificable** i un inventari de reserves, inscripcions, factures i pagaments afectats. Cada inscrit/operació rep **una decisió individual**: mantenir, traslladar, cancel·lar, retornar, crear saldo, rectificar o no actuar. **Decisió de negoci confirmada 22/09/2026:** en anul·lar l'edició, s'avisa les persones inscrites i se'ls ofereix canvi d'edició o de curs; **la inscripció es manté a l'edició original fins que se'n resolgui la situació**. No convertir l'anul·lació en trasllat, baixa o devolució automàtiques. El tractament econòmic/fiscal individual s'ha de classificar segons la situació real, sense inventar ingressos ni reescriure factures.

## 1. Evidència revisada

`master_data_change_request` té `ENTITY_TYPE`, `ENTITY_KEY`, `BASE_VERSION`, `PROPOSED_VERSION`, `CHANGESET_JSON`, `AFFECTED_OPEN_OPERATIONS_JSON`, actor, motiu, decisió i correlació. `commercial_operation` i `commercial_operation_line` emmagatzemen producte/edició i snapshots comercials; `capacity_reservation` relaciona places amb l'operació. `academic_economic_state_event` permet una traça **per inscripció** d'estats acadèmics, d'accés i fotografia econòmica. **Les taules estan definides a SQL; no s'ha acreditat un `EditionLifecycleService` PHP que inventariï i resolgui N operacions.**

`LegacyCourseSnapshotRepository` consulta les dades vives del curs per `ANY`, `MES` i `CURS` quan carrega dades llegades per `IDPAG`. La factura amb snapshot congelat **no s'ha de regenerar a partir de l'edició mutable** després d'un ajornament. `RedsysPaymentIntentService` rebutja reutilitzar un mateix `DS_ORDER` amb snapshot/import/venciment diferents, però `RedsysCallbackService` no comprova l'estat actual de l'edició o `EXPIRES_AT` de l'oferta.

## 2. Fitxa específica i invariant de diners

| Unitat | Contracte |
| --- | --- |
| Actors | Persona de l'equip amb accés a intranet que decideix el canvi d'estat, sense segona aprovació interna; persones inscrites destinatàries de la comunicació d'anul·lació i alternatives. Els efectes econòmics/fiscals derivats es tramiten amb les autoritzacions dels UC corresponents. |
| Capçalera massiva | `EDITION_KEY` (any, mes, curs o recurs inequívoc), estat anterior/nou, versions, causa, data efectiva, actor, `REQUEST_ID`, correlació, conjunt d'operacions trobades i nombre d'incidències. **No s'ha acreditat taula específica de lot per edició** amb item/resultat idempotent. |
| Registre per afectat | `UUID_OPERATION`, `ID_INSC`, línia de pack/grup, titular, pagador, estat de plaça, inscripció, accés, factura/es, pagaments **reals**, import individual atribuït, decisió i resultat d'execució. |
| Abans del pagament | Revocar o renovar reserva/enllaç segons UC-115/121; sense ingrés real, **cap `REFUND`**. Si es proposa altra edició/preu, cal nova acceptació quan la política ho exigeixi. |
| Després de cobrar | Conservar `UUID_PAYMENT` original i decidir per **tram atribuït** a cada inscrit o component: trasllat intern UC-105, saldo UC-29, retorn **quan sigui efectiu** UC-28 o cap canvi, amb titular verificat. **No** tornar el total de la factura d'empresa indiscriminadament a cada alumne. |
| Després de facturar | La factura/registre original continuen immutables. UC-74/05 classifica si cal document corrector per servei/import/receptor realment modificats; canviar només l'estat de l'edició **no insereix una rectificativa automàtica**. |
| Estat acadèmic | UC-124/129 gestiona plaça, baixa/trasllat, Moodle i certificat independentment de la resolució fiscal. Cada resultat queda correlacionat i recuperable en cas de fallada parcial. |

### Flux objectiu

1. Gestió proposa `ACTIVE→POSTPONED/CLOSED/CANCELLED` o transició real acordada. El servei **pendent** consulta versions, publica previsualització amb nombre i IDs d'operacions afectades, incloses intencions TPV pendents i callbacks encara en cua, reserves, pagaments, factures i components de packs/grups.
2. Classifica el lot en **fitxes individuals de decisió**: sense cobrament i sense factura, factura abans de cobrar, pagament parcial, ingrés complet individual, pack, grup amb empresa pagadora, plaça ja traslladada, factura correctora existent o incidència.
3. La mateixa persona de l'equip amb accés a intranet decideix el canvi, sense segon aprovador intern; registra actor/regla/versionat. Si s'anul·la l'edició, notifica a les persones inscrites i **conserva les inscripcions a l'edició original mentre esperen resolució**, oferint canvi d'edició o de curs. Cal definir un model append-only per a cada item i la seva clau idempotent; `AFFECTED_OPEN_OPERATIONS_JSON` **no prova que cada membre hagi estat resolt**.
4. Publica l'estat/versió de l'edició i registra els avisos i les alternatives. No mou ni dona de baixa les inscripcions per defecte en anul·lar: obre una resolució individual quan l'afectat decideixi o existeixi una decisió aplicable. Els canvis de data sense anul·lació se **notifiquen**, i, si no van bé, s'ofereix canvi d'edició (UC-114); no s'exigeix acceptació prèvia de la data. Si es canvien termes econòmics acceptats, preparar oferta nova, no mutar el snapshot original.
5. Per cada inscrit afectat amb diners reals, reconcilia import origen i saldo disponible **per `ID_INSC`**, titular i destí. Un moviment intern B→C no és un segon `CHARGE`; retorn només després de sortida real i amb idempotència.
6. Per cada document emès, classifica efecte fiscal i registra la correcció apropiada **només si correspon al cas individual**; no alterar de forma massiva `factura_linia` o `ESTAT_AEAT`.
7. Confirma resultats acadèmics/Moodle en un procés separat. El lot queda amb comptador d'items resolts/pendents/error, i els callbacks antics s'encaminen a conciliació, no es descarten perquè el curs està cancel·lat.

### Proves específiques

| Escenari | Resultat requerit |
| --- | --- |
| Cancel·lació d'edició amb 20 inscripcions: 10 pagades, 5 facturades sense cobrar, 5 gratuïtes | 20 decisions **individuals**; 10 imports reals analitzats, cap retorn automàtic de les altres, tractament fiscal per document existent. |
| Pack de tres cursos amb un component cancel·lat | Afectar únicament component/inscripció pertinent i reconsiderar descompte pack segons contracte, no retornar tres cops el mateix `UUID_PAYMENT`. |
| Grup amb factura i pagador empresa | Preservar identitat de qui va pagar i imports atribuïts per participant; no prometre ingrés al compte d'una altra persona. |
| Callback Redsys de l'edició antiga després de publicar cancel·lació | Reconciliar ingrés bancari real i estat de plaça; no ocultar `CHARGE` ni confirmar servei inexistent. |
| Reintent d'un item resolt després d'una fallada de Moodle | No duplicar factura correctora/retorn; repetir **només** el pas acadèmic no confirmat. |

**Pendents de tancament:** política d'estats per edició, actor que aprova el lot i els casos individuals, model/worker d'items idempotents, snapshot del deute individual, execució dels canvis acadèmics i fiscalitat específica per variant.

### 2.1. Operació llegada d'estat d'edició: un únic clic, N decisions individuals

**Origen concret de l'event massiu.** `Intranet::desarCanvisEstatEnviarMsg_PreviIniciCursos()` canvia una edició entre pendent, activa i anul·lada, pot donar de baixa alumnes, consulta factures i formes de pagament, cerca edicions futures i envia avisos. El mètode llegat reuneix actuacions que afecten **un conjunt d'inscripcions**, però el `master_data_change_request.AFFECTED_OPEN_OPERATIONS_JSON` previst al SIF és només **una capçalera amb una llista**, no una prova que s'hagin processat tots els inscrits ni que s'hagin comprovat els ingressos externs. L'orquestració objectiu necessita un resultat individual per `ID_INSC/UUID_OPERATION`, amb fase acadèmica, econòmica, fiscal i comunicació diferenciades.

**Inventari que evita perdre casos.** En preparar l'anul·lació o ajornament, incloure no només persones que `INSC_CURS` marca com a actives, sinó també reserva sense pagament, intenció `DS_ORDER` encara pendent, callback validat en cua, factura d'empresa emesa abans de cobrar, inscripció canviada de curs, participant d'un pack/grup amb altres línies vigents, pagament parcial i expedient ja rectificat. En cap cas l'estat d'edició actual de la web determina, per ell mateix, si s'ha cobrat realment o si la factura antiga és fiscalment improcedent.

**Matriu d'efectes per afectat.** (a) Reserva sense ingrés ni factura: decidir alliberament/alternativa UC-115/121, sense `REFUND`. (b) Factura real emesa abans de cobrar: preservar document i resoldre obligació/rectificació **segons el cas**, no transformar-la en proforma. (c) Ingrés confirmat de l'alumne o empresa: conservar `UUID_PAYMENT`, decidir canvi UC-71/105, saldo UC-29 o devolució **quan s'executi realment** UC-28. (d) Grup/pack: quantificar per participant/component només amb atribucions acreditades; no retornar a cada alumne el total ingressat per l'empresa. (e) Matrícula/accés Moodle: UC-124/129 aplica i verifica la decisió acadèmica, independentment que l'adaptador fiscal hagi acabat.

**Reintents i notificacions.** Un fallada després de canviar l'edició però abans d'avisar la tercera persona no justifica repetir baixa, emissió, `CHARGE` o reemborsament de les dues anteriors. Recuperar el mateix event massiu i **només els items/fases pendents**; revalidar la plantilla UC-43/58 perquè el missatge no afirmi «devolució efectuada» o «baixa a Moodle confirmada» fins a disposar del resultat real. Un callback d'una ordre anterior al canvi és evidència de banc a conciliar, no un registre que pugui descartar-se per estar l'edició anul·lada.

### 2.2. Proves addicionals de lot amb estats mixtos (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| ED-127-01 | Anul·lar edició amb factura prèvia pendent i cap ingrés | Classificació individual d'obligació/document; cap devolució fictícia. |
| ED-127-02 | Grup d'empresa pagat, només un participant canvia d'edició | Fons i document analitzats per part afectada; cap retorn indiscriminat a participants. |
| ED-127-03 | Callback `DS_ORDER` antiga arriba després d'anul·lar | Preservar cobrament extern i obrir conciliació de la plaça/servei. |
| ED-127-04 | Fallada d'avís al tercer de cinc inscrits després de canvis confirmats | Reprendre missatge pendent i verificar fases per inscrit, no tornar a executar els efectes confirmats. |
| ED-127-05 | Operació mostra edició cancel·lada però accés Moodle encara actiu | Mostrar estat parcial i UC-129 fins a verificació acadèmica. |
| ED-127-06 | Pack amb dues línies i una sola edició cancel·lada | Resolució per línia/inscripció, sense crear una factura o un CHARGE nous per l'altra. |

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió acadèmica" as G
actor "Cobraments" as C
actor "Responsable fiscal" as F
rectangle "SIF · canvi massiu d'edició" {
 usecase "UC-127\nCanviar estat edició" as Main
 usecase "Inventariar operacions i imports individuals" as Inventory
 usecase "Decidir trasllat/baixa per afectat" as Decide
 usecase "UC-105/28/29\nResoldre fons per inscrit" as Funds
 usecase "UC-74\nClassificar document fiscal" as Fiscal
 usecase "UC-124/129\nConciliar accés i matrícula" as Acad
}
G --> Main
C --> Funds
F --> Fiscal
Main ..> Inventory : <<include>>
Main ..> Decide : <<include>>
Funds ..> Main : <<extend>> (inscrit amb fons)
Fiscal ..> Main : <<extend>> (document afectat)
Acad ..> Main : <<extend>> (accés afectat)
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Gestió acadèmica"]
  a_1["Cobraments"]
  a_2["Responsable fiscal"]
  subgraph SIF_BOUNDARY["SIF · canvi massiu d'edició"]
    u_0(["UC-127<br/>Canviar estat edició"])
    u_1(["Inventariar operacions i imports individuals"])
    u_2(["Decidir trasllat/baixa per afectat"])
    u_3(["UC-105/28/29<br/>Resoldre fons per inscrit"])
    u_4(["UC-74<br/>Classificar document fiscal"])
    u_5(["UC-124/129<br/>Conciliar accés i matrícula"])
  end
  a_0 --> u_0
  a_1 --> u_3
  a_2 --> u_4
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_3 -.-> u_0
  u_4 -.-> u_0
  u_5 -.-> u_0
```

## 4. UML de classes — capçalera SQL i coordinació d'items pendent

```mermaid
classDiagram
class EditionLifecycleService {
 <<DISSENY: no acreditat>>
 +preview(editionKey,newState) impacted
 +applyApprovedBatch(changeRequest) batch
 +retryItem(batchId,idInsc) result
}
class MasterDataChangeRepository {
 <<DISSENY: SQL definit, UC-114>>
 +append(db,request) result
}
class EditionChangeItemRepository {
 <<DISSENY: taula d'items no acreditada>>
 +appendDecision(db,item) result
 +markStep(db,itemId,step) result
}
class AcademicEconomicStateEventRepository {
 <<DISSENY: SQL definit>>
 +append(db,event) result
}
class LegacyCourseSnapshotRepository {
 <<PHP existent: llegeix curs vigent per IDPAG>>
 +loadByIdpag(legacyDb,idpag,currentPaymentAmount) array
}
EditionLifecycleService --> MasterDataChangeRepository : versió d'edició
EditionLifecycleService --> EditionChangeItemRepository : decisions per persona
EditionLifecycleService --> AcademicEconomicStateEventRepository : efecte acadèmic separat
```

## 5. UML de seqüència — cancel·lació de pack/grup i cobrament tardà (OBJECTIU)

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant S as EditionLifecycleService [DISSENY]
participant B as EditionChangeItemRepository [DISSENY]
participant P as Factures/cobraments reals SIF
participant F as Classificador UC-74 [pendent]
participant A as Prisma/Moodle UC-124/129 [pendent]
G->>S: Cancel·lar edició E amb motiu i versió
S->>P: Inventariar reserves, factures, pagaments, callbacks en cua
S->>B: Guardar una decisió pendent per UUID_OPERATION/ID_INSC
S-->>G: Previsualització d'afectats i fons per component
G->>S: Aprovar resolució individualitzada
loop Cada inscripció afectada
 S->>B: Bloquejar item / llegir passos ja resolts
 S->>P: Consultar titular i import atribuït original
 alt Hi ha document fiscal que cal corregir
  S->>F: Classificar i executar correcció idempotent
 end
 opt Cal trasllat/retorn/saldo aprovat
  S->>P: Executar operació econòmica específica sense segon CHARGE
 end
 S->>A: Aplicar canvi acadèmic i verificar matrícula/acces
 A-->>S: Resultat per destí o incidència
 S->>B: Desar resultat individual i passos pendents
end
Note over S,A: El lot i el ledger quantitatiu són DISSENY, la factura original no es reescriu.
```

### 5.1. Acció independent: previsualitzar un canvi d'edició sense aplicar-lo — DISSENY

**Disparador propi:** gestió proposa una transició d'estat d'una edició; encara no l'aprova. **Precondicions:** clau/versió d'edició inequívoca, estat anterior i nou admès, accés de consulta autoritzat. **Postcondició:** inventari/versionat de totes les operacions impactades i proposta d'efectes per afectat; cap canvi de l'edició, `CHARGE`, `REFUND`, rectificativa, matrícula o missatge a l'alumne. No s'ha acreditat el mètode `EditionLifecycleService::preview()` com a PHP executable.

```plantuml
@startuml
left to right direction
actor "Gestió acadèmica" as G
actor "Cobraments" as C
rectangle "SIF PrisMa — previsualització d'edició (OBJECTIU)" {
 usecase "UC-127 / PREVIEW\nConsultar impacte abans d'aprovar" as Preview
 usecase "Verificar estat/versió i permís" as Check
 usecase "Inventariar factures, ingressos,\nreserves i callbacks pendents" as Inventory
 usecase "Separar imports per inscrit/\ncomponent i titular" as Split
 usecase "UC-74\nIdentificar afectacions fiscals" as Fiscal
}
G --> Preview
C --> Split
Preview ..> Check : <<include>>
Preview ..> Inventory : <<include>>
Preview ..> Split : <<include>> [OBJECTIU]
G --> Fiscal
@enduml
```

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant UI as Intranet gestió d'edicions [PENDENT]
participant S as EditionLifecycleService [DISSENY]
participant F as Factures i pagaments SIF [LECTURA]
participant L as Inscripcions, reserves i edicions llegades [LECTURA]
participant Q as Intencions TPV i callbacks pendents [LECTURA]
G->>UI: Proposar ACTIVE -> CANCELLED per edició E, versió v
UI->>S: preview(E,CANCELLED,v)
alt Edició ha canviat de versió o permís insuficient
 S-->>UI: CONFLICT/DENIED, no aplicar transició
 UI-->>G: Revisar nova versió abans de continuar
else Dades de partida vàlides
 S->>L: Llegir inscripcions incloent baixes pendents i places
 S->>F: Llegir factures, pagaments reals i assignacions
 S->>Q: Llegir DS_ORDER actius, intents i notificacions en cua
 S->>S: Generar N items amb UUID_OPERATION, ID_INSC, titular i fase
 S-->>UI: Snapshot d'afectats, casos sense cobrament i incidents
 UI-->>G: Mostrar efectes previstos per participant i pendents d'aprovar
end
Note over S,Q: Només lectures/proposta, cap canvi acadèmic, fiscal, cobrament, cancel·lació de reserva ni notificació. Endpoint preview no acreditat.
```

### 5.2. Acció independent: reprendre només un item parcial del lot — DISSENY

**Disparador propi:** canvi de l'edició ja aprovat, però un `ID_INSC`/`UUID_OPERATION` s'ha quedat a mig procés (p. ex. la decisió fiscal s'ha confirmat i ha fallat el pas acadèmic a Moodle). **Postcondició:** un únic resultat de recuperació per item, preservant factura, moviments i passos ja confirmats; incidència traçable si l'estat no és conciliable. `EditionLifecycleService::retryItem()` i `EditionChangeItemRepository` són propostes, **no** codi PHP implementat.

```plantuml
@startuml
left to right direction
actor "Worker de recuperació" as W
actor "Responsable acadèmica/fiscal" as R
rectangle "SIF PrisMa — recuperació per afectat (OBJECTIU)" {
 usecase "UC-127 / RETRY ITEM\nReprendre operació individual" as Retry
 usecase "Llegir checkpoints i fets\nfiscals/econòmics confirmats" as Read
 usecase "Reexecutar només la fase pendent" as Continue
 usecase "UC-53/81\nObrir incidència si hi ha divergència" as Incident
}
W --> Retry
R --> Retry
Retry ..> Read : <<include>>
Retry ..> Continue : <<include>>
R --> Incident
@enduml
```

```mermaid
sequenceDiagram
autonumber
actor W as Worker/gestió autoritzada
participant S as EditionLifecycleService [DISSENY]
participant B as EditionChangeItemRepository [DISSENY]
participant F as BD fiscal SIF [LECTURA]
participant A as Adaptador acadèmic/Moodle [PENDENT]
participant I as Gestor incidència [DISSENY]
W->>S: retryItem(batchId,ID_INSC)
S->>B: Bloquejar item i llegir versió/pasos confirmats
alt Item desconegut, reassignat o resolt per altre lot
 B-->>S: CONFLICT o ALREADY_DONE
 S-->>W: Reús/incident sense noves accions
else Item parcial conegut
 B-->>S: Factura/retorn confirmats, accés Moodle pendent
 S->>F: Reconsultar UUID_FACTURA, UUID_PAYMENT i fets confirmats
 alt Incoherència fiscal/econòmica amb checkpoint
  F-->>S: CONFLICT
  S->>I: Registrar divergència amb UUIDs i item
  S-->>W: Bloquejar automació, cap segon REFUND/R
 else Confirmacions compatibles
  F-->>S: UUIDs existents, no tornar a emetre/registrar
  S->>A: Reprendre únicament aplicació acadèmica pendent amb clau estable
  alt Moodle no confirma matrícula/baixa
   A-->>S: Estat desconegut o fallada
   S->>B: Conservar PENDING_RECONCILIATION [OBJECTIU]
   S-->>W: Incidència, reconsultar Moodle abans de repetir
  else Operació acadèmica confirmada
   A-->>S: ID de resultat al sistema acadèmic
   S->>B: Marcar fase ACADEMIC_DONE i item resolt [OBJECTIU]
   S-->>W: Resolució individual completada
  end
 end
end
Note over S,A: No hi ha commit distribuït SIF/Moodle. El checkpoint/worker són disseny, una falla no autoritza tornar a cobrar ni a facturar.
```

| ID de prova pendent | Entrada | Sortida exigible |
| --- | --- | --- |
| ED-127-07 | `preview()` sobre edició amb factura emesa pendent i callback antic en cua | Inventari de tots dos i cap mutació d'estat/cobrament/factura. |
| ED-127-08 | Versió d'edició canvia entre preview i aprovació | Conflicte de versió; regenerar inventari i requerir nova decisió. |
| ED-127-09 | Lot N: els primers dos items completats i tercer falla a Moodle | Reintentar només tercer i només fase pendent; cap segon `REFUND`, factura R ni `CHARGE`. |
| ED-127-10 | Falla la xarxa després que Moodle apliqui la baixa però abans d'obtenir resposta | Consultar estat real i recuperar l'operació idempotentment, sense executar una segona baixa incompatible. |
## 6. Traçabilitat

[UC-127 original](../06-fitxes-funcionals/uc-127.md) · [UC-114 versió producte](uc-114-versionar-producte-edicio.md) · [UC-122 component pack](uc-122-composicio-pack-component-indisponible.md) · [UC-105 traspassos](uc-105-reassignar-repartir-pagament.md) · [UC-124 estats acadèmics](uc-124-reconciliar-acces-certificat-baixa-deute.md) · [UC-121 reserva caducada](uc-121-repreuar-renovar-reserva-caducada.md) · [LegacyCourseSnapshotRepository](../../sif/src/Repository/LegacyCourseSnapshotRepository.php) · [Migració master_data_change_request i events](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) · [Model de fons individuals](00-revisio-moviments-inscripcions.md).

### Regla concreta per a una edició anul·lada · decisió confirmada 22/09/2026

**ACTUAL segons negoci, fins a contrast final del cos PHP i la pantalla:** enviar missatge d'anul·lació a les persones inscrites oferint **canviar d'edició o de curs** i **mantenir de moment la inscripció a l'edició original**. No derivar del sol canvi d'estat un trasllat/baixa acadèmica, baixa Moodle, devolució o rectificació fiscal. La mateixa persona de l'equip amb accés a la intranet decideix el canvi, sense segona aprovació interna. El resultat real de cada opció es documentarà segons les rutes específiques ja existents; cap import bancari es considera retornat sense l'operació corresponent.

**No barrejar ajornament i anul·lació:** si només canvia la data/hora/modalitat/hores/acreditació, es **notifica** i s'ofereix altra edició si no va bé, **sense exigir una acceptació prèvia**; el manteniment provisional a una edició anul·lada i l'oferta de canviar d'edició **o de curs** són el flux propi de l'anul·lació. No tractar com a «decisions pendents de negoci» aquestes dues regles ja facilitades. [Fitxa funcional UC-127](../06-fitxes-funcionals/uc-127.md).

**Limitació:** el codi complet d'`Intranet::desarCanvisEstatEnviarMsg_PreviIniciCursos()` i els seus efectes reals, les plantilles/destinataris i totes les variants de pantalla no s'han acabat de contrastar aquí. Una descripció històrica que el mètode «pot donar de baixa alumnes» no és prova que això sigui el comportament desitjat abans de rebre una resposta a una edició anul·lada.

### Diagrames d'activitat A127 — subfluxos concrets, font i estat

**Traça de pantalla:** canvi d'estat d'una edició des de la intranet; [wrapper actual `ajax/cursos/desarCanvisEstatEnviarMsg.php`](../../codi-drive/intranet-actual/ajax/cursos/desarCanvisEstatEnviarMsg.php#L11-L27), que llegeix `any`, `mes`, `curs`, `estatAnt`, `estat` per GET i crida `Intranet::desarCanvisEstatEnviarMsg_PreviIniciCursos()`. **Revisió ampliada:** el wrapper, el cos COMPLET del mètode a Intranet.php i les sentències SQL actuals ja s'han contrastat, incloses les branques d'anul·lació, pendent i actiu. Queden per comprovar la resta de handlers JS de la pàgina, els permisos desplegats, els resultats de BD i el lliurament real dels correus. Els dos diagrames finals són DISSENY amb regles de negoci confirmades i tasques tècniques pendents, **no codi implantat ni diagrames complets de tota la pàgina**. Aquestes accions pertanyen a UC-127 per estat, i a UC-114 per canvi de dades/versió; no fusionar-les.

#### A127-01 — ACTUAL: controlador de canvi d'estat (límit verificat)

```plantuml
@startuml
title A127-01 ACTUAL | Canvi d'estat, wrapper PHP verificat
start
:Rebre GET any, mes, curs, estatAnt i estat;
:Deserialitzar usuari i intranet des de la sessió;
:Cridar Intranet::desarCanvisEstatEnviarMsg_PreviIniciCursos(...);
note right
  Aquest bloc només representa
  el wrapper, no el mètode complet.
  Vegeu els diagrames detallats
  ACTUALS de cada estat a continuació.
end note
:Retornar al client la resposta del mètode;
stop
@enduml
```

#### A127-02 — FINAL: anul·lació d'edició (decisió de negoci confirmada)

```plantuml
@startuml
title A127-02 FINAL | Anul·lar edició i oferir alternatives
start
:Gestió selecciona anul·lació de l'edició;
:Validar actor i edició al servidor;
:Inventariar inscripcions, reserves i operacions afectades;
:Registrar transició d'estat i actor amb idempotència;
:Deixar cada inscripció a l'edició ORIGINAL;
:Enviar missatge d'anul·lació a les persones inscrites;
:Oferir canvi d'edició O de curs;
if (La persona sol·licita una alternativa?) then (Sí)
  :Tramitar la sol·licitud individual en el UC corresponent;
  :Comprovar plaça, inscripció, pagament i factura reals;
  if (Alternativa executada i verificada?) then (Sí)
    :Actualitzar l'estat de la inscripció afectada;
    :Notificar resultat real del canvi;
  else (No)
    :Mantenir situació anterior;
    :Registrar incidència o pendent per a aquella persona;
  endif
else (No / pendent de resposta)
  :Mantenir la inscripció a l'edició anul·lada;
  :Registrar resposta pendent, sense trasllat automàtic;
endif
:No executar devolució, baixa Moodle ni rectificació
pel sol fet d'anul·lar l'edició;
stop
@enduml
```

**Variant econòmica:** si hi ha una petició individual amb diferència d'import, factura existent o cobrament real, la decisió i els documents/moviments se'n deriven als UC econòmics i fiscals; no han de quedar ocults dins la notificació. **Respostes i terminis no acreditats:** no inventar una caducitat de la petició ni un trasllat forçat per manca de resposta.

#### A127-03 — FINAL: canvi de data/horari sense anul·lació (vinculat a UC-114)

```plantuml
@startuml
title A127-03 FINAL | Canvi notificable, no anul·lació
start
:Gestió decideix canvi excepcional d'edició;
:Validar actor, versió i operacions afectades;
:Publicar canvi de data, horari, modalitat,
hores o acreditació amb traça;
:Notificar persones inscrites del canvi;
note right
  No cal acceptació prèvia
  de la nova data/condició comunicada.
  Els termes econòmics ja acceptats
  no es reescriuen.
end note
if (La persona indica que no li va bé?) then (Sí)
  :Oferir canvi d'edició;
  :Tramitar la sol·licitud individual;
else (No)
  :Continuar amb l'edició modificada;
endif
:Conservar snapshot històric i documents emesos;
stop
@enduml
```

**Proves proposades, no executades:** (1) anul·lar amb tres persones: cap trasllat ni baixa per defecte i tres avisos rastrejables, una petició de canvi resolta independentment de les altres; (2) persona que no respon: inscripció encara a l'edició anul·lada; (3) canvi de data sense anul·lació: avís i cap exigència d'acceptació prèvia, amb alternativa si no li va bé; (4) factura o cobrament existent: cap devolució, rectificació o segona captura només per la notificació; (5) error d'enviament: reintentar només el missatge pendent, sense repetir el canvi d'estat ni els efectes individuals. Per tancar RM-037 falta contrastar els handlers JS i tots els modals de la pàgina, la resposta del servei a l'entorn real i executar aquestes proves; **el mètode llegat complet ja s'ha llegit**.


## 7. Diagrames d'activitat de l'estat d'edició amb el PHP complet

**Pàgina de preinici:** [`Intranet.php` L18948–18980](../../codi-drive/intranet-actual/Intranet.php#L18948-L18980) mostra cercador per any/mes i botó Cerca; [L18987–19224](../../codi-drive/intranet-actual/Intranet.php#L18987-L19224) genera taula de resultats amb codi, títol, inscrits, pagats, altres, estat i acció d'informació; inclou el botó **«Desa canvis i envia»**. [`desarCanvisEstatEnviarMsg.php`](../../codi-drive/intranet-actual/ajax/cursos/desarCanvisEstatEnviarMsg.php#L11-L27) és el controlador del canvi, i el cos complet [`Intranet::desarCanvisEstatEnviarMsg_PreviIniciCursos()`](../../codi-drive/intranet-actual/Intranet.php#L19238-L20127) executa les branques següents. **No suposar que la consulta de la pàgina és una transacció ni que els estats `T` tinguin una branca executiva pròpia en aquest mètode.**

### A127-CAN · Anul·lació — ACTUAL, consulta `INSC CURS=0` i baixa automàtica

```plantuml
@startuml
title A127-CAN ACTUAL | Anul·lar edició segons Intranet.php
start
:Rebre GET any, mes, curs, estatAnt i estat;
if (estat ANUL·LAR o ANUL·LAT?) then (Sí)
  :Llegir edició i tutor de curs;
  :Preparar comunicacions a tutor i equip intern;
  :UPDATE curs.ESTAT = 0;
  :Consultar curs antic i aula;
  :UPDATE aula / cursos amb valors d'anul·lació;
  :Buscar possibles edicions futures obertes;
  :SELECT inscripcions amb INSC CURS = 0;
  while (Queda una inscripció retornada?) is (Sí)
    :UPDATE inscripcions INSC CURS = X;
    :Guardar data, actor, motiu CURS ANUL·LAT;
    :Consultar factura i forma de pagament;
    :Construir missatge d'anul·lació per alumne;
    :Preparar correu a alumne i còpia interna;
  endwhile (No)
  :Retornar text de resultat;
else (No)
  :Seguir branques PENDENT / ACTIU / cap branca;
endif
note right
  Només es modifica a X el conjunt
  seleccionat amb INSC CURS = 0.
  No afirma baixa de TOTS els actius.
  Actualitzacions i correus són seqüencials.
end note
stop
@enduml
```

**Fonts exactes:** [L19263–19448](../../codi-drive/intranet-actual/Intranet.php#L19263-L19448), [L19500–19569](../../codi-drive/intranet-actual/Intranet.php#L19500-L19569), [L19580–19650](../../codi-drive/intranet-actual/Intranet.php#L19580-L19650), SQL [`buscarInscrCursByCursInsc` L695](../../codi-drive/intranet-actual/Intranet.php#L695-L695) i [`updInscBaixaCurs` L1044–1046](../../codi-drive/intranet-actual/Intranet.php#L1044-L1046). No s'ha comprovat encara si algun efecte de Moodle es dispara a través d'altres rutines fora d'aquest mètode.

### A127-CAN · Anul·lació — FINAL, regla confirmada (detall per inscrit)

```plantuml
@startuml
title A127-CAN FINAL | Anul·lació i decisió individual
start
:Actor amb permís selecciona anul·lació;
:Validar estat real, versió i clau idempotent;
:Inventariar totes les inscripcions i operacions vinculades;
:Registrar canvi estat a edició i event amb actor;
:Conservar totes les inscripcions a l'edició original;
:Desar avís a outbox per a cada persona inscrita;
:Notificar anul·lació i oferir edició o curs alternatius;
while (Queda una persona pendent de resposta?) is (Sí)
  if (Sol·licita canvi d'edició o curs?) then (Sí)
    :Verificar destí i plaça;
    :Consultar factura, imports i ingressos reals de la persona;
    :Tramitar UC canvi curs i efecte fiscal/econòmic si existeix;
    if (Canvi individual confirmat?) then (Sí)
      :Actualitzar inscripció i accés acadèmic;
      :Comunicar el resultat real;
    else (No)
      :Mantenir inscripció original i obrir incidència;
    endif
  else (Encara no respon)
    :Mantenir inscripció original i estat pendent;
    break
  endif
endwhile (No)
:No executar devolució o baixa automàtiques per anul·lar;
stop
@enduml
```

**La regla de manca de resposta no fixa cap termini:** el diagrama no suposa caducitat ni baixa per silenci. Tractar l'estat pendent com a registre per inscrit; els reintents han de processar només fases no completades.

### A127-PEN · Marcar PENDENT — ACTUAL i FINAL

```plantuml
@startuml
title A127-PEN ACTUAL | Marcar curs pendent i avisar tutor
start
:Rebre GET estat = PENDENT;
:UPDATE curs.ESTAT = P;
:UPDATE cursos.codi_udg = #;
:Consultar dades edició, tutor i aula;
:Construir/llançar comunicacions de curs pendent;
:Marcar flags d'avís de tutor i aula;
:Retornar text de resultat;
note right
  No es veu una fase de rollback
  conjunta de les dues actualitzacions
  i les comunicacions.
end note
stop
@enduml
```

```plantuml
@startuml
title A127-PEN FINAL | Canvi a pendent traçable
start
:Autoritzar actor i validar transició contra estat/versió real;
if (Transició permesa i nova?) then (Sí)
  :Registrar canvi a pendent amb idempotència;
  :Sincronitzar estats curs i cursos i resultat real;
  :Encolar avís a tutor quan correspongui;
  if (Avís fallit?) then (Sí)
    :Registrar lliurament pendent i reintentar només avís;
  else (No)
    :Mostrar estat pendent i comunicacions confirmades;
  endif
else (No)
  :Retornar estat existent o conflicte sense repetir enviament;
endif
stop
@enduml
```

**Fonts:** [`Intranet.php` L19653–19815](../../codi-drive/intranet-actual/Intranet.php#L19653-L19815), SQL [L1116–1121](../../codi-drive/intranet-actual/Intranet.php#L1116-L1121). L'objectiu de final no està implantat pel simple fet que `curs` i `cursos` ja tinguin estats.

### A127-ACT · Marcar ACTIU — ACTUAL i FINAL

```plantuml
@startuml
title A127-ACT ACTUAL | Activació des de PENDENT o ANUL·LAT
start
:Rebre GET estat = ACTIU i estatAnt;
if (estatAnt PENDENT o ANUL·LAT?) then (Sí)
  :UPDATE curs.ESTAT = 1;
  :UPDATE cursos.codi_udg = NULL;
  :Consultar curs i tutor;
  :Preparar avisos al tutor;
  :SELECT inscripcions de la convocatòria segons query pròpia;
  while (Queda una inscripció retornada?) is (Sí)
    :Consultar factura i forma de pagament;
    :UPDATE inscripcions.correu_pendent_inici = X;
    :Preparar comunicació d'inici a alumne i còpia interna;
    :Afegir text de resultat al client;
  endwhile (No)
else (No)
  :No executar la branca ACTIU d'aquest mètode;
endif
note right
  El text de resultat d'avís
  pot dir erròniament "anul·lació".
  L'UPDATE de correu no canvia
  INSC CURS en aquesta branca.
end note
stop
@enduml
```

```plantuml
@startuml
title A127-ACT FINAL | Activar edició sense duplicar efectes
start
:Verificar actor, estat real i transició vers ACTIU;
if (Transició autoritzada?) then (Sí)
  :Consultar inscripcions i operacions afectades;
  :Registrar versió i activar curs coherentment;
  :Encolar avís d'inici per destinatari admissible;
  :Distingir pendent d'avís i avís ja lliurat;
  if (Hi ha inscripció pendent o baixa prèvia?) then (Sí)
    :No reactivar automàticament ni inventar cobrament;
    :Derivar recuperació acadèmica per inscripció si es decideix;
  endif
  :Mostrar "activat" i resultat real de cada comunicació;
else (No)
  :Retornar conflicte o estat existent sense segona emissió;
endif
stop
@enduml
```

**Fonts:** [`Intranet.php` L19819–20120](../../codi-drive/intranet-actual/Intranet.php#L19819-L20120) i [`updCorreuPendentInici` L1149](../../codi-drive/intranet-actual/Intranet.php#L1149-L1149). Els missatges del nou sistema han de correspondre al canvi executat; evitar indicar anul·lació després d'un avís d'activació.

### Matriu de tancament d'aquestes accions

| Acció | Actual llegit al PHP/SQL | Regla FINAL confirmada / DISSENY | Prova executable |
| --- | --- | --- | --- |
| Cercar edició i obrir acció | UI PHP de cercador i taula de resultats verificada; handlers JS i captures no completats. | Cada acció només disponible per actor/edició autoritzat, amb dades de l'estat real. | Cercar any/mes buit, edició absent, dues aules, rol sense permís i selecció d'estat. |
| ANUL·LAR/ANUL·LAT | Estat de l'edició 0; `INSC CURS=0 → X`; avís per fila seleccionada, factures consultades. | **No donar de baixa ni moure inicialment cap inscripció; avisar totes les inscrites i oferir canvi d'edició o de curs.** | Inscripció `0` i `1`, persona sense resposta, pagada/facturada, error d'avís, callback tardà. |
| PENDENT | Estat `P`, `codi_udg=#`, avís al tutor. | Transició versionada i comunicació idempotent, sense efectes bancaris. | Reintent, canvis concurrents, tutor absent, fallada de lliurament. |
| ACTIU | Estat `1`, `codi_udg=NULL` des de PENDENT/ANUL·LAT; flag de correu `X`, missatge de resultat potencialment erroni. | Activació amb estat consistent i text correcte; no reviure inscripció prèviament donada de baixa per inèrcia. | PENDENT→ACTIU, ANUL·LAT→ACTIU, reintent i fallada parcial. |

**Límit de completitud:** s'han contrastat l'estructura de la pàgina i el PHP del canvi d'estat, però manca completar l'encadenament d'esdeveniments JS i els modals reals, les captures, el desplegament i les proves. Aquests diagrames completen les branques del mètode **amb el coneixement disponible**, sense donar per tancada la totalitat de RM-037.


## 8. Diagrames d'activitat de la pantalla d'estats: JS i PHP

**Pàgina efectiva:** [`cursos-previ-inici-cursos-estat-cursos.php`](../../codi-drive/intranet-actual/cursos-previ-inici-cursos-estat-cursos.php) + [`js/cursos-previ-inici-cursos-estat-cursos.js`](../../codi-drive/intranet-actual/js/cursos-previ-inici-cursos-estat-cursos.js). El mètode PHP de pàgina construeix cercador, taula d'edicions/estats i botons INFO i **Desa canvis i envia** [`Intranet.php` L18948–18980](../../codi-drive/intranet-actual/Intranet.php#L18948-L18980) i [L19125–19224](../../codi-drive/intranet-actual/Intranet.php#L19125-L19224).

### UI127-01 · Cercar, canviar etiquetes i desar — ACTUAL

```plantuml
@startuml
title UI127-01 ACTUAL | Pantalla preinici i guardat asíncron
start
:Carregar main i cercador ANY/MES;
if (ANY o MES tenen algun valor?) then (Sí)
  :GET cursos/buscarCursos amb any, mes i ordre;
  :Mostrar taula i recordar estats originals en estatsCursos;
  if (Clic a etiqueta estat?) then (Sí)
    :Alternar ACTIU -> PENDENT -> ANUL·LAT -> ACTIU;
    :Canviar etiqueta i classe CSS sense desar a BD;
  endif
  if (Clic Info?) then (Sí)
    :Obrir /curs/mostrar-curs per aquella edició;
  endif
  if (Clic Desar canvis i envia?) then (Sí)
    if (tePermisEdicio al client?) then (Sí)
      :Recórrer etiquetes amb valor diferent d'original;
      :Llançar GET AJAX asíncron PER CADA edició canviada;
      :Acumular respostes als callbacks done;
      :Mostrar Actualitzat! IMMEDIATAMENT;
      :Cridar reloadUrl SENSE esperar tots els done/fail;
      note right
        La confirmació anticipada no prova
        que les peticions hagin acabat.
        Un error d'una fila pot coexistir
        amb el missatge de lot actualitzat.
      end note
    else (No)
      :Mostrar modal sense permís;
    endif
  endif
else (No)
  :Mostrar error de cerca;
endif
stop
@enduml
```

**Validació de cerca tal com està programada:** el JS mostra l'error obligatori només si **ANY i MES són tots dos buits** [L114–130](../../codi-drive/intranet-actual/js/cursos-previ-inici-cursos-estat-cursos.js#L114-L130); si un és buit i l'altre no, intenta cercar igualment. No documentar el codi actual com si validés que tots dos camps estan plens. **P127-06:** provar any buit/mes vàlid i inversa, i definir/validar el comportament final al backend.

**Fonts:** [JS L114–157](../../codi-drive/intranet-actual/js/cursos-previ-inici-cursos-estat-cursos.js#L114-L157), [L159–204](../../codi-drive/intranet-actual/js/cursos-previ-inici-cursos-estat-cursos.js#L159-L204), [L208–248](../../codi-drive/intranet-actual/js/cursos-previ-inici-cursos-estat-cursos.js#L208-L248), [L251–259](../../codi-drive/intranet-actual/js/cursos-previ-inici-cursos-estat-cursos.js#L251-L259). La petició GET enviada és el wrapper [`desarCanvisEstatEnviarMsg.php`](../../codi-drive/intranet-actual/ajax/cursos/desarCanvisEstatEnviarMsg.php#L11-L27), que desencadena les branques actuals A127-CAN/PEN/ACT de la secció 7.

### UI127-01 · Cercar, previsualitzar i desar — FINAL

```plantuml
@startuml
title UI127-01 FINAL | Canvis d'estat amb resultats per edició
start
:Entrar a pantalla i autoritzar actor;
:Seleccionar any/mes i consultar edicions vigents;
if (Consulta i actor vàlids?) then (Sí)
  :Mostrar cada edició amb estat i versió real;
  :Seleccionar noves transicions per fila;
  if (Clic Info?) then (Sí)
    :Obrir consulta UC-114 amb permís per recurs;
  endif
  if (Clic Desar canvis i envia?) then (Sí)
    :Consultar impacte real i mostrar previsualització;
    :Registrar una comanda idempotent per edició autoritzada;
    :Esperar resultat de cadascuna o registrar-la PENDENT;
    if (Totes les edicions finalitzades?) then (Sí)
      :Mostrar confirmació amb IDs i estats verificats;
    else (No)
      :Mostrar edicions completes, pendents i fallides;
      :Oferir consulta/reintent de les fases pendents;
    endif
    :Desar notificacions després del commit i verificar lliurament;
    :Rellegir estats reals abans d'actualitzar pantalla;
  endif
else (No)
  :Mostrar error o denegar consulta sense escriptures;
endif
stop
@enduml
```

**Anul·lació:** una fila que passa a ANUL·LAT segueix el contracte confirmat de **conservar les inscripcions a l'edició original i oferir canvi d'edició o de curs**; el resultat del lot no és un permís per executar `updInscBaixaCurs` per les files `INSC CURS=0`. **Proves no executades:** dues edicions, una fallida; doble clic/desat repetit; nova petició amb la pàgina recarregada; estat modificat concurrentment; avís que falla després del commit; persona que no respon a l'anul·lació; reactivació amb inscripció antiga `X`.

**Límit:** el JS de la pantalla i les branques del mètode PHP estan documentats; falta corroboració visual/captures de tots els modals i resultats de l'entorn real, així com execució de les proves. [Fitxa funcional UC-127, controls UI](../06-fitxes-funcionals/uc-127.md#24-controls-reals-de-la-pantalla-de-preinici--javascript-contrastat).


</details>
