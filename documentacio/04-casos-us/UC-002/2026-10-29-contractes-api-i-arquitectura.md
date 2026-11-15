# UC-002 — Contractes API, transaccions, seguretat i arquitectura tècnica

**Baseline estàtica:** [main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7). **No s'ha fet un test HTTP**. Distingir el comportament *accessible* de l'implementat però **inabastable per barrera**. Relació: [fitxa funcional](2026-10-29-fitxa-funcional-vigent.md), [persistència](2026-10-29-persistencia-migracions-preflight.md), [seqüència i components](2026-10-29-uml-operativa-main.md).

## 1. Contractes de frontera: HTTP actual i preparat

| Camí físic a repo | Mètode / destinació | Comportament **efectiu** al SHA | Preparació sota barrera |
| --- | --- | --- | --- |
| `intranet/alumnes-pagaments.php` | Vista Intranet | **503** JSON `UNAVAILABLE`, predispatch, `return` | Pàgina + CSRF + scripts UX preparats |
| `intranet/ajax/alumnes/efectuarPagament.php` | POST controlador monetari | **503** JSON amb `boundary=UC002_PRE_DISPATCH_503`, `command_confirmed=false`, `mutation_performed=false`, `recovery_required=false` | Sessió, rol, CSRF, normalització d'acció, consulta SIF, cobrament/autorecuperació |
| `intranet/ajax/alumnes/mostrarModalInfoPag.php` | Consulta modal | **503** predispatch | HMAC read-only de factura, `SifPaymentWorkspace` |
| `intranet/ajax/alumnes/uc002ModalConsulta.php` | Consulta matrícula | **503** amb `mutation_performed=false` | `POST`, JSON només `id_insc`, lectura SIF/autorització |
| `intranet/ajax/alumnes/uc002ObservacionsPagament.php` | Notes | **503** amb `notification_queued=false`, `mail_sent=false` | `PREVIEW`, `SAVE`, `INSPECT_SAVE`, `INSPECT_HOLD`; `SAVE_SEND` prohibida (403) inclús després d'un cutover del 503 |
| `intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` | GET antic | **410**; no mutació | Cap: tombstone permanent |
| `intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php` | GET antic | **410**; no SMTP | Cap: tombstone permanent |
| `sif/public/api/payments/register.php` | **POST** intern signat HMAC | Endpoint SIF executable: els canals autoritzats utilitzen escriptor compartit; **pilot ordinari UC-002 OFF** | Validació, `PaymentActionGateway`, `PaymentService`, atribució i postcommit |
| `sif/public/api/payments/manual-notice.php` | Handoff avís manual | **503** predispatch | Ruta independent d'UC-058; no representa `SAVE_SEND` |

**Seguretat:** un flag PHP o camp de formulari no pot retirar els 503. No pressuposem que una ruta SIF accessible internament estigui desplegada a cap entorn.

## 2. `register.php`: contracte signat SIF del cobrament

**Transport:** POST JSON amb cos cru signat i verificat per `InternalApiAuthenticator::authenticate($_SERVER, $rawBody, 'POST', payment_signed_path)`. Ruta configurada per defecte `/api/payments/register.php`. No reproduir aquí l'algoritme HMAC/nonce: reutilitzar el contracte transversal d'autenticació `InternalApiAuthenticator`, `InternalApiRequestRepository` i `sif/config/sif.php`. L'actor i rols autoritzats deriven de signatura/servidor; `payments.write_roles` no es poden aportar al payload del navegador.

**Payload que construeix la UI preparada `SifPaymentWorkspace::buildPaymentPayload()`:**

