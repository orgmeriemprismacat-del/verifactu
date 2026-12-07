# WEB-DEV · Fitxa de curs: títol mòbil, barra accessible i vídeo diferit — 03/11/2026

## Objectiu, autorització i límit

La responsable aprova reduir la mida del títol i «Curs en línia» al mòbil i
carregar el reproductor de YouTube només en clicar. Expressa reserves a
compactar la barra fixa per no perdre accessibilitat: **no es canvien
amplades, alçades, mida del text ni zones tàctils dels quatre botons**.

Decisió: [DEC-WEB-CURS-MOBIL-UX-2026-11-03-02](../../00-control/01-governanca/DEC-WEB-CURS-MOBIL-UX-2026-11-03-02.md).
Es manté vigent [vídeo primer al mòbil / imatge si no hi ha vídeo](../../00-control/01-governanca/DEC-WEB-VIDEO-MOBIL-2026-11-03-01.md),
validat a la PR #1484. No modifica el comportament de PACK/TASTET, PAY o SIF.

## Implementació

- `info.min.css`: per sota de 576px, títol `clamp(1.65rem,6.5vw,1.85rem)`,
  «Curs en línia» 1.125rem, separació entre atributs/etiquetes, sense reduir
  el text dels perfils/acreditacions. Al mòbil, el contenidor afegeix
  `padding-bottom:calc(6.5rem + env(safe-area-inset-bottom,0px))`
  per deixar passar la barra fixa **sense alterar-la**. Resta del CSS original preservada.
- `Info.php`: a la fitxa de curs, el mètode `Video::mostrarVideoInfo()`
  rep el tercer argument `true` per activar el vídeo diferit tant a la
  portada del mòbil com a «Descripció» d'escriptori.
- `Video.php`: amb diferiment activat, emet una imatge de caràtula local,
  un botó amb etiqueta accessible i atributs `data-prisma-lazy-video`,
  `data-youtube-id` (validat com a ID YouTube de 11 caràcters),
  **sense iframe HTML ni URL de vídeo carregada**. Quan manca tota portada
  local, dibuixa una pantalla de reserva local, sense petició `ytimg`.
  Amb el tercer argument omès, el comportament original de PACK es conserva.
- `prisma-course-lazy-video.js`: un delegat de clic per HTML afegit
  asíncronament per l'AJAX. El primer clic a caràtula/botó genera un iframe
  amb `www.youtube-nocookie.com/embed/`, `autoplay=1` i permisos mínims.
  Enter/Espai activen el botó natiu. Un segon clic no en crea duplicats.
  `PrismaCourseVideo.stopAll()` elimina els iframes creats i restaura la
  caràtula en canviar de pestanya o obrir el modal de tastet.
- `mostrarCurs.min.js`: conserva l'antic controlador dels consumidors
  amb iframe inicial, però ignora els reproductors marcats com a diferits
  i tolera que no hi hagi iframe.
- `mostrarCursPostLoad.min.js`: `pauseVideo()` ja no assumeix que
  `#video-presentacio iframe` existeix; només tracta els elements carregats.
- `pagina_curs.php`: carrega el nou JS defer i invalida cau
  (`info.min.css?ver=8.7`, `mostrarCurs.min.js?ver=9.1`,
  `mostrarCursPostLoad.min.js?ver=web-course-lazy-20261103`).

## Fitxers a pujar per FTP

DocumentRoot del servidor: `htdocs/public/`.

| Origen GitHub `main` | Destí WEB-DEV |
| --- | --- |
| `web/app/Info.php` | `htdocs/app/Info.php` |
| `web/app/Video.php` | `htdocs/app/Video.php` |
| `web/public/css1619773569/info.min.css` | `htdocs/public/css1619773569/info.min.css` |
| `web/public/js1619773569/prisma-course-lazy-video.js` | `htdocs/public/js1619773569/prisma-course-lazy-video.js` |
| `web/public/js1619773569/mostrarCurs.min.js` | `htdocs/public/js1619773569/mostrarCurs.min.js` |
| `web/public/js1619773569/mostrarCursPostLoad.min.js` | `htdocs/public/js1619773569/mostrarCursPostLoad.min.js` |
| `web/public/pagina_curs.php` | `htdocs/public/pagina_curs.php` |

Cap SQL. No publicar `web/tests/`, `documentacio/` ni fitxers de governança.
Si el fitxer JS nou respon HTTP 404 al servidor, el botó diferit no
pot reproduir: revisar la pujada completa, no activar iframe immediat.

## Proves locals i estat

Ordre per executar en un checkout complet amb PHP 8.4 i Node:

```bash
php -l web/app/Info.php
php -l web/app/Video.php
php web/tests/public_course_cover_mobile_no_db_test.php
node --check web/public/js1619773569/prisma-course-lazy-video.js
node --check web/public/js1619773569/mostrarCurs.min.js
node --check web/public/js1619773569/mostrarCursPostLoad.min.js
node web/tests/public_course_lazy_video_no_db.cjs
```

Evidència d'aquesta revisió: 19 comprovacions d'execució de JavaScript
amb el codi llegit de la branca (inicialització, cap iframe abans de Play,
clic únic, host no-cookie, focus, aturada, reproducció repetida,
validació de l'ID i compatibilitat de la resta del codi): sense fallades.
En una pàgina de prova aïllada amb Chromium a 375px: no hi ha iframe inicial;
el clic en crea un; la funció d'aturada l'elimina; el botó amb Enter
en torna a crear un. **No s'ha executat el PHP de l'aplicació completa ni
un test HTTP del servidor.** La pàgina aïllada no acredita la maqueta
integrada amb dades reals, assets, header ni CSS de producció.

## QA manual pendent al servidor

1. Amb emulació de mòbil i agent d'usuari mòbil (320, 375, 430px),
   carregar `/cursos/diversitat-linguistica-aula-adquisicio-catala-castella`.
   El vídeo amb caràtula continua per damunt del títol.
2. Inspectar el DOM: **zero iframes YouTube abans del clic**. A Network,
   cap petició `youtube(-nocookie).com` ni `ytimg.com` abans de la
   interacció per aquesta fitxa.
3. Clicar Play (i també Enter sobre el botó): apareix un sol iframe,
   URL nocookie, vídeo reproduïble. Segon clic no duplica l'iframe.
4. Canviar de pestanya o obrir un tastet: s'atura el vídeo i torna
   la caràtula, sense excepcions JS.
5. Comparar llegibilitat del H1 i «Curs en línia» i etiquetes
   d'acreditació al mòbil; comprovar que res no es retalla.
6. Fer scroll fins al darrer acordió: la barra inferior no tapa les
   últimes línies; controls i zones tàctils iguals que abans.
7. Amb curs sense vídeo: es mostra la imatge normal. En escriptori,
   es mantenen títol/banner i vídeo diferit dins «Descripció».
8. Comprovar pack i tastet originals: no s'ha modificat el seu player.
9. Comprovar Network/Console (404 d'assets, CSP, permisos d'iframe i errors)
   abans de marcar la versió com a verificada.
10. Si falta caràtula, inspeccionar `videos.CARATULA`,
    `imatges.URL`, `informacio.ID_IMG_LARGE` i arxiu local real; sense
    redirigir recursos WEB-DEV a WWW.

**Estat:** DOCUMENTAT i IMPLEMENTAT a la branca GitHub;
prova JS aïllada efectuada; PHP complet, E2E amb el servei, verificació
d'accessibilitat a dispositius reals, FTP i DESPLEGAT: PENDENTS.
