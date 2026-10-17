# UC-020c · UML integrat vigent — WEB, ACUM0/1 i PAY/SIF

**Baseline:** `main@5e201bf307a53944bf8139250bd1d4f06792aa26`, posterior al merge [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097), `951ab95ad370c952e0da47983b0f9afeaa68876b`.  
**Fitxa funcional:** [UC-020c vigent](uc-020c-fitxa-funcional-vigent-2026-10-17.md) · [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md) · [contrast original/codi-drive](2026-10-17-uc020c-contrast-original-acum-type15.md).  
**Estat:** CODI INTEGRAT A MAIN; **VERIFICACIÓ FINAL D'ENTORN PENDENT**, flags OFF, migracions no executades ni desplegament.

> **SUBSTITUEIX PER A UC-020c** l'UML de disseny de `documentacio-pendent-validacio/07-uml-integrat/uc-020c-aplicar-promocio-temporal.md` (on `PromotionValidityService` i `PromotionDecisionRepository` eren **proposats, no implementats**). No esborra aquest historial ni modifica els UML generals d'Alumne PrisMa d'UC-020. Els diagrames següents representen el codi WEB/PAY real després de #1097, no una proposta d'arquitectura.

## Inventari de vistes (cobertura UML)

| Família | Tipus i secció | Codi |
| --- | --- | --- |
| Casos d'ús | UML PlantUML + vista GitHub Mermaid, `1` | Objectiu, actors i UC020d |
| Activitats | Mermaid flowchart, `2` | Elegibilitat, ACUM0/1 i rebuigs |
| Seqüències WEB | 3 diagrames Mermaid, `3` | Temporal sol; acumulació; substitució |
| Seqüència PAY/SIF | Mermaid sequenceDiagram, `4` | Lectors, contracte fiscal i fraccions |
| Classes | Mermaid classDiagram, `5` | Classes PHP efectives |
| Estats | Mermaid stateDiagram-v2, `6` | UC107/cupó/reintents (lògic) |
| Dades i associacions | Mermaid erDiagram, `7` | Snapshots immutables WEB |
| Components | Mermaid flowchart, `8` | WEB / PAY/SIF / banc / AEAT |

## 1. Casos d'ús

### UML formal (PlantUML, font editable)

```plantuml
@startuml
left to right direction
actor "Comprador / alumne" as Buyer
actor "PAY / SIF" as Pay
rectangle "WEB · UC-020c" {
  usecase "Aplicar promoció temporal" as UC20C
  usecase "Seleccionar regla vigent\nper curs i edició" as Check
  usecase "Revalidar preu final\nal servidor" as Validate
  usecase "Congelar prova comercial" as Freeze
  usecase "ACUM1: sumar UNIQUE\n(UC-020d)" as Stack
  usecase "ACUM0: substituir oferta\n(UC-020d)" as Replace
}
rectangle "PAY/SIF" {
  usecase "Llegir prova WEB immutable" as Read
  usecase "Preparar factura\nquan el cobrament és vàlid" as Invoice
}
Buyer --> UC20C
UC20C ..> Check : <<include>>
UC20C ..> Validate : <<include>>
UC20C ..> Freeze : <<include>>
Stack ..> UC20C : <<extend>>
Replace ..> UC20C : <<extend>>
Pay --> Read
Read ..> Invoice : <<include>>
@enduml
```

### Equivalent GitHub-renderitzable

```mermaid
flowchart LR
  B["Comprador"]
  subgraph W["WEB - UC020c"]
    T(["Promoció temporal"])
    V(["Validar tipus, import i vigència"])
    A(["ACUM1 + UNIQUE"])
    R(["ACUM0 substitueix temporal"])
    F(["Prova immutable WEB"])
  end
  subgraph S["PAY / SIF"]
    L(["Lectura SELECT de prova"])
    I(["Línies de descompte fiscal"])
  end
  B --> T
  T --> V
  V --> A
  V --> R
  V --> F
  A --> F
  R --> F
  F -.->|"ID_INSC + IDPAG"| L
  L --> I
```

