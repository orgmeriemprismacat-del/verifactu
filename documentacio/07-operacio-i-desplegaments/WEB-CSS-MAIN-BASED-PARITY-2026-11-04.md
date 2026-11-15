# WEB · Primera fase de rendiment CSS — baseline de main (04/11/2026)

**Branca:** `refactor/web-css-core-main-20261104` · **PR:** #1549  
**Base fixada:** `a20fb920617cdf56fd8f7fd084b0eca486a42579`.  
**Autorització:** només implementació i revisió estàtica; **NO FUSIONAT, NO DESPLEGAT, NO PROVAT VISUALMENT**.

## Principi d'aquesta fase

Aquesta PR és deliberadament una **optimització de càrrega sense cap canvi visual buscat**. A diferència de la PR antiga #1489, no introdueix Bootstrap oficial com a CSS actiu, no modifica variables, no reestructura el menú ni altera el CSS de CDD/inscripcions/pack/tastets/contacte.

El `main` actual té `estructura.min.css` (amb les regles del fork Bootstrap 4 històric i CSS PrisMa) que inicia amb **`@import url(variables.min.css?ver=2.4)`**. El paquet `prisma-core-legacy.bundle.css` conté **els bytes exactes** de `variables.min.css` seguides de les regles de `estructura.min.css` un cop eliminat només l'import. No inclou cap altra capa, selector o variable. El paquet no conté `@import`.

El contingut del paquet és identificat per SHA Git blob **`69f2b0c85d8e935114dfebd4f0eb6cfa060412e0`** i s'usa una única versió de URL `?ver=69f2b0c8`.

## Fitxers de la PR

- **Nou:** `web/public/css1619773569/prisma-core-legacy.bundle.css`.
- **Canvi mínim:** `web/public/index.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_cursos.php`, `pagina_packs.php`: **una sola URL CSS substituïda en cadascun**. Tota la resta de PHP/HTML/JS és idèntica a la base.
- **Proves reproduïbles:** `web/tools/build-prisma-css.mjs` (regenereu/verifiqueu) i `web/tests/css-core-main-parity.mjs` (equivalència, SHA i cadascun dels 5 PHP comparat amb el blob complet del `main` després de revertir només la URL).
- **Documentació:** aquest fitxer.

Aquesta PR **no afegeix ni modifica** `variables.min.css`, `estructura.min.css`, `header*.css`, `footer.min.css`, `prisma-resum.js`, `PublicPrismaShell.php` ni els components de CDD. Tampoc conté vendoring de Bootstrap 4.5.0, overrides experimentals ni la seva versió de prova: el treball de separació de framework roman a la PR #1489 fins a una fase diferent amb QA específica.

## Què s'ha contrastat en el repositori

- El CSS `main` de base és `estructura.min.css` SHA `6b9812f0785d123245a6e8d75fb8dff4cd4960b4` i `variables.min.css` SHA `3f005e3d619c1e3f4487f9e5046b27e2476b973e`.
- El nou bundle és la concatenació exacta en l'ordre correcte, sense imports ni `url(...)` relatius de font a resoldre.
- El comparador de GitHub valida que els cinc PHP canvien **una única línia** cadascun. El comprovador conserva els SHA blob d'aquests cinc fitxers en la base per evitar que es modifiqui cap altra funcionalitat sense detecció.
- Les **151 variables originals** són les mateixes perquè `variables.min.css` no es modifica.
- El CSS històric conserva errades preexistents: `height.:auto`, `var(--bg-white)3cd` i variables `var(...)` no declarades. **No corregir-les aquí** perquè canviarien l'estètica i requeririen proves visuals.

## Abast real del rendiment

El camí principal antic: **1 petició per `estructura.min.css` + 1 petició per `variables.min.css` via `@import`** (si la caché és buida). El nou camí: **1 petició** per `prisma-core-legacy.bundle.css`, sense import. No es promet un guany en mil·lisegons/SEO fins a mesurar-lo; es manté el nombre de peticions de header/footer i CSS de secció. En aquesta fase no canviem les media queries ni la detecció User-Agent original.


