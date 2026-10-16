# UC-006 · Inventari d'artefactes, diagrames, codi i proves

> **Reconciliació 2026-10-08.** Aquest inventari s'amplia amb els artefactes que han entrat després del tall del 04/10.

## 0. Artefactes nous que formen part de l'ACTUAL

### Baixa canònica

- `codi-drive/intranet-actual/js/alumnes-baixa-sif.js`;
- `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php`;
- `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php`;
- `sif/public/api/enrollment-cancellations/manage.php`;
- `sif/src/Service/EnrollmentCancellationPreviewService.php`;
- `sif/src/Service/EnrollmentCancellationSnapshotService.php`;
- `sif/src/Service/EnrollmentCancellationDecisionValidator.php`;
- `sif/src/Service/EnrollmentCancellationExecutionService.php`;
- `sif/src/Service/EnrollmentCancellationFundReconciliationService.php`;
- `sif/src/Service/EnrollmentCancellationFinalizeService.php`;
- `sif/src/Repository/EnrollmentCancellationCaseRepository.php`;
- `sif/src/Repository/EnrollmentCancellationEventRepository.php`.

### Canvi de curs canònic

- `codi-drive/intranet-actual/js/alumnes-canvi-curs-sif.js`;
- `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php`;
- `sif/public/api/course-changes/manage.php`;
- `sif/src/Service/CourseChangePreviewService.php`;
- `sif/src/Service/CourseChangeEconomicPlanner.php`;
- `sif/src/Service/CourseChangeCommandService.php`;
- `sif/src/Repository/CourseChangeRepository.php`;
- `sif/src/Service/CourseChangeEconomicExecutionService.php`;
- `sif/src/Service/CourseChangeFundReconciliationService.php`;
- `sif/src/Service/CourseChangeTargetInvoiceBindingService.php`;
- `sif/database/migrations/2026_10_08_000001_add_course_change_economic_pending.sql`.

### Verificació reconciliada

- PR #136: `UC-006 SIF economic flow checks` **success**;
- els canvis posteriors de baixa/canvi/pagaments encara no tenen una reexecució UC-006 satisfactòria i utilitzable com a evidència final;
- els tests de baixa i canvi existeixen al repositori, però s'han de tornar a executar sobre l'estat actual abans de tancar.

### Gap executable que continua obert

`CourseChangeEconomicPlanner` produeix `REALLOCATE_COLLECTED_FUNDS`, `APPLY_CREDIT`, `REFUND_EXCESS` i `CREATE_CREDIT_EXCESS`; `CourseChangeCommandService` els deixa `PLANNED` i `CourseChangeEconomicExecutionService` els materialitza abans de la fase acadèmica. `CourseChangeFundReconciliationService` reconstrueix conservativament atribucions SIF i `CourseChangeTargetInvoiceBindingService` resol l'atribució de la factura reemesa al target sense tocar la línia fiscal. **Pendent principal:** CI/E2E i dependència del productor UC-074.


**Data de tall:** 2026-10-04  
**Branca:** `audit/uc-006-2026-10-03`

Aquest inventari respon la pregunta: **tenim totes les fitxes, diagrames i codi necessaris per considerar UC-006 tancat?**

**Resposta reconciliada 08/10:** la cobertura documental i el nucli executable de baixa/canvi de curs estan integrats a la branca. Els blockers que resten per declarar UC-006 verificat són el productor/classificador UC-074, la validació externa del retorn quan el canal ho exigeixi i l’evidència CI/E2E/preproducció; no la manca d’orquestrador del canvi de curs.

## 1. Artefactes documentals

| Tipus exigit | Fitxer | Estat |
| --- | --- | --- |
| Fitxa funcional | `documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md` | EXISTEIX · RECONCILIADA |
| Fitxa/UML integrada | `uc-006-devolucio-saldo-compensacio.md` | EXISTEIX · ACTUALITZADA |
| Classes ACTUAL/FINAL | `uc-006-classes-actual-final.md` | CREAT |
| Seqüències ACTUAL/FINAL | `uc-006-sequencies-actual-final.md` | CREAT |
| Activitats ACTUAL/FINAL per pàgina | `uc-006-activitats-pagines-actual-final.md` | CREAT |
| Auditoria i traçabilitat | `uc-006-auditoria-tracabilitat-2026-10-03.md` | CREAT |
| Inventari mestre | aquest document | CREAT |
| Pla de verificació test/preproducció | `uc-006-verificacio-test-preproduccio-2026-10-04.md` | CREAT · EXECUCIÓ PENDENT |
| Model transversal de fons per inscripció | `00-revisio-moviments-inscripcions.md` | EXISTEIX · RECONCILIAT AMB CODI |

