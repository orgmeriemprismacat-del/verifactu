# UC-002 — UML operativa i fronteres verificades a main (29/10/2026)

> **Baseline de codi:** [main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7). Diagrames **derivats d'inspecció estàtica**, no d'execució de la UC, ni d'un entorn desplegat. Consulteu [auditoria i matriu](2026-10-29-auditoria-documental-main.md) i [UML històric de 09/10](02-contraste-semantic-modal-i-uml-2026-10-09.md).

**Abast real:** UC-002 és l'assignació d'un CHARGE manual/transferència a una F1/sèrie A **ja emesa**. UC-023 té l'emissió de primera factura; UC-047 gestiona resum/projecció; UC-058 gestiona avís/rebut. Els casos especials, devolucions, reclamacions, compensacions i `SAVE_SEND` no passen com si fossin un CHARGE ordinari.

**Criteri UML:** l'activitat, la seqüència, els estats, els components i l'ER lògic són necessaris per la concurrència SIF, l'ACK/recuperació, l'aïllament monetari, els bloquejos de publicació i l'enllaç de dades. Els actors i les relacions de casos d'ús queden descrits en el dossier i a la fitxa/UML històric, però el seu «ACTUAL» és del 09/10. **No es necessita diagrama de desplegament específic**, perquè s'aplica [la topologia comuna](../../../sif/config/ENVIRONMENTS.md). Els noms de classe i fitxer citats són els del codi auditat. L'estat representat com «futur cutover» és **condicional, NO ACTIVAT**.

## 0. Diagrama de casos d'ús i límits del sistema

Aquest diagrama de casos d'ús es representa com a **Mermaid flowchart amb nodes de cas d'ús** per ser visible a GitHub. Les fletxes discontínues indiquen **dependència o derivació a una altra UC**, no afirmacions d'herència UML ni endpoints oberts. **El límit Intranet actual continua 503**.

```mermaid
flowchart LR
  OP["Operador autoritzat d'Intranet"]
  SEC["Responsable / Secretaria"]
  WEB["Sistema WEB (projecció)"]
  SIF["PAY / SIF"]
  subgraph UI["Frontera d'Intranet — actualment HTTP 503"]
    READ(["Consultar factures i cobrament de la matrícula"])
    UC002(["UC-002 · Registrar CHARGE sobre F1/A existent"])
    NOTES(["Desar observacions textuals"])
    SEND(["SAVE_SEND · Enviar acord — PROHIBIT"])
  end
  subgraph DEP["Altres casos d'ús amb propietat pròpia"]
    UC023(["UC-023 · Primera F1 i fraccions"])
    UC047(["UC-047 · Projecció / resum WEB"])
    UC058(["UC-058 · Rebut confirmat"])
    UC025(["UC-025 · Conciliació de rebuts"])
    UC024(["UC-024 · Reclamació"])
    UC006(["UC-006 · Devolució"])
    UC105(["UC-105 · Redistribució / repartiment"])
  end
  OP --> READ
  OP --> UC002
  OP --> NOTES
  OP -. "no accessible" .-> SEND
  SEC -. "acord de destinataris, no habilitació" .-> SEND
  READ -. "consulta signada, sense mutació" .-> SIF
  UC002 -->|"HMAC; CHARGE únic"| SIF
  UC002 -. "primera factura fora d'UC-002" .-> UC023
  UC002 -. "TPV / rebut conflictiu" .-> UC025
  UC002 -. "reclamació" .-> UC024
  UC002 -. "devolució" .-> UC006
  UC002 -. "reassignar" .-> UC105
  SIF -. "després COMMIT; flags OFF" .-> UC047
  UC047 -. "WEB actualitzat" .-> WEB
  UC047 -. "resum VERIFIED" .-> UC058
  NOTES -. "només WEB; HOLD_POLICY" .-> WEB
```

**Actors externs i responsabilitats:** operador d'Intranet (consulta i ordres preparades); responsable/Secretaria com a destinataris o verificadors del canal d'acords, no autoritzadors automàtics de CHARGE; WEB com a consumidor derivat; PAY/SIF com a font de veritat econòmica. **No hi ha accés directe AEAT per aquest CHARGE**, perquè no s'emet cap factura nova; l'emissor UC-023 té les seves obligacions fiscals pròpies.

**No duplicar diagrames transversals:** desplegament a `sif/config/ENVIRONMENTS.md`; facturació F1/hash/AEAT a la documentació del SIF; devolucions/rectificatives als dossiers propietaris. La referència històrica a `02-contraste-semantic-modal-i-uml-2026-10-09.md` es conserva com a fotografia del 09/10, no com a diagrama vigent.

