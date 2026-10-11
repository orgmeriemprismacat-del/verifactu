# Auditoria de PR històriques — UC-003, UC-004, UC-015 i UC-016

**Data:** 2026-10-11. **Baseline de revisió:** `main@4a0e1db4b320e97880f26c7387fff7ca58b182c9`, després de la fusió de [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655). **Estat:** revisió parcial executada + correcció conservadora en branca; **NO-GO d'activació/desplegament**.

## Font de veritat i abast

Aplicar les decisions **aprovades** `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-FRAC-2026-10-11-02..04` del [registre canònic](../../../00-control/01-governanca/registre-decisions.md) i la [decisió transversal](../../01-arquitectura-i-context/DECISIO-FACTURACIO-FRACCIONADA-SIF-2026-10-11.md). Aquesta auditoria **no aprova** un canvi fiscal nou.

Regla vinculant: un cobrament real `DS_ORDER` = un `CHARGE`, encara que el rebut es distribueixi entre diverses factures. S'imputa primer el saldo de factures vàlides ja emeses i només es factura la part confirmada no coberta. Si hi ha factura completa prèvia, no se n'emet una de nova. No crear factures per un deute merament pendent, excepte obligació legal expressa d'emissió anticipada.

## Matriu de reconciliació de PR obertes

| Cas | PR històriques llegides | Codi actual `main` | Decisió operativa | Estat |
| --- | --- | --- | --- | --- |
| UC-003 Redsys | [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156), [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) | `RedsysCourseSettlementHandler` i `RedsysCourseReceiptIssuer` de #655 implementen rebuts mixtos CURS | **No importar handlers antics sencers**; recuperar només evidència específica, operació del worker i diferències realment absents | DRAFT / comparació funcional parcial / PRE pendent |
| UC-004 factura prèvia | [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166), [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221), [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317), [#343](https://github.com/orgmeriemprismacat-del/verifactu/pull/343) | `InvoiceBeforePaymentCommandService`, `InvoiceBeforePaymentService` i cobertura UC-023. PDF/QR privat ja té canvis posteriors | Recuperar **per peces** el backend P06 i la intranet, sense duplicar el pipeline documental ni anticipar E2E | DRAFT / comprovació de cobertura, permisos i preproducció pendent |
| UC-015 PACK | [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216), [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) | `RedsysPackInvoiceService` emet una factura pel total en el camí actual i assigna tota la compra | Seguretat de token `gp2` és recuperable amb cutover provat. **No habilitar fraccions PACK** fins a cobertura per línia i persona | DRAFT / precisa contracte E2E |
| UC-016 GRUP | [#147](https://github.com/orgmeriemprismacat-del/verifactu/pull/147), [#210](https://github.com/orgmeriemprismacat-del/verifactu/pull/210), [#240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240), [#234](https://github.com/orgmeriemprismacat-del/verifactu/pull/234) | `GroupInvoiceCommercialStager`, `RedsysGroupPaymentIntentService`, `RedsysGroupInvoiceService` fan operació/UUID factura singular + cobraments posteriors | **No fusionar #210 o #240 íntegres**: #210 bloqueja històric/parcial i #240 factura el total al primer cobrament. Cal adaptador multi-factura conforme #655 | DRAFT / primera fracció sense factura prèvia NO-GO |

La presència de codi a `main` o d'un test històric **no equival** a `VERIFICAT A MAIN`, ni al fet que s'hagin aplicat migracions a `sif_test/sif_pre`.

## Correcció conservadora efectuada en aquesta branca

1. `RedsysFullInvoiceAmountGuard`: compara cèntims exactes mitjançant `StrictMoneyCents`. No converteix quantitats fiscals a `float`; rebutja subcèntims, valor nul, formats amb exponent i imports no positius.
2. `RedsysPackInvoiceService`: usa el guard al comparador factura/cobrament i a la normalització d'`IMPORT` Redsys. La seva modalitat actual continua essent **només PACK de pagament complet**.
3. `RedsysGroupInvoiceService`: quan la comercial **encara no té factura completa enllaçada**, rebutja emetre la factura completa si el primer rebut només cobreix una fracció. Quan **ja existeix** factura completa vinculada, conserva la ruta `registerFollowUpPayment`; no crea una altra factura.
4. `RedsysFullInvoiceAmountGuardTest`: comprova exactitud (inclòs import d'alta precisió), diferència d'un cèntim, primera fracció GRUP no coberta, subcèntims i imports mal formats. Runner sense MySQL: `php sif/tests/run-redsys-full-invoice-amount-guards.php`. Integrat també al runner UC-015.

**Límit:** el guard de GRUP és una protecció temporal, no el planificador 1:N. En primera fracció sense factura emesa, avui s'ha de bloquejar, **no** declarar que el checkout fraccionat està complet. Una revisió posterior ha d'eliminar el bloqueig només quan existeixi el settlement atòmic adequat.

## Contracte mínim de la següent integració UC-015/016

- Separar `commercial_operation.NET_AMOUNT` (obligació completa) de `confirmed_receipt.amount` (fracció real) i de cobertura fiscal acumulada. No canviar el preu ni el descompte per `FRACCIONAT`.
- Resoldre factures prèvies vàlides per **operació, línia, inscripció, pagador/titular i família fiscal**; les rectificacions no alliberen saldo arbitràriament.
- Comprovar sota transacció/locks SIF que `sum(allocations)` = rebut i que no hi ha doble cobrament ni factura duplicada. `DS_ORDER` repetit = idempotència exacta; `DS_ORDER` divergent = 409.
- Emissió d'una o diverses factures per parts noves només després de preflight fiscal/snapshot i amb import exacte. Els imports per persona d'una factura compartida no poden inferir-se del total.
- Sincronitzar la projecció de pagaments a WEB/INTRANET només després del `COMMIT` del SIF, sense tornar a generar `CHARGE` en reintents.
- Reutilitzar les validacions i línies de descompte ja introduïdes al `main` per #655, sense restaurar `float` ni `UUID_FACTURA` singular com a límit de negoci.
- Fer el cutover `gp2` amb tractament explícit dels enllaços legacy i proves navegadors. No fusionar una capa `codi-drive` antiga per sobre dels directoris canònics `web/`, `sif/`, `intranet/`.

## Matriu mínima de proves i portes

| Prova | Esperat | Estat |
| --- | --- | --- |
| PACK/GRUP complet 90 € | 1 factura 90 € + 1 rebut 90 € | Regressió MySQL pendent |
| GRUP primera fracció 50/90 sense factura | No factura de 90 €; ruta nova hauria de facturar 50 € | Protecció de bloqueig afegida; integració pendent |
| GRUP factura de 90 € prèvia, cobraments 50+40 | 1 factura total, 2 `UUID_PAYMENT` i imports 50+40 | E2E pendent |
| PACK/GRUP amb factura anterior parcialment pendent, rebut 50 (30+20) | 30 € assignats a existent + nova factura 20 €, 1 `CHARGE` | No implementat E2E |
| 2 inscripcions en PACK/GRUP i descomptes | Assignació per línia i titular, import exacte, cap duplicat | Pendent |
| Import subcèntim o rebut alterat | Denegació abans de crear factura/pagament | Test unitari en branca, execució pendent |
| Doble callback, concurrència, error postcommit i recuperació | Idempotència/locks/replay sense segon càrrec ni factura | MySQL 8 + PRE pendents |
| UC-004 factura prèvia + cobraments | Reutilització del mateix UUID fiscal, sense reemissió | PRE pendent |
| Document PDF/QR, destinataris empresa i AEAT | Validació segons perfil fiscal/entorn i traça completa | PRE/AEAT pendents |

**GitHub Actions:** incidència coneguda de jobs sense runner ni passos (`steps=[]`). No qualificar-los ni de PASS ni de fallada de prova funcional. Es poden registrar proves locals controlades, però són evidència diferent de CI i no acrediten desplegament.

## Resolució proposada de PR històriques

- **Conservar obertes com a fonts de deltes** #156/#211, #166/#221/#317/#343, #216/#271 i #147/#210/#240/#234 mentre no hi hagi prova que totes les funcions útils estan preservades en una candidata nova.
- **No fusionar ni tancar** històriques basant-se només en una coincidència de títols o dates. Per cada fitxer funcional, verificar blob/diff contra `main` i traçabilitat de tests.
- Quan el paquet de recuperació estigui revisat i acreditat, comentar al PR original la nova PR i exactament què substitueix, i tancar-lo sense merge només si no conserva deltes pendents.
- **NO-GO** per merge de la integració funcional PACK/GRUP, activació de flags o desplegament en PRE/PROD fins a tests de cobertura, concurrència, multi-pagador i fiscalitat.

**No s'han modificat dades, migracions SQL ni factures.** Aquesta branca corregeix exclusivament una frontera monetària i incorpora un informe de reconciliació.

## Continuació: recuperació #627 i repartiment fiscal PACK/GRUP (12/10/2026)

**Canvis estrictament de desenvolupament; sense aprovar cap regla fiscal nova.** S'apliquen les decisions registrades DEC-FRAC-2026-10-11-01..06 i les de #655.

### Codi recuperat amb comprovació SHA

Es traslladen quatre fitxers de [PR #627](https://github.com/orgmeriemprismacat-del/verifactu/pull/627) a aquesta branca post-#655. A la còpia inicial, els quatre SHA de blob coincideixen amb l'original:

- `sif/src/Service/EconomicPaymentDistributionPlanner.php` (SHA d'origen `37798d62...`): assignacions explícites a línies, factures i inscripcions, segregant pagador i titular; cap nova factura ni cobrament.
- `sif/tests/Unit/EconomicPaymentDistributionPlannerTest.php` (SHA `1d9dd57b...`): cobertura parcial, dues matrícules, titularitat, replay, rebuig de quotes truncades/sobreassignades.
- `sif/tests/run-economic-payment-distribution-pure.php` (SHA `f5343058...`): runner offline.
- `sif/docs/economic-payment-distribution-contract-2026-10-11.md` (SHA `c4bf5c18...`): antecedent i contracte d'integració.

Posteriorment el planificador s'ha endurit per comprovar límits per línia **abans de sumar** (evita desbordament aritmètic). **No tancar #627** fins que es comprovi que l'eventual workflow i tots els deltes necessaris han quedat substituïts.

### Separació correcta dels imports

S'incorpora `GroupedInstallmentDiscountAllocationPlanner`, reutilitzant l'algoritme canònic `CourseInstallmentDiscountAllocator` de `main`.

- Entrada obligatòria per participant: `ID_INSC`, preu base total, descompte aprovat, net contractual, `invoiced_before` real i `new_invoice_amount` fiscal autoritzat.
- `invoiced_before` **és cobertura fiscal ja emesa, no `payment_transaction.IMPORT` ni `inscripcions.PAGAMENT`**. La distribució autoritativa del rebut ha de calcular abans la part que queda per facturar.
- La suma dels nets contractuals de **tots** els participants ha de quadrar amb el contracte complet; el nou import fiscal ha de quadrar amb totes les noves parts. Un participant ja completament facturat pot aparèixer en el snapshot però té `new_invoice_amount=0` i no produeix nova línia.
- El resultat retorna **slices nets, bases i descomptes** ordenats per inscripció. L'emissor fiscal haurà de crear línies de preu original i descompte separat amb `InvoiceService` i classificació fiscal aprovada. Aquest planificador no escriu factures ni crea `CHARGE`.
- Es rebutgen cèntims sobrants, imports subcèntim, `float`, participants repetits, preus o descomptes incompatibles, sobrecobertura i negatives; acumulació amb control de límits.
- `RedsysGroupInvoiceService::paidTotalForInvoice` ara interpreta el SUM DECIMAL de SIF exactament en cèntims i no amaga saldos nets negatius amb `max(0.0, float)`.

### Proves creades, encara sense evidència d'execució

- `sif/tests/Unit/GroupedInstallmentDiscountAllocationPlannerTest.php`: dues factures 80 + 120 = contracte 200 amb base/descompte totals coherents; participant ja facturat; rebut mixt amb part anterior; regressions de duplicats, subcèntims i totals.
- `sif/tests/Unit/GroupedInstallmentFiscalRoutingContractTest.php`: integra les **dues polítiques pures** per als casos `50 cobrat, 30 factura anterior + 20 factura nova`, factura completa prèvia i primer rebut parcial sense factura.
- `php sif/tests/run-pack-group-fractions-pure.php`: runner offline dels contractes recuperats, nous i del guard de Redsys. S'afegeixen també a `sif/tests/run-uc015-tests.php`.

**PROVAT al HEAD actual de #658:** pendent d'execució real d'aquests nous tests. GitHub Actions continua amb jobs sense passos; no marcar PASS. **VERIFICAT amb MySQL/PRE:** no. **DESPLEGAT:** no.

### Mancances de connexió que impedeixen donar GO

1. El planificador de distribució requereix un lector **DB-authoritative, sota lock**, que obtingui les quotes **netes** per línia/inscripció. Una línia de preu brut + una altra de descompte negatiu no pot interpretar-se directament com a diners pendents de la línia positiva.
2. Cal modelar la correspondència de `new_invoice_amount` entre participants, descomptes i `factura_linia`, amb classificació AEAT, emissió fiscal i `payment_allocation` en la **mateixa transacció** de cobrament. El planificador no acredita aquesta connexió.
3. Persistir la titularitat jurídica i autorització de tercers (especialment empresa i USOC); no deduir-les dels imports o de `ID_INSC`.
4. Proves MySQL 8 amb callbacks duplicats, bloquejos, replay, descompte distribuït, rebut mixt, retorn parcial i E2E en `sif_test/sif_pre`; registrar la sortida, SHA i requisits de release.
5. Fins que existeixi la ruta completa, conservar el bloqueig preventiu de primera fracció GRUP no coberta i no habilitar PACK/GRUP fraccionat en producció.

**PR #658 segueix DRAFT i NO-GO de rollout.** No es tanca ni es fusiona automàticament cap PR històrica.

### Tall de seguretat d'intencions GRUP (12/10/2026)

En inspeccionar el camí efectiu `RedsysGroupPaymentIntentService::create`, s'ha detectat que la comprovació anterior de #658 al **worker** per rebut inicial parcial no era suficient: el SIF podia crear abans un `DS_ORDER` legítim i Redsys podia cobrar-lo, però el worker no podia emetre la cobertura fiscal parcial. Això és una **inconsistència entre checkout i settlement**, amb risc de cobrament extern pendent de conciliació.

**Correcció aplicada en aquesta branca:** després del lock de l'operació comercial, si **no hi ha una factura completa vinculada** i `requestedCents !== totalCents`, l'intent retorna **409** *abans de generar el `DS_ORDER` i abans que el client pugui anar a Redsys*. El rollback evita deixar una nova operació comercial staged sense intenció. Si hi ha factura completa anterior vàlida, el circuit existent continua permetent el cobrament parcial sobre la mateixa factura i comprova la projecció SIF/legacy. El còmput monetari i la comparació de snapshots de l'intent són ara exactes en cèntims, sense arrodoniment `float`.

Proves MySQL actualitzades a `RedsysGroupPaymentIntentServiceTest`: els casos de reintent, import diferent i notificació validada conserven semàntiques coherents; el cas de dues fraccions s'executa sobre **factura completa ja emesa** (no és una prova d'una nova factura per cada fracció); s'afegeix el cas que verifica **0 intencions / 0 factures / 0 CHARGE** després de rebutjar un primer cobrament parcial. **Aquesta prova encara no s'ha executat en un MySQL real des d'aquesta sessió.**

**NO-GO pendent explícit:** l'objectiu de negociar fraccions GRUP sense factura prèvia encara requereix connectar el planificador/issuer de #658 al worker, obtenir snapshots nets i titularitat, fer transacció atòmica i validar fiscalment la nova factura. No activar aquesta via parcial a Redsys només perquè existeixen proves pures.

### Auditoria d'intencions Redsys ja creades abans del bloqueig

S'ha afegit `sif/database/diagnostics/2026_10_12_group_partial_intents_readonly.sql`: consulta només-lectura de `redsys_payment_intent` + `commercial_operation` + `redsys_notifications` per detectar primeres intencions de grup amb rebut parcial però sense factura completa vinculada. Identifica `DS_ORDER`, quantitats contractuals i estats de notificació, **sense assumir** que una notificació absent implica que el pagament no s'ha cobrat. Requereix verificar el gateway i el ledger abans de qualsevol conciliació. **No executada**, no altera BD ni permet inferir GO.

En contrastar el camí PACK s'ha confirmat que `PackPaymentCommercialStager::stage` ja exigeix que `NET_AMOUNT` comercial coincideixi amb `expected_amount` de la intenció: la ruta històrica continua essent de pagament complet; no habilita parcial PACK. El cas GRUP, que sí acceptava primera intenció parcial sense suport de worker, ha rebut el guard específic.
