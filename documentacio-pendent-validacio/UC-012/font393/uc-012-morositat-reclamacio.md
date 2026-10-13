# UC-12 · Gestionar el cicle de morositat i reclamació

**Objectiu del projecte:** controlar el deute, els avisos i les reclamacions **sense confondre morositat amb baixa acadèmica ni crear una rectificativa pel sol fet de reclamar**. Quan la reclamació acaba en un ingrés real, se'n registra el cobrament a la **factura que ja existeix** (UC-24), no s'emet una altra factura.

**Revisió auditada:** 08/10/2026.

**Estat global de la branca d'entrega:** `[IMPLEMENTAT_NO_VERIFICAT]`. El cobrament real i el cicle de reclamació disposen de case/event SIF, política versionada, idempotència durable dels writers, outbox amb claim at-most-once i cancel·lació d'avisos obsolets, vinculació/tancament del case després del cobrament i separació del FINAL respecte de baixa/Moodle/certificat. La implementació està darrere de `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED`; no es considera `VERIFIED` fins executar CI/MySQL i E2E/preproducció. Els diagrames **ACTUAL** conserven el baseline legacy auditat; els diagrames **FINAL** descriuen el contracte que la branca implementa però encara no acredita en execució.

**Diagrames d'activitats ACTUAL/FINAL per pàgina:** [uc-012-activitats-morositat-reclamacio-actual-final.md](uc-012-activitats-morositat-reclamacio-actual-final.md).

## 1. Fitxa del cas d'ús

| Element | Regla / estat auditat |
| --- | --- |
| Actors | Operador autoritzat de gestió/cobraments; alumne, empresa o responsable del deute segons factura/relació. No dirigir la reclamació només a la persona inscrita si l'obligat al pagament és una empresa. |
| Pantalles ACTUALS | Primera reclamació, recordatori de pagament final, reclamació final/baixa i control de morosos. Les quatre poden carregar `claim-payment-sif.js` sota `SIF_CLAIM_PAYMENT_UI_ENABLED=1`. |
| Dades de deute | El legacy mostra `A_PAGAR`, `PAGAMENT`, pendent, `reclamat`, `data_reclamacio` i observacions. El cobrament SIF resol la factura real i calcula saldo des de `payment_allocation`. |
| Regla fiscal | Un avís, reclamació o estat de morositat no crea número fiscal, factura, rectificativa, hash ni registre AEAT. |
| Registre d'avís ACTUAL | Baseline legacy: camps d'inscripció + SMTP directe. Branca d'entrega amb lifecycle actiu: `debt_claim_case` + `debt_claim_event` + `notification_outbox` + `notification_delivery_attempt`, amb cancel·lació durable d'avisos obsolets. |
| Cobrament real | `claim-payment-sif.js` → `registerClaimPaymentSif.php` → `SifInternalClaimPaymentClient` → `/api/claim-payments/register.php` → serveis SIF. |
| Idempotència del cobrament | La identitat del **claim case** es deriva al servidor i es manté separada de la identitat del **rebut extern**. `PaymentService` valida reús i conflictes econòmics; el rebut extern també es reconcilia per tipus/identificador. |
| Concurrència | `ClaimPaymentBalanceGuard` bloqueja la factura amb `FOR UPDATE` i rebutja sobrecobrament o factura sense saldo pendent. |
| Auditoria del cobrament | `PaymentActionGateway` i `PaymentActionEventRepository` registren `REQUESTED` i resultat terminal a `payment_action_event`. |
| Projecció legacy | `ClaimPaymentLegacySyncService` exigeix baseline coherent abans del nou cobrament i projecta `PAGAMENT` després del commit SIF. Un error posterior retorna reconciliació pendent sense duplicar el CHARGE. |
| Estat acadèmic | El baseline legacy acobla reclamació final amb baixa/Moodle. Amb lifecycle actiu, `updLastClaimPay.php` usa `updateSendMsg_FinalClaimEconomicOnly`: només traça econòmica + comunicació neutral; baixa, Moodle i certificat queden fora d'UC-012. |

