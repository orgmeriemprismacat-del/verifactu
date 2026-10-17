# UC-020d · UML integrat postmerge — UNIQUE, MEETING, ACUM0/1 i PAY/SIF

**Baseline inicial de les classes traçades:** `main@2257d198e81bf408697a80a2d7fa8530ca269153`; **revalidació del 18/10:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27`, merge de [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097) `951ab95ad370c952e0da47983b0f9afeaa68876b`.  
**Fitxa canònica complementària:** [UC-020d — contracte funcional](uc-020d-fitxa-funcional-vigent-2026-10-17.md) i [UC-020c — temporals](uc-020c-uml-integrat-main-2026-10-17.md).  
**Estat:** codi WEB/SIF integrat; diagrames descriuen **desenvolupat en main**, **no** desplegat. Proves físiques, MySQL, flags, DDL, Redsys i facturació DEV/PRE pendents.

> **SUPERADA PER A UC-020d** la seqüència proposada al [disseny històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020d-aplicar-codi-promocional.md) que esperava Redsys OK per passar el cupó a `CONSUMED`. El codi real reclama `promocions.USED=1` abans de completar `inscripcions`, ambdós dins la mateixa transacció WEB. `commercial_entitlement` i un `PromotionCodeRedemptionService` no formen part d'aquest executor. No s'ha alterat l'històric.

## 1. Cas d'ús — actors i extensions

~~~plantuml
@startuml
left to right direction
actor "Comprador" as Buyer
actor "Secretaria (resolució)" as Sec
actor "PAY / SIF" as Pay
rectangle "WEB - UC-020d" {
  usecase "Aplicar codi promocional" as U
  usecase "Validar dret i preu a WEB" as V
  usecase "Confirmar oferta vigent" as Confirm
  usecase "Reclamar UNIQUE sota lock" as Claim
  usecase "Congelar prova comercial" as Freeze
  usecase "ACUM1 amb temporal (UC-020c)" as Stacked
  usecase "ACUM0 substitutiu" as Replace
  usecase "MEETING reutilitzable" as Meeting
  usecase "Recuperar intent (UC-106/107)" as Recovery
}
rectangle "PAY/SIF" {
  usecase "Llegir prova WEB per ID_INSC i IDPAG" as Read
  usecase "Preparar factura si pagament qualificat" as Invoice
}
Buyer --> U
U ..> V : <<include>>
U ..> Confirm : <<include>>
U ..> Freeze : <<include>>
Claim ..> U : <<extend>>
Stacked ..> U : <<extend>>
Replace ..> U : <<extend>>
Meeting ..> U : <<extend>>
Recovery ..> U : <<extend>>
Sec --> Recovery
Pay --> Read
Invoice ..> Read : <<include>>
@enduml
~~~

~~~mermaid
flowchart LR
  B["Comprador"] --> UI["WEB: previsualitzar UNIQUE o MEETING"]
  UI --> VAL["PriceGuard + PromotionGuard"]
  VAL --> K{"Variant"}
  K -->|UNIQUE i ACUM1 temporal| D["Dos components"]
  K -->|UNIQUE ACUM0 o cupó sol| S["Una prova"]
  K -->|MEETING| M["Prova reutilitzable"]
  D --> TX["UC107 + transacció"]
  S --> TX
  M --> TX
  TX --> W["WEB: matrícula i snapshots"]
  W -.->|"lectura ID_INSC/IDPAG"| P["PAY/SIF: prova congelada"]
  P --> F["Facturar només sobre cobrament qualificat"]
~~~

## 2. Activitats per pàgina/endpoint — preview i alta

~~~mermaid
flowchart TD
  A(["Comprador selecciona curs i edició"]) --> JS["mostrarInscripcions.min.js"]
  JS --> KIND{"Origen del codi"}
  KIND -->|UNIQUE personal| PV["POST obtenirDadesPromo.php"]
  KIND -->|MEETING públic| PM["GET obtenirCodisPromo.php?codi=CURS"]
  PV --> PR{"Preview vàlid?"}
  PM --> PR
  PR -->|No| E1(["Cap descompte autoritzat"])
  PR -->|Sí| T{"Ja hi ha descompte temporal?"}
  T -->|No| SIMPLE["Cupó sobre tarifa original"]
  T -->|Sí| ACUM{"promocions.ACUM servidor"}
  ACUM -->|1 UNIQUE| DOUBLE["Calcular sobre primer net; conservar TIPUS_DESC"]
  ACUM -->|0 UNIQUE| REPLACE["Substituir; TIPUS_DESC=0"]
  ACUM -->|MEETING o incompatible| E2(["No combinar; recalcular"])
  REPLACE --> WARN{"Puja respecte al primer net?"}
  WARN -->|Sí| CONF["Advertiment explícit + nova confirmació"]
  WARN -->|No| PRICE["Mostrar net i confirmar"]
  CONF --> PRICE
  SIMPLE --> PRICE
  DOUBLE --> PRICE
  PRICE --> POST["POST enviarInscripcio.php"]
  POST --> ORIGIN{"POST same-origin i format vàlid?"}
  ORIGIN -->|No| ERR(["400/405/409 sense matrícula"])
  ORIGIN -->|Sí| UC107["UC107: mutex + receipt.begin, abans de PriceGuard"]
  UC107 --> REPLAY{"Reintent COMMITTED equivalent?"}
  REPLAY -->|Sí| OLD(["Retornar rebut existent, sense nou claim/IDPAG/SMTP"])
  REPLAY -->|No| GUARD["PriceGuard i PromotionGuard: imports, drets, flags i esquema"]
  GUARD --> READY{"Preu servidor coincident i qualificat?"}
  READY -->|No| RELEASE["Alliberar mutex: 409 reconfirmar / 503 indisponible"]
  READY -->|Sí| PRE["UC107 start + journal; UC106 IDPAG i SMTP previs"]
  PRE --> TX["BEGIN WEB InnoDB"]
  TX --> LOCK["Bloquejar curs, tarifa, temporal si aplica i codi"]
  LOCK --> VARIANT{"Dret del cupó?"}
  VARIANT -->|UNIQUE| CLAIM["promocions FOR UPDATE i UPDATE USED=1 CAS"]
  VARIANT -->|MEETING| NCLAIM["claimUnique no-op; trobades FOR SHARE al snapshot"]
  CLAIM --> OKCLAIM{"CAS i fingerprint coincideixen?"}
  OKCLAIM -->|No| ROLLBACK["ROLLBACK, alliberar mutex / revisar UC107"]
  OKCLAIM -->|Sí| INS["INSERT inscripcions"]
  NCLAIM --> INS
  ROLLBACK --> ERR
  INS --> SN{"Prova realment aplicada"}
  SN -->|UNIQUE sol/ACUM0 o MEETING| SINGLE["INSERT pricing snapshot"]
  SN -->|ACUM1 temporal| PAIR["INSERT temporal + stacked snapshot"]
  SINGLE --> COMMIT["receipt.complete, COMMIT"]
  PAIR --> COMMIT
  COMMIT --> POSTCOMMIT["Emails/rebuts; recuperació si fallen"]
  POSTCOMMIT --> OK(["Alta WEB durable; encara sense pagament acreditat"])
~~~

El mutex acadèmic i la comprovació de replay són anteriors a la validació de preu. La branca `MEETING` no fa `UPDATE promocions.USED`: `lockMeetingRow` protegeix la fila exacta de `trobades` sota `FOR SHARE`. El preview és informatiu i pot estar obsolet; la confirmació és del servidor.

## 3. Seqüència CURS — UNIQUE sense temporal / ACUM0 substitutiu

~~~mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant UI as JS WEB
  participant E as enviarInscripcio.php
  participant U as UC107 mutex/rebut i UC106 journal
  participant P as CourseRegistrationPriceGuard
  participant G as CourseRegistrationPromotionGuard
  participant DB as MySQL WEB
  participant Mail as SMTP recuperació
  B->>UI: Introduir UNIQUE i veure preu provisional
  opt ACUM0 substitueix temporal
    UI-->>B: Advertiment 80 a 90; TIPUS_DESC=0
  end
  B->>E: POST amb import i tipus confirmats
  E->>E: Comprovar same-origin, format i exclusió UNIQUE+MEETING
  E->>U: acquire + receipt.begin amb payload i capacitat
  alt Replay COMMITTED equivalent
    U-->>E: Token anterior
    E-->>B: Comprovant original, sense cap altre consum
  else Alta nova
    E->>P: validate (preu, curs, document, descomptes)
    P->>G: validate -> fromUnique
    G->>DB: SELECT promocions, USED, abast, vigència SQL
    G-->>P: Import/row_fingerprint sense claim
    alt Preu o schema no qualificats
      P-->>E: Reconfirmació o indisponibilitat
      E->>U: release
      E-->>B: 409 / 503, sense matrícula
    else Preflight correcte
      E->>U: start + journal; reservar IDPAG
      E->>Mail: Correus previs de recuperació
      Note over E,Mail: SMTP i reserva IDPAG fora del ROLLBACK acadèmic
      E->>DB: BEGIN
      E->>G: assertCourseTariffBinding
      G->>DB: curs FOR SHARE
      E->>G: claimUnique
      G->>DB: preu FOR SHARE; promocions FOR UPDATE
      G->>G: Fingerprint, import, USED, ACUM i vigència
      G->>DB: UPDATE USED=1 WHERE USED=0 AND ACUM=? (1 fila)
      alt CAS perdut o regla alterada
        E->>DB: ROLLBACK
        E->>U: release / review
        E-->>B: No afirmar èxit; recuperar intent si cal
      else Claim correcte
        E->>DB: INSERT inscripcions
        E->>G: insertPriceSnapshot
        G->>DB: INSERT course_enrollment_pricing_snapshot
        E->>U: receipt.complete
        E->>DB: COMMIT
        E-->>B: Matrícula i prova immutable, banc encara pendent
      end
    end
  end
~~~

Un UNIQUE `ACUM=1` sense cap descompte temporal segueix el camí del snapshot **únic**. Per `ACUM=0` el temporal mostrat anteriorment és descartat, i no s'escriu una prova fictícia d'aquella reducció. Els correus previs de recuperació no es desfan amb un ROLLBACK. **UC107 adquireix el mutex abans de PriceGuard**, però crea el registre durador d'intent després dels guards comercials.

### 3.1. Seqüència MEETING — reutilitzable, sense consumir USED

~~~mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant UI as mostrarInscripcions.min.js
  participant Preview as obtenirCodisPromo.php
  participant E as enviarInscripcio.php
  participant U as UC107 / UC106
  participant P as PriceGuard / PromotionGuard
  participant DB as MySQL WEB
  B->>UI: Seleccionar CURS i codi de trobada
  UI->>Preview: GET ?codi=CURS
  Preview->>DB: SELECT trobades, vigència Madrid
  Preview-->>UI: Codis públics elegibles, sense claim
  B->>E: POST promocioATrobadaplicada i preu
  E->>U: acquire + receipt.begin; comprovar replay
  E->>P: validate, fromMeeting (sense combinar amb temporal)
  P->>DB: SELECT trobades, CURS, edició, període
  alt Fora d'abast / caducat / combinació prohibida
    E-->>B: 409 i alliberar mutex
  else Preflight autoritzat
    E->>U: start, IDPAG, correus previs
    E->>DB: BEGIN
    E->>P: assertCourseTariffBinding
    P->>DB: curs FOR SHARE
    E->>P: claimUnique(MEETING) és no-op
    E->>DB: INSERT inscripcions
    E->>P: insertPriceSnapshot
    P->>DB: preu FOR SHARE i trobades FOR SHARE
    P->>P: Comparar fingerprint i vigència
    P->>DB: INSERT course_enrollment_pricing_snapshot
    E->>U: receipt.complete
    E->>DB: COMMIT
    E-->>B: Matrícula amb prova MEETING, sense fer USED=1
  end
~~~

Aquesta variant **no** fa `UPDATE promocions.USED`, **no** acumula amb un temporal en el mateix checkout i rellegeix la fila activa sota lock abans de persistir el snapshot. El `trobades.DATA_INICI` històric és un `DATETIME` de calendari `Europe/Madrid`, no el `TIMESTAMP` de `promocions`; les dues polítiques horàries no són intercanviables.


## 4. Seqüència CURS — temporal UC-020c + UNIQUE ACUM1

~~~mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant UI as MostrarInscripcions
  participant P as PriceGuard
  participant G as PromotionGuard
  participant Q as SequentialQuote
  participant W as enviarInscripcio.php
  participant T as TemporalEnrollment
  participant E as StackedEvidence/SnapshotEnrollment
  participant U as UC107
  participant DB as MySQL WEB
  UI-->>B: Preview 100 a 80 per temporal
  B->>UI: Introduir cupó ACUM1 10%
  UI-->>B: Preview 100 a 80 a 72; TIPUS temporal
  B->>W: POST net 72 i codi
  W->>U: adquirir mutex i identificar replay
  W->>P: validate
  P->>G: validateStackedUnique
  G->>DB: Llegir fila única promocions
  G->>Q: calculate(10000,8000,cupó SQL)
  Q-->>P: 2000 primer descompte, 800 segon, net 7200
  P-->>W: Cotització validada i fingerprints
  W->>T: assertAvailable i selectedProof preliminar
  W->>E: assertAvailable
  W->>U: IDPAG i recuperació
  W->>DB: BEGIN
  W->>G: assertCourseTariffBinding
  G->>DB: curs FOR SHARE
  W->>T: selectedProof(lock=true)
  T->>DB: Bloquejar i rellegir regla temporal
  W->>G: claimUnique
  G->>DB: preu FOR SHARE + promocions FOR UPDATE
  G->>Q: Recalcular quote amb fila bloquejada
  G->>DB: UPDATE USED=1 CAS ACUM=1
  alt Prova/fingerprint diferent o CAS perdut
    W->>DB: ROLLBACK
    W->>U: recuperar/revisar
    W-->>B: Reconfirmar, no afirmar èxit
  else Autoritzat
    W->>DB: INSERT inscripcions A_PAGAR=72
    W->>E: freeze + insertPair
    E->>DB: INSERT temporal i stacked coupon snapshots
    W->>U: receipt.complete
    W->>DB: COMMIT
    W-->>B: Alta amb dues proves WEB
  end
~~~

Ni `freeze` ni `insertPair` fan COMMIT independent. L'actor client no pot ordenar dues reduccions diferents sense un snapshot servidor consistent.

## 5. Seqüència PAY/SIF — evidència i factura després de cobrament qualificat

~~~mermaid
sequenceDiagram
  autonumber
  participant Pay as PAY intenció/worker CURS
  participant Repo as LegacyCourseSnapshotRepository
  participant WEB as WEB MySQL només SELECT
  participant Policy as Temporal/StackedSnapshotPolicy
  participant Builder as LegacyCourseInvoicePayloadBuilder
  participant Guard as TemporalCourseInvoiceSnapshotGuard
  participant Alloc as Allocators de fraccions
  participant Split as InvoiceDiscountLineSplitter
  participant SIF as InvoiceService
  Pay->>Repo: loadCourseContextByIdpag(IDPAG)
  Repo->>WEB: SELECT inscripcions, curs i proves comercials
  alt TIPUS temporal amb flags SIF OFF o prova incompatible
    Repo-->>Pay: Conflict; rebutjar temporal net-only
  else UNIQUE/MEETING amb lector promocional OFF
    Repo-->>Pay: Pot no adjuntar discount
    Note over Pay,Repo: NO-GO de qualificació fiscal. Cal prova de la frontera; no presumir conflict.
  else Lector qualificat i prova coherent
    opt Temporal, opcionalment acumulat
      Repo->>Policy: fromRow temporal o fromRows temporal+stacked
      Policy-->>Repo: Prova WEB per ID_INSC/IDPAG i imports
    end
    Repo-->>Pay: Context amb discount acreditat
    Note over Pay,Builder: UC003/014/023 validen rebut bancari i cobertura abans de facturar
    Pay->>Builder: build(snapshot amb payment i confirmació)
    Builder->>Guard: assertReady; si stacked validar components i paid_before
    alt Import, origen o cobertura inconsistent
      Guard-->>Pay: Conflict; no emetre
    else Components coherents
      Builder->>Alloc: Calcular fraccions segons contracte congelat
      Alloc-->>Builder: Reduccions de la fracció
      Builder->>Split: split(producte brut i components)
      Split-->>Builder: Línies negatives separades sense doble descompte
      Builder-->>Pay: Payload fiscal
      Pay->>SIF: issueInvoice / issueCourseInstallmentInvoice
      SIF-->>Pay: Resultat fiscal SIF
    end
  end
~~~

Un callback posterior **no rellegeix** `promocions` per recalcular el preu original del cupó; el flux PAY consumeix la prova congelada de WEB. La protecció explícita per flags SIF OFF en el lector és diferent entre temporals i cupons sols/MEETING. No s'ha de declarar universalment `CONFLICT` fins qualificar la branca no temporal de `LegacyCourseSnapshotRepository::loadCourseContextByIdpag` i `LegacyCourseInvoicePayloadBuilder::discountSnapshot`. La dada SHA d'un snapshot és integritat/correlació, **no** autorització fiscal ni signatura AEAT.


## 6. Classes runtime i responsabilitat

~~~mermaid
classDiagram
  direction LR
  class CourseRegistrationPriceGuard {
    +validate()
    +baseTariffProof()
    +assertPayablePromotionalEnrollment()
  }
  class CourseRegistrationPromotionGuard {
    +validate()
    +validateStackedUnique()
    +claimUnique()
    +insertPriceSnapshot()
    +assertCourseTariffBinding()
  }
  class CoursePromotionClaimFingerprint {
    +fingerprint()
    +matches()
  }
  class CoursePromotionSequentialQuote {
    +calculate()
  }
  class PersonalPromotionPreview {
    +render()
  }
  class MeetingPromotionPreview {
    +fromRow()
  }
  class CourseTemporalPromotionEnrollment {
    +assertAvailable()
    +selectedProof()
    +insertSnapshot()
  }
  class CourseTemporalStackedEvidence {
    +freeze()
  }
  class CourseTemporalStackedSnapshotEnrollment {
    +assertAvailable()
    +insertPair()
  }
  class Uc107EnrollmentReceipt {
    +begin()
    +complete()
  }
  class LegacyCourseSnapshotRepository {
    +loadCourseContextByIdpag()
  }
  class TemporalCourseStackedSnapshotPolicy {
    +fromRows()
  }
  class TemporalCourseInvoiceSnapshotGuard {
    +assertTrustedStackedComponents()
    +assertReady()
  }
  class LegacyCourseInvoicePayloadBuilder {
    +build()
  }
  CourseRegistrationPriceGuard ..> CourseRegistrationPromotionGuard : cotitza
  CourseRegistrationPromotionGuard ..> CoursePromotionClaimFingerprint : verifica
  CourseRegistrationPromotionGuard ..> CoursePromotionSequentialQuote : acumula
  CourseTemporalStackedSnapshotEnrollment ..> CourseTemporalStackedEvidence : prova
  LegacyCourseSnapshotRepository ..> TemporalCourseStackedSnapshotPolicy : valida
  LegacyCourseInvoicePayloadBuilder ..> TemporalCourseInvoiceSnapshotGuard : fiscal
~~~

## 7. Estats i recuperació — dos recursos diferents

~~~mermaid
stateDiagram-v2
  [*] --> Disponible: promocions.USED=0
  Disponible --> Preview: Consulta sense reserva
  Preview --> Disponible: Descarta/el codi no és vàlid
  Preview --> Bloquejat: UC107, BEGIN, SELECT FOR UPDATE
  Bloquejat --> Disponible: ROLLBACK WEB
  Bloquejat --> MatriculaDurable: CAS USED=1, INSERT, snapshots, COMMIT
  MatriculaDurable --> PagamentPendent: Alta sense confirmació bancària
  PagamentPendent --> Pagat: Redsys qualificat
  PagamentPendent --> PagamentNoConfirmat: Redsys KO/timeout
  PagamentNoConfirmat --> PagamentPendent: Recuperació UC106/107
  Pagat --> EvidenciaFiscal: PAY/SIF valida snapshot i emet
  EvidenciaFiscal --> [*]
  note right of MatriculaDurable
    USED=1 no es desfà per KO bancari.
    No és el mateix que un crèdit/saldo.
  end note
~~~

Aquest és un diagrama d'estats **lògic** de la relació entre cupó i matrícula, no una nova taula de màquina d'estats a WEB. Incidències de COMMIT incert requereixen consulta de rebut UC107, no un segon consum cegament.

## 8. Dades i associacions — snapshot WEB vs factura PAY

~~~mermaid
erDiagram
  PREU ||--o{ CURS : referencia_tarifa
  CURS ||--o{ INSCRIPCIONS : matricules
  PROMOCIONS ||--o| COURSE_ENROLLMENT_PRICING_SNAPSHOT : unica_si_aplicada
  TROBADES ||--o{ COURSE_ENROLLMENT_PRICING_SNAPSHOT : meeting_reutilitzable
  INSCRIPCIONS ||--o| COURSE_ENROLLMENT_PRICING_SNAPSHOT : cupo_sol
  INSCRIPCIONS ||--o| COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT : temporal
  INSCRIPCIONS ||--o| COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT : acumulacio
  COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT ||--o| COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT : correlacio
  INSCRIPCIONS {
    int ID_INSC PK
    int IDPAG
    decimal A_PAGAR
    int TIPUS_DESC
  }
  TROBADES {
    int ID PK
    string CODI_DESCOMPTE
    string CURS_DESCOMPTE
    datetime DATA_INICI
  }
  PROMOCIONS {
    int ID PK
    string CODI_DESCOMPTE
    int USED
    int ACUM
    int TIPUS_CALC
  }
  COURSE_ENROLLMENT_PRICING_SNAPSHOT {
    int ID_INSC PK
    int IDPAG
    decimal BASE_AMOUNT
    decimal DISCOUNT_AMOUNT
    decimal NET_AMOUNT
    string DISCOUNT_KIND
  }
  COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT {
    int ID_INSC PK
    int IDPAG
    string RULE_FINGERPRINT
  }
  COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT {
    int ID_INSC PK
    int IDPAG
    string COUPON_ROW_FINGERPRINT
  }
~~~

Relacions **lògiques**, no afirmació que existeixin FKs entre hosts ni que aquest sigui el DDL exhaustiu; les columnes exactes i els triggers es comproven a les migracions versionades i al `information_schema` físic. Els snapshots WEB han de ser immutables i coincidir amb `A_PAGAR`.

## 9. Components WEB / PAY / externs

~~~mermaid
flowchart LR
  B["Navegador comprador WEB"] -->|"POST UNIQUE personal"| P1["obtenirDadesPromo.php"]
  B -->|"GET MEETING públic"| P2["obtenirCodisPromo.php"]
  P1 --> CAT[("WEB MySQL: promocions")]
  P2 --> MEET[("WEB MySQL: trobades")]
  B -->|"POST alta mateix origen"| WR["enviarInscripcio.php"]
  WR --> PG["PriceGuard / PromotionGuard"]
  PG --> CAT
  PG --> MEET
  WR --> U["UC106/107: mutex, receipt, IDPAG, SMTP"]
  WR --> WDB[("WEB MySQL: curs, preu, inscripcions i snapshots")]
  PG --> WDB
  B -->|"checkout posterior"| PAY["PAY: intenció CURS"]
  PAY -->|"SELECT per IDPAG"| READ["LegacyCourseSnapshotRepository"]
  READ -.->|"lectura WEB autoritzada"| WDB
  PAY --> BANK["Redsys"]
  BANK -->|"callback"| WORKER["PAY/SIF: validació, worker UC003"]
  WORKER --> FISC["SIF: guàrdies fiscals, builder i emissor"]
  READ -.->|"font comercial congelada"| FISC
  FISC --> SIFDB[("BD fiscal SIF")]
  FISC --> AEAT["Cua, PDF/QR i AEAT segons altres UC"]
~~~

Les fletxes entre WEB i PAY descriuen una **frontera de lectura que s'ha de qualificar**: no pressuposen un JOIN entre servidors, grants operatius o una release desplegada. La transacció de matrícula WEB no valida ni substitueix el callback bancari PAY. Els dos previews no prometen elegibilitat ni import definitiu.


## 10. Activitat de previsualització per endpoint (UC-117 i UC-020c relacionats)

~~~mermaid
flowchart TD
  U(["Canviar curs, edició, document o codi"]) --> V["JS incrementa uc020RequestVersion"]
  V --> T{"Tipus de promoció"}
  T -->|UNIQUE personal| P["POST obtenirDadesPromo.php amb document, curs, hores, edició"]
  T -->|MEETING públic| G["GET obtenirCodisPromo.php?codi=CURS"]
  P --> PV["PersonalPromotionPreview sense DNI de titular"]
  G --> GV["MeetingPromotionPreview, calendari Europe/Madrid"]
  PV --> C{"Resposta AJAX continua vigent?"}
  GV --> C
  C -->|No| OLD(["Ignorar la resposta obsoleta"])
  C -->|Sí| A{"Requereix recalcular temporal ACUM1?"}
  A -->|Sí| TEMP["GET calcularPreu.php amb context; doc encara al GET"]
  A -->|No| SOLO["Mostrar proposta sobre tarifa base"]
  TEMP --> VALID{"TIPUS=0 o 11..99 i net coherents?"}
  VALID -->|No| ERR(["Rebutjar preview; no confirmar preu"])
  VALID -->|Sí| QUOTE["Aplicar cupó al primer net"]
  SOLO --> QUOTE
  QUOTE --> R{"ACUM0 reemplaça oferta més barata?"}
  R -->|Sí| WARN["Advertir pujada al modal"]
  R -->|No| SHOW["Mostrar preu provisional"]
  WARN --> SHOW
  SHOW --> SEND(["POST d'alta torna a validar l'oferta"])
~~~

L'endpoint `calcularPreu.php` continua portant `doc` al GET en aquest recorregut del navegador; això és un **pendent de privadesa**, no una prova que el risc s'hagi resolt. El preview personal que rep `document` via POST no és autorització per reclamar un codi.

## 11. Seqüència de replay, fallades SMTP i COMMIT incert

~~~mermaid
sequenceDiagram
  autonumber
  actor B as Comprador
  participant E as enviarInscripcio.php
  participant U as UC107 mutex/rebut
  participant J as UC106 journal/IDPAG
  participant WEB as WEB MySQL
  participant Mail as SMTP
  B->>E: POST amb capacitat i payload
  E->>U: acquire + receipt.begin
  alt Replay d'una matrícula COMMITTED coherent
    U-->>E: Comprovant original
    E-->>B: Mateix ID; sense altre claim, IDPAG o correu
  else Intent nou després de validar preu i drets
    E->>J: start i reservar IDPAG
    E->>Mail: Correu previ de recuperació
    alt Fallada abans de BEGIN
      E->>U: release/review
      E-->>B: No declarar matrícula nova ni claim consumit
    else Continuar alta
      E->>WEB: BEGIN, locks, claim si UNIQUE, INSERT i snapshots
      alt Fallada dins transacció
        E->>WEB: ROLLBACK
        E->>U: release i deixar traça recuperable
        E-->>B: Revisar estat abans de reintentar
      else COMMIT real
        E->>U: receipt.complete i confirmació durable
        E->>WEB: COMMIT
        E->>Mail: Correus habituals postcommit
        alt Fallada després del COMMIT
          E->>U: Reconciliar intent/receipt existent
          E-->>B: No repetir alta ni alliberar USED cegament
        else Comunicacions confirmades
          E-->>B: Rebut de matrícula durable
        end
      end
    end
  end
~~~

`USED=1`, `inscripcions`, prova comercial i `receipt.complete` s'escriuen en la transacció WEB. Els correus SMTP, la reserva prèvia d'IDPAG i Redsys **no** s'hi inclouen. En una resposta incerta cal consultar el rebut UC107; Redsys KO després del COMMIT no desfà automàticament el codi.

## 12. Perspectives exigides: ORIGINAL, DESENVOLUPAT, FINAL i PRODUCCIÓ

| Vista | Referència | Límits d'evidència |
| --- | --- | --- |
| ORIGINAL / contrast llegat | `original/web/ajax/enviarInscripcio.php`, `original/web/ajax/calcularPreu.php` i `codi-drive/web-actual/` | Els exemples antics fan un `UPDATE USED=1` sense el contracte de la transacció actual; l'original no equival necessàriament al productiu desplegat. |
| DESENVOLUPAT integrat | `web/` + `sif/` a main; integració #1097 i documentació #1127 | Els 13 diagrames representen el codi desenvolupat, no una execució física E2E. |
| FINAL objectiu | WEB preu + snapshot immutable; PAY/SIF cobrament i emissió; UC106/107 recuperació | El codi està integrat, però manca validar índexs, grants, dades, flags, concurrència real, privadesa i fiscalitat. |
| ACTUAL PRODUCCIÓ | Codi i esquemes efectivament desplegats (encara sense comprovació) | **NO VERIFICAT**: GitHub main no substitueix el SHA i la configuració del hosting. |

L'UML de l'arxiu històric a `documentacio-pendent-validacio/07-uml-integrat/uc-020d-aplicar-codi-promocional.md` es manté per traçabilitat, però la proposta de consumir el dret **després** del callback està **SUPERADA PER** aquesta representació del runtime real, que fa el claim UNIQUE dins la matrícula WEB. Vegeu la [matriu de revisió i cobertura](uc-020d-revisio-cobertura-uml-2026-10-18.md).

### Traçabilitat de verificació

La prova documental `web/tests/uc020d_postmerge_documentation_contract_test.cjs` comprova fonts i presència de les vistes, però no substitueix parsers UML complets ni renders. Els regressions de codi existents `run-uc020d-pure.php`, `uc020d_main_forwardport_contract_test.cjs` i `uc020cd_end_to_end_source_contract_test.cjs` cobreixen parts de les invariants. **No donar-les per executades en aquest baseline sense evidència d'execució nativa.** Els tests del front propietari #1052/#956/#978/#1089/#1115 pendents de consolidació no s'han copiat a aquesta PR.
