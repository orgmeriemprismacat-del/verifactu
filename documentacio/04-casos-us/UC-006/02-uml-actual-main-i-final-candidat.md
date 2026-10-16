# UC-006 — UML per superfície, ACTUAL de codi i FINAL candidat

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-006.** Els executors econòmics de canvi i baixa ja són al codi local. Queden superades les negacions generals de la seva existència; això no acredita ingrés o devolució bancaris ni tota la cadena acadèmica.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **AVÍS DE VIGÈNCIA (11/10/2026):** Aquest document descriu una baseline històrica i conserva les troballes de la data del seu títol. Les frases «l'executor econòmic no existeix a main», «`ECONOMIC_PENDING`/acció `economic_complete` només #217», «migracions només PR» i les corresponents etiquetes `ACTUAL/FINAL` **han quedat superades** per codi present a `main@2dcee01273b6525941218bbf787ad373ee3d2eb1`. Abans de concloure sobre UC-006, llegir la [revalidació del HEAD de l'11/10](07-revalidacio-baseline-main-2026-10-11.md). Implementat a main no vol dir provat, verificat ni desplegat. L'auditoria històrica es conserva íntegra.

**Important:** `ACTUAL` significa **codi observat a `main@6912af0207c4125d2244aacb022a9bba4e628d25`**, **no** producció. `FINAL CANDIDAT` significa estructura documentada a la PR #217, **no** implementació fusionada, provada o desplegada. Les classes/mètodes representats tenen fonts identificades a [fitxa i matriu](01-fitxa-funcional-i-tracabilitat.md); els detalls no llegits no s'han inventat. Renderització Mermaid pendent de CI.

## D0. Casos d'ús i actors (nivell de decisió)

```mermaid
flowchart LR
  O[Operador autoritzat] --> P01[UC-006 Baixa: previsualitzar i decidir]
  O --> P02[UC-006 Canvi curs: previsualitzar i decidir]
  P01 --> R[RETURN / CREDIT / COMPENSATE / PARTIAL / NO_RETURN / PENDING]
  P02 --> E[Reassignar / refund excés / saldo / aplicar saldo]
  R --> F{Hi ha efecte fiscal?}
  E --> F
  F -->|Sí| U74[UC-074 Classificar]
  U74 --> U05[UC-005 Rectificar si cal]
  F -->|No| S[SIF: registrar economia]
  U05 --> S
  S --> A[Acadèmic i Moodle després del commit]
  B[Banc / Redsys] -. evidència de refund .-> R
```

Aquesta és la **vista del cas d'ús objectiu**; el salt econòmic de canvi curs del codi `main` no garanteix executar SIF abans d'acadèmic.

## D1. Classes ACTUAL del codi a main — components contrastats

```mermaid
classDiagram
  class SifInternalApiClient {
    +confirmCourseChange(actorId, roles, command)
    +completeCourseChangeAcademic(actorId, roles, input)
  }
  class CourseChangeCommandService {
    +preview(actor, input)
    +confirm(actor, input)
    +completeFiscal(actor, input)
    +completeAcademic(actor, input)
    +status(actor, input)
  }
  class CourseChangePreviewService {
    +preview(input)
  }
  class CourseChangeEconomicPlanner {
    +plan(preview, selection, forConfirmation)
  }
  class CourseChangeRepository {
    +createOrReuse()
    +appendEconomicMovement()
    +appendPhase()
  }
  class EnrollmentCancellationDecisionValidator {
    +capabilities(snapshot)
    +validate(snapshot, input)
  }
  class EnrollmentCancellationExecutionService {
    +execute(requestId, actorId, roles, input)
  }
  class ManualRefundService
  class CreditBalanceService
  class EnrollmentFundMovementRepository
  SifInternalApiClient ..> CourseChangeCommandService : HTTP signat, via API
  CourseChangeCommandService --> CourseChangePreviewService
  CourseChangeCommandService --> CourseChangeEconomicPlanner
  CourseChangeCommandService --> CourseChangeRepository
  EnrollmentCancellationExecutionService --> EnrollmentCancellationDecisionValidator
  EnrollmentCancellationExecutionService --> ManualRefundService
  EnrollmentCancellationExecutionService --> CreditBalanceService
  EnrollmentCancellationExecutionService --> EnrollmentFundMovementRepository
```