| Camp | Semàntica / regla al codi |
| --- | --- |
| `idempotency_key` | `INTRANET|PAGAMENT|COMMAND:<uuidv4>` obtingut de `command_id`; no és el rebut bancari |
| `movement_type` | Exactament `CHARGE` per UC-002 ordinària |
| `method` | `MANUAL` o `TRANSFERENCIA`; transferència Intranet amb `bank` obligatori |
| `source_channel` | `INTRANET`; `REDSYS`/`TPV` rebutjats pel registre genèric |
| `amount` | Decimal positiu exacte; no `float` inventat; igual a suma de `allocations[].amount` |
| `movement_date` | Data civil validada per `PaymentPayloadValidator` i preparació UI; zona de negoci segons config/UI |
| `allocations` | Llista amb una assignació ordinària: `uuid_factura`, `amount`, `allocation_type` (`INVOICE_PAYMENT` o `INSTALLMENT_PAYMENT` segons subflux); guard SIF bloqueja F1/A |
| `enrollment_allocations` | Optatiu per atribució de fons ja resolta al SIF; no fer servir amb `INSTALLMENT_PAYMENT` |
| `derive_enrollment_order` | Opt-in booleà només del pilot UC-002; qualsevol presència fora pilot es rebutja, fins i tot `false` |
| `inscription_id` | Obligatori en fraccions `INSTALLMENT_PAYMENT`, pertanyent a factura i a snapshot autoritatiu |
| `reference` | Referència externa estable, obligatòria en manual/transferència Intranet. Identitat de rebut independent de l'idempotència |
| `bank` | Metadada obligatòria per `TRANSFERENCIA` Intranet |
| `provider_ref`, `ds_order` | Camps transversals reconeguts pel validador/rebuts; **no** autoritzen canal PSP genèric UC-002 |
| `created_by`, `flow_variant`, `notes`, `correlation_id` | Valors derivats o textuals; no substitueixen l'actor signat ni la comprovació de factura/fons |

**Validació SIF transversal `PaymentPayloadValidator`:** exigeix `idempotency_key`, `movement_type`, `method`, `source_channel`, `amount`, `movement_date`, `allocations`; tota assignació té `uuid_factura`, `amount`, `allocation_type`; suma exacta; `INSTALLMENT_PAYMENT` només una assignació i `inscription_id`. Aquest validador admet més variants per a altres canals; **les polítiques UC-002 les restringeixen**.

**Nota de precisió:** les descripcions de camps són contractes **de codi**. No s'ha contrastat un exemple complet request/response amb un HTTP real al SHA; cap exemple JSON sintètic s'etiqueta com a prova.

## 3. Resposta tipificada del SIF i traducció d'Intranet

- `PaymentOutcomeMapper::success`: `CREATED` si `idempotency_reused=false`, o `REUSED` si `true`. El resultat integra `uuid_payment` i metadades servidor; `web_projection` i `manual_receipt_notice` només en branca pilot quan pertoqui.
- `PaymentOutcomeMapper::failure`: `CONFLICT` amb HTTP 409; `PENDING_RETRY` amb HTTP 503 (inclou deadlocks, lock timeout, pèrdua de connexió PDO classificats); `ERROR` en altres errors. HTTP específics poden ser 400/403/405/422/500, segons font del rebuig.
- `SifPaymentCommandResult::execute` a Intranet exigeix HTTP **200 o 201** + `ok=true`, UUID_PAYMENT vàlid i `idempotency_reused` booleà. Contradiccions amb `command_confirmed/recovery_required/mutation_performed` són **ACK ambigu** i retornen `recovery_required=true`, `mutation_performed=null`: no s'ha de concloure rollback SIF.
- Una lectura de refresc fallida **no desconfirma** el pagament original. La vista pot portar `workspace_refresh_required=true` i ACK confirmat.
- Errors 5xx de `PaymentOutcomeMapper` no exposen detalls interns: missatge públic `Internal server error`. La prova d'aquesta redacció no substitueix revisió de logs reals.

## 4. Política pilot i restriccions fiscals transaccionals

`Uc002OrdinaryPilotPolicy::enabled($config,$payload)` exigeix:

