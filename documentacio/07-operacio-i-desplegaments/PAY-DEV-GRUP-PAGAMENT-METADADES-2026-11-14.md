# PAY-DEV · /pagaments/ i /packs/confirmacio/: HTML privat sense consulta SEO (14/11/2026)

## Símptoma i diagnòstic de codi

Una URL original `/pagaments/<token-opac>` del checkout GRUP mostra «El servei de pagament no està disponible temporalment.» en comptes de renderitzar la pàgina. La ruta `pagaments` de `sif/config/pay-web-routes.php` obre `pagina_pagament_grup_automatic.php` mitjançant `sif/public/pay-web.php`. El mateix patró de dependència existeix per a `/packs/confirmacio/<token>`.

Les dues pàgines incloïen `inc/buscarMetaTags.php`. Aquest fitxer fa `SELECT ID FROM amigable WHERE URL = <ruta HTTP completa>` i tot seguit consulta `head` amb el resultat. Una URL amb token no és una URL del CMS: si `amigable` no retorna cap fila, la construcció de la segona consulta pot produir SQL amb `ID_URL` buit. Aquest és un defecte de codi confirmat, **no** una traça de Redsys. No s'ha pogut llegir el log de Comvive, de manera que **no s'afirma que sigui l'única causa** de l'error de l'entorn.

## Correcció estrictament de presentació

- `web/public/pagina_pagament_grup_automatic.php` i `sif/private/checkout-release/pagina_pagament_grup_automatic.php`: capçalera estàtica («Pagament de grup · PrisMa»), `robots=noindex,nofollow,noarchive` i `referrer=no-referrer`.
- `web/public/pagina_confirmacio_grup_automatic.php` i la seva còpia privada PAY: títol estàtic de confirmació i política de referència, conservant la política `noindex` existent.
- `sif/private/checkout-release/release-manifest.json`: actualitzar **només** els SHA-256 de les dues pàgines privades canviades. Els altres registres del manifest no queden certificats.
- Prova offline `php sif/tests/run-pay-original-hash-routes-no-db.php`: comprovar que les URL originals conserven l'encaminament, que les dues parelles de fitxers WEB/PAY són iguals i que no es consulta `buscarMetaTags.php` des d'aquestes pàgines.

**No canvien** el HASH d'enllaç, les cookies per vista, `PayBrowserPrivacy`, l'endpoint AJAX, les comprovacions d'identitat i import, el procés Redsys/SIF, els callbacks, les cues, la facturació o els workers. No s'inclouen dades fiscals ni tokens a les metadades.

## Publicació FTP i verificació

A PAY-DEV pla, amb DocumentRoot `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public/` i checkout privat configurat per `SIF_PAY_WEB_ROOT`, copiar **les dues pàgines revisades** del repositori `sif/private/checkout-release/` a:

- `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/checkout-release/pagina_pagament_grup_automatic.php`
- `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/checkout-release/pagina_confirmacio_grup_automatic.php`

Les fonts homòlogues `web/public/` són per al paquet WEB-DEV. El manifest privat actualitzat és només inventari si la publicació del checkout l'utilitza; no substituir tot el directori ni el fitxer de secrets. **No canviar cap URL pública, DocumentRoot ni `SIF_PAY_WEB_ROOT` sense evidència de la ruta real.**

1. Fer `php -l` sobre les dues pàgines i executar `php sif/tests/run-pay-original-hash-routes-no-db.php` en un checkout local complet; són proves de codi, no cobraments.
2. Confirmar via FTP que els dos fitxers privats existeixen al directori efectiu de `SIF_PAY_WEB_ROOT`, i que `inc/PrismaPayUrls.php` i les dependències requerides també hi són.
3. Obrir un enllaç GRUP original existent. L'HTML inicial ha d'incloure el títol estàtic sense executar consultes SQL de metadades. L'AJAX encara ha de validar el token i l'estat econòmic; no acceptar una pàgina HTML com a confirmació de cobrament.
4. Si persisteix el missatge genèric, distingir-lo amb el **codi HTTP i els errors PHP/Apache** de l'hora de la petició, sense copiar l'URL/token al log:
   - `503` i `PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY`: comprovar `SIF_PAY_WEB_ROOT` i permisos del directori privat.
   - `503` i `PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY file=pagina_pagament_grup_automatic.php`: manca o no és llegible el fitxer desplegat.
   - `500` i `PAY checkout failure ... file=pagina_pagament_grup_automatic.php`: revisar classe de l'excepció i raó **sense dades personals** (p. ex., SQL/configuració WEB).
   - Si la capçalera ja es carrega però l'AJAX falla, comprovar l'endpoint `/ajax/mostrar_pagina_pagament_grup_automatic.php`, l'estat `params.keyEncriptar` i els permisos de lectura a `web_dev`, sense crear pagaments ni manipular tokens.
5. No repetir cap cobrament real per validar aquesta correcció de presentació. Validar separadament amb dades de prova autoritzades i sense fer servir l'entorn de producció de Redsys a DEV.

## Estats i límits

- **DOCUMENTAT / CODI EN BRANCA:** correcció localitzada i aïllada.
- **PROVES:** regressió offline afegida; no es declara executada cap suite completa en aquesta feina.
- **VERIFICAT EN HOSTING / DESPLEGAT:** pendent d'FTP, comprovació d'errors i prova HTTP real.
- **Aprovacions fiscals:** cap canvi fiscal.
