# PACK/GRUP · Cobrament mixt i ordre d'inscripció (continuació de codi)

**Data:** 12/10/2026  
**Estat:** CODIFICAT EN BRANCA · **PENDENT REVISAR DOCUMENTACIÓ** · VALIDACIONS AJORNADES / NO EXECUTADES · PRE/PROD NO-GO.  
**Decisions existents:** DEC-MANUAL-SHARED-ORDER-2026-10-12-01, DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01, DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FRAC-2026-10-11-01..06. No s'aprova cap nova fiscalitat.

## Punt de partida real del codi

El circuit d'emissió atòmica MIXTA de PAY/Redsys ja existeix a `main` dins `InvoiceService::settleSharedConfirmedReceipt()`, els bridges dels workers PACK/GRUP i la lectura SIF de cobertura:
1. Reconciliar intent i callback signats, import, DS_ORDER, IDPAG i destinatari fiscal.
2. Assignar el rebut a factures F1 emeses; emetre només factura pel descobert si el contracte fiscal ho permet.
3. Registrar **un únic CHARGE** amb N `payment_allocation` i els lots originals `enrollment_fund_movement`/titularitat en una única transacció, sense duplicar factura ni pagament en replay.
4. Projectar posteriorment la procedència de fons al legacy; si la projecció falla, no crear un segon cobrament.

La PR històrica #690 va quedar tancada **sense fusió directa**; la presència del codi de liquidació atòmica a `main` s'ha comprovat per lectura dels fitxers reals. No deduir integració només de l'estat de la PR. El canal mixt segueix **desactivat per defecte** mitjançant `SIF_SHARED_RECEIPT_ATOMIC_ENABLED` i el guard DEV/TEST.

## Divergència i correcció codificada

**Divergència anterior:** la factura nova utilitzava `SharedInstallmentNetSharePlanner` amb repartiment proporcional de la capacitat comercial neta (p. ex. 80 € → 48/32). La imputació dels lots d'una factura emesa també usava aquell planificador; això no garanteix l'**ordre numèric d'inscripció** aprovat (p. ex. 80/0, després 20/100 quan dues inscripcions tenen 100 € de pendent cadascuna).

Aquesta continuació afegeix:
- `SharedEnrollmentOrderedNetSharePlanner`: capacitats exactes en cèntims, ordenades per `ID_INSC` ascendent, després ordinal fiscal i UUID de línia. Les places íntegrament cobertes reben zero, mai diners duplicats.
- `SharedInstallmentFiscalLineBuilder::buildOrderedFromLockedCoverage`: crea la **factura pel descobert** amb enllaços nets per matrícula segons el planificador ordenat, conservant la imputació acumulativa i immutable de descomptes. La funció proporcional anterior es conserva explícitament per als contractes que la requereixen i no es canvia silenciosament.
- `InvoiceService::settleSharedConfirmedReceipt()`: usa el builder ordenat i aplica l'ordre per inscripció a les quotes de cada factura existent, mantenint una única transacció amb `CHARGE`, fons i numeració.
- `SharedOrderedReceiptAttributionGuard`: compara tots els lots nous proposats amb l'ordre global de les línies fiscals originals, tant d'antigues com de noves factures. Si el rutatge per `issue_order` de les factures dona diners a una matrícula posterior abans de l'anterior, rebutja **abans del registre del CHARGE**.
- `SharedOrderedReceiptCommercialGuard`: compara, a més, el pagament previst amb les **línies comercials completes de l'operació**, fins i tot si la inscripció anterior encara no té factura. Bloqueja aquell cobrament si salta un descobert comercial anterior que el rutatge actual no pot facturar correctament.

**Limitació important:** aquests guards són conservadors. No transformen automàticament el rutatge fiscal històric `ConfirmedReceiptInvoiceRoutingPolicy` (prioritat de factura per `issue_order`) en un rutatge nou per inscripció. Quan la prioritat entre factures emeses i línies sense factura és incompatible, ara el camí atòmic **falla tancat**; això no significa que ja admeti tots els cobraments mixtos possibles.

## Identitat dels fons: pendent de reconciliació específica del canal

El pagador real de PAY/Redsys **ha de provenir de les dades autoritzades del flux de pagament**, no del destinatari fiscal de la factura. El resolver existent `SharedReceiptVerifiedOwnerResolver` encara utilitza registres `shared_receipt_verified_owner` amb `PROVIDER_VERIFIED`/`ACCOUNTING_APPROVED` i una exigència de verificació independent. Aquesta política és **anterior a l'aclariment explícit de la responsable** de no afegir aprovador per cada rebut.

