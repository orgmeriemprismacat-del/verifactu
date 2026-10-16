# UC-118 · Gestionar el grup abans d'emetre o cobrar

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-118.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-118/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-118/README.md).

El lector recupera membres/responsable del grup i el stager congela obligació; editar composició abans d'emetre requereix nova validació d'oferta; afegir/treure membre amb factura emesa són UC-016a/b.

**Frontera funcional:** Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-118 classes · contrast parcial](../../documentacio/04-casos-us/UC-118/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-118/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-118/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-118 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-118/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-118/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-118/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-118 activitats · contrast parcial](../../documentacio/04-casos-us/UC-118/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-118/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-118/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

El lector recupera membres/responsable del grup i el stager congela obligació; editar composició abans d'emetre requereix nova validació d'oferta; afegir/treure membre amb factura emesa són UC-016a/b.

**Correspondència amb la fitxa:** `UC118-FLOW-001`, `UC118-COMP-001`, `UC118-FISC-001`, `UC118-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-118.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-118.** Preparar grup abans de pagar és diferent de modificar membres després d'emetre. El snapshot necessita participants, responsable, pagador, receptor i imports congelats.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-118/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** preparar/validar responsable, participants, cursos, tram de descompte, pagador, receptor i línies, i **bloquejar el snapshot abans del TPV**. La fitxa original deixa pendents el moment de tancament del grup, recalcular trams i determinar factura/receptor per composició.

**Evidència de PHP existent:** `LegacyGroupSnapshotRepository::loadByIdpag()` busca inscripcions llegades `TIPUS_INSC='G'` amb un `IDPAG` compartit i el responsable a `respGrups`; `LegacyGroupInvoicePayloadBuilder::build()` exigeix responsable i almenys un participant, produeix **una línia `INSCRIPCIO` per membre** més les relacions de grup i cada inscrit, amb un receptor construït a partir de `responsible`. `RedsysGroupInvoiceService` pot facturar des del snapshot d'intenció validada o recuperar l'estat llegat després de la notificació. **Cap d'aquests components és un editor/orquestrador de grup previ** amb càlcul general de tram, control de places o decisió fiscal de receptor; `IDPAG` compartit **no acredita un sol titular econòmic legítim**.

## 1. Fitxa funcional específica

| Aspecte | Contracte |
| --- | --- |
| Actors | Responsable de grup, participants i operador/gestió; pagador i receptor de factura poden ser persones diferents del responsable acadèmic. |
| Entrada | `UUID_OPERATION` de grup, `IDPAG` quan hi és, `ID_INSC` per participant, producte/edició i places individuals, bases i descomptes per línia, regla/versió de tram, pagador, receptor, estat, `REQUEST_ID` i correlació. |
| Validació | Elegibilitat de cada membre, reserva/capacitat, existència d'un responsable real, compatibilitats de descompte i receptor/es fiscals; el nombre de membres **no** s'ha de deduir de `DS_ORDER` o d'un únic `IDPAG`. |
| Persistència SQL definida | `commercial_operation`, `commercial_operation_party`, `commercial_operation_line` i `capacity_reservation` preveuen una operació amb N participants i línies. **No s'ha acreditat** al PHP el writer que gestioni membres/trams i transicions. |
| Codi fiscal existent | El builder de grup pren les línies del snapshot, `lineAmounts()` parteix del camp `TOTAL`/`A_PAGAR` del participant i només reconstrueix descompte quan hi ha base explícita. **No calcula automàticament els trams comercials del grup**; aquest import llegat requereix verificació perquè `A_PAGAR` pot variar amb cobraments/ajustos. |
| Moment de bloqueig | UC-112 congela **participants, línies, imports, pagador, receptor i places** abans d'emetre/facturar; un membre afegit després requereix versió/decisió expressa, no un `UPDATE` de les línies emeses. |
| Economia | Grup de N participants pot tenir **un** cobrament bancari del pagador i N imports assignats internament a les inscripcions. `payment_allocation` per factura no substitueix un ledger individual; el descompte no és moviment bancari. |

### 1.1. Flux objectiu del grup obert

1. Gestió identifica responsable, pagador, receptor i participants reals, cadascun amb inscripció, curs/edició, disponibilitat i estat; UC-107 evita duplicitats per persona/edició, UC-115 gestiona places quan hi hagi reserva.
2. El servei **pendent** aplica el tram comercial aprovat al conjunt de membres **elegibles**, calcula base/descompte/total **per membre** i deixa constància de regla i versió. Una modificació dels participants abans del tancament revalida totes les línies afectades.
3. Consulta/decideix receptor fiscal, agrupació de documents i relacions de pagador: `respGrups` és una font llegada que el builder usa com a receptor, però **no substitueix la validació de la titularitat fiscal** en cada composició de grup.
4. Guarda versions de l'operació i un snapshot amb membres, imports i estat de places. **La migració SQL permet camps comercials, però no demostra un servei de bloqueig del grup.**
5. Quan els membres i la classificació estan acceptats, UC-112 congela la versió. El canal crea intenció `SOURCE_TYPE=GRUP` (UC-63) amb l'import total i el snapshot correcte, sense tornar a calcular-lo al callback.
6. Si el pagament real es confirma, el handler `RedsysGroupInvoiceService` existent pot construir la factura des del snapshot i vincular totes les relacions. **La integració amb el procés previ, l'atribució per inscrit i l'accés acadèmic final no estan acreditats.**
7. Si hi ha alta/baixa **després** d'emetre, derivar a UC-16a/16b i a les decisions fiscals/econòmiques corresponents; la factura original i `UUID_PAYMENT` es preserven.

### 1.2. Alternatives i proves

| Situació | Tractament |
| --- | --- |
| Membre afegit abans de congelar | Recalcular tram i imports segons regla comercial real; nova versió coherent del grup. |
| Membre afegit després d'iniciar TPV | Bloquejar snapshot anterior o cancel·lar/renovar oferta abans del cobrament; **no** canviar línies sota el mateix `DS_ORDER`, que compara snapshot. |
| Membre afegit després de factura | UC-16a: via fiscal adequada i cobrament addicional real si arriba, no editar factura original. |
| Membre de baixa després d'haver pagat | UC-16b: importar la quota real atribuïda a aquest inscrit, retorn/saldo al titular quan correspongui, altres membres intactes tret de correcció formal. |
| Responsable diferent del pagador | La dada llegada `respGrups` no decideix per si sola qui és receptor fiscal legítim; classificar-ho abans d'emetre. |
| `A_PAGAR` d'una inscripció amb pagament parcial | No confondre **saldo pendent** amb preu original de línia; comprovar snapshot abans de generar factura de grup. |
| Dos participants curs/edició diferents | Preservar dues línies `INSCRIPCIO` i títols/edicions corresponents; no duplicar el curs del primer membre. |

**Bloquejants:** política de trams, tancament i versions del grup, receptor per composició, locks de membres/places, origen dels imports del llegat i atribució individual del pagament. No s'han executat proves PHP del coordinador perquè no s'ha acreditat com a implementat.

### 1.3. Consultes llegades del grup i frontera entre responsable i receptor

**D'on surt realment cada dada del grup.** El procediment de «Passar pagaments» identifica `TIPUS_INSC='G'`, `IDPAG` compartit i `respGrups`; `buscarPersRespGrup2` cerca grup per DNI de responsable o participant, `buscarPersGrup` recupera membres, `buscarPagamentsGrup` agrega imports, fraccions i `FACTURA_RELACIONADA`, i `searchMembresGrup/searchMembresGrup2` recorren participants per actualitzar-los. El repositori `LegacyGroupSnapshotRepository` recupera els inscrits per `IDPAG` i una fila de `respGrups`. **La consulta no acredita per si mateixa un preu per membre vigent ni una representació fiscal de l'empresa**: el flux comercial atribueix el preu de participant a `descomptes_grup`, pendent de contrast amb el SQL final.

**Responsable acadèmic, pagador i receptor fiscal.** `LegacyGroupInvoicePayloadBuilder::billing()` transforma `respGrups.NOM/COGNOMS/DNI/ADRECA` en receptor de la factura. Això pot coincidir amb un responsable particular, però quan paga una escola o empresa cal carregar **la identitat fiscal de l'entitat real per ID intern**, no substituir-la pel DNI de la persona de contacte. El nombre de membres amb el mateix `IDPAG` no estableix qui suporta el deute. Congelar i autoritzar per separat responsable del grup, contacte, pagador i receptor abans d'emetre o crear la intenció TPV.

**Preu i identitat de cada participant.** El builder genera una línia per `ID_INSC` i usa `TOTAL` o, si falta, `A_PAGAR` del snapshot; no aplica per ell mateix una consulta al quadre `descomptes_grup`. Si `A_PAGAR` és un pendent modificat per fracció/ajust, no reutilitzar-lo com a **preu de prestació** en una factura nova. Comprovar base, tram, descompte i total **per persona**, així com `ANY/MES/CURS` de cada línia, abans de congelar oferta. El nom del participant pot aparèixer quan pertoqui per justificació; el DNI es conserva internament i la seva inclusió visible requereix una necessitat acreditada, no copiar indiscriminadament tots els identificadors al PDF.

**Canvi de composició del grup.** Abans de la factura, una incorporació pot modificar el tram de descompte dels membres existents i demana recalcular l'**oferta completa** i revalidar places. Si hi ha `DS_ORDER` anterior, no modificar-ne el snapshot signat; si ja hi ha una factura d'empresa real, l'alta o baixa va a UC-16a/16b i no a una reescriptura de línies. La factura d'empresa conserva una relació amb N inscrits, però els participants **no reben el PDF complet** només per figurar en `fact_rels`.

### 1.4. Proves de responsable, trams i grup real (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| GR-118-01 | `respGrups` identifica un docent que gestiona un grup pagat per escola | Receptor fiscal de l'entitat acreditada, contacte gestor separat; no factura al DNI del docent per defecte. |
| GR-118-02 | Grup té membres amb `A_PAGAR` reduït per fracció anterior | Oferta/línies segons import de prestació congelat, no segons saldo pendent llegat. |
| GR-118-03 | Afegir membre fa canviar el tram de `descomptes_grup` abans del TPV | Revalidar import de tots els membres i nova acceptació/snapshot; no només la línia afegida. |
| GR-118-04 | Dos membres comparteixen `IDPAG` però diferents cursos/edicions | Dues línies amb el seu curs i plaça; un únic ingrés extern només si realment és conjunt. |
| GR-118-05 | Alumne demana factura del grup pagada per empresa | Mostrar només cobertura mínima autoritzada, no CIF/document complet de la resta del grup. |
| GR-118-06 | Factura real prèvia emesa per l'empresa i transferència posterior | `registerPayment()` contra UUID existent, no nova emissió per cada participant. |

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Responsable de grup" as R
actor "Gestió autoritzada" as G
actor "Pagador" as P
rectangle "SIF · grup abans de la factura" {
 usecase "UC-118\nGestionar grup obert" as Main
 usecase "Validar membres, edicions i places" as Members
 usecase "Calcular tram i imports individuals" as Price
 usecase "Decidir receptor i pagador" as Fiscal
 usecase "UC-112\nCongelar operació de grup" as Freeze
 usecase "UC-63\nCrear intenció de grup" as Intent
}
R --> Main
G --> Main
P --> Intent
Main ..> Members : <<include>>
Main ..> Price : <<include>>
Main ..> Fiscal : <<include>>
G --> Freeze
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Responsable de grup"]
  a_1["Gestió autoritzada"]
  a_2["Pagador"]
  subgraph SIF_BOUNDARY["SIF · grup abans de la factura"]
    u_0(["UC-118<br/>Gestionar grup obert"])
    u_1(["Validar membres, edicions i places"])
    u_2(["Calcular tram i imports individuals"])
    u_3(["Decidir receptor i pagador"])
    u_4(["UC-112<br/>Congelar operació de grup"])
    u_5(["UC-63<br/>Crear intenció de grup"])
  end
  a_0 --> u_0
  a_1 --> u_0
  a_2 --> u_5
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_0 -.->|include| u_3
  a_1 --> u_4
```

## 3. UML de classes — gestió pendent i constructor fiscal real

```mermaid
classDiagram
direction LR
class GroupCheckoutCoordinator {
 <<DISSENY: no acreditat>>
 +addOrRemoveMember(command) group
 +previewAndFreeze(group) snapshot
}
class GroupDiscountPolicy {
 <<DISSENY: política pendent>>
 +priceLines(group,ruleVersion) lines
}
class CommercialOperationRepository {
 <<DISSENY: taules SQL definides>>
 +saveGroupVersion(db,group) result
}
class LegacyGroupSnapshotRepository {
 <<PHP existent>>
 +loadByIdpag(legacyDb,idpag,currentPaymentAmount) array
}
class LegacyGroupInvoicePayloadBuilder {
 <<PHP existent>>
 +build(snapshot) array
}
class RedsysGroupInvoiceService {
 <<PHP existent>>
 +issueFromIntentSnapshot(db,dsOrder,snapshot) array
}
class EnrollmentFundMovementRepository {
 <<PROPOSTA: no implementada>>
 +append(db,movement) result
}
GroupCheckoutCoordinator --> GroupDiscountPolicy : imports per membre
GroupCheckoutCoordinator --> CommercialOperationRepository : membres i versions
RedsysGroupInvoiceService --> LegacyGroupInvoicePayloadBuilder : factura a partir de snapshot
RedsysGroupInvoiceService --> LegacyGroupSnapshotRepository : ruta alternativa llegada
GroupCheckoutCoordinator --> EnrollmentFundMovementRepository : atribució quan hi ha ingrés real
```

El constructor de factura de grup existent **no** depèn del coordinador pendent; això requereix integrar i provar l'adaptador comercial.

## 4. Seqüència — grup obert, tancament i compra (DISSENY/PARCIAL)

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant C as GroupCheckoutCoordinator [DISSENY]
participant P as GroupDiscountPolicy [DISSENY]
participant O as commercial_operation + lines [SQL]
participant I as RedsysPaymentIntentService [PHP]
participant Bank as Redsys
participant W as Worker [UC-03]
participant R as RedsysGroupInvoiceService [PHP]
participant L as Ledger per inscripció [PROPOSTA]
G->>C: Preparar responsable, pagador, dos membres i edicions
C->>P: priceLines(membres,regla,versió)
P-->>C: Base/descompte/total de cada inscrit
C->>O: Guardar composició i receptor classificado [writer pendent]
G->>C: Confirmar tancament del grup
C->>O: Congelar versió UC-112
C->>I: create(GRUP,DS_ORDER,total,snapshot grup)
I-->>C: UUID_INTENT PENDING
C->>Bank: Iniciar pagament conjunt
Bank->>W: Callback autoritzat i job
W->>R: issueFromIntentSnapshot(db,DS_ORDER,snapshot)
R-->>W: UUID_FACTURA i UUID_PAYMENT del grup
W->>L: Atribuir fons a ID_INSC_A/B segons imports reals
Note over C,L: Grup previ, trams i ledger són disseny, la construcció fiscal des de snapshot sí existeix
```

## 5. Traçabilitat

[UC-118 original](../06-fitxes-funcionals/uc-118.md) · [UC-16 facturació de grup](uc-016-facturar-grup.md) · [UC-16a alta després d'emetre](uc-016a-afegir-participant-grup-emes.md) · [UC-16b baixa després d'emetre](uc-016b-treure-participant-grup-emes.md) · [UC-112 snapshot](uc-112-congelar-snapshot-abans-tpv.md) · [LegacyGroupSnapshotRepository](../../sif/src/Repository/LegacyGroupSnapshotRepository.php) · [LegacyGroupInvoicePayloadBuilder](../../sif/src/Service/LegacyGroupInvoicePayloadBuilder.php) · [RedsysGroupInvoiceService](../../sif/src/Service/RedsysGroupInvoiceService.php) · [Registre de fons individual](00-revisio-moviments-inscripcions.md).


</details>