**Actors/autoritat:** el comprador veu i accepta el preu; WEB decideix l'import servidor. PAY/SIF consumeix l'oferta congelada després d'un pagament qualificat. La gestió del catàleg, Redsys i AEAT no són passos executats per la pantalla de promoció.

## 2. Activitats del càlcul, confirmació i alta

```mermaid
flowchart TD
  Start([Seleccionar curs i edició])
  Start --> Preview["Preview WEB calcularPreu"]
  Preview --> Temporal{"TIPUS 11..99 vàlid?"}
  Temporal -->|No| Other["Preu / descompte ordinari"]
  Temporal -->|Sí| First["Primer net temporal autoritzable"]
  First --> Code{"Cupó UNIQUE?"}
  Code -->|No| TempOnly["Conservar TIPUS temporal"]
  Code -->|Sí| Acum{"ACUM servidor?"}
  Acum -->|1| Stack["Cotització sobre primer net: 100 a 80 a 72"]
  Acum -->|0| Replace["Cotització base i TIPUS_DESC=0: 100 a 90"]
  Acum -->|Altres| Reject(["Rebutjar"])
  Replace --> Raise{"Augment respecte al net anterior?"}
  Raise -->|Sí| Warn["Modal: avís explícit de 80 a 90"]
  Raise -->|No| Show["Mostrar net final"]
  Warn --> Show
  TempOnly --> Show
  Stack --> Show
  Other --> Show
  Show --> POST["EnviarInscripcio: PriceGuard + PromoGuard"]
  POST --> Match{"Preu, categoria, flags i esquemes coherents?"}
  Match -->|No| Reconfirm(["409 / 503: recalcular o incidència"])
  Match -->|Sí| UC107["UC107: mutex i rebut idempotent"]
  UC107 --> Idpag["Reserva IDPAG i recuperació UC106"]
  Idpag --> Tx["BEGIN transacció WEB"]
  Tx --> Locked["Rellegir catàleg / curs sota lock; claim CAS si cupó"]
  Locked --> Valid{"Fingerprint i claim vigents?"}
  Valid -->|No| Roll["ROLLBACK + recuperació UC106/107"]
  Roll --> Reconfirm
  Valid -->|Sí| Ins["INSERT inscripcions"]
  Ins --> Evidence{"Contracte final"}
  Evidence -->|Temporal sol| E1["INSERT prova temporal"]
  Evidence -->|ACUM1| E2["INSERT temporal + composta"]
  Evidence -->|Cupó sol / ACUM0| E3["INSERT pricing snapshot UNIQUE"]
  E1 --> Commit["receipt.complete i COMMIT"]
  E2 --> Commit
  E3 --> Commit
  Commit --> Done([Matrícula amb prova durable])
```

**Nota:** és una vista funcional dels punts de decisió, no el codi d'una única funció. El criteri específic de `TIPUS=15` és el del selector WEB original i dels cinc flags documentals, **abans** de seleccionar el camí temporal. Un MEETING no és un UNIQUE acumulable. La reserva d'IDPAG i els correus de recuperació que la precedeixen no es reverteixen amb el ROLLBACK de matrícula.

## 3. Seqüències WEB — tres alternatives reals

### 3.1 Temporal sense codi: una prova

```mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant UI as JS WEB
  participant POST as enviarInscripcio.php
  participant Price as CourseRegistrationPriceGuard
  participant Temp as CourseTemporalPromotionEnrollment
  participant UC107 as Mutex / Receipt UC107
  participant DB as MySQL WEB
  B->>UI: Seleccionar oferta i veure primer net
  UI->>DB: GET calcularPreu (previsualització)
  DB-->>UI: TIPUS temporal i net
  B->>POST: POST amb dades i preu visualitzat
  POST->>UC107: acquire + receipt.begin
  alt Reintent idempotent existent
    UC107-->>B: Resposta durable anterior
  else Alta nova
    POST->>Price: validate (autoritat WEB)
    Price->>DB: Llegir preu, regla i elegibilitat
    Price-->>POST: base, primer net, TIPUS
    POST->>Temp: assertAvailable + selectedProof preliminar
    Temp->>DB: Comprovar esquema, índex, vigència
    POST->>UC107: start + reservar IDPAG
    Note over POST,UC107: Recuperació SMTP prèvia fora del ROLLBACK SQL
    POST->>DB: BEGIN
    POST->>Temp: selectedProof amb lock
    Temp->>DB: SELECT preu i descomptes FOR UPDATE
    Temp-->>POST: Fingerprint comercial bloquejat
    POST->>POST: Comparar amb fingerprint preliminar
    POST->>DB: INSERT inscripcions (TIPUS temporal, primer net)
    POST->>Temp: insertSnapshot
    Temp->>DB: INSERT temporal snapshot
    POST->>UC107: receipt.complete
    POST->>DB: COMMIT
    POST-->>B: Alta confirmada
  end
  opt Error de revalidació o INSERT dins transacció
    POST->>DB: ROLLBACK
    POST->>UC107: release / gestionar incidència
    POST-->>B: No declarar alta reeixida
  end
```

### 3.2 Temporal + UNIQUE ACUM1: dues proves (100, 80, 72)

```mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant UI as MostrarInscripcions
  participant POST as enviarInscripcio.php
  participant Price as PriceGuard
  participant Code as PromotionGuard
  participant Calc as SequentialQuote
  participant Temp as TemporalEnrollment
  participant Pair as StackedEvidence / SnapshotEnrollment
  participant UC107 as UC107
  participant DB as MySQL WEB
  B->>UI: Triar temporal i introduir UNIQUE ACUM1
  UI-->>B: Mostrar descomptes 20 + 8, net 72
  B->>POST: Confirmar i enviar net mostrat
  POST->>UC107: adquirir mutex i iniciar control de replay
  POST->>Price: validate
  Price->>Code: validateStackedUnique
  Code->>DB: SELECT promocions del servidor
  Code->>Calc: calculate(10000, 8000, couponRow)
  Calc-->>Code: quote net 7200 + fingerprint
  Code-->>POST: Preu i cupó verificats
  POST->>Temp: assertAvailable + selectedProof
  POST->>Pair: assertAvailable
  Note over POST,Pair: Flags i esquema validats abans de reservar IDPAG / SMTP
  POST->>UC107: start, IDPAG i recuperació UC106
  POST->>DB: BEGIN
  POST->>Temp: selectedProof(lock=true)
  Temp->>DB: SELECT regla temporal FOR UPDATE
  Temp-->>POST: Fingerprint temporal
  POST->>Code: claimUnique
  Code->>DB: Bloquejar tarifa i promocions FOR UPDATE
  Code->>Calc: Recalcular quote de la fila bloquejada
  Code->>DB: UPDATE promocions SET USED=1 ... ACUM=1 (CAS)
  alt CUPÓ alterat o claim no validat
    Code-->>POST: Error de reconfirmació
    POST->>DB: ROLLBACK
    POST-->>B: Preu a revisar, cupó no consumit en commit
  else Claim atòmic guanyat
    POST->>DB: INSERT inscripcions (TIPUS temporal, net 72)
    POST->>Pair: freeze(proof,quote,rowFingerprint,idInsc,idpag)
    Pair->>DB: INSERT temporal snapshot
    Pair->>DB: Rellegir prova temporal FOR UPDATE
    Pair->>DB: INSERT stacked coupon snapshot
    POST->>UC107: receipt.complete
    POST->>DB: COMMIT
    POST-->>B: Matrícula amb doble prova congelada
  end
```

**No fer un segon claim:** `CourseRegistrationPromotionGuard::claimUnique` és l'únic CAS. `CourseTemporalStackedSnapshotEnrollment::insertPair` només insereix les proves, no fa COMMIT ni reclassifica la venda. Els hashes són verificacions de correlació, **no signatures ni autorització de cobrament**.

### 3.3 ACUM0 substitutiu: una única prova del cupó (100, 80 descartat, 90)

```mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant UI as MostrarInscripcions
  participant POST as enviarInscripcio.php
  participant Price as PriceGuard
  participant Code as PromotionGuard
  participant UC107 as UC107
  participant DB as MySQL WEB
  UI->>UI: Primer net temporal 80 mostrat
  B->>UI: Aplicar UNIQUE ACUM0
  UI->>UI: Base 100, nou net 90, TIPUS_DESC=0
  UI-->>B: Modal de pujada de 80 a 90 abans del POST
  B->>POST: Enviar preu final 90 i tipus 0
  POST->>UC107: mutex + control de replay
  POST->>Price: validate(POST)
  Price->>Code: validate amb regularDiscountType=0
  Code->>DB: Llegir codi, abast i USED
  Price-->>POST: Net servidor 90
  alt Tipus temporal fraudulent o import no coincideix
    POST-->>B: 409 reconfirmació / combinació no vàlida
  else Només el cupó és comercialment efectiu
    POST->>UC107: start i reservar IDPAG
    POST->>DB: BEGIN
    POST->>Code: claimUnique amb lock i CAS
    POST->>DB: INSERT inscripcions (TIPUS_DESC 0, net 90)
    POST->>Code: insertPriceSnapshot(100,90)
    Code->>DB: INSERT course_enrollment_pricing_snapshot
    POST->>UC107: receipt.complete
    POST->>DB: COMMIT
    POST-->>B: Matrícula amb snapshot únic
  end
```

**No hi ha un snapshot temporal de 80** en aquesta alta, perquè aquell descompte ha estat **substituït**. Un cupó ACUM1 sense descompte previ també es tracta com a cupó únic.

## 4. Seqüència PAY/SIF — lectura, validació i descompte a factura

```mermaid
sequenceDiagram
  autonumber
  participant Pay as PAY / cobrament qualificat
  participant Repo as LegacyCourseSnapshotRepository
  participant WEB as MySQL WEB - lectura SELECT
  participant Reader as TemporalSnapshotReader / StackedReader
  participant Policy as TemporalSnapshotPolicy / StackedPolicy
  participant Guard as TemporalCourseInvoiceSnapshotGuard
  participant Builder as LegacyCourseInvoicePayloadBuilder
  participant Alloc as Allocator / LineSplitter
  participant Fiscal as Servei fiscal de factura
  Pay->>Repo: loadCourseContextByIdpag(IDPAG)
  Repo->>WEB: SELECT inscripcions, curs i prova fiscal
  alt TIPUS temporal i flags SIF desactivats
    Repo-->>Pay: CONFLICT - no s'autoritza net-only
  else Flags SIF permesos
    Repo->>Reader: load temporal(ID_INSC)
    Reader->>WEB: SELECT snapshot temporal
    opt Flag stacked reader = 1
      Repo->>Reader: loadOptional stacked(ID_INSC)
      Reader->>WEB: SELECT snapshot compost
    end
    alt Hi ha prova composta
      Repo->>Policy: fromRows(compost,temporal,inscripcio,curs,IDPAG)
      Policy-->>Repo: Components 20 + 8 i net 72
    else Temporal sol
      Repo->>Policy: fromRow(temporal,inscripcio,curs,IDPAG)
      Policy-->>Repo: Descompte temporal verificat
    end
    Repo-->>Pay: Contracte comercial immutable
    Pay->>Builder: build(snapshot amb rebut real)
    Builder->>Guard: assertReady
    alt Imports o contracte inconsistents
      Guard-->>Pay: CONFLICT - no emetre
    else Rebut i prova correctes
      Builder->>Alloc: Prorratejar si pagament fraccionat
      Alloc-->>Builder: Reduccions corresponents al rebut
      Builder->>Alloc: split(payload,components)
      Alloc-->>Builder: Línies negatives separades
      Builder-->>Pay: Payload fiscal
      Pay->>Fiscal: Emissió pel servei UC-014/003
    end
  end
```

**Un callback tardà no rellegeix `promocions` ni `descomptes` per inventar un preu nou.** Lector SIF sense prova composta d'una matrícula acumulada no pot convertir-la en una factura amb import net sense justificació.

## 5. Classes — serveis PHP reals