### 1.0. Delta executable de la branca d'entrega

Amb `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED=1`, P01–P06 passen abans pel bridge intern signat: request ID estable → `prepare_notice` → política versionada → case/event idempotent → outbox → claim únic del transport → writer legacy → completat de delivery/event. Un `SENDING` ambigu no es reenvia automàticament. Si el case es tanca o l'avís queda obsolet abans del transport, la notificació `PENDING` passa a `CANCELLED`. El cobrament real vincula `UUID_PAYMENT` al case; saldo zero el tanca i saldo parcial manté la programació existent.

El FINAL de la branca no executa baixa, Moodle ni certificat: `updateSendMsg_FinalClaimEconomicOnly` actualitza només la traça de reclamació i envia una plantilla neutral. La política de pròrrogues és fail-closed: `prepare_notice` només és activable amb `extension_guard_mode=LEGACY_NONE` mentre s'acrediti que no hi pot haver pròrrogues UC-096 actives.

### 1.1. Flux ACTUAL de reclamació sense moviment monetari

1. L'operador obre una de les pantalles legacy de reclamació/morositat.
2. La pàgina carrega candidats segons les consultes de `Intranet.php`.
3. Es mostra pendent, historial textual de reclamació i data corresponent.
4. L'operador marca una o més files i confirma.
5. L'endpoint legacy rep `idInsc` i delega en un writer de `Intranet.php`.
6. El writer actualitza camps legacy com `reclamat`, `data_reclamacio` i/o `pag_observacions`.
7. El mateix writer resol el destinatari i envia SMTP directament.
8. No es crea cap `payment_transaction` si no hi ha ingrés real.
9. No es crea cap factura o rectificativa només per reclamar.

**Limitació:** aquest flux encara no té un expedient SIF estructurat, outbox idempotent ni traça funcional equivalent a la del cobrament.

### 1.2. Flux ACTUAL de cobrament real derivat d'una reclamació

1. `claim-payment-sif.js` detecta una fila amb `data-id-insc` i ofereix **Registrar cobrament**.
2. L'operador informa referència externa, import, data/hora, mètode, banc i observacions.
3. `registerClaimPaymentSif.php` exigeix POST, sessió, same-origin, CSRF, permís de pàgina i payload vàlid.
4. El bridge deriva al servidor `claim_case_id = LEGACY-INSC:<idInsc>:<fase>`; el browser no decideix aquesta identitat.
5. `SifInternalClaimPaymentClient` envia una petició interna signada.
6. L'API SIF autentica la signatura i valida un rol admès a `SIF_CLAIM_PAYMENT_MANAGE_ROLES`.
7. `ClaimPaymentInvoiceLinkRepository` resol o valida una única factura origen de la inscripció i el seu `IDPAG`.
8. `ClaimPaymentReceiptResolver` reutilitza un rebut extern equivalent o bloqueja conflictes.
9. Abans d'un nou CHARGE, `ClaimPaymentLegacySyncService::assertBaselineSynchronized()` comprova que el legacy no divergeix del ledger SIF.
10. `ClaimPaymentBalanceGuard` bloqueja la factura i valida que l'import no supera el saldo.
11. `ClaimPaymentService` construeix i registra un `CHARGE` amb allocation `CLAIM_PAYMENT` sobre la factura existent.
12. `PaymentActionGateway` deixa traça `REQUESTED` i `SUCCEEDED/REUSED/FAILED` a `payment_action_event`.
13. Després del commit SIF, `ClaimPaymentLegacySyncService::syncAfterSifSuccess()` projecta el nou total al legacy.
14. Si aquesta projecció falla, l'API retorna `payment_persisted=true` i `requires_reconciliation=true`; el cobrament no es repeteix.

### 1.3. Flux FINAL del cicle complet

