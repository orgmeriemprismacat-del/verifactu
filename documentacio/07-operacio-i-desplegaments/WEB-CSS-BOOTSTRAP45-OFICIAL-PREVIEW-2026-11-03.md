# WEB-DEV · Validació del Bootstrap 4.5.0 oficial + CSS PrisMa (03/11/2026)

> **Actualització de rendiment (03/11/2026):** les entrades principals han passat a enllaçar `prisma-core-legacy.bundle.css` per evitar imports, i `estructura.min.css` resta de fallback. La candidata de Bootstrap oficial continua **NO ACTIVADA**. Aquest procediment A/B és complementari al [nou runbook de desplegament del bundle legacy](WEB-CSS-RENDIMENT-SEO-2026-11-03.md), que preval per a l'FTP WEB-DEV.


## Què està preparat (NO activat per defecte)

El CSS compartit de PrisMa està separat en:
- `public/css1619773569/vendor/bootstrap-4.5.0.min.css` — Bootstrap 4.5.0 **oficial intacte** (160.403 caràcters; blob `7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086`).
- `public/css1619773569/vendor/bootstrap-4.5.0.LICENSE` — llicència MIT del mateix tag.
- `public/css1619773569/prisma-bootstrap-4.5-overrides.css` — només les declaracions afegides/modificades respecte l'oficial i ajustos explícits; 28.738 caràcters, 426 regles de diferència detectades.
- `public/css1619773569/prisma-estructura.css` — CSS estructural de PrisMa, extret sense canviar cap regla (7.075 caràcters).
- `public/css1619773569/variables.min.css` — tokens `--prisma-*` i variables històriques, amb valors equivalents.
- `public/css1619773569/bootstrap4-prisma-legacy.min.css` — fork anterior de comparació i rollback.
- `public/css1619773569/estructura.min.css` — **carregador estable** (variables → legacy → Prisma).
- `public/css1619773569/estructura-bootstrap45-preview.css` — **carregador candidat** (vendor oficial → variables → overrides → Prisma).

El fitxer oficial no s'ha editat; el JavaScript del framework es manté a 4.5.0. No s'ha tocat cap PHP d'activació de prova, ni es canvien classes o rutes.

## Checks estàtics

Comprovar en un checkout de la branca:

```bash
node web/tools/check-bootstrap45-css-split.mjs
```

El comprovador verifica SHA Git (CSS oficial, legacy, regles pròpies), imports de la versió estable i de la candidata, i que les declaracions històriques que difereixen de l'oficial existeixin als overrides. **No comprova** equivalència visual, cascada CSS completa, transicions, media queries en l'entorn real ni funcionament JS.

El comparador en aquest desenvolupament ha verificat separació reversible de la via estable (legacy + Prisma = regles originals de `main`), i integritat del CSS oficial. L'execució del nou script des d'un checkout, i el seu resultat, són pendents de registrar.

## FTP WEB-DEV

1. Fer backup de CSS i dels entrypoints; mantenir una sortida de rollback.
2. Pujar `vendor/bootstrap-4.5.0.min.css`, `vendor/bootstrap-4.5.0.LICENSE` si s'escau, `prisma-bootstrap-4.5-overrides.css`, `prisma-estructura.css` i `estructura-bootstrap45-preview.css` (crear subdirectori `vendor/`).
3. Pujar el CSS legacy separat, `variables.min.css` i després `estructura.min.css`, més els tres PHP amb query de versió de caché (quan es publiqui la PR estable).
4. Confirmar que els imports del carregador estable es resolen amb HTTP 200 i content-type CSS.
5. Confirmar que els quatre imports de la candidata també es resolen amb HTTP 200 i sense errors CSP.
6. No apuntar cap template de producció directament a la candidata.

## Comparació visual DEV via Chrome DevTools

1. Visitar la pàgina de WEB-DEV i capturar screenshot, amplada i alçada, computed styles rellevants i errors JS/Network amb la versió estable.
2. A **Elements** canviar només l'`href` de l'entrada CSS que contingui `/estructura.min.css` a `/css1619773569/estructura-bootstrap45-preview.css?ver=1.0`. Esperar que carreguin els imports.
3. Fer la mateixa captura abans/després amb viewport idèntic; provar efectivament interaccions, no únicament HTML estàtic.
4. Recarregar la pàgina per recuperar la versió estable (el canvi és local al navegador i no altera el servidor).
5. Registrar cada diferència a la PR abans de plantejar el canvi de runtime.

**Matriu mínima de paritat:** portada i cursos; fitxa de curs i vídeo/imatge; catàleg de competència digital; cards, filtres i resums; contacte/registre/formularis; capçalera i menú responsive; metodologia i reconeixements (accordions); modal del resum, login, alertes i feedback; carousels; taules i pàgines CMS; perfils professionals i tastets; descompte de grup. Fer proves a 360/390, 768, 992 i 1280 px i amb teclat.

## Discrepàncies a solucionar abans d'activar

- **Selectors oficials nous:** el vendor inclou regles antigament absents (`.table`, `.display-*`, algunes utilitats de graella i més variants de media). Poden crear regressions no resoltes pels overrides.
- **Propietats eliminades al fork:** determinades declaracions oficials no existien en l'antic CSS. Per a focus, select i icones de carrusel hi ha adaptacions inicials explícites; resta de casos pendents de QA.
- **Cascada i especificitat:** el diffs és estàtic, agrupació de selectors i reordenació podrien canviar el resultat en un DOM real.
- **Components JS:** Collapse, Modal, Dropdown, Carousel, form validation i compatibilitat de navbar han de validar-se també funcionalment.
- **Performance:** `@import` en cascada genera càrregues successives. Després de paritat convindrà passar a `<link>` explícits o bundle de producció, sense canviar el codi de negoci.

## Condició per a canviar el carregador estable

Només després de proves visualment equivalents en WEB-DEV, sense regressions funcionals ni CSS 404, s'actualitzarà `estructura.min.css` perquè importi vendor oficial, variables, overrides i Prisma. Cal una PR/commit de promoció, nova versió de caché i pla de rollback verificat.

**No confondre:** candidat implementat ≠ visualment verificat ≠ fusionat a main ≠ desplegat.

[Decisió](../../00-control/01-governanca/DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02.md) · [Diferències identificades](../05-proves-i-evidencies/WEB-CSS-COMPARATIVA-BOOTSTRAP4-OFICIAL-2026-11-03.md).