No cal crear fitxers buits addicionals. El paquet documental objectiu queda cobert.

## 2. Superfícies ACTUALS localitzades

| Superfície | Fitxer principal | Funció | Estat |
| --- | --- | --- | --- |
| Consulta/Modifica alumne | `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` | shell baixa/canvi | EXISTEIX |
| JS runtime alumne | `js/alumnes-mostrar-alumne.min.js` | baixa i canvi reals | EXISTEIX |
| Modal baixa | `ajax/alumnes/mostraModalDonarBaixa.php` | lectura/modal | EXISTEIX |
| Confirmació baixa | `ajax/alumnes/confirmacioBaixa_DonarBaixa.php` | POST baixa | EXISTEIX |
| Canvi curs | `ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | POST + preview/confirm SIF + staging + economia + acadèmic | **IMPLEMENTAT A BRANCA** |
| Consulta/Anul·la factura | `alumnes-factura.php` + `js/alumnes-factura.js` | UI A TORNAR/data devolució | EXISTEIX |
| Modal anul·lació | `mostrarModalAnulaFactura_Factures.php` | lectura + guard | EXISTEIX |
| Anul·lació | `anularFactura_Factures.php` | POST autoritzat llegat | EXISTEIX |
| UI UC-006 contextual | `js/alumnes-baixa-sif.js` + `js/alumnes-canvi-curs-sif.js` | RETURN/CREDIT/COMPENSATE/PENDING, saldo, evidència refund i efecte fiscal separat | **IMPLEMENTADA A BRANCA** |

## 3. Codi SIF econòmic localitzat

### 3.1 Devolució

| Peça | Fitxer | Estat |
| --- | --- | --- |
| Servei | `ManualRefundService.php` | IMPLEMENTAT |
| Builder | `ManualRefundPayloadBuilder.php` | IMPLEMENTAT |
| Lookup factura | `ManualPaymentInvoiceRepository.php` | IMPLEMENTAT |
| Servei comú moviment | `PaymentService.php` | IMPLEMENTAT |
| Repositori moviment | `PaymentRepository.php` | IMPLEMENTAT |
| Preview CLI | `preview-manual-refund.php` | IMPLEMENTAT NO PRODUCTIU |
| Process CLI | `process-manual-refund.php` | IMPLEMENTAT NO PRODUCTIU |
| Tests | `ManualRefundServiceTest.php` | EXISTEIXEN · AMPLIATS UC-006 |
| Runner selectiu | `sif/tests/run-uc006-tests.php` | CREAT · PENDENT EXECUCIÓ |
| Workflow selectiu | `.github/workflows/uc006-sif-checks.yml` | CREAT · WORKFLOW ENCOLAT |

### 3.2 Saldo i compensació

| Peça | Fitxer | Estat |
| --- | --- | --- |
| Servei | `CreditBalanceService.php` | **IMPLEMENTAT** · saldo idempotent, titularitat, consum i compensació transaccionals |
| Builder | `CreditBalancePayloadBuilder.php` | IMPLEMENTAT |
| Repositori | `CreditBalanceRepository.php` | IMPLEMENTAT |
| Preview saldo | `preview-credit-balance.php` | IMPLEMENTAT NO PRODUCTIU |
| Process saldo | `process-credit-balance.php` | IMPLEMENTAT NO PRODUCTIU |
| Preview compensació | `preview-credit-compensation.php` | IMPLEMENTAT NO PRODUCTIU |
| Process compensació | `process-credit-compensation.php` | IMPLEMENTAT NO PRODUCTIU |
| Tests | `CreditBalanceServiceTest.php` | EXISTEIXEN · AMPLIATS UC-006 |

## 4. Ledger de fons per inscripció — estat executable 04/10/2026

| Peça | Estat |
| --- | --- |
| `2026_09_30_000030_add_enrollment_fund_movement.sql` | IMPLEMENTADA · atribució base |
| `2026_10_04_000034_extend_enrollment_fund_exits.sql` | AFEGIDA A LA BRANCA · `UUID_CREDIT`, `REFUND_EXIT`, `CREDIT_CREATE` |
| `EnrollmentFundMovementRepository.php` | IMPLEMENTAT AMPLIAT |
| `CourseEnrollmentFundAllocationService.php` | IMPLEMENTAT |
| `PackEnrollmentFundAllocationService.php` | IMPLEMENTAT |
| `CreditBalanceService.php` | CABLEJAT a `CREDIT_CREATE` i `COMPENSATION_ALLOCATION` quan hi ha inscripció explícita |
| `ManualRefundService.php` | CABLEJAT a `REFUND_EXIT` quan hi ha inscripció explícita |
| proves de servei | AFEGIDES · EXECUCIÓ CI/PREPROD PENDENT |

Moviments disponibles al model actual de la branca:
- `EXTERNAL_ALLOCATION`: cobrament extern → inscripció;
- `CREDIT_CREATE`: inscripció → `credit_balance`;
- `REFUND_EXIT`: inscripció → exterior, vinculat a REFUND confirmat;
- `COMPENSATION_ALLOCATION`: `credit_balance`/COMPENSATION → factura/línia/inscripció;
- `INTERNAL_TRANSFER`: **IMPLEMENTAT com a primitiva** amb `EnrollmentFundTransferService`, builder, repositori, CLI i proves;
- `REVERSAL`: **IMPLEMENTAT de forma restringida** per `INTERNAL_TRANSFER`; reús idempotent, guard de saldo destí i rebuig d'altres tipus.

El repositori també implementa `availableAmountForInscription()` i impedeix que les sortides `CREDIT_CREATE`/`REFUND_EXIT` superin el dret net atribuït. Les sortides i el moviment econòmic corresponent comparteixen transacció quan el caller identifica la inscripció.

**Límit reconciliat:** el canvi de curs ja obliga identificadors, procedència i titularitat en el camí canònic. Per `REFUND_EXCESS`, Redsys queda bloquejat sense evidència autoritativa del proveïdor; transferència/manual exigeixen referència, data i, en transferència, banc. Altres superfícies UC-006 s’han de validar amb el seu propi adaptador.

## 5. Auditoria funcional i events

| Peça | Estat |
| --- | --- |
| `payment_action_event` schema | EXISTEIX |
| `PaymentActionEventRepository` | EXISTEIX |
| `PaymentActionGateway` | EXISTEIX · cablejat a transfer/reversal |
| `operational_event` schema | EXISTEIX |
| `OperationalEventRepository` | EXISTEIX |
| `course_change_event` | EXISTEIX A MIGRACIÓ |
| `enrollment_cancellation_event` | EXISTEIX A MIGRACIÓ |
| Wiring universal de refund/saldo/compensació a aquests events | PENDENT |

La infraestructura no és el problema principal: el buit és la **integració obligatòria** del flux UC-006 amb aquests components.

## 6. Implementació que encara falta

> **Traça ampliada 08/10:** `enrollment_fund_movement_provenance` conserva la partició física de cada transfer/sortida contra moviments d'entrada concrets. Des d'una font `EXTERNAL_ALLOCATION` s'arriba al `UUID_PAYMENT`; des d'una `COMPENSATION_ALLOCATION`, el `UUID_CREDIT` enllaça amb `CREDIT_CREATE` i les seves fonts.

| ID | Peça | Estat |
| --- | --- | --- |
| C-01 | Command/endpoint segur UC-006 | **IMPLEMENTAT** · baixa + canvi de curs |
| C-02 | Servei de decisió/orquestració equivalent | **IMPLEMENTAT** · cancellation + `CourseChangeCommandService` |
| C-03 | Disponibilitat quantitativa per inscripció | **IMPLEMENTADA** · `availableAmountForInscription()` |
| C-04 | Refund vinculat a inscripció | **IMPLEMENTAT OPCIONAL** · `REFUND_EXIT` amb rollback |
| C-05 | Alta saldo consumint dret origen | **IMPLEMENTADA OPCIONAL** · `CREDIT_CREATE` |
| C-06 | Idempotència tècnica de `createCredit()` | **IMPLEMENTADA** |
| C-07 | `UUID_CREDIT` al ledger i aplicació a inscripció | **IMPLEMENTAT** · FK + `COMPENSATION_ALLOCATION` |
| C-08 | Política de titularitat saldo/factura | **IMPLEMENTADA** · guard fiscal + NIF/nom normalitzat + target binding |
| C-09 | Evidència externa de refund / pending-confirmed | FALTA GENÈRIC |
| C-10 | Wiring de `PaymentActionGateway` | **PARCIAL** · `REALLOCATE`/`UNALLOCATE` implementats; resta refund/saldo/compensació/controller |
| C-11 | Wiring amb baixa | **IMPLEMENTAT** |
| C-12 | Primitiva `INTERNAL_TRANSFER` | **IMPLEMENTADA** · builder + servei + repo + CLI + proves |
| C-12c | `REVERSAL` de transfer | **IMPLEMENTAT RESTRINGIT** · només `INTERNAL_TRANSFER`, amb guard de disponible |
| C-12b | Wiring amb canvi curs / coordinator | **IMPLEMENTAT** · `ECONOMIC_PENDING` + executor |
| C-12d | Proveniència exacta transfer→cobrament origen | **IMPLEMENTADA** · `enrollment_fund_movement_provenance` + FIFO + cadena recursiva |
| C-13 | Separació definitiva UI “A TORNAR” | FALTA |
| C-14 | Sync llegat post-COMMIT | FALTA / CAL VALIDAR |
| C-15 | E2E a `sif_test*` / `sif_pre` | FALTA EVIDÈNCIA |
| C-16 | Concurrència real multi-sessió sobre mateix dret | FALTA EVIDÈNCIA |

## 7. Proves existents vs proves que falten

### Proves existents o afegides a la branca

- refund parcial/complet i factura inexistent;
- reintent REFUND idempotent;
- `REFUND_EXIT` contra inscripció;
- rollback de refund quan un saldo ja ha consumit prou dret;
- creació de saldo;
- mateixa K/payload de saldo → reús del mateix UUID;
- mateixa K amb payload diferent → conflicte;
- `correlation_id` diferent en reintent → mateix fet econòmic;
- `CREDIT_CREATE` i disponibilitat restant;
- rollback d'una segona alta de saldo per fons insuficients;
- compensació parcial/completa;
- compensació > saldo / > deute;
- mateixa K compensació amb payload diferent → conflicte;
- `COMPENSATION_ALLOCATION` cap a inscripció destí;
- rollback si la inscripció destí no pertany a la factura;
- atribució inicial de curs per inscripció, reintent i fraccions.
- transferència A→B, reintent amb correlació nova, K contradictòria i sobretraspàs;
- cadena A→B→C sense nou CHARGE;
- reversió idempotent d'A→B quan B conserva el valor;
- bloqueig de reversió si B ja ha gastat part del transfer;
- rebuig de reversió d'una `EXTERNAL_ALLOCATION` amb el servei de transfer;

### Falten per tancament UC-006

- titular incompatible en refund/saldo/compensació;
- refund Redsys/manual del mateix fet extern;
- generació/autorització de K explícita per ordres de compensació des de la UI (el servei ja suporta dues K diferents);
- wiring del `CourseChangeCoordinator` a `EnrollmentFundTransferService`;
- concurrència simultània real de dues sessions consumint el mateix dret;
- audit REQUESTED + terminal per refund/saldo/compensació/controller (transfer/reversal ja coberts);
- autorització endpoint;
- E2E baixa → decisió → efecte econòmic;
- E2E canvi → reassignació/refund/saldo;
- fallada de sync després de COMMIT SIF.

## 7.1. Infraestructura de verificació afegida

| Peça | Estat |
| --- | --- |
| `sif/tests/run-uc006-tests.php` | CREAT · suite selectiva amb BD MySQL de test |
| `.github/workflows/uc006-sif-checks.yml` | CREAT · MySQL 8.4 + lint + runner |
| Workflow UC-006 | GitHub Actions es dispara correctament, però les execucions continuen en estat `queued` |
| `uc-006-verificacio-test-preproduccio-2026-10-04.md` | CREAT · passos, queries i criteris d'evidència |
| Execució `sif_test` | PENDENT |
| Execució `sif_pre` controlada | PENDENT |

**Precaució:** el runner selectiu usa `TestDatabase::fresh()` i només s'ha d'executar sobre una BD de test descartable; la guia prohibeix usar-lo contra preproducció compartida o producció.

## 8. Criteri de tancament



### Documentació

**COMPLETA per a l'auditoria estàtica UC-006.**

### Nucli de dades i serveis

**IMPLEMENTAT A BRANCA.** Ledger, proveniència, events i serveis econòmics cobreixen els recorreguts canònics UC-006 de baixa i canvi de curs. Resta validació executable i dependències externes.

### Integració funcional

**IMPLEMENTADA A BRANCA PER BAIXA I CANVI DE CURS.** La decisió econòmica queda separada de fiscal i acadèmic, amb idempotència, ledger i gates fail-closed. Resta validar E2E/preproducció i completar dependències externes.

### Verificació

**PENDENT D'EXECUCIÓ.** Els tests existents al repositori no equivalen a evidència d'aquesta branca fins que CI o una execució controlada els confirmi.
