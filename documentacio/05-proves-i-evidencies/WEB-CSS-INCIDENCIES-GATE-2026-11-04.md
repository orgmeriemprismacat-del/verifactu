# WEB — Auditoria d'incidències CSS i Bootstrap · 04/11/2026

**Objectiu:** revisió exhaustiva de les incidències abans d'integrar la PR #1489.  
**Conclusió:** **NO FUSIONAR / NO DESPLEGAR**. La separació estàtica del core és vàlida en el seu context original, però falta la conciliació amb el `main` actual i la paritat visual.

## 1. Estat GitHub — bloqueig P0

La PR #1489 continua oberta en **draft** i GitHub informa **`mergeable=false`** (04/11/2026). La comparació amb `main` indica **155 commits de retard** i més de 200 fitxers modificats des del darrer ancestre main incorporat (base històrica `b15ac4346d0d2decf946454bcbb537510b9dc9fc`). Cap integració a `main` s'ha efectuat.

**Conflicte funcional concret: CDD.** A `web/app/inc/PublicCatalogReadOnlyPage.php`, el `main` actual incorpora:
- `cdd.min.css?ver=7.2-web-dev-9` i `prisma-resum.js?ver=4`, mentre que la branca CSS antiga porta v7 i JS v2;
- el control «Mostra’n un tastet» és un `<a href=...>` real, usable si el JavaScript no carrega; la branca encara fa servir un `<button>` sense el mateix fallback;
- el `main` també modifica `PublicPrismaSummary.php`, `prisma-resum.js`, `cdd.min.css`, `ajax/mostrar_tastet.php` i proves relacionades. No és segur substituir només el PHP i ignorar-ne les dependències.

En aquesta auditoria s'ha **descartat una sincronització parcial** de `PublicCatalogReadOnlyPage.php` perquè deixava el PHP nou referenciant fitxers antics de la branca. El fitxer de la branca s'ha restaurat a l'estat anterior a la prova; no s'ha modificat `main`.

**Altres superposicions:** `web/public/index.php`, `web/public/css1619773569/cdd.min.css`, `inscripcio.min.css` i `descompte-grup.min.css` tenen diferències entre l'estat actual de main i l'estat de la PR. Les dues últimes fulles i CDD no formen part de la PR, però són dependències que cal preservar en un rebase. Un rebase automàtic sense revisió dels canvis CDD no és acceptable.

## 2. CSS original: vuit variables no definides — P1 (heretades)

He recorregut els CSS del directori `web/public/css1619773569` i contrastat les expressions `var(--...)` amb `variables.min.css` de la branca.

| Variable sense definir | On s'utilitza | Observació |
|---|---|---|
| `--white` | `home.min.css`, `cursos.min.css`, `packs.min.css` | El Bootstrap oficial 4.5.0 sí que la defineix; l'històric retallat no |
| `--text-footer-modal` | `prisma-estructura.css` | Color del peu del modal de tastet |
| `--text-footer-frase` | `footer.min.css` | Calendari/peu de pàgina |
| `--bg-alert-erroni` | `info.min.css`, `contacte.min.css` | Indicadors d'error/alertes |
| `--border-color-nou` | `info.min.css` | Text de l'alerta d'avís |
| `--regal-estil-1-nomcurss` | `regal.min.css` | Errada tipogràfica: existeix `--regal-estil-1-nomcurs` |
| `--regal-estil-2-nomcurss` | `regal.min.css` | Errada tipogràfica: existeix `--regal-estil-2-nomcurs` |
| `--regal-estil-3-nomcurss` | `regal.min.css` | Errada tipogràfica: existeix `--regal-estil-3-nomcurs` |

**Procedència:** les vuit errades/absències no les crea la separació: els CSS corresponents de `main` ja presentaven les referències i els noms definits no coincideixen. **No afegir colors nous ni reparar automàticament el regal com a part de l'optimització**, perquè un `var()` abans invàlid podria començar a aplicar un color no present a l'estètica original. Necessita aprovació visual per component.