1. Consultar ledger SIF, factura, pagador, participants, venciment, pròrroga i claim-case obert.
2. Revalidar que hi ha deute exigible abans de cada acció.
3. Crear o reutilitzar un **expedient de reclamació** amb estat estructurat.
4. Registrar decisió, actor, motiu, abans/després i correlació.
5. Encolar notificacions a un **outbox idempotent** amb plantilla versionada i destinatari autoritzat.
6. Enviar després del commit i registrar resultat/reintents.
7. Quan entra un ingrés real, executar el flux de cobrament SIF ja implementat.
8. Recalcular saldo. Si queda a zero, tancar l'expedient i cancel·lar avisos futurs; si no, reprogramar segons política.
9. Si cal baixa, certificat o canvi Moodle, derivar a l'UC corresponent sense convertir la reclamació en una mutació acadèmica implícita.
10. Preservar la factura fiscal original i la cadena AEAT.

### 1.4. Casos alternatius i controls

| Cas | Resposta exigible |
| --- | --- |
| Factura abans de cobrar | Reclamar sobre la factura existent; cap segon número fiscal quan arribi la transferència. |
| Reclamació sense cobrament | No crear `payment_transaction` només per enviar correu, trucar o generar URL. |
| Deute parcial | Registrar únicament l'import efectivament rebut i recalcular saldo. |
| Rebut bancari ja conciliat | Reutilitzar el `UUID_PAYMENT` equivalent; no registrar un segon CHARGE. |
| DS_ORDER / provider ref | El canal autoritatiu ha d'haver creat el rebut; el claim flow només el reconcilia. |
| Factura amb diversos orígens | Si no es pot resoldre una única inscripció origen, bloquejar i exigir assignació explícita. |
| Pròrroga vigent | No enviar un recordatori obsolet; UC-96 governa la pròrroga. |
| Morositat amb baixa posterior | La baixa es decideix separadament i classifica el seu impacte fiscal/econòmic. |
| Error de sync legacy posterior | Mantenir el cobrament SIF i obrir reconciliació; mai repetir-lo per reparar la projecció. |
| Retry idempotent | Reutilitzar resultat equivalent; payload contradictori retorna conflicte. |

### 1.5. Rutes i writers legacy auditats

| Fase | Pàgina / JS | Endpoint de dades o mutació | Writer principal |
| --- | --- | --- | --- |
| Primera reclamació | `facturacio-primera-reclamacio-pagament.php` / `facturacio-primera-reclamacio-pagament.js` | `buscarRegistresReclamacio.php`, `updDadesPrimeraReclamacio.php` | `__updateSendMsg_Facturacio_Primera_Reclamacio()` |
| Recordatori final | `facturacio-recordatori-pagament-final.php` / `facturacio-recordatori-pagament-final.js` | `buscarRegistresRecordatorisPagament.php`, `updDadesRecordatoriPagament.php` | `updateSendMsg_Facturacio_Recordatori_Pagament()` |
| Reclamació final | `facturacio-reclamacio-final.php` / `facturacio-reclamacio-final.js` | `showMePeopleLastClaimPay.php`, `updLastClaimPay.php` | `updateSendMsg_LastClaimPay()` |
| Morosos entitat | `facturacio-control-morosos.php` | `showMePeopleEntityClaimPayDefaulter.php`, `updEntityClaimPayDefaulter.php` | `updateSendMsg_EntityClaimPayDefaulter()` |
| Morós sense certificat | `facturacio-control-morosos.php` | `showMePeopleAlumnNoCertClaimPayDefaulter.php`, `updAlumnNoCertClaimPayDefaulter.php` | `updateSendMsg_AlumnNoCertClaimPayDefaulter()` |
| Morós amb certificat | `facturacio-control-morosos.php` | `showMePeopleAlumnCertClaimPayDefaulter.php`, `updAlumnCertClaimPayDefaulter.php` | `updateSendMsg_AlumnCertClaimPayDefaulter()` |
| Cobrament SIF | `claim-payment-sif.js` | `registerClaimPaymentSif.php` | API interna `/api/claim-payments/register.php` |