Fonts principals: `sif/src/Service/CourseChangeCommandService.php` L11–22,38–171,373–455; `sif/public/api/course-changes/manage.php` L50–85; `sif/src/Service/EnrollmentCancellationExecutionService.php` L16–285; `sif/src/Service/EnrollmentCancellationDecisionValidator.php` L7–168. La classe client és adaptador de les crides, no una instància PHP directa de `CourseChangeCommandService`.

## D2. Classes FINAL CANDIDAT — afegides/alterades a #217

```mermaid
classDiagram
  class CourseChangeCommandService {
    +confirm(actor, input)
    +completeFiscal(actor, input)
    +completeEconomic(actor, input)
    +completeAcademic(actor, input)
  }
  class CourseChangeEconomicExecutionService {
    +execute(uuidEvent, targetEnrollmentId, actorId, actorRole, input)
  }
  class CourseChangeFundReconciliationService {
    +reconcile(sourceEnrollmentId, invoices, correlationId)
  }
  class CourseChangeTargetInvoiceBindingService
  class CourseChangeRepository {
    +markEconomicMovementCommitted()
    +hasPendingEconomicMovements()
  }
  class EnrollmentFundMovementRepository {
    +availableAmountForInscription()
  }
  class ManualRefundService
  class CreditBalanceService
  class OperationalEventRepository
  CourseChangeCommandService --> CourseChangeEconomicExecutionService
  CourseChangeEconomicExecutionService --> CourseChangeRepository
  CourseChangeEconomicExecutionService --> CourseChangeFundReconciliationService
  CourseChangeEconomicExecutionService --> CourseChangeTargetInvoiceBindingService
  CourseChangeEconomicExecutionService --> EnrollmentFundMovementRepository
  CourseChangeEconomicExecutionService --> ManualRefundService
  CourseChangeEconomicExecutionService --> CreditBalanceService
  CourseChangeEconomicExecutionService --> OperationalEventRepository
```

Font: #217 `sif/src/Service/CourseChangeEconomicExecutionService.php` L9–196, blob `20c920879653da7abd1eb36ebb72358988fb884e`; `CourseChangeCommandService.php` #217 L40–229,500–523; `manage.php` #217 L87–149. Les signatures de mètodes no llegides directament a tots els repositoris estan omeses deliberadament.

## D3. Seqüència ACTUAL codi main — P01, modal de baixa

```mermaid
sequenceDiagram
  actor Operator as Operador
  participant UI as alumnes-baixa-sif.js
  participant Bridge as sifBaixa.php
  participant API as enrollment-cancellations/manage.php
  participant Preview as CancellationPreviewService
  participant Validator as CancellationDecisionValidator
  participant Execute as CancellationExecutionService
  participant DB as SIF DB
  Operator->>UI: Obrir modal baixa
  UI->>Bridge: POST preview + CSRF
  Bridge->>API: Petició interna signada + actor/rol
  API->>Preview: preview(request_id, id_insc,...)
  Preview->>DB: Snapshot inscripció, factures i fons
  Preview-->>UI: Capacitats i hash
  Operator->>UI: RETURN/CREDIT/COMPENSATE/PARTIAL/NO_RETURN/PENDING
  UI->>API: via bridge: execute + decisió
  API->>Execute: execute(requestId,actor,roles,input)
  Execute->>Validator: validate(snapshot,input)
  alt Sense revisió obligatòria
    Execute->>DB: Transacció: refund/saldo/transfer/no retorn
    DB-->>Execute: Commit o rollback
    Execute-->>UI: can_apply_academic segons resultat
  else Revisió obligatòria
    Execute->>DB: Desa decisió pendent
    Execute-->>UI: can_apply_academic=false
  end
```

L'adaptador de confirmació real és `confirmacioBaixaSif_DonarBaixa.php`, no `sifBaixa.php`. El traç del diagrama agrupa la crida d'execució sota `via bridge`; el detall dels dos endpoints queda a la matriu.

## D4. Activitats ACTUAL codi main — P01, modal baixa

```mermaid
flowchart TD
  A[Obrir modal baixa] --> B[POST preview, sessió, CSRF i permís]
  B --> C{Snapshot/fons atribuïbles?}
  C -->|No| D[PENDING / revisió]
  C -->|Sí| E[Tria decisió i efecte fiscal]
  E --> F{Refund extern i evidència declarada vàlida?}
  F -->|No si hi ha RETURN| D
  F -->|Sí o no aplica| G[POST executar amb request_id]
  G --> H{Snapshot segueix vigent?}
  H -->|No| I[409: repetir preview]
  H -->|Sí| J{Classificació fiscal resolta?}
  J -->|No| D
  J -->|Sí| K[Commit econòmic SIF]
  K --> L{can_apply_academic?}
  L -->|Sí| M[Acció acadèmica]
  L -->|No| D
```

