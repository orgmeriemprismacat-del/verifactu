# UC-65 · Presentar una factura o rebut de col·laborador

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-065.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-065/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-065/README.md).

Rebre document d'honoraris, custodiar bytes/hash, verificar titular i decidir acceptació són requisits del circuit proveïdor; OperationalEventRepository només és peça genèrica i no acredita aquest workflow.

**Frontera funcional:** Hi ha 6 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-065 classes · contrast parcial](../../documentacio/04-casos-us/UC-065/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-065/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-065/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-065 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-065/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-065/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-065/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-065 activitats · contrast parcial](../../documentacio/04-casos-us/UC-065/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-065/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-065/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Rebre document d'honoraris, custodiar bytes/hash, verificar titular i decidir acceptació són requisits del circuit proveïdor; OperationalEventRepository només és peça genèrica i no acredita aquest workflow.

**Correspondència amb la fitxa:** `UC65-FLOW-001`, `UC65-COMP-001`, `UC65-FISC-001`, `UC65-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-065.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-065.** El document d'honoraris del col·laborador pertany al circuit de proveïdors. Un writer genèric d'events no acredita custòdia, permisos ni acceptació comptable d'aquest document.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-065/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Finalitat del catàleg:** permetre a un tutor/col·laborador presentar un document propi d'honoraris en el **circuit adjacent de proveïdors**, separat de la facturació de vendes del SIF. **Estat [LEGACY/ADJACENT]:** les pantalles i els camps productius reals d'honoraris no s'han inventariat íntegrament; cap repositori PHP específic de recepció documental de col·laboradors s'ha acreditat en la revisió de `sif/src`.

## Evidència, abast i separacions

La fitxa original classifica expressament UC-65 com a **no generador de registre fiscal de venda**. `OperationalEventRepository::append()` existeix com a writer **genèric** d'`operational_event` amb actor, motiu, `FISCAL_IMPACT/ECONOMIC_IMPACT`, snapshots i hashes; la taula `sif_audit_event` és SQL definit. **No s'ha acreditat una crida efectiva d'aquest writer des de la intranet de col·laboradors**, ni un servei de custòdia/revisió del document aportat. El fet que un tutor emeti una factura com a proveïdor **no significa** que PrisMa hagi fet una venda ni que hagi rebut un `CHARGE` bancari.

| Fase | Contracte propi del cas |
| --- | --- |
| Presentació | Identificar col·laborador autenticat, activitat/edició o servei prestat, emissor del document de proveïdor, receptor de la prestació, número/data/import i referència d'origen. No inferir la identitat fiscal del document només de l'usuari de Moodle. |
| Validació documental | Evitar fitxer buit o repetit, conservar bytes en storage privat, hash, tipus, estat i permisos, i separar `PRESENTAT/PENDENT_REVISIO/VALIDAT/REBUTJAT` com a **estats de disseny**, no enums SQL acreditats. |
| Revisió | Gestió comprova que el document correspon al servei i període del col·laborador i que no està ja registrat. Una factura de proveïdor **no es reemet** com a factura de venda de la sèrie A/R de PrisMa. |
| Consulta i notificació | El col·laborador pot veure el **seu** document i la decisió autoritzada, però no factures de cursos d'alumnes, dades de tercers ni l'arxiu fiscal complet. |
| Pagament posterior | UC-66 segueix honors/bestretes/estat separats. Presentar un document no acredita que s'hagi fet una transferència al col·laborador, i **no** registra `payment_transaction.CHARGE` del TPV de venda. |
| Auditoria | Registrar recepció/decisió amb `SOURCE_TYPE=COLLABORATOR_DOCUMENT` **proposat**, hash/actor/motiu i correlació; no donar per existent un worker ni una integració a `operational_event` sense provar-ne la crida. |

### Flux i alternatives

1. Tutor autenticat carrega el document per servei real; el servidor compara identitat, activitat i títol de consulta/actualització.
2. El servei **pendent** valida tipus/bytes, referència de proveïdor i eventual duplicitat, conserva fitxer en repositori privat i crea una petició per revisió amb `UUID_REQUEST` **proposat**.
3. Gestió examina document i relació amb encàrrec/honoraris; rebutja amb motiu o valida **només la recepció/document**. L'event d'auditoria pot reutilitzar `OperationalEventRepository` si s'integra al canal.
4. El tutor rep estat real de revisió. El pagament dels honoraris es gestiona posteriorment segons UC-66, sense invocar `InvoiceService::issueInvoice()`, `fiscal_queue` ni `RedsysCallbackWorker`.
5. Provar fitxer duplicat amb nom canviat, un col·laborador accedint al document d'un altre, rebut sense referència de prestació, validació dues vegades, pagament registrat sense document, i document pendent mentre una factura de venda d'alumne existeix pel mateix curs.

**Pendents:** inventariar el formulari i repositori llegats, contracte documental, control de dades personals, rols reals del tutor/gestió, storage i política de retenció, integració d'auditoria i proves en un entorn segregat.

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Tutor/col·laborador" as T
actor "Gestió d'honoraris" as G
rectangle "Circuit de documents de proveïdor (fora d'emissió SIF)" {
 usecase "UC-65\nPresentar factura o rebut propi" as Main
 usecase "Verificar identitat i servei prestat" as Check
 usecase "Custodiar document original i hash" as Store
 usecase "Revisar/acceptar o rebutjar recepció" as Review
 usecase "Consultar estat propi" as View
}
T --> Main
T --> View
G --> Review
Main ..> Check : <<include>>
Main ..> Store : <<include>>
Review ..> Main : <<extend>> (document rebut)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Tutor/col·laborador"]
  actor_1["Gestió d'honoraris"]
  subgraph SIF_BOX["Circuit de documents de proveïdor (fora d'emissió SIF)"]
    uc_0(["UC-65<br/>Presentar factura o rebut propi"])
    uc_1(["Verificar identitat i servei prestat"])
    uc_2(["Custodiar document original i hash"])
    uc_3(["Revisar/acceptar o rebutjar recepció"])
    uc_4(["Consultar estat propi"])
  end
  actor_0 --> uc_0
  actor_0 --> uc_4
  actor_1 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_3 -.->|extend| uc_0
```

## UML de classes — servei de proveïdors pendent vs auditories genèriques

```mermaid
classDiagram
class CollaboratorDocumentSubmissionService {
 <<DISSENY: no acreditat al PHP SIF>>
 +submit(actor,serviceRef,document) receipt
 +review(requestId,decision) result
}
class CollaboratorDocumentRepository {
 <<DISSENY: inventari llegat pendent>>
 +storePrivate(document,hash) key
 +findByOwnerAndReference(owner,reference) document
}
class CollaboratorPermissionPolicy {
 <<DISSENY: backend de tutor pendent>>
 +authorize(actor,document,action) decision
}
class OperationalEventRepository {
 <<PHP existent: només event genèric>>
 +append(db,event) string
}
CollaboratorDocumentSubmissionService --> CollaboratorPermissionPolicy : autoritzar cada operació
CollaboratorDocumentSubmissionService --> CollaboratorDocumentRepository : bytes i estat
CollaboratorDocumentSubmissionService ..> OperationalEventRepository : integració pendent
```

## UML de seqüència — recepció no equival a pagament

```mermaid
sequenceDiagram
actor T as Tutor
actor G as Gestió
participant S as CollaboratorDocumentSubmissionService [DISSENY]
participant A as CollaboratorPermissionPolicy [DISSENY]
participant D as CollaboratorDocumentRepository [DISSENY]
participant E as OperationalEventRepository [PHP genèric]
T->>S: Presentar rebut per servei/edició
S->>A: Validar identitat i servei corresponent
alt Identitat o document no vàlids
 A-->>S: Denegació
 S-->>T: Petició rebutjada sense accés aliè
else Autoritzat
 S->>D: Custodiar bytes/hash i evitar duplicat lògic
 D-->>S: Referència privada i estat pendent
 G->>S: Revisar contingut/servei, aprovar o rebutjar
 S->>E: Registrar decisió amb motiu [integració pendent]
 S-->>T: Estat documental, no confirmació de pagament
end
Note over S,E: Sense emissió de factura de venda ni creació de CHARGE Redsys.
```

## Traçabilitat

[UC-65 original](../06-fitxes-funcionals/uc-065.md) · [UC-66 honoraris original](../06-fitxes-funcionals/uc-066.md) · [UC-99 tutors original](../06-fitxes-funcionals/uc-099.md) · [OperationalEventRepository](../../sif/src/Repository/OperationalEventRepository.php) · [Migració d'auditoria](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).


</details>
