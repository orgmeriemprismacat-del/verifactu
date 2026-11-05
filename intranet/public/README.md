# INTRANET / public — frontera HTTP preparada (NO-GO, 04/11/2026)

**No publicar aquesta branca directament al servidor.** Els fitxers d'aquesta carpeta encara no són un desplegament certificat.

## Distribució
- `public/*.php`: 53 passarel·les de pàgina i el shell recuperat del servidor (`index.php`, `preparar-acces-dev.php`, `comprovar-entorn-dev.php`, `foto-perfil.php`).
- `public/ajax/**`: 83 passarel·les amb destins fixos a `intranet/ajax/**` privat, amb directori de treball compatible i sense dispatch dinàmic de rutes.
- `public/css`, `public/js`: localització canònica dels CSS/JS del navegador, inclòs el shell. S'han eliminat 23 CSS i 62 JS duplicats de `intranet/css/` i `intranet/js/` després de comparar-ne els SHA. Les URL HTTP continuen essent `/css/...` i `/js/...`; les comprovacions de fitxers han d'apuntar a `intranet/public/`.
- `public/assets`: recursos revisats del ZIP d'INTRANET-DEV, Bootstrap, fonts i llicències; les imatges de perfils són expressament excloses.
- `app/`: classes privades del shell i autorització; `app/inc/comprovarSessio.php` és el bootstrap canònic. Els 7 fitxers homònims de l'arrel són ponts `require_once`, i `inc/comprovarSessio.php` és un pont `require` repetible per compatibilitat d'altres UCs.

## Conciliació de recursos pendents
- S'han incorporat a `public/css/` tres CSS des de blobs idèntics de `original/intranet` i `codi-drive/intranet-actual`: `alumnes-genera-factura-abans-pagar.css`, `table-responsive.css` i `alumnes-mostrar-alumne.css`. Són candidates de revisió, no comparacions amb els bytes del servidor actual.
- Encara hi ha **sis JavaScript sense equivalència amb el servidor acreditada**: `general.js`, `general_v5.js`, `alumnes-mostrar-alumne.js`, `alumnes-mostrar-alumne-economica-sif.js`, `alumnes-canvi-curs-sif.js` i `alumnes-mostrar-alumne-uc111.js`. No promocionar-los des de còpies històriques sense proves dels fluxos.
- `/assets/css/general_v5.min.css` coincideix exactament amb `codi-drive/intranet-actual/css/general_v5.min.css` (Git blob `25e81783a4be4c2fc0be4e9aadba0a80398d595b`). Les pàgines que el consumeixen l'enllacen des de `/assets/css/`.
- Auditoria estàtica del checkout (PHP de pàgines + `app/`): 74 fonts amb 117 referències literals CSS/JS. La revisió complementària d'83 endpoints `ajax/`, 13 components `uc130/` i la plantilla privada no ha trobat altres rutes CSS/JS literals; la càrrega dinàmica continua pendent. La prova del DocumentRoot, PHP-FPM, permisos i navegador no està certificada.
- Per confrontar fitxers al hosting i comprovar el conjunt de 48 pins V2 sense exposar secrets, vegeu `../scripts/intra_dev_asset_manifest_probe.php` i `../scripts/INTRA_DEV_ASSET_PROBE_README.md`. Cap resultat de CLI autoritza desplegar.
- Les rutes dels controladors PHP es mantenen privades. Cal provar les suites de navegador i les URL amb el DocumentRoot real abans de fer merge.

## Contractes i seguretat
- El shell privat recuperat es basa en l'export parcial `public.zip`, NO en una captura de l'entorn actual.
- El format `PRISMA_INTRA_DEV_ACCESS_V2` exigeix 48 hash pins de rutes relatives a `htdocs/`; falta **el manifest privat vigent** per validar i emetre el nou manifest. No s'ha eliminat ni relaxat el gate.
- Fotografies personals: només `private/media/assets/img/profiles/` al servidor, fora de Git i del DocumentRoot; `foto-perfil.php` comprova la sessió, usuari i pins abans de retornar una imatge.
- `htdocs/private/config` ha de romandre fora del repositori. No copiar les propostes de manifest com si fossin configuracions vàlides.
- Els endpoints antics no s'han reauditat individualment en aquesta PR. Provar autenticació, permisos, mètodes, CSRF i respostes abans d'activar el router.
- Reconciliació de les 7 classes i el bootstrap preparada al repositori; encara cal contrastar els fitxers reals del hosting, regenerar i aprovar manualment el manifest V2 afectat, i executar proves PHP 8.4 / Apache / HTTP abans de fusionar.
- No hi ha connexions MySQL ni desplegament real certificats per aquesta PR.

## Auditoria específica de CSS/JS
- `php intranet/tools/audit-browser-assets.php`: CLI de només lectura. Revisa URL CSS/JS literals a PHP i plantilles, imports CSS, absència de les carpetes antigues i symlinks d'assets. Reporta rutes relatives, mai secrets ni rutes completes. **Exit 2** si hi ha recursos absents o insegurs; un resultat estàtic correcte **mai** autoritza desplegar.
- `php intranet/tests/test-browser-asset-audit.php`: 6 casos de prova amb fixtures aïllades (sense BD, sessió ni HTTP). PASS local PHP 8.4. Encara falta executar l'auditoria sobre el checkout íntegre i validar les peticions HTTP al servidor.
- Cobertura limitada: URLs construïdes dinàmicament al PHP/JS, versions efectives a Comvive, permisos, CSP i comportament visual no es poden certificar amb aquesta comprovació.

## Comprovacions offline
`php intranet/tests/test-public-gateway-boundary.php`

`python3 intranet/tools/dev-shell-migration/prepare_intranet_dev_shell.py public.zip intranet/tools/dev-shell-migration/staged`

`python3 intranet/tools/dev-shell-migration/test_intranet_dev_shell.py`

Aquests controls no demostren disponibilitat al servidor. Estat **NO-GO**.
