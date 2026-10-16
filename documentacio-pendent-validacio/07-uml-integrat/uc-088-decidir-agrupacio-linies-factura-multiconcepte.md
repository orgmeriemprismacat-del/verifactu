# UC-88 · Decidir si una compra multiconcepte exigeix una factura o diverses

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-088.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-088/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-088/README.md).

El bridge compartit valida context congelat i delega settlement d'un rebut; el nucli rellegeix cobertura/fons i registra un CHARGE amb assignacions; N línies no acrediten executor de N factures noves multireceptor.

**Frontera funcional:** Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-088 classes · contrast parcial](../../documentacio/04-casos-us/UC-088/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-088/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-088/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-088 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-088/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-088/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-088/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-088 activitats · contrast parcial](../../documentacio/04-casos-us/UC-088/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-088/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-088/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

El bridge compartit valida context congelat i delega settlement d'un rebut; el nucli rellegeix cobertura/fons i registra un CHARGE amb assignacions; N línies no acrediten executor de N factures noves multireceptor.

**Correspondència amb la fitxa:** `UC88-FLOW-001`, `UC88-COMP-001`, `UC88-FISC-001`, `UC88-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-088.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-088.** Un rebut compartit i N línies no acrediten emissió de N factures per receptors diferents. Les PR multireceptor i projector de documents són dependències obertes, amb política encara per integrar.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-088/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** una regla explícita decideix **factura amb diverses línies** o **factures separades**, no la quantitat de moviments de pagament. **Estat [DISSENY/PARCIAL].** El PHP pot persistir diverses línies i el builder de grup en construeix una per participant; no s'ha acreditat un classificador transversal que decideixi quan agrupar serveis amb receptors/emissors/règims diferents.

## Evidència del codi

`InvoicePayloadValidator::validate()` exigeix un array `lines` no buit i comprova `concept, quantity, unit_price, base, total` de cada línia, però **no determina si dos serveis són agrupables ni reconcilia tots els totals de línia amb els totals globals**. `InvoiceRepository::createInvoiceGraph()` desa totes les línies d'un mateix `UUID_FACTURA` i crea **un** registre `ALTA` amb numeració/cadena/cua per la factura. `LegacyGroupInvoicePayloadBuilder::build()` construeix una línia per participant i suma bases, descomptes i totals; el receptor és el responsable llegat i `visible_alumne=0`. Això és **un exemple de composició**, no una regla universal per venda mixta de curs, llibre, pack i altres productes.

`fact_rels` pot relacionar diversos orígens amb una factura, però `InvoiceRepository::insertRelations()` no omple `ID_FACTURA_LINIA` ni import per inscrit. Un únic `payment_transaction` amb diverses `payment_allocation` pot assignar cobrament a factures distintes; **la quantitat de `DS_ORDER` o d'ingressos no fixa per si sola el nombre de factures**.

## Decisió per línia i receptor

| Escenari | Decisió pendent / invariant |
| --- | --- |
| Grup amb receptor únic i cursos per participant | El builder actual pot emetre **una factura amb una línia per alumne**, identificada amb `source_type=INSCRIPCIO` i `source_id`. Receptor del grup i autorització de consulta s'han de confirmar. |
| Curs i llibre en una compra | Identificar emissor real, receptor, classe de prestació, règim i base/impost de **cada línia** abans de decidir la unitat fiscal. No aplicar el `iva_regim=EXEMPT` del builder de curs a un altre producte per defecte; UC-98 classifica la botiga/SL. |
| Dues entitats emissores | No construir una factura única amb emissor ambigu. Separar per emissor i conciliar una eventual entrada externa conjunta sense fabricar dos `CHARGE`. |
| Una factura amb ingressos fraccionats | Mantenir el mateix `UUID_FACTURA`, registrar cada ingrés **real** i assignar-lo a la factura existent; no crear una factura nova per cada fracció si el fet fiscal no ho requereix. |
| Línies i imports | Fer quadre de cèntims per línia i règim, descomptes i totals del document; validació aritmètica/transversal **pendent**, perquè `InvoicePayloadValidator` actual comprova sobretot presència i tipus numèric. |

### Flux objectiu

1. Reunir oferta acceptada, serveis, emissor/receptor verificats, `ID_INSC` i imports/tributació per línia. Assignar un identificador d'operació/servei a cada concepte, també quan un únic pagador compra per tercers.
2. Aplicar classificador **pendent** per emissor, receptor, servei i règim. Si el resultat són diverses factures, preparar snapshots i claus fiscals independents sense confondre'ls amb els moviments del TPV.
3. Validar aritmètica de línies i totals amb cèntims i regla de descompte per concepte; congelar versió abans de TPV/emissió, no reconstruir línies des del catàleg actual després del cobrament.
4. `InvoiceService` emet cada factura real una vegada. Si existeix un únic `CHARGE` bancari per compra amb N factures, `payment_allocation` ha de quadrar amb els imports atribuïts **sense duplicar ingrés extern**. La traça quantitativa per inscrit encara és proposta.
5. Mostrar al comprador les factures/resultats per emissor i a cada participant només allò que pot consultar, sense enviar automàticament la factura del responsable de grup.

**Proves:** dos cursos d'un mateix grup; curs + llibre i dos emissors; dues factures amb una transferència; fraccions d'una factura; import total no igual a suma de línies; dos articles amb règim diferent; `fact_rels.ID_FACTURA_LINIA=NULL`.

### Composicions reals de PrisMa que el nombre d'`IDPAG` no resol

**Tres composicions diferents.** El flux comercial de PrisMa descriu: (1) **pack** habitual de dos cursos i dues inscripcions amb `IDPAG` comú, descompte del segon curs i un sol pagament/una factura amb dues línies; (2) **grup** amb una línia per participant i un receptor que pot ser empresa o responsable particular; (3) **descompte d'amics**, on `DescompteAmic.php` crea dues inscripcions que **poden ser de cursos diferents**, un pagador a `respGrups` i `IDPAG` comú. Els constructors fiscals de pack i grup **no demostren** que aquests tres supòsits comparteixin els mateixos criteris de receptor, tram o percentatge. Identificar `UUID_OPERATION`, participants, servei/línia, pagador i receptor legítim **abans** de decidir factures i claus idempotents.

**Els builders no són una decisió d'agrupació.** `LegacyPackInvoicePayloadBuilder` factura amb les inscripcions del pack i pren el receptor de la **primera fila retornada**; aquesta es consulta amb `ORDER BY A_PAGAR DESC, ID`, no amb l'ordinal comercial acceptat. `LegacyGroupInvoicePayloadBuilder` usa `respGrups` com a `billing`, però en un grup d'escola el gestor acadèmic pot no ser l'entitat receptora. `LegacyGiftInvoicePayloadBuilder` factura la **compra del dret** al comprador, mentre que la inscripció posterior del destinatari **no és una segona venda** pel mateix valor. No seleccionar un builder perquè només coincideixi `IDPAG` o perquè hi hagi diverses línies; comprovar la naturalesa del fet facturable i la identitat fiscal real.

**Un únic ingrés i N documents quan s'hagin classificat.** Una transferència d'empresa que cobreixi diverses factures o un cobrament conjunt d'amics amb receptors diferenciats pot necessitar **un `UUID_PAYMENT` extern i N `payment_allocation`** segons la classificació fiscal aprovada. `PaymentService::registerPayment()` crea un `CHARGE` nou amb les assignacions que rep, però el writer per repartir un pagament **ja existent** és una capacitat pendent d'UC-56/105. No emetre N factures només per simplificar la distribució ni crear N ingressos bancaris per fer quadrar N línies. En pack amb factura prèvia real i cobrament posterior, l'operació econòmica s'ha d'atribuir a la factura existent, no generar una factura per línia.

**Control final per línia.** Per cada resultat de la classificació, fixar l'emissor acreditat, receptor, `ID_INSC`/origen, servei real, base/descompte/net i règim justificat; comprovar el total del document i la suma de trams externs amb precisió de cèntims. `fact_rels.ID_FACTURA_LINIA` pot quedar `NULL` al writer actual: exigir un vincle quantitatiu futur per demostrar quina part correspon a cada component/persona sense inventar-lo en la vista d'auditoria. La venda de llibres/SL resta a UC-98 fins que l'emissor i la fiscalitat del servei estiguin classificats: no copiar `iva_regim=EXEMPT` d'un curs a un producte diferent.

### Proves de classificació comercial abans d'emetre (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| MC-88-01 | Pack de dos cursos amb mateix `IDPAG` i una sola compra | Ordinals, imports i receptor confirmats; factura de pack amb dues línies si la classificació comercial/fiscal ho avala. |
| MC-88-02 | Amics amb cursos i receptors fiscals diferents | Decisió de documents per receptors; un `IDPAG` compartit no força una factura de grup. |
| MC-88-03 | Empresa paga grup, `respGrups` apunta a la persona de contacte | Receptor fiscal de l'entitat acreditat; no assumir que el contacte és el comprador fiscal. |
| MC-88-04 | Factura de regal ja emesa i destinatari el bescanvia | Vincle a la inscripció sense nova factura per valor prèviament facturat. |
| MC-88-05 | Un `CHARGE` cobreix dues factures legítimes | Suma de trams igual a import extern; cap segona entrada bancària inventada. |
| MC-88-06 | Compra de curs i producte de botiga sense emissor/classificació confirmats | Aturar agrupació automàtica, resoldre UC-98 abans d'emetre. |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió de vendes/facturació" as G
rectangle "SIF · compra multiconcepte" {
 usecase "UC-88\nDecidir agrupació i línies" as Main
 usecase "Comprovar emissor/receptor de cada servei" as Parties
 usecase "Classificar règims i agrupació" as Classify
 usecase "Validar imports i snapshots per línia" as Amounts
 usecase "Emetre factures i assignar ingrés real" as Issue
}
G --> Main
Main ..> Parties : <<include>>
Main ..> Classify : <<include>>
Main ..> Amounts : <<include>>
Main ..> Issue : <<include>> (decisió aprovada)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Gestió de vendes/facturació"]
  subgraph SIF_BOX["SIF · compra multiconcepte"]
    uc_0(["UC-88<br/>Decidir agrupació i línies"])
    uc_1(["Comprovar emissor/receptor de cada servei"])
    uc_2(["Classificar règims i agrupació"])
    uc_3(["Validar imports i snapshots per línia"])
    uc_4(["Emetre factures i assignar ingrés real"])
  end
  actor_0 --> uc_0
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_0 -.->|include| uc_4
```

## UML de classes

```mermaid
classDiagram
class MultiConceptInvoiceDecisionService {
 <<DISSENY: classificador no acreditat>>
 +group(offer,parties,taxRules) decision
 +validateLineTotals(snapshot) result
}
class InvoicePayloadValidator {
 <<PHP existent: camps/numericitat>>
 +validate(payload) array
}
class LegacyGroupInvoicePayloadBuilder {
 <<PHP existent: una línia per participant>>
 +build(snapshot) array
}
class InvoiceRepository {
 <<PHP existent: graf de factura/linies>>
 +createInvoiceGraph(db,payload,seq,chainState) array
}
class MultiInvoicePaymentAllocationService {
 <<DISSENY: atribuir un CHARGE real entre factures>>
 +allocateExistingPayment(uuidPayment,invoiceAmounts) result
}
MultiConceptInvoiceDecisionService ..> LegacyGroupInvoicePayloadBuilder : cas de grup existent
MultiConceptInvoiceDecisionService --> InvoicePayloadValidator : validació mínima, no política
InvoicePayloadValidator --> InvoiceRepository : factura aprovada
MultiConceptInvoiceDecisionService ..> MultiInvoicePaymentAllocationService : repartir un sol ingrés acreditat
```

## UML de seqüència — compra de serveis amb emissor diferent (DISSENY)

```mermaid
sequenceDiagram
actor G as Gestió
participant C as MultiConceptInvoiceDecisionService [DISSENY]
participant O as Oferta congelada curs + llibre
participant S as InvoiceService [PHP]
participant P as MultiInvoicePaymentAllocationService [DISSENY]
G->>C: Preparar una compra amb curs i llibre
C->>O: Llegir emissor, receptor i règim per servei
alt Emissors diferents o agrupació no aprovada
 C-->>G: Dos documents amb línies/identitats separades
 G->>S: issueInvoice(payload curs aprovat)
 S-->>G: UUID_FACTURA curs
 G->>S: issueInvoice(payload llibre aprovat)
 S-->>G: UUID_FACTURA llibre
 opt Ingrés bancari conjunt únic acreditat
  G->>P: allocateExistingPayment(UUID_PAYMENT,imports per factura) [pendent]
 end
else Un sol emissor/receptor i agrupació aprovada
 C-->>G: Una factura amb línies congelades i totals quadrats
 G->>S: issueInvoice(payload multiconcepte)
 S-->>G: Un UUID_FACTURA i un registre ALTA
end
Note over C,P: Les regles d'agrupació i l'orquestració de cobrament conjunt no estan acreditades.
```

## Traçabilitat

[UC-88 original](../06-fitxes-funcionals/uc-088.md) · [UC-91 trams original](../06-fitxes-funcionals/uc-091.md) · [UC-98 botiga original](../06-fitxes-funcionals/uc-098.md) · [UC-44 relacions](uc-044-consultar-mantenir-fact-rels-origen-legacy.md) · [InvoicePayloadValidator](../../sif/src/Service/InvoicePayloadValidator.php) · [InvoiceRepository](../../sif/src/Repository/InvoiceRepository.php) · [LegacyGroupInvoicePayloadBuilder](../../sif/src/Service/LegacyGroupInvoicePayloadBuilder.php) · [PaymentRepository · situació actual](../../sif/src/Repository/PaymentRepository.php) · [Moviments per inscripció](00-revisio-moviments-inscripcions.md).


</details>