```mermaid
classDiagram
direction LR
class CourseRegistrationPriceGuard {
  +validate(...)
  +assertPayablePromotionalEnrollment(...)
  +baseTariffProof(...)
}
class CourseRegistrationPromotionGuard {
  +validate(...)
  +validateStackedUnique(...)
  +claimUnique(...)
  +insertPriceSnapshot(...)
}
class CoursePromotionSequentialQuote {
  +calculate(...)
}
class CoursePromotionClaimFingerprint {
  +fingerprint(...)
  +matches(...)
}
class CourseTemporalPromotionEnrollment {
  +assertAvailable(...)
  +selectedProof(...)
  +insertSnapshot(...)
}
class CourseTemporalPromotionProof {
  +fromSelectedRow(...)
}
class CourseTemporalStackedEvidence {
  +freeze(...)
  +assertMatches(...)
}
class CourseTemporalStackedSnapshotEnrollment {
  +assertAvailable(...)
  +insertPair(...)
}
class Uc107EnrollmentWriteScope {
  +acquire(...)
  +assertOwned()
  +confirmPersisted(...)
}
class Uc107EnrollmentReceipt {
  +begin(...)
  +start()
  +complete(...)
}
class LegacyCourseSnapshotRepository {
  +loadCourseContextByIdpag(...)
}
class TemporalCourseSnapshotReader {
  +load(...)
}
class TemporalCourseStackedSnapshotReader {
  +loadOptional(...)
}
class TemporalCourseSnapshotPolicy {
  +fromRow(...)
}
class TemporalCourseStackedSnapshotPolicy {
  +fromRows(...)
}
class TemporalCourseInvoiceSnapshotGuard {
  +assertReady(...)
  +assertTrustedStackedComponents(...)
}
class LegacyCourseInvoicePayloadBuilder {
  +build(...)
}
class CourseInstallmentDiscountAllocator {
  +allocate(...)
}
class CourseInstallmentDiscountComponentsAllocator {
  +allocate(...)
}
class InvoiceDiscountLineSplitter {
  +split(...)
}
CourseRegistrationPriceGuard ..> CourseRegistrationPromotionGuard : valida codi
CourseRegistrationPromotionGuard ..> CoursePromotionSequentialQuote : ACUM1
CourseRegistrationPromotionGuard ..> CoursePromotionClaimFingerprint : claim locked
CourseTemporalPromotionEnrollment ..> CourseTemporalPromotionProof : prova seleccionada
CourseTemporalStackedSnapshotEnrollment ..> CourseTemporalStackedEvidence : prova composta
CourseTemporalStackedSnapshotEnrollment ..> CourseTemporalPromotionEnrollment : primer INSERT
Uc107EnrollmentWriteScope ..> Uc107EnrollmentReceipt : alta durable
LegacyCourseSnapshotRepository ..> TemporalCourseSnapshotReader : temporal
LegacyCourseSnapshotRepository ..> TemporalCourseStackedSnapshotReader : composta
LegacyCourseSnapshotRepository ..> TemporalCourseSnapshotPolicy : temporal únic
LegacyCourseSnapshotRepository ..> TemporalCourseStackedSnapshotPolicy : dues proves
LegacyCourseInvoicePayloadBuilder ..> TemporalCourseInvoiceSnapshotGuard : validació final
LegacyCourseInvoicePayloadBuilder ..> CourseInstallmentDiscountAllocator : fraccions
LegacyCourseInvoicePayloadBuilder ..> CourseInstallmentDiscountComponentsAllocator : components
LegacyCourseInvoicePayloadBuilder ..> InvoiceDiscountLineSplitter : línies negatives
```

Les fletxes indiquen **dependències**, no que tots els objectes es construeixin per injecció. No hi figura `PromotionValidityService` ni `PromotionDecisionRepository`, perquè no existeixen com a runtime UC020c.

## 6. Estats lògics, claim i recuperació

