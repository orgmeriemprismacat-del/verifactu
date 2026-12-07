# WEB-DEV · CDD: conciliació d'estructura amb la capçalera compartida

**Revisió:** 02/11/2026 · **Base principal:** main@cab9d5ff8bccc44352155915f6d6fe8be704a15a · **PR:** #1449 (esborrany).

## Conflicte posterior detectat

La PR #1450, integrada a main, va introduir PublicPrismaShell.php i public-prisma-shell.js com a única capçalera/peu interactius de les quinze pàgines informatives. La PR #1449 partia del main antic i incloïa un header/footer local i un JS CDD que carregava fragments i delegava clics per duplicat. Aquesta versió és SUPERADA pel contracte compartit, DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01.

## Canvis vigents de #1449

- Es parteix del codi exacte nou de main: es conserven PublicPrismaShell::csp() i ::decorate() al catàleg. No es canvien el header canònic, el peu comú ni el JS compartit.
- CDD només genera contingut segur: PublicCddCmsLayout conserva les classes HTML de PrisMa amb guions, normalitza recursos locals i elimina scripts/formularis/iframes i atributs executables.
- Les seccions s'insereixen des del servidor als blocs #cdd i #accord únics del CMS; no es tornen a moure per JavaScript.
- L'H1 original es conserva; només s'afegeix un H1 de reserva quan el CMS no en té.
- Les targetes mostren codi d'hores real MIN/MAX, maquetació 8/4, imatges del mateix host o alternativa accessible. No s'inventen nivells d'acreditació ni etiquetes de descompte.
- Només s'afegeixen CSS CDD i la dependència privada PublicCddCmsLayout al manifest ja actualitzat.
- L'HTML CDD no carrega public-prisma-cdd-shell.js ni crea un segon formulari de butlletí; PublicPrismaShell inserirà public-prisma-shell.js, que carrega el peu canònic i el POST explícit de newsletter.

## Comprovacions

Tests PHP en branca: web/tests/public_cdd_cms_structural_test.php, web/tests/public_cdd_prisma_layout_test.php i regressions public_catalog_page_test.php; tests Node web/tests/public_cdd_prisma_release_test.cjs i public_prisma_shell_contract_test.cjs.

Inspecció GitHub i comprovació de sintaxi JS en V8: correctes en font. **Pendent** de php -l, proves PHP/Node CLI, MySQL, Apache, navegador i FTP. Cap modificació de dades ni dels gates SIF_ENV/WEB_CATALOG_READ_ONLY_ENABLED.

Diagnòstic MySQL no destructiu: web/database/diagnostics/WEB_CDD_CMS_LAYOUT_DEV_READ_ONLY.sql. No executar en una BD diferent de web_dev.

## Fitxers WEB a publicar només un cop validat i fusionat

- web/app/inc/PublicCatalogReadOnlyPage.php → htdocs/app/inc/PublicCatalogReadOnlyPage.php
- web/app/inc/PublicCddCmsLayout.php → htdocs/app/inc/PublicCddCmsLayout.php
- web/public/css1619773569/cdd.min.css → htdocs/public/css1619773569/cdd.min.css

La PR #1450 té un desplegament independent: PublicPrismaShell.php, public-prisma-shell.js i els seus consumidors, incloent PublicCatalogReadOnlyPage.php. Si no s'ha publicat la #1450 a WEB-DEV, cal publicar també **les dependències compartides exactes de main**, no les versions obsoletes de #1449. No pujar codi/fitxers de sif/config ni tests al DocumentRoot.

**Límits:** nivells CDD/acredit_cdd, NOU/COMPLET, modals tastet, períodes configurables i paritat visual encara pendents; no es prometen fins validar dades i navegador.
