# UC-001/UC-007 — Pantalla staged i detall històric sense recuperar writers legacy

**16/10/2026 — desenvolupament a PR #939, sense desplegament ni activació.**
Main de partida per a aquesta revisió: `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. La #838 ja és a main; les branques #879/#936/#876 aporten les correccions addicionals.

## Per què no s'ha copiat general.js i els AJAX originals

`codi-drive/intranet-actual/js/general.js` conté múltiples URLs fixes a `intranet.prisma.cat`, crides a menús/rols que no són necessàries per consultar factures i depèn de tot el runtime antic. Copiar-lo a `intranet/js/general.js` podria fer que DEV/PRE enviessin peticions a producció.

Els modals històrics d'`original/` i `codi-drive/` invoquen `Intranet::modalConsultaInformacio_Factures` o `modalPrevisualitzaFactura_Factures`, amb dependències com Date, Moodle i guard de mutació no adequat per lectura. La ruta `descarregaFactura.php` antiga torna a generar un PDF via Dompdf a partir de l'ID llegat: no equival a lliurar el PDF immutable del SIF.

## Implementació selectiva real a la candidata

- `intranet/js/uc001-read-ui.js`: només els helpers de modal/error que usa `js/alumnes-factura.js`, sense crides AJAX de navegació ni URL de producció. La pàgina staged el carrega en lloc del general global. L'antic JS principal manté el seu blob/pin aprovat, sense importar mutadors.
- `intranet/alumnes-factura.php`: cinc estructures Bootstrap reals amb IDs que necessita el navegador, títols accessibles i contingut sense dades fiscals inicials.
- `intranet/Uc001InvoicePageCutoverGate.php`: comprova el nou helper **pinat al seu Git blob exacte**, exigeix el lector històric i manté els SHA aprovats de sessió i del JS principal. Pasa de **42** prerequisits estàtics a **43**; no relaxa flags, permisos, versions aprovades ni `safe_to_deploy=false`.
- `intranet/Uc001LegacyInvoiceDetail.php` i dos wrappers AJAX: GET únic amb origen AJAX del mateix host, sessió revalidada, política FULL central, ID numèric estricte i lectura preparada de `GESTIO.factures` mitjançant `ConnexioGestio`. Renderitzen camps històrics escapats. No editen factura, no creen hash/document, no invoquen el SIF per emetre ni donen permisos d'edició.
- `intranet/ajax/alumnes/descarregaFactura.php`: POST llegat amb resposta **410** explícita. No es copia Dompdf ni es fabrica una correspondència entre `factura_relacionada` i un `document_id` del SIF. La descàrrega **dels documents SIF** continua a `sifDocument.php` mitjançant el seu `document_id` autoritzat.
- Tests actualitzats `test-uc001-invoice-page-cutover.php` i `test-uc001-page-browser-assets.php`; regressió nova `test-uc001-browser-history-boundary.php`; runners acotats ampliats.

## Límits verificables

La presència dels quatre endpoints/assets que faltaven deixa de ser bloqueig **d'inventari**, però **no** concedeix GO de navegador. La pàgina continua necessitant `SIF_UC001_INVOICE_PAGE_ENABLED=1`, `SIF_UC007_QUERY_ENABLED=1`, totes les aprovacions de SHA, sessió, permisos, connexions WEB/GESTIO/SIF reals i proves HTTP en DEV/TEST; **cap flag s'ha activat**.

La previsualització històrica implementada és un **resum textual**, no un PDF fiscal. Una descàrrega històrica no vinculada de manera segura a un document custodiat queda **expressament pendent**, no disfressada com a funcionalitat completa. No s'han afegit accessos mutables ni consulta directa a bases de dades productives.

## Proves

Runners disponibles, sense BD:
```bash
php -l intranet/Uc001LegacyInvoiceDetail.php
php -l intranet/ajax/alumnes/mostraModalConsultaInformacio_Factures.php
php -l intranet/ajax/alumnes/mostraModalPrevFactura_Factures.php
php -l intranet/ajax/alumnes/descarregaFactura.php
php intranet/tests/test-uc001-browser-history-boundary.php
php intranet/tests/test-uc001-invoice-page-cutover.php
php intranet/tests/test-uc001-page-browser-assets.php
bash intranet/tests/run-uc001-boundary.sh
```

**No es declaren PASS d'aquests tests nous sense executar-los.** No hi ha MySQL, sessió, HTTP, navegador real ni PDF custodiat acreditats en aquesta passada. El fet que els fitxers passin una inspecció de GitHub no és un test executable.

## Estat

**DOCUMENTAT:** aquest dossier i versions revisades de l'índex. **IMPLEMENTAT:** en la PR #939, no main. **PROVAT:** pendent dels runners nous i E2E; les proves locals anteriors de #879/#936/projector es mantenen amb els seus SHA. **VERIFICAT:** procedència i controls de codi revisats estàticament. **DESPLEGAT:** NO. **GO PRE/PROD:** NO.

## Addenda de proves locals sobre blobs exactes

L'objectiu d'aquest apartat és **no extrapolar un test unitari a E2E**. L'evidència JSON de proves és [uc001-browser-history-20261016/results.json](../../05-proves-i-evidencies/uc001-browser-history-20261016/results.json).

- `Uc001LegacyInvoiceDetail.php`, blob Git `2d409a86867f5e8e93c34c8449c4a6f324a63e37`: `php -l` PASS, **3/3** arguments invàlids rebutjats; **8/8** assercions amb un adaptador GESTIO simulat (SELECT preparat, escapes HTML de dades amb potencial XSS, resum, connexió tancada i absència 404).
- `js/uc001-read-ui.js`, blob `3bdea117738627e9875fe5cefcf8b30d49f5e6ff`: `node --check` PASS.
- `ajax/alumnes/descarregaFactura.php`, blob `a5c495f433b250f890861d8ebc919e6dff6da100`: `php -l` PASS, invocació CLI GET → 405 i POST → 410, sense generació PDF.
- Regressions de checkout complet versionades: `test-uc001-browser-history-boundary.php`, `test-uc001-history-presenter-no-db.php`, `test-uc001-invoice-page-cutover.php` i `test-uc001-page-browser-assets.php`; **no les comptem PASS fins a executar-les sobre el seu SHA**.
- Continua **NO EXECUTAT**: sessió real, rols revocats, MySQL8 GESTIO, concurrència, navegador, read SIF + documents reals, SSH/FTP, AEAT, migracions i preproducció.

Aquests tests proven el comportament del codi de presentació en aïllament, no el seu funcionament en un servidor amb les dades i la sessió reals. El gate de release encara informa `safe_to_deploy=false`.

## Addenda — Proves executables noves i correcció de regressió (16/10)

**Error reproduït i solucionat a la prova del llistat:** el test de `Uc001LegacyInvoiceLookup` publicat inicialment (`0fc1784b22595fb34499492752bb59f9a13465f8`) acabava en fatal PHP (`Cannot redeclare class FakeLegacySelect`): carregava manualment `ConnexioWeb.php` després del `require_once` de la classe productiva. El segon `require` ara és `require_once`. Blob de prova corregit **`b31c7180fd092a1587542f8078ca86a792d9703b`**. Execució local: **8/8 PASS**, exit 0, sobre `Uc001LegacyInvoiceLookup.php` blob exacte **`a615d3ce60f984c73dec7adad1b86cccd9bd2d41`**; camps HTML escapats, controls amb ID real, contingut legítim amb «Error», absència de PDF/mutació, llista buida i ID invàlid.

**Prova de presentació detallada:** codi productiu `Uc001LegacyInvoiceDetail.php` amb blob exacte `2d409a86867f5e8e93c34c8449c4a6f324a63e37`. Executat a PHP 8.4.24 amb adaptador SELECT fals: **12/12 PASS**, incloent XSS, cursor tancat, 404 i arguments 422. El runner íntegre de la PR inclou una prova equivalent; no s'afirma que s'hagi executat tot el repositori.

**HTTP real de denegació amb PHP `-S` i adreça `127.0.0.1`**, sobre els mateixos blobs de l'app publicats: 6/6 PASS, exit 0. Els modals GET amb flag OFF retornen 503; els seus POST no permesos 405; el PDF històric GET 405 / POST 410. Script versionat `intranet/tests/test-uc001-historic-http-disabled.py`, blob exacte `024b2af04368200ce5db27b00e84df4294cd15ef`, connectat als dos runners del repositori. El test força totes les flags implicades a `0` i no consulta cap servidor extern ni base de dades. Registre: [evidència exacta d'HTTP i tests de llistat](../../05-proves-i-evidencies/uc001-browser-history-20261016/real-http-and-list-tests.json).

**Límits no superats:** aquests 6 HTTP són *només la frontera de denegació*; els 8+12 són tests funcionals amb BD sintètica. Encara no s'ha executat el cas positiu de sessió/ACL amb MySQL GESTIO i HTTP DEV, ni el navegador complet, el document immutable real o els tests MySQL WEB–SIF. `safe_to_deploy` continua fals. Cap flag, migració, merge a main o desplegament.


### Segona prova HTTP: controlador positiu amb identitat **simulada**

El script `intranet/tests/test-uc001-historic-http-fake-auth.py` (blob Git verificat `e51358e99decf0baa40112a0233d4ecc45d6925c`) crea un document root PHP temporal amb **els fitxers reals** `Uc001LegacyInvoiceDetail.php` i els dos wrappers AJAX; substitueix **només** les dependències d'autorització i GESTIO per classes fake amb SELECT estricte, rol simulat i comprovació d'origen. Obre `php -S` a `127.0.0.1`, no envia cap sol·licitud externa, i destrueix el servidor/temporals quan acaba.

Execució local PHP 8.4.24: **8/8 PASS**, `exit 0`: detall i resum amb HTTP 200, NIF/noms fiscal HTML escapats i paraula «Error» vàlida; IDs invàlids 422, factura absent 404, rol no-FULL simulat 403, origen no autoritzat 403 i POST 405. Aquesta regressió està connectada als dos runners no-DB del repositori. Vegeu el registre JSON d'HTTP a l'apartat d'evidències.

**Aquesta prova NO és una autenticació real**. La classe `SifInvoiceReadContext`, els rols de sessió i el MySQL físic no s'han executat en aquesta reproducció perquè es doblen explícitament en la fixture. Per tant, **no** pot aprovar els pins de sessió, el gate `safe_to_deploy`, el navegador ni PRE/PROD.


### Addenda d'integració HTTP — origin + gate reals, sessió i GESTIO simulats

L'evidència inicial de vuit peticions HTTP amb origin simulat s'ha ampliat i queda **SUPERADA PER** la bateria actual. El test executable `intranet/tests/test-uc001-historic-http-fake-auth.py` (blob `567e4fae5d4b642ea25ff301e85c70fe3aec6283`) copia sense canvis els wrappers i el controlador històric real, i incorpora també les classes de repositori **reals** `LegacyInvoiceMutationAuthorization` (blob `214e56495463059d426261cc20d1877fa2601944`) i `Uc001ReadChannelGate` (blob `ea7a2777d306257a9b4be66941652ca2d14da022`). La sessió/rol FULL i GESTIO es continuen simulant clarament en un docroot temporal.

Amb PHP `-S` a `127.0.0.1`, **14/14 casos PASS, exit 0**: detall i resum HTTP 200; ID invàlid 422, inexistent 404; rol fals mínim 403; origin i Referer falsos 403; POST 405; Referer vàlid sense Origin acceptat 200; XHR absent rebutjat 403; bootstrap temporal modificat després de pin de SHA → 503; restauració byte a byte → 200. El test calcula els SHA *només dels fitxers de fixture* i **no autoritza mai cap pin, flag o usuari real**.

Separadament, la bateria de GET amb flags OFF i POST d'endpoint retirat continua **6/6 PASS**. Les comprovacions de lectura amb BD simulada de classe real són **12/12 PASS** (detall/resum) i **8/8 PASS** (llistat), després de corregir el doble `require` que feia fallar la primera versió del runner.

Evidència: `documentacio/05-proves-i-evidencies/uc001-browser-history-20261016/real-http-and-list-tests.json`.

**Encara NO EXECUTAT:** autenticació de sessió real, rols/ACL amb backend Intranet, bases de dades WEB/GESTIO/SIF, HTTP amb SIF intern real, navegador ni PDF històric. La prova demostrada no és un GO d'entorn ni certificat de tota la UC.
