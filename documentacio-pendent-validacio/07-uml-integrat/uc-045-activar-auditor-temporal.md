# UC-45 · Activar un auditor temporal amb accés de només lectura

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-045.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-045/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-045/README.md).

Concedir accés amb abast i venciment, comprovar dret a cada petició i registrar consulta/denegació són requisits; el repositori de logs no acredita emissió o revocació del dret temporal.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-045 classes · contrast parcial](../../documentacio/04-casos-us/UC-045/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-045/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-045/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-045 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-045/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-045/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-045/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-045 activitats · contrast parcial](../../documentacio/04-casos-us/UC-045/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-045/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-045/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Concedir accés amb abast i venciment, comprovar dret a cada petició i registrar consulta/denegació són requisits; el repositori de logs no acredita emissió o revocació del dret temporal.

**Correspondència amb la fitxa:** `UC45-FLOW-001`, `UC45-COMP-001`, `UC45-FISC-001`, `UC45-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-045.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-045.** L'accés auditor temporal exigeix concessió, abast i venciment. Un rol de lectura o un log documental no constitueix tot el lifecycle d'una concessió temporal.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-045/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** consulta restringida en temps i abast, sense permisos de modificació. **Estat [DISSENY].** L'esquema conté `sif_audit_event`, `fiscal_export_access` i `fiscal_document_access` per deixar traça d'activitats, però **no s'ha identificat una taula d'atorgament temporal d'accés auditor ni un controlador PHP d'alta/caducitat/revocació d'aquest rol**. Una columna `ACTOR_ROLE` en un event no és un sistema d'autorització.

## 1. Fitxa específica

| Unitat | Contracte |
| --- | --- |
| Actors | Responsable de seguretat/fiscal que concedeix l'accés, auditor identificat i administrador que el revoca. L'auditor **no** pot autoritzar-se a si mateix. |
| Sol·licitud | Identitat verificada, finalitat, causa i expedient, emissor, període, tipus de documents/registre, durada, canals i `REQUEST_ID/CORRELATION_ID`. Concedir un període no autoritza accés a qualsevol curs, persona o dades bancàries alienes a l'abast. |
| Permisos | Només lectura sobre recursos seleccionats: documents existents, registre/historial fiscal i exportacions autoritzades. Prohibir `INSERT/UPDATE/DELETE`, reenvio AEAT, descàrrega massiva no concedida, canvi de dades, devolucions i operacions TPV. La restricció s'ha d'aplicar al **servidor i a la BD**, no només amagant botons. |
| Caducitat/revocació | Versió de concessió, `VALID_FROM/VALID_UNTIL` i estat efectiu, revocació anticipada amb actor/motiu. **Aquests camps són proposta del model d'accés**, no camps d'una taula identificada al SQL revisat. Sessió/token existent ha de deixar de ser útil després del venciment/revocació. |
| Auditoria real i pendent | `sif_audit_event` defineix actor/rol, recurs, acció, resultat, hashes i correlació; `fiscal_document_access` i `fiscal_export_access` tenen traça per accés/denegació. El **writer de concessió i enforcement no està acreditat**. |
| Confidencialitat | Consulta de dades personals fiscalment necessàries segons abast i custòdia/retenció aprovades; un auditor no obté documents de salut, evidències de descompte sensibles ni secrets de pagament per tenir accés fiscal. |
| Efecte fiscal/econòmic | Concedir, consultar o revocar accés **no modifica factures/registres, no crea `CHARGE/REFUND` ni envia res a l'AEAT**. |

### Flux objectiu

1. Rebre sol·licitud i validar identitat, rol de l'aprovador, motiu, dates i permisos mínims. Rebutjar abast ambigu com «tot el SIF» si no està justificat.
2. Registrar concessió versionada i **secret d'accés independent** del `payment_link` o del token d'alumne. No reutilitzar credencials compartides d'administració, ni guardar token en clar a `sif_audit_event`.
3. En cada petició de consulta UC-80/37/84, comprovar identitat, abast, venciment i revocació **abans** de consultar dades; registrar també denegacions amb actor/canal/motiu sense filtrar identificadors de tercers.
4. Revocar accés o deixar-lo caducar automàticament i invalidar sessions/descàrregues futures; conservar auditoria dels accessos anteriors. Una exportació **ja descarregada** no es pot recuperar retroactivament: política de custòdia externa pendent.
5. Provar: URL compartida, token caducat, rol amb abast només una factura, descàrrega exportació d'un altre emissor, API d'edició cridada directament, revocació durant sessió, dades sensibles en logs i accés d'auditor a secrets.

**Pendents:** font de la identitat/rol, model SQL de grants, política d'abast i retenció, endpoint d'activació/revocació, enforcement en totes les APIs, controls de BD i proves d'autorització end-to-end.

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Responsable autoritzat" as R
actor "Auditor temporal" as A
rectangle "SIF · accés auditor" {
 usecase "UC-45\nActivar auditor temporal" as Main
 usecase "Validar identitat, abast i durada" as Validate
 usecase "Concedir accés de només lectura" as Grant
 usecase "UC-80/37\nConsultar document/exportació" as Read
 usecase "Revocar/caducar i auditar" as Revoke
}
R --> Main
A --> Read
Main ..> Validate : <<include>>
Main ..> Grant : <<include>>
R --> Revoke
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Responsable autoritzat"]
  actor_1["Auditor temporal"]
  subgraph SIF_BOX["SIF · accés auditor"]
    uc_0(["UC-45<br/>Activar auditor temporal"])
    uc_1(["Validar identitat, abast i durada"])
    uc_2(["Concedir accés de només lectura"])
    uc_3(["UC-80/37<br/>Consultar document/exportació"])
    uc_4(["Revocar/caducar i auditar"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  actor_0 --> uc_4
```

## 3. UML de classes — grant no implementat i traça SQL

```mermaid
classDiagram
class TemporaryAuditorAccessService {
 <<DISSENY: no acreditat>>
 +grant(actor,auditor,scope,until) grant
 +revoke(grantId,reason) result
 +authorize(grantId,action,resource) decision
}
class AuditorAccessGrantRepository {
 <<DISSENY: taula de grants no identificada>>
 +appendGrant(db,grant) result
 +markRevoked(db,grantId) result
}
class FiscalDocumentAccessRepository {
 <<DISSENY: fiscal_document_access SQL>>
 +append(db,event) result
}
class FiscalExportAccessRepository {
 <<DISSENY: fiscal_export_access SQL>>
 +append(db,event) result
}
TemporaryAuditorAccessService --> AuditorAccessGrantRepository : vigència i revocació
TemporaryAuditorAccessService --> FiscalDocumentAccessRepository : lectura/denegació
TemporaryAuditorAccessService --> FiscalExportAccessRepository : exportacions
```

## 4. UML de seqüència — accés restringit i revocació (DISSENY)

```mermaid
sequenceDiagram
actor R as Responsable
actor A as Auditor
participant S as TemporaryAuditorAccessService [DISSENY]
participant G as AuditorAccessGrantRepository [DISSENY]
participant D as FiscalDocumentAccessRepository [SQL definit]
R->>S: Concedir només lectura a factura F fins a data T
S->>G: Guardar grant de F, actor i vigència
G-->>S: grantId/token d'abast limitat
A->>S: Consultar F
S->>G: Verificar identitat, vigència, permís i revocació
alt Fora d'abast o revocat
 G-->>S: DENIED
 S->>D: Registrar intent denegat
 S-->>A: Sense accés a dades alienes
else Autoritzat
 G-->>S: ALLOWED
 S->>D: Registrar lectura de F
 S-->>A: Només document permès
end
R->>S: Revocar grantId
S->>G: Registrar revocació i invalidar accessos futurs
Note over S,G: La traça SQL no implementa, per si sola, l'enforcement del grant.
```

## 5. Traçabilitat

[UC-45 original](../06-fitxes-funcionals/uc-045.md) · [UC-59 accés auditor original](../06-fitxes-funcionals/uc-059.md) · [UC-37 exportació](uc-037-exportar-periode-fiscal.md) · [UC-80 lectura fiscal](uc-080-servir-registrar-acces-document-fiscal.md) · [UC-84 paquet auditor original](../06-fitxes-funcionals/uc-084.md) · [Migració de registres d'accés](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).


</details>