## 1. Activitat — barrera actual i flux preparatori

```mermaid
flowchart TD
  A["Operador obre Passar pagaments / Consulta alumne"] --> G{"És la ruta canònica d'Intranet actual?"}
  G -->|"Sí, ara a main"| X["HTTP 503 predispatch: cap cobrament"]
  G -->|"Només després de cutover separat i acceptat"| P["Sessió, rol, CSRF i lectura servidor"]
  P --> C{"Factura F1 / sèrie A / ISSUED i CURS ordinari?"}
  C -->|"No"| R["Revisió o ruta pròpia: UC-023, UC-024, UC-006, UC-105, PACK/GRUP/USOC"]
  C -->|"Sí"| D["Referència externa i import; HMAC SIF, identitat idempotent"]
  D --> E{"Rebut i assignació sota locks vàlids?"}
  E -->|"No / ambigu"| F["409 / error tipificat: no crear CHARGE"]
  E -->|"Duplicat coherent"| U["REUSED: mateix UUID_PAYMENT"]
  E -->|"Nou confirmat"| W["PaymentActionGateway + PaymentService + assignació de fons"]
  W --> K["COMMIT SIF: UUID_PAYMENT original"]
  U --> K2["Identitat original confirmada; cap segon CHARGE"]
  K --> J{"Projecció WEB habilitada i coherent?"}
  K2 --> J
  J -->|"No / error"| Q["PENDING / REVIEW, retry_payment=false"]
  J -->|"Sí"| V["Projector WEB posterior al COMMIT"]
  V --> S{"ACK WEB mateix rebut i resum UC-047 VERIFIED?"}
  S -->|"No"| Q
  S -->|"Sí"| N{"Flags d'outbox UC-058 habilitats?"}
  N -->|"No"| Q
  N -->|"Sí"| O["Outbox de rebut UC-058: QUEUED_OR_REUSED"]
  O --> T["Worker de notificació independent; cap SMTP inline al CHARGE"]
```

**Lectura:** el camí que avui és accessible per aquests endpoints d'Intranet acaba a **503**. La resta descriu el codi preparat i l'objectiu de cutover, no una capacitat de producció. Un `REUSED` exigeix l'assignació original coherent abans de cap projecció.

## 2. Seqüència — transacció SIF, postcommit i recuperació

```mermaid
sequenceDiagram
  autonumber
  actor Operador
  participant UI as Intranet (controllers UC-002)
  participant SIF as PAY /api/payments/register.php
  participant TX as SIF DB + PaymentActionGateway
  participant WEB as Uc002WebPaymentProjectionRuntime
  participant SUM as UC-047 summary/runtime
  participant OUT as UC-058 outbox
  Operador->>UI: Consulta / nou pagament
  alt Estat real de main: barrera de publicació
    UI-->>Operador: HTTP 503; cap dispatch
  else Només després de cutover i autorització separada
    UI->>UI: Sessió, rol, CSRF; relectura autoritativa
    UI->>SIF: POST HMAC + UUID command + referència / factura
    SIF->>TX: BEGIN; lock factura F1/A; validar rebut i cobertura
    alt Conflicte o cas fora d'abast
      TX-->>SIF: Error tipificat; rollback / sense CHARGE
      SIF-->>UI: 4xx/5xx coherent
    else Rebut existent coherent o nou CHARGE
      TX->>TX: Idempotència, payment_transaction, payment_allocation i fons
      TX-->>SIF: COMMIT + UUID_PAYMENT original
      opt Flag WEB UC-002 habilitat, per defecte OFF
        SIF->>WEB: afterCommit(UUID_PAYMENT)
        WEB-->>SIF: PROJECTED / PENDING
        opt PROJECTED i flags de UC-047/UC-058 habilitats, per defecte OFF
          SIF->>SUM: resum del rebut original
          SUM-->>SIF: VERIFIED o PENDING_OR_REVIEW
          opt Resum VERIFIED
            SIF->>OUT: Encolar o reutilitzar avís del rebut
            OUT-->>SIF: QUEUED_OR_REUSED / PENDING
          end
        end
      end
      SIF-->>UI: UUID_PAYMENT i estats postcommit tipificats
    end
  end
  Note over SIF,OUT: Un error WEB / UC-047 / UC-058 després del COMMIT no esdevé pagament fallit
  Note over UI,SIF: ACK perdut: consultar/recuperar UUID original; no repetir un CHARGE
```

