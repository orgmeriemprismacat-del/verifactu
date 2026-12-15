# INTRANET / public — frontera HTTP preparada (NO-GO, 04/11/2026)

**No publicar aquesta branca directament al servidor.** Els fitxers d'aquesta carpeta encara no són un desplegament certificat.

## Distribució
- `public/*.php`: 54 passarel·les de pàgina (53 històriques i una de SUPERADMIN) amb destí directe `app/pages/`, comprovació de fitxer i denegació de symlink; a més, el shell recuperat del servidor (`index.php`, `preparar-acces-dev.php`, `comprovar-entorn-dev.php`, `foto-perfil.php`).
- `public/ajax/**`: 83 passarel·les amb destins fixos a `intranet/app/ajax/**` privat, amb directori de treball compatible i sense dispatch dinàmic de rutes.
- `public/css`, `public/js`: localització canònica dels CSS/JS del navegador, inclòs el shell. S'han eliminat 23 CSS i 62 JS duplicats de `intranet/css/` i `intranet/js/` després de comparar-ne els SHA. Les URL HTTP DEV són `/css/...` i `/js/...`; les comprovacions de fitxers han d'apuntar a `intranet/public/`.
- `public/assets`: recursos revisats del ZIP d'INTRANET-DEV, Bootstrap, fonts i llicències; les imatges de perfils són expressament excloses.
- `app/`: classes privades del shell i autorització; `app/inc/comprovarSessio.php` és el bootstrap canònic. Els fitxers homònims de l'arrel i els de `intranet/ajax/` continuen com a ponts PHP **privats i temporals**, pendents de reconciliar, i `inc/comprovarSessio.php` és un pont `require` repetible per compatibilitat d'altres UCs.

