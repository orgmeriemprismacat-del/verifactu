# PAY-DEV · «El servei de pagament no està disponible temporalment» a PACK / pagaments

**Data:** 2026-11-04 · incidència reportada després d'una inscripció PACK `IDPAG=2000001` feta a WEB-DEV.
**Estat:** diagnòstic de fonts preparat, ruta del servidor encara sense verificar via HTTP/FTP; NO-GO d'activar cobrament.

## No és una manca de hash a la URL
- El formulari WEB de PACK fa `POST /packs/confirmacio/` amb `confirmationToken` de format `v2.`.
- `web/public/pagina_confirmacio_grup_automatic.php` consumeix el token, el desa en cookie HttpOnly i respon `303 /packs/confirmacio/`; la URL pública ha de quedar neta.
- L'enllaç d'email a `/pagaments/#...` és un **altre bearer d'accés**, que `pay-browser-privacy.js` transfereix amb POST/cookie. El fragment no s'envia en la petició GET inicial. No enganxar o registrar tokens en incidències.
- Restaurar tokens al path no corregeix l'error i empitjora la privadesa. Tampoc repetir `enviarInscripcioPack.php` (reusaria o complicaria l'evidència UC107).

## D'on surt exactament el missatge
`sif/public/pay-web.php` comprova la ruta privada **abans** de servir qualsevol pàgina. Les condicions són:
- **HTTP 503 / PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY**: `SIF_PAY_WEB_ROOT` no configurat, directori no existent/no accessible, igual a `public/` o dins `public/`.
- **HTTP 503 / PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY**: `realpath($root . '/' . $route['file'])` no troba un fitxer segur dins l'arbre privat.
- **HTTP 500 / PAY checkout failure: <class>**: el `require` del PHP privat falla durant l'execució. El log classifica sense PII ni tokens, però per l'error exacte cal revisar al log el context del procés PHP.

## Verificació amb FTP/FileZilla (sense SSH)
1. A PAY-DEV, comprovar que continua el DocumentRoot `htdocs/public/` i que existeixen `htdocs/public/pay-web.php` i les regles públiques actuals.
2. Revisar **privadament** on s'està configurant `SIF_PAY_WEB_ROOT` (`htdocs/private/config/runtime-secrets.ini` o variable del procés PHP). No compartir, versionar ni publicar el fitxer de secrets. El valor ha d'apuntar a la carpeta real del paquet privat de checkout **fora de `public/`**. La plantilla de GitHub posa com a exemple `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/checkout-release`, però cal adaptar-lo al destí real del hosting, sense copiar-lo cegament.
3. Validar, a la carpeta que apunta `SIF_PAY_WEB_ROOT`, la presència de `pagina_confirmacio_grup_automatic.php` i `pagina_pagament_grup_automatic.php`, més les dependències d'`inc/` i les classes que aquestes pàgines inclouen. No pujar tota la WEB com a segon DocumentRoot.
4. Si falta codi, regenerar o reconstruir **només** el release WEB→PAY segons `sif/scripts/build-pay-dev-overlay.cjs --web-public-layout` i el manifest existent. Transferir els fitxers coherents amb les dependències identificades; no copiar secrets ni el repository complet.
5. Si els dos fitxers hi són i l'error és 500, revisar `PAY checkout failure` als logs PHP per detectar error d'include, loader, incompatibilitat runtime o BD. No canviar flags Redsys ni activar TPV per tractar un error de fitxer.
6. Fer la prova de només lectura amb `GET /pagaments/` sense cap fragment/token i comprovar l'estat HTTP; després provar la confirmació existent amb la seva capacitat original sense tornar a fer cap alta.

## Evidència i límits
La coincidència de missatge per les dues rutes suggereix **problema compartit de runtime privat** però no prova un únic fitxer concret sense `HTTP 503/500` ni el log. La correcció d'aquest repositori només afegeix marcadors d'error segurs al router; **no canvia la configuració real, no fa FTP i no resol la ruta al hosting automàticament**. Cap base de dades, factura ni cobrament modificat.