No inferir que `refund_confirmed=true` prova realment la devolució de Redsys.

## D5. Seqüència ACTUAL codi main — P02, canvi curs; GAP P1 visible

```mermaid
sequenceDiagram
  actor Operator as Operador
  participant UI as alumnes-canvi-curs-sif.js
  participant Bridge as realitzarCanviCurs_CanviCurs.php
  participant API as course-changes/manage.php
  participant Command as CourseChangeCommandService
  participant Planner as CourseChangeEconomicPlanner
  participant DB as course_change_event
  participant Academic as Legacy/Moodle
  Operator->>UI: Sol·licitar preview de canvi
  UI->>Bridge: POST confirm + CSRF + fingerprint
  Bridge->>API: confirm + HMAC
  API->>Command: confirm(actor,input)
  Command->>Planner: plan(preview,input,true)
  Command->>DB: Append moviments econòmics planificats
  Command->>DB: Append phase ECONOMIC=COMMITTED
  Note over Command,DB: Gap P1: main no invoca executor economic real aquí
  alt Requereix efecte fiscal
    Command-->>Bridge: FISCAL_PENDING
    Bridge-->>UI: Bloqueig fase acadèmica
  else No requereix efecte fiscal
    Command-->>Bridge: ACADEMIC_PENDING
    Bridge->>Academic: Projecció i acció acadèmica
  end
```

**No anomenar aquest diagrama ACTUAL PRODUCCIÓ**: és exclusivament l'implementat al codi main. Font: `CourseChangeCommandService::confirm` L38–171 i bridge L238–551.

## D6. Seqüència FINAL CANDIDAT — P02, canvi curs #217

```mermaid
sequenceDiagram
  actor Operator as Operador
  participant UI as JS modal canvi curs
  participant Bridge as PHP intranet
  participant API as SIF manage.php
  participant Command as CourseChangeCommandService
  participant DB as SIF DB
  participant Executor as CourseChangeEconomicExecutionService
  participant Money as Fund ledger / Refund / Credit
  participant Moodle as Intranet legacy / Moodle
  Operator->>UI: Preview i decisió
  UI->>Bridge: POST amb fingerprint
  Bridge->>API: confirm + actor/rol HMAC
  API->>Command: confirm()
  Command->>DB: Event + moviments PLANNED
  alt Fiscal obligatori
    Command-->>Bridge: FISCAL_PENDING
    Note over Bridge,DB: UC-074/005 evidència fiscal obligatòria
    Bridge->>API: fiscal_complete amb evidència
  end
  API-->>Bridge: ECONOMIC_PENDING
  Bridge->>Moodle: Reservar destinació inactiva, sense baixa origen
  Bridge->>API: economic_complete amb target i idempotència
  API->>Executor: execute(uuid_event,target,...)
  Executor->>DB: Lock event i validar fons/procedència
  Executor->>Money: Transferir / refund / saldo / compensar
  Money-->>Executor: Efecte real canònic
  Executor->>DB: Moviments COMMITTED i estat ACADEMIC_PENDING
  API-->>Bridge: ACADEMIC_PENDING
  Bridge->>Moodle: Projecció econòmica, baixa origen, Moodle
  Bridge->>API: academic_complete
  API-->>UI: Estat final recuperable
```

Tot el diagrama D6 és **CANDIDAT, no desplegat ni validat en E2E**. S'ha de validar especialment la reserva inactiva i la recuperació en errors.

## D7. Activitats FINAL CANDIDAT — P02 i gestió de fallides

