# Decisió transversal — facturació fraccionada PrisMa / SIF
**Data:** 11/10/2026 · **Estat:** decisió funcional aprovada; implementació E2E NO-GO · **Àmbit:** CURS, Alumne PrisMa, PACK, GRUP, empresa, factura manual, Redsys, transferència, canvis, baixes i devolucions.

## Regla econòmica i fiscal única

1. `contract_total` és l'import comercial definitiu i `receipt.amount` només l'import realment confirmat. `FRACCIONAT` no canvia ni la tarifa ni la validesa del descompte Alumne PrisMa.
2. **Cadascun dels cobraments confirmats ha de tenir registre econòmic immutable** amb identitat real (`UUID_PAYMENT`, referència externa, `DS_ORDER` si escau, data/mètode/estat) i assignació a la factura o factures corresponents.
3. **Facturar el cobrament en la part no coberta per factures ja emeses**, quan correspon fiscalment. Una factura de 50 € d'una fracció anterior ja pagada **no** cobreix els 40 € d'un cobrament posterior; correspon una factura nova de 40 €. Si ja existeix una factura de 90 € pendent de cobrament, les fraccions de 50 € i 40 € s'hi assignen sense emissió nova.
4. Si només una part del cobrament està coberta per factura ja emesa, imputar aquella part a l'existent i facturar únicament el romanent. La família fiscal s'ha de calcular amb factures vigents, rectificacions i cobertura de línies/inscripcions; prohibida la doble cobertura.
5. Les factures emeses són immutables i han de tenir `UUID_FACTURA`, número/serie i registre fiscal/document que pertoqui, amb l'exempció `art. 20.Uno.9 LIVA` quan s'apliqui. La factura rectificativa no és per se cap sortida de tresoreria; `REFUND` no és per se una rectificativa.
6. Les fraccions no cobrades continuen en deute/venciment/reclamació. **No generar automàticament cobrament ni factura fictícia pel sol inici o final del curs**; la necessitat legal de facturar, inclosos destinataris empresa/administració, s'ha de decidir de forma separada de l'estat acadèmic.
7. La procedència de cada lot de diners ha de sobreviure a transferència entre cursos, compensació, devolució, canvi de curs, baixa i rectificativa; no s'ha de transferir mai més saldo del que existeix ni imputar diners d'un tercer sense prova i autorització.

## Contracte d'assignació d'un cobrament a factures

Per cada confirmació `CHARGE`, sota una transacció que bloquegi i revalidi el context SIF, consultar **totes** les factures/línies efectives de l'operació, suma d'assignacions confirmades i crèdits aplicats. Cal comprovar:
- saldo comercial real: `0 < receipt <= contract_total - net_confirmed_paid`, tenint en compte rectificatives i devolucions segons la classificació econòmica;
- cobertura fiscal: per factura, `factura_total_efectiu - cobrament_confirmat_assignat` no negatiu;
- idempotència `IDPAG`/`DS_ORDER`/`UUID_PAYMENT`, amb comparació del payload i prova de recepció externa;
- destinataris/titulars, import per línia de factura i per inscripció;
- coherència d'estats amb `invoice_service`, cua fiscal i document.

El planificador pur `sif/src/Service/InstallmentInvoiceCoveragePlanner.php` retorna parts assignables a factures existents i import nou per facturar. **No accedeix a base de dades, no decideix obligació legal, no emet factures i no executa cobraments.** Si la família de factures és incompleta, no es pot cridar amb valors parcials per aparentar consistència.

Exemples:
| Contracte | Pagat abans | Factures vàlides abans | Rebut | Resultat |
| --- | ---: | --- | ---: | --- |
| 90,00 | 0,00 | cap | 50,00 | nova factura 50,00 |
| 90,00 | 50,00 | factura 50,00 ja pagada | 40,00 | nova factura 40,00 |
| 90,00 | 0,00 | factura prèvia 90,00 pendent | 50,00 | assignar 50,00, cap nova |
| 90,00 | 50,00 | factura 90,00 amb 50,00 pagats | 40,00 | assignar 40,00, cap nova |
| 120,00 | 20,00 | factura 50,00 amb 20,00 pagats | 50,00 | assignar 30,00 i facturar 20,00 |
| 90,00 | 50,00 | factura 50,00 pagada; deute 40,00 | cap cobrament | cap nova factura causada pel deute |

