# UC-20b · Aplicar un descompte sensible amb text fiscal genèric

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-020b.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-020b/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-020b/README.md).

Recollir evidència amb accés restringit, resoldre dret i publicar únicament text fiscal adequat són fases diferents; la consulta de factura i la descàrrega localitzades no acrediten filtratge de tots els motius interns.

**Frontera funcional:** Hi ha 4 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-020b classes · contrast parcial](../../documentacio/04-casos-us/UC-020b/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020b/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020b/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-020b sequencia · contrast parcial](../../documentacio/04-casos-us/UC-020b/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020b/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020b/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-020b activitats · contrast parcial](../../documentacio/04-casos-us/UC-020b/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020b/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020b/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Recollir evidència amb accés restringit, resoldre dret i publicar únicament text fiscal adequat són fases diferents; la consulta de factura i la descàrrega localitzades no acrediten filtratge de tots els motius interns.

**Correspondència amb la fitxa:** `UC20B-FLOW-001`, `UC20B-COMP-001`, `UC20B-FISC-001`, `UC20B-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-020b.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-020b.** Text públic del descompte i motiu intern són dades diferents. Els camps separats no acrediten filtratge a consulta FULL, PDF, email i portal; hi ha correcció de privacitat en PR.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-020b/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu del catàleg:** autoritzar un descompte per una circumstància personal que requereix **motiu intern protegit i text visible genèric**, sense exposar la causa sensible al PDF, a la intranet de l'alumne o a un tercer que rep la factura. El catàleg qualifica UC-20b de `[DISSENY]`. La categoria exacta de cada descompte, percentatge, prova documental i text fiscal aprovat **no estan definits per la classe de facturació**.

**Evidència de codi:** `LegacyCourseInvoicePayloadBuilder::discountFields()` accepta tant `discount_text`/ `DESC_TEXT` com `discount_internal_reason`/`DESC_MOTIU_INTERN`, i la taula `factura_linia` conserva aquests camps. **Disposar de dos camps diferents no és un control de privacitat automàtic:** no s'ha acreditat un generador de PDF/QR/portal amb filtratge efectiu de `DESC_MOTIU_INTERN`, ni un servei de verificació del dret sensible.

## 1. Fitxa funcional específica

| Aspecte | Contracte |
| --- | --- |
| Actors | Persona sol·licitant i operador amb permís per comprovar el dret; altres actors veuen només import/text genèric si estan legitimats a consultar la factura. |
| Entrada i prova | `ID_INSC`, regla de descompte, data/edició, resultat de validació, import/percentatge i eventual justificant. **No** incloure diagnòstics o documents justificatius íntegres en camps de factura o en logs de pagament. |
| Separació de dades | `DESC_MOTIU_INTERN` per la justificació mínima restringida; `DESC_TEXT_VISIBLE` o `discount_text` per un text de factura genèric aprovat. El destí de la prova i els controls d'accés de la seva custòdia **estan pendents de verificar/implementar**. |
| Càlcul comercial | Aplicar import/percentatge segons la regla real i congelar base, descompte i total abans del TPV; `LegacyCourseInvoicePayloadBuilder` verifica aritmètica, **no** si la documentació és suficient ni si la regla era legal/comercialment aplicable. |
| Factura i documents | `factura_linia` conserva el snapshot monetari i el text visible. El generador de document ha de **seleccionar només els camps de visualització autoritzats** i no imprimir el motiu intern. Aquesta garantia **no està acreditada al PDF actual**. |
| Economia | Un descompte disminueix el preu **abans de cobrar**; no és una devolució o reassignació de fons. Si es valida **després** d'emetre/cobrar, UC-90 i la classificació fiscal corresponent han de decidir l'ajust i eventual retorn real. |

### 1.1. Flux objectiu

1. La persona demana el descompte pel canal segur. Només es demana la prova mínima necessària i l'operador autoritzat en valida la vigència/condició segons criteri aprovat. **No hi ha un `SensitiveDiscountValidationService` identificat al PHP consultat.**
2. La decisió queda vinculada a `ID_INSC`, actor, regla/versionat, import i evidència protegida; la UI pública no exposa el tipus sensible de justificació.
3. El canal prepara dos valors **diferents**: text genèric comprensible per al receptor fiscal i motiu intern restringit. No s'ha de copiar el nom d'un document o circumstància personal al camp `detail` o `concept` de factura.
4. El snapshot congela preu base, descompte i total; `LegacyCourseInvoicePayloadBuilder` accepta els camps `discount_text` i `discount_internal_reason` i els incorpora al payload fiscal. **Aquest pas és transport de dades, no autorització ni comprovació del seu ús al PDF.**
5. Quan Redsys confirma el pagament, UC-14/01 emet la factura amb import final i `CHARGE` real. El servei documental UC-36/55 **pendent** ha de filtrar qualsevol camp intern en servir documents o exportar dades.
6. Es conserva una traça restringida de qui ha validat i consultat l'evidència. Un canvi de circumstància posterior no altera silenciosament la línia fiscal immutable.

### 1.2. Variants i controls de privacitat

| Cas | Tractament |
| --- | --- |
| La factura s'emet a una empresa o responsable diferent de la persona beneficiària | El receptor pot veure import i text genèric quan estigui legitimat; no el motiu intern o justificant del participant. |
| Evidència sensible absent o caducada | Bloquejar descompte fins a comprovació, o deixar expedient pendent; no omplir `DESC_MOTIU_INTERN` amb dades inventades. |
| Un descompte sensible s'acumula amb promoció | La compatibilitat i l'ordre de càlcul s'han de validar abans de congelar el snapshot; el builder fiscal no resol la política. |
| PDF o exportació mostra accidentalment `discount_internal_reason` | Incidència de filtratge i control d'accés UC-07/36/80; corregir la representació sense editar el registre fiscal original ni publicar més dades. |
| L'alumne ja havia pagat sense el descompte | UC-90 valora correcció fiscal i moviment real només si hi ha devolució/aplicació aprovada; no crear un `REFUND` pel simple canvi de camp al formulari. |

**Proves pendents:** actor sense permís, dada sensible al payload vs text real de PDF, factura d'empresa/grup, exportació, log/URL, justificació caducada, descompte tardà i control d'accés per rol.

### 1.3. Modalitat històrica de validació i límit dels textos de factura

El catàleg d'estat final identifica `sendMsgValidatCurosDescomptes()` com una rutina del llegat que **valida documentació sensible, recalcula import i pot generar enllaços de pagament**, però assenyala que no disposa encara de custòdia/evidència completa. D'aquesta constatació **no es pot deduir** que el SIF tingui una validació unificada per totes les categories de descompte, que les imatges estiguin en emmagatzematge privat o que la comunicació enviada certifiqui el dret amb validesa general. Cal relacionar decisió, categoria de regla, inscripció, actor i versió de preu, mantenint la prova personal sota UC-116.

La distinció entre **text públic** i **causa interna** s'ha de mantenir també en els punts que encara utilitzen camps lliures. `factura_linia.DESC_TEXT_VISIBLE` pot contenir una formulació genèrica de descompte; `DESC_MOTIU_INTERN` i l'evidència de validació no s'han de copiar a `CONCEPTE`, observacions públiques, PDFs, correus a un responsable de grup, `RESULT_JSON` de la cua, logs o URLs. Les columnes separades i el builder fiscal **no proven** que el generador documental i tots els endpoints apliquin aquesta restricció; cal prova amb sortida real i permisos al servidor.

Si un descompte es valida després que el participant ja hagi pagat o que l'empresa hagi rebut una factura de grup, la modificació és de **preu/obligació**, no una instrucció automàtica per retornar diners a l'alumne ni per editar la factura del responsable. UC-73/74 classifiquen l'ajust i UC-28 només registra una sortida real al titular econòmic pertinent.

### 1.4. Proves addicionals de confidencialitat (no executades)

| ID | Escenari | Resultat esperat |
| --- | --- | --- |
| DS-01 | Validació de document completada al llegat | Decisió comercial vinculada a la inscripció; cap presumpció de custòdia segura al SIF. |
| DS-02 | Constructor rep `discount_internal_reason` | PDF i correu mostren només text visible autoritzat, sense copiar el motiu intern. |
| DS-03 | Responsable d'empresa consulta factura de grup | No accedeix a justificants o causes particulars dels participants sense permís específic. |
| DS-04 | Un endpoint de consulta mostra detalls/JSON de línia fiscal | Camp intern i referència a l'evidència filtrats segons autorització. |
| DS-05 | Descompte aprovat després d'emetre i cobrar | Event i classificació fiscal/econòmica, sense retorn a titular equivocat ni UPDATE fiscal directe. |

## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Persona sol·licitant" as Person
actor "Operador autoritzat" as Operator
actor "Receptor de factura" as Receiver
rectangle "SIF · descompte sensible" {
 usecase "UC-20b\nAplicar descompte sensible" as Main
 usecase "Verificar dret amb accés restringit" as Check
 usecase "Separar motiu intern i text visible" as Split
 usecase "Congelar import i regla" as Freeze
 usecase "UC-07\nConsulta fiscal filtrada" as View
}
Person --> Main
Operator --> Check
Receiver --> View
Main ..> Check : <<include>>
Main ..> Split : <<include>>
Main ..> Freeze : <<include>>
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Persona sol·licitant"]
  actor_1["Operador autoritzat"]
  actor_2["Receptor de factura"]
  subgraph SIF_BOX["SIF · descompte sensible"]
    uc_0(["UC-20b<br/>Aplicar descompte sensible"])
    uc_1(["Verificar dret amb accés restringit"])
    uc_2(["Separar motiu intern i text visible"])
    uc_3(["Congelar import i regla"])
    uc_4(["UC-07<br/>Consulta fiscal filtrada"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_1
  actor_2 --> uc_4
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
```

## 3. Classes: transport existent i verificació/visibilitat pendents

```mermaid
classDiagram
direction LR
class SensitiveDiscountValidationService {
 <<DISSENY: no acreditat>>
 +validate(inscription,evidence,actor) decision
}
class RestrictedDiscountEvidenceRepository {
 <<DISSENY: no acreditat>>
 +append(decision,evidenceRef) result
}
class LegacyCourseInvoicePayloadBuilder {
 <<PHP existent>>
 +build(snapshot) array
}
class FiscalDocumentVisibilityPolicy {
 <<DISSENY: no acreditada>>
 +visibleFields(actor,invoice) fields
}
class InvoiceDocumentAccessService {
 <<DISSENY: no acreditada>>
 +download(actor,documentId) bytes
}
SensitiveDiscountValidationService --> RestrictedDiscountEvidenceRepository : dret i prova
InvoiceDocumentAccessService --> FiscalDocumentVisibilityPolicy : minimitzar sortida
```

El builder fiscal **no** invoca el validador ni el filtre de documents en la ruta inspeccionada.

## 4. Seqüència — justificació protegida i emissió final

```mermaid
sequenceDiagram
autonumber
actor A as Sol·licitant
participant UI as Intranet/ecommerce [pendent]
participant V as SensitiveDiscountValidationService [DISSENY]
participant Evidence as Custòdia restringida [DISSENY]
participant Fiscal as LegacyCourseInvoicePayloadBuilder [PHP]
participant Invoice as InvoiceService [PHP]
participant Doc as Generador i accés document [pendent]
A->>UI: Sol·licitar descompte i presentar prova protegida
UI->>V: validate(ID_INSC,evidència,actor)
V->>Evidence: Guardar prova i decisió amb accés restringit
V-->>UI: Import aprovat, text visible genèric, motiu intern
UI->>UI: Congelar snapshot fiscal i import final
opt Pagament real confirmat via UC-03
 UI->>Fiscal: build(snapshot)
 Fiscal-->>UI: Línia amb DESC_TEXT_VISIBLE i DESC_MOTIU_INTERN separats
 UI->>Invoice: issueInvoice(payload amb CHARGE validat)
 Invoice-->>UI: UUID_FACTURA i UUID_PAYMENT
 UI->>Doc: Preparar PDF/accés amb només camps visibles
 Doc-->>A: Factura autoritzada sense motiu intern
end
Note over V,Doc: Validació sensible i filtratge de documents són DISSENY, no proves del PHP.
```

## 5. Traçabilitat

[UC-20b original](../06-fitxes-funcionals/uc-020b.md) · [UC-20 descompte](uc-020-aplicar-alumne-prisma.md) · [UC-36 documents](uc-036-generar-consultar-documents.md) · [UC-07 consulta](uc-007-consultar-factura-estat-document.md) · [UC-90 posterior original](../06-fitxes-funcionals/uc-090.md) · [LegacyCourseInvoicePayloadBuilder](../../sif/src/Service/LegacyCourseInvoicePayloadBuilder.php) · [Migració de camps fiscals](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql).


</details>