### 1.6. Proves funcionals de tancament

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| MR-12-01 | Primera reclamació sense ingrés real | Avís registrat, factura original vigent i cap moviment monetari nou. |
| MR-12-02 | Pròrroga aprovada abans d'un recordatori | Revalidar venciment i no enviar reclamació obsoleta. |
| MR-12-03 | Factura d'empresa amb tres participants | Destinatari i via del pagador legítim; no tres deutes individuals ficticis. |
| MR-12-04 | Transferència cobrada i legacy pendent | Reutilitzar/reconciliar `UUID_PAYMENT`; no segon CHARGE. |
| MR-12-05 | Baixa acadèmica després de reclamació | Classificar efecte independent sense anul·lació automàtica de factura. |
| MR-12-06 | Morós vol pagar però la factura és d'empresa | Oferir la via autoritzada del responsable, sense reactivar checkout individual. |
| MR-12-07 | Ordenar qualsevol taula de reclamació amb UI SIF activa | Les files conserven `data-id-insc` i el botó Registrar cobrament continua disponible. |
| MR-12-08 | Sync legacy falla després del commit SIF | HTTP 409 de reconciliació, cobrament preservat i retry sense duplicat. |

## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Operador de cobrament" as O
actor "Responsable del deute" as R
rectangle "UC-012 · Morositat i reclamació" {
 usecase "Consultar deute exigible" as Debt
 usecase "Registrar avís / reclamació" as Notice
 usecase "Gestionar pròrroga
UC-096" as Delay
 usecase "Registrar cobrament real
UC-024" as Pay
 usecase "Resoldre estat acadèmic
UC-095/124" as Academy
 usecase "Classificar baixa
UC-072/074" as Cancel
}
O --> Debt
O --> Notice
O --> Delay
O --> Pay
O --> Academy
O --> Cancel
R --> Pay
Notice ..> Debt : <<include>>
Pay ..> Debt : <<include>>
@enduml
```

## 3. Diagrama de classes ACTUAL

```mermaid
classDiagram
direction LR

class ClaimPaymentUi {
  <<JS existent>>
  +decorateRows()
  +submitPayment()
}
class ClaimPaymentBridge {
  <<registerClaimPaymentSif.php>>
  +validateSessionCsrfPermission()
  +deriveClaimCaseId()
}
class SifInternalClaimPaymentClient {
  <<PHP existent>>
  +registerByInscription()
  +registerByUuid()
  +registerByNumVisible()
}
class InternalApiAuthenticator {
  <<PHP existent>>
  +authenticate()
}
class ClaimPaymentInvoiceLinkRepository {
  <<PHP existent>>
  +resolveUniqueOriginForInscription()
  +assertUuidMatches()
  +assertNumVisibleMatches()
}
class ClaimPaymentReceiptResolver {
  <<PHP existent>>
  +resolveExisting()
  +assertMayCreateNew()
}
class ClaimPaymentBalanceGuard {
  <<PHP existent>>
  +assertMayCharge()
}
class ClaimPaymentLegacySyncService {
  <<PHP existent>>
  +assertBaselineSynchronized()
  +syncAfterSifSuccess()
}
class ClaimPaymentService {
  <<PHP existent>>
  +registerByUuidInTransaction()
}
class ClaimPaymentPayloadBuilder {
  <<PHP existent>>
  +forExistingInvoice()
}
class PaymentService {
  <<PHP existent>>
  +registerPaymentInTransaction()
}
class PaymentActionGateway {
  <<PHP existent>>
  +run()
}
class PaymentActionEventRepository {
  <<PHP existent>>
  +append()
}

