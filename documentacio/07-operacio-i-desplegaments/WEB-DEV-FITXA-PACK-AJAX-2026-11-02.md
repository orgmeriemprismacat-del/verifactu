# WEB-DEV · Reparació de la fitxa individual de packs (02/11/2026)

## Incidència

URL afectada: `/packs/activitats-competencials-microhabilitats-comunicatives`.

**Símptoma reportat:** la fitxa individual del pack mostrava els filtres del catàleg de cursos i una segona capçalera.

**Causa comprovada al codi de `main`:** a `web/public/js1619773569/mostrarPack.min.js`, la petició a `/ajax/mostrar_pack.php` contenia com a string literal una expressió `PrismaPay.webUrl(...)` mal interpolada. Des d'una URL sota `/packs/...`, la ruta relativa resultant es podia interpretar com `^packs/(.+)/(.+)`, que l'Apache antic dirigeix a `pagina_cursos.php`. La resposta (document HTML sencer, no fragment AJAX) s'inseria amb `.html(infoPack)` al detall del pack, incloent-hi els filtres i un altre header.

## Correcció acotada

1. `mostrarPack.min.js`: URL canònica `PrismaPay.webUrl('/ajax/mostrar_pack.php')`, amb `GET`, `url` i `dispositiu` originals. Cap pagament o formulari alterat.
2. La resposta HTML completa (`<!doctype html>`, `<html>`, `<head>` o `<body>`) es rebutja abans d'inserir-la; es mostra un error local i el codi `WEB_PACK_UNEXPECTED_DOCUMENT` a consola.
3. Les càrregues de capçalera i peu es limiten a `body > header` i `body > footer`; la capçalera canònica continua sent `ajax/mostrar_header_2.php`.
4. `pagina_pack.php`: query del JS actualitzada a `ver=8.1-ajax-route-20261102` per invalidar la cache antiga.
5. Prova de regressió sense BD: `web/tests/public_pack_detail_ajax_route_no_db.cjs` simula `/packs/...` i comprova URL real, mètode, dades, detecció d'un document complet, contingut legítim i selectors de capçalera.

**Fronteres:** no es modifiquen `original/`, `codi-drive/`, CSS, cap ruta Apache, contractes fiscals/PAY/SIF ni taules. És una reparació de la implementació existent, no una nova decisió funcional. Respecta `DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01` i `DEC-WEB-RESUM-COMPARTIT-2026-11-02-01`.

## Execució de proves

```bash
node --check web/public/js1619773569/mostrarPack.min.js
node web/tests/public_pack_detail_ajax_route_no_db.cjs
```

Aquests tests són *offline*: no validen MySQL, l'Apache de hosting ni la visualització real a navegador.

**Comprovació realitzada sobre el blob `d7dd875acd85b3e7f505f0ad187f8dced58a0f07`:** parseig JavaScript i simulació V8 amb stubs de jQuery, `window.location.pathname` i `PrismaPay.webUrl` — PASS: 3 peticions AJAX identificades, URL absoluta del pack, GET i dades correctes, HTML de pàgina rebutjat i fragment de pack correcte inserit sense alteracions. **No equival** a l'execució del runner Node sobre un checkout complet ni a una prova HTTP/navegador.

## Fitxers a pujar per FTP (només WEB-DEV)

| Origen del repositori | Destí al hosting |
| --- | --- |
| `web/public/js1619773569/mostrarPack.min.js` | `htdocs/public/js1619773569/mostrarPack.min.js` |
| `web/public/pagina_pack.php` | `htdocs/public/pagina_pack.php` |

No és necessari tornar a copiar el catàleg, les imatges, `app/`, `.htaccess` ni la base de dades per aplicar aquesta reparació.

## Acceptació manual a WEB-DEV (pendent)

