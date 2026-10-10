# UC-05 · Rectificar una factura — fitxa i UML integrats

**Estat documental:** backend UC-005 reconciliat amb atomicitat, preview/confirm, idempotència, fiscalitat local fail-closed, receptor substitutiu, consum de decisió UC-74 persistida, mapper AEAT server-side per un únic desglossament, consumidor intranet segur i **encuat idempotent PDF/XML/QR**; **no s'acredita encara** el productor/classificador UC-74 genèric, els perfils AEAT complexos, el worker/renderitzador documental, la concurrència E2E ni preproducció. **Casos relacionats:** UC-01 (emissió del nou document), UC-26/71 (canvi de curs), UC-27/72 (baixa), UC-28 (devolució econòmica), UC-30 (anul·lació de registre), UC-31 (subsanació) i UC-74 (classificació de correcció fiscal).

## 1. Fitxa del cas d'ús

| Camp | Especificació de l'operació |
| --- | --- |
| Actor principal | Operador intern autenticat. Backend i proxy exigeixen HMAC/replay guard, rol explícit, sessió, same-origin i CSRF. El panell consumidor UC-005 ja existeix; el que continua pendent és el productor/classificador UC-74 que crea la decisió executable. |
| Disparador | Una factura emesa requereix una rectificació per un motiu justificat i classificat. |
| Precondicions implementades | Identificació de la factura original per `UUID_FACTURA` o `NUM_VISIBLE`; existència de l'original; import, motiu i mode vàlids. |
| Entrades específiques | `amount`/`import`, motiu i mode; bloc `fiscal` explícit quan l'original és subjecte a IVA; bloc `billing` només en `SUBSTITUCIO`; classificació upstream `source_uc=UC-74`, `decision=RECTIFICATION`, `reason_code`, `policy_version` i mode coherent; `expected_fingerprint` en confirmar. |
| Resultat | Nova factura amb sèrie `R`; retorn de `uuid_factura` i `num_visible` nous, `uuid_factura_rectificada` i `num_visible_rectificada` de l'original, i indicador de reutilització. |
| Límits | Emetre la rectificativa **no és** executar una devolució monetària, anul·lar un registre improcedent ni subsanar un registre fiscal. No confondre'ls en el diagrama. |

### 1.1. Flux existent verificat

1. `ManualRectificationService::issueByUuid()` o `issueByNumVisible()` valida que l'identificador no sigui buit i localitza la factura original mitjançant `ManualPaymentInvoiceRepository`.
2. Si l'original no existeix, retorna error i no inicia la creació de la rectificativa.
3. `ManualRectificationPayloadBuilder::forOriginalInvoice()` prepara el payload: sèrie `R`; tipus per defecte `R1`; receptor original o snapshot corregit només en `SUBSTITUCIO`; fiscalitat exempta preservada o bloc fiscal explícit quan hi ha IVA; línia i relació `RECTIFIES`.
4. El constructor genera una clau idempotent pròpia per referència o, si no n'hi ha, a partir de número original, mode, motiu i import.
5. `RectificationCommandService` fa preview/fingerprint i, en confirmar, `InvoiceService::issueInvoice()` crea o reutilitza la factura R; un reintent equivalent reutilitza el mateix UUID i queda auditat com `REUSED`.
6. En aquesta branca, `InvoiceService::issueInvoice()` accepta una fase `beforeCommit`; UC-005 hi bloqueja l'original `FOR UPDATE`, revalida el snapshot, executa `RectificationRepository::linkRectification()` i `markOriginalRectified()` abans del COMMIT.
7. El servei retorna identificadors de la rectificativa i de l'original.

### 1.2. Variants, errors i qüestions específiques

| Variant o risc | Dada comprovada / tractament documental |
| --- | --- |
| A1. Identificar per número visible | `issueByNumVisible()` busca la factura original per `NUM_VISIBLE` i reutilitza el mateix procés. |
| A2. Rectificació per diferències | Mode `DIFERENCIES`. La prova d'integració cobreix un exemple d'import `-40.00` i motiu `DEVOLUCIO_PARCIAL`. Això **no equival** a registrar una transferència de devolució. |
| A3. Rectificació per substitució | `SUBSTITUCIO` admet `billing` corregit, manté l'original immutable i el mapper AEAT genera `TipoRectificativa=S` + `ImporteRectificacion` des del snapshot original en el perfil simple suportat. |
| A4. Reintent exacte | La clau idempotent permet que `InvoiceService` reutilitzi la rectificativa. La inserció de `factura_rectificacio` evita duplicats amb `ON DUPLICATE KEY UPDATE MOTIU = MOTIU`. |
| E1. Original desconeguda | L'orquestrador rebutja la petició abans d'emetre. |
| E2. Import zero, motiu absent o mode invàlid | El constructor rebutja la petició. |
| **R1: atomicitat reforçada en branca** | UC-005 executa ara vincle i canvi d'estat dins el `beforeCommit` d'`InvoiceService`. La prova de rollback està escrita; falta evidència CI/MySQL verda i una prova de concurrència específica. |
| **R2: fiscalitat + AEAT fail-closed** | UC-74 aporta R1-R5; el caller no pot imposar `type` ni `aeat_fields`. El mapper recupera el snapshot oficial original, construeix S/I i el desglossament simple, i rebutja múltiples desglossaments, recàrrec o canvi de tipus no acreditat. |
| **R3: elecció de figura fiscal** | `FiscalCorrectionDecisionGuard` impedeix executar UC-005 sense una decisió `UC-74/RECTIFICATION` coherent. El classificador UC-74 que produeix aquesta decisió continua pendent i no pot ser substituït per dades enviades pel navegador. |

