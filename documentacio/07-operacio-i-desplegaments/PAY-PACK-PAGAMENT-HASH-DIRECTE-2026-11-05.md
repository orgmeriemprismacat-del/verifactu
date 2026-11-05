# WEB/PAY · enllaços originals amb HASH dins la ruta — 05/11/2026

**Decisió expressa de la responsable:** el HASH no va en cap fragment `#`, sinó immediatament després del prefix de la ruta, tal com estava a `original/web`:

```text
https://pay-dev.prisma.cat/packs/confirmacio/HASH
https://pay-dev.prisma.cat/pagaments/HASH
```

## Evidència exacta d'original/web

- `original/web/js1619773569/mostrarInscripcioPack.min.js`: construeix `urlConf = ".../packs/confirmacio/"`, hi concatena `msg.trim()` i fa `window.location.replace(urlConf)`.
- `original/web/ajax/enviarInscripcioPack.php`: genera `$urlIdPag = ".../pagaments/" . $hashIdPag`; el hash del correu cobreix l'IDPAG.
- `original/web/js1619773569/mostrarPagamentGrupAutomatic.min.js`: recupera el HASH de la resta de la ruta, incloent les barres que hi pugui haver dins del Base64 V1.
- El lector PAY actual conserva la comprovació MAC i el mapatge d'IDPAG: no reutilitzar el desxifrat manual llegat sense les garanties afegides després.

## Flux de la correcció

1. El client WEB després de l'alta PACK (PR #1557) navegarà a `/packs/confirmacio/ENCODED_V2_HASH`. El token actual `v2.` és URL-safe i identifica la fila inicial d'inscripció.
2. La pàgina PAY `pagina_confirmacio_grup_automatic.php` valida el format `v2.` del sufix, el posa en una cookie privada de consulta i **no el fa desaparèixer amb una redirecció**. El seu AJAX verifica MAC/TTL i resol la matrícula per continuar al PACK/IDPAG existent.
3. El correu WEB PACK (PR #1563) torna a generar `/pagaments/HASH` sense `#`. Amb el cutover gp2 OFF es conserva el Base64 V1 històric, incloent `+`, `/`, `=`; el router aprovat recupera el sufix complet després del prefix i preserva aquest format. Si s'activa gp2, es conserva el token URL-safe amb caducitat.
4. El gateway PAY `PayBrowserPrivacy::exchange` reconeix el GET `/pagaments/HASH`, verifica forma i longitud, guarda el bearer en cookie per a l'AJAX PAY i injecta només una referència opaca `view` en el renderitzat PHP. **No fa el 303 que retirava el HASH de la barra**, ni inclou el bearer al paràmetre AJAX. El client demana `ajax/mostrar_pagina_pagament_grup_automatic.php?view=<selector>`, no `?keyEncr=HASH`.
5. La lectura posterior `PayBrowserAccess::token()` continua validant cookie `Secure/HttpOnly/SameSite=Strict` i `LegacyPaymentToken::decode` / `GroupedPaymentAccessToken::decode` valida abans de consultar la matrícula/pagament vigent.
6. Això **no crea inscripció, IDPAG, intent Redsys ni factura** al simple accés a l'enllaç.

## Límits reals (no ampliar sense decisió)

- El token de confirmació `PackConfirmationToken::TTL_SECONDS` continua caducant en 24 hores; el format URL directe no suposa vigència indefinida. El pagament posterior usa l'enllaç separat d'IDPAG.
- El V1 de pagament històric funciona mentre `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED` estigui desactivat. Quan s'activi, el lector exigeix compatibilitat/allowlist; gp2 només admet fins a 30 dies. Cal preveure regeneració de links legítims per a deutes pendents si es migra el format.
- **Risc inherent acceptat al format original:** el bearer dins del path es transmet als servidors i pot quedar en access logs, reverse proxies, historial del navegador o còpies d'enllaços. Manteniu HTTPS, `Cache-Control:no-store`, `Referrer-Policy:no-referrer`, `X-Robots-Tag:noindex`, sense analítica de URL; no compartir el HASH real en incidències, logs applicatius o captures. S'ha d'avaluar sanejament d'access logs a Apache/hosting.
- Els tokens V1 de base64 contenen barres `/` que Apache pot tractar com a subrutes; el router actual extreu el sufix sencer, però cal verificar una prova real de URL V1 amb `+`, `/` i `=` al hosting. No fer `rawurlencode` de la barra com a `%2F` sense validar abans `AllowEncodedSlashes`.
- La incidència «El servei de pagament no està disponible temporalment» pot persistir si `SIF_PAY_WEB_ROOT` o el release privat de PAY són incorrectes (#1564). **Aquesta PR no corregeix credencials ni fitxers absents de PAY.**

## Publicació i QA (pendent)

- Cal coordinar la PR de client WEB PACK (#1557), el mailer WEB (#1563) i la PR PAY de paths.
- Test sense DB preparat `sif/tests/run-pay-original-hash-routes-no-db.php`; unit `PayWebRouterTest` actualitzat amb V1 que conté `+`, `/` i `=` i v2.
- QA navegador PAY-DEV: obrir directament `/packs/confirmacio/v2...` i `/pagaments/V1...`; verificar que la URL roman íntegra, el lector AJAX recupera la matrícula existent, no crea un nou IDPAG i que cookies i referer no filtren capacitats en llocs tercers. Observar HTTP 503/500 amb logs sense secrets si el runtime no és accessible.
- No s'han aplicat aquestes branques a `main`, PAY-DEV, WEB-DEV o BD; no s'han fet proves Redsys, PHP/MySQL natives ni integració HTTP.