**Fonts:** `intranet/ajax/alumnes/efectuarPagament.php` (503); `sif/public/api/payments/register.php`; `sif/src/Service/{PaymentActionGateway,PaymentService,Uc002ManualInvoiceScopeGuard,OrderedEnrollmentPaymentPlan,Uc002WebPaymentProjectionRuntime,Uc002OrdinaryManualReceiptPostcommitRuntime}.php`; `sif/scripts/recover-uc002-web-payment.php`.

## 3. Estats — conceptuals i separats per responsabilitat

```mermaid
stateDiagram-v2
  direction LR
  state "Frontera Intranet" as UI {
    [*] --> CLOSED_503
    CLOSED_503 --> FUTURE_OPEN : només cutover aprovat; NO ACTUAL
  }
  state "Comanda/cobrament SIF" as P {
    [*] --> REQUESTED
    REQUESTED --> REJECTED : validació/autorització fallida
    REQUESTED --> CONFIRMED : COMMIT CHARGE original
    REQUESTED --> REUSED : idempotència coherent
    REQUESTED --> REVIEW : ACK ambigu/conflicte
    REUSED --> CONFIRMED : identitat original confirmada
  }
  state "Després del COMMIT" as PC {
    [*] --> PENDING
    PENDING --> PROJECTED : ACK WEB correcte
    PENDING --> REVIEW_POST : error/ACK contradictori
    PROJECTED --> SUMMARY_VERIFIED : UC-047 correcte
    PROJECTED --> REVIEW_POST : error UC-047
    SUMMARY_VERIFIED --> QUEUED_OR_REUSED : UC-058 activa
    SUMMARY_VERIFIED --> PENDING_NOTICE : UC-058 OFF/error
  }
```

**Advertiment:** el gràfic és un mapa **conceptual de resultats i guardes**, no declara que existeixi una columna SQL comuna amb tots aquests valors ni que `FUTURE_OPEN` s'hagi produït. `PENDING_NOTICE`, `REVIEW_POST` i `FUTURE_OPEN` són etiquetes documentals. La persistència real és separada en pagaments, assignacions, incidències, projecció i outbox. `QUEUED_OR_REUSED` **no** significa correu enviat.

## 4. Components — propietaris i fronteres de responsabilitat

```mermaid
flowchart LR
  subgraph I["INTRANET: UI actualment 503"]
    PAGE["alumnes-pagaments.php"]
    CTRL["efectuarPagament.php / uc002ModalConsulta.php"]
    MODEL["SifPaymentWorkspace"]
    NOTES["uc002ObservacionsPagament.php 503; SAVE_SEND 403"]
    PAGE --> CTRL
    CTRL -. "unreachable avui" .-> MODEL
  end
  subgraph S["PAY / SIF"]
    API["public/api/payments/register.php"]
    FISCAL["Uc002ManualInvoiceScopeGuard"]
    PLAN["OrderedEnrollmentPaymentPlan"]
    GATE["PaymentActionGateway"]
    PM["PaymentService"]
    FUND["PaymentEnrollmentFundAllocationService"]
    WEBP["Uc002WebPaymentProjectionRuntime"]
    POST["Uc002OrdinaryManualReceiptPostcommitRuntime"]
    API --> FISCAL
    API --> PLAN
    API --> GATE
    GATE --> PM
    API --> FUND
    API -. "després COMMIT, flags OFF" .-> WEBP
    API -. "després projecció, flags OFF" .-> POST
  end
  subgraph D["Dades i subfluxos compartits"]
    DB[("BD SIF")]
    WDB[("BD WEB")]
    U47["UC-047 resum versionat"]
    U58["UC-058 outbox rebut"]
    U23["UC-023 primera F1 + CHARGE: ruta pròpia"]
  end
  MODEL -. "client intern HMAC postcutover" .-> API
  GATE --> DB
  FUND --> DB
  WEBP --> WDB
  POST --> U47
  U47 --> WDB
  POST --> U58
  NOTES -. "notes WEB HOLD; sense diners" .-> WDB
  U23 -. "no usar registre UC-002 per primera F1" .-> DB
```