**PENDENT IMPLEMENTAR/RECONCILIAR:** adaptador de font real del pagador PAY/checkout, vinculat de manera immutable a `DS_ORDER` i a les inscripcions, que **no inventi** certificació bancària ni pressuposi que el destinatari fiscal és el titular dels diners. Fins que s'hagi resolt, no s'ha d'activar el flag ni fer un backfill fictici d'evidència; conservar el fail-closed i la política de replay.

La pàgina de **confirmació de dades de facturació entre el pagament i Redsys** continua com a feina PAY independent (DEC-PAY-BILLING-CONFIRM), no coberta per aquesta PR.

## Escenaris codificats per regressió futura, no executats

- Primera fracció de 80 € sobre 100+100 → 80/0; segona fracció de 120 € → 20/100.
- Descompte net de la segona inscripció: conservar imports exactes, descompte acumulat i links de factura.
- Matriculacions intercalades, números d'inscripció no coincidents amb ordre del vector de línies, diferències d'un cèntim.
- Factura antiga amb matrícula posterior i matrícula anterior encara sense factura: rebutjar si el rutatge salta la primera.
- Una factura antiga i una nova en el mateix `CHARGE` amb sumes per UUID_FACTURA/línia/inscripció quadrades.
- Import superior al pendent, duplicació de línies, moviment històric sense propietari, replay, rollback i concurrència: fail-closed.
- PAY, fraccionament PACK/GRUP, diners de tercers, fiscalitat i recipient únic, incidències del worker, conciliació de la projecció WEB i seqüència AEAT.

La suite `sif/tests/Unit/SharedEnrollmentOrderedMixedReceiptTest.php` i la inclusió a `run-shared-receipt-distribution-pure.php` són **proves PREPARADES**, no execucions ni PASS. No es fan PHP lint, MySQL, E2E, FTP ni desplegament en aquesta passada, segons indicació de la responsable.

## PENDENT REVISIÓ DOCUMENTAL

- [ ] Actualitzar UC-015/016 i UC-006: ordre global de les inscripcions, separació entre factures ja emeses i descoberta, i diferència entre cobrament manual i Redsys.
- [ ] Reconciliar `DEC-INT-PACK-GRUP` i `DEC-MANUAL-SHARED-ORDER` amb els antics exemples proporcionals (48/32); conservar-los únicament com a proves del planificador proporcional legacy, **no** com a regla de negoci del cobrament compartit nou.
- [ ] Distingir el guard servidor de cobertura fiscal global (#754) del nou guard mixt comercial, incloent inscripcions encara sense factura.
- [ ] Revisar contractes de PAY: origen i identitat del pagador, informació fiscal a confirmar, immutabilitat `DS_ORDER` i callback Redsys.
- [ ] Revisar facturació neta, descomptes, rectificatives, deute després de baixa, pagaments parcials i titularitat de fons.
- [ ] Revisar seqüències, diagrames de classe, activitats, fitxes i workers PACK/GRUP, projecció a WEB i risc de múltiples destinataris fiscals.
- [ ] Mantenir separats DOCUMENTAT / IMPLEMENTAT EN BRANCA / INTEGRAT MAIN / PROVAT / VERIFICAT / DESPLEGAT.
- [ ] Proves, migracions, flags i FTP **AJORNATS**, no superats; cap GO a PRE/PROD.

**No activar `SIF_SHARED_RECEIPT_ATOMIC_ENABLED`, no tocar servidor ni modificar criteris fiscals en producció.**

## Integració a main (12/10/2026)

PR [#757](https://github.com/orgmeriemprismacat-del/verifactu/pull/757) **FUSIONADA**. Commit `80485e79374d17d178626108f855c1d5b24438c6`. Els encapçalaments anteriors «codificat en branca» descriuen l'estat abans de la fusió.

**Acreditat només:** presència a `main` del planificador de quotes ordenades, constructor de factura pel descobert i guards globals per línia fiscal i línia comercial, més regressions preparades. **NO ACREDITAT:** que el rutatge mixt actual resolgui tots els repartiments, que el pagador PAY estigui connectat a la font aprovada, execució de proves, migracions, flags, E2E o desplegament.

**PENDENT REVISIÓ DOCUMENTAL** i reconciliació de la procedència del pagador online amb la decisió aprovada; deixar les validacions tècniques expressament ajornades. `SIF_SHARED_RECEIPT_ATOMIC_ENABLED` inactiu; NO-GO PRE/PROD.
