# UC-59 · Concedir, caducar i revocar l'accés d'un auditor

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-059.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-059/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-059/README.md).

Concessió temporal, caducitat i revocació han d'aplicar-se a cada petició; el log d'accés documental acredita registre d'un accés, no tot el lifecycle de la concessió.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-059 classes · contrast parcial](../../documentacio/04-casos-us/UC-059/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-059/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-059/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-059 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-059/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-059/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-059/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-059 activitats · contrast parcial](../../documentacio/04-casos-us/UC-059/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-059/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-059/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Concessió temporal, caducitat i revocació han d'aplicar-se a cada petició; el log d'accés documental acredita registre d'un accés, no tot el lifecycle de la concessió.

**Correspondència amb la fitxa:** `UC59-FLOW-001`, `UC59-COMP-001`, `UC59-FISC-001`, `UC59-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-059.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-059.** Concedir, caducar i revocar accés són transicions del dret, independents del document consultat. La persistència de logs no acredita el servei complet de concessions.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-059/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** només lectura, abast temporal i registre de consultes/exportacions. **Estat [DISSENY].** UC-45 descriu l'activació inicial d'un auditor; UC-59 cobreix el **cicle complet de l'autorització**, incloent revalidació a cada accés, caducitat, revocació i revisió del que realment s'ha consultat. Una sessió oberta no pot conservar permisos després de la revocació.

## 1. Evidència real i buit de control

Les taules SQL `fiscal_document_access` i `fiscal_export_access` poden registrar intents, denegacions i descàrregues. `sif_audit_event` permet consignar actor, rol, acció, recurs i resultat. **No s'ha identificat** en l'esquema revisat una taula específica de grants temporals d'auditor amb abast i `EXPIRES_AT`, ni un `AuditorAccessService` PHP que atorgui o revoki credencials a `pay.prisma.cat`. L'existència d'`ACTOR_ROLE` en un event no concedeix permís de lectura ni el revoca.

## 2. Fitxa funcional per acció

| Acció | Contracte |
| --- | --- |
| Concedir | Responsable autoritzat comprova identitat i finalitat, fixa recursos/emissor/període/permisos exactes, `VALID_FROM/VALID_UNTIL`, canals i motiu; desar concessió versionada amb actor i correlació. **El model de concessió és proposta**, no taula SQL acreditada. |
| Llegir | Cada accés UC-80 i exportació UC-37/84 ha de comprovar **en servidor** la vigència i l'abast del grant i de l'actor, també si el navegador presenta una URL/token emès anteriorment. El rol de només lectura no permet executar API de cobrament, correcció, enviament o edició. |
| Caducar | A l'instant final aprovat, invalidar futures consultes i tokens; la retirada no elimina el document fiscal ni pot esborrar una exportació ja descarregada. |
| Revocar | Responsable justificat marca revocació anticipada, motiu i instant efectiu; invalidar sessions i accessos existents al següent control, sense esperar a la caducitat nominal. |
| Auditar | Guardar tant accés permès com rebutjat amb `REQUEST_ID`, actor/rol, recurs, abast i motiu tipificat; les taules de traça SQL no acrediten que el controlador hagi registrat totes les descàrregues. |
| Separació | Dret d'auditoria fiscal **no equival** a permís per veure evidències mèdiques de descomptes, dades d'un tercer fora d'abast ni secrets de BD/TPV. Concedir o revocar no mou diners ni modifica factures. |

### Flux principal i controls

1. L'administrador aprova una petició amb identitat verificada, `REQUEST_ID`, motiu i abast mínim; el gestor pendent crea grant amb secret opac, emmagatzemant-ne només hash, i evita credencials compartides.
2. UC-80/37/84 demana autorització en **cada operació**, no només a l'inici de sessió. Registrar la consulta i el resultat a la taula d'accés corresponent; per una denegació, no exposar dades de la factura sol·licitada.
3. Caducitat i revocació modifiquen el grant i invaliden tokens/sessions que en depenen; els fitxers privats no poden tenir una URL pública permanent. Conservar història dels accessos anteriors.
4. Al final de l'auditoria, generar relació de recursos consultats/descàrregues a partir de la traça **realment recollida**; si el writer no existeix, no declarar una auditoria d'accessos completa.
5. Provar: auditor amb abast d'un trimestre vol document d'altre període, dos emissors, URL de PDF anterior a la revocació, consulta concurrent amb caducitat, reintent de descàrrega, atac directe a API de modificació i eliminació d'un grant sense esborrar rastre.

**Pendents:** model de grants, revalidació servidor per ruta, invalidació de sessió, control DB de només lectura, writer d'accessos, política de delegació, prova completa de permisos i retenció de l'historial.

## 3. UML de casos d'ús — cada acció del cicle té un disparador propi

**UC-45** és la fitxa detallada d'activació inicial; **UC-59** agrupa la concessió en el cicle, la comprovació a cada consulta, la caducitat i la revocació. En aquest diagrama, *revocar* no és una extensió obligatòria de *concedir*: és una comanda diferent de la responsable. *Caducar* respon al venciment temporal, sense necessitat d'un clic de revocació.

```plantuml
@startuml
left to right direction
actor "Responsable autoritzada" as R
actor "Auditor identificat" as A
actor "Rellotge/worker de venciments" as W
rectangle "SIF — autorització auditor (TOT DISSENY)" {
 usecase "UC-45/59\nConcedir accés temporal" as Grant
 usecase "Validar identitat, motiu,\nabast i termini" as Validate
 usecase "UC-59/80\nAutoritzar consulta concreta" as Read
 usecase "Revalidar grant i recurs\na cada petició" as Check
 usecase "UC-59\nCaducar concessió" as Expire
 usecase "UC-59\nRevocar concessió" as Revoke
 usecase "Auditar autorització,\ndenegació i canvi" as Audit
}
R --> Grant
R --> Revoke
W --> Expire
A --> Read
Grant ..> Validate : <<include>>
Grant ..> Audit : <<include>>
Read ..> Check : <<include>>
Read ..> Audit : <<include>>
Expire ..> Audit : <<include>>
Revoke ..> Audit : <<include>>
@enduml
```


### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Responsable autoritzada"]
  actor_1["Auditor identificat"]
  actor_2["Rellotge/worker de venciments"]
  subgraph SIF_BOX["SIF — autorització auditor (TOT DISSENY)"]
    uc_0(["UC-45/59<br/>Concedir accés temporal"])
    uc_1(["Validar identitat, motiu,<br/>abast i termini"])
    uc_2(["UC-59/80<br/>Autoritzar consulta concreta"])
    uc_3(["Revalidar grant i recurs<br/>a cada petició"])
    uc_4(["UC-59<br/>Caducar concessió"])
    uc_5(["UC-59<br/>Revocar concessió"])
    uc_6(["Auditar autorització,<br/>denegació i canvi"])
  end
  actor_0 --> uc_0
  actor_0 --> uc_5
  actor_2 --> uc_4
  actor_1 --> uc_2
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_6
  uc_2 -.->|include| uc_3
  uc_2 -.->|include| uc_6
  uc_4 -.->|include| uc_6
  uc_5 -.->|include| uc_6
```

