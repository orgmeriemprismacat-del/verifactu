# UC-111 — UML recontrastats per flux i frontera

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-111.** Ja hi ha concessió, evidència privada i cicle promocional específic. No equivalen a política universal de descomptes; hi ha fronts de secretaria i custòdia encara en PR.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Tall:** `main@3b50a7b5`. Els esquemes **ORIGINAL OBSERVAT** descriuen fitxers de `original/`, **no producció acreditada**. Els esquemes **DESENVOLUPAT** es basen en les classes i rutes citades. Els passos marcats **FINAL / PENDENT** són objectiu, no executables confirmats. La col·lecció [històrica de 48 UML per A111-01…12](../../../documentacio-pendent-validacio/07-uml-integrat/uc-111-diagrames-per-accio.md) resta **pendent de revalidació bloc a bloc** abans de publicar-ne el contingut com a vigent.

## UML 0 — Casos d'ús i actors (contracte contrastat parcial)

```plantuml
@startuml
left to right direction
actor Alumne
actor Secretaria
actor "Sistema de cobrament" as Cash
actor "Operació SIF" as Oper
rectangle "UC-111 · Desenvolupat / objectiu" {
 usecase "A111-01 Alta JASOM i staging" as U1
 usecase "A111-02 Upload titulació privat" as U2
 usecase "A111-03 Aprovar/rebutjar i projectar" as U3
 usecase "A111-04 Concedir dret postpagament" as U4
 usecase "A111-05 Preparar i lliurar codi" as U5
 usecase "A111-06..10 Consum i procedència" as U6
 usecase "A111-11..12 Revisar refund/recovery" as U7
}
Alumne --> U1
Alumne --> U2
Secretaria --> U3
Cash --> U4
Oper --> U5
Oper --> U6
Secretaria --> U7
U4 ..> U3 : requereix VALIDATED
U4 ..> U1 : origen JASOM
U5 ..> U4 : dret únic
note bottom of U2
Bridge web→custòdia SIF:
PENDENT de prova / integració.
end note
@enduml
```

## UML 1 — Components i classes verificats

```plantuml
@startuml
title Desenvolupat en sif/ i codi-drive/ · no inferir PROD
skinparam componentStyle rectangle
class "NovicePromotionEnrollmentStager" as Stage {
 +stage(...)
}
class "NovicePromotionSecretaryDecisionProjector" as Project {
 +projectDecision(...)
}
class "NovicePromotionDecisionReconciler" as Reconcile {
 +run(PDO, PDO, actorId, limit)
}
class "NovicePromotionGrantService" as Grant {
 +issueForOperation(PDO, uuidOperation, now)
}
class "NovicePromotionCodePreparationService" as Code {
 +prepare(...)
}
class "NovicePromotionEvidenceService" as Evidence {
 +store(PDO, uuidValidation, sourceLocalPath, ...)
}
class "NovicePromotionStudentSummaryService" as Read {
 +byIdentity(PDO, identity)
}
component "intranet: sendMsgValidatProfessorNovell.php" as UISecretary
component "SIF: /api/novice-promotion/manage.php" as API
component "intranet: mostrarPromocioDocentNovell.php" as UIR
component "web: enviarImatgeSocRecentTitulat.php" as LegacyUpload
database "Legacy BD: inscripcions / recent_titulat" as Legacy
database "SIF BD: validation / grant / evidence / factura / payment" as Sif
UISecretary --> API : POST autenticat HMAC
API --> Project
Reconcile --> Project
Project --> Legacy
Project --> Sif
Stage --> Legacy
Stage --> Sif
Grant --> Sif
Code --> Sif
Evidence --> Sif
UIR --> Read
Read --> Sif
LegacyUpload ..> Evidence : NO CONNECTAT / FINAL pendent
@enduml
```

Fonts: `NovicePromotionEnrollmentStager.php:28` (`e922a0f4`), `NovicePromotionSecretaryDecisionProjector.php:31` (`4d560e66`), `NovicePromotionDecisionReconciler.php:23` (`b71841b3`), `NovicePromotionGrantService.php:30` (`370dc6fc`), `NovicePromotionEvidenceService.php:28` (`47544cff`), `NovicePromotionStudentSummaryService.php:17` (`51cbb473`).

## UML 2 — Seqüència alta i aprovació

