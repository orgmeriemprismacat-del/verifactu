# DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01

**Data:** 17/11/2026
**Precisió posterior:** SUPERADA PARCIALMENT per [DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02](DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02.md) respecte al lateral dret, els botons i la fila de preus. Es conserva la restauració de DOM/imatge/vídeo; no es considera restauració funcional completa sense la decisió 02.
**Estat:** ACORDADA (continuació expressa «FES» després de constatar que la PR #1868 no s'assemblava a l'original).
**Àmbit:** WEB-DEV, una sola modal pública de resum per CURS/PACK/CDD/perfils/tastets, sense tocar els pagaments, les inscripcions, SIF/AEAT ni les rutes de PRE/PROD.
**Complementa i corregeix:** [DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01](DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01.md). La restauració de CSS a #1868 és **SUPERADA PARCIALMENT** perquè no recuperava el DOM original, no resolia l'herència CSS a <=992 px i no comprovava portada gran existent.

## Referència i diagnòstic

La captura aportada de «Trastorn de l'Espectre Autista: Intervenció Educativa» mostra una modal d'aproximadament 750 px d'amplada, una caràtula de vídeo a 16:9 a la part superior, una X fosca amb text blanc, títol i descripció a 8/12, dues files de dades acadèmiques a 4/12 amb línia vertical, i franja inferior `Més informació` en `#e8ecf5`. Fonts històriques immutables: `original/web/Curs.php::crearTastet()`, `original/web/Video.php::mostrarVideoTastet()` i `original/web/css1619773569/estructura.min.css`.

La primera restauració va adaptar algunes classes i estils però renderitzava la descripció com `<div>` en lloc del paràgraf original `<p class="modal-descripcio-curta">`: els selectors històrics específics de l'element `p` deixaven d'aplicar. El CSS original anul·la el separador de `.col-md-4` a amplades <=992 px; la regla anterior no tenia prou especificitat. `readCourse()` prioritzava una URL `ID_IMG_LARGE` no buida encara que el fitxer faltés a WEB-DEV, sense provar el fallback `ID_IMG_PERFIL`. La solució CSS de #1868 també acumulava overrides en dos llocs.

## Regla implementada

1. **DOM fidel:** `PublicPrismaSummary::renderHtml()` construeix `d-flex flex-row`, `col-md-8` i `col-md-4`, amb títol `modal-titol-curs`, descripció curta com a **`p.modal-descripcio-curta`** quan és un paràgraf, llista acadèmica i peu `mesinformacio` separat. Quan hi ha diversos paràgrafs/llistes conserva un `div` semànticament vàlid sense nested `p`.
2. **Portada real del WEB:** lectura separada de `ID_IMG_LARGE` i `ID_IMG_PERFIL`; escollir per ordre un arxiu local físicament existent, sense saltar a WWW. La caràtula del vídeo `videos.CARATULA` es continua prioritzant si existeix. El poster arriba amb `loading="eager"` perquè la modal ja es carrega sota demanda després del clic.
3. **Vídeo 16:9:** aspect-ratio exacte i `flex:0 0 auto`, sense combinar `padding-top/padding-bottom` amb una segona proporció a mòbil. El reproductor YouTube continua absent del DOM fins al clic i es retira en tancar.
4. **CSS sense cascades contradictòries:** reescriptura coherent de `prisma-resum.css` mantenint les classes històriques i fallback crític dins l'AJAX. A >=768 px, regla específica sobre `.modal-body .summary-aside` perquè la línia vertical sigui visible malgrat el breakpoint històric de 992 px. A mòbil les columnes s'apilen.
5. **Versió de desplegament:** `data-summary-build="20261117-original-dom"`, CSS v6 per a tots els consumidors i JS v6 (no modificat).
6. **Regressió visual executable:** fixture PHP sintètica i test Chromium/Playwright que comprova geometrias a 1024, 784 (captura original) i 390 px; és una prova de layout local, NO una verificació HTTP/FTP real.

## Alternatives descartades i garanties

No tornar directament al `crearTastet()` històric perquè barreja informació, preus, descomptes, inscripció/regal i redireccions no homologades. No inventar imports i no mostrar CTA `Inscripció`/`Regala` només per imitar una classe legacy; la captura aportada no exigeix aquests controls. No duplicar serveis per CDD/PACK o activar el nou codi fora de WEB-DEV. Es mantenen les validacions de ruta, codi, abast, host, flags, sanitització HTML i `youtube-nocookie` sota demanda.

## Proves i entrega

- `php -l web/app/inc/PublicPrismaSummary.php`
- `php web/tests/public_prisma_summary_test.php`
- `node web/tests/public_prisma_summary_contract_test.cjs`
- `node web/tests/public_cdd_prisma_release_test.cjs`
- `node web/tests/public_prisma_summary_browser_layout_test.cjs` (PHP CLI + @playwright/test + Chromium)

Guia FTP i verificació: [WEB-DEV-RESUM-HTML-ORIGINAL-2026-11-17.md](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-HTML-ORIGINAL-2026-11-17.md).

**Estat separat:** DOCUMENTAT, IMPLEMENTAT a branca; proves d'origen revisades estàticament; execució de suites PHP/Playwright del repositori i QA visual/HTTP/FTP reals pendents fins que siguin observables. L'estat de GitHub mai s'ha de confondre amb desplegament.
