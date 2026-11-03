# WEB · Comparativa del CSS de PrisMa amb Bootstrap 4 oficial (03/11/2026)

> **Actualització posterior de la mateixa PR:** ja s'ha fet el pas de preparació del vendor oficial i overrides, sense activació a la WEB. [Arquitectura candidata i limitacions](../../00-control/01-governanca/DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02.md). Un comprovador estàtic addicional ha contrastat que els overrides cobreixen **590 diferències efectives** de declaracions del fork respecte de Bootstrap 4.5.0 oficial; zero no cobertes en aquest comparador. Això no resol les regles noves de l'oficial ni equival a QA visual.


## Estat i fonts

**Tipus de verificació:** anàlisi **estàtica** del contingut CSS; **NO** és una prova visual ni una certificació d'equivalència de cascada en navegador.

- Fitxer de partida (`main`): `web/public/css1619773569/estructura.min.css`, SHA de blob **`6b9812f0785d123245a6e8d75fb8dff4cd4960b4`**, 115.604 caràcters. El bloc històric sense l'import inicial ni els últims 7.075 caràcters propis s'ha extret, **sense alterar-ne el contingut**, a `bootstrap4-prisma-legacy.min.css` (108.490 caràcters).
- Bootstrap oficial: `twbs/bootstrap/dist/css/bootstrap.min.css` de cada versió, sense modificar. Fonts canòniques: [4.3.1](https://github.com/twbs/bootstrap/blob/v4.3.1/dist/css/bootstrap.min.css), [4.4.1](https://github.com/twbs/bootstrap/blob/v4.4.1/dist/css/bootstrap.min.css), [4.5.0](https://github.com/twbs/bootstrap/blob/v4.5.0/dist/css/bootstrap.min.css), [4.5.3](https://github.com/twbs/bootstrap/blob/v4.5.3/dist/css/bootstrap.min.css), [4.6.2](https://github.com/twbs/bootstrap/blob/v4.6.2/dist/css/bootstrap.min.css).
- SHA blobs oficials: 4.3.1 `92e3fe871295c44f8fa58ddc7ac242463f13e6bd`; 4.4.1 `86b6845bc342029a92ad908781435f95f000fabb`; 4.5.0 `7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086`; 4.5.3 `286cde4c09d7369f8cd6cbb3e93c42243754fd56`; 4.6.2 `83a71b1f50721c12da8e13b8d476cad8ec471e92`.
- La WEB utilitza JavaScript Bootstrap 4.5.0 als punts d'entrada auditats. El CSS històric és més proper a la versió oficial **4.5.0**, però no és íntegre ni es pot substituir directament.

## Comparació de selectors (aproximada)

Es van extreure regles CSS, contexts `@media`, selectors individuals de regles agrupades i mapes de declaracions per selector. Es compararen propietats/valors amb els de les versions oficials. Per aquesta primera passada no s'equiparen totes les sintaxis equivalents (`[type="text"]` vs `[type=text]`, múltiples ordre de selectors, expressions CSS equivalents, minificació); les xifres **no** representen diffs semàntics perfectes i els selectors «absents» s'han de validar abans d'inferir funcionalitat perduda.

| Referència oficial | Selectors comuns | Coincidències de declaracions | Selectors comuns modificats | Exclusius a PrisMa | Exclusius a l'oficial |
|---|---:|---:|---:|---:|---:|
| 4.3.1 | 1.511 | 1.172 | 339 | 196 | 1.190 |
| 4.4.1 | 1.546 | 1.224 | 322 | 161 | 1.219 |
| **4.5.0** | **1.582** | **1.275** | **307** | **125** | **1.190** |
| 4.5.3 | 1.579 | 1.265 | 314 | 128 | 1.197 |
| 4.6.2 | 1.571 | 1.239 | 332 | 136 | 1.228 |

Nota: en aquesta comptabilització, PrisMa té 1.707 claus selector+context; el Bootstrap oficial 4.5.0 en té 2.772. Dins dels selectors comuns hi ha diferències de declaracions amb valors equivalents, especialment `#fff` versus `var(--bg-white)`, i variacions de la minificació.

## Diferències rellevants (Bootstrap oficial 4.5.0 → PrisMa històric)

| Àmbit | Oficial | PrisMa | Risc de substitució directa |
|---|---|---|---|
| `body` | text `#212529`, fons blanc, line-height `1.5` | text `var(--text-dark-gray)` (`#505050`), fons `#FBFBFB`, line-height `24px`, `overflow-x:hidden!important` | Alt: to de pàgina, tipografia i flux horitzontal |
| Titulars `h1` | `font-size:2.5rem`, `font-weight:500`, marges Bootstrap | `font-size:2.14rem`, `font-weight:700`, marge `2rem 0 3rem`, `position:relative`, línia `h1::before` pròpia | Alt: jerarquia i distàncies |
| Titulars `h2`–`h6` | pes `500`, marges `0 0 .5rem` | pes `700`, marges `.83em` | Alt: espai i alçada de blocs |
| Enllaços | `#007bff`, subratllat al hover | `#496BAA`, hover `#3D5A92`, sense subratllat | Mitjà-alt: identitat |
| Paràgrafs | `margin-bottom:1rem` | `.67rem` | Mitjà: ritme vertical |
| `.form-control` | alçada calculada `calc(1.5em + .75rem + 2px)`, padding `.375rem .75rem`, color `#495057` | alçada `35px`, padding `6px 12px`, color `#555`, ombra interior i transicions personalitzades | **Alt**: formularis, espaiats i etiquetes |
| `.form-control:focus` | focus amb `box-shadow:0 0 0 .2rem rgba(0,123,255,.25)` | borda focus `var(--color-label-input-hover)`, sense la mateixa ombra | Mitjà: estil de focus i accessibilitat |
| `.modal.show` | sense aquesta regla explícita | `display:flex!important;align-items:center;justify-content:center` | **Alt**: posicionament modal |
| `.modal-danger` | inexistent | fins a 500px i capçalera de perill pròpia | Mitjà |
| `.nav-tabs>li`, `.navbar-toggle` | inexistents amb aquestes formes | regles de compatibilitat o maquetació heretada | Alt a navegació, sobretot mòbil |
| `.table` general | inclou `width`, `margin`, color i estil base de cel·les | només hi ha regles `.table` de print i altres contextos; **no** el bloc general equivalent | **Alt**: estils de taules si s'importa el CSS oficial |
| Graella | classes responsive de 4.5.0 més completes | es conserven `.row`, `.container` i múltiples `.col-*`, però falten altres variants (p.ex. `.col-sm-12`) | Alt si apareixen classes noves o estratègies de layout noves |
| Complements PrisMa | inexistents | `.color-prisma`, `.background-prisma`, `.boto-blau`, `#carouselPerfiles`, i moltes altres regles intercalades | Molt alt si no es traslladen |

Les comparacions de valors són del **bloc original històric**, no dels 7.075 caràcters específics ja extrets al final ni del CSS complementari de pàgines. Per a l'anàlisi efectiva en navegació també cal comparar cascada i especificitat de tot el conjunt.

## Observacions arquitectòniques

1. Dins el bloc històric, canvis de marca, ajustos estructurals i regles de compatibilitat antigues **estan intercalats** amb el CSS de Bootstrap. L'extracció feta conserva visualment l'ordre, però **no** és encara la separació semàntica definitiva `vendor pur` / `overrides PrisMa`.
2. Substituir-lo ara per `bootstrap.min.css` oficial faria aparèixer regles fins ara absents (`.table`, `.display-*`, utilitats de graella, etc.) i faria desaparèixer personalitzacions que afecten tots els elements. No suposar que aquestes absències són errors: cal veure si tenen ús real.
3. Alguns selectors difereixen sintàcticament però són equivalents. No reproduir mecànicament totes les «307 modificacions» com 307 overrides; cal normalitzar valors i regles, agrupar per component i provar.
4. Bootstrap 4.6.2 és l'última versió publicada de la branca 4, però canviar-la en aquesta PR barreja actualització de framework i refactor. Cal tractar-ho en una altra branca amb QA.

## Pla d'acció verificable

**Fase 1 — completada en branca:** preservar fidelment el runtime amb `bootstrap4-prisma-legacy.min.css` + CSS propi + tokens. Comparació estructural exacta i variables intactes.

**Fase 2 — pendent:** construir una comparació més precisa amb normalització semàntica de selectors/valors; inventariar els selectors que utilitzen els templates HTML/PHP i JS; prioritzar `body/h1–h6`, formularis, modals, taules, navbar, i utilitats responsive; preparar un fitxer `prisma-bootstrap-overrides.css` amb les regles diferenciades.

**Fase 3 — pendent:** fer un desplegament experimental a WEB-DEV amb Bootstrap 4.5.0 oficial intacte + overrides i comparar captures/DOM/computed-style amb la versió legacy; no canviar totes les pàgines de cop ni activar compra/inscripció per aquesta tasca.

**Fase 4 — posterior:** només després de paritat visual, estudiar actualització a 4.6.2 / migració a 5.3 o 6, amb anàlisi de plugins JS (Collapse, Modal, Carousel, Dropdown) i l'impacte de classes i atributs.

## Estat

- **FONT OFICIAL CONSULTADA:** GitHub `twbs/bootstrap`, versions i blobs indicats.
- **AUDITORIA ESTÀTICA REALITZADA:** comparació de selectors/propietats.
- **NO IMPLEMENTAT:** substituir la base històrica per CSS oficial intacte; no canviar-ne el runtime abans de provar-ho.
- **NO PROVAT:** regressió visual, Chrome, resolució de CSS computat, HTTP a WEB-DEV.
