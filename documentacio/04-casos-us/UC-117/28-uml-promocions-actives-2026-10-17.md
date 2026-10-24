# UC-117 · UML complementari del tram de promocions actives (17/10/2026)

**Perímetre:** preview personal i MEETING + validació comercial UNIQUE/MEETING, enllaç amb UC-020c/d; **exclou REGALA/UC-017/UC-018/GIFT (APARCAT)**. Aquest document revalida només codi disponible a `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6` i el canvi acotat de la branca de consolidació. No és un model d'entorn desplegat, ni una promoció de l'UML històric de `documentacio-pendent-validacio/`.

**Fonts de veritat:** `web/ajax/obtenirDadesPromo.php`, `web/ajax/obtenirCodisPromo.php`, `web/inc/PersonalPromotionPreview.php`, `web/inc/MeetingPromotionPreview.php`, `web/js1619773569/mostrarInscripcions.min.js`, `web/ajax/enviarInscripcio.php`, `web/inc/CourseRegistrationPriceGuard.php`, `web/inc/CourseRegistrationPromotionGuard.php`, decisions `DEC-UC020C-2026-10-17-02` i [UML UC-020d ja integrat](../UC-020/uc-020d-uml-integrat-main-2026-10-17.md).

## 1. Casos d'ús i fronteres

~~~plantuml
@startuml
left to right direction
actor "Comprador / Alumne" as Buyer
rectangle "WEB · informació" {
  usecase "Consultar codi personal" as PreviewPersonal
  usecase "Consultar oferta MEETING" as PreviewMeeting
  usecase "Mostrar preu provisional" as Quote
}
rectangle "WEB · autoritat comercial" {
  usecase "Validar titular, vigència i preu" as Validate
  usecase "Reconfirmar ACUM0 / variació" as Confirm
  usecase "Reclamar UNIQUE sota lock" as Claim
  usecase "Registrar matrícula i snapshot" as Persist
}
rectangle "PAY/SIF · consumidor posterior" {
  usecase "Llegir prova de preu congelada" as ReadProof
}
Buyer --> PreviewPersonal
Buyer --> PreviewMeeting
Buyer --> Quote
Buyer --> Confirm
Buyer --> Persist
Persist .> Validate : <<include>>
Persist .> Claim : <<include>> UNIQUE
Persist .> ReadProof : <<precedeix>>
@enduml
~~~

Els previews **no** fan claim ni accés fiscal ni confirmen la identitat del comprador. `Claim` només s'aplica a UNIQUE. El consumidor PAY/SIF no ha de refer el preu des del DOM.

## 2. Seqüència de previsualització personal · GET no admès

~~~mermaid
sequenceDiagram
  autonumber
  actor Alumne
  participant UI as JS mostrarInscripcions
  participant API as POST obtenirDadesPromo.php
  participant WEBDB as WEB MySQL promocions
  participant P as PersonalPromotionPreview
  Alumne->>UI: Introdueix codi i dades del curs
  UI->>API: POST promo,codi,hores,edicio,document
  API->>WEBDB: SELECT per CODI_DESCOMPTE = ?
  WEBDB-->>API: Una fila, inclou VALID_NOW SQL
  alt Mètode incorrecte, no hi ha fila única o criteri invàlid
    API-->>UI: 0, cap identitat exposada
  else Titular, USED, curs, edició i VALID_NOW correctes
    API->>P: render(row,document,curs,hores,edicio)
    P-->>API: 11 camps, DNI buit, ACUM 0 o 1
    API-->>UI: Preview informatiu
    UI-->>Alumne: Import estimat subjecte a validació posterior
  end
~~~

**Regla del helper promocionat:** `ACUM=1` és vàlid com a atribut d'un únic codi personal en preview, però **no és autorització de dues reduccions**; validació i preu final pertanyen al POST de matrícula.

## 3. Seqüència MEETING · consulta GET i no consum

~~~mermaid
sequenceDiagram
  autonumber
  actor Alumne
  participant UI as JS
  participant API as GET obtenirCodisPromo.php
  participant WEBDB as WEB MySQL trobades
  participant P as MeetingPromotionPreview
  Alumne->>UI: Selecciona curs
  UI->>API: GET ?codi=CURS
  API->>WEBDB: SELECT exacte, hora Madrid, ESTAT=1
  WEBDB-->>API: Registres candidats
  loop Cada fila
    API->>P: fromRow(curs,codi,abast,inici,nowMadrid)
    P-->>API: Codi validat o null
  end
  API-->>UI: Codis vàlids separats per coma
  UI-->>Alumne: Promoció temporal disponible
  Note over UI,WEBDB: Cap reserva ni UPDATE en aquesta consulta
~~~

## 4. Activitat d'alta comercial · autoritat WEB

