# DEC-INT-PACK-GRUP-2026-10-12-01 — Cobertura fiscal de packs i grups

**Data:** 2026-10-12. **Responsable:** Meriem. **Estat:** ACORDADA com a extensió de DEC-FRAC-2026-10-11-01..06. **Execució:** parcial en branca; NO-GO E2E, PRE i producció. **PENDENT VALIDACIÓ FISCAL** de les excepcions.

## Decisió

La cobertura fiscal efectiva, i no la mera existència d'un IDPAG o d'una factura en commercial_operation, determina la ruta d'un cobrament signat:

- 100% cobert per factures emeses vàlides: un CHARGE, N payment_allocation, cap factura nova.
- Sense cobertura: un CHARGE i nova factura exclusivament per l'import cobrat.
- Cobrament mixt: un CHARGE, imputacions a factures preexistents i una nova factura només pel romanent descobert; atomicitat de tota l'operació.
- Si calia facturar abans de cobrar, el destinatari no és compatible, o el ledger té dades històriques no reconciliades: REVIEW, sense nova emissió automàtica.
- La mateixa inscripció o IDPAG pot quedar vinculada a diverses factures i cobraments; cada import es distribueix per factura, línia, inscripció i titular dels fons, en cèntims exactes.
- Les fraccions mantenen línies de preu original i descompte separades, sense duplicar imports ni repartir malament cèntims. La menció d'exempció art. 20.Uno.9 ha de figurar quan sigui aplicable.

**La regla de factura única de la PR #240 queda SUPERADA com a model general del grup.** Una factura comuna continua sent possible només amb cobertura legítima i destinatari fiscal únic real. Són recuperables els deltes tècnics de validació server-authoritative, snapshot, intents, DS_ORDER i sincronització després de commit.

Pagador, destinatari fiscal, responsable de grup, alumne i titular dels diners es modelen separadament. Si el mateix rebut inclou destinataris fiscals diferents, cal particionar factures; fins que existeixi connector segur per a múltiples emissions, l'operació ha de fallar tancada a REVIEW.

## Implementació i límits

- PR #655 ja integrada en main: ConfirmedReceiptInvoiceRoutingPolicy classifica cobertura anterior, part no coberta i ordre d'emissió.
- PR #627: EconomicPaymentDistributionPlanner recuperat selectivament en aquesta branca; valida atribucions de línia/inscripció/titular i exigència d'evidència de tercer.
- SharedReceiptDistributionCoordinator nou verifica el destinatari comú, coordina fiscal route i distribució de fons, i compara la suma exacta abans/després de l'emissió. És una **política pura**: NO persisteix cobrament o factura.
- Tests nous: run-shared-receipt-distribution-pure.php (cobrament nou, cobertura prèvia, mixt 30+20, destinatari diferent, titularitat no acreditada). **No executats encara**; cap resultat inventat.

## Connectors necessaris per activar el runtime

1. Repository SIF sota locks per obligació/DS_ORDER que llegeixi família completa de factures no rectificades, fact_rels, línies, saldos per payment_allocation i fund_movement, destinatari verificat, evidència de titularitat i temporalitat fiscal. El saldo WEB legacy no substitueix el ledger SIF.
2. Orquestració transaccional de worker PACK/GRUP: intent Redsys signat i congruent, classificació, eventual emissió només del romanent, **únic** CHARGE, N payment_allocation, fons per factura/línia/inscripció, titularitat immutable i operation_line_invoice_link; rollback total i replay de tots els vincles.
3. Reconciliar GroupInvoiceCommercialStager, RedsysGroupPaymentIntentService i RedsysGroupInvoiceService: el camp únic UUID_FACTURA de GROUP_OBLIGATION no pot impedir una segona factura legítima. No incorporar literalment la política fiscal de #240.
4. Reconciliar RedsysPackInvoiceService i PackEnrollmentFundAllocationService: eliminar l'assumpció que factura sencera, tots els imports de línia i rebut actual sempre coincideixen. Prohibir la doble cobertura.
5. Persistir evidència de titularitat diferent del pagador; verificar receptor, descomptes i prorrateig exacte, data signada, outbox, sync WEB/legacy després de commit, devolucions i rectificatives.
6. Proves MySQL (incloent dues connexions), 3 fraccions, preemesa, mixt, recipients diferents, replay, rollback, 0,01 EUR, descomptes, UC-005/013, PDF/QR i E2E WEB-DEV → PAY-DEV. Sense aquestes proves, NO-GO.

## Dependències i traça

DEC-FRAC-2026-10-11-01..06; PR #240 (modelo incompatible), PR #627 (planificador), PR #655 (rutatge base), casos UC-015/016/021/023 i UC-002. Aquesta aprovació funcional i encàrrec de desenvolupament **no** equivalen a validació fiscal ni a desplegament.

## Conciliació necessària de línies fiscals negatives (troballa addicional)

InvoiceDiscountLineSplitter emet una línia de producte pel brut i línies
de descompte negatives sense ID_INSC ni operation_line_uuid. Per això el
planificador #627 **no pot rebre directament les línies fiscals com a
cobertures positives**; ni podem imputar un segon pagament a la línia de
descompte.

La peça pura SharedInvoiceNetCoverageProjector, incorporada en aquesta
branca, exigeix les línies fiscals íntegres i immutables, l'atribució
explícita dels descomptes a cada línia de producte, els imports pagats
previs per línia i l'import net de la capçalera. Verifica:

- suma de productes bruts menys línies negatives = factura neta;
- suma de descomptes imputats a participants = descomptes fiscals;
- pagaments anteriors per línia = assignacions netes anteriors a la factura;
- una sola cobertura neta positiva per línia de producte/inscripció;
- cap cobrament atribuït a una línia de descompte sense inscripció.

El connector SIF ha de calcular aquestes evidències des de files
bloquejades abans de cridar el projector i després
EconomicPaymentDistributionPlanner. No és lícit introduir imports de
descompte inventats o llegits del navegador. Falten proves MySQL i
wire-up dels builders de packs/grups: **NO-GO**.