## Verificació local dels tests HTTP — 04/11/2026

Proves executades **realment amb Node.js 22.16.0**, sense DNS i sense FTP, emprant còpies locals els SHA Git blob de les quals coincideixen exactament amb els fitxers versionats:

- `web/tools/check-css-http.mjs` — **`747c673a04c852ed8616a15b97415ded7012db29`**.
- `web/tests/css-http-smoke-offline-test.mjs` — **`bc332c5b5231e631fce9a5b732e2403553db8978`**.

Resultats: `node --check` **PASS** per a tots dos; `node web/tests/css-http-smoke-offline-test.mjs` **PASS en 6/6 escenaris**: redirecció interna, CSS duplicat, `preload` sense stylesheet, redirecció externa, CSS d'un host incorrecte i CSS de capçalera històric injectat per jQuery.

**Correcció important:** la primera fase conserva voluntàriament `headerCSS/footerCSS` a les pàgines de `main`. L'auditor HTTP ho informa com a dada però **no ho tracta com a error**; la seva validació obligatòria és el CSS core únic i canònic, HTTP 200 i MIME `text/css`. Això evita un fals bloqueig sistemàtic.

La prova hermètica no certifica HTTP real, DOM, CSS computat, PHP ni SEO. Continuar exigint preflight de fitxers FTP, smoke al servidor i comparació visual abans de fusionar.

## Validació i desplegament: ordre estricte

1. Revisar la versió de `main` abans de cada test i comprovar que els cinc PHP del servidor WEB-DEV coincideixen amb els de `main` (pot haver-hi correccions a FTP no versionades). Si divergeixen, **aturar**: no sobreescriure.
2. Executar en checkout exacte:
   ```bash
   node web/tools/build-prisma-css.mjs
   node web/tests/css-core-main-parity.mjs
   node web/tests/css-http-smoke-offline-test.mjs
   php -l web/public/index.php
   php -l web/public/pagina_curs.php
   php -l web/public/pagina_pack.php
   php -l web/public/pagina_cursos.php
   php -l web/public/pagina_packs.php
   ```
   Cap resultat d'aquests CLI s'ha acreditat encara des d'un checkout complet.
3. Abans de qualsevol canvi PHP, pujar **només el CSS nou** a WEB-DEV (sense modificar fitxers actuals) i verificar HTTP 200, MIME `text/css`, absència de HTML d'error, cache i compressió.
   Des d'un ordinador amb accés a WEB-DEV, executar després de pujar també els PHP:
   ```bash
   node web/tools/check-css-http.mjs https://web-dev.prisma.cat
   ```
   El smoke comprova `/`, `/cursos` i `/packs`, una sola URL de CSS al `<head>`, HTTP 200 + `text/css` i origen correcte. Admet rutes de curs/pack **reals** com a arguments addicionals; no inventar slugs. El test hermètic cobreix duplicats, preloads, redireccions i CSS d'un altre domini. El smoke no substitueix interaccions ni screenshots.
4. Fer captures baseline (incloent iPad landscape), pujar llavors únicament els cinc PHP, comprovar menú, portada, llistats, cards, fitxes, modals, packs i fluxos d'inscripció en navegador.
5. Repetir captures amb els mateixos viewports 360, 390, 768, 992 i 1280 px; comparar `computed styles`, errors JS, peticions i FOUC/CLS. Mesurar Lighthouse abans i després en condicions comparables.
6. **Rollback:** restaurar només els cinc PHP anteriors si alguna prova falla: continuen apuntant al monòlit original, que no s'ha modificat.
7. La PR es manté en **draft** i no s'integra a `main` o PROD fins al PASS de les proves anteriors.

[PR separada #1489 — separació completa/experimental de Bootstrap](https://github.com/orgmeriemprismacat-del/verifactu/pull/1489).
