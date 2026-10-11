# UC-020/023/014 — Auditoria i correccions de preintegració (11/10/2026)

**Estat:** modificacions en dues PR DRAFT; cap merge, cap desplegament, cap prova MySQL/PRE/AEAT acreditada per aquesta revisió. **NO-GO**. No interpretar el resultat d'un planificador PHP pur com a emissió fiscal real.

## Baseline i fonts comprovades

- Decisions: `00-control/01-governanca/registre-decisions.md` i `documentacio/01-arquitectura-i-context/DECISIO-FACTURACIO-FRACCIONADA-SIF-2026-10-11.md`.
- Històric UC-023: `documentacio-pendent-validacio/07-uml-integrat/uc-023-registrar-fraccio.md` (parcial sobre factura existent), UC-004 (factura abans de pagar), UC-012 (reclamacions), UC-016 (grups), UC-014 (worker).
- Codi desenvolupat: PR [#622](https://github.com/orgmeriemprismacat-del/verifactu/pull/622) i [#631](https://github.com/orgmeriemprismacat-del/verifactu/pull/631).
- No confondre ORIGINAL, ACTUAL PRODUCCIÓ, DESENVOLUPAT i FINAL; el codi dels dos HEAD no equival a PAY-DEV desplegat.

## Correccions efectivament escrites a #622

1. `InvoiceRepository::assertOperationLineMaterialization()` admet que una F1 de fracció materialitzi **part** d'una línia comercial de 90 €, en lloc d'exigir que la F1 sigui de 90 €. La validació dels imports de la línia comercial i les files de descompte es fa en cèntims exactes, sense conversions float en aquest guard.
2. `OperationLineInvoiceLinkRepository::link()` bloqueja `commercial_operation_line` i limita la suma dels `LINKED_AMOUNT` al `NET_AMOUNT` comercial; permet 50+40, però bloqueja una tercera factura amb una nova cobertura d'1 €. Les claus i imports d'un replay han de ser idèntics.
3. `RedsysCoursePaymentIntentService` deixa de rebutjar el fraccionament Alumne PrisMa pel sol fet de ser fraccionat; propaga l'import real de la fracció (`expected_amount`), el total contractual i el pagat anterior.
4. `PrismaStudentCourseCheckoutService` conserva una única operació comercial/AP i el punter **primari** d'intenció, però admet una intenció bancària posterior quan l'anterior és realment conciliada: compara `PAGAMENT` llegat amb cobraments SIF confirmats, impedeix superar el total i bloqueja notificacions/ordres no assentades. La intenció congela `payment.amount` de la fracció, `contract_total`, `paid_before`, `idpag` i `course.DATAI` autoritativa quan existeix.
5. `LegacyCourseInvoicePayloadBuilder`: manté la menció expressa `art. 20.Uno.9 Llei 37/1992` al detall de les factures.
6. `CourseInstallmentInvoicePolicy`: clau de rebut indiferent de si el pagament es classifica com a anticipament o fracció posterior. `CommercialCourseInvoiceCoverageRepository` ara distingeix una única línia positiva de la inscripció i línies negatives de descompte no atribuïdes, verifica suma neta igual al rebut i rebutja línies d'altres orígens. `RedsysInvoicePayloadBuilder` elimina `number_format((float))` per calcular l'import del cobrament Redsys.
7. La prova de regressió canònica és `CommercialCourseInstallmentInvoiceCoverageTest`: ja cobreix 50+40, excés d'una tercera factura i un replay. S'hi ha afegit un cas de **factura de 50 € amb curs brut 83,33 € i descompte negatiu −33,33 €**, amb cobrament real signat i cobertura fiscal atòmica. **ESCRITA / NO EXECUTADA**. Es va retirar una prova experimental perquè emprava `issueInvoice()` (via legacy), quan la ruta correcta és `issueCourseInstallmentInvoice()`.

## Correccions efectivament escrites a #631

1. `RedsysCourseSettlementHandler::selectCollectibleInvoice()` ja no confon dues línies de factura (curs brut + descompte negatiu) amb dos alumnes: exigeix una única línia positiva vinculada a la inscripció, ajustos negatius sense altra procedència, descompte exacte i suma neta igual a factura.
2. `linkCommercialPaymentEvent()` identifica les noves intencions pel `DS_ORDER`, `IDPAG`, origen i `UUID_OPERATION` del snapshot fiable, sense exigir que tota intenció sigui el primer `UUID_INTENT` comercial.
3. `CommercialOperationRepository::linkOrVerifyFiscalInvoice()` conserva el primer `UUID_FACTURA` com a referència històrica i valida factures addicionals a partir de `operation_line_invoice_link`; no sobreescriu el punter primari.
4. `RedsysCourseInvoiceService` deriva els rebuts parcials encara no facturats a `InvoiceService::issueCourseInstallmentInvoice()` i **rebutja** el cas quan #622 encara no està integrada. El runner de cua prepara la injecció de `CommercialCourseInvoiceCoverageRepository` quan sigui disponible; sense ella no pot facturar fraccions. Prova MySQL **ESCRITA / NO EXECUTADA**: `RedsysCourseSettlementHandlerTest::testPreissuedDiscountedInvoiceWithTwoLinesCollectsFractionsWithoutNewInvoice()` (F1 150 brut, −30 de descompte, 120 net, cobraments 50+70).

## Bloquejos NO-GO restants

- **Integració física de les dues PR:** #631 manté variants pròpies de `LegacyCourseInvoicePayloadBuilder`, `CourseIntentSnapshotValidator`, `CourseEnrollmentFundAllocationService` i `CourseInstallmentDiscountAllocator`; la implementació de #622 ha de prevaldre on és l'autoritat de descompte/cobertura, sense perdre el worker de #631. Una PR sense l'altra encara pot rebutjar fraccions AP.
- **Cobertura fiscal única:** avui existeixen `CourseInstallmentInvoicePolicy`, `InstallmentInvoiceCoveragePlanner` i `ConfirmedReceiptInvoiceRoutingPolicy`, i el worker #631 encara té decisió pròpia. **La proposta d'autoritat comuna és `ConfirmedReceiptInvoiceRoutingPolicy`**, però no està connectada al worker ni disposa encara d'un snapshot bloquejat de totes les factures/rectificatives per inscripció. No declarar resolt el cobrament mixt.
- **Factura parcial oberta + rebut mixt:** #631 pot classificar un rebut com a factura o cobrament d'una sola F1, però **no** pot distribuir-lo entre diversos UUID_FACTURA o entre cobertura prèvia i factura nova. `course_payment_fiscal_link` és singular per DS_ORDER i no modela totes les assignacions d'un rebut mixt.
- **Packs i grups:** la validació actual de #631 està deliberadament restringida a una inscripció; no extrapolar-la a factures de grup o pack.
- **Operacions comercials històriques:** les dades legacy o factures prèvies sense enllaços SIF obligatoris poden requerir migració/conciliació abans d'acceptar un nou checkout. Els intents pendents o validats sense assentament bloquegen deliberadament un segon pagament.
- **Descomptes múltiples:** el separador fiscal de #622 pot agrupar diversos components en una línia si no rep components aprovats i prorratejats. Els codis acumulatius/exclusius exigeixen snapshot i repartiment de cada component, no sols descompte agregat.
- **Validació monetària transversal:** hi ha `float` i arrodoniments a altres mappers i validators del projecte; no s'han corregit tots en aquest tall. Cal auditoria d'imports a tot el cicle i tests límit.
- **Canvis, baixes i rectificatives:** l'ús històric dels enllaços comercials i el net de factures rectificades encara no està reconciliat amb la cobertura de múltiples F1. La devolució bancària i la rectificació fiscal han de continuar separades.
- **CI**: les execucions consultades d'ambdues branques mostren `failure`, sovint en pocs segons. Sense logs/steps fiables no atribuir a regressió PHP ni proclamar PASS. Proves MySQL 8, dues connexions, notificació duplicada, F1/QR/XML, PRE i AEAT continuen pendents.

## Gates abans de poder fusionar

1. Determinar versions finals compartides de servei/worker; resoldre diff entre #622 i #631 sense perdre canvis de cap branca.
2. Executar `php -l` en tots els fitxers modificats i les proves pures amb PHP real; corregir qualsevol error. Executar tests MySQL a `sif_test` aïllat, **mai** en BD de producció.
3. Provar AP 90=50+40, factura prèvia 90+50+40, fraccions posteriors al curs, factures amb descomptes i múltiples components, callback repetit o en cursa, conciliació històrica, saldo anterior inconsistent, cobraments mixtos, factures compartides i reversions.
4. Verificar que una factura emesa queda fiscalment registrada (número, cadena, XML, AEAT/QR/document) i que un error fa rollback sense comprometre idempotència.
5. Actualitzar UC-002, UC-004, UC-012, UC-014, UC-020, UC-023, UC-063 i les matrius de proves; obtenir aprovació expressa abans de merge/deploy.

