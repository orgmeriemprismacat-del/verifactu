# UC-013 — UML de REPOSITORI ACTUAL (main) i FINAL CANDIDAT

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-013.** Les dues fonts de finançament USOC no són un descompte ordinari. Emissió de la factura entitat i cobrament de l'entitat continuen essent fets diferents.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Integració documental 10/10/2026 (origen PR #387):** aquest document conserva el tall inspeccionat de `main` i els SHAs històrics. No acredita paritat de producció, execució de tests ni integració dels canvis funcionals UC-013 pendents.\n\n**Tall:** main@a3f576f8, PR #223@493f911e. **No és un UML de producció.** Modelat a partir de fitxers i mètodes citats a 00/01; render i revisió per owner encara **NO EXECUTATS**. Els nodes marcats CANDIDAT/#223 no consten integrats a main.

## A. Casos d'ús i pantalles — implementació parcial main

```mermaid
flowchart LR
  Alumne([Alumne]) --> Web[Web: sol·licitar USOC]
  Web --> Pendent[VALID_DESC pendent]
  Gestio([Secretaria autoritzada]) --> Validacio[Intranet: validar o denegar]
  Validacio --> Pendent
  Validacio --> Decision[(usoc_validation_decision)]
  Redsys([Redsys validat]) --> FactAlumne[SIF: factura i cobrament alumne]
  Pendent --> FactAlumne
  FactAlumne --> Cas[(usoc_financing_case)]
  Gestio --> UI[Consulta/Modifica alumne: panell USOC]
  Gestio --> Pantalla[Pantalla finançament USOC]
  UI --> Consulta[Consultar/reconciliar]
  Pantalla --> Consulta
  UI --> FactEntitat[Emetre factura entitat]
  Pantalla --> FactEntitat
  FactEntitat --> Cas
  FactEntitat --> Cobrament[Registrar cobrament entitat]
  Cobrament --> Cas
  Consulta --> Cas
  Gestio --> Baixa[Baixa USOC: guard i executor]
  Gestio --> Canvi[Canvi de curs: guard/planner main]
  Canvi -.-> ExecCanvi[Executor COURSE_CHANGE #223 CANDIDAT]
  Baixa --> Cas
  ExecCanvi -.-> Cas
```

## B. Diagrama de classes — REPOSITORI ACTUAL main

```mermaid
classDiagram
  class RedsysUsocInvoiceService {
    +sourceType() string
    +issueFromIntentSnapshot(PDO, string, array) array
  }
  class UsocEntityInvoiceService {
    +issueEntityFromExplicitInput(PDO, PDO, array) array
  }
  class UsocEntityPaymentService {
    +registerByEntityInvoiceUuid(...)
  }
  class UsocFinancingCaseRepository {
    +recordStudentInvoice(...)
    +requireForEntityInvoice(...)
    +recordEntityInvoice(...)
    +findByInscriptionAndIdpag(...)
    +updateReconciliation(...)
  }
  class UsocCaseReconciler {
    +reconcile(PDO, int, int) array
  }
  class UsocValidationDecisionService {
    +begin(...)
    +complete(...)
  }
  class UsocLifecycleGuardService {
    +check(...)
  }
  class UsocLifecyclePlanService {
    +plan(PDO, int, int, string) array
  }
  class UsocCancellationExecutionService {
    +execute(...)
  }
  class InvoiceService {
    +issueInvoice(...)
  }
  RedsysUsocInvoiceService --> InvoiceService
  RedsysUsocInvoiceService --> UsocFinancingCaseRepository
  UsocEntityInvoiceService --> InvoiceService
  UsocEntityInvoiceService --> UsocFinancingCaseRepository
  UsocEntityPaymentService --> UsocCaseReconciler
  UsocCaseReconciler --> UsocFinancingCaseRepository
  UsocLifecyclePlanService --> UsocLifecycleGuardService
  UsocLifecyclePlanService --> UsocFinancingCaseRepository
  UsocCancellationExecutionService --> UsocLifecyclePlanService
```

## C. Classes — FINAL CANDIDAT del PR #223, NO main

