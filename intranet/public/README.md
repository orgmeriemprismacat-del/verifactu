# INTRANET / public — frontera HTTP preparada (NO-GO, 04/11/2026)

**No publicar aquesta branca directament al servidor.** Els fitxers d'aquesta carpeta encara no són un desplegament certificat.

## Distribució
- `public/*.php`: 53 passarel·les de pàgina amb destí directe `app/pages/`, comprovació de fitxer i denegació de symlink; a més, el shell recuperat del servidor (`index.php`, `preparar-acces-dev.php`, `comprovar-entorn-dev.php`, `foto-perfil.php`).
- `public/ajax/**`: 83 passarel·les amb destins fixos a `intranet/app/ajax/**` privat, amb directori de treball compatible i sense dispatch dinàmic de rutes.
- `public/css`, `public/js`: localització canònica dels CSS/JS del navegador, inclòs el shell. S'han eliminat 23 CSS i 62 JS duplicats de `intranet/css/` i `intranet/js/` després de comparar-ne els SHA. Les URL HTTP DEV són `/css/...` i `/js/...`; les comprovacions de fitxers han d'apuntar a `intranet/public/`.
- `public/assets`: recursos revisats del ZIP d'INTRANET-DEV, Bootstrap, fonts i llicències; les imatges de perfils són expressament excloses.
- `app/`: classes privades del shell i autorització; `app/inc/comprovarSessio.php` és el bootstrap canònic. Els fitxers homònims de l'arrel i els de `intranet/ajax/` continuen com a ponts PHP **privats i temporals**, pendents de reconciliar, i `inc/comprovarSessio.php` és un pont `require` repetible per compatibilitat d'altres UCs.

## Conciliació de recursos pendents
- Les còpies canòniques consolidades són idèntiques a les antigues, però el checkout Git encara no inclou tots els assets que referencien les pantalles llegades (p. ex., `alumnes-mostrar-alumne.php` demana `/js/general_v5.js`, `/js/alumnes-mostrar-alumne.js` i `/css/alumnes-mostrar-alumne.css`; `alumnes-genera-factura-abans-pagar.php` demana `/js/general.js`). La còpia de `codi-drive/intranet-actual/` és històrica: no es promociona ni es considera una versió vigent verificada.
- `/assets/css/general_v5.min.css` coincideix exactament amb `codi-drive/intranet-actual/css/general_v5.min.css` (Git blob `25e81783a4be4c2fc0be4e9aadba0a80398d595b`). Per evitar un CSS duplicat, `alumnes-mostrar-alumne.php` i `sif-verifactu.php` ja l'enllacen des de `/assets/css/`. Aquesta identitat dels blobs no verifica la versió real del servidor. Verificar els recursos del servidor actual abans del desplegament.
- Els tests i els preflights que comprovaven el sistema de fitxers fan servir `public/` per als CSS/JS; les rutes dels controladors PHP es mantenen privades. Cal revisar els tests de navegador/HTTP i les URL que encara apunten a assets absents.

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

## Topologia DEV vigent (correcció del 05/11/2026, NO-GO)

DEV és **https://intranet-dev.prisma.cat/**, servit per un virtual host
Apache dedicat amb **DocumentRoot = `intranet/public/`**. La URL no
té cap subruta `/intranet-dev/` ni requereix cap Alias.
Login, perfil, AJAX, CSS, JS i imatges utilitzen rutes des de `/`
(per exemple, `/ajax/...`, `/css/...`, `/js/...`).
La cookie `PRISMA_INTRA_DEV_SESSION` és host-only amb `Path=/`,
Secure, HttpOnly i SameSite=Strict. PHP exigeix el host DEV i que
`SCRIPT_FILENAME` i `DOCUMENT_ROOT` estiguin dins i exactament
a `intranet/public/`, respectivament. L'antiga hipòtesi
`intranet-pre.prisma.cat/intranet-dev/` és incorrecta i no s'accepta.

PRE és un entorn separat; no es modifica aquí el seu host ni les seves rutes.
Encara cal verificar el virtual host real de Comvive, `AllowOverride`,
aïllament de fitxers privats, sessions, manifest V2 i HTTP autenticat.
Aquest canvi de codi no equival a un desplegament verificat.

## Recursos i ponts pendents
La revisió de les 53 fonts de pàgina identifica JavaScript citat però
absent al repositori: `general.js`, `general_v5.js`,
`alumnes-mostrar-alumne.js`,
`alumnes-mostrar-alumne-economica-sif.js`,
`alumnes-canvi-curs-sif.js` i
`alumnes-mostrar-alumne-uc111.js`.
La còpia a `codi-drive/intranet-actual/js` **no és font desplegada
verificada**: algunes versions antigues encara criden la producció o
endpoints absents. No promocionar-les per omplir forats sense reconciliar
el codi del servidor; mantenir les funcionalitats afectades desactivades.
Els ponts PHP privats a l'arrel, `ajax/` i `inc/` es retiraran només
quan les dependències de PHP, CLI i tests les deixin d'utilitzar.

## Comprovacions offline
`php intranet/tests/test-public-gateway-boundary.php`

`php intranet/tests/test-direct-public-page-gateways.php`

`php intranet/tests/test-direct-public-ajax-gateways.php`

`php intranet/cli/preflight-shared-intranet-host.php` (font alineada; la verificació HTTP continua pendent)

`python3 intranet/tools/dev-shell-migration/prepare_intranet_dev_shell.py public.zip intranet/tools/dev-shell-migration/staged`

`python3 intranet/tools/dev-shell-migration/test_intranet_dev_shell.py`

Aquests controls no demostren disponibilitat al servidor. Estat **NO-GO**.
