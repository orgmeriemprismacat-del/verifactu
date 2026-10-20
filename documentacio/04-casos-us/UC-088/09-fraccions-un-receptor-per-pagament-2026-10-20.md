# UC-088 — Integració de fraccions per receptor fiscal, un pagament per destinatari

**Decisió integrada a main:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`, `main@829ac867d93b27bafeba83ed4f626545774589dc`.  
**Front propietari:** [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), OPEN/DRAFT.  
**Estat global:** **PARCIAL / NO-GO**; el contracte pur d'abast de cada pagament és IMPLEMENTAT/PROVAT LOCALMENT, el recorregut WEB→PAY→Redsys→SIF no està connectat ni validat en entorn.

## Regla funcional (no cal nova decisió)

Un `IDPAG` pot contenir N compres/inscripcions, però un `DS_ORDER` i el seu `UUID_PAYMENT` corresponen a **un únic receptor fiscal** confirmat a la pantalla de pagament. Si les factures corresponen a receptors diferents, calen **pagaments/fraccions separats** encara que conservin el mateix `IDPAG`. Es pot emetre més d'una factura per a un pagament d'un mateix receptor quan la cobertura fiscal/temps ho exigeixi; cap rebut no pot assignar-se a factures de receptors diferents. No deduir destinatari fiscal del titular de la targeta ni de l'alumne.

**SUPERAT PARCIALMENT:** el disseny antic «N receptors → N noves F1 / un CHARGE» de `PackMultiRecipientReceiptPartitionPlanner` i `PackMultiRecipientLockedCoverageRepository`. Aquests són artefactes històrics/purs, **no rutes de cobrament aprovades**, encara que les seves proves històriques passin. El guard del worker monoreceptor ha de continuar fail-closed.

## Codi efectivament afegit a la branca

- `sif/src/Service/SharedPaymentFiscalRecipientScopePolicy.php` — blob **`19371b5cf4393546ac8b4619d116a71c2a921899`**. `plan(idpag, recipientKey, receiptAmount, selectedInscriptionIds, completeLockedLines)` comprova totes les línies comercials congelades, duplicats, destinataris per inscripció, propietat fiscal de cada inscripció seleccionada, imports pendents exactes i límit de la fracció. Retorna solament un abast **pur** verificat; no crea `DS_ORDER`, factura ni `UUID_PAYMENT`. Les línies ja cobertes amb saldo zero no es converteixen en assignacions d'una nova fracció.
- `sif/tests/run-uc088-single-recipient-payment-fraction-no-db.php` — blob **`36efb9a189177e23355f19a9faf55098d3a64298`**. Verifica un `IDPAG=71` amb dues compres de receptors A i B; dos plans de pagament diferents vàlids, un pagament combinat A+B rebutjat, quantitats fraccionades i altres proves negatives.
- Workflow `uc088-single-recipient-payment-fraction-no-db.yml` i [evidència amb SHA](../../05-proves-i-evidencies/UC-088/2026-10-20-per-payment-single-recipient-scope-php84.json). **PHP 8.4.24: 24/24 PASS**, `php -l` PASS, blobs exactes de Git comprovats. Un control negatiu que omet la comparació del receptor fa fallar el test de barreja A+B (exit 255), i el codi original restaura **24 PASS**.

## Què falta codificar per tenir el cas d'ús implementat

1. **Checkout WEB/PAY i consentiment per pagament.** La pantalla de facturació existent ha de vincular la identitat fiscal confirmada a les inscripcions **seleccionades per aquella fracció**, l'import exacte, l'autorització i l'expiració/reintent. Cal verificar els identificadors contra l'operació comercial del servidor; no confiar en la taula de receptors del navegador. Cada receptor diferent ha de donar lloc a un checkout/pagament separat, sense generar automàticament una segona ordre bancària a partir del callback.
2. **Model i staging comercials SIF.** `SharedInstallmentCommercialCoverageRepository::lockForNewInvoice` i els stagers actuals atribueixen totes les línies a un únic `PAYER` fiscal per a l'operació i calculen la cobertura sobre el conjunt; **això no suporta encara** un `IDPAG` amb inscripcions de destinataris diferents. Cal persistir i rellegir la propietat fiscal **de cada línia** sota locks, sense modificar silenciosament dades històriques ni utilitzar la identitat del pagador de la targeta. Fer revisió d'esquema abans de qualsevol migració; aquest lot no afegeix DDL.
3. **Intent i cobrament parcial per receptor.** Per una selecció immutable validada, calcular el pendent només de les inscripcions del receptor corresponent, crear `DS_ORDER` nou i únic, congelar el contracte i deduplicar reintents. Un primer cobrament o callback pendent bloqueja noves ordres incompatibles. `IDPAG` continua essent la relació comercial, no la identitat bancària.
4. **Liquidació, factures i assignacions.** Sota una transacció SIF i bloquejos consistents, recuperar l'intent i la selecció congelada, comprovar el receptor de cada factura preexistent o nova, emetre només cobertura nova legítima, enregistrar un `CHARGE` per `DS_ORDER`, les assignacions per factura/línia/inscripció i el saldo de la resta de compres. Les factures d'un altre receptor del mateix `IDPAG` mai no participen d'aquest pagament. Rollback complet davant un desajust, replay idempotent i postcommit recuperable.
5. **Proves:** 2 compres (A 100 €, B 100 €), un `IDPAG`, **dos** cobraments reals diferents, cadascun factura/assignacions només al receptor confirmat; mateix receptor amb diverses línies i factures anteriors; fraccions 0,01 €, tercers fiscalment autoritzats, duplicat `DS_ORDER`, reintent i fallada abans/després de commit, concurrència MySQL, PDF/QR, AEAT i notificacions. No inferir GO d'un runner pur ni de CI amb zero steps.

**Bloqueig legal independent:** validar amb criteri fiscal el destinatari legal quan paga un tercer. La decisió de fraccionar per receptor ja està integrada a main i no requereix nova aprovació.

**Mesures de seguretat:** cap merge de #1099, pagament real, DDL, FTP, activació de flags o desplegament fet en aquest lot. El nou contracte pur **NO està connectat a Redsys** i mai s'ha de presentar com a cobertura completa del recorregut.
