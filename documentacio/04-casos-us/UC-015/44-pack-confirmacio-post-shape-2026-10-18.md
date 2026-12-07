# UC-015 — Confirmació PACK: forma POST segura abans d'HMAC, BD i sessió

**Data:** 18/10/2026. **PR propietària:** [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945), front UC-128 (confirmadors fiscals PAY). **Baselines:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`, confirmador previ `web/pagina_confirmar_facturacio_pack.php@710a51b8386b27bdd5a735e1e6274dc9e5236e30` i nou `@daa7bdfb8f7c3777da582cc6c270361de382e48f`. DRAFT, cap merge ni deploy.

## Context i defecte

El comprador/participant arriba de WEB a PAY amb `pack_checkout_token` signat i `idPag`; després confirma fiscalment per CSRF i nonce i la pàgina envia el formulari a la creació d'intenció Redsys. El navegador i el POST **no** són fonts autoritatives de preu, import, matrícula ni destinatari fiscal; `PackPaymentGate` reconstrueix el snapshot des de WEB.

A la versió propietària prèvia, `$token = (string) ($_POST['pack_checkout_token'] ?? '')` i `$idpag = (string) ($_POST['idPag'] ?? '')` feien cast abans del guard de tipus. Amb `pack_checkout_token[]=x` o `idPag[]=1`, PHP podia emetre `Array to string conversion` (particularment si `display_errors` estava actiu), encara que el token acabés denegat. `confirmar_facturacio_pack[]=1` es considerava `false` i reobria el procés com si fos la primera pantalla. Això no era un cobrament ni una escalada fiscal acreditada, però sí forma POST i estat de sessió incorrectes.

## Codi corregit al front propietari, sense competir-hi

A `web/pagina_confirmar_facturacio_pack.php`:

- `$token`, `$idpag` i `$phase` es llegeixen sense cast, validant que els dos primers són strings i la fase és estrictament absent o `'1'`. Un array/booleà/enter inesperat queda rebutjat `PACK_BILLING_POST_MALFORMED` **abans de `PackCheckoutToken::verify`, de qualsevol SELECT i d'obrir sessió**.
- `$confirmed = $phase === '1'` evita canviar de fase amb un selector malformat. La fase amb CSRF existent i normalització de `billing_*` segueix íntegra.
- La recuperació editable HTTP 422 només reflecteix dades de pagador si `payer_name` i `payer_document` són strings; no reflecteix arrays ni detalls interns. Les dades fiscals continuen validades per la política central; el camp país i la província no s'infereixen.
- No es modifica cap clau HMAC, renda, import, ordre bancària, factura, outbox, taula de BD, configuració o flag. No es rehabiliten endpoints legacy.

**Prova afegida:** `web/tests/uc128_billing_forms_csp_test.cjs@aac0a6736f70524814c0487e7f444bb8af993254` protegeix l'ordre del guard abans d'HMAC/BD, selector de fase escalar estricte i recuperació tipada, a més dels contractes existents de CSP i formularis fiscals.

## Integració i estats

- El front #945 és propietari d'aquesta pàgina; la integradora #1099 només pot incorporar el **blob exacte**, sense reconstruir o competir amb la PR i preservant `main` i el seu control fiscal UC087. El seu historial a `documentacio-pendent-validacio` no és promocionat automàticament.
- Decisió aplicable: `00-control/01-governanca/registre-decisions.md`, protocol, DEC-INT-PACK-GRUP-2026-10-12-01 i confirmació fiscal immutable. A `main` la factura i els cobraments continuen governats per SIF; el pagador declarat no és prova del titular bancari.
- **PASS:** revisió del diff i comprovació de marcadors de font; **NO EXECUTAT** runner complet del repositori en aquesta sessió ni PHP amb BD/HTTP real. Proves específiques futures: arrays token/idPag/phase i camps de pagador, un POST vàlid de fase inicial, confirmació PAY CSRF legítima, reintents i revocació, origen mateix entorn. E2E Redsys/SMTP/PDF/QR/AEAT i PRE no executats.
- **NO GO de UC-015 global:** encara requereix integració coherent #1099 i #1138/#1154/#1161; F-01 multireceptor/ N F1 i un CHARGE encara no implementat en runtime, propietat #856 i subjecte a validació fiscal.