## 3. Declaracions mal formades — P1 (heretades, preview no homologat)

Al fork `bootstrap4-prisma-legacy.min.css` i als overrides de la candidata oficial s'han detectat aquestes dues declaracions, verificades també al monòlit `estructura.min.css` de `main`:

- `.img-fluid{max-width:100%;height.:auto}`: propietat `height.` invàlida.
- `.alert-warning{...background-color:var(--bg-white)3cd...}`: color format incorrectament.

No s'han introduït en la refactorització, però **la candidata oficial pot tenir computacions visuals diferents**, ja que el vendor original conté `height:auto` i `background-color:#fff3cd`. No se'n pot certificar la paritat amb una mera comparació de declaracions textuals. No activar `prisma-core-bootstrap45-preview.bundle.css`.

## 4. Càrrega/SEO i responsive — P1

- La branca conserva en el **core legacy** el mateix ordre de regles del monòlit original i elimina el `@import` del core quan el PHP revisat carrega el bundle. El Bootstrap 4.5.0 oficial sota `vendor/` es conserva intacte.
- La transformació d'User-Agent (iPad inclòs) a media queries `max-width:768px` / `min-width:769px` pot canviar quin CSS de capçalera s'aplica en tauletes landscape. **No hi ha A/B visual**.
- L'optimització no cobreix totes les plantilles: regal, inscripcions, confirmacions, tallers i pagaments encara fan servir `estructura.min.css` i en alguns casos carreguen CSS amb jQuery. **No eliminar** les fonts legacy mentre hi hagi consumidors.
- `info.min.css` s'ha unificat a `?ver=8.7` en curs i pack **a la branca**, amb una verificació de referències afegida. El CSS principal per als cinc punts d'entrada comparteix `?ver=20261103a`.

## 5. Proves i eines — bloqueig P0/P1

- La revisió del codi de GitHub confirma **estàticament**: bundle legacy format per fonts originals en ordre, sense imports; blob upstream Bootstrap oficial intacte; 151 variables originals amb valors inicials equivalents després d'afegir 19 tokens nous.
- **Nou comprovador no intrusiu:** `node web/tools/audit-prisma-css-incidents.mjs` inventaria variables inexistents i errors històrics sense instal·lar dependències. Executar amb `--release` fa fallar expressament el gate mentre quedin incidències.
- GitHub Actions presenta checks fallits i no s'han pogut obtenir els logs (404 `BlobNotFound` o passos absents). **Causa no determinada**: no afirmar que siguin errors de negoci ni que la CI hagi passat.
- No s'ha pogut carregar `https://web-dev.prisma.cat/` ni `/css1619773569/prisma-core-legacy.bundle.css` amb les eines disponibles. **No hi ha validació HTTP, CSS computat, captura real, proves de modal/navbar ni Lighthouse**. El codi no ha estat desplegat per aquesta auditoria.

## 6. Pla segur de resolució

1. **Aturar merge de #1489.** Crear una nova candidata partint del `main` actual o reconciliar la PR amb un merge/rebase **per fitxers i dependències**, preservant els avanços de CDD/tastets i el codi funcional recent.
2. Aplicar només el *core legacy* cacheable i el canvi de càrrega en una primera PR validable. No activar Bootstrap oficial + overrides en el mateix pas.
3. Executar `node web/tools/build-prisma-css.mjs`, `node web/tools/audit-prisma-css-incidents.mjs --release`, `php -l` i `php web/tests/css-loading-contract.php` en un checkout complet, corregint errors i documentant resultats. El mode `--release` està bloquejat deliberadament pel deute visual heretat.
4. Fer smoke HTTP després de pujar **primer** els CSS a WEB-DEV: `node web/tools/check-css-http.mjs https://web-dev.prisma.cat`, verificar `text/css`, `Cache-Control`, `Content-Encoding` i fallback correcte.
5. Comparar captures i CSS computat amb l'original a 360/390/768/992/1280px, incloent iPad landscape, menu, filtres, CDD, perfils, tastets, cursos, packs i formularis. Registrar CLS/LCP abans i després, sense atribuir un guany SEO fins a tenir mesures.
6. Tractar les variables/errades CSS originals en canvis independents amb proves visuals; finalment avaluar Bootstrap oficial 4.5 com a base, després 5.3/6.