```mermaid
classDiagram
  class DecimalAmount {
    <<CANDIDAT_223>>
  }
  class UsocCourseChangePreviewService {
    <<CANDIDAT_223>>
  }
  class UsocCourseChangeExecutionPreparationService {
    <<CANDIDAT_223>>
  }
  class UsocCourseChangeDestinationBindingService {
    <<CANDIDAT_223>>
  }
  class UsocCourseChangeLegacyHandoffService {
    <<CANDIDAT_223>>
  }
  class UsocCourseChangeExecutionService {
    <<CANDIDAT_223>>
    +execute(PDO, int, int, string, string, array, int, array) array
  }
  class UsocCourseChangeFundPlanService {
    <<CANDIDAT_223>>
  }
  class UsocCourseChangeTargetResolver {
    <<CANDIDAT_223>>
  }
  UsocCourseChangePreviewService --> UsocCourseChangeTargetResolver
  UsocCourseChangePreviewService --> UsocCourseChangeFundPlanService
  UsocCourseChangeExecutionPreparationService --> UsocCourseChangePreviewService
  UsocCourseChangeDestinationBindingService --> UsocCourseChangeExecutionPreparationService
  UsocCourseChangeLegacyHandoffService --> UsocCourseChangeDestinationBindingService
  UsocCourseChangeExecutionService --> UsocCourseChangeLegacyHandoffService
  UsocCourseChangeExecutionService --> UsocCourseChangeFundPlanService
  UsocCourseChangeExecutionService ..> DecimalAmount
```

## D. Seqüència REPOSITORI ACTUAL — validació afiliació web/intranet

```mermaid
sequenceDiagram
  autonumber
  actor Gestio
  participant UI as Validar descomptes JS
  participant AJAX as sendMsgValidatCurosDescomptes.php
  participant SIF as API USOC / UsocValidationDecisionService
  participant DBL as BD legacy
  participant DBS as usoc_validation_decision
  Gestio->>UI: Confirmar validació/denegació
  UI->>AJAX: POST, CSRF, requestId, ID_INSC, decisió
  AJAX->>AJAX: Sessió, rol, valors, CSRF
  AJAX->>DBL: Llegir TIPUS_DESC
  alt TIPUS_DESC=4
    AJAX->>SIF: beginValidationDecision (HMAC)
    SIF->>DBS: REQUESTED
    SIF-->>AJAX: should_apply_legacy / conflict
  end
  alt Autoritzat i pendent
    AJAX->>DBL: sendMsgValidatCurosDescomptes
    opt TIPUS_DESC=4
      AJAX->>SIF: completeValidationDecision (HMAC)
      SIF->>DBL: Contrastar VALID_DESC
      SIF->>DBS: COMMITTED o REVIEW_REQUIRED
    end
  else Fallada o divergència
    AJAX-->>UI: 4xx/5xx, no assumir completat
  end
  AJAX-->>UI: Resultat
```

## E. Seqüència REPOSITORI ACTUAL — alumne/entitat/cobrament/reconciliació

```mermaid
sequenceDiagram
  autonumber
  participant Redsys
  participant Worker as RedsysUsocInvoiceService
  participant Invoice as InvoiceService
  participant Case as UsocFinancingCaseRepository
  actor Gestio
  participant UI as Panell USOC
  participant Entity as UsocEntityInvoiceService
  participant Pay as UsocEntityPaymentService
  participant Rec as UsocCaseReconciler
  Redsys-->>Worker: Notificació validada alumne
  Worker->>Invoice: issueInvoice alumne + cobrament
  Worker->>Case: recordStudentInvoice
  Case-->>Worker: PENDING_ENTITY_INVOICE
  Worker-->>Gestio: entity_invoice_pending
  Gestio->>UI: Emetre factura entitat
  UI->>Entity: POST signat / issueEntityFromExplicitInput
  Entity->>Case: requireForEntityInvoice
  Entity->>Invoice: issueInvoice entitat sense payment
  Entity->>Case: recordEntityInvoice
  Gestio->>UI: Registrar ingrés real entitat
  UI->>Pay: POST signat register_entity_payment
  Pay->>Rec: reconcile(ID_INSC, IDPAG)
  Rec->>Case: Contrastar factura alumne i entitat
  alt Ambdues PAID i imports coherents
    Case-->>UI: FINANCING_RECONCILED
  else Entitat pendent o parcial
    Case-->>UI: ENTITY_INVOICED / ENTITY_PARTIAL
  else Incoherència
    Case-->>UI: REVIEW_REQUIRED
  end
```

## F. Seqüència FINAL CANDIDAT — canvi curs UC-013, NO integrat

