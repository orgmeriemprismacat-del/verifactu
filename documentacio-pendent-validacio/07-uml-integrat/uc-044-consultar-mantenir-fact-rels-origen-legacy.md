# UC-44 · Consultar i mantenir `fact_rels` i la relació amb l'origen llegat

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-044.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-044/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-044/README.md).

InvoiceRepository construeix índex de línies per origen; insertRelations posa ID_FACTURA_LINIA només quan hi ha un candidat únic, altrament null; la consulta o reparació de relacions llegades requereix abast i decisió propis.

**Frontera funcional:** Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-044 classes · contrast parcial](../../documentacio/04-casos-us/UC-044/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-044/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-044/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-044 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-044/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-044/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-044/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-044 activitats · contrast parcial](../../documentacio/04-casos-us/UC-044/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-044/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-044/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

InvoiceRepository construeix índex de línies per origen; insertRelations posa ID_FACTURA_LINIA només quan hi ha un candidat únic, altrament null; la consulta o reparació de relacions llegades requereix abast i decisió propis.

**Correspondència amb la fitxa:** `UC44-FLOW-001`, `UC44-COMP-001`, `UC44-FISC-001`, `UC44-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-044.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-044.** insertRelations ja incorpora ID_FACTURA_LINIA al SQL; queda superada la negació antiga que mai s'omple. Això no demostra atribució inequívoca de totes les relacions ni cobertura de dades WEB.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-044/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** el model existeix; consulta, divergències i manteniment controlat al panell són pendents. **Estat [BASE/PARCIAL].** `fact_rels` és una relació documental; **no és el llibre de cobraments ni una autorització d'accés universal**.

## Evidència de codi i esquema

`InvoiceRepository::insertRelations()` insereix per factura `SOURCE_TYPE`, `SOURCE_ID`, `RELATION_TYPE`, `FACTURA_RELACIONADA`, `IDPAG`, `DS_ORDER` i `VISIBLE_ALUMNE` de `payload['relations']`. El DDL de `fact_rels` també conté `ID_FACTURA_LINIA` amb FK a `factura_linia`, però **el mètode actual no l'omple**. Per tant, no es pot afirmar que cada relació de participant estigui vinculada a una línia fiscal individual a través d'aquest camp.

El builder de grup crea relacions `INSCRIPCIO` amb `VISIBLE_ALUMNE=0` per participant i una factura del responsable. `LegacySyncService` recorre relacions de tipus `INSCRIPCIO`; `LegacySyncRepository` posa `FACTURA_RELACIONADA=COALESCE(FACTURA_RELACIONADA,?)` i concatena `OBSERVACIONS`. **No comprova files afectades ni repara un ID de factura llegat contradictori**, i un retry pot duplicar la nota. Les relacions no tenen camp d'import assignat per inscripció; `payment_allocation` assigna pagament a factura, no a `ID_INSC`.

## Fitxa funcional específica

| Acció | Regla |
| --- | --- |
| Consultar | Cercar per `UUID_FACTURA`, `SOURCE_TYPE/SOURCE_ID`, `IDPAG`, `DS_ORDER`, `FACTURA_RELACIONADA` i, si existeix, `ID_FACTURA_LINIA`. Mostrar les relacions **reals**, distingint origen, altres vincles i document fiscal immutable. |
| Autoritzar | `VISIBLE_ALUMNE` és un senyal de la relació; el controlador també ha de verificar **subjecte, `ID_INSC`, receptor/pagador i rol**. Un email compartit o conèixer `IDPAG` no dóna accés a factura d'empresa. |
| Detectar divergència | Comparar cada `source_id` amb el llegat i cada UUID/número amb la factura real; detectar referència llegada absent, `COALESCE` que conserva un valor erroni, relació amb línia no vinculada i múltiples `DS_ORDER` legítimes de pagaments fraccionats. |
| Mantenir | **No executar `UPDATE` massiu de `fact_rels`** per fer quadrar observacions. Aprovar reparació de la referència d'origen amb causa, abans/després, actor, idempotència i auditoria; preservar l'històric d'atribució i distingir error de mapeig d'error de factura real (UC-74). |
| Quantificar | Una fila `INSCRIPCIO` només relaciona, no expressa **quants euros** d'un ingrés de grup corresponen a l'alumne. Cal ledger quantitatiu `enrollment_fund_movement` **proposat/no implementat**; no dividir el total per nombre de relacions. |
| Diners/AEAT | Corregir mapeig no crea `CHARGE/REFUND`, no modifica factura, `factura_registres`, cadena ni cua; si existeix canvi de prestació/document real, derivar al cas fiscal/econòmic explícit. |

### Flux objectiu

1. Operador selecciona factura o origen, consulta files `fact_rels` i els recursos reals associats amb permís servidor; mostra `ID_FACTURA_LINIA` com a **absent** quan és `NULL`, no reconstrueix una equivalència falsa.
2. Classifica diferència: identificador llegat desaparegut, error d'IDPAG, relació legítima a diverses inscripcions, referència `FACTURA_RELACIONADA` contradictòria o problemes d'accés.
3. Abans d'una correcció, consulta snapshot fiscal, events i cobrament **real**; una relació alterada no autoritza canviar la quantia d'un pagament ni crear una altra factura.
4. Registra decisió/reparació d'origen com a event auditable **pendent** i propaga només el camp legítim. Si el valor de la factura fiscal és erroni, UC-74 exigeix una classificació independent.
5. Reconsulta SIF i llegat, confirma resultat per item i conserva incidència UC-82 si alguna destinació falla. No donar per resolta la reconciliació per haver concatenat `OBSERVACIONS`.

**Proves:** factura de grup amb tres `fact_rels` i un sol ingrés; `ID_FACTURA_LINIA=NULL`; referència llegada errònia però no nul·la; callback duplicat i dos `DS_ORDER` fraccionats; `VISIBLE_ALUMNE=0`; retry de sincronització que duplica la nota.

### Llegat de factura relacionada, grup i permís de consulta per participant

**Per què existeix l'agrupador antic.** Les pantalles «Generar factura abans de pagar» i «Passar pagaments» poden associar diverses inscripcions del mateix curs/edició a una **factura real única** de l'empresa/responsable i conservar una `FACTURA_RELACIONADA` com a referència de família. El procediment de facturació estableix que aquest camp també pot agrupar factura ordinària A i rectificativa R històriques; **no substitueix** la relació fiscal directa entre UUIDs d'original/rectificativa. La cerca per `FACTURA_RELACIONADA` ha de mostrar la família com a índex històric, no donar per acreditat que tots els documents comparteixen receptor, línies, estat o visibilitat.

**Una fila no és una línia fiscal ni una quota.** `InvoiceRepository::insertRelations()` no emplena actualment `fact_rels.ID_FACTURA_LINIA`, tot i que la columna existeix al model. Per tant, la vista no pot assegurar per defecte que cada `ID_INSC` estigui referenciat a una línia fiscal concreta, ni que un pagament de 200 € repartit entre dues persones s'expressi com 100 €/100 €: el registre de fons per inscripció és **proposta pendent**. En canvis de curs o de grup, mostrar estat històric de la relació i event de canvi abans de suggerir una correcció, en lloc de reescriure `SOURCE_ID` sense traça.

**Visibilitat no transferible entre membres de grup.** El builder de grup crea relacions de participant `INSCRIPCIO` amb `VISIBLE_ALUMNE=0`. L'alumne pot necessitar conèixer que la seva inscripció és coberta per una empresa i el seu estat acadèmic/econòmic mínim, però no obté automàticament el **PDF de la factura completa**, les dades fiscals del responsable o els altres participants. L'empresa o responsable han d'acreditar representació i autorització; el seu correu de contacte no és per si sol prova universal de titularitat fiscal. La consulta i el manteniment d'UC-44 són tasques d'operador fiscal autoritzat, mentre que UC-07/80 decideixen la informació mínima visible a cada canal.

### Proves complementàries per grup i agrupador (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| RL-44-01 | Factura única d'empresa amb tres `fact_rels` de participant | Una factura real, tres vincles i cap import individual inventat. |
| RL-44-02 | `ID_FACTURA_LINIA` de la relació és NULL | Mostrar línia no vinculada, no deduir relació 1:1 sense prova. |
| RL-44-03 | FACTURA_RELACIONADA agrupa A i R | Documents separats amb relació directa fiscal conservada. |
| RL-44-04 | Alumne figura en un grup amb VISIBLE_ALUMNE=0 | Estat mínim de cobertura, no factura/PDF complet de l'empresa. |
| RL-44-05 | ID_INSC canvia de curs després d'emetre factura | Historial de l'origen i classificació fiscal separada, no UPDATE indiscriminat. |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Operador SIF autoritzat" as O
actor "Alumne amb permís" as A
rectangle "SIF · traçabilitat d'origen" {
 usecase "UC-44\nConsultar/mantenir fact_rels" as Main
 usecase "Verificar permisos i factura original" as Auth
 usecase "Comparar origen i referència llegada" as Compare
 usecase "UC-82\nRegistrar divergència i reparació" as Repair
 usecase "Verificar resultat per destinació" as Verify
}
O --> Main
A --> Auth
Main ..> Auth : <<include>>
Main ..> Compare : <<include>>
Repair ..> Main : <<extend>> (divergència acreditada)
Repair ..> Verify : <<include>>
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Operador SIF autoritzat"]
  actor_1["Alumne amb permís"]
  subgraph SIF_BOX["SIF · traçabilitat d'origen"]
    uc_0(["UC-44<br/>Consultar/mantenir fact_rels"])
    uc_1(["Verificar permisos i factura original"])
    uc_2(["Comparar origen i referència llegada"])
    uc_3(["UC-82<br/>Registrar divergència i reparació"])
    uc_4(["Verificar resultat per destinació"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_1
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_3 -.->|extend| uc_0
  uc_3 -.->|include| uc_4
```

## UML de classes

```mermaid
classDiagram
class FactRelationMaintenanceService {
 <<DISSENY: consulta i reparació no acreditades>>
 +inspect(uuidFactura,actor) relations
 +proposeRepair(relationId,change) decision
}
class InvoiceRepository {
 <<PHP existent: insereix relacions en emissió>>
 +createInvoiceGraph(db,payload,seq,chainState) array
}
class LegacySyncService {
 <<PHP existent: sync resum per INSCRIPCIO>>
 +syncAfterSifSuccess(legacyDb,relations,uuidFactura,numVisible,estatCobrament) void
}
class LegacySyncRepository {
 <<PHP existent: COALESCE i CONCAT>>
 +syncInscripcioSummary(legacyDb,idInsc,facturaRelacionada,uuidFactura,numVisible,estatCobrament) void
}
class ReconciliationItemRepository {
 <<DISSENY: reconciliation_item SQL definit>>
 +append(db,difference) item
}
FactRelationMaintenanceService --> ReconciliationItemRepository : divergències
FactRelationMaintenanceService ..> InvoiceRepository : relacions creades en emissió
LegacySyncService --> LegacySyncRepository : resum llegat
```

## UML de seqüència — referència llegada contradictòria

```mermaid
sequenceDiagram
actor O as Operador
participant S as FactRelationMaintenanceService [DISSENY]
participant F as fact_rels + factura [SIF]
participant L as inscripcions [llegat]
participant R as ReconciliationItemRepository [DISSENY]
O->>S: Consultar factura de grup per UUID_FACTURA
S->>F: Carregar relacions, ID_FACTURA_LINIA i VISIBLE_ALUMNE
S->>L: Consultar ID_INSC i FACTURA_RELACIONADA
alt L'origen apunta a una altra factura
 S->>R: Registrar diferència amb ambdues referències
 S-->>O: Proposta de reparació de mapeig, no de factura
 O->>S: Aprovar reparació d'origen autoritzada
 S->>L: Actualitzar amb comprovació de valor anterior [writer pendent]
 S->>F: Revalidar factura i relacions originals
else Referències concordants
 S-->>O: Cap canvi, sense moviment econòmic
end
Note over S,L: syncInscripcioSummary actual conserva un valor previ no nul i concatena notes al retry.
```

## Traçabilitat

[UC-44 original](../06-fitxes-funcionals/uc-044.md) · [UC-82 conciliació](uc-082-reconciliar-sif-bd-llegada.md) · [UC-80 accés fiscal](uc-080-servir-registrar-acces-document-fiscal.md) · [InvoiceRepository](../../sif/src/Repository/InvoiceRepository.php) · [LegacySyncRepository](../../sif/src/Repository/LegacySyncRepository.php) · [DDL fact_rels](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) · [Traça de fons per inscripció](00-revisio-moviments-inscripcions.md).


</details>
