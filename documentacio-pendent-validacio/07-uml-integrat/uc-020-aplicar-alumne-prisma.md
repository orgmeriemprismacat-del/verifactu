# UC-20 · Aplicar el descompte «Alumne PrisMa» — UML integrat ACTUAL / FINAL

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-020.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-020/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-020/README.md).

La policy avalua historial d'Alumne PrisMa; el checkout prepara oferta i intenció amb preu autoritatiu; els canvis de tarifa/fallback necessiten conservar versió i estat de validació; les PR de denegació no s'incorporen per citar-les.

**Frontera funcional:** Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-020 classes · contrast parcial](../../documentacio/04-casos-us/UC-020/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-020 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-020/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-020 activitats · contrast parcial](../../documentacio/04-casos-us/UC-020/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

La policy avalua historial d'Alumne PrisMa; el checkout prepara oferta i intenció amb preu autoritatiu; els canvis de tarifa/fallback necessiten conservar versió i estat de validació; les PR de denegació no s'incorporen per citar-les.

**Correspondència amb la fitxa:** `UC20-FLOW-001`, `UC20-FISC-001`, `UC20-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-020.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-020.** Elegibilitat Alumne PrisMa i oferta congelada són anteriors al cobrament. El fallback després de denegar un altre descompte té PR oberta i no es pot donar per integrat.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-020/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Revisió específica:** 03/10/2026  
**Estat:** `AUDIT_CLOSED_REVALIDATED`; tall AP implementat i integrat al checkout de targeta, amb migracions transversals pendents.  
**Abast:** elegibilitat, selecció de tarifa, alta web, alternativa després de denegació d'un altre descompte, canvi de curs, confirmació/pagament actiu i transport posterior del snapshot al SIF.  
**No acredita:** desplegament productiu ni E2E real de navegador/preproducció. Les proves automatitzades només es consideren verificades quan hi ha execució CI/evidència citada.

## 0. Llegenda

- **ACTUAL**: component o comportament identificat al codi llegat/SIF actual.
- **IMPLEMENTAT SIF**: classe/taula existent al SIF, però no implica integració UC-20.
- **DDL**: estructura definida per migració, sense servei runtime acreditat.
- **DISSENY / FINAL**: responsabilitat objectiu encara no acreditada en runtime.
- **HISTÒRIC / SUPERAT**: fotografia anterior conservada per traçabilitat però que no descriu el runtime vigent.
- **PENDENT MIGRACIÓ/ROLLOUT**: integració transversal o verificació d'entorn encara no completada.

## 1. Resum funcional

UC-20 no és «calcular un percentatge». El codi ACTUAL tracta Alumne PrisMa com una **tarifa final configurada** a `descomptes.PREU` per `TIPUS=1`.

La política llegada no és única:

1. **Web d'inscripció vigent**: historial per DNI amb pagament positiu, curs regal o `GENERAT=1`; exclou D/M. La branca històrica de factura relacionada s'ha eliminat amb UC020-98.
2. **Denegació d'un altre descompte a intranet**: semblant però sense `GENERAT=1` i sense excloure la inscripció actual.
3. **Canvi de curs**: pagament/regal, exclou la mateixa inscripció i limita antecedents a la data de la inscripció original.

El tall AP vigent encapsula la compatibilitat pública en `ALUMNE_PRISMA_WEB_LEGACY_V2`, exclou la matrícula actual i l'historial posterior a `DATA_INSC`, persisteix una operació `BILLABLE` abans de crear la intenció Redsys i manté el callback independent de la reavaluació d'elegibilitat. `PaymentLinkService` ja blinda classificació/estat pagable, però la unificació completa d'alta/preview/intranet/P03/P04 sobre oferta SIF nativa continua com a migració.

## 2. Decisions compartides ja acordades amb UC-116

- La revisió dels justificants documentals és **manual de Secretaria**.
- Mentre la revisió documental és pendent, **no s'ha d'habilitar el pagament**.
- Si el dret original es denega, **es conserva la mateixa inscripció**.
- Després de la denegació:
  - si la persona és elegible a Alumne PrisMa → nova oferta AP;
  - si no → tarifa ordinària.
- La denegació no genera per si sola un cobrament.
- Una factura ja emesa no es reescriu: qualsevol ajust es classifica en el cas fiscal/econòmic corresponent.

## 3. Cas d'ús — ACTUAL i FINAL

```plantuml
@startuml
left to right direction
actor "Persona" as P
actor "Secretaria" as S
actor "Gestió" as G

rectangle "UC-20 · ACTUAL" {
  usecase "Consultar preu
al formulari" as A1
  usecase "Comprovar historial
per DNI" as A2
  usecase "Registrar TIPUS_DESC,
VALID_DESC i A_PAGAR" as A3
  usecase "Aplicar AP després
d'una denegació" as A4
  usecase "Recalcular AP en
canvi de curs" as A5
}
P --> A1
A1 ..> A2 : include
P --> A3
S --> A4
G --> A5

rectangle "UC-20 · FINAL" {
  usecase "Avaluar política AP
versionada" as F1
  usecase "Persistir decisió
de descompte" as F2
  usecase "Congelar operació
comercial" as F3
  usecase "Habilitar oferta
pagable" as F4
}
P --> F1
S --> F1
G --> F1
F1 ..> F2 : include
F2 ..> F3 : include
F3 ..> F4 : si és pagable
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Alumne"]
  actor_1["Ecommerce/intranet"]
  actor_2["Gestió autoritzada"]
  subgraph SIF_BOX["Descomptes · PrisMa"]
    uc_0(["UC-20<br/>Aplicar Alumne PrisMa"])
    uc_1(["Verificar dret segons regla"])
    uc_2(["Calcular preu i snapshot"])
    uc_3(["UC-14<br/>Compra i factura posterior"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_0
  actor_2 --> uc_1
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  actor_0 --> uc_3
```



## 4. Diagrama de components ACTUAL

```mermaid
flowchart LR
    PD[PaginaDescomptes<br/>PHP ACTUAL]
    IC[InscripcioCurs<br/>PHP ACTUAL]
    JS[mostrarInscripcions.min.js<br/>JS ACTUAL]
    CP[ajax/calcularPreu.php<br/>endpoint ACTUAL]
    AP[inc/buscarAlumnePrisMa.php<br/>script ACTUAL]
    EI[ajax/enviarInscripcio.php<br/>endpoint ACTUAL]
    IN[Intranet<br/>PHP ACTUAL]
    PA[PagamentCursAutomatic<br/>PHP ACTUAL]
    DB[(BD web llegada)]

    PD --> DB
    IC --> JS
    JS --> CP
    CP --> AP
    CP --> DB
    AP --> DB
    JS --> EI
    EI --> DB
    IN --> DB
    PA --> DB
```

### 4.1. Responsabilitats ACTUALS

| Peça | Responsabilitat observada |
| --- | --- |
| `PaginaDescomptes` | Text públic i taula orientativa de preus/descomptes. |
| `mostrarInscripcions.min.js` | Estat de formulari, múltiples AJAX, `preuInscripcio`, `tipusPreuAplicat`, promocions i confirmació. |
| `calcularPreu.php` | Selecció de descompte candidat per tarifa/curs/mes/checks. |
| `buscarAlumnePrisMa.php` | Consulta historial AP per DNI al flux web. |
| `enviarInscripcio.php` | Inserció llegada amb `TIPUS_DESC`, `VALID_DESC`, `A_PAGAR`; rep import/tipus del navegador. |
| `Intranet` | Validació manual, alternativa AP després de denegació i càlcul en canvi de curs. |
| `PagamentCursAutomatic` | Confirmació/pagament de les rutes actives; interpreta `VALID_DESC`. |

## 5. Diagrama de classes ACTUAL

Els endpoints/scripts procedimentals no es representen com classes inventades.

```mermaid
classDiagram
direction LR

class PaginaDescomptes {
  <<PHP ACTUAL>>
  +mostrarPagina()
  -__getSection(type)
  -calcTableDesc(type)
  -__getIdPreu(hores)
  -__getPreuDescompte(idPreu,type)
}

class InscripcioCurs {
  <<PHP ACTUAL>>
  +mostrar()
}

class Intranet {
  <<PHP ACTUAL>>
  +sendMsgValidatCurosDescomptes(idInsc,verificat)
  +buscarPreuAPagar_modalCanviCurs(...)
}

class PagamentCursAutomatic {
  <<PHP ACTUAL>>
  +mostrarPaginaConfirmacio()
  +mostrar()
  -__mostrarPagamentTargeta()
  -__mostrarPagamentTransferencia()
}

class WebDatabase {
  <<BD llegada>>
  inscripcions
  curs
  preu
  descomptes
}

PaginaDescomptes --> WebDatabase
InscripcioCurs --> WebDatabase
Intranet --> WebDatabase
PagamentCursAutomatic --> WebDatabase
```

## 6. Diagrama de classes FINAL / SIF

```mermaid
classDiagram
direction LR

class PrismaStudentDiscountPolicy {
  <<PHP IMPLEMENTAT_COMPATIBILITAT>>
  +evaluate(history) Decision
}

class LegacyPrismaStudentHistoryRepository {
  <<PHP IMPLEMENTAT>>
  +findByDocument(legacyDb,document) array
}

class CourseIntentSnapshotValidator {
  <<PHP IMPLEMENTAT>>
  +validate(input) void
}

class PrismaStudentCourseCheckoutService {
  <<PHP IMPLEMENTAT_NUCLI>>
  +checkout(sifDb,legacyDb,input,trustedPriceSnapshot) array
}

class CommercialOfferService {
  <<PHP IMPLEMENTAT EN AQUESTA BRANCA>>
  +createOrReuse(input) array
}

class CommercialOperationRepository {
  <<PHP IMPLEMENTAT EN AQUESTA BRANCA>>
  +findByIdempotencyKey(db,key,forUpdate) array
  +findByUuid(db,uuid,forUpdate) array
  +insert(db,operation) array
  +linkIntent(db,uuidOperation,uuidIntent,expectedCurrentIntent)
}

class DiscountValidationRepository {
  <<PHP IMPLEMENTAT EN AQUESTA BRANCA>>
  +findByIdempotencyKey(db,key,forUpdate) array
  +insert(db,validation) array
}

class PaymentLinkService {
  <<PHP IMPLEMENTAT EN AQUESTA BRANCA>>
  +issue(input) array
  +resolve(token,accessedAt) array
  +revoke(uuid,reason,actor,replacement,at) array
}

class PaymentLinkRepository {
  <<PHP IMPLEMENTAT EN AQUESTA BRANCA>>
  +findByUuid(db,uuid,forUpdate) array
  +findByTokenHash(db,hash,forUpdate) array
  +insert(db,link) array
  +revoke(db,uuid,at,actor,reason,replacement) bool
}

class OperationalEventRepository {
  <<PHP IMPLEMENTAT>>
  +append(db,event) string
}

class RedsysPaymentIntentService {
  <<PHP IMPLEMENTAT>>
  +create(db,input) array
}

class RedsysCourseInvoiceService {
  <<PHP IMPLEMENTAT>>
  +issueFromIntentSnapshot(db,dsOrder,snapshot) array
}

class LegacyCourseInvoicePayloadBuilder {
  <<PHP IMPLEMENTAT>>
  +build(snapshot) array
}

class commercial_operation {
  <<DDL>>
  UUID_OPERATION
  IDEMPOTENCY_KEY
  GROSS_AMOUNT
  DISCOUNT_AMOUNT
  NET_AMOUNT
  PRICE_SNAPSHOT_JSON
  UUID_INTENT
  STATUS
}

class discount_validation {
  <<DDL>>
  UUID_VALIDATION
  UUID_OPERATION
  DISCOUNT_TYPE
  SUBJECT_PARTY_KEY
  STATUS
  RULE_VERSION
  RULE_SNAPSHOT_JSON
  RESULT_DISCOUNT_AMOUNT
}

class payment_link {
  <<DDL>>
  UUID_PAYMENT_LINK
  UUID_OPERATION
  TOKEN_HASH
  STATUS
  EXPECTED_AMOUNT
  EXPIRES_AT
}

PrismaStudentDiscountPolicy --> CommercialOfferService : migració oferta SIF nativa [PENDENT MIGRACIÓ]
CommercialOfferService --> CommercialOperationRepository
CommercialOfferService --> DiscountValidationRepository
CommercialOfferService --> OperationalEventRepository
CommercialOperationRepository --> commercial_operation
DiscountValidationRepository --> discount_validation
PaymentLinkService --> CommercialOperationRepository
PaymentLinkService --> PaymentLinkRepository
PaymentLinkRepository --> payment_link
CommercialOperationRepository ..> RedsysPaymentIntentService : link UUID_INTENT [ORQUESTRACIÓ PENDENT]
RedsysCourseInvoiceService --> LegacyCourseInvoicePayloadBuilder
PrismaStudentCourseCheckoutService --> LegacyPrismaStudentHistoryRepository
PrismaStudentCourseCheckoutService --> PrismaStudentDiscountPolicy
PrismaStudentCourseCheckoutService --> RedsysPaymentIntentService
RedsysPaymentIntentService --> CourseIntentSnapshotValidator : SOURCE_TYPE=CURS
```

**Estat runtime reconciliat (04/10/2026):** el nucli SIF i el pont `pay-prisma-cat-canvis-verifactu` implementen `SifRedsysCourseIntentClient` → `/api/redsys/course-intent.php` → `PrismaStudentCourseCheckoutService`, però la carpeta pay és una **candidata** segons `codi-drive/README.md`. `web-actual/pagina_efectuar_pagament_automatic.php` encara construeix Redsys directament. Per tant, el pont està IMPLEMENTAT però el seu desplegament/cutover és **NO VERIFICAT**. L'alta AP llegada sí queda hardenitzada a la branca UC-020.

## 7. Seqüència ACTUAL — web d'inscripció

```mermaid
sequenceDiagram
    autonumber
    actor P as Persona
    participant JS as mostrarInscripcions.min.js
    participant CP as calcularPreu.php
    participant AP as buscarAlumnePrisMa.php
    participant DB as BD web
    participant EI as enviarInscripcio.php

    P->>JS: DNI/passaport, edició, checks
    JS->>CP: GET codi, hores, idPreu, edició, document, checks
    CP->>DB: SELECT descomptes vigents
    DB-->>CP: candidats ordenats per TIPUS

    opt candidat TIPUS=1
        CP->>AP: include
        AP->>DB: SELECT historial per DNI
        DB-->>AP: coincidències
        AP-->>CP: alumnePrisma true/false
    end

    alt AP seleccionat
        CP-->>JS: 1 | PREU | missatges
    else altre/cap descompte
        CP-->>JS: TIPUS | PREU | missatges
    end

    JS->>JS: tipusPreuAplicat + preuInscripcio
    P->>JS: confirmar
    JS->>EI: GET dades + tipusDescompte + preuDescompte + tipusCurs + promoció
    EI->>DB: derivar TIPUS_CURS servidor des d'informacio
    alt TIPUS_DESC=1
        EI->>DB: rellegir historial AP + tarifa base/AP vigent
        EI->>EI: rebutjar AP+promoció / tarifa absent o ambigua
        EI->>EI: substituir import client per tarifa servidor
    end
    EI->>DB: INSERT inscripcions amb A_PAGAR autoritatiu per AP
```

### 7.1. Mancances ACTUALS d'aquest flux

- Import i tipus candidats arriben des del navegador; **per AP, l'import persistit ja no és autoritatiu del client** perquè `enviarInscripcio.php` rellegeix i conserva la tarifa servidor fins a l'INSERT.
- No hi ha encara una identitat d'oferta SIF persistent entre càlcul i confirmació.
- Peticions AJAX de preu poden quedar en vol simultàniament.
- Una resposta antiga pot sobreescriure globals nous.
- Codis promocionals modifiquen `preuInscripcio` sense garantir que `tipusPreuAplicat` canviï al mateix origen.
- La confirmació no espera explícitament l'últim càlcul comercial.

## 8. Seqüència ACTUAL — denegació d'un altre descompte → Alumne PrisMa

```mermaid
sequenceDiagram
    autonumber
    actor S as Secretaria
    participant JS as alumnes-validar-descomptes.js
    participant EP as sendMsgValidatCurosDescomptes.php
    participant I as Intranet
    participant DB as BD web
    participant Mail as MailSMTPComvive

    S->>JS: NO + ENVIA
    JS->>JS: generar requestId + llegir CSRF
    JS->>EP: POST idInsc, verificat=0, csrfToken, requestId
    EP->>EP: validar sessió + permís + CSRF + requestId
    EP->>I: sendMsgValidatCurosDescomptes(idInsc,0)
    I->>DB: llegir inscripció/preus
    I->>DB: buscar tarifa AP
    I->>DB: cnsAlumnePrisMa(DNI)

    alt elegible AP
        I->>DB: UPDATE TIPUS_DESC=1, VALID_DESC=2, A_PAGAR=preuAP
    else no elegible
        I->>DB: UPDATE TIPUS_DESC=0, VALID_DESC=2, A_PAGAR=preuNormal
    end

    I->>Mail: intentar correu Secretaria
    I->>Mail: intentar correu persona
    I-->>EP: OK
    EP-->>JS: text HTML
```

### 8.1. Interpretació

`VALID_DESC=2` descriu la denegació original, però queda reutilitzat després que la nova oferta AP ja s'ha calculat. Això provoca comportaments diferents en pagament/confirmació.

## 9. Seqüència ACTUAL — canvi de curs

```mermaid
sequenceDiagram
    autonumber
    actor G as Gestió
    participant I as Intranet
    participant DB as BD web

    G->>I: recalcular nou curs/edició
    I->>DB: llegir data inscripció i DNI

    alt Carnet Jove marcat
        I->>I: prioritzar regla Carnet Jove
    else
        I->>DB: buscar antecedent pagat/regal
        Note over I,DB: ID != actual i DATA_INSC <= data original
        DB-->>I: esExalumne true/false
    end

    I->>DB: obtenir ID_PREU nou curs

    alt promoció/descompte anterior aplicable
        I->>DB: recuperar tarifa corresponent
    else exalumne
        I->>DB: buscarPreuDescompte(ID_PREU,TIPUS=1)
    else nou alumne
        I->>DB: buscarPreuCar(ID_PREU)
    end

    I-->>G: preu recalculat
```

## 10. Seqüència FINAL — oferta comercial fins a intenció Redsys

```mermaid
sequenceDiagram
    autonumber
    actor P as Persona
    participant UI as Web/Intranet
    participant Policy as PrismaStudentDiscountPolicy
    participant Offer as CommercialOfferService
    participant CO as commercial_operation
    participant DV as discount_validation
    participant OE as operational_event
    participant Link as PaymentLinkService
    participant PL as payment_link
    participant RI as RedsysPaymentIntentService

    P->>UI: sol·licitar/confirmar oferta
    UI->>Policy: evaluate(subject,product,evaluationAt,currentEnrollment)
    Policy-->>UI: decisió + regla + imports

    Note over UI,Policy: Policy AP v2 IMPLEMENTADA; oferta SIF nativa a totes les superfícies encara PENDENT MIGRACIÓ

    UI->>Offer: createOrReuse(imports,snapshots,discount,actor,correlation)
    Offer->>CO: INSERT o reutilitzar per IDEMPOTENCY_KEY
    Offer->>DV: INSERT validació si existeix bloc discount
    Offer->>OE: append(COMMERCIAL_OFFER_CREATED)
    Offer-->>UI: UUID_OPERATION + UUID_VALIDATION

    alt oferta pagable
        UI->>Link: issue(UUID_OPERATION,expectedAmount,expiry)
        Link->>CO: comprovar operació/import/vigència
        Link->>PL: guardar només TOKEN_HASH
        Link-->>UI: token opac + UUID_PAYMENT_LINK
        P->>UI: obrir/acceptar link
        UI->>Link: resolve(token)
        Link->>PL: validar ACTIVE/expiry
        Link->>CO: validar vigència de l'operació
        Link-->>UI: operació + import esperat

        Note over UI,RI: Pont candidat AP IMPLEMENTAT via course-intent; DESPLEGAMENT/CUTOVER NO VERIFICATS
        UI->>RI: create(CURS,DS_ORDER,expectedAmount,snapshot)
        RI-->>UI: UUID_INTENT
        UI->>CO: linkIntent(UUID_OPERATION,UUID_INTENT,expected)
    else pendent/no disponible
        UI-->>P: estat tipificat sense cobrament
    end
```

**Tall d'implementació vigent:** el checkout AP de targeta ja crea la intenció des del mateix snapshot autoritatiu i enllaça `UUID_OPERATION ↔ UUID_INTENT`. El que continua faltant és fer de `payment_link` l'entrada canònica del canal i reutilitzar la mateixa autorització comercial per transferència i la resta de superfícies.

## 11. Seqüència FINAL — factura posterior

```mermaid
sequenceDiagram
    autonumber
    participant W as Worker callback Redsys
    participant S as RedsysCourseInvoiceService
    participant B as LegacyCourseInvoicePayloadBuilder
    participant I as InvoiceService

    W->>S: snapshot congelat validat
    S->>B: build(snapshot)
    B->>B: validar BASE - DISCOUNT = TOTAL
    B-->>S: payload línia fiscal
    S->>I: issueInvoice(payload)
    I-->>S: UUID_FACTURA + UUID_PAYMENT
```

**Límit:** el builder valida aritmètica i transport de camps; no substitueix la política d'elegibilitat AP.

## 12. Model d'estats FINAL

No reutilitzar un únic `VALID_DESC` per tres conceptes.

```mermaid
stateDiagram-v2
    [*] --> OfferPending

    state "Sol·licitud de dret" as DiscountState {
        [*] --> PENDING
        PENDING --> ACCEPTED
        PENDING --> REJECTED
    }

    state "Oferta comercial" as OfferState {
        OfferPending --> APOffer: AP elegible + tarifa
        OfferPending --> StandardOffer: AP no elegible
        OfferPending --> NoPrice: elegible sense tarifa
        APOffer --> Payable
        StandardOffer --> Payable
        APOffer --> Replaced: regla/tarifa substituïda
        StandardOffer --> Replaced
    }

    state "Cobrament" as PayState {
        Payable --> PARTIALLY_PAID
        Payable --> PAID
        PARTIALLY_PAID --> PAID
        Payable --> REQUIRES_ADJUSTMENT
        PARTIALLY_PAID --> REQUIRES_ADJUSTMENT
    }
```

Una denegació documental + AP ha de quedar conceptualment com:

- sol·licitud original = `REJECTED`
- oferta actual = `ALUMNE_PRISMA`
- oferta pagable = sí, si no hi ha bloqueig econòmic/fiscal

## 13. Confirmació i pagament actius

Les regles de `.htaccess` actives dirigeixen:

- `/confirmacio/...` → `pagina_confirmacio_inscripcio_automatic.php`
- `/pagament/...` → `pagina_pagament_automatic.php`

Totes dues acaben en `PagamentCursAutomatic`.

### ACTUAL observat

| Estat | Confirmació activa | /pagament/ targeta | /pagament/ transferència |
| --- | --- | --- | --- |
| `VALID_DESC=0` pendent | no ofereix pagament | no | pot mostrar instruccions |
| `VALID_DESC=1` | pagable segons saldo | sí | sí |
| `VALID_DESC=2` + AP alternatiu | no targeta | no | pot mostrar instruccions |

Això justifica separar «estat de la sol·licitud original» d'«oferta actual pagable».

## 14. Traçabilitat DDL → runtime

| Responsabilitat | DDL | Runtime localitzat | Estat UC-20 |
| --- | --- | --- | --- |
| Operació comercial | `commercial_operation` | `CommercialOperationRepository` + `CommercialOfferService` + `PrismaStudentCourseCheckoutService` | IMPLEMENTAT_NUCLI |
| Parts de l'operació | `commercial_operation_party` | `PrismaStudentCourseCheckoutService` | IMPLEMENTAT_UC020 |
| Decisió de descompte | `discount_validation` | `DiscountValidationRepository` + `CommercialOfferService` + `PrismaStudentCourseCheckoutService` | IMPLEMENTAT_NUCLI |
| Link pagament | `payment_link` | `PaymentLinkRepository` + `PaymentLinkService` | IMPLEMENTAT_INFRAESTRUCTURA · NO_INTEGRAT_CANAL_AP |
| Event operatiu | `operational_event` | `OperationalEventRepository` + `PrismaStudentCourseCheckoutService` | IMPLEMENTAT_UC020 per creació d'oferta/intenció |
| Intenció Redsys | `redsys_payment_intent` | repositori + servei | IMPLEMENTAT |
| Snapshot factura curs | factura/línia | builder + servei | IMPLEMENTAT |

`redsys_payment_intent` no conté `UUID_OPERATION`, però `PrismaStudentCourseCheckoutService` enllaça explícitament la relació inversa mitjançant `commercial_operation.UUID_INTENT`; els reintents amb una intenció diferent fallen amb conflicte.

## 15. Concurrència i seguretat

### Web

- múltiples AJAX simultanis;
- `change` + `blur` poden duplicar càlculs;
- sense request/version ID;
- sense oferta servidor immutable;
- confirmació pot començar mentre l'últim càlcul és pendent.

### Intranet

- resolució actual per POST;
- CSRF de sessió validat amb `hash_equals`;
- comprovació explícita de sessió/objectes i permís de `/alumnes/validar-descomptes/`;
- `requestId` amb reutilització de resultat a sessió;
- continua pendent un lock/idempotència persistent de versió sobre la mutació llegada;
- la UI continua interpretant una resposta textual i aquest contracte és candidat a JSON estructurat.

## 16. Decisions de negoci tancades per UC-020 v2

1. `GENERAT=1` **sí** acredita AP per compatibilitat amb el comportament executable.
2. Una factura emesa sense cobrament **no** acredita AP per si sola.
3. La pròpia inscripció **no** pot autoacreditar el dret.
4. En matrícula llegada, l'instant canònic és `DATA_INSC`; l'historial posterior queda exclòs.
5. AP és **no acumulable amb promocions** en aquest tall; AP + promoció falla tancada.
6. El snapshot AP queda congelat mentre la matrícula sigui pagable; la caducitat de `payment_link` és separada.

Qualsevol canvi futur d'aquests criteris requereix una nova `RULE_VERSION`, no una mutació silenciosa de `ALUMNE_PRISMA_WEB_LEGACY_V2`.

## 17. Documents complementaris obligatoris

- [Fitxa funcional UC-020](../06-fitxes-funcionals/uc-020.md)
- [Classes ACTUAL/FINAL](uc-020-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-020-sequencies-actual-final.md)
- [Activitats per pàgina i apartat ACTUAL/FINAL](uc-020-activitats-pagines-actual-final.md)
- [Auditoria i matriu de traçabilitat](uc-020-auditoria-tracabilitat-2026-09-29.md)
- [Matriu canònica de proves AP-01…AP-84](uc-020-matriu-proves-ap-01-84.md)
- [UC-116 · activitats de justificants compartides](uc-116-activitats-pagines-justificants-actual-final.md)
- [UC-014 · compra curs Redsys](uc-014-comprar-curs-redsys.md)
- [UC-071 · canvi de curs](uc-071-registrar-canvi-curs-complet.md)

## 18. Criteri de tancament

Per distingir **auditoria tancada** de **migració/rollout complet**, l'estat és:

- política AP canònica versionada: **COMPLERT**;
- persistència `discount_validation` + `commercial_operation` al checkout AP: **COMPLERT**;
- relació explícita `UUID_OPERATION ↔ UUID_INTENT`: **COMPLERT**;
- pagament/factura sobre snapshot congelat: **IMPLEMENTAT/PROVAT TÈCNICAMENT**;
- alta, denegació i canvi de curs sobre una única oferta SIF nativa: **PENDENT MIGRACIÓ**;
- `payment_link` canònic per tots els canals: **PENDENT MIGRACIÓ**;
- E2E real/controlat navegador → Redsys → factura amb evidència: **PENDENT ROLLOUT**.


## 19. Tall executable integrat — 30/09/2026

El model FINAL ja té dues peces complementàries implementades:

- **infraestructura comercial general:** repositoris de `commercial_operation`, `discount_validation`, `payment_link`, `CommercialOfferService` i `PaymentLinkService`;
- **flux específic Alumne PrisMa:** `PrismaStudentDiscountPolicy`, `LegacyPrismaStudentHistoryRepository`, `CourseIntentSnapshotValidator`, `LegacyPrismaStudentPriceSnapshotResolver` i `PrismaStudentCourseCheckoutService`.

La policy és deliberadament una regla de **compatibilitat legacy versionada** (`ALUMNE_PRISMA_WEB_LEGACY_V2`) i materialitza les decisions UC20-DEC-001…006 tancades el 02/10/2026. Qualsevol canvi futur exigeix una nova versió de regla.

## 20. Seqüència implementada del nucli UC-020

```mermaid
sequenceDiagram
autonumber
actor UI as pay.prisma.cat / course-intent [IMPLEMENTAT]
participant C as PrismaStudentCourseCheckoutService
participant H as LegacyPrismaStudentHistoryRepository
participant P as PrismaStudentDiscountPolicy
participant CO as commercial_operation / discount_validation
participant RI as RedsysPaymentIntentService
participant V as CourseIntentSnapshotValidator

UI->>C: checkout(input, trustedPriceSnapshot)
C->>H: findByDocument(DNI)
H-->>C: historial acreditable
C->>P: evaluate(historial)
P-->>C: decisió + evidence + RULE_VERSION
C->>CO: crear/reutilitzar BILLABLE/READY_FOR_PAYMENT + validació
C->>RI: create(CURS, snapshot autoritatiu)
RI->>V: validate(source/idpag/import/discount)
V-->>RI: OK
RI-->>C: UUID_INTENT
C->>CO: vincular UUID_OPERATION ↔ UUID_INTENT
C-->>UI: operació + intenció
```

**Pendent de migració/rollout:** l'alta/preview web, la resolució intranet i les pantalles P03/P04 encara no comparteixen l'oferta servidor canònica; el guard intern de `PaymentLinkService` ja està implementat però encara no governa aquestes rutes llegades. Falten E2E navegador → Redsys → factura i validació de preproducció. Les decisions UC20-DEC-001…006 ja estan tancades. El pont candidat de targeta sí que invoca aquest nucli via `course-intent`; no consta acreditat que sigui el runtime desplegat.

## 21. Reconciliació del pont de pagament — fotografia 02/10, corregida 04/10

```mermaid
sequenceDiagram
autonumber
participant Pay as pagina_efectuar_pagament_automatic.php
participant Client as SifRedsysCourseIntentClient
participant API as /api/redsys/course-intent.php
participant C as RedsysCoursePaymentIntentService
participant AP as PrismaStudentCourseCheckoutService
participant Price as LegacyPrismaStudentPriceSnapshotResolver
participant Intent as RedsysPaymentIntentService

Pay->>Client: create(IDPAG, requestedAmount)
Client->>API: POST signat
API->>C: create(sifDb, legacyDb, input)
C->>C: rellegir inscripció / saldo
alt TIPUS_DESC = 1
    C->>Price: resolve(context)
    Price-->>C: gross/discount/net històrics coherents
    C->>AP: stageAndCreateIntent(...)
    AP->>Intent: create(CURS, snapshot autoritatiu)
    Intent-->>AP: UUID_INTENT
    AP-->>C: operació + intenció
else altres tarifes
    C->>Intent: create(CURS, snapshot curs)
    Intent-->>C: intenció
end
C-->>API: intent
API-->>Client: JSON autenticat
Client-->>Pay: amount + DS_ORDER
```

La pantalla de pagament utilitza l'import retornat per SIF per construir `DS_MERCHANT_AMOUNT`; per tant el **pagament AP actiu** ja no depèn de l'import POST com a font de veritat. Això no tanca encara el problema anterior d'alta/preview: `enviarInscripcio.php` continua sent un front llegat a migrar cap a una oferta servidor immutable.


## 22. Reconciliació de tancament — 02/10/2026

L'auditoria UC-020 queda **tancada**. El runtime AP de targeta és server-authoritative, l'alta llegada revalida AP abans de persistir, la policy v2 exclou autoacreditació i historial futur, la resolució d'intranet s'ha reconciliat amb POST/CSRF/permís/requestId i la infraestructura `payment_link` ja bloqueja operacions no `BILLABLE` o no pagables. L'adopció canònica de `payment_link`, transferència i E2E/preproducció es mantenen com a backlog/gates de migració.


## 23. Revalidació 03/10/2026

- **UC020-94 — tancat:** eliminat l'overwrite tardà de `preuDescompte` des del navegador després de la revalidació AP; prova de frontera afegida.
- **UC020-97 — tancat:** `TIPUS_CURS` es deriva de `informacio` al servidor; el navegador ja no pot activar el branch subvencionat per alterar `A_PAGAR`.
- **UC020-98 — tancat:** el preview AP elimina la branca morta de factura no cobrada i queda alineat explícitament amb `ALUMNE_PRISMA_WEB_LEGACY_V2`.
- **UC020-95 — compatible amb main:** els canvis nous de Redsys CURS/cutover/callback/worker/factura no reobren la policy AP ni l'autoritat del snapshot; el callback continua consumint la intenció congelada.
- **Cobertura documental:** aquest UML integrat es complementa amb fitxa v1.7, classes, seqüències, activitats P01…P06, traçabilitat i matriu AP-01…AP-84.
- **Pendent de rollout:** E2E real/controlat navegador → Redsys/callback → worker → factura, `payment_link` canònic i transferència sota la mateixa autorització comercial.

## 24. Hardening comercial addicional — continuació 03/10/2026

- `PrismaStudentCourseCheckoutService` persisteix `CLASSIFICATION=BILLABLE` i `STATUS=READY_FOR_PAYMENT` abans de crear/vincular la intenció; `INTENT_CREATED` és l'estat posterior.
- `PaymentLinkService::issue/resolve` exigeixen `BILLABLE` i `READY_FOR_PAYMENT|PAYMENT_PENDING`; link actiu no implica autorització si l'operació deixa de ser pagable.
- S'han afegit proves pendents de CI per token manipulat, operació no pagable, import AP client manipulat, ordre callback desconeguda, signatura V2 incorrecta, tarifa absent/futura, preview read-only i immutabilitat de `PRICE_SNAPSHOT_JSON`.
- `PrismaStudentCommercialSnapshotImmutabilityTest` conserva el snapshot/intenció original davant un segon intent amb la mateixa operació i una versió de preu diferent.

## 25. Hardening P06 · canvi de curs — continuació 03/10/2026

- `realitzarCanviCurs_CanviCurs.php` rellegeix de BD `CURS`, `A_PAGAR`, `PAGAMENT`, `TIPUS_DESC` i `VALID_DESC`; els hidden inputs de tipus/estat deixen de ser autoritatius.
- Si l'origen és Alumne PrisMa (`TIPUS_DESC=1`), el destí es resol amb una edició única i una tarifa AP única per `ID_PREU + CURS/HORES + MES + vigència`; també es valida `0 < AP < tarifa base`.
- `A_PAGAR`, `PAGAT` i `PENDENT` s'imposen al servidor abans del preview SIF i abans de `realitzarCanviCurs_modalCanviCurs`.
- S'han implementat els helpers que el path amb `SIF_COURSE_CHANGE_PREVIEW_ENFORCED=1` cridava sense definició.
- `LegacyPrismaStudentCourseChangeBoundaryTest` cobreix helpers, origen BD, selector AP i ordre de sobreescriptura; **pendent de CI** al nou head.
- La convergència total no es declara tancada: l'elegibilitat P06 continua sent la variant legacy pagament/regal i no incorpora `GENERAT=1`; AP-73/migració de policy roman oberta.


## 26. Revalidació exhaustiva 04/10/2026

La cobertura requerida continua completa i queda indexada a [uc-020-revalidacio-2026-10-04.md](uc-020-revalidacio-2026-10-04.md).

**Delta executable:** el reintent de `PrismaStudentCourseCheckoutService` revalida ara participant i línia comercial abans de reutilitzar l'operació. `CommercialOperationLineRepository` elimina l'últim SQL inline rellevant d'aquesta línia del checkout. La integració s'ha fet selectivament: no s'ha adoptat el PR #158 sencer perquè aquell tall reintroduïa comportaments ja descartats a #112.

**Estat:** DOCUMENTAT + IMPLEMENTAT; verificació estàtica completada. CI del HEAD i E2E real/preproducció continuen PENDENTS.


## 27. Correcció d'estat runtime — 04/10/2026

La presència de `SifRedsysCourseIntentClient` a `pay-prisma-cat-canvis-verifactu` no demostra desplegament. L'[inventari runtime](uc-020-inventari-runtime-pay-prisma-2026-10-04.md) separa:

- **ACTUAL/fallback inspeccionat:** `web-actual`, Redsys directe;
- **PONT CANDIDAT:** `pay-prisma-cat-canvis-verifactu`, intenció SIF abans de Redsys;
- **FINAL SIF:** serveis i repositoris `sif/`;
- **PENDENT:** evidència de deploy, cutover i E2E real.

Qualsevol diagrama anterior que etiqueti el pont com «actiu» s'ha de llegir amb aquesta correcció.


</details>