## 4. UML de classes — autorització no inferible de logs

```mermaid
classDiagram
class AuditorAccessLifecycleService {
 <<DISSENY: no acreditat>>
 +grant(actor,auditor,scope,validUntil) grant
 +authorize(grant,action,resource) decision
 +revoke(grant,actor,reason) result
}
class AuditorGrantRepository {
 <<DISSENY: taula específica no identificada>>
 +insert(db,grant) result
 +expireOrRevoke(db,uuidGrant) result
}
class FiscalDocumentAccessRepository {
 <<DISSENY: fiscal_document_access SQL>>
 +append(db,event) result
}
class FiscalExportAccessRepository {
 <<DISSENY: fiscal_export_access SQL>>
 +append(db,event) result
}
AuditorAccessLifecycleService --> AuditorGrantRepository : vigència/abast
AuditorAccessLifecycleService --> FiscalDocumentAccessRepository : descàrrega/denegació PDF
AuditorAccessLifecycleService --> FiscalExportAccessRepository : exportació/denegació
```

## 5. UML de seqüència — URL emesa abans de revocar

```mermaid
sequenceDiagram
actor R as Responsable
actor A as Auditor
participant S as AuditorAccessLifecycleService [DISSENY]
participant G as AuditorGrantRepository [DISSENY]
participant D as UC-80/37 Servidor documental [DISSENY]
participant E as fiscal_document_access [SQL]
R->>S: Concedir abast a F i caducitat T
S->>G: Guardar grant versionat
A->>D: Sol·licitar URL de consulta de F
D->>S: authorize(grant,F,READ)
S->>G: Validar actor/abast/vigència
G-->>S: ALLOWED
S-->>D: Permís provisional per aquesta acció
R->>S: Revocar abans de T
S->>G: Marcar revocat amb actor/data/motiu
A->>D: Reutilitzar URL antiga de F
D->>S: authorize(grant,F,READ) de nou
G-->>S: Revocat
S-->>D: DENIED
D->>E: Registrar denegació amb REQUEST_ID
D-->>A: Sense bytes de la factura
Note over S,D: El servidor i la revocació efectiva continuen pendents d'implementar.
```

