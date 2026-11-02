# WEB-DEV · Capçalera PrisMa compartida (02/11/2026)

Decisió: DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01.
Entorn: web-dev.prisma.cat. DocumentRoot: htdocs/public.

## Abast

La capçalera és l'HTML canònic de public/ajax/mostrar_header_2.php. Els controladors de les quinze pantalles públiques de lectura la comparteixen amb la web històrica i no generen una capçalera de navegació divergent. El peu prové d'ajax/mostrar_footer_2.php; hi ha links de reserva en cas d'error.

La pàgina /qui-som ja no exigeix pagina.TITOL quan no existeix bàner. Es conserva directament el contingut HTML de la BD i no es crea un H1 duplicat. DEV manté noindex. No modifica dades SQL.

## Destins de pujada FTP, només WEB-DEV

Fitxers nous:
- web/app/inc/PublicPrismaShell.php -> htdocs/app/inc/PublicPrismaShell.php
- web/public/js1619773569/public-prisma-shell.js -> htdocs/public/js1619773569/public-prisma-shell.js

Fitxers actualitzats:
- Els quinze web/app/inc/Public...Page.php corresponents a acreditació, autor, catàleg, contacte, concursos, descomptes, pàgines genèriques, jornades, trobades, llistes de persones, perfils, catàleg d'estiu, tastets, tutor i tallers -> htdocs/app/inc/
- web/public/js1619773569/public-prisma-cdd-shell.js -> htdocs/public/js1619773569/public-prisma-cdd-shell.js

El manifest sif/config/pay-domain-deployment.json només defineix les fonts per a la release. No s'ha de pujar com a fitxer executable al hosting.

## Dependències preexistents

- public/ajax/mostrar_header_2.php i mostrar_footer_2.php
- public/css1619773569/estructura.min.css, header.min.css, header_wind.min.css, header_mbl.min.css, footer.min.css i font-awesome-prisma.min.css
- public/js1619773569/jquery-3.5.1.min.js i bootstrap-4.5.0.min.js
- public/img/logo-prisma-light.png i els assets del peu
- Fonts Font Awesome dels orígens CDN que ja s'utilitzaven; fonts de Google.

CSP: script-src self, connect-src self, domini de fonts i imatge institucional; form-action none a pàgines informatives i self només a Contacte. No GTM, no càrrega de scripts antics de producció ni canvis PAY/SIF.

## Proves de codi

php -l web/app/inc/PublicPrismaShell.php
php web/tests/public_prisma_shell_test.php
node --check web/public/js1619773569/public-prisma-shell.js
node web/tests/public_prisma_shell_contract_test.cjs

## Acceptació HTTP i navegador

1. /qui-som: HTTP 200, HTML original sense H1 extra si no hi ha bàner.
2. /contacte, /competencia-digital, /cursos-subvencionats, /docents, /autors, /perfils-professionals, /tastets, /tallers i /preguntes-frequents: mateix top-menu, logo, menú i icones.
3. Escriptori, tauleta i mòbil: menú responsive, scroll, focus, icones Font Awesome.
4. Xarxa i CSP: CSS, JS i logo 200; cap JS/AJAX cap a WWW producció o PAY.
5. Footer real HTTP 200 amb events de web_dev; si falla, links legals visibles.
6. POST/CSRF de Contacte independent; no s'han de reactivar formularis legacy.

Estat: codi en branca, E2E de navegador/FTP/SQL no realitzat.

## Revisió del menú mòbil i la icona de telèfon (02/11/2026)

La creu de tancar s'ha d'ocultar **per defecte en l'HTML canònic**, perquè la capçalera actual ja no executa l'antic script que la feia invisible després de carregar. Això corregeix totes les pàgines WEB que comparteixen la capçalera (inclosa CDD), no només `/contacte`.

**Fitxers addicionals a substituir per FTP** des de `main`:
- `web/public/ajax/mostrar_header_2.php` → `htdocs/public/ajax/mostrar_header_2.php`.
- `web/app/inc/PublicContactPage.php` → `htdocs/app/inc/PublicContactPage.php`.
- `web/public/css1619773569/contacte-recovery.css` → `htdocs/public/css1619773569/contacte-recovery.css`.

**Acceptació mòbil:** abans d'obrir el menú no es veu la `×`; en prémer les barres el menú s'obre i la `×` apareix; en tancar es torna a ocultar. A `/contacte`, un sol glif de telèfon per cercle (sense dependre d'amagar-ne un segon per CSS) i enllaç `tel:` actiu. Revisar que la capçalera d'altres pàgines i de CDD continuï uniforme. Els tests de font no substitueixen la prova real HTTP/Chrome/FTP.