**Propietat:** un sol escriptor monetari SIF, no un writer nou per cada pantalla. **Precisió del cablejat:** el controlador `register.php` invoca per separat el guard fiscal, la derivació opcional del pla, `PaymentActionGateway`→`PaymentService` i la persistència de fons, dins la transacció del gateway; **`PaymentService` no crida directament `PaymentEnrollmentFundAllocationService`**. Aquestes fletxes representen invocacions reals i no una simple dependència conceptual. Els marcadors discontinus poden representar dependència preparada però **inaccessible o opt-in OFF**; no un camí operatiu validat. Les comunicacions AEAT/QR/PDF són propietat del **servei global d'emissió fiscal**, no del CHARGE ordinari d'UC-002.

## 5. Dades — ER lògic de traçabilitat (no DDL certificada)

```mermaid
erDiagram
    FACTURA ||--o{ FACTURA_LINIA : contingut
    FACTURA ||--o{ FACT_RELS : procedencia_comercial
    FACTURA ||--o{ PAYMENT_ALLOCATION : cobrament_assignat
    PAYMENT_TRANSACTION ||--o{ PAYMENT_ALLOCATION : assignacions
    PAYMENT_TRANSACTION ||--o{ ENROLLMENT_FUND_MOVEMENT : tracabilitat_fons
    UC002_PAYMENT_NOTE_COMMAND ||--o| UC002_PAYMENT_NOTE_OUTBOX : intent_retingut
    FACTURA {
      string UUID_FACTURA
      string TIPUS_FACTURA
      string TIPUS_SERIE
      string ESTAT_FACTURA
    }
    PAYMENT_TRANSACTION {
      string UUID_PAYMENT
      string IDEMPOTENCY_KEY
      string ESTAT
      string METODE
    }
    PAYMENT_ALLOCATION {
      string UUID_PAYMENT
      string UUID_FACTURA
      decimal IMPORT_ASSIGNAT
    }
    FACTURA_LINIA {
      string UUID_FACTURA
      string SOURCE_TYPE
      string SOURCE_ID
    }
    FACT_RELS {
      string UUID_FACTURA
      string SOURCE_TYPE
    }
    ENROLLMENT_FUND_MOVEMENT {
      string UUID_PAYMENT
      string UUID_FACTURA
    }
    UC002_PAYMENT_NOTE_COMMAND {
      string COMMAND_UUID
      int ID_INSC
    }
    UC002_PAYMENT_NOTE_OUTBOX {
      string COMMAND_UUID
      string STATUS
    }
```

**Important:** és un mapa conceptual de dependències i camps referencials, **NO** una afirmació que cada FK representada existeixi físicament ni que cada taula sigui a l'entorn. Els noms de taula de cobrament són al codi SIF; les notes són DDL versionada a `web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql` **sense aplicació comprovada**. Contrastar columnes, motors, índexs, uniques, FKs i escales DECIMAL reals amb els diagnòstics `UC002_*_PREFLIGHT_READ_ONLY.sql` i dumps de l'entorn abans de donar l'ER físic per validat. `factura` i `payment_transaction` viuen a SIF; les taules `uc002_payment_note_*` són de WEB, per tant **no existeixen FKs directes entre dos servidors**.

## 6. Casos d'ús i desplegament compartit (sense duplicar UML)

- **Actors:** operador autoritzat (Intranet); supervisor/Secretaria per incidències (segons el seu propietari); PAY/SIF; WEB; UC-047 i UC-058; **AEAT només quan UC-023/altres serveis emeten o registren factura**.
- **Inclou/reutilitza:** llegir factura i saldo SIF, validar identitat, `registerPayment()`, atribució de fons, auditoria, postcommit/recuperació.
- **Límits i extensions:** UC-023 (primera factura), UC-006 (devolució), UC-024 (reclamació), UC-105 (repartiments ambigus), UC-047 (resum WEB), UC-058 (rebut) i `SAVE_SEND` (#1237). No representar tots els seus fluxos com a funcions internes UC-002.
- **Desplegament:** reutilitzar `sif/config/ENVIRONMENTS.md`; les barreres HTTP actuals i els flags pilot OFF impedeixen inferir una activació a DEV/TEST/PRE/PROD.

## 7. Criteri d'acceptació documental dels diagrames

1. Revisar aquests diagrames contra el **SHA auditat** i actualitzar-los quan es modifiquin controladors, contractes, cues o esquema; no reaprofitar «ACTUAL 09/10» com si fos 29/10.
2. Mantenir els **503/410**, els flags OFF i el `SAVE_SEND` separat fins a decisions d'activació i validacions.
3. No passar d'ER lògic a ER físic verificat sense executar els SELECT-only i contrastar dumps.
4. No interpretar el diagramat com a execució de suites, validació AEAT, SMTP, SQL aplicat o autorització de release.