ClaimPaymentUi --> ClaimPaymentBridge
ClaimPaymentBridge --> SifInternalClaimPaymentClient
SifInternalClaimPaymentClient --> InternalApiAuthenticator : signed request
InternalApiAuthenticator --> ClaimPaymentInvoiceLinkRepository
ClaimPaymentInvoiceLinkRepository --> ClaimPaymentReceiptResolver
ClaimPaymentReceiptResolver --> ClaimPaymentBalanceGuard
ClaimPaymentBalanceGuard --> ClaimPaymentService
ClaimPaymentService --> ClaimPaymentPayloadBuilder
ClaimPaymentService --> PaymentService
PaymentActionGateway --> ClaimPaymentService : transactional action
PaymentActionGateway --> PaymentActionEventRepository : audit
PaymentActionGateway --> ClaimPaymentLegacySyncService : after SIF commit
```

## 4. Diagrama de classes FINAL

```mermaid
classDiagram
direction LR

class DebtClaimLifecycleService {
  <<IMPLEMENTAT_NO_VERIFICAT>>
  +prepareNotice(actor,input)
  +completeNotice(actor,input)
  +claimNotificationDelivery(actor,uuidNotification)
  +completeNotificationDelivery(actor,input)
  +resolveAfterPayment(actor,input)
}
class DebtClaimCaseRepository {
  <<IMPLEMENTAT_NO_VERIFICAT>>
  +openOrReuse()
  +prepareNotice()
  +completeNotice()
  +recordPaymentLink()
  +findOpenBySource()
}
class DebtClaimPolicy {
  <<IMPLEMENTAT_NO_VERIFICAT>>
  +evaluate(stage,lastNoticeAt,extensionActive,now,context)
  +version()
}
class DebtClaimNotificationService {
  <<IMPLEMENTAT_NO_VERIFICAT>>
  +enqueue(db,case,event)
}
class NotificationOutboxDeliveryService {
  <<IMPLEMENTAT_NO_VERIFICAT>>
  +claim(db,uuidNotification,channel)
  +complete(db,uuidNotification,uuidAttempt,accepted)
  +cancelPending(db,uuidNotification,reason)
}
class ClaimPaymentService {
  <<IMPLEMENTAT>>
}
class AcademicDecisionGateway {
  <<UC-095/124>>
}
class CancellationGateway {
  <<UC-072/074>>
}

DebtClaimLifecycleService --> DebtClaimCaseRepository
DebtClaimLifecycleService --> DebtClaimPolicy
DebtClaimLifecycleService --> DebtClaimNotificationService
DebtClaimLifecycleService --> NotificationOutboxDeliveryService
DebtClaimLifecycleService --> ClaimPaymentService : when money is real
DebtClaimLifecycleService --> AcademicDecisionGateway : separate decision
DebtClaimLifecycleService --> CancellationGateway : separate decision
```

## 5. Seqüència A — ACTUAL reclamació legacy sense moviment monetari

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as Pantalla legacy
participant AJAX as Endpoint legacy
participant I as Intranet.php
participant L as BD legacy
participant SMTP as MailSMTPComvive

O->>UI: Marca inscripció per reclamar
UI->>AJAX: POST idInsc
AJAX->>I: writer específic de fase
I->>L: Llegir inscripció/curs/pagador
I->>L: UPDATE reclamat/data_reclamacio/pag_obs
I->>SMTP: Enviar correu directament
SMTP-->>I: resultat/exception
I-->>AJAX: OK o error textual
AJAX-->>UI: resposta
Note over I,SMTP: No hi ha outbox transaccional acreditat
```

## 6. Seqüència B — ACTUAL cobrament de reclamació SIF

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as claim-payment-sif.js
participant B as registerClaimPaymentSif.php
participant C as SifInternalClaimPaymentClient
participant A as InternalApiAuthenticator
participant API as claim-payments/register.php
participant Link as ClaimPaymentInvoiceLinkRepository
participant Receipt as ClaimPaymentReceiptResolver
participant Guard as ClaimPaymentBalanceGuard
participant G as PaymentActionGateway
participant CPS as ClaimPaymentService
participant PS as PaymentService
participant SIF as BD SIF
participant Legacy as BD legacy

