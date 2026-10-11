# UC-002 / UC-015 / UC-016 / UC-023 — fraccions, packs, grups i factures manuals

**Estat: contracte i proves pures introduïts; NO GO per activació E2E.**

## Registre econòmic únic

1. Cada fet real confirmat de Redsys/transferència/manual crea **un únic** \`payment_transaction\` (un \`UUID_PAYMENT\`, una referència externa i una clau idempotent amb hash del payload). Les diferents ordres Redsys són moviments separats; no són factures noves.
2. \`payment_allocation\` reparteix aquell cobrament entre una o més **factures ja existents**, sense superar el saldo pendent de cadascuna. La factura es documenta pel **total contractual**, no per cada fracció.
3. Per cada inscripció vinculada a una línia fiscal concreta, \`enrollment_fund_movement\` conserva l'atribució quantitativa \`UUID_PAYMENT -> UUID_FACTURA -> ID_FACTURA_LINIA -> ID_INSC\`. No es multiplica el cobrament per nombre d'inscripcions.
4. **Pagador, receptor fiscal, alumne i titular dels diners són quatre rols diferents.** No es dedueix automàticament el titular de cap dels altres rols. Si difereix del pagador verificat, cal acord/autorització documentada i classificació del dret (p. ex. USOC). Les devolucions són moviments separats, no conseqüències automàtiques de rectificar.
5. \`web_dev.fact_rels\` és el pont de visibilitat/sincronització. **No** ha de contenir saldos, diners assignats ni totals de fraccions: el SIF és l'autoritat econòmica.

## Component implementat en aquesta branca

\`EconomicPaymentDistributionPlanner::plan(coverage, requested, paymentAmount, payer)\` és una política **pura** comuna a curs, pack, grup i factura manual. Rep línies/relacions fiscals congelades i saldos anteriors extrets del SIF, el cobrament real verificat i la distribució explícita; retorna:
- \`invoice_allocations\` per \`UUID_FACTURA\`, agregades sense duplicar l'ingrés.
- \`attributions\` per \`UUID_FACTURA\`, \`invoice_line_id\`, \`id_insc\` (nullable per factura manual sense inscripció), pagador i titular/evidència.
- \`pending_after\` per cobertura d'inscripció i línia.

Verifica imports en cèntims, exactitud, unicitat, cobertura, desbordament de saldo, mateixa suma de cobrament i assignacions, i evidència quan el titular dels diners difereix del pagador.

**Límit deliberat:** aquest component no consulta l'AEAT, no carrega la BD, no és un nou ledger, no persisteix els titulars i **no autoritza crear un pagament**. Sense integració transaccional posterior és una política preparada, no una funció desplegada.

## Integració pendent abans de GO (ordre proposat)

- [ ] Carregar dins de la mateixa transacció \`factura_linia\`, \`fact_rels\`, \`payment_allocation\`, \`payment_transaction\` i saldos \`enrollment_fund_movement\` amb bloquejos. Comprovar que les particions de cada línia sumen exactament el seu total immutable. Les dades del navegador són meres peticions.
- [ ] Guardar **de manera immutable** titularitat/evidència per cada imputació econòmica (incloses factures manuals sense inscripció) i fer el replay idempotent amb comparació del payload econòmic. No amagar-ho a \`NOTES\` o \`OBSERVACIONS\`.
- [ ] Packs UC-015: \`PackPaymentCommercialStager\`, \`RedsysPackPaymentIntentService\` i \`PackEnrollmentFundAllocationService\` encara assumeixen en fluxos normals el **pagament complet**. Separar import contractual vs import cobrat, recuperar fraccions anteriors reals SIF, reprendre la mateixa operació/factura i repartir la fracció sobre línies explícites.
- [ ] Grups UC-016: connectar \`GroupPaymentAllocationPlanner\`/\`PayloadAdapter\` a les línies fiscals reals, validar cada pas sobre saldo SIF i titular acreditat; no atribuir indistintament totes les factures del grup a cada inscripció.
- [ ] Curs UC-014: \`CourseEnrollmentFundAllocationService\` compara avui \`factura.TOTAL\` i \`factura_linia.TOTAL\` amb la **fracció**; eliminar aquesta precondició en favor de cobertura plena + import real de fracció, sense canviar \`factura.TOTAL\`.
- [ ] Factura manual UC-023: \`ManualInstallmentPaymentPayloadBuilder\` requereix actualment un únic \`id_insc\`. Adaptar \`PaymentRepository::assertInstallmentAllocationsAllowed\` perquè validi cada inscripció i cada línia individualment (no un únic \`inscription_id\` global), i afegir titular/evidència; el registre real ha de seguir \`PaymentService\`.
- [ ] E2E: pack 3 fraccions, grup amb dos alumnes i una sola ordre, factura manual que cobreix subconjunt, receptor empresa/pagador alumne, dos titulars diferents, USOC alumne+entitat, 0,01 €, canvis entre fraccions, callback Redsys duplicat, sobrecobrament, rectificativa sense reemborsament, baixa amb devolució per conciliar.
- [ ] GO únicament després de migracions provades a \`sif_dev\`, rols/HMAC/seguretat, tests MySQL i preproducció; sense desplegament automàtic en producció.

## Proves de la política

\`\`\`bash
php sif/tests/run-economic-payment-distribution-pure.php
\`\`\`

Aquestes són proves **sense BD**. No substitueixen els tests d'integració del registre real ni garanteixen que la funcionalitat estigui activada.