**Resultats persistits:** nova `factura` sèrie `R`, les seves `factura_linia`, `factura_registres`, entrada `fiscal_queue`, `fact_rels` d'origen i `factura_rectificacio`; actualització de l'estat de la factura original. **No** es crea un moviment `payment_transaction` per aquest servei.

**Proves localitzades / ampliades:** servei bàsic, aliases, atomicitat, fiscalitat, mapping AEAT des de snapshot original, canvi de snapshot entre preview/confirm, command, decisió UC-74+fingerprint, endpoint SIF, proxy intranet, permisos i protocol AEAT. La suite aïllada UC-005 està definida a `run-uc005-tests.php`; les noves execucions CI continuen pendents mentre GitHub Actions roman en cua.

### 1.8. Revisió: correcció fiscal ≠ moviment intern o extern de fons — PENDENT

UC-05 conserva factura i registre originals i emet la rectificativa; **això no crea per si mateix un `REFUND`, un traspàs entre inscripcions ni una nova entrada de caixa**. Quan la causa és un canvi de curs o una baixa, la decisió econòmica ha d'enllaçar la rectificativa a cadascun dels moviments **efectius** del saldo d'inscripció: transferència a destí, retorn real o creació de saldo. Un canvi només de receptor o concepte pot necessitar document fiscal, però no té per què alterar l'atribució econòmica. La coordinació i la recuperació entre l'emissió de la factura R, la relació fiscal i els moviments econòmics són pendents, sense suposar un únic commit existent.

[Revisió transversal de fons per inscripció](00-revisio-moviments-inscripcions.md).

### 1.3. Contrast de la pantalla «Consulta - Edita - Anul·la factura» i de les decisions del xat original

**R-PANTALLA — flux històric real, no adaptador SIF acreditat.** A `/alumnes/factura/` es cerca per DNI/NIE, correu, `FACTURA_RELACIONADA` o número; un clic a `.cns-informacio` obre el modal de factura. El llapis `.editar-apartat` permet canviar `rao`, `cif`, adreça, `concepte1`, `concepte2`, observacions i identificació; `.save-result` acaba en `guardarDadesFactura_Factures.php`; en el tall revisat el 2026-10-03 l'endpoint exigeix **POST**, sessió, same-origin/permís i `SifLegacyInvoiceMutationGuard`, abans de delegar a `guardarDadesFactura_Factures()` i a la mutació llegada. Aquesta edició directa és un comportament **antic** que s'ha de substituir per una acció amb motiu, snapshot de l'original i classificació fiscal; la pantalla SIF no pot presentar el mateix llapis com a modificació en lloc d'una factura emesa.

**R-ANUL — botó antic ambigu.** `.anula-factura` obre `mostrarModalAnulaFactura_Factures.php`; `.confirma-baixa` recull `id`, `A TORNAR`, `DATA DEVOLUCIO` i observacions i acaba en `anularFactura_Factures.php`; en el tall revisat el 2026-10-03 l'endpoint mutador exigeix **POST**, sessió, autorització i `SifLegacyInvoiceMutationGuard`. El procediment històric `anularFactura()` genera una nova fila de factura **R negativa** i altera resums econòmics d'inscripcions; el xat original confirma les sèries separades A i R i que el llegat feia rectificatives negatives. **El nom del botó «anul·lar» no determina la figura del SIF**: distingir correcció d'import/concepte/receptor (UC-05), baixa d'inscripció (UC-27/72), devolució (UC-28), anul·lació de registre improcedent (UC-30) i subsanació de registre (UC-31), sense disparar-los tots per defecte.

