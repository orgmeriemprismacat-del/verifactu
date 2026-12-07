# WEB-DEV · Verificació del resum original (17/11/2026)

**Decisió:** [DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01](../../00-control/01-governanca/DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01.md). Corregeix la paritat de codi incompleta de la PR #1868; l'estructura original es defineix a `original/web/Curs.php::crearTastet()`.

## Desplegament FTP (selecció de fitxers, cap còpia de original/)

- `web/app/inc/PublicPrismaSummary.php` → `htdocs/app/inc/PublicPrismaSummary.php`
- `web/public/css1619773569/prisma-resum.css` → `htdocs/public/css1619773569/prisma-resum.css`
- `web/public/index.php`, `pagina_cursos.php`, `pagina_packs.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_taller.php` → `htdocs/public/`
- `web/app/inc/PublicCatalogReadOnlyPage.php`, `PublicTastetsOriginalLayout.php`, `PublicProfilesOriginalLayout.php` → `htdocs/app/inc/`
- `web/public/js1619773569/cdd-tastet.js` → `htdocs/public/js1619773569/cdd-tastet.js`

El JS `prisma-resum.js?ver=6` no ha canviat. El controlador i l'endpoint `web/public/ajax/mostrar_tastet.php` ja existents han de ser coherents amb el PHP desplegat. La validació de fitxers s'ha de fer **després** del desplegament, no a partir de l'estat a GitHub.

## Preflight local, sense MySQL

```sh
php -l web/app/inc/PublicPrismaSummary.php
php web/tests/public_prisma_summary_test.php
node web/tests/public_prisma_summary_contract_test.cjs
node web/tests/public_cdd_prisma_release_test.cjs
node web/tests/public_prisma_summary_browser_layout_test.cjs
```

L'últim test necessita Playwright/Chromium i PHP CLI; s'executa sobre una fitxa **sintètica**, sense dades d'alumnes ni connexions exteriors. Valida amplada, relació 16:9, columnes 8/4, separador dret, paràgraf original, footer #e8ecf5 i apilat mòbil.

## QA HTTP/visual a WEB-DEV

1. Obrir «Mostra'n un resum» a la pàgina de cursos. `GET /ajax/mostrar_tastet.php` ha de retornar 200, `X-Prisma-Summary-Dispatch: shared` i `data-summary-build="20261117-original-dom"`. Si continua la marca `20261116-parity`, el PHP de WEB-DEV no està actualitzat.
2. DevTools > Network: `/css1619773569/prisma-resum.css?ver=6` ha de retornar 200; el fitxer ha de contenir `aspect-ratio:16/9`. Revisar el mateix carregador a home, llistats, fitxes, taller, CDD, tastets i perfils.
3. Per a un curs amb vídeo, comprovar `img.summary-poster` a través del WEB-DEV amb HTTP 200: la prioritat és `videos.CARATULA`, després `ID_IMG_LARGE`, després `ID_IMG_PERFIL` si existeixen al servidor. Cap requereix WWW. Sense vídeo, no es mostra un botó YouTube fictici.
4. Comparar amb la captura original: capçalera 16:9 (~750 × 422), X negra, text 8/12 + dades 4/12, línia vertical fina, títol ~19px, descripció alineada i footer blau pàl·lid a tota l'amplada. Comprovar també curs amb diverses línies, més d'un nivell, PACK i CDD.
5. A mòbil: vídeo 16:9, descripció i fitxa acadèmica apilades, modal usable amb scroll, Escape, tancar, focus restaurat. El vídeo només es crea amb interacció i deixa de reproduir-se en tancar.
6. No han d'aparèixer imports calculats amb suposicions, ni accions històriques d'inscripció/regal que no passen pel contracte WEB–PAY.

En cas de CSS v6 però presentació incorrecta: inspeccionar `getComputedStyle` de `.summary-media` (aspectRatio), `.summary-aside` (borderLeftWidth) i `.summary-course-link` (backgroundColor), en lloc d'afegir un tercer stylesheet. En cas d'imatge 404, confirmar que el fitxer local existeix a `htdocs/public/img` o `img_cursos`; no fer referència fixa a producció.

## Estats independents

Un merge a `main` només implica codi versionat; **no equival a FTP, lectura MySQL8, prova HTTP ni acceptació visual al navegador del WEB-DEV**. PRE/PROD continuen fora de l'abast.