```mermaid
stateDiagram-v2
  [*] --> Preview
  state "Preview informatiu" as Preview
  state "Preu WEB validat" as PriceOK
  state "Cal reconfirmar" as Reconfirm
  state "UC107 mutex i journal" as Journal
  state "Transacció WEB" as Tx
  state "Alta durable" as Durable
  state "Error / rollback" as Error
  state "Pendent de pagament" as Pending
  state "PAY/SIF qualificat" as Qualified
  Preview --> PriceOK: PriceGuard coherent
  Preview --> Reconfirm: preu/codi/tipus canviat
  Reconfirm --> Preview: nou càlcul explícit
  PriceOK --> Journal: idempotència i preflight
  Journal --> Tx: beginTransaction
  Journal --> Durable: replay ja durable
  Tx --> Durable: claim + proves + receipt + commit
  Tx --> Error: error SQL, fingerprint o CAS
  Error --> Reconfirm: recuperació/revisió
  Durable --> Pending: matrícula commitada
  Pending --> Qualified: pagament verificat i prova SIF
  Pending --> Pending: Redsys KO no libera USED automàticament
```

**No és un ENUM de BD**. A `Tx`, `USED=1` només es consolida amb COMMIT; si falla la inserció del segon snapshot es fa rollback de claim i matrícula. `Journal → Durable` correspon a **replay d'un resultat anterior**, no a generar una segona alta. IDPAG/correu de recuperació previs tenen control propi UC-106/107.

## 7. Dades — ER complementari

```mermaid
erDiagram
  PREU {
    int ID PK
    decimal IMPORT
    datetime DATAI
    datetime DATAF
  }
  DESCOMPTES {
    int ID PK
    int ID_PREU
    int TIPUS
    int PERCENTATGE
    decimal PREU
  }
  PROMOCIONS {
    int ID PK
    string CODI_DESCOMPTE
    int USED
    int ACUM
    int TIPUS_CALC
    decimal PREU_FIX
  }
  INSCRIPCIONS {
    int ID PK
    bigint IDPAG
    int TIPUS_DESC
    decimal A_PAGAR
  }
  COURSE_ENROLLMENT_PRICING_SNAPSHOT {
    int ID_INSC PK
    bigint IDPAG
    decimal BASE_AMOUNT
    decimal DISCOUNT_AMOUNT
    decimal NET_AMOUNT
    string DISCOUNT_KIND
  }
  COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT {
    int ID_INSC PK
    bigint IDPAG
    int ID_PREU
    int DESCOMPTE_ID
    int PERCENTATGE
    decimal BASE_AMOUNT
    decimal NET_AMOUNT
    string RULE_FINGERPRINT
  }
  COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT {
    int ID_INSC PK
    bigint IDPAG
    int COUPON_ID
    int COUPON_ACUM
    int COUPON_MODE
    decimal TEMPORAL_NET_AMOUNT
    decimal COUPON_DISCOUNT_AMOUNT
    decimal FINAL_NET_AMOUNT
    string COMPOSITE_FINGERPRINT
  }
  PREU ||--o{ DESCOMPTES : per_tarifa
  PREU ||--o{ COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT : tarifa_original
  DESCOMPTES ||--o{ COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT : descompte_congelat
  PROMOCIONS ||--o{ COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT : codi_congelat
  INSCRIPCIONS ||--o| COURSE_ENROLLMENT_PRICING_SNAPSHOT : cupo_unic
  INSCRIPCIONS ||--o| COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT : temporal
  INSCRIPCIONS ||--o| COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT : ACUM1
  COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT ||--o| COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT : mateix_ID_INSC
```

**Relacions lògiques per ID, no FOREIGN KEY declarades:** el diagrama no afirma que MySQL hagi creat constraints FK entre aquestes taules. Les dues proves temporals/compostes tenen PK `ID_INSC`, `IDPAG` indexat i camps DECIMAL; quan hi ha ACUM1 comparteixen l'ID de matrícula i l'operació UC107. Les migracions preparen `CHECK` i triggers d'immutabilitat; **encara no s'han aplicat**. Els triggers UPDATE/DELETE no impedeixen DROP amb privilegis; WEB ha de tenir SELECT/INSERT i PAY SELECT.

## 8. Components — WEB / PAY / banc i fiscal

