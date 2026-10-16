# UC-66 · Consultar i gestionar cobraments d'un col·laborador

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-066.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-066/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-066/README.md).

Consultar liquidació, bestreta i pagament efectiu del col·laborador requereix les fonts del circuit adjacent; no usar CHARGE d'alumnat com a substitut de cobrament del proveïdor.

**Frontera funcional:** Hi ha 6 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-066 classes · contrast parcial](../../documentacio/04-casos-us/UC-066/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-066/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-066/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-066 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-066/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-066/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-066/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-066 activitats · contrast parcial](../../documentacio/04-casos-us/UC-066/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-066/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-066/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Consultar liquidació, bestreta i pagament efectiu del col·laborador requereix les fonts del circuit adjacent; no usar CHARGE d'alumnat com a substitut de cobrament del proveïdor.

**Correspondència amb la fitxa:** `UC66-FLOW-001`, `UC66-COMP-001`, `UC66-FISC-001`, `UC66-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-066.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-066.** Els cobraments del col·laborador són imports que rep el proveïdor; no es poden assimilar a CHARGE de venda ni inferir del ledger de l'alumnat.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-066/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu del catàleg:** consultar els imports d'honoraris, `cobraments`, `dates_cobraments`, `bestretes` i l'estat gestionat del col·laborador. **Estat [LEGACY/ADJACENT].** En aquest cas «cobrament del col·laborador» és **diners que rep el proveïdor**, no un cobrament de venda de cursos per TPV; no s'ha acreditat un mòdul PHP SIF que llegeixi i gestioni aquestes estructures de l'intranet llegada.

## 1. Evidències i distinció de moviments

La [fitxa original](../06-fitxes-funcionals/uc-066.md) anomena literalment `cobraments`, `dates_cobraments` i `bestretes` com a dades del circuit adjacent. La seva estructura SQL, les claus i el tractament actual dels pagaments **no s'han verificat** en les migracions SIF; no es poden donar per implementades al nou sistema. `PaymentService::registerPayment()` i `PaymentRepository::createPayment()` registren `payment_transaction` i assignacions a **factures de venda**, no transferències d'honoraris a tutors. `OperationalEventRepository::append()` pot conservar un event genèric amb imports/snapshots/actor/causa, però no s'ha acreditat que la intranet de col·laboradors l'utilitzi.

| Fet del col·laborador | Regla per executar-lo |
| --- | --- |
| Consulta d'honoraris | Identificar tutor/proveïdor autenticat, servei/edició, quantitat acordada, documents UC-65 i import pendent desglossat, sense exposar informació de factures de venda d'alumnes. |
| Bestreta concedida | Registrar data, import **realment transferit** quan hi hagi prova, destinatari i encàrrec al qual s'imputa; una bestreta promesa no és una sortida bancària. **No** crear `payment_transaction.CHARGE` ni `payment_allocation` de factura de venda. |
| Pagament final | Calcular honoraris acordats menys bestretes realment aplicades i pagaments prèviament acreditats amb cèntims; verificar la transferència al titular legítim. Un rebut presentat no prova el pagament. |
| Diferència i disputa | Si document i quantia acordada discrepen, retenir l'estat «pendent de revisió» i registrar motiu/abans-després; no editar silenciosament import pagat ni duplicar una transferència al reintentar. |
| Accés i privacitat | Tutor veu únicament els **seus** conceptes i dates autoritzades; gestió verifica rol i accés per proveïdor/encàrrec, no només un filtre al navegador. |
| Auditoria | Enllaçar comprovants de transferència en custòdia privada, `REQUEST_ID`, actor, font, identificador de bestreta/pagament, hash de document i resultat de conciliació; la integració amb `operational_event` és **pendent**. |

### Flux funcional individual

1. L'usuari autenticat selecciona un encàrrec o període. El controlador **pendent** aplica la relació real amb el proveïdor i llegeix les dades llegades `cobraments/dates_cobraments/bestretes` amb identificadors reals, no per coincidència de nom o email.
2. Mostra imports acordats, bestretes, transferències confirmades i pendent calculat **separats**; si falta data/evidència bancària, no etiquetar com a cobrat.
3. Gestió valida una bestreta o pagament nou amb transferència externa, registra referència única i correlació; davant reintent del mateix banc, mostrar l'operació anterior sense una segona sortida.
4. El canvi no emet `factura` SIF, no incorpora `factura_registres` i no altera `fiscal_chain_state`. Si el mateix tutor també està matriculat com a alumne, els recursos i les operacions **no es fusionen**.
5. En desacord, deixar incidència pendent de conciliació del circuit de proveïdor; UC-82 resol únicament les divergències SIF/llegat que realment l'afectin i no converteix honoraris en `CHARGE` de cursos.

**Proves:** dues bestretes i una liquidació, bestreta concedida però no transferida, referència bancària repetida, tutor que intenta veure un altre proveïdor, duplicat per retry del formulari, rebut UC-65 rebutjat després de bestreta i mateixa persona amb rol d'alumne.

**Pendents:** esquema real de les taules llegades, el càlcul vigent de saldos, fonts bancàries, rols, endpoint de consulta/escriptura, política de bestretes, conciliació i proves. Aquesta fitxa no afirma que s'hagin executat transferències.

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Tutor/col·laborador" as T
actor "Gestió d'honoraris" as G
rectangle "Circuit de cobraments de proveïdor" {
 usecase "UC-66\nConsultar i gestionar honoraris" as Main
 usecase "Consultar cobraments/dates/bestretes propis" as Query
 usecase "Verificar pagament extern i imputació" as Proof
 usecase "Liquidar sense duplicar transferència" as Settle
 usecase "Conciliar disputa del proveïdor" as Dispute
}
T --> Main
G --> Main
Main ..> Query : <<include>>
Proof ..> Main : <<extend>> (nou pagament)
Settle ..> Proof : <<include>>
Dispute ..> Main : <<extend>> (diferència)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Tutor/col·laborador"]
  actor_1["Gestió d'honoraris"]
  subgraph SIF_BOX["Circuit de cobraments de proveïdor"]
    uc_0(["UC-66<br/>Consultar i gestionar honoraris"])
    uc_1(["Consultar cobraments/dates/bestretes propis"])
    uc_2(["Verificar pagament extern i imputació"])
    uc_3(["Liquidar sense duplicar transferència"])
    uc_4(["Conciliar disputa del proveïdor"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_0
  uc_0 -.->|include| uc_1
  uc_2 -.->|extend| uc_0
  uc_3 -.->|include| uc_2
  uc_4 -.->|extend| uc_0
```

## UML de classes — circuit adjacent, no PaymentService de venda

```mermaid
classDiagram
class CollaboratorSettlementService {
 <<DISSENY: no acreditat al PHP SIF>>
 +balance(collaboratorId,period) money
 +registerVerifiedTransfer(proof,assignment) result
}
class LegacyCollaboratorHonorariaGateway {
 <<DISSENY: esquema/contracte llegat per verificar>>
 +loadCobraments(collaboratorId) rows
 +loadBestretes(collaboratorId) rows
}
class CollaboratorTransferEvidenceRepository {
 <<DISSENY: prova bancària i custòdia>>
 +findByExternalReference(reference) transfer
 +appendVerified(proof,amount) transfer
}
class OperationalEventRepository {
 <<PHP existent: writer genèric, sense integració tutor>>
 +append(db,event) string
}
CollaboratorSettlementService --> LegacyCollaboratorHonorariaGateway : imports llegats
CollaboratorSettlementService --> CollaboratorTransferEvidenceRepository : diners realment transferits
CollaboratorSettlementService ..> OperationalEventRepository : traça pendent
```

## UML de seqüència — bestreta i liquidació posterior

```mermaid
sequenceDiagram
actor G as Gestió
participant S as CollaboratorSettlementService [DISSENY]
participant L as LegacyCollaboratorHonorariaGateway [DISSENY]
participant B as CollaboratorTransferEvidenceRepository [DISSENY]
participant E as OperationalEventRepository [PHP genèric]
G->>S: Consultar honoraris tutor T d'edició E
S->>L: Llegir cobraments, dates_cobraments i bestretes
S->>B: Contrastar transferències reals i referències
S-->>G: Acordat, bestretes verificades, pagat i pendent
G->>S: Registrar liquidació amb comprovant bancari
S->>B: Cercar mateixa referència externa
alt Transferència ja registrada
 B-->>S: Operació existent
 S-->>G: Reutilitzar resultat, no transferir de nou
else Transferència nova acreditada
 S->>B: Registrar prova i imputació a encàrrec
 S->>E: Event d'honoraris amb actor/motiu [integració pendent]
 S-->>G: Estat de proveïdor actualitzat, sense CHARGE TPV
end
Note over S,E: Ni BD de col·laboradors ni transferència bancària s'han executat en aquesta revisió.
```

## Traçabilitat

[UC-66 original](../06-fitxes-funcionals/uc-066.md) · [UC-65 document del tutor](uc-065-presentar-factura-rebut-collaborador.md) · [UC-99 intranet tutors original](../06-fitxes-funcionals/uc-099.md) · [PaymentService · circuit diferent](../../sif/src/Service/PaymentService.php) · [OperationalEventRepository](../../sif/src/Repository/OperationalEventRepository.php) · [Migració de traça general](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).


</details>