O->>UI: Registrar ingrés confirmat
UI->>B: POST + CSRF + requestId
B->>B: sessió + same-origin + permís + fase
B->>C: registerByInscription(...)
C->>A: petició interna signada
A-->>API: actor autenticat + request_id
API->>API: validar role + payload
API->>Link: resoldre factura/IDPAG de la inscripció
Link-->>API: UUID_FACTURA + NUM_VISIBLE + IDPAG
API->>Receipt: cercar rebut extern equivalent
alt rebut existent vàlid
  Receipt-->>API: UUID_PAYMENT reutilitzat
else rebut nou admès
  API->>Legacy: comprovar baseline
  API->>Guard: assertMayCharge(F, import)
  Guard->>SIF: SELECT factura FOR UPDATE + ledger
  Guard-->>API: saldo anterior
  API->>G: run(LINK_CLAIM_PAYMENT)
  G->>SIF: payment_action_event REQUESTED
  G->>CPS: registerByUuidInTransaction
  CPS->>PS: registerPaymentInTransaction
  PS->>SIF: payment_transaction + payment_allocation
  G->>SIF: payment_action_event SUCCEEDED/REUSED
end
API->>Legacy: syncAfterSifSuccess
alt sync OK
  API-->>B: ok + payment + legacy_payment_sync
else sync falla
  API-->>B: 409 payment_persisted + requires_reconciliation
end
B-->>UI: JSON
UI-->>O: resultat
```

## 7. Seqüència C — FINAL reclamació governada amb outbox

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as Intranet
participant D as DebtClaimCoordinator
participant Ledger as Ledger/Factura SIF
participant Case as ClaimCaseRepository
participant Policy as ClaimPolicy
participant Outbox as NotificationOutbox
participant Worker as Notification worker

O->>UI: Confirmar avis/reclamació
UI->>D: request(claim/debt, actor)
D->>Ledger: rellegir saldo, pagador, pròrroga
D->>Policy: validar que l'avís és exigible
alt NO_CHANGE / no exigible
  D-->>UI: no canvi o reprogramació
else exigible
  D->>Case: open/reuse + append transition
  D->>Outbox: enqueue idempotent
  D-->>UI: commit + claim state
  Worker->>Outbox: reclamar job
  Worker->>Worker: enviar plantilla versionada
  Worker->>Outbox: registrar lliurament/retry
end
Note over D,Ledger: Cap mutació fiscal pel simple avís
```

## 8. Traçabilitat

| Àrea | Evidència |
| --- | --- |
| Fitxa funcional | [UC-012](../06-fitxes-funcionals/uc-012.md) |
| Activitats per pàgina | [ACTUAL/FINAL](uc-012-activitats-morositat-reclamacio-actual-final.md) |
| Cobrament derivat | [UC-024](uc-024-registrar-cobrament-reclamacio.md) |
| Pròrroga | [UC-096](../06-fitxes-funcionals/uc-096.md) |
| Estat acadèmic | [UC-095](../06-fitxes-funcionals/uc-095.md) |
| UI cobrament | [claim-payment-sif.js](../../codi-drive/intranet-actual/js/claim-payment-sif.js) |
| Guard writers legacy | [ClaimLegacyMutationGuard.php](../../codi-drive/intranet-actual/ClaimLegacyMutationGuard.php) |
| Bridge intranet | [registerClaimPaymentSif.php](../../codi-drive/intranet-actual/ajax/facturacio/registerClaimPaymentSif.php) |
| Client intern | [SifInternalClaimPaymentClient.php](../../codi-drive/intranet-actual/SifInternalClaimPaymentClient.php) |
| API SIF | [claim-payments/register.php](../../sif/public/api/claim-payments/register.php) |
| Servei cobrament | [ClaimPaymentService.php](../../sif/src/Service/ClaimPaymentService.php) |
| Payload/idempotència | [ClaimPaymentPayloadBuilder.php](../../sif/src/Service/ClaimPaymentPayloadBuilder.php) |
| Factura ↔ inscripció | [ClaimPaymentInvoiceLinkRepository.php](../../sif/src/Repository/ClaimPaymentInvoiceLinkRepository.php) |
| Rebut extern | [ClaimPaymentReceiptResolver.php](../../sif/src/Service/ClaimPaymentReceiptResolver.php) |
| Saldo/concurrència | [ClaimPaymentBalanceGuard.php](../../sif/src/Service/ClaimPaymentBalanceGuard.php) |
| Sync legacy | [ClaimPaymentLegacySyncService.php](../../sif/src/Service/ClaimPaymentLegacySyncService.php) |
| Auditoria | [PaymentActionGateway.php](../../sif/src/Service/PaymentActionGateway.php) · [PaymentActionEventRepository.php](../../sif/src/Repository/PaymentActionEventRepository.php) |
| Ledger | [PaymentService.php](../../sif/src/Service/PaymentService.php) |
| Regressions legacy | [ClaimPaymentLegacyBoundaryTest.php](../../sif/tests/Integration/ClaimPaymentLegacyBoundaryTest.php) |
| Tests de claim payment | `sif/tests/Integration/ClaimPayment*Test.php` + `sif/tests/Unit/ClaimPaymentPayloadBuilderTest.php` |
| Suite CI | [sif-tests.yml](../../.github/workflows/sif-tests.yml) |
| Fluxos de facturació | [04-fluxos-facturacio.md](../03-canvis-pendents/04-fluxos-facturacio.md) |

