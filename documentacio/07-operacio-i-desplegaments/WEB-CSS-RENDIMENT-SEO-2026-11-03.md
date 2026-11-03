# WEB CSS · Desplegament, QA i rollback — optimització de càrrega (03/11/2026)

**Estat:** codi en PR #1489, **sense merge, FTP ni prova real acreditada**.

## Arquitectura de desplegament

- Codi font: `variables.min.css`, `bootstrap4-prisma-legacy.min.css`, `prisma-estructura.css` i, per al futur, `vendor/bootstrap-4.5.0.min.css` oficial intacte + `prisma-bootstrap-4.5-overrides.css`.
- CSS principal WEB-DEV de la fase actual: `prisma-core-legacy.bundle.css?ver=20261103a`. **Un únic fitxer CSS sense imports**, fonts originals concatenades en ordre. No és Bootstrap oficial activat: és el legacy fidel amb rendiment millor.
- `estructura.min.css` conserva els imports com a fallback per pàgines antigues no migrades. La candidata oficial `prisma-core-bootstrap45-preview.bundle.css` queda **exclusivament per prova A/B**, sense enllaços des dels PHP.
- Les 5 entrades generals del catàleg i detall, així com `PublicPrismaShell`, `PublicContactPage`, `PublicGenericContentPage`, `PublicCatalogReadOnlyPage` i `PublicAccreditationDetailPage`, reutilitzen el mateix URL core.
- Header, header responsive, footer i estils de pàgina continuen en CSS propis; en les cinc entrades principals es declaren amb `<link>` al `<head>` i media queries natives, no injectats amb jQuery.

## Comprovacions locals abans de qualsevol FTP

En checkout amb PHP 8.4 i Node >= 18:

```bash
node web/tools/check-bootstrap45-css-split.mjs
node web/tools/build-prisma-css.mjs
php -l web/app/inc/PublicPrismaShell.php
php -l web/public/index.php
php -l web/public/pagina_curs.php
php -l web/public/pagina_pack.php
php -l web/public/pagina_cursos.php
php -l web/public/pagina_packs.php
php web/tests/css-loading-contract.php
```

Fer també `php -l` dels renderitzadors modificats (`PublicContactPage.php`, `PublicGenericContentPage.php`, `PublicCatalogReadOnlyPage.php`, `PublicAccreditationDetailPage.php`). Regenerar un bundle només si canvien els CSS font: `node web/tools/build-prisma-css.mjs --write`, versionar el nou CSS i incrementar la versió de caché a **tots** els enllaços abans de desplegar. **No deixar una URL antiga apuntant a un CSS canviat.**

Fins a tenir execució d'aquesta llista en checkout i proves WEB-DEV, la validació és només estàtica de codi.

## FTP WEB-DEV — ordre obligatori

1. Desar còpia dels fitxers PHP/CSS servits per a rollback; apuntar data i SHA de PR.
2. **Pujar primer** `public/css1619773569/prisma-core-legacy.bundle.css` i verificar URL `https://web-dev.prisma.cat/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a` — HTTP 200, `Content-Type: text/css`, absència de HTML d'error, regla CSS de `body` i `.container` al contingut.
3. Assegurar `variables.min.css`, `bootstrap4-prisma-legacy.min.css`, `prisma-estructura.css` i `estructura.min.css` disponibles com a backup per les rutes no migrades. No cal publicar el vendor oficial de prova per al runtime de la fase actual, excepte si es vol A/B controlat.
4. Pujar els PHP modificats: `public/index.php`, `public/pagina_curs.php`, `public/pagina_pack.php`, `public/pagina_cursos.php`, `public/pagina_packs.php`, `app/inc/PublicPrismaShell.php`, `app/inc/PublicContactPage.php`, `app/inc/PublicGenericContentPage.php`, `app/inc/PublicCatalogReadOnlyPage.php`, `app/inc/PublicAccreditationDetailPage.php`.
5. No posar en producció només els PHP sense el bundle; causaria CSS absent i regressió visual greu. Si l'URL del bundle no respon HTTP 200, **aturar el canvi i tornar a la versió anterior**.
6. Comparar captures i funcionalitat, fer hard-refresh, observar la segona visita (cache hit / 304), navegar entre pàgines verificades i confirmar una sola descàrrega de core per cada clau/versió.

## Matriu visual i funcional