### 5.1. Acció independent: concedir temporalment un accés — UC-45/59, DISSENY

**Actor i disparador:** responsable autoritzada rep una sol·licitud d'accés amb expedient; l'auditor no pot crear-se el seu propi grant. **Precondicions:** identitat comprovada, permisos d'aprovació al servidor, emissor/període/recursos/accions i durada motivats. **Resultat:** concessió única, versionada, amb traça de l'aprovador, **sense** consulta fiscal ni bytes lliurats en el mateix pas. No hi ha un servei `AuditorAccessLifecycleService` PHP executable ni una taula específica de grants identificada al SQL revisat.

```mermaid
sequenceDiagram
autonumber
actor R as Responsable
participant UI as Panell seguretat [DISSENY]
participant Auth as Control d'autorització [DISSENY]
participant S as AuditorAccessLifecycleService [DISSENY]
participant G as AuditorGrantRepository [DISSENY]
participant A as Auditoria de concessions [DISSENY]
R->>UI: Aprovar auditor, recursos, dates i motiu
UI->>Auth: Validar identitat i permís de concessió
alt No autoritzada o sol·licitud incompleta
 Auth-->>UI: Denegar sense crear credencial
 UI-->>R: Motiu del rebuig, traça d'intent [OBJECTIU]
else Sol·licitud autoritzada
 Auth-->>UI: Actor, abast i expedient verificats
 UI->>S: grant(actor,auditor,scope,validUntil)
 S->>G: Verificar grants coexistents i desar versió temporal
 alt Grant equivalent ja existeix
  G-->>S: Concessió existent o conflicte de reús
 else Concessió nova
  G-->>S: UUID_GRANT, vigència i versió [OBJECTIU]
 end
 S->>A: Registrar concessió/denegació, motiu i REQUEST_ID
 S-->>UI: Identificador de grant i permisos acotats
 UI-->>R: Concessió registrada, cap accés documental implícit
end
Note over UI,A: UI, control, registre de concessió i writer no són implementació acreditada.
```

### 5.2. Acció independent: caducar automàticament un grant — UC-59, DISSENY

**Disparador:** s'assoleix `VALID_UNTIL` o una petició arriba després d'aquest límit; el tall d'accés **no pot dependre** que un worker hagi actualitzat a temps la fila de grant. **Postcondició:** les peticions posteriors són denegades a servidor i registrades; un fitxer que l'auditor ja hagi descarregat no es pot recuperar retroactivament.

```mermaid
sequenceDiagram
autonumber
actor A as Auditor
participant D as Endpoint document/exportació [DISSENY]
participant S as AuditorAccessLifecycleService [DISSENY]
participant G as AuditorGrantRepository [DISSENY]
participant Audit as fiscal_document_access/export_access [SQL, writer PENDENT]
actor W as Worker de caducitat [DISSENY]
W->>G: Marcar grants vençuts amb instant de tall [OBJECTIU]
G-->>W: Estat de concessió, si s'ha persistit
A->>D: Demanar factura amb token antic
D->>S: authorize(grant,READ,document,instant_actual)
S->>G: Comprovar identitat, scope, revocació i VALID_UNTIL
alt Instant >= VALID_UNTIL encara que el worker no hagi actuat
 G-->>S: EXPIRED
 S-->>D: DENIED
 D->>Audit: Registrar petició denegada i causa [OBJECTIU]
 D-->>A: Sense dades/bytes fiscals
else Encara vigent i amb abast correcte
 G-->>S: ALLOWED
 S-->>D: Permís per aquesta petició concreta
 D->>Audit: Registrar accés efectiu [OBJECTIU]
 D-->>A: Document autoritzat
end
Note over S,G: No tractar una URL permanent com una credencial autoautoritzada després del venciment.
```

