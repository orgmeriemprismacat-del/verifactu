# DEC-WEB-CSS-RENDIMENT-SEO-2026-11-03-03

**Data:** 2026-11-03  
**Estat de decisió:** ACORDADA expressament — aplicar millores de rendiment/SEO tècnic del CSS tenint en compte la separació Bootstrap oficial vs. PrisMa.  
**Implementació:** en branca de la PR #1489; **NO FUSIONADA, NO PROVADA EN NAVEGADOR, NO DESPLEGADA**.

## Context

La separació de CSS aprobada a DEC-WEB-CSS-BOOTSTRAP4-SEPARACIO-2026-11-03-01 i DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02 va establir fitxers font de Bootstrap 4.5.0 oficial intacte, diferències PrisMa, estructura pròpia, i el legacy de compatibilitat que reprodueix el CSS històric. Però el carregador `estructura.min.css` afegeix un salt de descobriment de tres `@import` per a les pàgines que l'utilitzen, i alguns templates injecten estils amb JavaScript o els carreguen des del body.

La responsable sol·licita optimitzar rendiment real de càrrega abans de migrar a Bootstrap 5.3 o 6, sense redissenyar PrisMa ni afectar pagaments, inscripcions, SIF, BD o els fluxos PHP de negoci.

## Acord

1. **Separació de codi font ≠ nombre de fitxers servits.** Mantenir `vendor/bootstrap-4.5.0.min.css` oficial intacte, `prisma-bootstrap-4.5-overrides.css`, `prisma-estructura.css` i `variables.min.css` com a fonts modulars.
2. Servir temporalment un **bundle estable legacy** (`prisma-core-legacy.bundle.css`) sense `@import`, format per concatenació fidel de `variables.min.css`, `bootstrap4-prisma-legacy.min.css` i `prisma-estructura.css`. El mateix ordre de regles de la web actual, sense migrar CSS runtime a Bootstrap oficial ni canviar JS.
3. Conservar el **bundle candidat oficial** (`prisma-core-bootstrap45-preview.bundle.css`) per A/B amb el Bootstrap 4.5.0 oficial + adaptacions, però **no activar-lo** sense paritat visual/computed styles i proves funcionals.
4. Fer que portada, fitxa curs, fitxa pack i llistats curs/pack carreguin el bundle estable **al head**, amb header, responsive header i footer mitjançant `<link>` i `media`, no amb `$('head').append(...)` ni per detecció de User-Agent.
5. Mantenir el CSS específic de cada pàgina dins el `<head>`, carregar Font Awesome un cop i conservar els recursos de fonts existents, avançant el descobriment amb `preconnect`.
6. Treure el preload de `404.min.css` de pàgines ordinàries; la pàgina 404 ha de conservar el seu CSS.
7. Normalitzar una mateixa URL cacheable del core a les entrades auditades: `/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a`, i versions CSS compartides (`curs.min.css?ver=9.3`, `pack.min.css?ver=9.3`, `font-awesome-prisma.min.css?ver=1.2`). `PublicPrismaShell` normalitza les URL antigues de `estructura.min.css` sense duplicar el core ni reordenar el CSS específic del template.
8. Deixar `estructura.min.css` com a carregador de compatibilitat per a plantilles encara no migrades, fins a completar inventari i verificació del 100% de les rutes. No eliminar ni modificar els imports històrics en aquest pas.
9. Fer desplegament FTP només amb **ordre d'assets abans de PHP**, rollback explícit i QA a DEV. No activar directament a PROD.

## Alternatives i justificació

- **Eliminar la separació i tornar al fitxer CSS monolític:** rebutjat; impediria la migració posterior.
- **Servir Bootstrap oficial + quatre CSS via imports en producció:** descartat sense QA perquè augmenta el nombre de peticions, incorpora selectors nous i altera la cascada.
- **Servir un únic CSS per a totes les pàgines (home/cursos/pack/contacte/CDD):** descartat ara; afegeix bytes no utilitzats i es perd modularitat de pàgina.
- **CSS crític inline de manera massiva:** ajornat fins a perfils de Lighthouse/Chrome i política CSP.
- **Canviar al mateix temps el JS o el markup de Bootstrap:** fora d'abast. Collapse, modal, carousel i responsive continuen amb versions i classes existents.
- **Precarregar tots els estils:** descartat; el preload indiscriminat competeix amb recursos LCP.

## Implementació i comprovacions

Punts d'entrada retocats: `web/public/index.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_cursos.php`, `pagina_packs.php`, `web/app/inc/PublicPrismaShell.php`, `PublicContactPage.php`, `PublicGenericContentPage.php`, `PublicCatalogReadOnlyPage.php`, `PublicAccreditationDetailPage.php`.

`web/tests/css-loading-contract.php`: contracte local de deduplicació i enllaços canònics, semàntica de `<head>`, breakpoints i absència de preload 404. `web/tools/build-prisma-css.mjs`: reproducció determinista del bundle. **Afegits al repositori, pendents d'execució des de checkout**.

Auditoria estàtica: CSS de la versió estable en bundle reproduïble (fonts anteriors intactes, sense imports) i cinc plantilles principals sense `headerCSS/footerCSS` ni CSS al `<body>`, amb core CSS de mateixa clau. Reducció *estimada* per pàgina: de 11 a 7 (home, cursos llistat, fitxa curs), de 12 a 8 (packs llistat, fitxa pack), abans de caché i excloent fonts externes.

**No provat:** peticions efectives/transferències comprimides, rendiment LCP/INP/CLS, comparació visual desktop/mòbil, comportament en Safari, hosting, PHP/HTTP E2E, integració PROD. La declaració de directives Apache no certifica l'aplicació efectiva.

## Autorització de desplegament i següents passos

Validar a WEB-DEV amb tests i captures a 360/390/768/992/1280 px, totes les rutes auditades, contactes/inputs, menu mòbil, resum, accordions, modals, capçaleres, carousels i calculadors. Confirmar header HTTP `Content-Encoding`, `Cache-Control`, `Content-Type`, caché repetida i absència de 404. Només després fer PR ready/merge, desplegament progressiu i mesura al web indexable; cap garantia de millora de rànquing.

[Desplegament i QA](../../documentacio/07-operacio-i-desplegaments/WEB-CSS-RENDIMENT-SEO-2026-11-03.md) · [Auditoria inicial](../../documentacio/05-proves-i-evidencies/WEB-CSS-CARREGA-SEO-2026-11-03.md).