```plantuml
@startuml
title A111-01/03 · Desenvolupat — projecció, no cobrament
actor Alumne
participant "Web enrolment (còpia contrast)" as Web
participant "NovicePromotionEnrollmentStager" as Stage
database "Legacy inscripcions/recent_titulat" as Legacy
database "SIF" as Sif
actor Secretaria
participant "intranet sendMsgValidatProfessorNovell.php" as Intra
participant "SIF API manage.php" as API
participant "NovicePromotionSecretaryDecisionProjector" as Proj
participant "NovicePromotionDecisionReconciler" as Recon
Alumne -> Web : alta JASOM + novell
Web -> Legacy : registrar matrícula / VALIDAT=0
note over Web,Stage : El bridge real Web→Stager no acreditat aquí
Stage -> Legacy : llegir JASOM/participant/preu autoritatiu
Stage -> Sif : stage PENDING_VALIDATION
Secretaria -> Intra : POST decisió, CSRF, requestId
Intra -> Legacy : persistir VALIDAT=1/2 via handler
Intra -> API : POST HMAC + actor/rol + idInsc
API -> Proj : projectDecision(op, actor)
Proj -> Legacy : llegir VALIDAT/identitat
Proj -> Sif : VALIDATED/REJECTED + gate
alt projecció falla després de gravar legacy
  Intra --> Secretaria : conflicte / pendent reconciliació
  Recon -> Legacy : llegir VALIDAT explícit
  Recon -> Proj : projectDecision() si 1/2
else èxit
  Intra --> Secretaria : resultat conciliat
end
@enduml
```

**Important:** el codi de secretaria `sendMsgValidatProfessorNovell.php`, línies 94–129, confirma que pot existir persistència legacy amb fallada de projecció. El reconciliador `run` no transforma VALIDAT=0 en aprovació.

## UML 3 — Seqüència de concessió

```plantuml
@startuml
title A111-04/05 · Desenvolupat — grant idempotent postpagament
participant "Cobrament confirmat / servei econòmic" as Pay
participant "NovicePromotionGrantService" as Grant
participant "NovicePromotionCodePreparationService" as Code
database "SIF: validation, factura, fact_rels, payment_transaction/allocation" as DB
database "SIF: entitlement/grant/outbox" as Out
Pay -> Grant : issueForOperation(uuidOperation)
Grant -> DB : transacció + lock, buscar dret anterior
alt existeix dret d'aquest origen
  Grant --> Pay : idempotency_reused
else elegible
  Grant -> DB : exigir JASOM, VALIDATED, participant concordant
  Grant -> DB : totes factures ISSUED/PAID + pagaments reals
  alt pagament incomplet / identitat divergent
    Grant --> Pay : conflict, no dret
  else tot conciliat
    Grant -> Out : INSERT dret únic + registre grant/events
    Grant --> Pay : UUID_ENTITLEMENT
    Pay -> Code : prepare(UUID_ENTITLEMENT)
    Code -> DB : revalidar pagament i estat
    Code -> Out : preparar token/outbox segura, idempotent
  end
end
@enduml
```

Aquest esquema descriu el contracte, no demostra que el transport SMTP s'hagi provat. Dades reals: `NovicePromotionGrantService.php:75–200`, `NovicePromotionCodePreparationService.php:55–157`.

## UML 4 — Upload ORIGINAL versus FINAL

```plantuml
@startuml
title A111-02 · ORIGINAL observat (NO PROD) i FINAL pendent
actor Alumne
participant "original/web/ajax/enviarImatgeSocRecentTitulat.php" as Legacy
database "resguards/ (ruta relativa)" as Public
participant "FINAL: upload autentificat" as FinalUpload
participant "NovicePromotionEvidenceFilePolicy" as Policy
participant "NovicePromotionEvidenceService" as Evidence
database "discount_evidence + storage privat" as Storage
group ORIGINAL observat
  Alumne -> Legacy : POST codiCurs, edicio, any, documentacio, file
  Legacy -> Public : move_uploaded_file amb extensió aportada
  Legacy --> Alumne : resguards/nom
  note over Legacy,Public : Genera enllaç carnets/ diferent de resguards/
end
group FINAL / NO IMPLEMENTACIÓ DEL BRIDGE ACREDITADA
  Alumne -> FinalUpload : sessió, CSRF, matrícula titular, fitxer
  FinalUpload -> Policy : validació MIME real/mida/hash + política
  FinalUpload -> Evidence : store(...) / clau idempotent
  Evidence -> Storage : hash + objecte privat / READY o FAILED
  FinalUpload --> Alumne : referència opaca, no URL pública
end
@enduml
```

El fitxer ORIGINAL i la còpia de `codi-drive/` tenen exactament SHA blob `5719ff2b`. El servei SIF de custòdia implementa estats i idempotència, però **NO** atribuir la validació real del tipus del fitxer ni l'autenticació a l'endpoint web legacy.