**R-RECEPTOR — dades fiscals canviades després d'emetre.** El xat confirma canvis de nom/CIF i expressa preferència per una rectificativa de valor zero o per substitució en aquests casos. Aquesta és la **necessitat de negoci comunicada**, no l'elecció fiscal validada de la modalitat: el classificador UC-74 ha de decidir tipus i dades que cal rectificar en funció del cas documentat abans d'invocar `ManualRectificationPayloadBuilder`. El constructor recupera el receptor original per defecte, però en `SUBSTITUCIO` ja accepta i congela un bloc `billing` corregit a la nova R; `DIFERENCIES` rebutja aquesta mutació. La decisió fiscal i el mapping AEAT continuen separats. No etiquetar «canvi de CIF resolt» sense una prova del payload final, relació amb original i document generat.

**R-DIFERÈNCIA — servei i imports.** El xat confirma canvis de curs successius, canvis d'import després de pagar, descomptes excepcionals que històricament només alteraven el preu final, i canvis de curs amb **el mateix import però concepte diferent**. El procediment objectiu ha de congelar el concepte antic/nou i l'import original, demanar motiu, distingir diferència positiva/negativa i valorar també la correcció de concepte encara que el total sigui idèntic. No inventar un CHARGE o REFUND pel simple fet de registrar una rectificativa. Si la factura inclou diversos participants, cal identificar línia/part afectada: el builder manual genèric d'una línia no és un classificador de delta de grup.

**R-CORRELACIÓ — atomicitat i reintent.** A la branca actual, emissió R, `factura_rectificacio`, estat de l'original i auditoria terminal comparteixen el mateix COMMIT. Si falla la fase abans del COMMIT, la nova R fa rollback. Un reintent equivalent usa fingerprint fiscal immutable i idempotència per retornar el mateix UUID R com `REUSED`, sense crear una segona rectificativa.

### 1.4. Proves d'acceptació específiques de la pantalla i els motius (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| RF-01 | Llapis antic canvia raó/CIF d'una factura SIF emesa | No UPDATE fiscal directe; acció nova amb motiu i classificació UC-74. |
| RF-02 | Canvi de receptor amb proposta de rectificativa a zero/substitució | Modalitat motivada i payload de receptor nou verificat, sense clonar el receptor erroni. |
| RF-03 | Curs diferent amb el mateix import | Revisar diferència de servei/concepte, no declarar «sense efecte» per comparar només totals. |
| RF-04 | Descompte excepcional posterior a factura | Import anterior, nou, motiu i línia afectada congelats; document corrector si correspongui. |
| RF-05 | Modal antic «A TORNAR» després de baixa però retorn encara no fet | Rectificació i decisió econòmica separades; cap REFUND per una data declarada. |
| RF-06 | Factura conjunta, baixa d'un participant | Rectificar només parts justificades, sense reconstruir la resta del document fiscal. |
| RF-07 | Error SQL en vincle/audit durant el commit UC-005 | Rollback complet de la nova R; original sense canvi i sense forat de cadena. |
| RF-08 | Clic al botó històric «anul·lar» | Classificar primer UC-05/30/31/27/28 segons fet real, no mapatge directe pel text del botó. |
### 1.9. Addenda de coherència de la font AEAT — 10/10/2026

**Reconciliació codi/documentació:** la transformació normalitzada a camps oficials AEAT ja resideix a `Prisma\\Sif\\Aeat\\FiscalMapper`, no al constructor manual. Aquest mapper construeix `TipoRectificativa`, `FacturasRectificadas`, `ImporteRectificacion` només en S, i `Desglose`; `RecordFactory` valida la coherència bàsica de S/I. El punt a corregir és **la decisió i el payload del negoci**, no una segona implementació dels camps XML.

En la branca `fix/aeat-rectification-immutable-origin-2026-10-10`, el builder compara el número i data amb l'alta AEAT immutable i, en S, obté `BaseRectificada` i `CuotaRectificada` d'aquella alta, no de les columnes mutables de la factura. Si discrepen, rebutja la petició. S'hi incorpora una prova pura builder → mapper → RecordFactory → XmlCodec per I i S, sense afirmar execució AEAT TEST.

**Límit documentat:** la frase anterior «normalized rectification lines are required» per originals amb múltiples desglossaments és una necessitat pendent, **no** suport actual: el builder rebutja aquests originals i genera una sola línia. També resten pendents la classificació obligatòria sense R1 implícit en tots els canals, els casos zero-total, i els E2E per pack/grups/USOC/devolució/canvi receptor.

Vegeu [contracte de negoci i AEAT vigent](../../documentacio/06-compliment-aeat/contracte-rectificatives-negoci-mapper-2026-10-10.md).

### 1.10. Addenda de continuació UC-005 — imports S i línies fiscals (10/10/2026)

**Estat: IMPLEMENTAT A BRANCA / PROVES AFEGIDES / RUNTIME PENDENT.**

