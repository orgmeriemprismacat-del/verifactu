# DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02

> **Actualització DEC-WEB-CSS-RENDIMENT-SEO-2026-11-03-03:** el carregador `estructura.min.css` continua disponible com a fallback (variables → fork legacy → estructura), però les entrades WEB principals i el shell auditats ja apunten al **bundle legacy compilat**, sense `@import`. L'opció oficial `prisma-core-bootstrap45-preview.bundle.css` continua sense activar. Aquesta actualització **supera** els textos inferiors que descriuen `estructura.min.css` com a únic runtime per defecte; les proves d'entorn segueixen pendents. [Decisió de rendiment](DEC-WEB-CSS-RENDIMENT-SEO-2026-11-03-03.md).


**Data:** 2026-11-03  
**Estat decisió:** ACORDADA expressament — separar primer Bootstrap 4 oficial intacte del CSS propi de PrisMa; només després considerar la migració a Bootstrap 5.3 o 6.  
**Estat implementació:** candidat de comparació, **NO ACTIVAT** al carregador estable i no verificat visualment.

## Motiu i abast

La separació física inicial del bloc `estructura.min.css` conservava un fork històric mixt (`bootstrap4-prisma-legacy.min.css`). La responsable prioritza una separació semàntica real que permeti substituir el framework en fases posteriors sense tornar a redissenyar tota la WEB.

La comparativa amb les versions oficials 4.3.1, 4.4.1, 4.5.0, 4.5.3 i 4.6.2 identifica Bootstrap **4.5.0** com la base més propera (també coincideix amb la versió del JS en pàgines auditades). La diferència no és trivial: el CSS històric elimina una gran part de les classes oficials, modifica valors globals, afegeix selectors propis i barreja regles antigues de navegació.

## Acord implementat a la PR de separació

1. Versionar `web/public/css1619773569/vendor/bootstrap-4.5.0.min.css` **idèntic al fitxer oficial** `twbs/bootstrap` tag `v4.5.0`, blob Git `7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086` i llicència MIT al mateix directori.
2. Extreure canvis de selectors i declaracions de PrisMa a `prisma-bootstrap-4.5-overrides.css`, sense editar ni modificar el fitxer oficial.
3. Traslladar el CSS estructural final de PrisMa a `prisma-estructura.css` (7.075 caràcters exactes).
4. Mantenir `variables.min.css` com a font de tokens de PrisMa.
5. Conservar **estil estable** amb `estructura.min.css` com a imports (variables → fork històric → CSS propi), perquè aquest ordre reconstrueix exactament les regles anteriors.
6. Oferir la **candidata** `estructura-bootstrap45-preview.css` amb imports (Bootstrap oficial → variables → overrides → CSS propi), per validar primer des de DevTools en WEB-DEV sense reconfigurar PROD.
7. No activar la candidata com a valor per defecte ni eliminar el fork històric fins a comprovar diferències visuals, computed styles, components JS i compatibilitat responsive. Tampoc canviar encara la versió JS ni el markup Bootstrap.

## Per què no activem el fitxer oficial encara?

La comparació estructural no és una prova de paritat visual. El Bootstrap oficial introduiria selectors inexistents a l'actual fork (p. ex. estils bàsics de `.table`, utilitats i variants de graella), i propietats que l'original havia eliminat. La candidata conté les modificacions identificades, però la diferència de CSS **no pot desactivar automàticament** tots els selectors oficials sobrants. Cal comprovació de pantalles i rebutjar regressions abans de substituir l'entrada estable.

## Alternatives descartades o ajornades

- Substitució directa del fork per Bootstrap 4.5.0 sense overrides: descartada, canvia l'estètica.
- Copiar en bloc tot el CSS antic com a override: descartada, seguiria duplicant el framework amb un altre nom.
- Migració immediata a 5.3/6: ajornada fins a completar el baseline visual de 4.5.0.
- Eliminar ara els selectors històrics no utilitzats: ajornat fins a tenir inventari i proves.

## Validació i traçabilitat

**VERIFICAT ESTÀTICAMENT:** oficial amb SHA blob intacte, separació `legacy + prisma-estructura` fidel a `main`; comprovador sense dependències `web/tools/check-bootstrap45-css-split.mjs` incorporat. La candidata inclou aproximadament 426 regles de sobreescriptura i ajustos puntuals de compatibilitat; el nombre de regles no representa certificació visual.

**PENDENT:** executar el comprovador en checkout amb Node, comparar captures i computed styles en WEB-DEV, provar components de Bootstrap, validar import HTTP/CSP i acceptació visual abans del canvi de punt d'entrada. Estat documental, implementació de candidat, prova i desplegament són diferents.

[Auditoria comparativa](../../documentacio/05-proves-i-evidencies/WEB-CSS-COMPARATIVA-BOOTSTRAP4-OFICIAL-2026-11-03.md) · [Procediment d'avaluació de candidata](../../documentacio/07-operacio-i-desplegaments/WEB-CSS-BOOTSTRAP45-OFICIAL-PREVIEW-2026-11-03.md).