```mermaid
flowchart TD
  A[Preview + fingerprint] --> B{Actor, permisos i fons amb procedència?}
  B -->|No| X[REVIEW_REQUIRED / 403 / 409]
  B -->|Sí| C[Confirmar event idempotent]
  C --> D{Efecte fiscal?}
  D -->|Sí| E[FISCAL_PENDING: esperar UC-005/074]
  E --> F{Evidència fiscal contrastada?}
  F -->|No| X
  F -->|Sí| G
  D -->|No| G{Hi ha efecte econòmic real?}
  G -->|No| H[ACADEMIC_PENDING]
  G -->|Sí| I[ECONOMIC_PENDING: reservar destí inactiu]
  I --> J[Revalidar titular, factura, ledger, locks]
  J --> K{Fons i destí immutables?}
  K -->|No| X
  K -->|Sí| L[Materialitzar transfer/refund/saldo/compensació]
  L --> M{Commit econòmic i disponibilitat zero origen?}
  M -->|No| N[Rollback o recuperació segura, no mutar Moodle]
  M -->|Sí| H
  H --> O[Projecció acadèmica + Moodle]
  O --> P{Acadèmic correcte?}
  P -->|No| Q[ACADEMIC_PENDING recuperable; no repetir diners]
  P -->|Sí| R[COMPLETED / comunicació]
```

## D8. Diagrama d'estats FINAL CANDIDAT — event canvi curs

```mermaid
stateDiagram-v2
  [*] --> FISCAL_PENDING: confirm amb rectificació
  [*] --> ECONOMIC_PENDING: confirm amb diners a moure
  [*] --> ACADEMIC_PENDING: confirm sense efecte econòmic/fiscal
  FISCAL_PENDING --> ECONOMIC_PENDING: fiscal_complete, hi ha moviments
  FISCAL_PENDING --> ACADEMIC_PENDING: fiscal_complete, cap moviment
  ECONOMIC_PENDING --> ACADEMIC_PENDING: economic_complete i commit
  ACADEMIC_PENDING --> COMMUNICATION_PENDING: academic_complete
  COMMUNICATION_PENDING --> COMPLETED: comunicació finalitzada
  FISCAL_PENDING --> FAILED_REQUIRES_REVIEW: contradicció / incidència
  ECONOMIC_PENDING --> FAILED_REQUIRES_REVIEW: incidència que requereix revisió
  ACADEMIC_PENDING --> ACADEMIC_PENDING: reintent recuperable
```

**Estat a main:** `CourseChangeCommandService` no inclou `ECONOMIC_PENDING`. Aquest diagrama depèn de la migració SQL `2026_10_08_000001_add_course_change_economic_pending.sql`, **només a #217**.

## D9. Relacions de dades FINAL CANDIDAT, control de procedència

```mermaid
erDiagram
  course_change_event ||--o{ course_change_economic_movement : plans
  enrollment_fund_movement ||--o{ enrollment_fund_movement_provenance : consumer
  enrollment_fund_movement ||--o{ enrollment_fund_movement_provenance : source
```

La taula `enrollment_fund_movement_provenance` i les seves dues FK a `enrollment_fund_movement.UUID_MOVEMENT` consten a la migració `2026_10_08_000002_add_enrollment_fund_provenance.sql` del #217. `course_change_economic_movement` és el registre de moviments planificats pel command; la relació conceptual de l'event ha de comprovar-se amb la DDL completa abans d'homologar l'ER. Aquesta figura **no** substitueix el diagrama global de BD.

## D10. Rutes i orquestració per aplicació

```mermaid
flowchart LR
  User[Operador intranet] --> Page[Consulta / Modifica alumne]
  Page --> Baixa[JS baixa + adaptadors POST]
  Page --> Canvi[JS canvi + adaptadors POST]
  Baixa --> SIF1[SIF API enrollment-cancellations]
  Canvi --> SIF2[SIF API course-changes]
  SIF1 --> Economy[Refund / Credit / Fund ledger]
  SIF2 -. només #217 .-> Economy
  SIF2 --> Fiscal[UC-074 / UC-005]
  Economy --> DB[(SIF MySQL)]
  Fiscal --> DB
  Economy -. després commit .-> Academic[Intranet legacy / Moodle]
```

## Validació pendent dels UML

Aquest paquet conté representacions de **components i branques observats**, però encara falta: revisar les línies concretes del servei complet `CourseChangeEconomicExecutionService` i tots els seus repositoris, els diagrames detallats de `P03 A TORNAR`, les relacions reals DDL i els consumidors JS minificats; executar lint/render Mermaid i confrontar els recorreguts contra tests E2E. Per tant, **cap diagrama no rep etiqueta VERIFICAT de runtime**. Els UML de la PR #217 i els històrics resten disponibles com a antecedents, no com a documentació automàticament vigent.
