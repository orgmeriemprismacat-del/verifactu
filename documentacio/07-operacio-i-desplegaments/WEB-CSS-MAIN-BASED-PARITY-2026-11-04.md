# WEB · Candidata SEO CSS sobre main actual (04/11/2026)

**Branca:** `refactor/web-css-core-main-20261104`  
**Base exacta:** `a20fb920617cdf56fd8f7fd084b0eca486a42579` (inclou els canvis de CDD, formularis, tastets, contacte, mailing i vídeo disponibles a la creació).  
**Estat:** PR candidata per a QA, **NO MERGE / NO FTP / NO PROD**.

## Motiu

La PR #1489 havia quedat més de 160 commits darrere de `main` i alterava simultàniament la manera de carregar Bootstrap, la capçalera responsive i diverses rutes del shell, amb risc de perdre funcionalitats recents. Es construeix aquesta fase mínima **directament sobre main** per separar la verificació del bundle de la refactorització semàntica i dels canvis responsive.

## Què fa aquesta fase i què no fa

- Còpia fidel del bloc històric de Bootstrap modificat (`bootstrap4-prisma-legacy.min.css`) i dels estils estructurals (`prisma-estructura.css`). El monòlit original `estructura.min.css` **no es toca**: continua servint les rutes que encara l'usen.
- `variables.min.css` incorpora 19 tokens nous i àlies compatibles; els **151 valors històrics** han estat comparats amb `main` i tots resolen al mateix valor.
- `prisma-core-legacy.bundle.css` és concatenació exacta de variables, bloc legacy i estructura, en el mateix ordre i sense `@import`. **SHA git blob `cb0b6e725b7d66f0ae951b72ee7a4a13b45e90ee`**.
- Les cinc entrades de portada, cursos/pack (llistats i fitxes) canvien **una sola URL**: `/css1619773569/estructura.min.css?ver=...` per `/css1619773569/prisma-core-legacy.bundle.css?ver=cb0b6e72`. S'ha contrastat programàticament que és l'única diferència en cadascun dels cinc PHP. Així es preserven **literalment** JS, cookies, JSON-LD, checkout, sliders, CDD, menú i detecció User-Agent actuals.
- L'asset oficial `vendor/bootstrap-4.5.0.min.css` queda intacte i sense cap enllaç actiu a producció; els `prisma-bootstrap-4.5-overrides.css` continuen essent **candidata A/B futura no certificada**.
- L'original `estructura.min.css` i els CSS originals de pàgina no es reescriuen en aquesta fase. S'evita deliberadament activar alhora transformació responsive, moviment de CSS del `body` al `head` o canvi de versions dels CSS secundaris.
- Aquesta fase elimina la dependència del `@import` del core en els cinc punts d'entrada, però **NO optimitza totes les rutes** ni elimina el CSS heretat d'inscripcions, pagaments o CMS.

## Abast real del guany de càrrega

Comparant aquesta branca amb el `main` actual, l'antic CSS principal requereix **`estructura.min.css` més una petició `@import variables.min.css`** si no existeix caché (dues peticions CSS). El bundle redueix aquest **core de 2 a 1 petició**, no de 4 a 1; la xifra 4 a 1 de l'auditoria de la PR #1489 feia referència a un wrapper experimental de tres imports, **no** al monòlit de `main`. El header/footer i els CSS específics de cada pàgina no es modifiquen en aquesta fase.

Cap de les tres fonts CSS concatenades (`variables.min.css`, `bootstrap4-prisma-legacy.min.css`, `prisma-estructura.css`) conté `url(...)` ni `@import` interns, de manera que la concatenació no canvia rutes relatives d'imatges o fonts. La prova `css-core-main-parity.mjs` impedeix introduir-les sense una revisió futura.

Aquestes són equivalències i estimacions estàtiques, no mètriques LCP ni transferències comprimides reals.

## Evidències estàtiques de la creació

