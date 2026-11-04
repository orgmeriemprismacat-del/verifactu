# WEB-DEV · Imatges del contingut CMS «Qui som» (02/11/2026)

## Diagnòstic

El netejador PublicGenericContentPage::sanitize() eliminava els atributs històrics data-src/data-srcset, les URL absolutes WWW i l'estructura picture/source. El text HTML existia, però les fotografies podien desaparèixer del DOM final.

## Correcció

- Els fitxers /img i /img_cursos acceptats es converteixen en URL locals de l'entorn actual, tant si provenen de data-src/src com de srcset/data-srcset.
- Les URL de www.prisma.cat, prisma.cat i de WEB-DEV/PRE només es normalitzen si són imatges del WEB en format bitmap; no es carreguen imatges externes en temps d'execució.
- Es conserven picture, source, figure i figcaption i es rebutgen javascript:, imatges de dominis arbitraris, SVG i recorreguts amb .. o percent-encoding.
- La imatge opcional del bàner usa el mateix normalitzador. pagina.TITOL continua opcional sense bàner, igual que abans.
- No es modifica CSP per permetre WWW, ni s'activa JavaScript legacy o PAY/SIF.

## Comprovacions

Prova DOM (si hi ha ext-dom): php web/tests/public_generic_content_page_test.php.
Prova de rutes pura: php web/tests/public_generic_image_path_policy_test.php.
SQL de diagnòstic només SELECT: web/database/diagnostics/WEB_QUI_SOM_IMAGES_READ_ONLY.sql.

## Fitxers d'imatge al hosting

A GitHub existeixen web/public/img/qui-som-secretaria.jpg, qui-som-suport.jpg, qui-som-gestio.jpg i qui-som-isabel-pablo.jpg. A WEB-DEV han de ser a htdocs/public/img/ amb el mateix nom exacte. L'URL https://web-dev.prisma.cat/img/qui-som-suport.jpg ha de respondre HTTP 200. La presència a GitHub no acredita que s'hagin pujat al hosting.

Si l'URL directe dona HTTP 404, cal copiar les fotografies originals a public/img/; el PHP no pot crear fitxers absents. Si dona HTTP 200 i la pàgina no les mostrava, revisar el HTML sanititzat després del canvi.

Estat: correcció implementada a GitHub; validació HTTP/FTP/imatges reals pendent. No s'ha executat SQL, no s'han tocat dades ni s'han activat flags.
