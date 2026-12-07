# PAY-DEV · UC014: la pàgina segueix amb la plantilla antiga després d'actualitzar

**Incidència observada el 16/11/2026:** un CURS amb pagament fraccionat continua mostrant «Preu: 80.00 euros» i la llista «Pagat / Pendent» en comptes de les tres columnes amb barra de progrés, tot i que la PR #1809 està fusionada a `main` i la responsable comunica haver actualitzat els fitxers.

## Diagnòstic verificat del repositori

- L'HTML de la captura **prové de la plantilla PHP antiga**, no de la nova: la versió correcta inclou `prisma-installment-summary` i `prisma-installment-figures`. Una simple recàrrega del CSS no pot transformar una llista HTML vella en la nova secció.
- `sif/public/pay-web.php` no executa la carpeta `web/app/` desplegada en un altre host; executa `SIF_PAY_WEB_ROOT` (un directori privat, fora de `htdocs/public/`). La classe `PagamentCursAutomatic` i `Template.php` carreguen des d'allà `templates/vistes/paginaPagaments/curs.php`.
- El JS de la pàgina PAY es serveix sota la mateixa ruta privada a través del router PAY. En canvi el CSS `pagamentInscripcio.min.css` de la pàgina s'enllaça a **`web-dev.prisma.cat`** via `PrismaPayUrls::webBase()`.
- La còpia del repositori **és correcta en ambdós llocs** però això no demostra quins bytes hi ha al hosting. No hem tingut FTP, HTTP verificable, ni accés als fitxers físics de Comvive en aquesta revisió.

## Fitxers físics a publicar conjuntament

El projecte usa `htdocs/public/` com a DocumentRoot del WEB i del PAY. El paquet selectiu revisat manté els camins complets per evitar confusions.

| Funció | WEB-DEV (relatiu a `htdocs/`) | PAY-DEV (relatiu a `htdocs/`) |
|---|---|---|
| Renderer del curs | `app/PagamentCursAutomatic.php` | `private/checkout-release/PagamentCursAutomatic.php` |
| Vista amb preu/pagat/pendent | `app/templates/vistes/paginaPagaments/curs.php` | `private/checkout-release/templates/vistes/paginaPagaments/curs.php` |
| AJAX que retorna la vista | `public/ajax/mostrar_pagina_pagament_automatic.php` | `private/checkout-release/ajax/mostrar_pagina_pagament_automatic.php` |
| Pàgina que enllaça CSS i JS | `public/pagina_pagament_automatic.php` | `private/checkout-release/pagina_pagament_automatic.php` |
| JS (OTP, imports ràpids) | `public/js1619773569/mostrarPagamentAutomatic.min.js` | `private/checkout-release/js1619773569/mostrarPagamentAutomatic.min.js` |
| CSS visible a la pantalla PAY | `public/css1619773569/pagamentInscripcio.min.css` | `private/checkout-release/css1619773569/pagamentInscripcio.min.css` |

`private/checkout-release/release-manifest.json` a PAY també s'actualitza per als fitxers revisats. **No copiar** `Template.php` en aquest desplegament: ja apunta a la vista correcta i les versions WEB/PAY inclouen altres diferències legítimes.

Per generar un paquet selectiu, sense credencials ni dades:

```bash
node sif/scripts/build-uc014-payment-ui-dual-ftp.cjs /ruta/nova/uc014-dual-ftp
node web/tests/uc014_payment_summary_ui_no_db.cjs
```

El paquet inclou dos arbres de fitxers i un inventari de SHA-256. **No executa FTP**. Cal una còpia de seguretat i pujada selectiva amb FileZilla al hosting corresponent.

## Com detectar exactament què està desfasat

1. Obrir la pàgina de pagament d'una matrícula de prova sense iniciar cap cobrament.
2. A DevTools → Network → `ajax/mostrar_pagina_pagament_automatic.php?view=...` (GET), mirar els **Response Headers**. La nova versió respon `X-Prisma-Course-Payment-UI: uc014-20261116e`. No copiar el token ni el `view` en incidències públiques.
3. Si respon `legacy-template`, el controlador AJAX actual detecta que el HTML generat no és la plantilla nova. Comprovar la classe, `Template.php` i la ruta real `SIF_PAY_WEB_ROOT/templates/vistes/paginaPagaments/curs.php`. El renderer actual també registra `UC014_PAYMENT_UI_TEMPLATE_MISMATCH` en DEV si la plantilla és antiga.
4. Si **no apareix la capçalera** en una resposta CURS 200, s'està executant un AJAX anterior al marcador o un arbre de checkout diferent. Revisar el directori real de `SIF_PAY_WEB_ROOT` al runtime PAY-DEV i els bytes del controlador privat.
5. Si la capçalera és `uc014-20261116e`, el HTML de la resposta ha d'incloure `data-prisma-payment-ui='uc014-20261116e'` i `prisma-installment-figures`. Si això és correcte però no hi ha estil, inspeccionar els CSS des de **WEB-DEV**, la CSP i la versió `?ver=...uc014-ui-20261116e`.
6. Si els fitxers remots són exactes però la resposta encara és antiga, comprovar OPcache del procés PHP de PAY i la resolució de `SIF_PAY_WEB_ROOT`; invalidar la cache de fitxers afectats de forma controlada, sense reiniciar ni alterar serveis de cobrament.
7. Provar les dues modalitats (complet i fraccionat), els límits d'import i les transicions OTP sense repetir cobraments ni disparar workers.

