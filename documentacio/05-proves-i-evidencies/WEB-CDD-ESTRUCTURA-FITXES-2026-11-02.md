# WEB-DEV · CDD · Contenidor i fitxes originals (02/11/2026)

## Incidència i evidència

A la captura de WEB-DEV l'encapçalament i la introducció de la pàgina CDD són dins l'amplada central de PrisMa, però els blocs «Cursos de l'any escolar» i les fitxes ocupen pràcticament tota l'amplada del navegador. Les fitxes són massa estirades, i no es mostren els nivells educatius ni els perfils professionals de la presentació original.

**Advertiment de desplegament:** la captura també mostra l'any escolar al costat de «50 h» i l'enllaç «Informació del curs», mentre que el renderitzador actual de GitHub `main` mostra «Consulta les edicions» i no repeteix l'any dins la fitxa. Aquesta discrepància suggereix que WEB-DEV pot tenir una versió PHP anterior. No s'ha pogut confirmar l'HTML del hosting: el domini WEB-DEV no és accessible des de l'entorn de verificació.

## Fonts de veritat

- `original/web/ajax/mostrar_tots_cdd.php`: el resultat AJAX històric incloïa `<div class='container py-3 mb-4'>` al voltant dels grups d'anys i les fitxes.
- `original/web/CursActualSubvencio.php::mostrarCursCDD()`: fitxa amb columnes 8/4, etiquetes CDD, durada, nivells educatius, perfils, consulta d'edicions i tastet sobre la imatge.
- `original/web/css1619773569/cdd.min.css`: fons i comportament hover originals.
- `web/app/inc/PublicCddCmsLayout.php`, `PublicCatalogReadOnlyPage.php` i `web/public/css1619773569/cdd.min.css`: reconstrucció actual de WEB-DEV.

## Correcció proposada

1. El CMS manté l'encapçalament i el seu HTML sanejat. Quan el slot `#cdd` ja és dins un Bootstrap `.container`, s'hi insereix el catàleg directament; si és fora, s'hi crea un sol contenidor `container py-3 mb-4 cdd-catalog-container` abans d'afegir els cursos. No es confon `.prisma-container` (pàgina completa) amb `.container`.
2. Les fitxes mantenen 8/4 en escriptori i una columna en mòbil, ample limitat pel contenidor, fons de l'any escolar, etiquetes al costat del títol, imatge retallada proporcionalment, espaiat coherent i tastet accessible en hover, focus o pantalla tàctil.
3. Amb consultes només de lectura i opcionals es recuperen `filtres.ID_NIVELL` / `nivells.NOM` i `perfils` / `perfils_list.NCURT`, tal com feia l'original. S'empren les dades del curs i del curs escolar de cada fitxa, amb statements preparats reutilitzables i memòria cau en la petició. Les taules en migració o valors absents no bloquegen el catàleg ni generen etiquetes inventades.
4. Es conserva `PrismaSummary` i el mateix endpoint `/ajax/mostrar_tastet.php`, la capçalera `PublicPrismaShell`, el CMS sanejat i la separació WEB/PAY/SIF. Cap SQL d'escriptura ni funcionalitat fiscal/checkout.
5. La versió del CSS passa a `7.2-web-dev-6` a la pàgina CDD per invalidar la memòria cau.

## Proves i estat

- Test de contractes Node `web/tests/public_cdd_prisma_release_test.cjs`: verificació estàtica aprovada, inclosa la integració amb el modal compartit i el manifest.
- `web/tests/public_cdd_cms_structural_test.php`: s'afegeixen casos per a `#cdd` dins i fora del contenidor, i dades de nivells/perfils escapades.
- **Pendents:** executar proves PHP amb DOM i MySQLi, provar HTML real amb les dades migrades de `web_dev`, inspecció de l'amplada del catàleg als punts de tall Bootstrap i validació visual HTTP al hosting. No es declara desplegat ni visualment verificat.

## Fitxers a pujar via FTP, després de fusionar la PR

| Fitxer GitHub | Destí sota `htdocs/` |
|---|---|
| `web/app/inc/PublicCddCmsLayout.php` | `app/inc/PublicCddCmsLayout.php` |
| `web/app/inc/PublicCatalogReadOnlyPage.php` | `app/inc/PublicCatalogReadOnlyPage.php` |
| `web/public/css1619773569/cdd.min.css` | `public/css1619773569/cdd.min.css` |

No cal pujar els tests ni els fitxers de documentació. Recarregar la pàgina amb `Ctrl + F5` i comprovar que els títols i les fitxes comparteixen l'amplada central de PrisMa, que els dos anys no queden fora de pantalla, que el resum s'obre a escriptori i que mòbil mostra imatge i informació sense desbordament. Si continuen apareixent «Informació del curs» i l'any duplicat a la fitxa, validar que s'ha pujat realment el fitxer PHP actual i que el servidor no fa servir una còpia anterior.