- Carregar la URL del pack amb recàrrega completa; comprovar que el navegador rep el JS amb `ver=8.1-ajax-route-20261102`.
- Inspeccionar la xarxa: la petició `GET https://web-dev.prisma.cat/ajax/mostrar_pack.php` ha d'incloure `url=/packs/activitats-competencials-microhabilitats-comunicatives` i `dispositiu=ordinador|mobil`, i respondre amb el fragment del pack, no amb `<!DOCTYPE html>`.
- Validar fitxa pròpia del pack, cursos inclosos, resums/tastets, imatges, responsive i enllaços originals segons les dades migrades.
- Comprovar una sola capçalera `body > header` i un sol `#nav-header`; no ha d'aparèixer el catàleg `#cursos` ni `.cnt-bloc-filtres` dins de `#contingut_curs`.
- Si el fragment correcte retorna un error de dades (p. ex. per `info_pack` o relacions encara no migrades), registrar-lo com a incidència **separada**: aquest canvi només corregeix el client AJAX i la duplicació accidental.

**Estat:** codi implementat i comprovació V8 offline PASS a la branca de correcció; prova Node completa, proves d'entorn, FTP i verificació visual pendents. No marcar DESPLEGAT ni VERIFICAT sense evidència. No marcar DESPLEGAT ni VERIFICAT sense evidència.


## Seguiment 21:53 · El curs no està disponible actualment!

**Nova observació de la responsable:** després d'aplicar el canvi anterior, la fitxa de `/packs/activitats-competencials-microhabilitats-comunicatives` ja no encasta els filtres, però mostra «El curs no està disponible actualment!».

**Revisió del codi:**
- `public/ajax/mostrar_pack.php` utilitzava `missatgeErrorCursNoDisponbile()` per als errors `2603 / 2605 / 2606 / 2624`, tot i ser una fitxa de pack. No és una evidència que sigui un curs.
- `InfoPack::__construct()` emet `2603` quan `info_pack.ESTAT=0` per a `ID_URL` de la ruta; `2604` si manca el registre. No s'ha comprovat el valor real de WEB-DEV al hosting.
- `Pack::__construct()` emet `2624` si alguna edició pròpia ha deixat d'admetre inscripcions. Quan `InfoPack` construeix un **pack relacionat opcional**, pot propagar aquesta excepció i impedir mostrar la fitxa principal. En canvi, la comprovació pròpia de `InfoPack` fa `inscripcioOberta(...) < 0`, mentre `EdicioPack::inscripcioOberta()` retorna 0 o 1: és un deute preexistent diferenciat, **no** s'ha canviat aquí.
- Les dades analitzades prèviament del pack `10025` incloïen set components, dos de públics. No es pot afirmar a partir d'aquesta dada que `info_pack.ESTAT` sigui 0 ni que el motiu concret sigui 2624.

**Correcció de codi acotada:** `InfoPack.php` inicialitza els arrays relacionats a buit i ignora únicament el codi `2624` al construir packs opcionals, preservant els errors d'integritat diferents. `missatgesError.php` afegeix text «El pack no està disponible actualment!» i enllaç al catàleg de packs. `mostrar_pack.php` indica clarament el codi numèric en DEV i manté les condicions de la pàgina.

**Diagnòstic de dades necessari:** executar `web/database/diagnostics/WEB_DEV_PACK_10025_DETAIL_READ_ONLY.sql` sobre `web_dev` (sense mutacions), inspeccionant `amigable → info_pack`, set components `packs → curs → informacio`, `filtres` i `params`. Si hi ha divergència, repetir només consulta en `gestio` i resoldre la font d'autoritat a la migració versionada; **no** forçar `ESTAT=1`, `PUBLIC=1`, preus ni dates.

**Fitxers nous a pujar per aquesta correcció a WEB-DEV (a més dels dos de la PR #1463, ja indicats abans):**
- `web/app/InfoPack.php` → `htdocs/app/InfoPack.php`
- `web/app/inc/missatgesError.php` → `htdocs/app/inc/missatgesError.php`
- `web/public/ajax/mostrar_pack.php` → `htdocs/public/ajax/mostrar_pack.php`

**Prova sense BD preparada:** `node web/tests/public_pack_detail_availability_contract_test.cjs` valida guards dels dos camins opcionals, SQL SELECT, missatge de pack i `php -l` dels tres PHP. Encara cal executar-la en un checkout amb PHP i Node; no substituir les proves de dades reals i HTTP.

**Acceptació pendent:** comprovar que el pack 10025 es renderitza si és públic i té dependències vàlides; que un pack relacionat tancat no oculta la fitxa; que una fila amb `ESTAT=0` no s'activa automàticament; i que el codi retornat és visible en DEV si la fitxa continua indisponible.