### 5.3. Acció independent: revocar anticipadament i bloquejar sessió activa — UC-59, DISSENY

**Actor/disparador:** responsable autoritzada revoca un grant encara vigent per motiu justificat. **Postcondicions:** revocació persistida amb versió/instant i actor; ús de token antic denegat a la pròxima comprovació **al servidor**; la denegació no s'ha de basar únicament a ocultar botons del navegador. El cas ja disposa del diagrama 5 sobre URL prèviament emesa; aquesta seqüència concreta la comanda de revocació i la concurrència.

```mermaid
sequenceDiagram
autonumber
actor R as Responsable
actor A as Auditor amb sessió oberta
participant UI as Administració d'accessos [DISSENY]
participant S as AuditorAccessLifecycleService [DISSENY]
participant G as AuditorGrantRepository [DISSENY]
participant D as Endpoint PDF/exportació [DISSENY]
participant Log as Writer d'accessos [DISSENY]
R->>UI: Revocar UUID_GRANT abans del venciment, amb motiu
UI->>S: revoke(grant,actor,reason)
S->>G: Bloquejar concessió, comprovar permís i estat
alt Responsable sense permís o grant desconegut
 G-->>S: DENIED/NOT_FOUND
 S-->>UI: Cap modificació d'abast
else Grant ja revocat
 G-->>S: Revocació anterior i versió
 S-->>UI: Reús idempotent, no esborrar història
else Grant vigent
 G->>G: Persistir REVOKED, instant, actor i nova versió [OBJECTIU]
 G-->>S: Revocació confirmada
 S->>Log: Auditar ordre i resultat [OBJECTIU]
 S-->>UI: Confirmació després del commit propi [OBJECTIU]
end
A->>D: Repetir descàrrega amb URL/token obtingut abans
D->>S: authorize(grant,READ,resource) en cada ús
S->>G: Comprovar estat actual i versió, no només cache de sessió
G-->>S: REVOKED si revocació confirmada
S-->>D: DENIED si revocat
D->>Log: Auditar denegació [OBJECTIU]
D-->>A: No servir bytes des de l'endpoint controlat
Note over D,G: Una descàrrega completada abans de la revocació no desapareix, controlar URLs públiques i cache és requisit de disseny.
```

| ID de prova pendent | Escenari | Resultat exigible |
| --- | --- | --- |
| AU-01 | Auditor intenta atorgar-se abast nou o ampliar el període | Rebuig i traça; cap canvi al grant. |
| AU-02 | Comprovació a instant de venciment, sense worker executat | Denegació immediata, independent de l'actualització asíncrona. |
| AU-03 | Sessió i URL prèvies a revocació; petició PDF posterior | Reautorització en servidor i denegació sense bytes. |
| AU-04 | Revocació coincident amb consulta en curs | Regla d'ordenació definida i provada: cap inici de nova lectura després del tall efectiu. |
| AU-05 | Auditor amb emissor/període parcial intenta exportació global | Denegació de l'abast aliè i traça de l'intent; cap fuga per accés directe a API. |
| AU-06 | Concessió/revocació repetides amb el mateix REQUEST_ID | Resultat idempotent o conflicte detectat; no grants duplicats ni pèrdua d'històric. |
## 6. Traçabilitat

[UC-59 original](../06-fitxes-funcionals/uc-059.md) · [UC-45 activació inicial](uc-045-activar-auditor-temporal.md) · [UC-80 accés PDF](uc-080-servir-registrar-acces-document-fiscal.md) · [UC-37 exportació](uc-037-exportar-periode-fiscal.md) · [UC-84 paquet](uc-084-crear-paquet-fiscal-auditoria.md) · [Taules d'accés/auditoria](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).


</details>
