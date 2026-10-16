# UC-64 · Reconciliar la candidata amb el codi actual abans del desplegament

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-064.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-064/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-064/README.md).

Inspeccionar manifest/runtime i esquema i contrastar evidències per candidata són controls locals; comparar amb hosting i seleccionar fitxers promocionables continua requerint un tall i verificació remota.

**Frontera funcional:** Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-064 classes · contrast parcial](../../documentacio/04-casos-us/UC-064/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-064/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-064/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-064 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-064/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-064/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-064/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-064 activitats · contrast parcial](../../documentacio/04-casos-us/UC-064/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-064/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-064/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Inspeccionar manifest/runtime i esquema i contrastar evidències per candidata són controls locals; comparar amb hosting i seleccionar fitxers promocionables continua requerint un tall i verificació remota.

**Correspondència amb la fitxa:** `UC64-FLOW-001`, `UC64-COMP-001`, `UC64-FISC-001`, `UC64-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-064.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-064.** Reconciliar candidata és comparar fitxers, configuració, migracions i proves amb un tall fixat. La branca local i les PR obertes no acrediten contingut desplegat.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-064/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** preservar canvis vigents, seleccionar fitxers actius i provar cada canal abans de desplegar. **Estat [CONTROL/PENDENT].** «Candidata» és una versió de codi/configuració i migracions: aquest cas **no és UC-82**, que reconcilia dades econòmiques entre SIF i llegat. Tampoc consisteix a copiar en bloc tota la branca documental a producció.

## Evidència contrastada

La branca conté els executors `sif/scripts/process-manual-{invoice,course,payment}.php` que rebutgen `SIF_ENV=production`, la ruta web `sif/public/api/payments/register.php` que instancia directament `PaymentService`, i `sif/public/api/redsys/callback.php` amb verificació de signatura i cua. `MigrationRunner::inspect()` verifica migracions esperades i hash del ledger d'esquema, però no compara fitxers del lloc productiu o crides llegades actives. `go-no-go-preproduction.php` és un gate de preproducció. **No s'ha acreditat** un inventari executable de tots els punts d'entrada de la web/FTP productius ni una comparació de hashes amb el servidor actual.

## Contracte per component

| Component | Comparació necessària |
| --- | --- |
| Codi actiu | Hash/versió dels PHP efectivament servits (web, intranet, `pay.prisma.cat`, workers i cron) vs candidata. No assumir que Git `main` és idèntic al servidor FTP. |
| Routes i callbacks | Inventariar formularis, API, notificació Redsys, comandaments manuals, endpoints antics i planificats; identificar **quins poden crear factura o `CHARGE`** i quin adaptador SIF substituirà cadascun. |
| Esquema/BD | Comparar migracions, taules/índexs i dades que s'han d'utilitzar, amb compatibilitat entre codi vell i nou. `MigrationRunner.inspect()` és un punt de control d'estructura, no equival a revisió de totes les dades. |
| Secrets i configuració | Comprovar referències de secrets, entorn, emissor, sèries, endpoint AEAT i certificat **sense copiar-ne el valor** a manifest o PR. |
| Comportament | Provar per canal curs, grup, pack, regal, venda manual, pagament posterior, fracció, rectificativa, refund i callback tardà/duplicat. Els scripts CLI de prova no certifiquen autenticació de la intranet ni producció. |
| Governança | Documentar diferències candidat/actual, decisió per fitxer i ruta, responsable i hash verificat; UC-39 exigeix GO/NO_GO per entorn abans d'activar UC-46/83. |

### Flux objectiu

1. Congelar hashes de **candidata i codi desplegat real** amb instant, entorn, versions BD i llista de rutes/jobs actius. Quan no es pot accedir al FTP, registrar l'abast com a **no verificat**, no suposar equivalència amb `main`.
2. Construir una matriu per component: conservar canvi vigent, integrar canvi nou, desactivar origen antic o mantenir-lo transitoriament amb owner i condició de retirada. Detectar especialment doble escriptura fiscal i doble processament de notificacions Redsys.
3. Fer anàlisi de compatibilitat de payload/DDL/config i proves de contracte de **cada punt d'entrada**, inclòs control de rol en APIs i idempotència de `UUID_PAYMENT` i `DS_ORDER`.
4. En cas de conflicte, deixar candidata bloquejada fins a resoldre diferència; no sobrescriure PHP del servidor perquè «ja és a Git» ni tocar migracions ja aplicades.
5. Després de GO/NO_GO i pla de rollback, desplegar sota UC-46/83 i **tornar a comparar** hash de runtime, secrets de referència, esquema i routes habilitades.
6. Si hi ha operacions que arriben durant el canvi, reconciliar efectes fiscals/bancaris reals abans de recuperar workers antics o reemetre.

**Proves:** codi FTP amb hotfix absent de Git, script CLI no productiu copiat com a endpoint, dos callbacks simultanis, BD migrada però worker antic, `PaymentService` cridat sense gateway d'auditoria, divergència de config i rollback amb ingrés bancari posteriors al tall.

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Responsable tècnica" as T
actor "Operador desplegament" as O
rectangle "SIF · candidata vs runtime" {
 usecase "UC-64\nReconciliar candidata amb codi actual" as Main
 usecase "Inventariar fitxers i punts d'entrada actius" as Inventory
 usecase "Comparar hashes, configuració i migracions" as Compare
 usecase "Provar canals i prevenir dobles escriptures" as Test
 usecase "UC-39/46\nAprovar i activar versió" as Gate
}
T --> Main
O --> Inventory
Main ..> Inventory : <<include>>
Main ..> Compare : <<include>>
Main ..> Test : <<include>>
Gate ..> Main : <<extend>> (GO formal)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Responsable tècnica"]
  actor_1["Operador desplegament"]
  subgraph SIF_BOX["SIF · candidata vs runtime"]
    uc_0(["UC-64<br/>Reconciliar candidata amb codi actual"])
    uc_1(["Inventariar fitxers i punts d'entrada actius"])
    uc_2(["Comparar hashes, configuració i migracions"])
    uc_3(["Provar canals i prevenir dobles escriptures"])
    uc_4(["UC-39/46<br/>Aprovar i activar versió"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_1
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_4 -.->|extend| uc_0
```

## UML de classes

```mermaid
classDiagram
class CandidateRuntimeReconciliationService {
 <<DISSENY: sense accés verificat al runtime>>
 +inventory(environment) manifest
 +diff(candidate,active) differences
 +approveRoute(routeId,decision) result
}
class RuntimeManifestGateway {
 <<DISSENY: fitxers/cron/FTP reals>>
 +readHashes(environment) manifest
}
class MigrationRunner {
 <<PHP existent: només esquema i ledger>>
 +inspect(db) array
}
class ReleaseQualificationService {
 <<DISSENY: gate UC-39>>
 +decide(report,actor) decision
}
CandidateRuntimeReconciliationService --> RuntimeManifestGateway : runtime actiu
CandidateRuntimeReconciliationService --> MigrationRunner : schema
CandidateRuntimeReconciliationService --> ReleaseQualificationService : resultat per entorn
```

## UML de seqüència — hotfix productiu no recollit a la candidata

```mermaid
sequenceDiagram
actor T as Responsable tècnica
participant S as CandidateRuntimeReconciliationService [DISSENY]
participant R as RuntimeManifestGateway [DISSENY]
participant G as Git candidat
participant M as MigrationRunner [PHP]
participant Gate as Gate UC-39/46 [DISSENY]
T->>S: Validar candidata C abans de desplegar
S->>R: Inventariar PHP servit, routes, cron i hashes
R-->>S: Manifest real o font no disponible
S->>G: Llegir commit, fitxers i config declarada
S->>M: inspect(db) de l'entorn objectiu
alt Hotfix actiu absent de C o runtime no verificat
 S-->>T: Diferència/UNKNOWN, no substituir fitxer a cegues
 T->>S: Integrar hotfix i proves de canal
else Manifest, esquema i proves concordants
 S->>Gate: Sotmetre manifest i resultats a go/no-go
 Gate-->>T: Decisió per versió i entorn
end
Note over S,R: No s'ha acreditat comparació automàtica dels fitxers FTP productius.
```

## Traçabilitat

[UC-64 original](../06-fitxes-funcionals/uc-064.md) · [UC-39 gate](uc-039-proves-gate-go-no-go.md) · [UC-46 activació](uc-046-activar-versio-declaracio-responsable.md) · [UC-68 retirada callbacks original](../06-fitxes-funcionals/uc-068.md) · [MigrationRunner](../../sif/src/Database/MigrationRunner.php) · [CLI manual](../../sif/scripts/process-manual-invoice.php) · [API cobrament](../../sif/public/api/payments/register.php) · [Callback SIF](../../sif/public/api/redsys/callback.php).


</details>
