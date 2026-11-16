# DEC-UC088-CONFIRMACIO-FISCAL-PRISMA-2026-11-16-01

**Data de la petició:** 16/11/2026.
**Origen i aprovació de disseny:** la responsable mostra les captures de confirmació fiscal de PACK i CURS i reclama expressament que la de PACK tingui la mateixa presentació corporativa, sense aparença de pàgina separada.
**Estat de la decisió:** ACORDADA (paritat visual). **PENDENT VALIDACIÓ FISCAL** per a la qualificació legal del destinatari en cas de tercers, regla anterior sense alteracions.
**Estat tècnic:** IMPLEMENTAT en branca; PROVA ESTÀTICA documentada però execució local de Node/PHP no acreditada; VERIFICAT HTTP PAY-DEV, DESPLEGAT FTP i QA responsive pendents.

## Problema

La confirmació de PACK a /confirmarFacturacioPack/ entra, quan SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1, a la plantilla compartida web/public/pagina_confirmar_facturacio_receptor.php. La plantilla actual a main genera una pàgina de formulari autònoma amb CSS genèric, sense capçalera, pas a pas, footer ni classes de la confirmació del CURS. La mateixa plantilla serveix GRUP, que per tant comparteix el defecte.

## Regla aprovada

1. **Identitat visual comuna:** emprar la mateixa shell d'UC-014 CURS (assets corporatius WEB parell, targeta i resum, colors, tipografia, passos, botons i footer compartit) a la confirmació fiscal de PACK/GRUP, sense inventar una capçalera.
2. La capçalera/footer es carreguen amb el JS de només presentació pay-billing-confirmation-shell.js des del mateix PAY. Els fragments existents /ajax/mostrar_header_2.php i /ajax/mostrar_footer_2.php es demanen **GET same-origin, credentials:omit**; mai no reben fiscalitat ni token. Si fallen o l'entorn és TEST, es conserva un fallback PrisMa.
3. **Conservar tota la lògica UC-088:** selecció d'inscripcions, saldo autoritatiu, import/fraccions exactes, pagador declarat separat del destinatari, recuperació de rebut congelat, validacions, csrf, consentiment, nonce i POST a /pagamentReceptor/ sense canvis. Diferents receptors => pagaments separats (DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01).
4. Formulari fiscal accessible: camps en graella responsive i detalls addicionals de document; l'editor pot veure's com a resum només si les dades són completes. Sense JavaScript, l'editor natiu queda visible i funciona.
5. Mateixa informació preventiva de CURS sobre factura immutable i rectificatives; sense nova acceptació fiscal ni emissió de factura en aquesta pantalla.
6. En el pas revisat no es produeix cobrament fins a l'acció posterior, i el resum mostra de forma separada inscripcions, destinatari fiscal i pagador declarat.

## Seguretat i límits

- CSP conserva default-src 'none', form-action 'self', frame-ancestors 'none', base-uri 'none'; habilita només script-src/connect-src 'self' per a la shell i assets de presentació del WEB del mateix entorn, com UC-014. Sense scripts inline ni POST/URL extern amb dades personals.
- La pàgina no accepta GET com a substitut de POST autenticat i no relaxa la recuperació fail-closed.
- Sense modificar SESSION/SIF, secrets, APIs, AEAT, Redsys, factures ni valors monetaris. Les dades de previsualització no són nova evidència fiscal.
- Evitar copiar en massa el release: només una plantilla canònica, mirall privat idèntic i hash SHA-256 específic. El CSS de targeta és una còpia delimitada de les regles UC-014 actuals; evolucions futures de presentació hauran de revisar la paritat.

## Traçabilitat i proves

- Plantilla WEB: web/public/pagina_confirmar_facturacio_receptor.php.
- Mirall PAY: sif/private/checkout-release/pagina_confirmar_facturacio_receptor.php.
- Digest de release: sif/private/checkout-release/release-manifest.json.
- Script de shell existent: web/public/js1619773569/pay-billing-confirmation-shell.js i mirall PAY, sense modificar.
- Regressions: web/tests/uc088_recipient_prisma_fiscal_ui_no_db.cjs i web/tests/uc128_billing_forms_csp_test.cjs.
- PR #1736 també toca aquesta plantilla i continua obert: requereix conciliació de diffs si es fusiona després; no substitueix la decisió ni aquest resultat automàticament.
- **Pendents:** executar Node/PHP, confirmar CSP efectiva i assets en DEV, capturar escriptori/mòbil, validar seqüències correctes i 422/409, i aplicar FTP separadament quan s'autoritzi.

**Decisions relacionades:** DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01; DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01; DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01.