**Gate actual:** DOCUMENTAT I AUDITAT ESTÀTICAMENT, PARITAT/HTTP/CI NO VALIDATS. Mantenir PR en esborrany. Cap merge a main ni desplegament PROD.


## 7. Continuació de la revisió i proves executades (04/11/2026)

**Canvis verificats i executats en aquesta continuació, sense accés al servidor:**

1. El comprovador `web/tools/check-css-http.mjs` tenia un exemple de slug de curs no verificat, amb risc de fals 404, i una revisió intermèdia havia introduït expressions regulars escapades dues vegades per detectar `<head>` i `<link>`. S'han corregit totes dues incidències a la branca i ara el test identifica **enllaços `rel=stylesheet` al `<head>`**, no simples mencions de la URL al codi HTML. També accepta fins a 3 redireccions internes HTTPS i rebutja redireccions a altres dominis.
2. **Proves reals executades sobre els bytes exactes dels fitxers GitHub (SHA blob contrastats):**
   - `web/tools/check-css-http.mjs`: SHA `a8f91c2cbb89a1dc8a3ad6786ee3e01868b39c71` — `node --check` **PASS** a Node 22.16.0.
   - `web/tests/css-http-smoke-offline-test.mjs`: SHA `7f4d83bb4e15753aa87f34f1ac89381f607c2037` — `node --check` **PASS**, i execució amb `fetch` substituït per simulacions **PASS en quatre escenaris** (amb comprovació explícita de la causa esperada): pàgina correcta amb redirecció interna, CSS duplicat rebutjat, `preload` sense stylesheet rebutjat, redirecció externa rebutjada. **Són proves hermètiques**, no realitzen peticions a WEB-DEV i no acrediten Lighthouse ni paritat visual.
3. **Comprovació aïllada de PCRE/PHP 8.4:** la regex per inserir el CSS abans del primer `<link rel=stylesheet>` detecta correctament atributs amb cometes simples/dobles i href abans/després de rel; ignora `preload` i absència de CSS. Sintaxi i quatre casos amb **PASS**. No confondre-ho amb `php -l` del repositori ni execució del contracte integral `css-loading-contract.php`, encara pendents.
4. **CI:** s'han contrastat les comprovacions històriques fallides de #1489 amb el `main` actual. A `main` també consten workflows `channel-scope`, `isolated-php-checks`, `uc111-tests` i altres amb `failure`, acabats en aproximadament 2 segons. Aquest fet s'ha constatat al commit de `main` `14b73d096c13583def6937822cc7be679c827026`. Això fa **possible** un problema del runner, quotes o execució, però **no n'acredita la causa**. Sense logs útils no són gates superats.
5. **Revisió dels deu PHP modificats de la PR:** la diff del GitHub mostra que les entrades de home, detall i llistats conserven els scripts funcionalment específics i canvien sobretot URLs, posició i mitjà de càrrega de CSS. No representa una prova del DOM real; l'antiga detecció per User-Agent del menú segueix sent diferent de les noves `media` a tauletes.
6. **Desactualització respecte del `main`**: continua el conflicte de CDD descrit més amunt; les fonts actuals `PublicPrismaSummary.php`, `prisma-resum.js`, `cdd.min.css` i el PHP CDD s'han de conciliar conjuntament. Els nous fitxers CSS de formulari i altres commits de `main` no es poden perdre en una actualització parcial de la branca.

**Gate vigent:** pràctiques de test Node/PCRE millorades i execució hermètica PASS, però *NO* es pot aprovar #1489 fins a rebase/merge segur sobre el `main` actual, proves PHP/Node completes, navegador/HTTP real i paritat visual.