~~~mermaid
flowchart TD
    A["Usuari confirma promoció i import mostrat"] --> B["POST enviarInscripcio.php"]
    B --> C["PriceGuard: preu i titular de WEB"]
    C --> D{"Oferta confirmada?"}
    D -->|No| E["Fallada o nova confirmació"]
    D -->|Sí| F{"Tipus promocional"}
    F -->|UNIQUE ACUM1 + temporal admès| G["Net temporal + cupó seqüencial"]
    F -->|UNIQUE ACUM0 o sol| H["Cupó sobre tarifa base / substitució"]
    F -->|MEETING| I["Revalidació exacta de trobada"]
    G --> J["Transacció WEB amb mutex UC107"]
    H --> J
    I --> J
    J --> K["Relectura sota lock i proves"]
    K --> L{"Proves i import consistents?"}
    L -->|No| M["ROLLBACK i incidència"]
    L -->|Sí, UNIQUE| N["CAS USED=1 dins transacció"]
    L -->|Sí, MEETING| O["No marcar promocions.USED"]
    N --> P["Matrícula + prova de preu immutable"]
    O --> P
    P --> Q["COMMIT"]
    Q --> R["Rebut, comunicacions i recuperació UC106/107"]
    R --> S["PAY/SIF llegeix prova quan correspon"]
~~~

**No desmarcar `USED=1` automàticament per fallada Redsys** si la matrícula ja ha fet COMMIT. La seqüència fiscal i els guards del càlcul complet es conserven a l'UML UC-020c/d integrat, no es dupliquen aquí.

## 5. Classes i dades del tram actiu

~~~mermaid
classDiagram
  class PersonalPromotionPreview {
    +render(row, document, course, hours, edition) string
    -integer(value) int
    -money(value) bool
  }
  class MeetingPromotionPreview {
    +fromRow(course, rawCode, rawScope, rawStart, now) string
  }
  class CourseRegistrationPriceGuard {
    +promotionClaims(posted) array
    +validate(db, priceId, ...) array
  }
  class CourseRegistrationPromotionGuard {
    +singleCodeAccumulation(value) int
    +validate(db, ...) array
    +validateStackedUnique(db, ...) array
    +claimUnique(db, promotion) void
    +insertPriceSnapshot(db, ...) void
  }
  class CoursePromotionSequentialQuote {
    +calculate(baseCents, temporalNetCents, couponRule) array
  }
  class PromoQueryResult {
    <<read model>>
    +CODI_DESCOMPTE
    +DNI
    +CURS
    +MES
    +USED
    +ACUM
    +VALID_NOW_SQL
  }
  CourseRegistrationPromotionGuard ..> CoursePromotionSequentialQuote : càlcul acumulat
  PersonalPromotionPreview ..> PromoQueryResult : lectura
  CourseRegistrationPromotionGuard ..> PromoQueryResult : relectura i claim
  CourseRegistrationPriceGuard ..> CourseRegistrationPromotionGuard : oferta autoritativa
~~~

`VALID_NOW_SQL` és un camp calculat en el `SELECT`, **no una columna persistent** de `promocions`. El claim real escriu `promocions.USED` només després d'una relectura i dins la transacció WEB.

El helper del preview no té cap mètode `consume` o `release`. No existeix cap nova taula `commercial_entitlement` que sigui necessària per a aquest tram de promocions WEB.

## 6. Estats UNIQUE en el registre WEB

~~~mermaid
stateDiagram-v2
    [*] --> Available: USED=0 i elegible
    Available --> Previewed: Consulta sense mutació
    Previewed --> Available: Tornar a editar / preview caducat
    Available --> ClaimedInTxn: claim USED=1 sota lock
    Previewed --> ClaimedInTxn: validació servidor i claim
    ClaimedInTxn --> Available: rollback de la transacció
    ClaimedInTxn --> Enrolled: COMMIT matrícula + snapshot
    Enrolled --> PaymentPending: Sense pagament encara
    Enrolled --> Paid: Cobrament acreditat posterior
    PaymentPending --> Paid: Conciliació/cobrament
    PaymentPending --> PaymentPending: Redsys KO no reinicia USED
~~~

`Enrolled`, `PaymentPending` i `Paid` són etiquetes de lectura del procés transversal, **no** valors nous de `promocions.USED` ni una màquina d'estats que calgui migrar. MEETING és reutilitzable segons la prova comercial i queda fora del consum `USED`.

## 7. Control de la release i històric

~~~mermaid
flowchart LR
    HIST["original/ i codi-drive/ preservats"] -. "només contrast" .-> AUD["Guard read-only #1106"]
    WEB["web/ajax canònic"] --> AUD
    MAN["sif/config/pay-domain-deployment.json"] --> AUD
    AUD --> R{"Endpoints retirats?"}
    R -->|Sí| FAIL["FAIL: bloqueig de paquet"]
    R -->|No| PASS["PASS estàtic; no és GO d'entorn"]
~~~

**Precisió documental:** en un diagrama d'activitats de l'UML UC-020d es va etiquetar genèricament `POST obtenirDadesPromo.php o obtenirCodisPromo.php`; les rutes comprovades són **POST personal** i **GET MEETING**. Aquesta vista complementària corregeix el contrast sense modificar els UML compartits del front propietari.

**Proves d'entorn, MySQL real, flags i desplegament: NO EXECUTATS.** Els diagrames són una traça de codi; no certifiquen comportament productiu. Veure [dossier de consolidació](27-consolidacio-promocions-actives-2026-10-17.md).
