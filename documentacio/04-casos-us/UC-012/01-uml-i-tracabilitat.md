# UC-012 — UML i traçabilitat per pàgina, apartat i acció

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-012.** Hi ha polítiques i notificació de reclamació a més del registre d'un ingrés rebut. L'antiga limitació del cas al builder de cobrament no descriu tot el codi local.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

Data: 09/10/2026. Base documental: `main@f237ad44d5728f9ee6a0f530fe60087fd363307b`.
**Llegenda:** ORIGINAL = font immutable examinada; MAIN = codi del repositori, NO producció acreditada; CANDIDATA = #224, no integrada; FINAL = contracte objectiu, no implementació verificada. Totes les figures continuen **PENDENTS VALIDACIÓ E2E**.

## 1. Diagrama de casos d'ús — FINAL

```mermaid
flowchart LR
  op["Gestor autoritzat"] --> a["FIRST: primera reclamació"]
  op --> b["COURSE_END: recordatori fi curs"]
  op --> c["FINAL: reclamació final econòmica"]
  op --> d["DEFAULTER: control morosos"]
  d --> e["Empresa"]
  d --> f["Alumne sense certificat"]
  d --> g["Alumne amb certificat"]
  a --> s["Expedient SIF i avís idempotent"]
  b --> s
  c --> s
  d --> s
  op --> pay["UC-024: confirmar ingrés real"]
  pay --> sal["Recalcular saldo i tancar o mantenir case"]
  c -. "No mutació implícita" .-> academic["UC-072: baixa, Moodle o certificat"]
```

## 2. Classes ACTUAL desenvolupat a main, versus FINAL candidat

### ACTUAL MAIN — parcial

```mermaid
classDiagram
  class ClaimPaymentService
  class ClaimPaymentPayloadBuilder
  class PaymentService
  class ClaimPaymentBalanceGuard
  class NotificationOutboxRepository
  class LegacyInvoiceMutationAuthorization
  class IntranetMutationCsrf
  class ClaimLegacyMutationGuard
  class DebtClaimPaymentReplayInvariant
  ClaimPaymentService --> ClaimPaymentPayloadBuilder
  ClaimPaymentService --> PaymentService
  PaymentService ..> ClaimPaymentBalanceGuard : verificar contracte complet
  ClaimLegacyMutationGuard --> LegacyInvoiceMutationAuthorization
  ClaimLegacyMutationGuard --> IntranetMutationCsrf
  NotificationOutboxRepository : +enqueue(PDO,array)
  LegacyInvoiceMutationAuthorization : +assertSameOrigin()
  LegacyInvoiceMutationAuthorization : +assertCanEdit(user,intranet,page)
  ClaimLegacyMutationGuard : +assertAllowed(user,intranet,stage)
  ClaimLegacyMutationGuard : +positiveInscriptionId(value)
  DebtClaimPaymentReplayInvariant : +assertCaseSource(case,sourceId)
  DebtClaimPaymentReplayInvariant : +assertEventIdentity(event,uuidCase,payloadHash)
  DebtClaimPaymentReplayInvariant : +assertRecordedPaymentFact(event,uuidCase,uuidPayment,uuidFactura,payloadHash)
```

