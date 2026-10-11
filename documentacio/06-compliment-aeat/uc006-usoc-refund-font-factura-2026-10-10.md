# UC-006 / UC-013 — impedir devolucions amb fons d'una altra factura

**Data:** 2026-10-10. **Estat:** canvi fail-closed proposat; pendent execució MySQL i regressions a PRE.

## Defecte existent a main

`EnrollmentFundMovementRepository::ensureSingleConsumerProvenance()` recorre els moviments disponibles de l'`ID_INSC_DESTI` en ordre d'ID. Per a `REFUND_EXIT` no filtrava la font per `UUID_FACTURA` encara que l'operació de devolució la coneixia. Si l'entitat USOC ingressa primer i després l'alumne paga, un refund atribuït a la factura de l'alumne podia consumir la font de la factura de l'entitat. `availableAmountForInscription()` solament comprova el saldo conjunt de la inscripció.

## Fix de la branca

- `ensureOriginConsumptionProvenance()` llegeix també `UUID_FACTURA` del consumidor.
- `REFUND_EXIT` exigeix `UUID_FACTURA` no buida.
- En la selecció de fonts, `REFUND_EXIT` **només** pot consumir `EXTERNAL_ALLOCATION` de la **mateixa** `UUID_FACTURA` exacta; no tria lot de l'altra factura, regal ni transferència per FIFO.
- En un reintent amb arestes `CONSUMES` existents es valida també que totes les fonts del refund són `EXTERNAL_ALLOCATION` de la mateixa factura; una traça antiga barrejada es considera incident.
- Si falta finançament directe atribuït a aquella factura, aborta amb conflicte i la transacció de `ManualRefundService` ha de revertir `payment_transaction`, `payment_allocation` i qualsevol `REFUND_EXIT` nou.

## Proves d'integració escrites

- `ManualRefundServiceTest::testRefundUsesStudentInvoiceFundsEvenWhenUsocEntityFundsWereReceivedFirst`: primer ingressa la factura entitat, després alumne; el refund d'alumne ha de consumir **només** la factura alumne.
- `ManualRefundServiceTest::testRefundCannotConsumeEntityMoneyWhenStudentInvoiceFundsAreInsufficient`: amb 120€ a cada factura de la mateixa inscripció, una sol·licitud de refund de 130€ de la factura alumne ha de fallar amb 409, sense crear un moviment de devolució. Els 240€ de l'agrupat **no** legitimen consumir 10€ d'USOC entitat.
- `ManualRefundServiceTest::testRefundOfTransferredMoneyRequiresApprovedSourceOwnerFlow`: els diners del curs A traspassats a una altra inscripció B són rastrejables, però una devolució a B no pot apropiar-se'n sense una **autorització explícita** que vinculi el dret de cobrament i el titular. La ruta genèrica falla amb 409 i no registra cap devolució.

Els imports són fixtures sintètics per provar la regla, no dades reals de PrisMa. **No s'han executat les proves sobre `sif_test`**.

## Límits i riscos de desplegament

- Això demostra el vincle **factura↔lot** però **no** la identitat bancària del pagador efectiu; cal conciliació bancària/TPV i autorització.
- Queden fora els refunds legítims de fons arribats per `INTERNAL_TRANSFER` A→B→C, `CREDIT_CREATE`/aplicació de crèdits, regals i repartiments amb titularitats diferents. En aquesta ruta es bloquegen si no hi ha prou finançament directe; cal contracte explícit de titular/procedència i aprovació de l'operació per habilitar-los.
- No es modifica el model fiscal S/I ni es crea cap altra taula; l'esquema de `enrollment_fund_movement_provenance` **ja consta a `main`**, però s'ha de comprovar que està migrat a `sif_test`, `sif_pre` abans de qualsevol deploy.
- `UsocCancellationExecutionService` encara no transmet `source_enrollment_id` a `ManualRefundService`. Aquesta ruta pot eludir `REFUND_EXIT` i **requereix un segon canvi separat abans de cap GO USOC**: preflight de fons pagador abans de fer rectificatives, i escriptura atòmica `REFUND`+`REFUND_EXIT`. No marcar aquesta PR com a solució del cicle complet USOC.
- El writer manual també permet refunds sense `source_enrollment_id`; comprovar d'on provenen els diners en altres canals és un requisit transversal pendent (PR #533 i UC-002/006).

**NO-GO** fins a comprovació MySQL real, execució de fixtures i regressions sobre els altres circuits de refunds. No es modifica la BD ni el codi de producció en aquesta PR.