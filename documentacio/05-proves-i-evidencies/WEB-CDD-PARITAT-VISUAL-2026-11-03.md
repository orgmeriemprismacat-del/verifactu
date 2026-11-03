# WEB-DEV · CDD · Segona revisió de paritat visual (03/11/2026)

## Evidència visual

La responsable aporta dues captures de la mateixa pàgina `/competencia-digital`: una de l'estat actual i una de l'original. La primera captura mostra dos rectangles grisos independents dins l'amplada central; les fitxes són d'uns 185 px d'alçada, amb una imatge massa gran i l'enllaç «Consulta les edicions» en una fila separada. L'original té **una única franja grisa que ocupa tota l'amplada del viewport**, i a dins una `.container` amb les dues agrupacions d'anys i fitxes d'uns **120 px**, dividides en columnes **8/4** i amb la informació/enllaç en línia. L'original també mostra «Darrera actualització» just abans de la franja grisa.

Les dimensions són aproximacions de les captures i no substitueixen l'acceptació al navegador de WEB-DEV.

## Origen i causes en el codi

- `original/web/css1619773569/cdd.min.css`: estils originals, inclosa la imatge/overlay de CDD.
- `original/web/ajax/mostrar_tots_cdd.php`: un sol contenidor al voltant de tots els anys.
- `original/web/CursActualSubvencio.php::mostrarCursCDD()`: fitxes Bootstrap de dues columnes, etiquetes, hores, nivells, perfils i «Consulta les edicions» a la fila de dades.
- `original/web/ajax/mostrar_data_actualitzacio_pagina.php`: consulta el camp `pagina.MODIFICAT` i el mostra en català.
- La PR #1477 havia recuperat la limitació d'amplada però també havia imposat **fons, marges i padding dins de cada `.cdd-year-group`**, `min-height:185px` a la imatge en escriptori i `flex-basis:100%` per a l'enllaç d'edicions. El CSS de WEB s'havia convertit en un apilat de parxes contradictoris.

## Correcció de paritat

1. `web/public/css1619773569/cdd.min.css`: recupera **íntegrament el CSS original** com a base i substitueix els parxes acumulats per una sola capa acotada a `#contingut_perfils`. El fons gris és un únic element de pantalla completa al nivell de `#cdd` (o del slot fallback), independentment de si el CMS situa `#cdd` dins o fora de la `.container`. Les agrupacions d'any són transparents i comparteixen la franja.
2. S'eliminen l'alçada fixa de **185 px a escriptori** i l'enllaç forçat a una fila sencera. La fitxa queda amb `min-height:120px`, flex 8/4, imatge `object-fit:cover`, títol/etiquetes en línia i metadades/CTA ajustables quan no hi cap tot.
3. En mòbil, la fitxa es mostra en una sola columna i la imatge recupera una alçada suficient; el botó de tastet continua accessible i el resum segueix sent el genèric `PrismaSummary`.
4. `web/app/inc/PublicCatalogReadOnlyPage.php`: amplia **la consulta ja existent i només de lectura** a `pagina.MODIFICAT` i transmet aquest camp al renderer; CSS `?ver=7.2-web-dev-7` per invalidar cache.
5. `web/app/inc/PublicCddCmsLayout.php`: mostra «Darrera actualització» exclusivament a partir de `pagina.MODIFICAT`, en format català del renderer original; reutilitza el placeholder `#modificacio` si el CMS el conté, o l'insereix abans de `#cdd` a la zona de la introducció. No inventa la data si la BD no la proporciona.

Es mantenen el sanejament del CMS, el catàleg read-only, l'acordió original, els nivells i perfils opcionals, els enllaços locals, la capçalera comuna i el circuit genèric del tastet. No es modifica PAY/SIF, ni els endpoints AJAX ni la BD.

## Comprovacions

- `node web/tests/public_cdd_prisma_release_test.cjs`: contractes de disseny, seguretat, recursos i modal compartit.
- `php web/tests/public_cdd_cms_structural_test.php`: DOM amb `#cdd` dins i fora de `.container`, data modificada real, format català, no duplicació, sanejament.
- `php web/tests/public_cdd_prisma_layout_test.php`: renderització de la pàgina CDD i regressions de shell.
- `php -l web/app/inc/PublicCddCmsLayout.php`
- `php -l web/app/inc/PublicCatalogReadOnlyPage.php`

**Evidència de la sessió:** test Node de contractes executat correctament. No es disposa de validació visual HTTP/Chromium sobre el servidor WEB-DEV ni de MySQL/mòdul DOM en l'entorn de proves. Un intent de captura local amb Chromium no es va completar. L'estat del disseny és IMPLEMENTAT, **pendent verificació visual i de dades reals**.

## FTP sobre WEB-DEV (després d'integrar a main)

| Fitxer d'origen GitHub | Destí sota htdocs/ |
|---|---|
| `web/app/inc/PublicCatalogReadOnlyPage.php` | `app/inc/PublicCatalogReadOnlyPage.php` |
| `web/app/inc/PublicCddCmsLayout.php` | `app/inc/PublicCddCmsLayout.php` |
| `web/public/css1619773569/cdd.min.css` | `public/css1619773569/cdd.min.css` |

No pujar `original/`, tests ni documentació. Després d'FTP, recàrrega forçada: validar que la franja grisa ocupa tota la pantalla, que els dos anys estan dins la mateixa franja, que les fitxes tenen l'alçada de l'original, el text del títol/etiquetes i l'enllaç són en línia, que la informació de nivells/perfils surt quan existeix, que l'actualització és la de la BD i que el modal compartit continua obrint-se.

Si la data d'actualització no apareix, comprovar `pagina.MODIFICAT` en la BD de WEB-DEV. No inserir el valor observat a la captura de l'original com a literal ni modificar aquesta dada.