- `estructura.min.css` de `main` tenia SHA `6b9812f0785d123245a6e8d75fb8dff4cd4960b4`, i el seu cos després de l'únic import coincideix exactament amb `bootstrap4-prisma-legacy.min.css + prisma-estructura.css`.
- `variables.min.css` de `main` tenia SHA `3f005e3d619c1e3f4487f9e5046b27e2476b973e`, i les 151 variables tenen valors semàntics idèntics després de l'addició de 19 tokens. L'original està custodiat a `web/tests/fixtures/css-variables-prisma-before-tokens.css`; el comprovador compara automàticament **els 151 valors resolts** amb el fixture en cada execució.
- Bootstrap oficial tag `v4.5.0`: SHA `7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086`.
- Cada HTML/PHP nou és exactament el de `main` amb **una sola substitució de URL**. No es traslladen les implementacions obsoletes de CDD de la PR #1489.
- `web/tests/css-core-main-parity.mjs` (Node >=18, sense dependències) comprova concatenació, hash del bundle, vendor intacte, variables i cinc punts d'entrada. Aquest test s'ha afegit al repo, però **l'execució CLI en checkout complet queda pendent**.

## Deute existent, deliberadament fora d'abast

- Vuit variables CSS antigues amb referències no definides (entre elles tres typos de regal `nomcurss`), i declaracions `height.:auto` i `var(--bg-white)3cd`. La reparació podria canviar l'estètica: requerirà una PR distinta, proves visuals i contrast amb el disseny original.
- El Bootstrap oficial inclou selectors i colors absents al fork; l'alternativa oficial no és encara visualment equivalent.
- Els checks GitHub Actions dels commits de main i de l'antiga PR també han fallat ràpidament; sense logs no es pot afirmar si són errors del codi o limitacions del runner.
- Aquesta branca no elimina la càrrega amb jQuery dels CSS de capçalera/peu. La proposta de fer-ho s'avalua després de tenir un baseline del bundle amb paritat.

## Preflight obligatori del servidor

**Risc de desincronització repositori ↔ FTP:** abans de pujar res, descarregar o inspeccionar des del hosting les còpies actuals de `index.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_cursos.php` i `pagina_packs.php` i comparar-les contra l'estat de `main` sobre el qual s'ha preparat la candidata. El hosting WEB-DEV pot contenir correccions no integrades encara al GitHub. Si algun dels cinc fitxers és diferent per motius que no són la substitució de CSS, **aturar el desplegament**, registrar-ne el diff i preservar la lògica nova: no sobrescriure'l automàticament. Fer backup de la carpeta CSS/asset del servidor i dels cinc PHP (amb hash/data si es pot) abans de cap substitució.

Les proves del repo no acrediten per si soles paritat amb les còpies FTP. El CSS bundle nou pot pujar-se com a fitxer no enllaçat per mesurar HTTP 200/text/css sense activar la seva càrrega; només després de revisar el servidor es consideraria publicar els cinc PHP.

## QA i FTP WEB-DEV

1. **Abans de PHP:** executar `node web/tests/css-core-main-parity.mjs` i `node web/tools/build-prisma-css.mjs` en checkout. `php -l` de les cinc plantilles.
2. Fer screenshots i Network **de la versió actual** a 360/390/768/992/1280 px, especialment a iPad.
3. Pujar **només el CSS nou** `prisma-core-legacy.bundle.css` a WEB-DEV; verificar `HTTP 200`, `text/css`, `Content-Encoding`, `Cache-Control` i cap HTML d'error.
4. Pujar els cinc PHP candidats a WEB-DEV. Confirmar absència de 404 CSS i que ni JavaScript ni el disseny ni les inscripcions han canviat.
5. Comparar screenshots i cascada computed-style; provar portada, llistats i fitxa de curs/pack. Mesurar LCP/CLS en condicions comparables.
6. En cas d'error, restaurar **només els cinc PHP** previs, que continuen apuntant a `estructura.min.css`; el CSS històric mai s'ha eliminat.
7. **No aprovar merge ni PROD** fins al PASS de totes aquestes proves. La migració a Bootstrap 5.3/6 vindrà en una PR posterior, després d'homologar vendor oficial+overrides.

[Origen i incidents de la PR #1489](https://github.com/orgmeriemprismacat-del/verifactu/blob/refactor/web-css-bootstrap4-separacio-20261103/documentacio/05-proves-i-evidencies/WEB-CSS-INCIDENCIES-GATE-2026-11-04.md).