## UML 5 — Activitat del botó secretaria i consulta d'alumne

```plantuml
@startuml
title A111-03 · Botó Validar — Desenvolupat
start
:Operador obre alumnes-validar-descomptes;
:Selecciona Sí / No docent novell;
:POST + requestId + CSRF;
if (Sessió, permís d'edició, origin i payload vàlids?) then (sí)
  :Llegir VALIDAT legacy;
  if (Ja coincideix amb decisió?) then (sí)
    :No reenviar correu legacy;
  else (no)
    if (VALIDAT=0?) then (sí)
      :Persistir decisió legacy;
    else (no)
      :409 conflicte;
      stop
    endif
  endif
  :Cridar SIF manage.php signat HMAC;
  if (Resposta i decisió conciliades?) then (sí)
    :Retornar èxit real;
  else (no)
    :409 / pendent reconciliació;
  endif
else (no)
  :403/405/422; sense mutar estat;
endif
stop
@enduml
```

```plantuml
@startuml
title Consulta/Modifica alumne — desenvolupat (no desplegament confirmat)
actor Secretaria
participant "JS alumnes-mostrar-alumne-uc111.js" as JS
participant "AJAX mostrarPromocioDocentNovell.php" as PHP
participant "NovicePromotionStudentSummaryService" as Summary
database "SIF ledger" as DB
Secretaria -> JS : mostrar ficha / DNI autoritzat
JS -> PHP : POST dni + csrfToken
PHP -> PHP : feature flag, sessió, same-origin, CSRF, actor
PHP -> Summary : byIdentity(PDO, dni)
Summary -> DB : SELECT entitlement/grant/applications
DB --> Summary : estat, imports, dates, historial
Summary --> PHP : projecció mínima
PHP --> JS : JSON sense token/ciphertext
JS --> Secretaria : targeta saldo + historial
@enduml
```

Punt pendent d'auditoria: la comprovació d'autorització **sobre la identitat consultada**, a més de la sessió de l'operador, requereix validació de navegador, context i perfils de preproducció.

## UML 6 — Estats del dret i dels consums

```plantuml
@startuml
title A111-04/06/07/08/11/12 · dret comercial — contracte parcial
[*] --> PENDING_VALIDATION : stage JASOM
PENDING_VALIDATION --> VALIDATED : Secretaria aprova
PENDING_VALIDATION --> REJECTED : Secretaria denega
VALIDATED --> READY_FOR_PAYMENT : projecció/autorizació
READY_FOR_PAYMENT --> PAID : cobrament real conciliat
PAID --> GRANTED : issueForOperation únic
GRANTED --> ACTIVE : codi preparat / dret usable
ACTIVE --> REFUND_REVIEW : review refund origen / freeze
REFUND_REVIEW --> ACTIVE : review denegat/cancel·lat
REFUND_REVIEW --> CANCELLED : refund executat amb evidència
ACTIVE --> EXPIRED : venciment si contracte ho preveu
note right
  Model conceptual transversal:
  aquests estats pertanyen a entitats diferents
  (operació, validació, entitlement).
  NO és una màquina SQL literal única.
end note
@enduml
```

```plantuml
@startuml
title A111-06..10 · aplicació promocional (esquema parcial)
[*] --> RESERVED : reservar / saldo baixa
RESERVED --> APPLIED : conciliació de compra
RESERVED --> RELEASED : alliberament segur
APPLIED --> REVERSED : canvi/baixa amb justificació
note right of REVERSED
  No tornar a concedir el dret.
  Derivat/traspàs és successor traçable,
  subjecte a autorització fiscal.
end note
@enduml
```

## Registre de validació d'UML

| Bloc | Codi contrastat | Estat |
| --- | --- | --- |
| A111-01/03 staging, decisió i bridge | Stager, handler, API, projector, reconciliador | DOCUMENTAT/PARCIALMENT VERIFICAT ESTÀTIC |
| A111-04/05 concessió, outbox | GrantService i CodePreparation | DOCUMENTAT/PARCIALMENT VERIFICAT ESTÀTIC |
| A111-02 upload original vs FINAL | Original, còpia i EvidenceService | **GAP CONFIRMAT** |
| Consulta/Modifica | AJAX, JS, summary | DOCUMENTAT; prova navegador pendent |
| A111-06…12 (48 UML històrics) | Alguns serveis inventariats, no tots els fluxos revisats línia per línia | **PENDENT revalidació 1:1**, mai marcats com a definitius |

Els 48 diagrames històrics no s'han mogut aquí perquè inclouen talls i estats antics `IMPLEMENTAT_BRANCA`/`MySQL pendent`; una còpia seria enganyosa.