```text
SIF_UC002_ORDINARY_CORE_ENABLED === "1"
config.env in development | test | preproduction
source_channel = INTRANET
method in MANUAL | TRANSFERENCIA
movement_type = CHARGE
idempotency_key ~ ^INTRANET\|PAGAMENT\|COMMAND:<UUIDv4>$
```

Això governa només l'**opt-in d'escriptura ordinària** dins SIF; no habilita un endpoint d'Intranet ni una ruta PROD.

**Precisió important del perímetre OFF:** `register.php` és un endpoint HMAC **compartit**. Després de calcular `$uc002Pilot=false`, el codi rebutja `derive_enrollment_order` si el camp és present, però continua el camí genèric `PaymentService::registerPaymentInTransaction` per a altres peticions vàlides. Per tant, «pilot UC-002 OFF» **no equival** a «totes les peticions INTRANET/MANUAL/TRANSFERENCIA a `register.php` són rebutjades». L'HTTP `503` del controlador d'Intranet és una barrera diferenciada. Un altre caller intern amb credencial HMAC i rol autoritzat no queda automàticament tallat pel `503` del controlador web.

**Punt de revisió de seguretat, no vulnerabilitat demostrada:** verificar amb fixtures i autorització que un payload que pretengui explotar el camí genèric sense `derive_enrollment_order` no introdueixi un cobrament ordinari fora de la política UC-002 ni ometi `Uc002ManualInvoiceScopeGuard`/regles de procedència. `PaymentEnrollmentFundAllocationService::assertAttributionContract` comprova la cobertura d'inscripció i exigeix pla/fons en diversos casos, però no substitueix automàticament tots els criteris del guard UC-002. Aquesta possibilitat es dedueix de la lectura estàtica i **no s'ha provat**; coordinar-la amb la fase conjunta #1239 i el propietari de l'endpoint abans de qualsevol activació, sense obrir un segon writer ni canviar el codi en aquesta PR.
 `Uc002ManualInvoiceScopeGuard::assertOrdinary` treballa amb transacció oberta: bloqueig `factura` + lectura amb `FOR UPDATE` de `fact_rels` i `factura_linia`. Exigeix F1/A/ISSUED, família CURS ordinària i una assignació fiscal exacta. `OrderedEnrollmentPaymentPlan` llegeix saldo i origens sota locks; `PaymentEnrollmentFundAllocationService` exigeix contracte de procedència i manté compatibilitat amb callers que tenen pilot OFF.

**Cicle transaccional real de `register.php`:**

1. Validació de cos/HMAC i context d'auditoria; `PaymentActionGateway` crea intent/auditoria i executa transacció.
2. Guàrdies de moviment, rol, rebut extern i pilot; lectura fiscal SIF sota locks; `PaymentService::registerPaymentInTransaction`; assignacions i fons dins el mateix límit.
3. `PaymentActionGateway` finalitza abans d'intentar postcommit. Els missatges de `PENDING` de WEB/UC-058 són **efectes posteriors**, no prova d'un segon rollback.
4. `Uc002WebPaymentProjectionRuntime::afterCommit` només amb `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1`. Rellegir `UUID_PAYMENT`, IDEMPOTENCY, `payment_allocation`, import/mètode/identitat real; usa credencial WEB writer **dedicada**; errors → `PENDING`, `retry_payment=false`.
5. `Uc002OrdinaryManualReceiptPostcommitRuntime::afterCommit` només quan la projecció és `PROJECTED` i els flags `SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED`, `SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED`, `SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED`, `SIF_UC047_WEB_WRITE_ENABLED` permeten el circuit. UC-047 ha de donar `VERIFIED` abans de l'outbox UC-058. **No envia SMTP inline.**

## 5. Intranet: accions i respostes preparades

