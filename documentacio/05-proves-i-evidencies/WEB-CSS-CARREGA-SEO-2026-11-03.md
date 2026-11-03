# WEB-DEV · Auditoria de càrrega CSS, rendiment i impacte SEO (03/11/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Branca:** `refactor/web-css-bootstrap4-separacio-20261103` (PR #1489)  
**Estat:** revisió ESTÀTICA de fitxers/plantilles. Cap prova de Lighthouse, Chromium, Network o hosting; no hi ha evidència de temps reals ni resultat PageSpeed. No confondre estimacions de mida del repositori amb bytes comprimits transferits. No s'ha modificat l'entrada CSS activa.

## 1. Diagnòstic

### Importació del CSS principal

`estructura.min.css` conté només:

```css
@import url(variables.min.css?ver=2.5);
@import url(bootstrap4-prisma-legacy.min.css?ver=1.0);
@import url(prisma-estructura.css?ver=1.0);
```

Aquest wrapper introdueix **una capa de descobriment**: el navegador no veu les tres dependències fins que rep i interpreta `estructura.min.css`. Les tres declaracions són al mateix fitxer i no representen necessàriament tres nivells estrictament consecutius: els recursos es poden demanar en paral·lel un cop descoberts. Aquests CSS bloquegen la renderització inicial mentre siguin necessaris per pintar.

La candidata oficial `estructura-bootstrap45-preview.css` introdueix la mateixa capa, ara amb **quatre imports** (vendor → variables → overrides → estructura).

**Solució:** conservar els fitxers font modulars per a manteniment, però compilar el CSS principal perquè el navegador descarregui **un únic arxiu amb les regles en el mateix ordre**. No confondre separació de fonts amb nombre de peticions finals.

### Entrades PHP verificades

- `web/public/index.php`: `estructura.min.css?ver=6.4`; `header.min.css` + `header_mbl.min.css` o `header_wind.min.css` i `footer.min.css` **injectats amb jQuery** cap al final del document; `home.min.css`, `curs.min.css`, `font-awesome-prisma.min.css`, precàrrega de `404.min.css`; fonts Google. `prisma-resum.css` només amb flag DEV.
- `web/public/pagina_curs.php`: estructura + CSS de capçalera/peu injectats amb JS + `curs.min.css`, `info.min.css`, Font Awesome, CSS 404 i fonts.
- `web/public/pagina_pack.php`: mateix patró, afegint `pack.min.css`.
- `web/app/inc/PublicPrismaShell.php`: injecta directament al `<head>` estructura, capçalera, CSS responsive amb `media`, peu, icones i fonts si no existien.
- `web/app/inc/PublicContactPage.php`: carrega explícitament estructura, header, responsive, footer, Font Awesome, contacte i recuperació de formulari.
- `web/app/inc/PublicCatalogReadOnlyPage.php`: CSS de CDD, `pagina.min.css`, resum i shell segons ruta.
- `web/app/inc/PublicGenericContentPage.php`: estructura + pàgina + full complementari i shell compartit.

### Reutilització de caché inconsistent

La mateixa ruta CSS `/css1619773569/estructura.min.css` es referencia com a:
- `?ver=6.4` a portada, curs i shell de la branca;
- `?ver=5.5` a `pagina_pack.php`;
- `?ver=6.3` a `PublicContactPage.php`;
- sense `?ver=` a `PublicGenericContentPage.php` i algunes pàgines de catàleg.

Aquests URLs són claus de caché diferents per al mateix recurs: un usuari pot haver de descarregar novament el mateix CSS al navegar. `curs.min.css` també apareix amb `?ver=8.4`, `8.1` i `7.0` segons la plantilla. Unificar versió per contingut amb un manifest d'assets, no versions arbitràries per pàgina.

### Recursos sobrants o descobriment tardà

1. `404.min.css` es precàrrega a portada, curs i pack, fins i tot per a URL normals. És petit (~285 caràcters), però el preload és innecessari fora d'una pàgina d'error; eliminar-lo d'aquestes plantilles.
2. Header/footer es demanen a partir de JS després de parsejar part important de l'HTML. Descobriment tardà i possible FOUC/CLS. Carregar-los amb `<link rel="stylesheet">` al `<head>`, amb `media` per mòbil/escriptori i sense sniffing de User-Agent.
3. Google Fonts es carrega amb moltes variants; inventariar pesos realment utilitzats, fonts de reserva i `font-display`. No eliminar pesos sense comprovació visual.
4. Alguns fitxers anomenats `.min.css` no estan minificats del tot (`home.min.css` ~23.332 caràcters).
5. No crear un paquet únic gegant per a totes les pàgines: CSS de home, cursos, packs i CDD ha de carregar-se segons la pàgina. Però mantenir un **core compartit, cacheable**.

## 2. Volum estàtic estimat per pàgina (font no comprimit)

Estimació segons caràcters CSS del repositori, un únic CSS responsive de capçalera per dispositiu i els recursos que la plantilla pot carregar. No són descàrregues reals ni temps.

| Pàgina | Peticions CSS aproximades | Caràcters CSS (aprox.) |
|---|---:|---:|
| Home mòbil | 11 | 165.160 |
| Home escriptori | 11 | 161.446 |
| Curs mòbil | 11 | 156.522 |
| Pack mòbil | 12 | 157.557 |