## Conciliació de recursos pendents
- Els tres CSS singulars de #1548 (`alumnes-genera-factura-abans-pagar.css`, `table-responsive.css`, `alumnes-mostrar-alumne.css`) són ara a `public/css/`, conciliats amb les fonts Git històriques. La paritat amb els bytes vigents de Comvive continua pendent.
- La consulta d'alumne té a la branca de 20/11/2026 una implementació **nova i limitada**, `public/js/alumnes-mostrar-alumne.js` i `public/ajax/alumnes/consulta.php`, construïda a partir dels elements de lectura originals però **sense promocionar** el JS històric que crida GET mutadors. `alumnes-canvi-curs-sif.js` continua com a candidat privat, amb baixa i canvi de curs deshabilitats a la pàgina. Continua pendent QA autenticada, manifest V2 i HTTP Comvive; veure issue #1568 i el runbook de consulta.
- Totes les fonts `codi-drive/intranet-actual/` i `original/` són comparacions històriques, no evidència de versió FTP, permisos, sessions ni HTTP.
- `/assets/css/general_v5.min.css` coincideix exactament amb `codi-drive/intranet-actual/css/general_v5.min.css` (Git blob `25e81783a4be4c2fc0be4e9aadba0a80398d595b`). Per evitar un CSS duplicat, `alumnes-mostrar-alumne.php` i `sif-verifactu.php` ja l'enllacen des de `/assets/css/`. Aquesta identitat dels blobs no verifica la versió real del servidor. Verificar els recursos del servidor actual abans del desplegament.
- Els tests i els preflights que comprovaven el sistema de fitxers fan servir `public/` per als CSS/JS; les rutes dels controladors PHP es mantenen privades. Cal revisar els tests de navegador/HTTP i les URL que encara apunten a assets absents.
- `scripts/intra_dev_asset_manifest_probe.php` i `scripts/INTRA_DEV_ASSET_PROBE_README.md` (incorporats a `main` via #1548) són eines CLI privades de només lectura; a la candidata també hi ha `scripts/intra_dev_asset_sha_probe.php` i `cli/preflight-dev-login-only.php`, amb la nova suite de 8 proves V2. Cap probe autoritza desplegament ni substitueix el manifest signat del hosting.

## Certificats acadèmics · 20/11/2026 (PR #1956)

El modal de certificats original de Consulta alumne torna a disposar de lectura i descàrrega a la **branca**, però no de desplegament validat. Només s'afegeix el gateway públic fix `/ajax/alumnes/certificat.php` → controlador privat `app/ajax/alumnes/certificat.php`; no s'exposen els antics `mostrarCertificat.php`, `eliminarArxiu.php` ni fitxers PDF temporals.

El servei privat `app/IntranetAcademicCertificateService.php` fa les comprovacions acadèmiques, genera el PDF en memòria amb les mateixes plantilles de `Intranet.php` i registra `OBS CERT` en una descàrrega autoritzada (mai en la previsualització). El fons JPEG original és `public/img/fons_certificat_prisma_sense_adreca.jpg`. El motor Dompdf 3.1.0 i les dependències estan a `intranet/vendor/` (**fora** del DocumentRoot `public/`); s'han reutilitzat els blobs del codi original i conservat la llicència.

Per al certificat d'inscripció, igual que a l'original, fins i tot la previsualització exigeix permís d'edició. El canvi de curs, la baixa, l'edició personal i el modal de detall de matrícula continuen bloquejats.

**NO-GO de deploy** fins a executar PHP lint, provar PDF real i la traça acadèmica contra WEB-DEV, permisos i CSRF dels rols de Secretaria, entorn Comvive i actualització del manifest privat. Vegeu el [runbook](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-ALUMNE-2026-11-20.md).

## Contractes i seguretat
- El shell privat recuperat es basa en l'export parcial `public.zip`, NO en una captura de l'entorn actual.
- El format `PRISMA_INTRA_DEV_ACCESS_V2` exigeix 48 hash pins de rutes relatives a `htdocs/`; falta **el manifest privat vigent** per validar i emetre el nou manifest. No s'ha eliminat ni relaxat el gate.
- Fotografies personals: només `private/assets/img/profiles/` al servidor, fora de Git i del DocumentRoot; `foto-perfil.php` comprova la sessió, usuari i pins abans de retornar una imatge.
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
El JS antic de consulta i el de canvi de curs continuen **sense autorització de promoció**. La nova UI de consulta no és còpia dels consumidors històrics i té un controlador DEV propi amb llista tancada d'accions. El canvi de curs i la baixa romanen desactivats. No s'ha provat encara amb dades ni autenticació al servidor; veure `RECONCILIACIO_LEGACY_JS_TEMPLATES_2026-11-05.md` i el runbook de 20/11/2026.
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

## Extensió SUPERADMIN (05/11/2026)

La candidata `feat/intranet-superadmin-public-app-20261105` afegeix
`public/gestionar-accessos.php`, un **gateway fix** governat per
`IntranetPublicBoundary` que invoca només
`app/pages/gestionar-accessos.php`; no executa cap escriptura a la
passarel·la pública. `app/IntranetAccessManagerPolicy.php` restringeix
el rol al catàleg numèric `rols.ID` i a dues identitats aprovades.
El mòdul s'habilita exclusivament amb configuració privada i després
de les dues migracions de DEV verificades; en absència de flag, respon
503 i no mostra l'administració.

La URL serà `https://intranet-dev.prisma.cat/gestionar-accessos.php`
sense prefix d'alias. El nou test de gateways espera 54 pàgines; la
prova històrica dels blobs de les 53 anteriors es manté congelada.
La configuració privada `additional_admin_account` requereix l'ID
real de `77922662l` per permetre'n el login. Cap credencial ni
manifest privat no s'inclou al repositori.

**NO-GO de desplegament** fins a verificació amb MySQL/HTTP a Comvive
i pla de rollback del login/ACL.


## Fotografies de perfil DEV (15/11/2026)

- Carpeta del sistema de fitxers fora del DocumentRoot: intranet/private/assets/img/profiles/
  (al hosting, htdocs/private/assets/img/profiles/ si htdocs és l'arrel d'INTRANET).
  No és una URL pública: no permetre que Apache serveixi /private/ directament.
- intra_dev.usuaris.IMG_PERFIL ha de contenir preferentment només el nom de fitxer
  (p. ex. meriem-rol-altres.jpg). Els noms nous JPG/JPEG/PNG funcionen sense modificar PHP.
  Les referències històriques de img/perfils/ de dominis coneguts es continuen acceptant.
- GET /foto-perfil.php?file=nom.jpg és l'únic punt de lliurament: sessió,
  identitat DB, nom exacte, JPEG/PNG real i límit de 2 MiB. Si manca, inicial.
- Abans de desplegar aquest canvi, crear la carpeta nova via FTP i copiar-hi
  les fotografies de l'antiga intranet/private/media/assets/img/profiles/.
  No esborrar les fotos anteriors fins a validar una consulta amb sessió.
  Les fotografies personals no s'han de tornar a afegir al repositori.
- Després de copiar els tres PNG associats a noms antics acabats en .jpg,
  revisar i executar manualment la migració
  intranet/database/migrations/2026_11_15_000001_normalize_profile_image_names_dev.sql
  només sobre intra_dev. Fer còpia de seguretat dels valors i provar HTTP.