Aquesta revisió **no modifica tarifes, base de dades, Redsys, AEAT, SMTP, cookies ni flags**. No publica a PRE ni a PROD. La fusió de codi, la publicació FTP i la verificació visual són fites diferents.

## Actualització 16/11/2026 — UX del formulari fraccionat

Amb la revisió `uc014-20261116e`, el formulari «Quantitat que vull pagar ara» comparteix una columna de fins a 720 px amb l'OTP. L'error `import_erroni` apareix al flux sota l'input; el camp `#importPagare` queda identificat amb label visible, ajuda i `aria-invalid`. Els imports ràpids passen a 10 €, 20 €, 40 € i tot el pendent, filtrats per saldo sense duplicitats. El camp segueix editable i el pas fiscal/Redsys i l'OTP no es modifiquen.

Aquesta actualització exigeix publicar conjuntament els fitxers PHP, plantilla, AJAX, HTML, JS i CSS de **WEB-DEV i PAY-DEV**, i el manifest privat revisat. Comprovar en Network `X-Prisma-Course-Payment-UI: uc014-20261116e`; si falta, no es pot atribuir el problema només al CSS. Provar pantalla ampla, mòbil, missatge d'error, selecció ràpida i OTP sense crear un cobrament addicional.

## Actualització 16/11/2026 — amplada comuna i transferència visible

Revisió `uc014-20261116e`: tota la pàgina CURS es limita a 940 px centrats (`prisma-course-payment-page`), incloent-hi resum, targeta i OTP. El CSS original de l'import continua vigent i els botons ràpids són 10/20/40/total. Si el backend **ja** permet la transferència, la vista inclou un enllaç fins al bloc bancari i aquest té la mateixa amplada; si la modalitat no és elegible, s'ofereix un avís de consulta amb Secretaria. **No canviar els flags ni el guard `VALID_DESC/TIPUS_DESC/fracc`** per fer-la aparèixer, ni crear pagaments bancaris manuals de prova.

Verificar el GET AJAX de PAY-DEV, capçalera `X-Prisma-Course-Payment-UI: uc014-20261116e`, CSS amb `?ver=...uc014-ui-20261116e`, prova d'una matrícula que permet transferència i una que no, mòbil i escriptori. Sense FTP efectiu i dades de matrícula, el motiu concret d'una transferència absent no queda acreditat.

## Rectificació visual 16/11/2026 — revisió uc014-20261116e

La limitació de 940 px introduïda al checkout CURS es retira: contenidor de fins a 1140 px (Bootstrap PrisMa) i adaptació mòbil. El resum incorpora l'accent blau corporatiu. Se suprimeix l'enllaç/paràgraf injectat sota «Pagament amb targeta» i l'avís nou de transferència no disponible. Quan és elegible, la transferència conserva el seu bloc bancari independent i les instruccions existents. Sense canvis a VALID_DESC/TIPUS_DESC/fraccionament, Redsys o SIF. Publicar conjuntament WEB-DEV i PAY-DEV i comprovar la capçalera uc014-20261116e; fusionar a GitHub no equival a executar FTP.

## Rectificació aprovada per la responsable — revisió `uc014-20261116f`

La recuperació parcial d'amplada de la PR #1857 es reconcilia amb la instrucció expressa de tornar a l'estètica anterior a #1849: es retira tot el wrapper de 940/1140 px, la targeta blanca bancària i el vincle dins de «Pagament amb targeta». Es conserven el resum econòmic Preu/Pagat/Pendent i el formulari d'import fraccionat amb 10/20/40/total, error sota el camp i codi d'accés.

Per al CURS ordinari amb descompte validat (`VALID_DESC==1`) i saldo pendent, el bloc d'IBAN i concepte torna a ser disponible **tant amb pagament complet com fraccionat**, inclòs `TIPUS_DESC==1`. El text bancari del CURS mostra `[CODI]-[MES] + el número del teu NIF/NIE/Passaport` igual que el correu. No s'alteren els conceptes PACK amb `ID_PACK` ni GRUP. `JASOM` manté el flux propi, i cap ingrés es considera cobrat abans de la verificació i conciliació.

Per publicar `uc014-20261116f` cal pujar els **set** fitxers lògics WEB/PAY previstos per `sif/scripts/build-uc014-payment-ui-dual-ftp.cjs`, inclosa la plantilla `textManeresPagarVersioWebTransferencia.php` en els dos servidors, i el `release-manifest.json` privat. El GET de la vista ha de respondre `X-Prisma-Course-Payment-UI: uc014-20261116f` i les versions CSS/JS ser `uc014-ui-20261116f`. Les referències a `d` i `e` en apartats anteriors són històriques.

QA sense cobrar: matrícula completa i fraccionada validada (`TIPUS_DESC=1` inclòs), no validada i JASOM; llegibilitat de comptes i NIF, comparació visual d'escriptori/mòbil i verificació de JS/OTP. GitHub no actualitza el FTP de Comvive ni certifica un pagament bancari.
