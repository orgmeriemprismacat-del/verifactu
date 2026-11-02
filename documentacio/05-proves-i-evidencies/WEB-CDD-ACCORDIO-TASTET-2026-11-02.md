# CDD WEB-DEV · Acordió, fons, fitxes i tastet (02/11/2026)

**Objectiu:** restaurar la presentació original de /competencia-digital sense revertir la capçalera compartida #1450 ni la correcció estructural #1449.

## Fonts d'origen

- original/web/ajax/mostrar_preguntes_frequents_cdd.php: .panel-group, .panel-heading, .panel-collapse i .panel-body, amb Bootstrap collapse
- original/web/ajax/mostrar_tots_cdd.php: títols per curs escolar i llista original de cursos
- original/web/CursActualSubvencio.php, mostrarCursCDD(): dues columnes 8/4, etiquetes CDD, hores, consulta d'edicions i botó Mostra'n un tastet
- original/web/js1619773569/mostrarCDD.min.js: modal carregat al clic, reproducció del vídeo i aturada en tancar
- original/web/css1619773569/cdd.min.css i la resta d'estils compartits

## Canvis

1. CDD FAQ recupera els panells Bootstrap originals, amb h3, data-toggle collapse, aria-expanded i tabindex; teclat Enter/Espai. Els altres catàlegs conserven details i el seu comportament anterior.
2. Cada any escolar té un grup independent amb fons gris clar, el mateix to del CSS original, inclosos el títol i les fitxes.
3. Les targetes mantenen les dues columnes, imatges locals, etiqueta CDD, durada, enllaç real a /competencia-digital/:slug (consulta d'edicions) i botó de tastet sobre la imatge. El nivell de la CDD només s'afegeix quan existeix en acredit_cdd; si la taula no està migrada no es bloqueja el catàleg.
4. El tastet s'obre en un modal estil PrisMa i consulta en clicar el nou GET /ajax/mostrar_tastet_cdd.php. Aquest endpoint verifica l'entorn, el codi i l'existència d'un curs CDD públic i actiu; accedeix a informacio i, opcionalment, a videos. No reprodueix ni recicla mostrar_tastet.php perquè aquest incorpora enllaços/transicions de compra i informació no auditada.
5. Si hi ha codi de vídeo YouTube vàlid, el navegador crea un iframe youtube-nocookie només després del clic i l'elimina quan es tanca el modal. Sense vídeo, es mostra la imatge i la descripció. CSP frame-src només per CDD, sense obrir scripts, AJAX a producció o PAY.
6. Ni .htaccess, ni WEB/PAY transaccional, ni SIF, ni SQL de dades, ni flags canvien. PublicPrismaShell continua sent l'única capçalera/peu compartits.

## Publicació FTP després d'integrar

- web/app/inc/PublicCatalogReadOnlyPage.php -> htdocs/app/inc/PublicCatalogReadOnlyPage.php
- web/app/inc/PublicCddCmsLayout.php -> htdocs/app/inc/PublicCddCmsLayout.php
- web/public/css1619773569/cdd.min.css -> htdocs/public/css1619773569/cdd.min.css
- web/public/js1619773569/cdd-tastet.js -> htdocs/public/js1619773569/cdd-tastet.js (NOU)
- web/public/ajax/mostrar_tastet_cdd.php -> htdocs/public/ajax/mostrar_tastet_cdd.php (NOU)

Els assets compartits de #1450 han d'estar instal·lats. El manifest sif/config/pay-domain-deployment.json es modifica per construir la release, però no es puja com a fitxer executat a WEB.

## QA i dependències

Verificar PHP CLI i DOM/MySQLi; executar tests PHP de CDD, tests Node de la shell i la pàgina de prova, build/verificació del layout, i proves HTTP/manuals al navegador (escriptori, mòbil, teclat, modal i CSP). No s'ha fet cap desplegament ni executat cap petició SQL real en preparar aquesta correcció.

Si el botó mostra imatge però no vídeo, comprovar la migració de les taules videos i informacio.ID_VIDEO a web_dev. La presència del botó i l'obertura del modal no han de dependre de videos. SQL de diagnòstic disponible a web/database/diagnostics/WEB_CDD_CMS_LAYOUT_DEV_READ_ONLY.sql.