`Uc002PaymentActionPolicy::normalize()` només admet `REGISTER_PAYMENT` i `ISSUE_AND_PAY`. La segona requereix el guard fiscal `Uc023FirstFractionIssueGuard` carregat condicionalment, amb 503 fail-closed si manca; no és una reetiquetació del CHARGE ordinari. El `SifPaymentWorkspace::decide` identifica al servidor `ROUTE_UC105`, `RECONCILIATION_REQUIRED`, `REVIEW_RECEIPT_CONFLICT`, `REVIEW_SIF_SNAPSHOT`, `ROUTE_CLAIM_PAYMENT`, `ROUTE_SPECIAL_PAYMENT`, `ROUTE_UC104`, `ROUTE_FISCAL_FAMILY` i `REVIEW_ENROLLMENT_ATTRIBUTION`. No tots són endpoints: molts són **veredictes de UI**, sense dret de mutació en aquest camí.

La ruta de notes és un **contracte separat, no econòmic**. `Uc002LegacyNoteHttpActionPolicy` permet `PREVIEW`, `SAVE`, `INSPECT_HOLD`, `INSPECT_SAVE`, però denega `SAVE_SEND` amb 403 fins i tot en el codi preparat. El writer WEB de notes no està obert per HTTP: retorn efectiu 503 abans de comprovar el mètode, origen, sessió o esquema. Les dues decisions sobre correus (alumne + Secretaria, cap adreça absent, Secretaria via `getauthSecretaria()`) són **aprovades documentalment però no estan implementades com a enviament autoritzat**. Vegeu [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237).

## 6. Recuperació després d'interrupció

El CLI privat `sif/scripts/recover-uc002-web-payment.php` és executable **només en PHP CLI**: `--list [--after=UUID_FACTURA]` inspecciona candidats per pàgines de 100 basades en el ledger `payment_transaction/payment_allocation`; `UUID_FACTURA [--apply]` pot reprendre la projecció i postcommit **d'un rebut ja existent**, sense `registerPayment`. `--apply` no s'ha executat en aquesta auditoria i no s'ha d'utilitzar en dades reals sense acceptació i permisos. Reconsulta de `UUID_PAYMENT` original per cada avís; `smtp_attempted=false` i `retry_payment=false`.

**Error operatiu diferenciable:** (a) transacció SIF no confirmada, (b) SIF confirmat/ACK perdut, (c) SIF confirmat i WEB pendent, (d) WEB projectat però UC-047 o UC-058 pendent, (e) notificació en cua o `SENT`. Només (a), amb evidència de rollback, pot iniciar decisió de crear nou rebut; (b)–(e) exigeixen relectura/reutilització i no un altre CHARGE.

## 7. Observabilitat, protecció i entorns

- Traça d'operació a `PaymentActionGateway`, `PaymentActionEventRepository`, `PaymentRepository` i reclamació d'identitat externa; no donar per verificada la custòdia efectiva de logs a hosting.
- No incloure secrets HMAC, credencials SQL, correus personals o notes en URL/logs/diagrames. Endpoints de lectura monetària via sessió/CSRF/HMAC; no reactivar GET mutadors.
- `SIF_UC002_WEB_WRITER_DSN/USER/PASSWORD`: configuració de writer WEB separada del legacy; per test, fixture aïllat. L'efectiva a DEV/PRE/PROD **no s'ha comprovat**.
- Contractes de PAY i desplegament general: [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md), [separació WWW/PAY](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md). No dupliquem diagrama de desplegament.

## 8. Matriu de codis, ACK i decisió de reintent

**Font de codi:** `sif/src/Exception/SifException.php` (constructors `validation/conflict/unauthorized/forbidden/unavailable`), `sif/src/Service/PaymentOutcomeMapper.php`, `intranet/SifPaymentCommandResult.php`, `intranet/Uc002PaymentFailureOutcome.php`, `intranet/ajax/alumnes/efectuarPagament.php`. Aquesta matriu separa el **codi d'error nominal** del **coneixement de si s'ha arribat a despachar el cobrament**.