- **F1 → R S opció 1:** `RectificationCommandService::prepare()` rebutja un total final negatiu quan la petició UC-005 està classificada com a `SUBSTITUCIO`. Això elimina el fals positiu del test que emetia `-121.00` com a final; l'exemple corregit emet `96.80` amb `BaseRectificada=100.00` i `CuotaRectificada=21.00`. Es manté bloquejat el total final zero i els perfils fiscals especials.
- **Origen amb diversos `DetalleDesglose`:** en aquesta PR, `ManualRectificationPayloadBuilder` accepta opcionalment `fiscal_lines[]` només amb alta AEAT original immutable, bloc `fiscal`, `reference` i classificació exacta per línia (exempt E1..E8 o gravat S1/S2); no accepta camps AEAT directes. El `NormalizedRectificationLinesBuilder` comprova precisió decimal i totals per línia i capçalera.
- **Persistència:** `factura_linia` ja permet diverses línies; el `FiscalMapper` central les agrupa al `Desglose`. S'afegeix un test d'integració MySQL per verificar factura R + 2 línies + registre fiscal amb 2 desglossaments.
- **Limitació important:** encara no hi ha traçabilitat específica de la línia rectificada per inscripció/participant, ni està acreditada la UI/consumidor d'aquest contracte. El camp agregat `IVA_REGIM=MIXED` requereix revisió de reportings, PDF i projeccions SQL per evitar interpretacions errònies de `IVA_PCT=0.00` de capçalera. No activar el perfil mixt en producció.

