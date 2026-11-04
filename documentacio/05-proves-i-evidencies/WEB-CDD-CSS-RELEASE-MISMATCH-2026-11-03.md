# WEB-DEV · CDD · Diagnòstic d'estils absents (03/11/2026)

## Evidència facilitada

A la captura de la responsable, la pàgina mostra el títol, les dades del curs i l'enllaç «Mostra’n un tastet», però **no** el fons gris de CDD, les vores de les fitxes ni les etiquetes CDD de color blau; el tastet és un enllaç blau sota la imatge. L'HTML de la nova implementació hi és, però la visualització coincideix amb la falta d'aplicació del CSS específic de CDD. No s'ha pogut consultar el recurs real al servidor de WEB-DEV (nom de host no resoluble des de l'entorn).

Això pot ser una **manca de sincronització FTP** entre PHP i CSS, un recurs CSS 404, una resposta amb MIME incorrecte o memòria cau; no es pot confirmar quin dels casos és sense la resposta Network del navegador. No atribuir la fallada a la base de dades ni al nou resum.

## Error de codi verificat

La pàgina CDD, fins ara, emetia primer `pagina.min.css`, `cdd.min.css` i `prisma-resum.css`, mentre `PublicPrismaShell::decorateWithHeader()` injectava `estructura.min.css` **al final** de `head`. L'original carrega l'estructura de PrisMa/Bootstrap **abans** dels fulls d'estil de pàgina i CDD.

## Canvi

- `PublicCatalogReadOnlyPage::buildCddPage()` inclou explícitament `/css1619773569/estructura.min.css?ver=6.3` primer, seguit de `pagina.min.css?ver=7.0`, `cdd.min.css?ver=7.2-web-dev-9` i `prisma-resum.css?ver=1`.
- `PublicPrismaShell` ja comprova el nom del recurs i no n'insereix una còpia extra. No es modifica la shell comuna.
- El fitxer `cdd.min.css` conserva exactament la base del CSS original i incorpora el marcador de verificació no visual `WEB_CDD_STYLES_20261103_V9`. **Aquest marcador no modifica cap regla d'estil**. Serveix per comprovar que la còpia publicada és la correcta.
- S'afegeixen tests del contracte CSS, l'ordre de cascada i l'absència de duplicació del fitxer base.

## Comprovació imprescindible després de pujar el CSS

1. Obrir `https://web-dev.prisma.cat/css1619773569/cdd.min.css?ver=7.2-web-dev-9` directament. La resposta ha de ser `200`, MIME `text/css`, i el text ha de contenir `WEB_CDD_STYLES_20261103_V9`.
2. A DevTools > Network > CSS, assegurar-se que es carreguen sense errors `estructura.min.css`, `variables.min.css` (importat des d'estructura), `pagina.min.css`, `cdd.min.css` i `prisma-resum.css`.
3. A Elements > Computed sobre l'etiqueta `CDD`, comprovar que el fons és `#3c9cb9` (variable `--bg-cdd`). Sobre `#cdd`, el pseudo-element `::before` ha de tenir fons `#f2f2f2`.
4. Comparar amb la captura de l'original: franja grisa contínua, targetes blanques amb línia gris, etiquetes blaves, columna de la imatge i botó de tastet superposat només en hover/focus d'escriptori.

## FTP

Fitxers d'aquesta revisió:

- `web/app/inc/PublicCatalogReadOnlyPage.php` → `htdocs/app/inc/PublicCatalogReadOnlyPage.php`
- `web/public/css1619773569/cdd.min.css` → `htdocs/public/css1619773569/cdd.min.css`

No cal copiar `PublicPrismaShell.php`, ni cap fitxer d'original. Aquesta revisió no toca PAY/SIF, el resum genèric, ni la BD. La prova visual real queda pendent fins al desplegament.