A main existeixen també `intranet/ClaimLegacyMutationGuard.php` (guard inert; bloc `assertAllowed()`, `positiveInscriptionId()`; SHA `e7b1d4e74798fefca63845344ce981820c4a9a34`) i `sif/src/Domain/DebtClaimPaymentReplayInvariant.php` (invariant pur amb 34 casos PHP locals acreditats per PR #403; blob `3a5954f5df7c4a54b4c2a8eb45d325f486c47546`). **No hi ha consumidors productius d'aquests dos helpers a main ni validació E2E acreditada.** Els guards candidats de #224 no són intercanviables: el de main exigeix fase fixa, `X-CSRF-Token` i `IntranetMutationCsrf`, mentre que el guard de #224 fa dependre el permís del Referer. El flux per pantalla i el risc d'indexació de callbacks asíncrons consten a [07 — lots AJAX](07-auditoria-batch-ajax-i-guard-2026-10-10.md).

A main existeix cobrament real UC-024 i un outbox general, però **no** es troben la migració `debt_claim_case` i l'orquestrador de cicle UC-012 a les ubicacions inspeccionades. El diagrama és del desenvolupat a main, **NO** del servidor productiu.

### FINAL CANDIDAT — #224, no fusionat ni provat

```mermaid
classDiagram
  class ClaimLegacyMutationGuard
  class LegacyInvoiceMutationAuthorization
  class ClaimLegacyMutationExecutor
  class ClaimLegacyMutationLifecycle
  class SifInternalDebtClaimClient
  class DebtClaimLifecycleService
  class DebtClaimPolicy
  class DebtClaimCaseRepository
  class DebtClaimNotificationService
  class NotificationOutboxRepository
  class NotificationOutboxDeliveryService
  ClaimLegacyMutationGuard --> LegacyInvoiceMutationAuthorization
  ClaimLegacyMutationExecutor --> ClaimLegacyMutationLifecycle
  ClaimLegacyMutationLifecycle --> SifInternalDebtClaimClient
  SifInternalDebtClaimClient ..> DebtClaimLifecycleService : API HMAC
  DebtClaimLifecycleService --> DebtClaimPolicy
  DebtClaimLifecycleService --> DebtClaimCaseRepository
  DebtClaimLifecycleService --> DebtClaimNotificationService
  DebtClaimLifecycleService --> NotificationOutboxDeliveryService
  DebtClaimNotificationService --> NotificationOutboxRepository
```

Les relacions de client a API són crides de frontera, no injecció de classes. **Exclusió:** `DebtClaimCoordinator` i `DebtSnapshotRepository` de #140 no es poden incorporar alhora que la migració alternativa #224 sense reconciliació formal. Vegeu 00-inventari-estats-i-bloquejos.md.

## 3. Seqüències ACTUAL i FINAL

### ORIGINAL — primera reclamació (comprovat en `original/intranet/ajax/facturacio/updDadesPrimeraReclamacio.php`, línies 11-27)

```mermaid
sequenceDiagram
  actor OP as Operador
  participant UI as Pàgina / JS legacy
  participant AJAX as updDadesPrimeraReclamacio.php
  participant IN as Session Intranet
  OP->>UI: Confirma selecció
  UI->>AJAX: POST idInsc
  AJAX->>IN: unserialize(session)
  AJAX->>IN: __updateSendMsg_Facturacio_Primera_Reclamacio(idInsc)
  IN-->>AJAX: resultat legacy
  AJAX-->>UI: HTML/text
  Note over AJAX,IN: No CSRF ni rol explícits al fitxer; la classe Intranet original no és a original/intranet arrel
```

### FINAL candidata — qualsevol dels sis writers, amb política pròpia per fase

```mermaid
sequenceDiagram
  actor OP as Operador
  participant UI as JS de pantalla
  participant AJAX as Writer + Guard
  participant EX as MutationExecutor
  participant CLIENT as SifInternalDebtClaimClient
  participant SIF as DebtClaimLifecycleService
  participant DB as Case / Event / Outbox
  participant LEG as Writer legacy fase
  OP->>UI: Confirmar acció
  UI->>AJAX: POST idInsc, requestId, csrfToken
  AJAX->>AJAX: Validar sessió, origin, CSRF, permís
  AJAX->>EX: execute(stage, requestId, callback)
  EX->>CLIENT: prepareNotice
  CLIENT->>SIF: POST HMAC prepare_notice
  SIF->>DB: Policy + idempotència + outbox
  SIF-->>EX: allowed, should_execute, UUIDs
  alt Eligible
    EX->>CLIENT: claimDelivery
    CLIENT->>SIF: POST claim_delivery
    SIF->>DB: PENDING a SENDING
    EX->>LEG: Executar comunicació legacy
    EX->>CLIENT: completeDelivery + completeNotice
    CLIENT->>SIF: POST finals
  else Duplicat o ambigu
    EX-->>UI: Reutilitzar o bloquejar, sense SMTP nou
  end
  Note over DB,LEG: SMTP potencialment acceptat i resposta perduda = revisió manual
```

## 4. Traçabilitat d'entrades / apartats (totes requereixen E2E)

| Pàgina intranet, àrea | Acció | Endpoint POST `ajax/facturacio/` | Fase #224 | Regles/dades | Proves candidates |
|---|---|---|---|---|---|
| `facturacio-primera-reclamacio-pagament.php`, taula i confirmació | Primera reclamació | `updDadesPrimeraReclamacio.php` | FIRST | `DebtClaimPolicy`, `debt_claim_case/event`, outbox | `DebtClaimPolicyTest`, `DebtClaimLifecycleServiceTest` |
| `facturacio-recordatori-pagament-final.php`, marques i confirmació | Recordar fi de curs | `updDadesRecordatoriPagament.php` | COURSE_END | Finestra temporal, outbox idempotent | Mateixes proves i HTTP |
| `facturacio-reclamacio-final.php`, confirmació | Reclamació final econòmica | `updLastClaimPay.php` | FINAL | Amb flag=1: `updateSendMsg_FinalClaimEconomicOnly`; acadèmic invariant | `ClaimPaymentLegacyBoundaryTest` |
| `facturacio-control-morosos.php`, entitats | Reclamar a l'entitat | `updEntityClaimPayDefaulter.php` | DEFAULTER | Pagador destinatari, 30 dies | Policy i E2E destinatari |
| `facturacio-control-morosos.php`, sense certificat | Reclamar a alumne | `updAlumnNoCertClaimPayDefaulter.php` | DEFAULTER | Dret/estat certificat, termini | Policy i E2E |
| `facturacio-control-morosos.php`, amb certificat | Reclamar a alumne | `updAlumnCertClaimPayDefaulter.php` | DEFAULTER | Dret/estat certificat, termini | Policy i E2E |

Fonts: fitxer original FIRST blob `9ef43273851f188b7164a81d838ba2a205dde25b`; PR #224 writer FIRST blob `0c1461bf1db782024821aff5d09200042a698986` i FINAL blob `867f1f3dd6ade1d2858f46c636efd1f4e1296387`; `ClaimLegacyMutationExecutor.php` blob `144e8bc70c8ac5f3d8ba06c0af7849aaa7f0df38`. Els sis endpoints existeixen a la PR #224: això no acredita la versió desplegada. No s'han contrastat encara tots els selectors de modals ni la totalitat dels mètodes legacy.

## 5. Activitats ACTUAL i FINAL

### ACTUAL — font legacy examinada, no producció

```mermaid
flowchart TD
  A["Consulta i ordenació de taula legacy"] --> B["Selecció i confirmació"]
  B --> C["POST idInsc al writer"]
  C --> D["Sessió Intranet / escriptura legacy"]
  D --> E{"Resposta"}
  E -->|OK| F["Missatge èxit a UI"]
  E -->|Error| G["Missatge d'error"]
```

### FINAL — model d'acceptació, no declarat integrat

```mermaid
flowchart TD
  A["Sessió, rol, pantalla, referer"] --> B{"POST + Origin + CSRF + permís?"}
  B -->|No| X["403/405, sense mutació"]
  B -->|Sí| C["Saldo ledger i titular, venciment / UC-096"]
  C --> D{"Policy i idempotència acceptades?"}
  D -->|No| R["NO_CHANGE / revisió"]
  D -->|Sí| E["Persistir case + event + outbox PENDING"]
  E --> F{"Claim transport atòmic?"}
  F -->|No| R
  F -->|Sí| G["SENDING, únic intent SMTP"]
  G --> H{"Resultat cert?"}
  H -->|No| I["AMBIGUOUS, conciliació manual"]
  H -->|Sí| J["SENT/FAILED i event terminal"]
  J --> K["Read-back + reconciliació saldo"]
  K --> L["Cobrament UC-024 pot tancar case amb saldo zero"]
```

## 6. Estats i relacions de dades candidates — PR #224

```mermaid
stateDiagram-v2
  [*] --> OPEN : deute elegible
  OPEN --> PAUSED : pròrroga/decisió
  PAUSED --> OPEN : revisió d'elegibilitat
  OPEN --> REVIEW_REQUIRED : resultat ambigu
  REVIEW_REQUIRED --> OPEN : conciliació validada
  OPEN --> CLOSED : saldo 0
  PAUSED --> CLOSED : pagament total
  REVIEW_REQUIRED --> CLOSED : regularització
  CLOSED --> [*]
```

`debt_claim_case.UUID_CASE` es relaciona amb `debt_claim_event.UUID_CASE`. La versió #224 conserva outbox i intents d'enviament. La versió #140 té altres claus i restriccions; **no** considerar cap diagrama de BD final validat fins a seleccionar i provar la migració única.

**Pendents:** classe legacy `Intranet.php` completa i línies de mètodes per a cada acció, modal i botons exactes, traça SQL de consultes, comprovació de correspondència P-MOR-01..05, veritat de pròrrogues UC-096, E2E i resultat CI.