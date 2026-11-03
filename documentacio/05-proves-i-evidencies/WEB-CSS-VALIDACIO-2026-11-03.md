# WEB CSS — consolidació i validació estàtica (03/11/2026)

## Auditoria crítica posterior — 03/11/2026: NO APROVAR ENCARA

En resposta a la revisió de coherència posterior, s'han identificat incidències i riscos que fan que les comprovacions estàtiques anteriors **NO** s'hagin d'interpretar com a garantia de paritat visual o preparació de PRODUCCIÓ.

1. **Variables CSS absents (confirmació reproduïble de lectura):** a la capa CSS real del WEB, `--white` (home/cursos/packs, selector de filtres), `--text-footer-modal` (`prisma-estructura.css`), `--text-footer-frase` (`footer.min.css`), `--bg-alert-erroni` i `--border-color-nou` (`info.min.css`) apareixen a `var(...)` sense definició en el CSS actiu. S'han comprovat també els fitxers CSS històrics equivalents de **main**, on ja faltaven aquestes cinc variables: no atribuir-les a la PR. Si una propietat depèn d'una variable no definida i no té fallback, aquella declaració no s'aplica com s'esperava. El Bootstrap **oficial de preview** sí que introdueix `--white`, de manera que activar-lo podria alterar el color dels filtres. **No corregir amb valors inventats sense una comparació de l'estètica original; registrar cada alias i validar-lo visualment.**
2. **GitHub Actions:** s'han inspeccionat els workflows associats a `a12cc8d199fe1750e87eacf556c77a9c7d854723`. Les comprovacions `isolated-php-checks`, `uc088-mysql`, `channel-scope`, `decisions-only`, `uc111-tests`, `pay-domain` i `uc088-contracts` consten amb resultat **failure**, iniciades i finalitzades en 2–3 segons aproximadament. Els passos consultats eren buits i no s'han pogut descarregar logs (404 BlobNotFound). No és possible concloure si és un error de billing/runner o del codi. **No afirmar que la CI ha passat.** Revisar els detalls de GitHub Actions abans de fusionar.
3. **Comportament responsive a tablets:** abans, algunes plantilles originals seleccionaven `header_mbl.min.css` amb una detecció de User-Agent (incloent iPad) fins i tot en pantalles amples. Amb la nova càrrega, el CSS mòbil s'aplica només amb media query `max-width:768px`; un iPad de viewport superior pot rebre el CSS d'escriptori. Això és una **diferència real de criteri**, amb resultat visual encara no comprovat. Comparar iPad/Android landscape i desktop amb la versió original.
4. **Cobertura incompleta de la web:** per exemple `web/public/pagina_descompte_grup.php` i `pagina_regal.php` continuen utilitzant l'entrada CSS històrica i la injecció de capçalera/peu amb JS; no és una fallada introduïda pel bundle, però sí una optimització **no universal**. No retirar `estructura.min.css` ni el fork legacy.
5. **Sense prova WEB-DEV:** la portada, la fitxa de curs i l'URL del bundle no han estat accessibles per a les eines d'inspecció web. Sense HTTP 200 del CSS, screenshots, computed-style, proves d'interacció i Lighthouse, no es pot garantir absència de regressions.

### Decisió de QA

**PR #1489: mantenir en DRAFT.** No fer merge a `main` ni desplegament PROD. La integritat del bundle i el pin del vendor continuen verificats estàticament, però les cinc qüestions anteriors són gates de QA. Si es decideix corregir les variables CSS, fer-ho amb valors aprovat/contrastat i test visual, perquè representen un **canvi visual nou**, no part de l'extracció sense alteracions.


**Branca:** `refactor/web-css-bootstrap4-separacio-20261103` · **PR:** #1489  
**SHA merge intern amb main:** `4d844dc689d55a56298ca7b9cc3a1b8b42dd01ef`  
**Main incorporat:** `b15ac4346d0d2decf946454bcbb537510b9dc9fc`  
**Estat:** branca fusionable amb `main`, PR **draft**, **NO desplegat** ni aprovat visualment.

## Què s'ha validat realment

### Git / compatibilitat amb main

- Comparació `main...refactor/web-css-bootstrap4-separacio-20261103`: branques conciliades, `behind=0` i `mergeable=true` reportat pel connector GitHub després del merge. No s'ha fusionat la PR a main.
- Incorporades les novetats de fitxa de curs a `web/app/Info.php`, `Video.php`, `public/css1619773569/info.min.css`, scripts de vídeo diferit i tests nous de la branca main.
- `web/public/pagina_curs.php` preserva **totes dues coses**: `prisma-core-legacy.bundle.css` i el reproductor diferit (`prisma-course-lazy-video.js`, `mostrarCurs.min.js?ver=9.1`, `mostrarCursPostLoad.min.js?ver=web-course-lazy-20261103`, `info.min.css?ver=8.7`).
- `web/README.md` i `registre-decisions.md` combinen els acords nous de main amb els de l'optimització CSS. Les parts comunes del text s'han verificat idèntiques abans de la conciliació.

