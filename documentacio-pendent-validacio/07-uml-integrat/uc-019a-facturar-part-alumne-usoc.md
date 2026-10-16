# UC-19a · Facturar la part de l'alumne USOC — fitxa i UML integrats

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-019a.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-019a/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-019a/README.md).

El handler USOC_ALUMNE rep notificació/snapshot validats, construeix emissió de la part alumne i relaciona l'expedient; l'import de l'entitat no es converteix en cobrament de l'alumne.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-019a classes · contrast parcial](../../documentacio/04-casos-us/UC-019a/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-019a/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-019a/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-019a sequencia · contrast parcial](../../documentacio/04-casos-us/UC-019a/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-019a/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-019a/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-019a activitats · contrast parcial](../../documentacio/04-casos-us/UC-019a/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-019a/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-019a/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

El handler USOC_ALUMNE rep notificació/snapshot validats, construeix emissió de la part alumne i relaciona l'expedient; l'import de l'entitat no es converteix en cobrament de l'alumne.

**Correspondència amb la fitxa:** `UC19A-FLOW-001`, `UC19A-COMP-001`, `UC19A-FISC-001`, `UC19A-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-019a.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-019a.** La part de l'alumne té obligació i traça pròpies. La regla comercial de 10 EUR no prova per si sola receptor fiscal, tractament ni factura de l'altra part.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-019a/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Abast:** factura i cobrament **únicament de la part de l'alumne** d'una inscripció USOC validada. UC-19 és la validació de la condició USOC; UC-19b factura la part de l'entitat; UC-13 coordina l'expedient conjunt. **No es registra un cobrament fictici de la part de l'entitat** en UC-19a.

**Estat documental:** nucli PHP de l'emissió alumne existent; adaptador web final, permisos, validació externa de la condició USOC i atribució quantitativa per inscripció pendents de verificar. No consta prova executada en aquesta revisió.

## 1. Fitxa del cas d'ús

| Camp | Condició específica comprovada o contracte objectiu |
| --- | --- |
| Actor | Alumne/pagador via ecommerce; Redsys notifica i worker SIF processa l'operació autoritzada. |
| Precondició en el builder/repositori | Inscripció amb `TIPUS_DESC=4` i `VALID_DESC=1`. La verificació de la documentació acreditativa i de la condició amb l'entitat és UC-19, **no** un efecte implícit d'aquests camps. |
| Entrada comercial | `inscription.ID`, curs/edició, receptor fiscal alumne, `IDPAG`, `student_amount > 0` i `entity_amount > 0` congelats en snapshot. |
| Intenció TPV | `SOURCE_TYPE=USOC_ALUMNE`; import esperat del TPV = part alumne, no suma de la part de l'entitat; `DS_ORDER`, divisa i terminal validats per UC-63/03. |
| Factura alumne | `LegacyUsocInvoicePayloadBuilder::buildStudentPayload()`: línia `source_type=INSCRIPCIO` i `source_id` de la inscripció; `discount_origin=USOC` quan hi ha descompte, receptor fiscal de l'alumne; `visible_alumne=1` en la relació. |
| Pagament | Un `payment_transaction CHARGE` Redsys corresponent **només** a l'import alumne, inserit al nucli `InvoiceService::issueInvoice(payload amb payment)`. |
| Resultat del handler | `uuid_factura`, eventual `uuid_payment` i `entity_invoice_pending` amb `student_invoice_uuid`, import de l'entitat, `idpag` i `requires_explicit_billing=true`. **Aquest retorn no significa que s'hagi emès la factura de l'entitat.** |
| Destí econòmic | Una atribució de la part alumne a la inscripció quan s'ha confirmat el CHARGE; la futura part entitat exigeix **un altre** cobrament confirmat o tractament econòmic validat, no una duplicació d'aquest moviment. |

### 1.1. Flux principal del codi i canal objectiu

1. Ecommerce valida comercialment l'operació, dret USOC, receptor i imports de cada finançador; crea intenció de Redsys UC-63 amb `USOC_ALUMNE` i snapshot incloent `usoc.entity_amount`. **L'autorització real de la condició USOC i les regles comercials són passos del canal, no acreditats pel servei emissor.**
2. Redsys envia callback signat; UC-03 valida intenció, import/divisa/terminal i encua job autoritzat. La recepció HTTP no genera factura.
3. El worker selecciona `RedsysUsocInvoiceService::issueFromIntentSnapshot()`, que rebutja `entity_amount` absent/no positiu i delega el payload alumne a `LegacyUsocInvoicePayloadBuilder::buildStudentPayload()`.
4. El constructor verifica `TIPUS_DESC=4`, `VALID_DESC=1`, identifica inscripció i curs, i prepara la línia fiscal de la part alumne amb el descompte USOC congelat.
5. `RedsysInvoicePayloadBuilder::buildFromValidatedNotification()` exigeix notificació `VALIDATED`, incorpora import Redsys de l'alumne, `DS_ORDER`/`IDPAG`, clau idempotent pròpia del cobrament i relacions.
6. `InvoiceService::issueInvoice()` crea/reutilitza factura, registre fiscal, cua AEAT i **pagament inicial només de l'alumne**. `RedsysUsocInvoiceService` retorna la referència `entity_invoice_pending` que permet iniciar **UC-19b com una acció posterior**.
7. Quan s'implementi el registre monetari per inscripció, s'haurà de vincular el CHARGE de l'alumne a `ID_INSC` i a la part de finançament d'alumne. No s'hi han d'afegir diners de l'entitat fins al seu cobrament real.

### 1.2. Alternatives i riscos

| Escenari | Tractament |
| --- | --- |
| `TIPUS_DESC` o `VALID_DESC` no coincideixen | Constructor/repo USOC rebutgen la ruta. |
| Import alumne validat però import entitat absent | Handler rebutja la preparació del snapshot USOC; no improvisa la part entitat. |
| Denegació o callback contradictori | UC-03/51, cap factura ni CHARGE nou per aquesta petició denegada. |
| Callback duplicat o worker reexecutat | Idempotència de factura/pagament; les atribucions futures també han de ser idempotents, una per import/origen. |
| Alumne pagat i entitat encara no facturada | Expedient UC-13 parcial amb `entity_invoice_pending`; no marcar entitat com a cobrada. |
| Pagament de l'entitat parcial o posterior | No afecta la titularitat del CHARGE alumne; procés diferent sobre factura entitat. |
| Modificació de curs o baixa USOC | UC-71/72 ha de comparar **dos receptors i dues factures** abans de decidir retorn, saldo i rectificació. |
| Dades del receptor fiscal o descompte canvien després de l'emissió | No reescriure el payload fiscal emès; tramitar correcció classificada (UC-05/30/31 segons el cas). |

**Proves existents al repositori, no executades aquí:** `RedsysUsocInvoiceServiceTest`; la prova del handler no equival a la verificació de tot l'expedient alumne+entitat.

### 1.3. Validació d'afiliació i variants de preu de l'alumne — contrast amb el xat original

En el circuit descrit, seleccionar «Afiliat USOC» marca `TIPUS_DESC=4`, però l'afiliació queda **pendent de validació manual** (`VALID_DESC=0`) fins que gestió confirma la condició amb USOC. Només aleshores es pot aplicar el descompte i preparar aquesta factura amb `VALID_DESC=1`; si l'afiliació no consta, la compra s'ha de recalcular sense descompte **abans** d'emetre. El builder actual valida el flag d'entrada, però no consulta USOC ni acredita els justificants per si mateix.

En el cas habitual recuperat, l'alumne fa un pagament inicial de **10 €**; no deduir que totes les factures d'alumne USOC són de 10 €, ja que l'import, el descompte i la part d'entitat han de venir del snapshot de l'operació i de les regles vigents. La variant «Altres: Curs gratuït USOC» pot fer servir `anticipi-preu-usoc`: **la ruta actual exigeix import positiu de l'alumne i de l'entitat, de manera que no prova cap camí amb part d'alumne 0**. Si el cas especial implica 0 €, cal decidir el seu contracte propi abans d'emetre; no fabricar un moviment CHARGE per fer-lo encaixar a UC-19a.

**Proves addicionals, no executades:** alumne amb TIPUS_DESC=4 i VALID_DESC=0 bloquejat abans de facturar; afiliació denegada i recalculada abans de l'emissió; import habitual de 10 € llegit del snapshot, no imposat al builder; callback Redsys per una part alumne confirmada que no marca com a cobrada la part de l'entitat; circuit «curs gratuït USOC» explícitament desviat a revisió si l'import alumne és zero.
## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Alumne/pagador" as A
actor "Redsys" as R
actor "Worker SIF" as W
rectangle "SIF USOC · part alumne" {
 usecase "UC-19a\nFacturar part alumne" as Student
 usecase "UC-19\nValidar condició USOC" as Check
 usecase "UC-63\nCrear intenció Redsys" as Intent
 usecase "UC-03\nProcessar cobrament" as Callback
 usecase "UC-01\nFactura i pagament alumne" as Invoice
 usecase "UC-19b\nFacturar part entitat\nposterior" as Entity
}
A --> Student
R --> Callback
W --> Callback
Student ..> Check : <<include>> (precondició funcional)
Student ..> Intent : <<include>>
Callback ..> Invoice : <<include>> (només autoritzat)
W --> Entity
note bottom of Entity
 UC-19b no registra automàticament
 el cobrament de l'entitat.
end note
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Alumne/pagador"]
  actor_1["Redsys"]
  actor_2["Worker SIF"]
  subgraph SIF_BOX["SIF USOC · part alumne"]
    uc_0(["UC-19a<br/>Facturar part alumne"])
    uc_1(["UC-19<br/>Validar condició USOC"])
    uc_2(["UC-63<br/>Crear intenció Redsys"])
    uc_3(["UC-03<br/>Processar cobrament"])
    uc_4(["UC-01<br/>Factura i pagament alumne"])
    uc_5(["UC-19b<br/>Facturar part entitat<br/>posterior"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_3
  actor_2 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_3 -.->|include| uc_4
  actor_2 --> uc_5
```

## 3. Subdiagrama de classes executable

```mermaid
classDiagram
direction LR
class RedsysUsocInvoiceService {
 +sourceType() string
 +issueFromIntentSnapshot(db,dsOrder,snapshot) array
 +issueStudentFromValidatedNotification(sifDb,legacyDb,dsOrder,usocAmount) array
}
class RedsysIntentHandler {
 <<interface>>
 +sourceType() string
 +issueFromIntentSnapshot(db,dsOrder,snapshot) array
}
class LegacyUsocSnapshotRepository {
 +loadByIdpag(legacyDb,idpag,studentAmount,entityAmount) array
}
class LegacyUsocInvoicePayloadBuilder {
 +buildStudentPayload(snapshot) array
}
class RedsysInvoicePayloadBuilder {
 +buildFromValidatedNotification(db,dsOrder,payload) array
}
class RedsysNotificationRepository {
 +findByDsOrder(db,dsOrder) array
}
class InvoiceService {
 +issueInvoice(payload) array
}
RedsysUsocInvoiceService ..|> RedsysIntentHandler
RedsysUsocInvoiceService --> LegacyUsocSnapshotRepository : ruta legacy alternativa
RedsysUsocInvoiceService --> LegacyUsocInvoicePayloadBuilder : factura de l'alumne
RedsysUsocInvoiceService --> RedsysInvoicePayloadBuilder : CHARGE validat
RedsysUsocInvoiceService --> RedsysNotificationRepository : consulta validada
RedsysUsocInvoiceService --> InvoiceService : emissió i cobrament alumne
```

## 4. Seqüència UC-19a — pagament de l'alumne

```mermaid
sequenceDiagram
autonumber
actor A as Alumne
participant Web as Ecommerce [adaptador pendent]
participant Intent as RedsysPaymentIntentService
participant Bank as Redsys
participant Queue as Callback i cua [UC-03]
participant Worker as RedsysCallbackWorker
participant S as RedsysUsocInvoiceService
participant B as LegacyUsocInvoicePayloadBuilder
participant R as RedsysInvoicePayloadBuilder
participant I as InvoiceService
participant Funds as Ledger d'inscripció [PROPOSTA]
A->>Web: Confirmar part alumne i condició USOC
Web->>Intent: create(USOC_ALUMNE, student_amount, snapshot amb entity_amount)
Intent-->>Web: UUID_INTENT
Web->>Bank: TPV només de la part alumne
Bank->>Queue: Callback signat i validat [UC-03]
Worker->>Queue: claimNext() job autoritzat
Worker->>S: issueFromIntentSnapshot(db,dsOrder,snapshot)
S->>S: Comprovar entity_amount > 0
S->>B: buildStudentPayload(snapshot)
B->>B: Comprovar TIPUS_DESC=4 i VALID_DESC=1
B-->>S: Factura alumne amb línia USOC
S->>R: buildFromValidatedNotification()
R-->>S: Payload amb CHARGE alumne
S->>I: issueInvoice(payload)
I-->>S: UUID_FACTURA_ALUMNE i UUID_PAYMENT_ALUMNE
S-->>Worker: entity_invoice_pending i resultats alumne
opt Atribució per inscripció [NO IMPLEMENTADA]
 Worker->>Funds: append(EXTERNAL→ID_INSC, student_amount, UUID_PAYMENT_ALUMNE)
end
Note over S,Funds: Cap CHARGE d'entitat en UC-19a, UC-19b és posterior
```

## 5. Traçabilitat

[Fitxa anterior UC-19a](../06-fitxes-funcionals/uc-019a.md) · [UC-13 expedient USOC](uc-013-orquestrar-doble-facturacio-usoc.md) · [UC-19b entitat](../06-fitxes-funcionals/uc-019b.md) · [UC-03 callback](uc-003-processar-cobrament-redsys-asincron.md) · [UC-63 intenció](uc-063-crear-intencio-redsys.md) · [Revisió del ledger](00-revisio-moviments-inscripcions.md) · [RedsysUsocInvoiceService](../../sif/src/Service/RedsysUsocInvoiceService.php) · [LegacyUsocInvoicePayloadBuilder](../../sif/src/Service/LegacyUsocInvoicePayloadBuilder.php) · [RedsysUsocInvoiceServiceTest](../../sif/tests/Integration/RedsysUsocInvoiceServiceTest.php).


</details>
