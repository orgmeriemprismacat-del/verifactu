# UC-014 · Diagnòstic segur del 409 a /confirmarFacturacioAuto/ (09/11/2026)

**Evidència observada:** una navegació `POST https://pay-dev.prisma.cat/confirmarFacturacioAuto/` ha retornat `409 Conflict` el 09/11/2026, 12:21:58 GMT. El navegador ha enviat `Origin: null`, `Sec-Fetch-Site: same-origin`, `Sec-Fetch-Mode: navigate`, `Sec-Fetch-Dest: document`; són compatibles amb l'excepció estricta d'UC-014 per a `Referrer-Policy: no-referrer`. No és el `403` original.

## Evidència de versions desiguals al hosting

El servidor retorna **dues** capçaleres `Content-Security-Policy`:
- La CSP de la pàgina PHP inclou `font-src 'self' https://web-dev.prisma.cat data:`, sense els hosts de les icones incorporats a #1632.
- La CSP de l'Apache `.htaccess` sí inclou `https://cdnjs.cloudflare.com` i `https://use.fontawesome.com`.

La font de GitHub `web/public/pagina_confirmar_facturacio_automatic.php` actualment **sí** incorpora aquests hosts a `font-src`; el mirall correcte és `sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php`. Les dues CSP simultànies s'apliquen acumulativament i una pot restringir l'altra. Això evidencia un **desplegament parcial o fitxer PHP desfasat**; no prova per si sol la causa del 409.

## Punt de denegació real

A `pagina_confirmar_facturacio_automatic.php`, el `catch (Throwable $error)` retorna `409` quan falli la comprovació del token/matrícula/import, una acció no admesa, la consulta WEB, els documents acadèmics o la sessió/revisió. Abans d'aquest canvi el log només contenia la classe (`RuntimeException`) i no permetia diagnosticar el motiu.

Aquesta PR preserva el `409` i el missatge públic, i afegeix:
- Capçalera estàtica `X-Prisma-Billing-Revision: uc014-409-trace-20261109` per saber si el PHP nou s'està executant.
- Únicament en un `409`: `X-Prisma-Billing-Trace`, 16 caràcters hex aleatoris i independents de l'usuari.
- Al log PHP/Apache, una línia `UC014_BILLING_409 trace=... stage=... reason=... kind=...`.
- `stage` és un identificador fix: `AUTHORIZE_CHECKOUT`, `CHECKOUT_DATABASE_RECHECK`, `APPROVED_CONTEXT`, `ENROLLMENT_READ`, `ENROLLMENT_FETCH`, `BEGIN_BILLING_SESSION`, `REVIEW_SESSION` o `EDIT_SESSION`.
- `reason` només surt d'una **llista tancada de codis de RuntimeException**; els altres casos són `UNCLASSIFIED`. `kind` només indica la categoria PHP, mai la consulta ni els valors.

**No** registra cookies, NIF/DNI, nom, adreça, import, IDPAG, token, URL, POST ni missatge arbitrari de l'excepció. El `trace` no és autorització d'accés ni permet recuperar dades fiscals. No es crea, emet ni cobra res addicional.

## Procediment a DEV sense SSH

1. Comparar, preservar còpia i publicar **només** el fitxer revisat de `main` `sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php` a `htdocs/private/checkout-release/pagina_confirmar_facturacio_automatic.php` del servidor PAY-DEV. Si hi ha canvis locals del fitxer desplegat que encara no són a GitHub, conciliar-los abans d'escriure. Per al conjunt d'estils/icones, comprovar també el desplegament de `sif/src/Http/PayBrowserPrivacy.php` i `sif/public/.htaccess`; no tornar a canviar secrets ni flags de cutover per aquesta incidència.
2. Reobrir el checkout CURS des de la seva pàgina autoritzada per obtenir un `checkout_token` fresc; mai reproduir tokens que s'han compartit en xats o logs.
3. A Chrome > Network > `confirmarFacturacioAuto`, comprovar que existeix `X-Prisma-Billing-Revision`. **Si falta, el PHP nou no està operatiu** i no s'ha de seguir depurant sobre aquesta versió del codi.
4. Si encara hi ha `409` amb la revisió nova, copiar únicament el valor de `X-Prisma-Billing-Trace`. Buscar al log la mateixa referència en una línia `UC014_BILLING_409`.
5. Interpretació: `AUTHORIZE_CHECKOUT` = token/IDPAG o comprovació prèvia; `CHECKOUT_DATABASE_RECHECK` = matrícula, descompte o import consultat a WEB; `ENROLLMENT_READ/FETCH` = accés/lectura matrícula; `BEGIN_BILLING_SESSION` = pagador declarat o sessió fiscal; `REVIEW_SESSION/EDIT_SESSION` = CSRF/nonce o dades del formulari; `APPROVED_CONTEXT` = contracte comercial/acció de pàgina. El `reason` determina el següent diagnòstic, no permet saltar cap guard.

## Proves i estat

- Contracte estàtic `web/tests/uc014_billing_409_trace_contract_test.cjs`: còpia privada idèntica, stages fixos, capçalera de revisió i de trace, cap registre de dades sensibles ni canvi dels guards.
- **PENDENT EXECUCIÓ NÀTIVA:** Node/PHP, `php -l`, HTTP real, MySQL i PAY-DEV. No marcar una suite com PASS només perquè el test existeix.
- **Documentat/codi:** en branca de PR. **Provat al hosting/desplegat:** no. **GO de pagaments:** no acreditat.

Fonts de governança: DEC-UC014-REVIEW-2026-11-09-01, DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01. Aquesta instrumentació no modifica la regla fiscal ni el flux d'autorització; el diagnòstic no substitueix les proves de pagament.
