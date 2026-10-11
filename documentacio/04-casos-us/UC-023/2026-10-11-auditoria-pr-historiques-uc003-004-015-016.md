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
