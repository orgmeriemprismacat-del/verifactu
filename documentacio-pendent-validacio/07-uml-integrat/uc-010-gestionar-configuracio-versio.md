# UC-010 · Gestionar configuració i versió del SIF

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-010.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-010/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-010/README.md).

SifVersionService consulta runtime, registra candidata i declaració i construeix preflight; activate serialitza l'estat de versió, revalida evidències, activa i afegeix journal/auditoria, sense desplegar fitxers.

**Frontera funcional:** Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-010 classes · contrast parcial](../../documentacio/04-casos-us/UC-010/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-010/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-010/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-010 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-010/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-010/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-010/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-010 activitats · contrast parcial](../../documentacio/04-casos-us/UC-010/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-010/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-010/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

SifVersionService consulta runtime, registra candidata i declaració i construeix preflight; activate serialitza l'estat de versió, revalida evidències, activa i afegeix journal/auditoria, sense desplegar fitxers.

**Correspondència amb la fitxa:** .

[Fitxa existent corregida](../06-fitxes-funcionals/uc-010.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-010.** El servei de versions i les rutes del panell existeixen. Registrar runtime, adjuntar declaració, comprovar evidències i activar són passos diferents; una activació en BD no prova el codi servit al hosting.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-010/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Estat:** `IMPLEMENTAT_EN_BRANCA · CI/ENTORN PENDENT`  
**Auditoria:** 2026-10-03 · PR #139

## 1. Objectiu

UC-010 governa la correspondència entre:

- release observat;
- configuració efectiva;
- esquema de BD;
- declaració responsable;
- evidència de recuperació;
- estat actiu registrat.

L'activació **no desplega**: només registra com a activa una candidata que ja coincideix amb el runtime verificat.

## 2. Inventari documental

| Artefacte | Enllaç |
| --- | --- |
| Fitxa funcional | [UC-010](../06-fitxes-funcionals/uc-010.md) |
| Auditoria detallada | [Auditoria 2026-10-03](uc-010-auditoria-detallada-2026-10-03.md) |
| Classes ACTUAL/FINAL | [Classes](uc-010-classes-actual-final.md) |
| Seqüències ACTUAL/FINAL | [Seqüències](uc-010-sequencies-actual-final.md) |
| Activitats per pàgina/apartat | [Activitats](uc-010-activitats-pagines-actual-final.md) |
| Configuració | [sif/config/README.md](../../sif/config/README.md) |
| Migració | [2026_10_03 UC-010](../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql) |

## 3. Casos d'ús interns

```plantuml
@startuml
left to right direction
actor "Responsable tècnica" as T
actor "Auditor" as A
actor "Aprovador autoritzat" as D

rectangle "UC-010 · Governança versió" {
  usecase "Consultar runtime observat" as Runtime
  usecase "Registrar candidata des del runtime" as Candidate
  usecase "Vincular declaració física aprovada" as Declaration
  usecase "Executar preflight" as Preflight
  usecase "Registrar activació serialitzada" as Activate
  usecase "Consultar historial" as History
}

A --> Runtime
A --> History
T --> Runtime
T --> Candidate
T --> Preflight
T --> Activate
D --> Declaration
Candidate ..> Runtime : <<include>>
Preflight ..> Runtime : <<include>>
Preflight ..> Declaration : <<include>>
Activate ..> Preflight : <<include>>
Activate ..> History : <<include>>
@enduml
```

## 4. Arquitectura FINAL resumida

```mermaid
flowchart LR
I[Intranet PrisMa] -->|launch HMAC| P[/sif/versions/]
P --> A[actions.php]
A --> S[SifVersionService]
S --> R[RuntimeVersionInspector]
R --> M[ReleaseManifestVerifier]
R --> C[RuntimeConfigFingerprint]
R --> MR[MigrationRunner]
S --> V[(sif_version)]
S --> D[(sif_declaration)]
S --> ST[(sif_version_state)]
S --> AJ[(sif_version_activation)]
S --> B[(backup_restore_evidence)]
S --> AU[(sif_audit_event)]
S --> OP[(operational_event)]
```

## 5. Contracte de candidata

La UI només aporta `VERSION_CODE` i metadades d'operació. El backend registra:

- `GIT_REVISION` observada/configurada;
- `ARTIFACT_HASH` calculat del manifest verificat;
- `CONFIG_HASH` calculat de la configuració carregada;
- `DATABASE_VERSION` derivada de les migracions.

Si el manifest o l'esquema no són íntegres, no es crea candidata.

## 6. Contracte de declaració

La declaració:

- ha d'existir a storage privat;
- no pot sortir del root per traversal;
- es hasheja des dels bytes;
- queda `APPROVED` explícitament;
- es torna a verificar en preflight.

La fila SQL no substitueix el document.

## 7. Contracte d'activació

```mermaid
stateDiagram-v2
[*] --> DRAFT
DRAFT --> ACTIVE: preflight GO + lock + journal
ACTIVE --> SUPERSEDED: una nova candidata és activada
SUPERSEDED --> [*]

note right of ACTIVE
ACTIVE només és vàlid quan
sif_version_state apunta
a la mateixa UUID
end note
```

No es permet deduir exclusivitat del text `STATUS`: el singleton i el lock són part de l'invariant.

## 8. Matriu de comprovacions

| Check | Font |
| --- | --- |
| Activation gate | `SIF_VERSION_ACTIVATION_ENABLED` |
| Git | `SIF_RUNTIME_GIT_REVISION` vs candidata |
| Bytes | release manifest vs files |
| Artifact | hash canònic del mapa path→SHA256 |
| Config | fingerprint runtime |
| DB | `MigrationRunner::inspect()` |
| Declaració | fila APPROVED + hash de bytes |
| Backup | UC-85, si obligatori |
| Concurrència | `sif_version_state FOR UPDATE` |
| Replay | idempotency keys + payload hashes |

## 9. Pàgines

### Intranet

`codi-drive/intranet-actual/sif-verifactu.php` afegeix únicament l'accés al panell. No escriu versions.

### SIF

`sif/public/sif/versions/index.php` mostra:

1. runtime;
2. candidata;
3. llistat;
4. detall;
5. declaració;
6. historial;
7. preflight;
8. activació.

`actions.php` aplica la seguretat backend i delega al servei.

## 10. Límits deliberats

UC-010 no:

- puja el release;
- reinicia PHP/worker;
- modifica DNS/FTP;
- restaura BD;
- signa automàticament una declaració;
- canvia una factura;
- repeteix una operació bancària/fiscal.

El desplegament i la recuperació són processos externs/altres UC; UC-010 n'acredita el resultat abans de registrar ACTIVE.

## 11. Relació amb UC-38 / UC-46 / UC-60 / UC-83 / UC-85

- **UC-38:** aporta/configura emissor, certificat, endpoints i secrets.
- **UC-46:** utilitza el gate UC-010 per l'acta/decisió de tall.
- **UC-60:** consumeix estat read-only.
- **UC-83:** alta candidata/declaració ha de reutilitzar `SifVersionService`.
- **UC-85:** produeix evidència de backup/restauració.

No crear writers paral·lels.

## 12. Estat

### DOCUMENTAT

Complet a nivell de branca.

### IMPLEMENTAT

Circuit PHP/JS/SQL/CLI implementat a PR #139.

### VERIFICAT

Automatització afegida; cal prendre com a font el resultat final dels workflows del PR.

### PENDENT D'ENTORN

Variables, storage privat, manifest real, migracions i E2E en `sif_test*`/preproducció.

**Cap GO tècnic de preproducció implica `production_authorized=true`.**


</details>
