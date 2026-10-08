# UC-002 · Inventari de codi PHP/JS ACTUAL / FINAL

**Revalidació:** 2026-10-08  
**Tall base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Implementació de tancament:** PR #215 (`audit/uc-002-closeout-2026-10-07`)  
**Nota:** el nom del fitxer conserva `2026-10-03` per compatibilitat d’enllaços; el contingut és l’inventari revalidat.

## 1. Frontera intranet

| Fitxer | Paper | Estat actual |
|---|---|---|
| `codi-drive/intranet-actual/alumnes-pagaments.php` | shell pantalla | IMPLEMENTAT |
| `codi-drive/intranet-actual/js/alumnes-pagaments.js` | cerca, workspace i comandes JSON | IMPLEMENTAT |
| `ajax/alumnes/buscarInfomacioPagament.php` | cerca SIF per DNI/regal/factura | IMPLEMENTAT; POST JSON |
| `ajax/alumnes/mostrarModalInfoPag.php` | vista econòmica SIF | IMPLEMENTAT; POST JSON |
| `ajax/alumnes/efectuarPagament.php` | adaptador de mutació UC-002 | IMPLEMENTAT; SIF autoritatiu |
| `ajax/alumnes/mostrarModalConfPag.php` | confirmació legacy | RETIRAT; HTTP 410 |
| `ajax/alumnes/analitzarFitxerTPV.php` | conciliació CSV TPV | IMPLEMENTAT; no crea diners |
| `LegacyInvoiceReadContext.php` | sessió + lectura autoritzada | IMPLEMENTAT |
| `LegacyInvoiceMutationAuthorization.php` | same-origin + permís edició | IMPLEMENTAT |
| `SifAuthenticatedActor.php` | actor i rols de sessió | IMPLEMENTAT |
| `SifInternalApiClient.php` | client HMAC cap al SIF | IMPLEMENTAT |
| `SifPaymentWorkspace.php` | projecció, decisió i payload | IMPLEMENTAT |
| `Intranet.php` | classe legacy serialitzada i mètodes històrics | PRESENT (~1,48 MB); `consultaRolsEdiicio()` i `efectuarPagament()` verificats al blob. El writer legacy existeix però no forma part de la frontera UC-002 actual |

Les còpies `intranet-actual` i `intranet-nova-canvis-verifactu` de `efectuarPagament.php` tenen el mateix blob SHA al tall revalidat.

## 2. API i nucli SIF UC-002

| Fitxer | Responsabilitat | Estat |
|---|---|---|
| `sif/public/api/payments/register.php` | POST autenticat + rol + audit gateway | IMPLEMENTAT |
| `InternalApiAuthenticator.php` | HMAC, timestamp, actor, rols, replay | IMPLEMENTAT |
| `InternalApiRequestRepository.php` | claim `request_id` | IMPLEMENTAT |
| `PaymentAuditContextFactory.php` | context actor/request/correlation | IMPLEMENTAT |
| `PaymentActionGateway.php` | REQUESTED + terminal transaccional | IMPLEMENTAT |
| `PaymentActionEventRepository.php` | persistència audit | IMPLEMENTAT |
| `PaymentService.php` | crear/reutilitzar/reconciliar | IMPLEMENTAT |
| `PaymentPayloadValidator.php` | contracte monetari | IMPLEMENTAT |
| `PayloadIdempotencyValidator.php` | hash v1/v2 | IMPLEMENTAT |
| `PaymentRepository.php` | moviment, assignació, claim extern, saldo | IMPLEMENTAT |
| `PaymentStatusCalculator.php` | estat cobrament | IMPLEMENTAT |
| `InstallmentEnrollmentFundAllocationService.php` | atribució fracció → `ID_INSC` | IMPLEMENTAT EN BRANCA |
| `PaymentEnrollmentFundAllocationService.php` | pla determinista multiinscripció | IMPLEMENTAT EN BRANCA |
| `EnrollmentFundMovementRepository.php` | ledger per inscripció | IMPLEMENTAT |
| `PaymentOutcomeMapper.php` | `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR` | IMPLEMENTAT EN BRANCA |

## 3. Invariants verificats estàticament

