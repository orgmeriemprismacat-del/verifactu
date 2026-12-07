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

## Auditoria ampliada PACK/GRUP (revisió posterior del 14/11/2026)

Després de revisar la ruta privada i l'AJAX s'han detectat errors **addicionals de codi**, independents de la consulta SEO:

1. **Identificador equivocat a la confirmació PACK:** el productor `web/public/ajax/enviarInscripcioPack.php` fa `PackConfirmationToken::encode($idInserit, $keyEncr)`, on `$idInserit` és l'ID d'inscripció. El consumidor `ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php` passava directament el valor descodificat al constructor `PagamentGrupAutomatic($idPag)`. Això podia fallar o seleccionar l'`IDPAG` d'una altra inscripció si coincidien números independents. **Canvi candidat:** validar el token V2 i consultar **una única** inscripció activa de tipus `P` per la seva `ID`, recuperant `IDPAG` abans d'instanciar el lector. Si no hi ha fila, no es mostra contingut econòmic.
2. **Error PHP a la via de recuperació:** `$stmt->num_rows()` era una crida invàlida, ja que MySQLi exposa `num_rows` com a propietat. S'elimina el camí de recuperació ambigu substituint-lo per la resolució directa i estricta `ID → IDPAG`.
3. **Clau històrica ambigua a PACK:** a diferència del lector GRUP, la confirmació PACK acceptava el primer `params.keyEncriptar` disponible i amagava l'absència/ambigüitat com a token incorrecte. Ara exigeix exactament una fila activa (`LIMIT 2` per detectar solapaments) i classifica la incidència de configuració com a HTTP 503 sense mostrar dades privades.
4. **Errors silenciats i emissió de correus en denegacions:** la resposta del lector PACK podia ser HTTP 200 buit o invocar `missatgeError` (que crea un correu de suport). El nou consumidor retorna 400/404/503 i un missatge neutre; registra només un marcador tècnic sense token. El JavaScript de confirmació té `error:` i mostra un avís en lloc de deixar l'HTML buit.
5. **JavaScript legacy residual:** el pagament GRUP copiava inútilment el HASH complet de la ruta a una variable global i netejava el missatge d'error del DNI en validar l'import. S'elimina la còpia redundant i es neteja només l'error de l'import. La confirmació PACK deixa d'escriure el DNI al `console`. No es modifiquen les comprovacions de cobrament del servidor.

### Fitxers extra de la correcció

- `web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php` i la mateixa ruta sota `sif/private/checkout-release/`.
- `web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js` i `web/public/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js`, més els dos miralls privats PAY.
- Les dues pàgines PHP ja modificades ara tenen un **paràmetre `ver` nou** al fitxer JS corresponent, per invalidar la memòria cau antiga sense crear cap URL de pagament nova.
- El manifest privat ha de mantenir els hashes **actualitzats només de les cinc entrades afectades**: 2 PHP de pàgina, 1 AJAX, 2 JS (cinc entrades) i qualsevol altre recurs explícitament canviat. La resta del manifest no queda revalidada.
- Prova addicional: `php sif/tests/run-pay-grup-pack-audit-no-db.php`, junt amb `php sif/tests/run-pay-original-hash-routes-no-db.php` i `node --check` dels dos JS.

**FTP PAY-DEV addicional (sota l'actual directori privat `htdocs/private/checkout-release/`):** publicar `ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php`, `js1619773569/mostrarPagamentGrupAutomatic.min.js` i `js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js` amb els seus paths relatius. No copiar tot el repositori ni actualitzar dependències de pagament no revisades.

**Controls previs a l'acceptació:** provar amb token PACK vàlid (ID diferent de l'IDPAG), token alterat, inscripció anul·lada, `params.keyEncriptar` inexistent/duplicat, SQL indisponible i recàrrega de la pàgina. El cas d'identificadors coincidents s'ha de provar també amb dos registres sintètics independents: cap ID de PACK no pot obrir l'IDPAG aliè. Aquestes proves amb MySQL8 i HTTP al hosting segueixen **pendents**; les verificacions estàtiques no equivalen a un servei operatiu.
