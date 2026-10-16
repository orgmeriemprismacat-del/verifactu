# UC-46 · Activar versió i declaració responsable després del go/no-go

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

activate valida rol/actor i replay, construeix preflight, bloqueja estat global i candidata DRAFT, comprova ACTIVE coherent i rellegeix evidència; activa i afegeix journal/auditoria, sense fer desplegament.

**Correspondència amb la fitxa:** `UC46-FLOW-001`, `UC46-COMP-001`, `UC46-FISC-001`, `UC46-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-046.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Límit concret observat:** activate registra un runtime ja observat; no copia fitxers ni executa desplegament.

### Classes · fragment DESENVOLUPAT contrastat

![UC-046 Classes - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-046/uml/04-classes-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-046/uml/04-classes-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-046/uml/04-classes-desenvolupat-revisio-2026-10-16.mmd)

### Seqüència · fragment DESENVOLUPAT contrastat

![UC-046 Seqüència - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-046/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-046/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-046/uml/05-sequencia-desenvolupat-revisio-2026-10-16.mmd)

### Activitats · fragment DESENVOLUPAT contrastat

![UC-046 Activitats - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-046/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-046/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-046/uml/06-activitats-desenvolupat-revisio-2026-10-16.mmd)

**FINAL:** els requisits de canals, permisos i comportaments que no apareixen en aquest fragment continuen al disseny anterior, sense promocionar-los a implementats. Els diagrames anteriors s’obren com a antecedent, no com la seqüència DESENVOLUPAT d’aquest tall.

<!-- /detailed-flow-139 -->

<details>
<summary>Text i UML anteriors conservats · tall històric / requisits FINAL</summary>


<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-046.** El servei d'activació existeix amb preflight i comprovació d'evidències. Queda superada la negació general del servei; no acredita autorització de producció ni desplegament efectiu.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-046/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** proves, certificat i aprovació formal com a condicions de l'activació. **Estat [DISSENY].** `sif_version` i `sif_declaration` estan definides a SQL, però **no s'ha acreditat** un servei PHP que comprovi els gates, activi una única versió i publiqui la declaració associada. UC-83 descriu el registre versionat detallat; UC-46 és la **decisió d'activació operacional**.

## 1. Evidència i prerequisits

La migració d'auditoria defineix `sif_version.UUID_VERSION/VERSION_CODE/GIT_REVISION/ARTIFACT_HASH/CONFIG_HASH/DATABASE_VERSION/STATUS/ACTIVATED_AT` i `sif_declaration.UUID_DECLARATION/UUID_VERSION/DECLARATION_VERSION/DOCUMENT_HASH/STORAGE_KEY/APPROVED_BY/APPROVED_AT/STATUS`. La FK uneix declaració i versió. **La FK no comprova que la declaració sigui jurídicament suficient, que els bytes físics existeixin o que la versió activa coincideixi amb el codi servit a `pay.prisma.cat`.** Tampoc s'ha comprovat al DDL una restricció d'una sola fila `STATUS=ACTIVE` a tota `sif_version`; aquesta invariant exigeix servei/transacció i verificació del desplegament.

`go-no-go-preproduction.php` comprova l'entorn `test/preproduction` i dependències, no aprova producció. `ClientCertificate::inspect()` fa validacions locals del P12, no acredita representació o estat remot. `SoapTransport` revisat refusa endpoints diferents del de **preproducció**, de manera que el contracte de transport productiu és un bloquejant real abans de declarar activació per producció.

## 2. Fitxa funcional específica

| Element | Contracte |
| --- | --- |
| Actor | Responsable tècnica, aprovador fiscal/representant de l'empresa emissora i operador de desplegament autoritzat. Cap usuari genèric del panell pot autoaprovar la declaració. |
| Identitat de la candidata | `UUID_VERSION`, commit Git, hash d'artefacte, hash de configuració **sense secrets**, versió BD, entorn i data; manifest de components i estat del desplegament real. |
| Gate | Evidències de proves i preflights UC-39, certificat/representació UC-38, migracions, reconciliació, recuperació UC-40/85, control de permisos, cua AEAT i circuits de pagaments. Un `ok=true` de presència d'arxius no tanca les proves pendents. |
| Declaració | Document aprovat de la versió i abast **realment verificats**, hash de bytes, ubicació privada, versió, aprovador i instant. **No generar el document legal ni atribuir-li conformitat només perquè la taula permet un `STORAGE_KEY`.** |
| Activació | Control atòmic d'estat per evitar **dues versions marcades actives**, coordinació entre BD/configuració/codi servit i pla de reversió de desplegament. El SQL per si sol no prova aquest procés. |
| Continuïtat | Si una activació falla després de canviar un component, registrar resultat per component i revalidar factures/regs/cues/processos en vol; no fer un rollback de base de dades que perdi operacions reals posteriors. |
| Efecte fiscal i bancari | Canviar versió/declaració no crea ni edita factures, `CHARGE/REFUND`, registres AEAT ni assignacions per inscrit. Les cues pendents continuen referenciant el seu registre fiscal original. |

### Flux objectiu i proves

1. Crear una **candidata immutable** amb revision/hash/BD/config i aprovar abast d'entorn. No confondre branca Git o PR de documentació amb l'artefacte binari/codi desplegat.
2. Recollir gates UC-39 i resultats d'integració de l'entorn objectiu, inclosos transport/certificat, tests de pagament/fracció/grup, ledger individual pendent i restauració provada. Qualsevol bloquejant no resolt queda identificat com a `NO_GO` per aquell abast.
3. Preparar i custodiar declaració específica de la versió si el circuit legal i responsable autoritzat l'aproven; verificar hash real i permisos del document. L'existència de la fila SQL no prova que s'hagi signat ni revisat externament.
4. En una operació governada, assegurar exclusivitat de versió activa i activar artefacte/config/codi, migracions i workers coordinadament, **verificant el que realment serveix `pay.prisma.cat`**; el mètode concret de desplegament i locking està pendent.
5. Registrar resultat per destinació; en error parcial, mantenir incident i decidir reversió segura sense reexecutar factures o callbacks bancaris. Si la versió canvia després de signar la declaració, exigir nova correlació/hashes, no reciclar document antic de manera opaca.
6. Provar: dues activacions concurrents, declaració d'una altra revisió, hash d'artefacte no coincident, script go/no-go passa però transport productiu no admès, P12 caducat, migració parcial, worker antic i nou simultanis i rollback amb registres emesos durant el canvi.

**Pendents:** contracte formal de declaració/aprovació, responsable signant, exclusivitat transaccional de versió, evidència de codi desplegat, gate productiu i proves de fallada parcial. No s'han executat proves ni activat cap versió amb aquesta fitxa.

### 2.1. Acta d'activació que no confon la branca Git amb el servidor en servei

**Comanda productiva diferent del GO tècnic.** `go-no-go-preproduction.php` retorna `scope=technical_preflight_only` i `production_authorized=false` fins i tot si les comprovacions del seu array conclouen `go_no_go_decision=GO`. La decisió UC-46 ha d'utilitzar les evidències UC-39 de **l'entorn objectiu**, la identitat de la candidata UC-83, emissor/certificat UC-38 i un responsable autoritzat real; **no** transformar l'`ok` de la preproducció en un permís de publicació ni donar per signada la declaració perquè existeix la taula `sif_declaration`.

**Mínim que s'ha de contrastar per component.** Abans de confirmar l'operació, comparar `UUID_VERSION/GIT_REVISION/ARTIFACT_HASH/CONFIG_HASH/DATABASE_VERSION` amb el codi, migració i configuració **observats al runtime** de l'API HTTP, callback Redsys, worker bancari, worker fiscal i generador/servidor dels PDF. Si una sola part executa una candidata anterior, identificar estat de desplegament mixt i bloquejar l'afirmació d'activació homogènia. El repositori documenta `sif_version.STATUS` i una relació per FK amb `sif_declaration`, però **no acredita** ni activador PHP que publiqui codi ni exclusivitat global d'una versió `ACTIVE` només amb aquella FK.

**Comprovació de la declaració.** Relacionar versió i abast del document formal aprovat, destinatari/emissor, aprovador, instant, `STORAGE_KEY` privat i **hash calculat sobre els bytes físics**. Si s'ha emès un document amb un artefacte anterior, la seva sola existència no acredita la nova candidata. No publicar com a declaració responsable una plantilla emplenada automàticament ni un document sense aprovació de la persona autoritzada; el contingut i l'adequació formal corresponen al circuit d'aprovació **pendent de verificar**.

**Tall segur i efectes externs.** Durant l'activació poden existir `DS_ORDER` pendents, notificacions validades en cua, factures emeses abans de cobrar i jobs AEAT `PROCESSING`. Els components que es reiniciïn han de conservar ordre, payload, idempotència i resultats externs, no emetre una factura nova pel canvi de versió. Si el desplegament falla a mitja activació, registrar els processos encara antics, operacions reals posteriors al tall i incidències abans de reprendre/fer rollback amb UC-85; **no restaurar una BD antiga per revertir fets bancaris o fiscals ja ocorreguts**.

### 2.2. Proves de l'acta d'activació (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| AV-46-01 | Preproducció indica `GO`, però `production_authorized=false` | No activar producció basant-se en aquell resultat. |
| AV-46-02 | Versió SQL marcada ACTIVE i worker fiscal d'un altre commit | Desplegament mixt identificat; no certificar versió homogènia. |
| AV-46-03 | Declaració té hash a SQL però document físic absent | Evidència de declaració incompleta i activació no acreditada. |
| AV-46-04 | Dos operadors activen candidates diferents alhora | Contracte d'exclusivitat pendent exigible; cap dues versions ACTIVE acceptades. |
| AV-46-05 | Activació falla després d'un cobrament confirmat sota el codi nou | Reconciliar fons/UUIDs abans de rollback, sense segon CHARGE. |
| AV-46-06 | El Git de documentació canvia però el codi servit no | No afirmar un nou desplegament del SIF pel sol commit documental. |

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Responsable tècnica" as T
actor "Aprovador fiscal" as F
actor "Operador de desplegament" as O
rectangle "SIF · activació versionada" {
 usecase "UC-46\nActivar versió i declaració" as Main
 usecase "UC-39\nVerificar go/no-go per entorn" as Gate
 usecase "UC-38\nVerificar certificat i secrets" as Cert
 usecase "Custodiar declaració vinculada al hash" as Declare
 usecase "Publicar una versió i verificar runtime" as Deploy
}
T --> Main
F --> Declare
O --> Deploy
Main ..> Gate : <<include>>
Main ..> Cert : <<include>>
Main ..> Declare : <<include>>
Main ..> Deploy : <<include>> (aprovació formal)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Responsable tècnica"]
  actor_1["Aprovador fiscal"]
  actor_2["Operador de desplegament"]
  subgraph SIF_BOX["SIF · activació versionada"]
    uc_0(["UC-46<br/>Activar versió i declaració"])
    uc_1(["UC-39<br/>Verificar go/no-go per entorn"])
    uc_2(["UC-38<br/>Verificar certificat i secrets"])
    uc_3(["Custodiar declaració vinculada al hash"])
    uc_4(["Publicar una versió i verificar runtime"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_3
  actor_2 --> uc_4
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_0 -.->|include| uc_4
```

