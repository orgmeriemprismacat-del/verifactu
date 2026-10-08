# UC-002 · Inventari de codi PHP/JS ACTUAL / FINAL

**Revalidació:** 2026-10-07  
**Tall auditat:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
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
| `Intranet.php` | classe legacy serialitzada | 0 bytes al snapshot; límit de reproductibilitat |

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

## 3. Invariants verificats estàticament

- `amount > 0`; assignacions > 0; màxim dos decimals.
- suma d’assignacions exactament igual a l’import del moviment.
- reintent de mateixa clau només es reutilitza si el payload és equivalent.
- `DS_ORDER` o `reference` poden reclamar un únic fet extern entre claus diferents.
- divergència econòmica d’una referència ja reclamada → conflicte.
- CHARGE/COMPENSATION no pot superar el pendent de factura.
- factura original rectificada o factura R* → bloqueig fail-closed per cobrament aïllat.
- `INSTALLMENT_PAYMENT` exigeix `inscription_id` i cobertura `fact_rels`.

## 4. Ledger per inscripció

`enrollment_fund_movement` i `EnrollmentFundMovementRepository` continuen sent el ledger canònic. La branca afegeix `InstallmentEnrollmentFundAllocationService` per fraccions explícites i `PaymentEnrollmentFundAllocationService` per plans deterministes derivats de `factura_linia`. El registre genèric els invoca dins la mateixa transacció. Si el repartiment no és inequívoc, la UI no registra el cobrament normal i deriva a UC-23/UC-105.

**Classificació:** IMPLEMENTAT PER L’ABAST UC-002; els repartiments arbitraris continuen pertanyent als casos específics.

## 5. Proves localitzades

- `Integration/RegisterPaymentTest.php`
- `Integration/Uc002LegacyPaymentBoundaryTest.php`
- `Integration/Uc002PaymentApiBoundaryTest.php`
- `Integration/ManualPaymentServiceTest.php`
- `Integration/ManualInstallmentPaymentServiceTest.php`
- `Integration/InternalInstallmentPaymentGatewayTest.php`
- `Integration/InternalApiAuthenticatorTest.php`
- `Unit/PaymentActionGatewayTest.php`
- `Unit/PaymentActionEventRepositoryTest.php`
- proves de `PaymentPayloadValidator`, `PaymentStatusCalculator` i idempotència.

## 6. CI

Al HEAD `8beb42d...`, el run `37494913793` (`SIF PHP MySQL tests`, 2026-10-06) consta `failure`, però el job consultat no exposa passos executats. No s’interpreta com una regressió UC-002 concreta ni com una verificació satisfactòria.

**Pendent:** obtenir un run útil/verd sobre MySQL i conservar evidència.

## 7. Pendent per declarar UC-002 verificat

No queda desenvolupament intern obligatori identificat. Els casos sense factura, rectificacions, excés i reassignació tenen handoff a UC-001/origen, UC-005, UC-104 i UC-105.

Resta:

1. CI/MySQL amb runner que executi steps;
2. E2E/preproducció;
3. verificació efectiva de secrets HMAC, signed path, rols, URLs i migracions.
