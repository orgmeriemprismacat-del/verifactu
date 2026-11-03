# DEC-WEB-CSS-BOOTSTRAP4-SEPARACIO-2026-11-03-01

> **Actualització posterior, 03/11/2026:** la separació semàntica del Bootstrap **oficial** es desenvolupa en la [decisió DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02](DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02.md). Els 7.075 caràcters de CSS propi s'han traslladat a `prisma-estructura.css`, i `estructura.min.css` és ara un carregador d'imports. El fork legacy es manté en producció candidata estable; el CSS oficial només a preview. Els passos de la primera fase següents es conserven com a antecedent de l'extracció.


**Data:** 2026-11-03  
**Estat de la decisió:** ACORDADA expressament per la responsable (separar Bootstrap 4 d'`estructura.min.css`, preservar l'estètica de PrisMa i definir variables pròpies).  
**Abast:** WEB, capa de presentació, sense canviar fluxos, JS, dades, inscripcions ni SIF/PAY.

## Context i font auditada

- `web/public/css1619773569/estructura.min.css`: 115.604 caràcters en el punt de partida, SHA blob GitHub `6b9812f0785d123245a6e8d75fb8dff4cd4960b4`.
- El fitxer començava amb `@import url(variables.min.css?ver=2.4);`, seguit d'un gran bloc Bootstrap 4 **ja personalitzat** (colors, tipografia, CSS custom properties i algunes regles PrisMa intercalades), i acabava amb regles específiques de PrisMa.
- No és una còpia intacta de Bootstrap 4.5.0; no s'ha de representar com a CSS oficial de tercers sense modificacions.
- Ja existia `variables.min.css`, amb noms històrics. Cal introduir tokens semàntics propis sense forçar un canvi visual simultani.

## Decisió i implementació

1. Extreure sense reordenar **108.490 caràcters** de CSS Bootstrap 4 històric personalitzat a `web/public/css1619773569/bootstrap4-prisma-legacy.min.css`.
2. Conservar **7.075 caràcters** de CSS específic de PrisMa a `estructura.min.css`, darrere dels imports: variables → Bootstrap 4 de compatibilitat → PrisMa. És una etapa compatible: el bloc separat encara inclou personalitzacions històriques que caldrà classificar posteriorment.
3. Centralitzar tokens de marca `--prisma-*` a `variables.min.css` i fer que 13 variables antigues importants deleguin als nous tokens amb valors CSS inicials equivalents.
4. Invalidar la caché als punts d'entrada WEB coneguts (shell comú, portada i fitxa de curs).
5. **No** canviar el CSS a Bootstrap 5.3/6, no canviar classes de markup, JavaScript de Bootstrap 4 ni comportaments de modal/accordion/carousel en aquesta tasca.

La prova estàtica de l'extracció constata que `bootstrap4-prisma-legacy.min.css` concatenat amb les regles conservades a `estructura.min.css` reprodueix exactament la seqüència original de regles (excloent la capçalera d'imports). Es comprovà l'equilibri de claus del tall i la presència dels àlies de variables.

## Alternatives

- **CSS Bootstrap 4.5 oficial separat + sobreescriptures:** rebutjat ara perquè el fitxer original havia modificat també regles internes, amb risc de regressions visuals.
- **Canviar immediatament tots els templates a múltiples `<link>`**: ajornat; hi ha entrades originals múltiples i cal inventariar-les abans d'eliminar l'adaptador `@import`.
- **Migrar directament a Bootstrap 5.3 o 6:** fora d'abast; requereix inventari de classes i plugins JavaScript, paritat visual i proves de regressió.
- **Deixar CSS monolític:** rebutjat perquè dificulta les actualitzacions de framework.

## Criteris de validació i límits

- **DOCUMENTAT / IMPLEMENTAT:** en branca de treball, pendent de merge.
- **VERIFICAT ESTÀTICAMENT:** delimitació dels dos blocs, concatenació fidel, variables amb colors originals i tres referències de caché actualitzades.
- **NO PROVAT EN NAVEGADOR / NO VERIFICAT AL HOSTING / NO DESPLEGAT:** no afirmar equivalència visual completa fins a captures comparatives i regressió en WEB-DEV.
- Revisar especialment capçalera, mòbil, pàgina principal, fitxa de curs, CDD, packs, perfils, tastets, formularis, modals, accordions i carousels. Confirmar peticions HTTP 200 de tots tres CSS.
- No eliminar encara la capa legacy ni les variables històriques: altres CSS de PrisMa les segueixen consumint.

**Procediment de desplegament i QA:** [WEB-CSS-SEPARACIO-2026-11-03.md](../../documentacio/07-operacio-i-desplegaments/WEB-CSS-SEPARACIO-2026-11-03.md).