Si s'activa `prisma-resum.css` al DEV, afegir fins a una petició i ~4.990 caràcters. Fonts Google externes i dades reals de compressió/caché no incloses.

**Fonts del core estable:** variables (~5.086), Bootstrap personalitzat legacy (~108.490), estructura PrisMa (~7.075), wrapper (~137). Són quatre recursos HTTP pel core en absència de caché. Amb bundle en fitxer únic, serien **1** sense `@import`, reduint tres peticions del core. El total d'asset requests de les plantilles auditades passaria de ~11 a ~8 (i ~12 a ~9), mantenint la resta igual.

**Vendor candidat:** Bootstrap oficial 4.5.0 (~160.403), overrides (~28.738), variables (~5.086), estructura (~7.075), wrapper. El bundle candidat és més gran que el legacy perquè l'oficial incorpora selectors i utilitats que l'històric havia retallat. La paritat visual encara no està verificada.

## 3. Caché i compressió

El fitxer `web/public/.htaccess` declara `ExpiresByType text/css "access plus 1 month"`, `AddOutputFilterByType DEFLATE text/css` i regles `mod_gzip` condicionals. Cal verificar **en servidor** `Content-Encoding`, `Cache-Control`, `ETag` i `Content-Type`; l'existència de directives no acredita aplicació efectiva. No es pot exigir `immutable` ni un any de caché abans que les URL de fitxers siguin versionades per contingut.

## 4. Mesura SEO i Core Web Vitals

Els molts CSS **no són una penalització de posicionament directa**; el retard en renderització i canvis visuals poden afectar LCP i CLS. Objectius Google de bon rendiment en dades reals, percentil 75: **LCP ≤ 2,5 s**, **INP ≤ 200 ms**, **CLS ≤ 0,1**. Aquests valors no s'han mesurat encara a PrisMa. El rendiment s'hauria d'analitzar en la web indexable (PROD/PRE segons permisos), no inferir-lo només des del DEV `noindex`.

Fonts oficials:
- https://web.dev/articles/critical-rendering-path/page-speed-rules-and-recommendations — evitar `@import`.
- https://web.dev/learn/performance/optimize-resource-loading — CSS crític, precàrrega i càrrega de recursos.
- https://developers.google.com/search/docs/appearance/page-experience — experiència de pàgina i classificació.
- https://developers.google.com/search/docs/appearance/core-web-vitals — mètriques LCP, INP, CLS.

## 5. Opció de bundle creada a la mateixa branca — SENSE ACTIVAR

S'han afegit dos arxius CSS compilats (font modular intacta):

- `web/public/css1619773569/prisma-core-legacy.bundle.css`: concatenació en ordre variables → Bootstrap personalitzat legacy → estructura PrisMa. **Sense imports**, fidel a les regles del core actual. ~120,8 mil caràcters.
- `web/public/css1619773569/prisma-core-bootstrap45-preview.bundle.css`: Bootstrap 4.5 oficial → variables → overrides → estructura. **Sense imports**, i **encara no validat visualment**. ~201,4 mil caràcters.
- `web/tools/build-prisma-css.mjs`: generador determinista **sense dependències npm**, amb `--write` per regenerar i mode per defecte de comprovació; preparat per executar des del checkout i guardar el resultat versionat. No requereix Node ni CI al hosting (FTP només copia estàtics).

**Actualització després d'aprovar l'optimització:** els PHP de les cinc entrades principals i els renderitzadors públics auditats **ja enllacen el bundle legacy** a la PR #1489. Vegeu [decisió de rendiment](../../00-control/01-governanca/DEC-WEB-CSS-RENDIMENT-SEO-2026-11-03-03.md) i [runbook de desplegament](../07-operacio-i-desplegaments/WEB-CSS-RENDIMENT-SEO-2026-11-03.md). No s'ha executat Node ni proves browser/hosting; això no acredita desplegament.

## 6. Prioritats i criteris d'acceptació

**P0 — abans d'activar:** A/B en navegador entre `estructura.min.css` i `prisma-core-legacy.bundle.css`, mateix CSS computed per pàgines representatives, sense regressions responsive, modal/accordions/carousels ni 404 CSS; verificar caché i compressió al hosting.

**P1 — canvi de rendiment a WEB-DEV:** substituir els entrypoints auditats pel bundle legacy *només quan passi paritat*, consolidar versions de CSS en una única font de veritat, eliminar preload 404 de pàgines normals i carregar header/footer amb links estàtics al head. Separar aquests canvis en commits i proves independents per poder atribuir regressions.

**P2 — neteja:** minificar CSS de secció, auditar CSS no usat real amb Chrome Coverage (incloent components dinàmics, no eliminar per coincidència de selector), revisar Font Awesome, Google Fonts, i mesurar FCP/LCP/CLS amb 3+ execucions repetibles mobile/desktop. Conservar la caché del CSS compartit en navegació entre pàgines.

**P3 — framework:** només després de paritat del legacy i de la candidata Bootstrap 4.5 oficial+overrides, promocionar el bundle oficial i, independentment, preparar migració 5.3/6. No barrejar l'actualització del framework amb la reestructuració del loading.

**No desplegat / no verificat**: cap d'aquestes millores declara incidència SEO numèrica ni guanys de mil·lisegons fins a mesura real.