## 9. Estat documentat / implementat / verificat / pendent

| Element | Documentat | Implementat a la branca | Verificat |
| --- | --- | --- | --- |
| Pantalles legacy de reclamació | Sí | Sí | Revisió estàtica |
| Guard POST/same-origin/CSRF/permisos | Sí | Sí | Tests escrits; CI verd pendent |
| Request ID/idempotència durable writers | Sí | Sí, via `ClaimLegacyMutationExecutor` + hash de `debt_claim_event` | Tests escrits; CI/MySQL pendent |
| Claim case estructurat | Sí | Sí: `debt_claim_case` / `debt_claim_event` | Migració/tests escrits; execució pendent |
| Política/versionat de terminis | Sí | Sí: FIRST/COURSE_END/FINAL/DEFAULTER alineats amb SQL legacy | Unit tests escrits; execució pendent |
| Outbox notificacions UC-012 | Sí | Sí: enqueue + claim at-most-once + completion | Tests escrits; transport real pendent d'E2E |
| Cancel·lació d'avisos obsolets | Sí | Sí: `CANCELLED_AT/CANCEL_REASON`; case tancat/política obsoleta | Tests escrits; execució pendent |
| Separació FINAL baixa/certificat/Moodle | Sí | Sí amb lifecycle actiu | Boundary test escrit; E2E pendent |
| Botó/diàleg de cobrament SIF | Sí | Sí | Test boundary existent; CI verd pendent |
| API signada + rol | Sí | Sí | Tests existents; CI verd pendent |
| Resolució factura/inscripció | Sí | Sí | Tests d'integració existents; CI verd pendent |
| Idempotència/rebut extern | Sí | Sí | Tests existents; CI verd pendent |
| Balance guard | Sí | Sí | Tests existents; CI verd pendent |
| Auditoria `payment_action_event` | Sí | Sí | Tests existents; CI verd pendent |
| Sync SIF→legacy | Sí | Sí | Tests existents; CI verd pendent |
| Cobrament → claim case | Sí | Sí: parcial manté case, total tanca; UUID canònic retornable | Tests escrits; execució pendent |
| Preflight d'activació | Sí | Sí: esquema/flags/rol/guard pròrroga | Execució preproducció pendent |
| Proves MR/RC crítiques | Sí | Automatització parcial/ampliada | E2E/preproducció pendent |

**Criteri de tancament:** no marcar `VERIFIED` fins que la suite SIF/MySQL estigui en verd sobre el commit d'entrega, el preflight sigui satisfactori i existeixi evidència E2E/preproducció de no duplicació, cancel·lació d'avisos obsolets, cobrament parcial/total, fallades de sync i absència d'efectes acadèmics al FINAL amb lifecycle actiu.