## Responsabilitat de les quatre prioritats

| Prioritat | Peces de codi i criteri d'acceptació | Estat verificat |
| --- | --- | --- |
| 1. Worker/anticipaments | `RedsysCourseInvoiceService`, `RedsysCallbackWorker`, `RedsysJobProcessor`, `InvoiceService`, `PaymentService`, `InstallmentInvoiceCoveragePlanner`: classificar cobertura i confirmar fiscal+pagament+assignació sense cap duplicació | **PENDENT E2E** |
| 2. Intencions Redsys | `RedsysCoursePaymentIntentService`, `PrismaStudentCourseCheckoutService`, `CourseIntentSnapshotValidator`: diverses ordres per matrícula, cada una amb import propi i suma controlada sota concurrència SIF | **PENDENT E2E** |
| 3. Packs/grups/manuals | `GroupPaymentAllocationPlanner`, `PackEnrollmentFundAllocationService`, `ManualInstallmentPaymentService`, `factura_linia`, `fact_rels`, `payment_allocation`: assignar per línia/inscripció/titular, una factura per fracció no coberta, o imputar a factura ja emesa | **PENDENT E2E** |
| 4. Canvis/baixes/devolucions | `EnrollmentCancellationExecutionService`, `CourseChangeEconomicExecutionService`, `ManualRefundService`, `CreditBalanceService`, `enrollment_fund_movement_provenance`: preservar totes les factures i cobraments de cada alumne, verificar origen/titular i decisió UC-074 | **PENDENT E2E** |

## Bloquejos detectats al repositori

- `RedsysCoursePaymentIntentService` encara deriva saldo de `inscripcions.PAGAMENT` (projecció legacy), i la branca AP fraccionada es bloqueja. Només SIF pot autoritzar el saldo i crear múltiples intencions reals.
- `PrismaStudentCourseCheckoutService` conserva vincle `UUID_INTENT` singular: cal contracte de múltiples intents per una operació econòmica.
- `LegacyCourseInvoicePayloadBuilder` usa per defecte clau per matrícula `LEGACY|CURS|INSCRIPCIO:ID`; això no distingeix factures successives fora del context Redsys que reescriu la clau. Revisar idempotència per rebut en tots els emissors.
- `EnrollmentCancellationExecutionService` exigeix revisió/falla en escenaris amb múltiples factures. No retirar guard sense orquestració per lots i família fiscal.
- `RedsysPackInvoiceService` encara valida import de pagament = total factura i marca estats del pagament complet. No activar fraccionaments pack sense revisar-ho.
- Control de morositat UC-012 i estat acadèmic han de ser independents de la factura i del pagament.
- Les PR #622 (fraccionament) i #629 (traçabilitat de baixes) són complementàries; cap merge acredita E2E.

## Proves per a GO
- Unit i contracte: `sif/tests/run-uc023-invoice-coverage-pure.php`, `run-uc023-invoice-per-installment-pure.php`, `run-money-trail-pure.php`. No s'ha d'afirmar PASS sense execució real.
- MySQL 8 `sif_dev`: 50+40, factura 90 prèvia, factura parcial oberta, doble callback Redsys, retry amb import diferent, dues ordres simultànies, paga després d'acabar el curs, alumne amb morositat, descompte AP, grup, pack, factura d'empresa, baixa/devolució/compensació i rectificació de dues factures; auditar totes les taules amb imports decimals exactes.
- AEAT/PDF: generar factura real, UUID i numeració, registre de facturació, custòdia XML/PDF/QR, exoneració/exempció documentada i control de doble cobertura fiscal; proves PRE controlades.
- Conciliació: igualtat dels totals de pagament, assignació econòmica i moviments; procedència de lots mixtos, pagador real i autorització de la devolució. No donar per completat sense evidència i aprovació.

## Fonament fiscal i cautela
RD 1619/2012 arts. 2, 3 i 6.1.j: https://www.boe.es/eli/es/rd/2012/11/30/1619/  
LIVA art. 20.Uno.9: https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740  
AEAT, obligació de facturar: https://www3.agenciatributaria.gob.es/Sede/iva/facturacion-registro/facturacion-iva/obligacion-facturar.html

Aquesta política comercial no substitueix la revisió legal, ni prova que una operació concreta compleixi l'exempció. Cal determinar destinataris i circumstàncies de cada operació.