## 4. UML de classes — esquema vs controlador pendent

```mermaid
classDiagram
class SifReleaseActivationService {
 <<DISSENY: no acreditat>>
 +prepare(versionCode,artifactHash,configHash) candidate
 +approve(uuidVersion,uuidDeclaration,actor) decision
 +activate(uuidVersion,environment) result
}
class SifVersionRepository {
 <<DISSENY: sif_version SQL>>
 +lockActive(db) current
 +transition(db,uuidVersion,status) result
}
class SifDeclarationRepository {
 <<DISSENY: sif_declaration SQL>>
 +registerApproved(db,uuidVersion,hash,storageKey) result
}
class ReleaseQualificationService {
 <<DISSENY: UC-39>>
 +decide(report,actor) decision
}
class RuntimeDeploymentVerifier {
 <<DISSENY: entorn real no acreditat>>
 +verifyHashes(artifact,config,databaseVersion) result
}
SifReleaseActivationService --> SifVersionRepository : versió única
SifReleaseActivationService --> SifDeclarationRepository : declaració per versió
SifReleaseActivationService --> ReleaseQualificationService : gate
SifReleaseActivationService --> RuntimeDeploymentVerifier : codi servit realment
```

## 5. UML de seqüència — gate insuficient i activació condicionada

```mermaid
sequenceDiagram
actor T as Responsable tècnica
actor F as Aprovador fiscal
participant S as SifReleaseActivationService [DISSENY]
participant G as Gate UC-39 [preproducció parcial]
participant V as sif_version [SQL]
participant D as sif_declaration [SQL]
participant R as RuntimeDeploymentVerifier [DISSENY]
T->>S: Proposar candidata amb commit/hash/config/BD
S->>V: Registrar DRAFT amb identitat del paquet
S->>G: Comprovar evidències per l'entorn objectiu
alt Transport, backup o prova bloquejant pendent
 G-->>S: NO_GO / evidència insuficient
 S-->>T: No activar ni declarar conformitat
else Proves i autoritzacions aprovades
 G-->>S: Gate documentat per versió
 F->>S: Aprovar declaració específica
 S->>D: Vincular document/hash i aprovador a UUID_VERSION
 S->>V: Bloquejar versions i preparar activació exclusiva
 S->>R: Verificar codi/config/BD servits realment
 alt Runtime no coincideix
  R-->>S: Conflicte o desplegament parcial
  S-->>T: Incidència, sense donar per activa la candidata
 else Runtime coherent
  R-->>S: Hashes i versió concordants
  S->>V: Registrar activació i preservar història
  S-->>T: Versió activa verificada
 end
end
Note over S,R: Els repositoris i l'orquestrador d'activació són disseny, el SQL no desplega codi.
```

## 6. Traçabilitat

[UC-46 original](../06-fitxes-funcionals/uc-046.md) · [UC-83 governança original](../06-fitxes-funcionals/uc-083.md) · [UC-38 certificat](uc-038-configurar-sif-certificat.md) · [UC-39 proves](uc-039-proves-gate-go-no-go.md) · [UC-40 backup](uc-040-backup-restauracio.md) · [Migració sif_version/sif_declaration](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) · [SoapTransport limitat a proves](../../sif/src/Aeat/SoapTransport.php).

</details>