| Situació | Resultat HTTP preparat o efectiu | `outcome` SIF | Es pot donar el CHARGE per no executat? | Actuació segura |
| --- | --- | --- | --- | --- |
| Frontera d'Intranet actual | **503** predispatch, `boundary=UC002_PRE_DISPATCH_503`, `mutation_performed=false` | No hi ha dispatch SIF | **Sí**, per aquesta petició d'Intranet | No forçar el cutover |
| GET mutador legacy | **410** tombstone | Cap | **Sí**, per aquella ruta | Mantenir retirada la ruta |
| Mètode SIF diferent de POST | **405** abans de l'escriptor | No negoci | **Sí**, per aquesta petició | Corregir caller; no usar GET |
| JSON d'entrada invàlid, validació de camps | **400/415/422** segons frontera | Normalment `ERROR` | **Només si** és prova del límit predispatch; un HTTP 422 genèric per si sol no prova rollback remot | Revalidar payload i identitat al SIF |
| Actor/HMAC no vàlid, rol no autoritzat | **401/403** segons capa | `ERROR` si arriba a mapper | Sense prova d'escriptura, però no extrapolar a altres intents | Revisar autorització, auditar |
| Rebut extern aliè, factura no F1/A, saldo / atribució en conflicte | **409** | `CONFLICT` | Per aquell intent SIF rebutjat; verificar si hi havia rebuts previs | Conciliar i no crear identitats alternatives |
| Deadlock/lock timeout/desconnexió PDO | **503** (tipificació `PENDING_RETRY`) | `PENDING_RETRY` | **No inferir-ho d'un timeout** | Reconsulta original `IDEMPOTENCY_KEY` / rebut |
| Qualsevol error 5xx després d'haver fet dispatch des d'Intranet | **502** amb `PAYMENT_RESULT_UNCONFIRMED`, `mutation_performed=null`, `recovery_required=true` | Pot ser desconegut | **No** | Conservar `command_id`/referència, consultar SIF |
| Resposta 202/204, ACK sense UUID o contradicció entre `mutation_performed` i `idempotency_reused` | Tractada per `SifPaymentCommandResult` com a **no confirmada** | No donar `CREATED` per confirmat | **No** | Relectura i recuperació original |
| SIF `CREATED` / `REUSED` vàlid, refresc de vista fallit | **200** tipificat; `workspace_refresh_required=true` | `CREATED/REUSED` | **No**: l'ACK de CHARGE continua vigent | Reconsultar vista sense nou pagament |
| COMMIT SIF, projecte WEB/UC-047/UC-058 pendent | ACK monetari preservat, detall `PENDING/REVIEW` i `retry_payment=false` | `CREATED/REUSED` si vàlid | **No** | Recuperar exclusivament el postcommit |

**Nota decisiva:** `PaymentOutcomeMapper` classifica `PDOException` SQLSTATE `40001` i codis de controlador `1205/1213/2006/2013` com a 503; aquesta **classificació no és una prova de rollback**, sobretot si el caller ha perdut l'ACK del commit. Els errors previs al dispatch amb prova explícita `UC002_PRE_DISPATCH_NO_MUTATION` són diferents de l'absència d'una resposta o d'un 5xx sense context.

**Prova pendent:** amb dos processos i fallada de transport injectada, verificar que un reintent usa la mateixa identitat original i que la conciliació no fa segon `CHARGE`, no sobreassigna ni fa nova F1. Validació conjunta [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## 9. Punts de verificació pendents

**P0:** casos HTTP reals, actor/autenticació, CSRF/HMAC, diferents entorns; **P1:** MySQL8, locks, idempotència de rebut i dues sessions; **P1:** transport de l'ACK, postcommit WEB/UC-047/058, CLI amb credencials dedicades; **P1:** notes `SAVE_SEND` amb destinatari i outbox propi; **P2:** executar i verificar la matriu de codis d'error d'Intranet i SIF documentada a l'apartat 8. No considerar-ho complet fins a resultats de [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

**Estat d'aquest document:** contractes del codi descrits i **PREPARATS EN PR**, no API activada ni validació funcional.
