# WEB-DEV · Portada de la fitxa de curs al mòbil — 02/11/2026

> **RECTIFICAT EL 03/11/2026.** Aquest document conserva el diagnòstic
> i el canvi de la PR #1475 com a històric, però **la prioritat portada >
> vídeo era incorrecta**. La responsable ha confirmat el comportament
> original: a la fitxa mòbil, **vídeo a dalt si existeix, imatge del curs
> només si no hi ha vídeo**. La caràtula visible correspon al vídeo.
> L'estat vigent i la nova verificació consten a
> [WEB-DEV-VIDEO-PORTADA-MOBIL-2026-11-03.md](WEB-DEV-VIDEO-PORTADA-MOBIL-2026-11-03.md).
> No utilitzar els passos d'acceptació d'aquesta versió per al codi actual.

## Incidència i causa

URL de referència:
`https://web-dev.prisma.cat/cursos/diversitat-linguistica-aula-adquisicio-catala-castella`.

A `web/app/Info.php::mostrarImgLargeInfo()`, el codi heretat mostrava
`Video::mostrarVideo()` **en lloc de** `ID_IMG_LARGE` quan el dispositiu
era `mobil` i `informacio.ID_VIDEO` no era nul. El vídeo de YouTube
substituïa així la portada de la fitxa.

A més, el `<picture>` construïa rutes `-400`, `-700` i `-750`
sense comprovar que existissin; en particular,
`web/public/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella`
només disposa dels originals `.jpg` i `.webp` al repositori. Un
`<source>` que respon 404 no cau automàticament al `<img>` original.

## Comportament corregit

- La portada real `ID_IMG_LARGE` es mostra a dalt tant a escriptori
  com a mòbil, independentment de si hi ha vídeo.
- S'utilitza `imatges.URL` existent (amb `VERSIO` per invalidar memòria
  cau), sense inventar variants d'imatge; `alt` i URL s'escapen com a
  atributs HTML. Es manté `info-banner` i la regla CSS existent.
- Al mòbil, el vídeo de presentació continua disponible dins de
  **Descripció**, en lloc de substituir la imatge de capçalera.
- Si una fitxa antiga té vídeo però no `ID_IMG_LARGE`, es conserva el
  reproductor com a alternativa al mòbil; no es duplica dins l'acordió.
- Cap canvi a la contractació, fiscalitat, SIF/PAY, contingut migrat
  ni dades de producció; `original/web/` roman immutable.

## Fitxers i FTP

| Origen Git | Destí WEB-DEV | Acció |
| --- | --- | --- |
| `web/app/Info.php` | `htdocs/app/Info.php` | Actualitzar |
| `web/tests/public_course_cover_mobile_no_db_test.php` | No desplegar | Prova unitària del repositori |

El DocumentRoot és `htdocs/public/`. No cal pujar CSS/JS ni scripts
SQL per aquesta correcció. Els arxius de `public/img/covers/` han
d'existir al WEB-DEV real, a banda d'estar versionats a GitHub.

## Proves i acceptació

Ordre de prova local (si es disposa d'un checkout amb PHP):

```bash
php -l web/app/Info.php
php web/tests/public_course_cover_mobile_no_db_test.php
```

La prova sense BD cobreix: mòbil amb vídeo i portada, mòbil sense vídeo,
escriptori amb vídeo, URL real, atribut `alt`, cap variant `-400`
inventada i compatibilitat per a vídeo sense portada.

**Acceptació al servidor pendent de FTP / navegador real:**

1. Mòbil (aprox. 375 px): la imatge de portada apareix abans del títol,
   amb petició HTTP 200, sense miniatura/interfície de YouTube a la capçalera.
2. Obrir «Descripció» al mòbil: el vídeo de presentació continua accessible.
3. Escriptori: el banner i el vídeo de presentació mantenen el comportament.
4. Repetir amb un curs sense vídeo i un curs amb vídeo, i comprovar que no
   hi ha errors PHP ni fonts d'imatge 404.

Si la portada continua absent, verificar a **`web_dev`** el camp
`informacio.ID_IMG_LARGE`, la relació `imatges.ID/URL` i la
presència física del fitxer indicat per `imatges.URL` a
`htdocs/public/`, sense redirigir els recursos a WWW.

**Estats:** DOCUMENTAT i IMPLEMENTAT a GitHub; prova automatitzada
afegida, execució PHP/MySQL pendent; HTTP real, FTP i desplegament
NO VERIFICATS. No és una decisió fiscal ni modifica cap política SIF.