| Ruta o família | Comprovacions |
|---|---|
| `/` | capçalera desktop/mòbil, home, imatges, slider/carousel, links i footer |
| `/cursos` | filtres, llista, targetes, estats de càrrega, modal, responsive |
| `/packs` | mateix que cursos, preus i etiquetes, links |
| `/cursos/{slug}` | vídeo quan n'hi ha, portada alternativa, acordions, resum, modal i CTA |
| `/packs/{slug}` | pestanyes, resums, formularis, preus, imatge i CTA |
| `/contacte` | formulari, inputs, icones, feedback i menú mòbil |
| `/qui-som`, `/metodologia`, `/reconeixements-certificacio` | CMS, imatges, accordions, capçalera |
| `/competencia-digital`, `/perfils-professionals`, `/tastets` | targetes/llistats, modals, fonts i responsive |
| `/descompte-curs-grup/... ` | no modificar lògica, però comprovar visualment CSS base si comparteix shell |

Provar viewport mòbil 360/390 px, tablet 768 px, desktop 992 i 1280 px, incloent orientació horitzontal i Safari/iOS quan sigui possible. S'ha eliminat el sniffing de User-Agent per a l'elecció de CSS de header: la media query es basa en el viewport, i pot canviar el comportament d'algunes tauletes en landscape. Aquesta és una regressió visual que cal validar, no una garantia de compatibilitat.

## Comprovació HTTP automatitzada després de l'FTP

Executar des d'un ordinador que tingui accés a WEB-DEV, **sense SSH ni cap paquet npm**:

```bash
node web/tools/check-css-http.mjs https://web-dev.prisma.cat
```

El script comprova HTTP 200 i tipus MIME del CSS principal, absència d'imports CSS al bundle, una única referència al bundle per pàgina, absència de CSS injectat tard i versions antigues. És una prova de fum HTTP, **no una captura visual ni una mesura de Lighthouse**. Si alguna ruta requereix permisos o redirigeix, s'ha de revisar explícitament el motiu i no marcar-la com a validada.

[Registre de validació estàtica i bloquejos reals](../05-proves-i-evidencies/WEB-CSS-VALIDACIO-2026-11-03.md).

## Network i SEO

Comparar amb el baseline l'anàlisi Lighthouse (mòbil/escriptori) i Chrome DevTools Network:
- recompte de CSS, temps fins a primer CSS útil, dependències `@import`, recursos pendents, transferència GZIP/Brotli real;
- HTTP `Content-Type`, `Content-Encoding`, `Cache-Control`, `ETag`, `Vary` i reutilització de caché en navegar;
- LCP, CLS i FCP de la portada, cursos, packs i detall. INP amb dades reals al percentil 75, no inferit d'una auditoria estàtica;
- com a verificació visual, possibles FOUC o CLS per fonts de Google, header, responsiu i icones.
- Confirmar que les pàgines de prova amb `noindex` NO s'utilitzen com a prova de rànquing SEO.

**Estimació del codi font, no resultat HTTP:** abans ~11/12 peticions CSS per pàgina, després ~7/8. S'eliminen 3 imports del core i la petició CSS 404 innecessària. Fonts Google no incloses.

## Rollback

Restaurar els PHP anteriors i la seva referència a `estructura.min.css` (amb el CSS legacy de la PR #1489, o el monolític original si es torna a `main`). Confirmar el CSS original i versions de cache; les dues versions poden coexistir a disc mentre es resol l'incident. La reversió de l'HTML no requereix BD. Conservar temporalment el bundle a FTP és innocu si cap pàgina l'enllaça. No eliminar els recursos originals fins a tancar QA.

## Pendents abans de fusionar a main / continuar Bootstrap 5.3–6

- Executar proves locals i HTTP; comparar computed styles en navegador.
- Auditar rutes/plantilles encara no revisades: el search de codi GitHub no estava indexat per inventari exhaustiu.
- Revisar finalment la plantilla 404 específica i si carrega el CSS necessari; en cap cas eliminar-ne l'estil de la pròpia 404.
- Un cop paritat, retirar wrapper legacy de les rutes que quedin i automatitzar versions d'assets per contingut.
- **Separadament:** A/B entre bundle legacy i `prisma-core-bootstrap45-preview.bundle.css`; mai activar Bootstrap oficial sense paritat visual, i només després planificar 5.3/6.

[Decisió canònica](../../00-control/01-governanca/DEC-WEB-CSS-RENDIMENT-SEO-2026-11-03-03.md).