```mermaid
sequenceDiagram
  autonumber
  actor Gestio
  participant Browser as Modal canvi de curs
  participant Legacy as Intranet legacy
  participant API as SIF /api/usoc/manage.php #223
  participant Prep as ExecutionPreparationService #223
  participant Bind as DestinationBindingService #223
  participant Hand as LegacyHandoffService #223
  participant Exec as ExecutionService #223
  participant DB as usoc_lifecycle_execution #223
  Gestio->>Browser: Previsualitzar preu destí i imports separats
  Browser->>API: preview_course_change (requestId)
  API-->>Browser: Pla + fingerprint / o REVIEW_REQUIRED
  Gestio->>Browser: Confirmar
  Browser->>API: prepare_course_change
  API->>Prep: Congelar identitat, preu i pla
  Prep->>DB: REQUESTED (únic per ID_INSC + IDPAG)
  Browser->>Legacy: POST canvi amb CSRF i referència prepare
  Legacy->>Legacy: Reservar matrícula destí / IDPAG diferent
  Legacy->>API: bind_course_change_destination
  API->>Bind: Vincular destí durable
  Bind->>DB: DESTINATION_RESERVED
  Legacy->>Legacy: Tram acadèmic i Moodle; marcar completion
  Legacy->>API: complete_course_change_legacy_handoff
  API->>Hand: Verificar origen/destí, import i completion
  Hand->>DB: LEGACY_COMPLETED
  Browser->>API: execute_course_change
  API->>Exec: executar després de handoff
  Exec->>Exec: Rectificar i reemetre per pagador
  Exec->>Exec: Compensar fons reals per pagador
  Exec->>DB: COMPLETED / REVIEW_REQUIRED
  API-->>Browser: Resultat, excessos requereixen follow-up
```

**Atenció:** els noms d'acció del diagrama FINAL són etiquetes funcionals de la proposta; abans de validar-los s'ha de rellegir el dispatch actual del HEAD de #223. No declarar aquesta seqüència com a desplegada.

## G. Activitat REPOSITORI ACTUAL — panell finançament

```mermaid
flowchart TD
  A[Obrir panell USOC] --> B[Consulta amb sessió i rol de lectura]
  B --> C{Expedient existent?}
  C -- No --> D[Sense expedient; no emetre]
  C -- Sí --> E{Pot gestionar?}
  E -- No --> F[Només lectura]
  E -- Sí --> G[Emetre factura entitat si falten dades fiscals i checkpoint]
  G --> H{Factura entitat existent i coherent?}
  H -- No --> I[Error o revisió]
  H -- Sí --> J[Registrar ingrés real verificat]
  J --> K[Conciliar els dos imports i estats]
  K --> L{Alumne i entitat PAID?}
  L -- Sí --> M[FINANCING_RECONCILED]
  L -- No --> N[Parcial, pendent o REVIEW_REQUIRED]
```

## H. Activitat FINAL CANDIDAT — canvi curs amb fallades

```mermaid
flowchart TD
  A[Iniciar canvi USOC] --> B[Guard i preu destí servidor]
  B --> C{Identitat, imports, fiscal i rols coherents?}
  C -- No --> X[REVIEW_REQUIRED; cap efecte]
  C -- Sí --> D[REQUESTED durable]
  D --> E{Operació activa diferent?}
  E -- Sí --> X
  E -- No --> F[Reservar destí i IDPAG nou]
  F --> G[DESTINATION_RESERVED]
  G --> H{Moodle i fase acadèmica completats?}
  H -- No --> Y[Recovery idempotent o revisió]
  H -- Sí --> I[LEGACY_COMPLETED verificat]
  I --> J[Validar payloads de dues factures]
  J --> K[Rectificar i reemetre amb claus estables]
  K --> L[Compensar només fons reals per pagador]
  L --> M{Hi ha excés?}
  M -- Sí --> N[COMPLETED amb requires_follow_up]
  M -- No --> O[COMPLETED amb saldo coherent]
```

## I. Estat conjunt

```mermaid
stateDiagram-v2
  [*] --> PENDING_ENTITY_INVOICE
  PENDING_ENTITY_INVOICE --> ENTITY_INVOICED: Emissió entitat
  ENTITY_INVOICED --> ENTITY_PARTIAL: Cobrament parcial entitat
  ENTITY_INVOICED --> FINANCING_RECONCILED: Cobraments complets comprovats
  ENTITY_PARTIAL --> FINANCING_RECONCILED: Completar ingrés entitat
  PENDING_ENTITY_INVOICE --> REVIEW_REQUIRED: Incoherència
  ENTITY_INVOICED --> REVIEW_REQUIRED: Incoherència
  ENTITY_PARTIAL --> REVIEW_REQUIRED: Incoherència
```

**Traçabilitat i límits:** A/B/D/E/G/I descriuen estructura del repositori main, no la producció; C/F/H són objectiu/candidat a #223. Tots els Mermaid queden **DOCUMENTATS, NO RENDERITZATS/NO VALIDATS FUNCIONALMENT**. Contrast dels serveis a 00/01 i tests/gates a 03. No usar-los en lliurament final sense prova de renderitzat i revisió dels ports reals.