- `amount > 0`; assignacions > 0; màxim dos decimals.
- suma d’assignacions exactament igual a l’import del moviment.
- reintent de mateixa clau només es reutilitza si el payload és equivalent.
- `DS_ORDER` o `reference` poden reclamar un únic fet extern entre claus diferents.
- divergència econòmica d’una referència ja reclamada → conflicte.
- CHARGE/COMPENSATION no pot superar el pendent de factura.
- factura original rectificada o factura R* → bloqueig fail-closed per cobrament aïllat.
- `INSTALLMENT_PAYMENT` exigeix `inscription_id`, exactament una assignació de factura i cobertura `fact_rels`.
- `INSTALLMENT_PAYMENT` no pot coexistir amb un `enrollment_allocations` explícit.
- un pla explícit de `enrollment_allocations` només acompanya `CHARGE` i no pot repetir una mateixa `ID_INSC`.
- `payment_action_event.ACTOR_ROLE` conserva el rol efectiu que ha superat l’allowlist quan l’actor és multirole.
- el writer legacy `Intranet::efectuarPagament()` existeix, però la frontera UC-002 actual no l’invoca.

## 4. Ledger per inscripció

`enrollment_fund_movement` i `EnrollmentFundMovementRepository` continuen sent el ledger canònic. La branca afegeix `InstallmentEnrollmentFundAllocationService` per fraccions explícites i `PaymentEnrollmentFundAllocationService` per plans deterministes derivats de `factura_linia`. El registre genèric els invoca dins la mateixa transacció. Si el repartiment no és inequívoc, la UI no registra el cobrament normal i deriva a UC-23/UC-105.

**Classificació:** IMPLEMENTAT PER L’ABAST UC-002; els repartiments arbitraris continuen pertanyent als casos específics.

## 5. Proves localitzades

- `Integration/RegisterPaymentTest.php`
- `Integration/Uc002LegacyPaymentBoundaryTest.php`
- `Integration/Uc002PaymentApiBoundaryTest.php`
- `Integration/PaymentEnrollmentFundAllocationServiceTest.php`
- `Integration/Uc002PaymentPreflightScriptTest.php`
- `Integration/Uc002PaymentEvidenceScriptTest.php`
- `Integration/ManualPaymentServiceTest.php`
- `Integration/ManualInstallmentPaymentServiceTest.php`
- `Integration/InternalInstallmentPaymentGatewayTest.php`
- `Integration/InternalApiAuthenticatorTest.php`
- `Unit/PaymentActionGatewayTest.php`
- `Unit/PaymentActionEventRepositoryTest.php`
- `Unit/PaymentAuditContextFactoryTest.php`
- `Unit/PaymentOutcomeMapperTest.php`
- `Unit/PaymentPayloadValidatorTest.php`
- `Unit/SifPaymentWorkspaceTest.php`
- proves de `PaymentStatusCalculator` i idempotència.

## 6. CI i evidència controlada

Al PR #215, els runs del 2026-10-08 (`SIF PHP MySQL tests`, `SIF checks`, `Intranet AO batch checks` i altres) finalitzen en pocs segons amb `failure`, sense cap step exposat i sense log de job recuperable. El mateix patró afecta workflows sense MySQL, de manera que no és evidència d’una regressió UC-002; és un bloqueig pre-step de GitHub Actions/runner.

Artefactes preparats per no perdre la validació funcional:

- `sif/scripts/preflight-uc002-payment.php`;
- `sif/scripts/verify-uc002-payment-evidence.php`;
- `documentacio/07-uml-integrat/uc-002-runbook-preproduccio.md`.

**Pendent:** executar-los sobre el mateix commit en `sif_test*`/preproducció i conservar-ne el JSON/evidència.

## 7. Pendent per declarar UC-002 verificat

No queda desenvolupament intern obligatori identificat. Els casos sense factura, rectificacions, excés i reassignació tenen handoff a UC-001/origen, UC-005, UC-104 i UC-105.

Resta exclusivament verificació runtime:

1. preflight UC-002 `ok=true` en entorn de validació;
2. E2E del runbook amb evidència read-only;
3. verificació efectiva d’HMAC, signed path, rols, URLs i migracions;
4. CI amb runner funcional o evidència controlada equivalent del mateix commit mentre la incidència pre-step continuï.