```mermaid
flowchart LR
  B["Comprador"]
  subgraph WEB["Host WEB · www.prisma.cat"]
    JS["JS de preu i formulari"]
    POST["enviarInscripcio.php"]
    Guards["PriceGuard / PromotionGuard / TemporalProof"]
    UC["UC107: mutex, CAS i snapshots"]
    WDB[("MySQL WEB: inscripcions + proves")]
  end
  subgraph PAY["Host PAY · pay.prisma.cat"]
    Payment["Intenció i callback / worker"]
    Read["LegacyCourseSnapshotRepository"]
    Build["InvoiceSnapshotGuard / PayloadBuilder"]
    SDB[("BD fiscal SIF")]
  end
  Bank["Redsys"]
  Tax["AEAT via serveis fiscals"]
  B --> JS
  B --> POST
  JS --> Guards
  POST --> Guards
  POST --> UC
  Guards --> WDB
  UC --> WDB
  B --> Payment
  Payment <--> Bank
  Payment --> Read
  Read -->|"SELECT immutable, ID_INSC/IDPAG"| WDB
  Read --> Build
  Build --> SDB
  SDB --> Tax
```

**Flags independents OFF** en templates: `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED`, `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED`, `WEB_COURSE_STACKED_PROMOTION_ENABLED`, `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED`, `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED`, `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED`. Les fletxes cap a Redsys/AEAT són **dependències** d'UC-003/014/011, no resultats de proves ni tràmits executats.

## 9. Correspondència UML amb codi i proves

| Vista | Codi executable de main | Tests offline (no E2E) |
| --- | --- | --- |
| Casos/activitats | `ajax/calcularPreu.php`, `CourseRegistrationPriceGuard.php`, `CourseRegistrationPromotionGuard.php`, `mostrarInscripcions.min.js` | `uc020cd_legacy_price_precedence_contract_test.cjs`, `uc020cd_browser_quote_synthetic_test.cjs` |
| Temporal sense cupó | `CourseTemporalPromotionEnrollment.php`, `CourseTemporalPromotionProof.php`, `enviarInscripcio.php` | `uc020c_stacked_writer_mysqli_offline_test.php`, `Uc020cStackedSnapshotParityOfflineTest.php` |
| ACUM1 + UC107 | `CoursePromotionSequentialQuote.php`, `CourseTemporalStackedEvidence.php`, `CourseTemporalStackedSnapshotEnrollment.php` | `uc020cd_stacked_claim_mysqli_offline_test.php`, `uc020cd_end_to_end_source_contract_test.cjs` |
| ACUM0 substitutiu | `CourseRegistrationPriceGuard.php`, `CourseRegistrationPromotionGuard.php`, `enviarInscripcio.php` | `uc020d_single_coupon_acum_pure_test.php`, `uc020cd_legacy_price_precedence_contract_test.cjs` |
| PAY/SIF i fraccions | `LegacyCourseSnapshotRepository.php`, `TemporalCourseStackedSnapshotPolicy.php`, `TemporalCourseInvoiceSnapshotGuard.php`, `LegacyCourseInvoicePayloadBuilder.php` | `Uc020cStackedRepositoryRoutingOfflineTest.php`, `Uc020cStackedFiscalGuardOfflineTest.php`, `Uc020cSequentialFiscalProjectionOfflineTest.php` |
| Estats/reintents | `Uc107EnrollmentWriteScope.php`, `Uc107EnrollmentReceipt.php` | Suites UC107 independents |
| Dades/operació | Tres migracions WEB UC020c + `sif/config/pay-domain-deployment.json` | Proves d'esquema i manifest; MySQL i permisos: **pendent** |

**Resultat d'auditoria documental:** les 8 famílies de diagrames estan cobertes; actors, classes, seqüències, decisions ACUM0/ACUM1 i TYPE15, snapshots i errors es poden remuntar a codi real de `main`. L'UML queda **DOCUMENTAT**, però les comprovacions reals MySQL, navegació HTTP, Redsys, PAY/SIF, PDF/QR i AEAT continuen **PENDENTS DE VERIFICACIÓ FINAL CONJUNTA**.
