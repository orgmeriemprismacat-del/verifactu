# UC-006 / UC-023 — Rebut manual compartit sobre factures ja emeses
**Data:** 2026-10-12 · **Estat:** CANDIDAT DE CODI DEV/TEST · NO-GO PRE/PROD

## Problema resolt al codi

El cobrament bancari/manual real pot cobrir diverses F1 ja emeses de PACK/GRUP. Les vies ManualPackInvoiceService i ManualGroupInvoiceService generen F1 amb el primer cobrament. BankReceiptPaymentService::register permet N factures però no escriu obligatòriament lots per línia/matrícula ni titularitat.

## Nova entrada explícita

BankReceiptPaymentService::registerVerifiedShared(PDO db, array verifiedReceipt, callable approvedAccountingDistribution) delega a ManualSharedExistingInvoicePaymentService::register.

- Opt-in només amb SIF_MANUAL_SHARED_RECEIPT_ENABLED=1 i SIF_ENV dev/development/test/testing, comprovant BD sif_dev o sif_test*. PRE/PROD són impossibles pel guard actual. Mai modificar històrics.
- Exigeix rebut extern immutable BANK_REFERENCE/PROVIDER_REF, import cèntims exactes, data, UUID_OPERATION, IDPAG, PACK/GRUP i UUID de les factures SIF ja emeses.
- No crida issueInvoice: un únic CHARGE i N payment_allocation. Les assignacions i els lots són transaccionals; rollback íntegre en qualsevol error.
- Adquireix els locks comuns enrollment_payment_flow_lock per inscripció (ordenats), verifica origen de cada factura i el SOURCE_TYPE/SOURCE_ID immutable de commercial_operation.
- Rebutja originals no emesos/rectificats, històrics REFUND/COMPENSATION/pendents o lots anteriors sense titularitat. Llegeix cobertura neta immutable via SharedReceiptFundCoverageRepository i quadratura exacta via EconomicPaymentDistributionPlanner.
- El verificador comptable autenticat aporta payer i attributions, inclosa referència documental obligatòria per cada lot. MAI prendre la titularitat d'un camp del navegador ni del PAYER fiscal.
- El callback pre-COMMIT registra lots per factura/línia/inscripció i prova immutable shared_receipt_fund_ownership; PaymentFundAttributionIntegrityGuard quadra tot el UUID_PAYMENT.
- Replay de la clau canònica: import, referència externa, IDPAG, factures, origen de la inscripció i proves immutables. No duplica diners.

## Contracte del verificador autenticat

verifiedReceipt: source_type (PACK/GRUP), uuid_operation, idpag (int), external_receipt_type (BANK_REFERENCE/PROVIDER_REF), external_receipt_id, amount (decimal string), movement_date i invoice_uuids.

Callable aprovat: funció que rep (PDO, verifiedReceipt, lockedCoverageRows) i retorna:
- payer: tipus PERSON/ENTITY i ref de persona/entitat verificada
- attributions: files amb uuid_factura, invoice_line_id, id_insc, amount, owner_type, owner_ref, ownership_basis i evidence_ref.

Aquest callable ha de procedir d'un servei de comptabilitat amb autenticació i autorització; aquesta PR **no implementa** el procés d'aprovació independent ni cap endpoint públic. No enviar attributions de $_POST al callable.

## Proves i límits

- [x] Proves negatives PHP preparades per defecte desactivat, PROD, BD PRE, imports invàlids, dates impossibles, factures duplicades i transacció anidada. Runner: php sif/tests/run-manual-shared-receipt-pure.php.
- [x] Protecció fail-closed del circuit genèric BankReceiptPaymentService / ManualPaymentService / ManualInstallmentPaymentService quan la F1 ja té un origen PACK/GRUP a fact_rels. L'entrada inicial ManualPackInvoiceService / ManualGroupInvoiceService (factura + cobrament) no es canvia.
- [x] En comprovació aïllada real amb PHP 8.4: php -l de SharedManualPaymentAttributionGuard.php i SharedManualPaymentAttributionGuardTest.php, i 3 regressions del guard PASS; el contingut local comprovat coincideix byte a byte amb la branca (longitud i Adler32). Els stubs de SifException/Assert només serveixen per a aquestes regressions aïllades, NO per certificar tot el repositori.
- [ ] Executar php -l del connector transaccional complet, runner complet, i MySQL 8 dedicat sif_test* amb logs reals (la comprovació aïllada de 3 tests no és suficient).
- [ ] E2E 80+120, una factura i dues; replay, canvi d'import, concurrència de 2 sessions, callback que falla a lot N, reversió completa.
- [ ] Connectar l'aprovador autenticat, autorització i traça del banc real, intranet, conciliació legacy WEB.
- [ ] Validar canvi de curs, baixa, devolució i compensació a la matriu UC-006 E01–E13, amb UC-074 i beneficiari bancari separats.
- [ ] Revisar migracions de #701 per a bases de proves aïllades abans del test; no activar flags a PRE/PROD.

**NO-GO PRE/PROD.** La nova API només queda disponible a DEV/TEST sota flag, sense procés de verificació real connectat, i no certifica el cicle econòmic complet.