Vegeu [contracte canònic](../../documentacio/06-compliment-aeat/contracte-rectificatives-negoci-mapper-2026-10-10.md) i [PR #526](https://github.com/orgmeriemprismacat-del/verifactu/pull/526).

### 1.11. Addenda d'accés executable — CLI manual / classificació obligatòria (11/10/2026)

**Implementat a PR #526, sense validació de runtime:** els scripts CLI històrics de preview i emissió manual passen per `RectificationCliExecutionPolicy` abans d'obrir connexions; PRE/PROD queda rebutjat sense excepcions i l'emissió només es pot provar en DEV/TEST amb flag explícit desactivat per defecte. Es requereix tipus R1/R3/R4, motiu, mode i referència. L'ordre `--type` **no** substitueix la decisió validada UC-074.

**Pendent P0**: `ManualRectificationService` continua utilitzat pels fluxos PHP interns (entre ells USOC) i el builder monolínia encara manté R1 per defecte. La retirada transversal del fallback exigeix migrar aquests consumidors al mateix contracte UC-074, amb verificació d'aprovació i preservació de devolucions/ledger, no simplement afegir un R1 fix. Evitar declaracions de GO per qualsevol d'aquestes superfícies.

Vegeu [expedient CLI i bloquejos](../../documentacio/04-casos-us/UC-005/14-bloqueig-cli-sense-classificacio-2026-10-11.md).

## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Operador autoritzat" as Op
rectangle "SIF PrisMa" {
 usecase "UC-05\nRectificar una factura" as U5
 usecase "Localitzar factura original" as Find
 usecase "Preparar motiu, mode\ni import" as Build
 usecase "UC-01\nEmetre nova factura\nsèrie R" as U1
 usecase "Vincular rectificativa\ni marcar original" as Link
 usecase "UC-28\nRegistrar devolució\neconòmica" as Refund
 usecase "UC-74\nClassificar correcció fiscal" as Class
}
Op --> U5
U5 ..> Find : <<include>>
U5 ..> Build : <<include>>
U5 ..> U1 : <<include>>
U5 ..> Link : <<include>>
U5 ..> Class : <<include>> (objectiu pendent)
Op --> Refund
note bottom of Refund
 Acció econòmica separada:
 la rectificativa no transfereix diners
end note
@enduml
```

### Vista del cas d'ús a GitHub (Mermaid)

```mermaid
flowchart LR
  a_0["Operador autoritzat"]
  subgraph SIF_BOUNDARY["SIF PrisMa"]
    u_0(["UC-05<br/>Rectificar una factura"])
    u_1(["Localitzar factura original"])
    u_2(["Preparar motiu, mode<br/>i import"])
    u_3(["UC-01<br/>Emetre nova factura<br/>sèrie R"])
    u_4(["Vincular rectificativa<br/>i marcar original"])
    u_5(["UC-28<br/>Registrar devolució<br/>econòmica"])
    u_6(["UC-74<br/>Classificar correcció fiscal"])
  end
  a_0 --> u_0
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_0 -.->|include| u_3
  u_0 -.->|include| u_4
  u_0 -.->|include| u_6
  a_0 --> u_5
```

**Nota de traçabilitat:** UC-005 exigeix una decisió UC-74 persistida i vinculada per `correction_fingerprint` a la correcció exacta abans del confirm; **no** existeix encara el productor/classificador UC-74 genèric que genera aquesta decisió.

## 3. Subdiagrama UML de classes

```mermaid
classDiagram
direction LR
class ManualRectificationService {
 +issueByUuid(sifDb,uuidFactura,input) array
 +issueByNumVisible(sifDb,numVisible,input) array
 -issueForInvoice(sifDb,invoice,input) array
}
class ManualPaymentInvoiceRepository {
 +findByUuid(db,uuid,forUpdate) array
 +findByNumVisible(db,number,forUpdate) array
}
class ManualRectificationPayloadBuilder {
 +forOriginalInvoice(invoice,input) array
}
class InvoiceService {
 +issueInvoice(payload) array
}
class RectificationRepository {
 +linkRectification(db,uuidRectification,uuidOriginal,input) void
 +markOriginalRectified(db,uuidOriginal) void
}
class InvoiceRepository {
 +createInvoiceGraph(db,payload,seq,chainState) array
}
class FiscalSequenceRepository {
 +next(db,series,year) int
}
ManualRectificationService --> ManualPaymentInvoiceRepository : localitza original
ManualRectificationService --> ManualRectificationPayloadBuilder : payload sèrie R
ManualRectificationService --> InvoiceService : emet rectificativa
ManualRectificationService --> RectificationRepository : vincula / marca
InvoiceService --> InvoiceRepository : nova factura
InvoiceService --> FiscalSequenceRepository : numeració
```

El diagrama de classes general anterior és històric. La vista reconciliada vigent és [uc-005-classes-actual-final.md](uc-005-classes-actual-final.md), que inclou `RectificationCommandService`, `FiscalCorrectionDecisionGuard`, permisos i auditoria.

## 4. Diagrama de seqüència — rectificació manual actual

```mermaid
sequenceDiagram
autonumber
actor Op as Operador
participant UI as Canal autoritzat [pendent]
participant M as ManualRectificationService
participant IR as ManualPaymentInvoiceRepository
participant B as ManualRectificationPayloadBuilder
participant IS as InvoiceService
participant RR as RectificationRepository
participant DB as BD SIF
Op->>UI: Sol·licitar rectificació (original, motiu, mode, import)
Note over Op,UI: Classificació fiscal i permisos finals pendents
UI->>M: issueByUuid(db,uuidFactura,input)
M->>IR: findByUuid(db,uuidFactura)
IR->>DB: SELECT factura original
alt Original desconeguda
 IR-->>M: null
 M--xUI: Error de validació
else Original trobada
 IR-->>M: factura original
 M->>B: forOriginalInvoice(original,input)
 alt Import/motiu/mode invàlids
  B--xM: Error de validació
  M--xUI: Error
 else Payload sèrie R preparat
  B-->>M: payload
  M->>IS: issueInvoice(payload)
  IS->>DB: BEGIN, número R, nova factura, registre, cua
  IS->>DB: COMMIT emissió
  IS-->>M: UUID i número de la rectificativa
  Note over M,RR: No hi ha transacció conjunta de tot el cas al servei revisat
  M->>RR: linkRectification(db,nova,original,input)
  RR->>DB: INSERT factura_rectificacio
  M->>RR: markOriginalRectified(db,original)
  RR->>DB: UPDATE factura original a RECTIFIED
  RR-->>M: Finalitza actualització
  M-->>UI: UUID nou, UUID original, número nou
  UI-->>Op: Resultat
 end
end
```

### 4.1. Seqüència excepcional que cal resoldre al disseny

```mermaid
sequenceDiagram
autonumber
participant M as ManualRectificationService
participant IS as InvoiceService
participant RR as RectificationRepository
participant DB as BD SIF
M->>IS: issueInvoice(payload sèrie R)
IS->>DB: COMMIT nova factura i registre fiscal
IS-->>M: uuid_rectificativa
M->>RR: linkRectification(uuid_rectificativa, original)
alt Error en inserir relació
 RR--xM: Excepció
 Note over M,DB: Factura R ja emesa. Cal conciliació i recuperació explícita, no reescriure-la ni fingir rollback.
else Relació inserida
 RR->>DB: INSERT factura_rectificacio
 M->>RR: markOriginalRectified(original)
 alt Error actualitzant original
  RR--xM: Excepció
  Note over M,DB: Enllaç pot existir i estat original pot no haver canviat. Cal reconciliar.
 else Actualització correcta
  RR->>DB: UPDATE factura.ESTAT_FACTURA
 end
end
```

### 4.2. Seqüència de migració — editar receptor o anul·lar al llegat (OBJECTIU)

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as Consulta/Edita/Anul·la [adaptació pendent]
participant C as Classificador UC-74 [PENDENT]
participant R as ManualRectificationService [existent]
participant P as Registre REFUND/saldo [serveis separats]
participant H as Enllaç d'original/rectificativa
O->>UI: Corregir CIF/concepte/import o triar anul·lar
UI->>UI: Llegir factura immutable, cobrament real i participants
UI->>C: Identificar causa, receptor antic/nou, línies i modalitat
alt Correcció de factura classificada
 C->>R: Emetre rectificativa amb payload i motiu verificats
 R-->>UI: UUID_FACTURA_R (commit fiscal efectuat)
 UI->>H: Verificar vincle amb original i estat
 opt Falla vincle postemissió
  UI-->>O: Incidència, reintentar vincle, no segona factura R
 end
else Registre improcedent o a subsanar
 C-->>UI: Derivar UC-30/31 amb autorització separada
else Baixa o simple devolució econòmica
 C-->>UI: Tramitar UC-27/72 o UC-28 segons decisió
end
opt Existeix retorn efectivament executat
 UI->>P: Registrar REFUND amb referència real, una sola vegada
end
Note over UI,C: Aquest diagrama descriu l'orquestració pendent, no la pantalla actual ni una transacció distribuïda acreditada.
```
### 4.3. Variant: rectificativa negativa per diferència — emissió i efecte econòmic separats

**Abast:** representar una diferència negativa **quan UC-74 hagi determinat que la via i el tipus fiscal són adequats**. El nucli PHP admet `amount < 0` i les proves escrites fan servir `-40.00`; això no acredita la correcció legal de qualsevol modalitat, factura o IVA. L'import negatiu de la factura R **no és una prova de sortida de caixa**.

```plantuml
@startuml
left to right direction
actor "Operador autoritzat" as Op
actor "Responsable que valida la correcció" as Fiscal
actor "Operador de devolucions" as Cob
rectangle "SIF PrisMa" {
 usecase "UC-74\nClassificar correcció" as Class
 usecase "UC-05\nEmetre rectificativa\nnegativa" as Neg
 usecase "UC-01\nEmetre factura fiscal R" as Issue
 usecase "UC-28\nRegistrar devolució real\nsi s'ha executat" as Refund
}
Op --> Neg
Fiscal --> Class
Neg ..> Class : <<include>> [flux objectiu]
Neg ..> Issue : <<include>>
Cob --> Refund
note bottom of Refund
 Acció econòmica independent.
 No és efecte automàtic de la factura R.
end note
@enduml
```

### Vista del cas d'ús a GitHub (Mermaid)

```mermaid
flowchart LR
  a_0["Operador autoritzat"]
  a_1["Responsable que valida la correcció"]
  a_2["Operador de devolucions"]
  subgraph SIF_BOUNDARY["SIF PrisMa"]
    u_0(["UC-74<br/>Classificar correcció"])
    u_1(["UC-05<br/>Emetre rectificativa<br/>negativa"])
    u_2(["UC-01<br/>Emetre factura fiscal R"])
    u_3(["UC-28<br/>Registrar devolució real<br/>si s'ha executat"])
  end
  a_0 --> u_1
  a_1 --> u_0
  u_1 -.->|include| u_0
  u_1 -.->|include| u_2
  a_2 --> u_3
```

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant C as Classificador UC-74 [DISSENY]
participant M as ManualRectificationService [PHP]
participant B as ManualRectificationPayloadBuilder [PHP]
participant I as InvoiceService [PHP]
participant R as RectificationRepository [PHP]
participant DB as BD SIF
participant F as Retorn bancari/UC-28 [INDEPENDENT]
O->>C: Proposar correcció amb valor original i delta negatiu
C-->>O: Modalitat/motiu validats segons regla aprovada [PENDENT]
O->>M: issueByUuid(original, amount negatiu, reason, mode)
M->>B: forOriginalInvoice(original,input)
B-->>M: payload R, import negatiu i receptor original
M->>I: issueInvoice(payload)
I->>DB: BEGIN + INSERT factura R, registre i fiscal_queue
I->>DB: COMMIT emissió
I-->>M: uuid_rectificativa
M->>R: linkRectification(rectificativa,original,input)
R->>DB: INSERT factura_rectificacio [fora transacció d'emissió]
M->>R: markOriginalRectified(original)
R->>DB: UPDATE factura original
M-->>O: Resultat fiscal i UUID R, cap REFUND creat
opt Hi ha retorn bancari real i verificat en un altre moment
 O->>F: Tramitar UC-28 sobre el cobrament original i el retorn acreditat
end
Note over M,R: Si falla l'enllaç després del COMMIT, cal recuperar-lo per UUID R, no emetre un segon R.
```

### 4.4. Variant: rectificativa positiva per diferència — import a cobrar no és cobrament

**Abast:** el builder admet un `amount` numèric diferent de zero, també positiu, però les proves d'integració localitzades en aquest repositori mostren exemples negatius, **no una validació funcional/fiscal d'una rectificativa positiva en producció**. La classificació UC-74, tipus/IVA, import i receptor han de ser aprovats abans d'utilitzar aquest flux; una factura R positiva no crea `CHARGE`.

```plantuml
@startuml
left to right direction
actor "Operador autoritzat" as Op
actor "Responsable que valida la correcció" as Fiscal
actor "Procés/operador de cobrament" as Cob
rectangle "SIF PrisMa" {
 usecase "UC-74\nClassificar correcció" as Class
 usecase "UC-05\nEmetre rectificativa\npositiva" as Pos
 usecase "UC-01\nEmetre factura fiscal R" as Issue
 usecase "UC-02\nRegistrar cobrament posterior\nquan sigui real" as Pay
}
Op --> Pos
Fiscal --> Class
Pos ..> Class : <<include>> [flux objectiu]
Pos ..> Issue : <<include>>
Cob --> Pay
note bottom of Pay
 Acció posterior opcional segons ingrés real.
 No és part de l'emissió de la factura R.
end note
@enduml
```

### Vista del cas d'ús a GitHub (Mermaid)

```mermaid
flowchart LR
  a_0["Operador autoritzat"]
  a_1["Responsable que valida la correcció"]
  a_2["Procés/operador de cobrament"]
  subgraph SIF_BOUNDARY["SIF PrisMa"]
    u_0(["UC-74<br/>Classificar correcció"])
    u_1(["UC-05<br/>Emetre rectificativa<br/>positiva"])
    u_2(["UC-01<br/>Emetre factura fiscal R"])
    u_3(["UC-02<br/>Registrar cobrament posterior<br/>quan sigui real"])
  end
  a_0 --> u_1
  a_1 --> u_0
  u_1 -.->|include| u_0
  u_1 -.->|include| u_2
  a_2 --> u_3
```

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant C as Classificador UC-74 [DISSENY]
participant M as ManualRectificationService [PHP]
participant B as ManualRectificationPayloadBuilder [PHP]
participant I as InvoiceService [PHP]
participant R as RectificationRepository [PHP]
participant DB as BD SIF
participant P as PaymentService/UC-02 [INDEPENDENT]
O->>C: Proposar delta positiu sobre original emesa
alt Modalitat o import fiscal no aprovats
 C-->>O: Bloqueig, cap factura R ni CHARGE
else Correcció classificada [pendent d'implementar]
 C-->>O: Dades fiscals confirmades
 O->>M: issueByUuid(original, amount positiu, reason, mode)
 M->>B: forOriginalInvoice(original,input)
 B-->>M: payload R i import positiu
 M->>I: issueInvoice(payload)
 I->>DB: BEGIN + INSERT factura R i registre fiscal
 I->>DB: COMMIT emissió
 I-->>M: uuid_rectificativa
 M->>R: linkRectification(rectificativa,original,input)
 R->>DB: INSERT factura_rectificacio [fora transacció d'emissió]
 M->>R: markOriginalRectified(original)
 R->>DB: UPDATE original
 M-->>O: UUID R emesa, sense ingrés nou
 opt Arriba més tard cobrament confirmat i assignació validada
  O->>P: registerPayment() sobre document/obligació correcta
  P-->>O: UUID_PAYMENT confirmat després del COMMIT propi
 end
end
Note over C,P: Vinculació de cobrament a la rectificativa, regles de saldo i impostos requereixen validació del contracte de negoci.
```

### 4.5. Àlies d'entrada builder/persistència — CORREGIT EN BRANCA 2026-10-03

El builder accepta `reason`/`motiu` i `mode`/`mode_rectificacio`. En el tall anterior el repositori de relació llegia només les claus angleses. La branca `audit/uc-005-2026-10-03` normalitza ara els alias a `ManualRectificationService` **abans** de construir el payload i abans de cridar `RectificationRepository`.

S'ha afegit `ManualRectificationServiceTest::testPersistsCatalanAliasesInRectificationLink()` per exigir que `MOTIU`, `MODE_RECTIFICACIO` i `DETAILS` es persisteixin correctament amb els alias catalans.

| ID de prova | Entrada / risc | Resultat exigible |
| --- | --- | --- |
| RF-09 | `motiu` i `mode_rectificacio` sense `reason`/`mode` | **Cobert al codi de test; execució encara pendent d'evidència.** Un únic UUID R i relació íntegra. |
| RF-10 | Rectificativa negativa fiscalment aprovada i retorn encara no executat | Factura R i relació documentades, **cap** moviment `REFUND` fictici. |
| RF-11 | Rectificativa positiva fiscalment aprovada i pagament posterior | Un UUID R, cap `CHARGE` inicial; un ingrés efectiu posterior assignat sense nova factura. |
| RF-12 | Reintent equivalent després d'un primer èxit | Mateix fingerprint fiscal, mateix UUID R, `idempotency_reused=true` i traça `REUSED`. |
## 5. Decisions pendents per completar l'operació

1. Definir i implementar el criteri per escollir rectificativa, anul·lació de registre o subsanació a partir de la casuística real (UC-74/75/76).
2. **Implementat al backend:** unitat transaccional emissió R + vinculació + estat original + auditoria terminal; resta validar concurrència E2E i execució MySQL de la suite.
3. **Parcialment implementat:** mapper AEAT R1-R5 per un únic desglossament i perfil fiscal compatible; ampliar-lo només amb regles provades per múltiples desglossaments, recàrrec, ISP/no-subjecció o canvis de perfil.
4. Determinar si i quan hi ha un moviment econòmic separat (UC-28) i com s'enllaça amb la rectificativa.
5. **Implementat:** proxy/UI consumidora amb sessió, permís, same-origin, CSRF i HMAC, mantenint la classificació fiscal server-side. Pendent productor UC-74 i E2E.

## 6. Traçabilitat

[Catàleg UC-05](../04-estat-final/33-casos-us-sif.md) · [Fitxa base UC-05](../06-fitxes-funcionals/uc-005.md) · [ManualRectificationService](../../sif/src/Service/ManualRectificationService.php) · [ManualRectificationPayloadBuilder](../../sif/src/Service/ManualRectificationPayloadBuilder.php) · [RectificationRepository](../../sif/src/Repository/RectificationRepository.php) · [InvoiceService](../../sif/src/Service/InvoiceService.php) · [ManualRectificationServiceTest](../../sif/tests/Integration/ManualRectificationServiceTest.php) · [Diagrames generals](../04-estat-final/31-diagrames-classes-sif.md) · [Seqüències existents](../04-estat-final/32-diagrames-sequencia-sif.md).

**Límit:** la suite global anterior va arribar a 918 passats i 6 errors aliens a UC-005; la suite UC-005 aïllada actual continua en cua. El preflight de preproducció ja existeix, però encara no hi ha evidència d'haver-lo executat sobre `sif_pre`. La prova multiprocés de concurrència està implementada però encara no executada; tampoc hi ha evidència de preproducció ni enviament AEAT rectificatiu.


## 7. Artefactes detallats afegits el 2026-10-03

- [Inventari](uc-005-inventari-artefactes.md)
- [Cas d'ús ACTUAL/FINAL](uc-005-cas-us-actual-final.md)
- [Classes ACTUAL/FINAL](uc-005-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-005-sequencies-actual-final.md)
- [Activitats per pàgina/apartat](uc-005-activitats-pagines-actual-final.md)
- [Auditoria i traçabilitat](uc-005-auditoria-tracabilitat-2026-10-03.md)


## 8. Reconciliació vigent del backend i VERI*FACTU — 2026-10-03

Aquesta secció preval sobre els diagrames històrics d'aquest document quan hi hagi discrepància.

### Implementat

- `POST /api/factures/rectify.php` intern signat, amb protecció de replay i rol explícit.
- `RectificationCommandService::preview()/confirm()` amb fingerprint canònic i doble revalidació.
- `FOR UPDATE` de l'original i una sola transacció per R + vincle + estat original + audit terminal.
- Reintents idempotents `REUSED`.
- Fiscalitat local fail-closed i receptor corregit en `SUBSTITUCIO`.
- Guard de confiança: només una decisió `source_uc=UC-74`, `decision=RECTIFICATION` pot arribar al confirm.
- `RecordFactory` valida les regles AEAT bàsiques de rectificatives: R1-R5 exigeix S/I; S exigeix `ImporteRectificacion`; I el rebutja.
- Proves dedicades de servei, atomicitat, fiscalitat, command, permisos, guard i protocol AEAT.

### Pendent / bloquejant

1. Classificador UC-74 genèric executable amb regles fiscals aprovades.
2. **Parcial:** `AeatRectificationMapper` recupera el snapshot original i genera `FacturasRectificadas`, S/I, `ImporteRectificacion` quan S i un `Desglose` per un únic perfil compatible. Pendents múltiples desglossaments, recàrrec, ISP/no-subjecció i canvis de perfil.
3. **Implementat:** proxy intranet amb sessió/permís/same-origin/CSRF, client HMAC i modal preview/confirm; pendent només validació E2E/preproducció del canal.
4. Casos de correcció sense variació monetària: el builder manté bloqueig de total zero fins que el criteri fiscal ho defineixi.
5. Execució verda de la suite MySQL UC-005, prova de concurrència real, **worker/renderitzat documental** (els jobs ja s'encuen), execució del `preflight-rectification.php` sobre `sif_pre`, prova E2E i evidència AEAT.

Vegeu també [contrast AEAT de rectificatives](uc-005-aeat-rectificatives-contrast-2026-10-03.md).