### CSS font i bundles

**PASS estàtic — comparació exacta de contingut** de les fonts amb el bundle:

- `prisma-core-legacy.bundle.css`: **120.815 caràcters**, concatenació exacta en ordre variables → Bootstrap legacy → estructura PrisMa, sense `@import`.
- `prisma-core-bootstrap45-preview.bundle.css`: **201.439 caràcters**, Bootstrap oficial → variables → overrides → estructura; no està actiu.
- Fitxer vendor oficial `bootstrap-4.5.0.min.css`: blob GitHub idèntic al tag `twbs/bootstrap v4.5.0`, SHA `7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086`.
- `estructura.min.css` amb imports legacy continua per a compatibilitat de rutes no migrades.

### Rutes / estructures PHP

**PASS estàtic — inspecció de contingut de GitHub**:
- `web/public/index.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_cursos.php` i `pagina_packs.php` contenen exactament un URL de core amb `?ver=20261103a`.
- Els CSS de capçalera, responsive i continguts són al `<head>` de les cinc entrades, no al body; no persisteix l'injectat dinàmic de `headerCSS/footerCSS` ni la precàrrega de CSS `404.min.css`.
- `PublicPrismaShell`, `PublicContactPage`, `PublicGenericContentPage`, `PublicCatalogReadOnlyPage` i `PublicAccreditationDetailPage` referencien la mateixa clau del core.
- Corregit el shell perquè, quan no hi ha core preexistent, l'insereixi abans del primer CSS específic (cascada coherent); el test de contracte cobreix la situació.

### Verificació de sintaxi parcial

Una reproducció aïllada del patró PCRE nou per detectar el primer `<link rel="stylesheet">` s'ha executat amb PHP 8.4 local: concorda amb atributs en qualsevol ordre, tant cometes simples com dobles, i no confon `rel="preload"` amb un stylesheet.

**Això NO representa execució de `php -l` de tots els fitxers reals ni execució del test complet del repositori.**

## Limitacions explícites

- Les URLs `https://web-dev.prisma.cat/`, una fitxa de curs, CDD i el bundle CSS no han estat accessibles des de la sessió (eina web sense accés, i runtime sense DNS cap a la web).
- Per tant, **no hi ha** captures comparatives, waterfall de Network, HTTP 200 de l'asset, prova PHP+MySQL al hosting, LCP/CLS/INP, resultats Lighthouse ni acceptació visual.
- `web/tests/css-loading-contract.php`, `web/tools/build-prisma-css.mjs`, `web/tools/check-bootstrap45-css-split.mjs`, `web/tools/check-css-http.mjs` estan preparats, però no hi ha una execució confirmada des d'un checkout de la branca.
- No afirmar millora efectiva de rànquing SEO, transferència comprimida ni equivalència total del CSS oficial.

## Com executar la fase de QA sense SSH al hosting

1. Fer checkout de la PR #1489 a l'ordinador/local Codex i executar:
   ```bash
   node web/tools/build-prisma-css.mjs
   node web/tools/check-bootstrap45-css-split.mjs
   php -l web/app/inc/PublicPrismaShell.php
   php web/tests/css-loading-contract.php
   ```
2. Puja **primer** `public/css1619773569/prisma-core-legacy.bundle.css` a WEB-DEV i comprova HTTP 200/text/css. Si falla, no pujar els PHP.
3. Desplega els PHP auditats segons [runbook](../07-operacio-i-desplegaments/WEB-CSS-RENDIMENT-SEO-2026-11-03.md).
4. Des de qualsevol ordinador amb accés web a DEV:
   ```bash
   node web/tools/check-css-http.mjs https://web-dev.prisma.cat
   ```
   Aquest smoke comprova una sola referència al core per pàgina, CSS MIME, imports, errors de càrrega visibles a l'HTML; no executa JS ni substitueix el navegador.
5. Captures A/B i interaccions a 360/390/768/992/1280 px: menú, portada i vídeo diferit, CDD, packs, formularis, modals, accordions, taules i tastets.
6. Lighthouse mòbil/escriptori i Core Web Vitals reals a producció **només després d'haver validat la paritat visual**.

**Regla:** no promocionar la PR de draft ni copiar-la a PRODUCCIÓ basant-se únicament en aquestes comprovacions estàtiques.
