# UC-088 · Particions pures de pagaments per receptor fiscal (21/10/2026)

**Decisió vigent a main:** [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md). Un `IDPAG` pot agrupar compres, però cada cobrament `UUID_PAYMENT / DS_ORDER` només pot satisfer factures d'un receptor fiscal. Amb receptors diferents, **pagaments separats**, no diverses factures de receptors diferents sota el mateix CHARGE. El planificador antic 1 CHARGE/N receptors s'ha retirat a main per #1200.

## Implementació nova, al front propietari #856

`sif/src/Service/PackRecipientPaymentSlicePlanner.php` és un **contracte pur sense SQL, sense facturació i sense Redsys**. Només admet un àmbit comercial fiscal **complet i conciliat sota locks al SIF**; és responsabilitat del lector/adapter futur demostrar l'origen i els drets fiscals, mai del navegador.

`fromReconciledScope($idpag, $lockedRows)` valida 2..500 inscripcions, `idpag` consistent, `id_insc` i `uuid_line` únics, `recipient_key` NIF canònic `NIF:[A-Z0-9]{9}`, `coverage_status=LOCKED_RECONCILED`, import pendent exacte en EUR, i impedeix que la mateixa factura congelada aparegui associada a receptors diferents. Agrupa per receptor i ordena les inscripcions; les línies amb saldo `0.00` no tornen a consumir cobrament, però mantenen comprovació d'identitat. Conserva un únic receptor pendent quan un altre ja té tota la cobertura cobrada, tot mantenint que l'operació original tenia receptors diferents. Si totes les fraccions són `0.00`, rebutja l'operació.

`selectPayment($recipientKey, $amount)` només prepara **una fracció positiva exacta d'un sol receptor**, sense poder consumir el saldo de l'altre. Reparteix els cèntims en ordre estable per inscripció i retorna el romanent d'aquell receptor. No crea `DS_ORDER`, `UUID_PAYMENT`, `fiscal_queue`, AEAT, documents ni cap càrrec. No inventa el pagador de targeta a partir del receptor fiscal ni altera factures prèvies; mantenir la separació entre declarat PAY, participant, titular de fons i receptor.

### Exemple

Un mateix `IDPAG=940` conté inscripcions 701 i 702 del receptor A amb saldo `0.30` + `0.20`, i 703 del receptor B amb saldo `0.45` (704 de B ja coberta). Un pagament de `0.40` per A prepara `0.30` de 701 + `0.10` de 702, **només A**. B conserva `0.45` per al seu cobrament propi, i A `0.10`. Cadascun haurà de rebre un `DS_ORDER` diferent creat **per un futur servei autoritzat sota locks**; aquest contracte no el reserva.

## Regresions, estat i dependències

Test pur preparat: `sif/tests/run-uc088-recipient-separated-payment-slices-no-db.php`. Comprova particions deterministes, cèntims, abonaments parcials, duplicats, NIF canònic, factures prèvies, imports invàlids, sobrepagament, zero pendent, canvi d'IDPAG i separació de receptors. **No s'ha executat en checkout complet**.

**No implementat encara:** lector server-side fiable de cobertura fiscal per inscripció, autorització/consentiment de cada receptor al checkout, reserva d'intent Redsys amb identificadors independents per fracció, assignacions/persistència atòmiques, replays amb locks/concurrència, callbacks, devolucions i E2E. #1006 conserva la titularitat de PACK, #856 del preflight i fraccions, #945 de la resta UC128. Fins que això es construeixi i verifiqui, el checkout mixt continua fail-closed, no s'activa cap flag ni s'obre l'executor bancari/fiscal.

**No és GO de desplegament.** Sense dades reals, alteracions SQL, FTP, AEAT, Redsys ni habilitació de circuits. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` segueix OFF, igual que la resta de flags de PACK.
