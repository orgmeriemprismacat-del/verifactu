# DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01 — Tria fiscal sempre visible en cada pagament PACK/GRUP

**Data:** 2026-11-16.
**Aprovació:** instrucció expressa de la responsable del projecte: «SEMPRE HA DE MOSTRAR L'OPCIÓ DE LES DADES FISCALS. NO ES OPCIONAL».
**Abast:** UC-088, UC-015 PACK, UC-016 GRUP, UI WEB/PAY i previsualització SIF. No canvia l'emissor fiscal, la liquidació bancària ni les regles d'un receptor per rebut.
**Estat:** decisió acordada; implementació candidata a la branca `fix/uc088-required-fiscal-choice-pack-group-20261116`. Test HTTP, DB, FTP i Redsys pendents.

## Regla funcional

1. **Cada nou pagament** ha de presentar, abans del resum final, el pas de dades fiscals. També si hi ha dades preomplertes de la inscripció, si coincideixen amb les dades introduïdes, si s'ha navegat enrere o si hi ha una confirmació anterior encara **no llançada**. Una confirmació prèvia sense intent bancari no és motiu per saltar aquest pas.
2. La pantalla mostra explícitament **confirmar les dades de la inscripció / responsable** o **introduir altres dades fiscals**. La persona compradora revisa els camps i pot completar els que faltin (en particular, província, no acreditada en el snapshot legacy); cap proposta equival a consentiment automàtic.
3. En PACK, les dades suggerides procedeixen de les inscripcions autoritzades del mateix IDPAG. En GRUP, es proposen només les del responsable autenticat; no s'exposen DNI/adreces d'altres participants al responsable. Si la font no disposa de dades suficients, la pantalla fiscal continua sent obligatòria amb entrada manual.
4. **Revisió final separada:** inscripcions incloses, factura, pagador, import pagat, import actual i saldo posterior. Només després de confirmar la fiscalitat i el resum es pot passar al controlador de pagament per receptor `/pagamentReceptor/`. `/efectPagAuto/` és el controlador propi de CURS i no ha de substituir el de PACK/GRUP.
5. **Intent bancari ja iniciat:** el receptor, import i request key queden congelats. Si existeix un intent anterior no resolt, no es pot oferir una nova edició capaç de recrear-lo; es permet només reprendre'l o consultar-ne l'estat sense un segon càrrec. Un pagament nou després d'un intent confirmat/rebutjat torna al pas fiscal des del circuit de continuació autoritzat.
6. Es conserven els controls d'un receptor fiscal per rebut, CSRF, token, selecció d'inscripcions, conciliació SIF, idempotència i prohibició de dobles càrrecs. El titular de la targeta no determina el receptor de la factura.

## Motiu i solució

La pantalla `pagina_confirmar_facturacio_receptor.php` ja tenia un formulari, però una sessió `RecipientScopedBillingConfirmation::resume()` podia saltar-lo quan la revisió era anterior a l'intent bancari. A més, el formulari no mostrava una opció expressa per reutilitzar les dades de la inscripció. La PR #1861 havia unificat el disseny, **no aquest comportament**.

Es corregeix la recuperació d'una confirmació **no llançada**, es fan arribar només les propostes fiscals autoritzades des de l'SIF, es mostra sempre la tria fiscal per a pagaments nous i se'n valida l'opció abans del resum final. No s'altera la recuperació d'un intent immutable ja enviat al SIF.

## Traçabilitat

- Decisió precedent preservada: [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md).
- Presentació precedent: [DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01](DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01.md) / PR #1861.
- Canvis: `sif/src/Service/SharedRecipientPaymentIntentService.php`, `web/app/inc/{RecipientScopedCheckout,RecipientScopedBillingConfirmation}.php`, `web/public/pagina_confirmar_facturacio_receptor.php`, script `pay-recipient-fiscal-choice.js`, router, miralls privats PAY, manifest, proves i aquesta decisió.
- Validació necessària: `php -l` dels PHP modificats; tests `web/tests/uc088_recipient_checkout_test.php`, `web/tests/uc128_recipient_confirmation_recovery_test.php`, `web/tests/uc088_fiscal_choice_required_no_db.cjs`, `web/tests/uc088_recipient_billing_prisma_shell_no_db.cjs`; integració HTTP PAY-DEV PACK/GRUP i estat REJECTED/REVIEW/PENDING/SETTLED. No afirmar desplegament o TPV complet sense prova.

**Alternativa descartada:** saltar el formulari quan hi ha dades anteriors, o editar un intent bancari congelat recreant-ne identitats fiscals.
