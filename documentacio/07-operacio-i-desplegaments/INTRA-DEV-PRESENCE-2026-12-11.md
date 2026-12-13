# Monitor de presència INTRANET-DEV · instal·lació selectiva

Candidat, no GO automàtic. No utilitzar per control horari. Informar l'equip abans d'activar. Només sessions autenticades; no IP ni URLs amb dades.
1. Verificar SELECT DATABASE(), @@server_uuid de intra_dev amb el scope privat ja aprovat. Fer backup. Executar la migració 2026_12_11_000001_intranet_access_log_dev.sql via phpMyAdmin; confirmar SHOW CREATE TABLE. No copiar a altres BDs.
2. Crear compte dedicat amb SELECT/INSERT/UPDATE només a intra_dev.intranet_access_log; no reutilitzar els permisos d'identitat o de facturació.
3. FTP selectiu: app/IntranetDevPresence.php, app/IntranetRuntimeEnvironment.php, app/inc/comprovarSessio.php, app/IntranetDevAccess.php, app/IntranetDevHome.php, app/IntranetDevPresenceAccess.php, app/IntranetPublicBoundary.php, app/LegacyMenuRoleVisibility.php, app/pages/registre-accessos.php, public/.htaccess, public/registre-accessos.php, public/dev-presence-heartbeat.php, public/js/dev-presence.js, public/js/registre-accessos.js; vistes independents amb pageTag: app/pages/alumnes-mostrar-alumne.php, app/pages/alumnes-factura.php, app/pages/alumnes-baixa-sif.php, app/pages/regals-gestio.php, app/pages/alumnes-autoritzar-pagador.php, app/pages/facturacio-relacions.php, app/pages/factura-tractament.php, app/pages/sif-verifactu.php, app/pages/saldos-crear.php, app/pages/alumnes-devolucio-sif.php, app/pages/confirmacio-matricula.php, app/pages/alumnes-pagaments-compartits.php, app/pages/alumnes-usoc-financament.php. Comparar amb hosting abans de sobreescriure, backup i verificar dependències. No copiar una carpeta completa de main.
4. Amb codi compatible instal·lat, executar 2026_12_11_000002_presence_menu_acl_dev.sql; preflight_ok=1, una fila nova sota Developer, READ SUPERADMIN, EDIT/SEND buits. Reexecució no sobreescriu ACL. Afegir les claus de config/dev-presence.runtime.example.ini al runtime privat, no duplicar claus. Mantenir OFF fins a verificar la connexió. Activar INTRA_DEV_PRESENCE_ENABLED="1" només a DEV.
5. Validar login, logout, diverses pestanyes i comptes, expiració i revocació, CSRF absent, host PRE/PROD, fallada de BD i flag OFF; confirmar cap canvi en autenticació ni circuits fiscals. Verificar shell compartit i altres pàgines: el shell i les 13 vistes independents anteriors carreguen el senyal si comparteixen el bootstrap i el token DEV; qualsevol altra pantalla no adaptada només té detecció per bootstrap comú. El heartbeat avorta l'escriptura de sessió i no renova dev_seen_at; no canvia les expiracions ni els gates particulars. No inferir absència de sessions de cap senyal.
6. Developer → Registre d’accessos: ruta neta /developer/registre-accessos/ i ACL READ pròpia; inicialment SUPERADMIN dels propietaris tècnics. Altres rols només per concessió explícita a Gestionar accessos i visibilitat del pare; EDIT/SEND no tenen operacions. Filtre per usuari i dates de l’últim senyal dins dels últims 30 dies; comptadors globals. Actualització parcial cada 60 s si visible, amb revalidació READ i sense renovar sessió. Provar ruta directa, menú, denegació, revocació, filtres, refresc i no ús d’ACL Gestionar accessos. Hores de Barcelona (emmagatzematge UTC). Màxim 100 sessions, finestra 30 dies; no és cens exhaustiu. La navegació indica el controlador fix (no l'URL detallada); el senyal visible no és activitat humana. Una sessió prèvia detectada no inventa hora de login. La sortida del navegador no és logout explícit.
7. Rollback: desactivar el flag primer; si cal, restaurar fitxers FTP originals. No eliminar la taula per rollback. Retenció física i purga a acordar; no es programa eliminació automàtica.

## Enduriment de la revisió
- El senyal i la navegació del monitor respecten el timeout DEV existent de 1800 s; no es canvia l’autenticació. No es compten polls ni subrecursos amb Fetch Metadata. Identitat del senyal vinculada al mateix actor verificat; actualització del senyal limitada també a SQL (45 s), independent del nombre de pestanyes. El refresc del panell allibera el bloqueig de sessió abans de les consultes; noms consultats amb el lector DEV físic ja verificat. Provar aquests casos amb dues pestanyes i sessió caducada. No garanteix cobertura de pantalles no adaptades ni absència de sessions.

## Recuperació de fallades temporals
- Si la consulta inicial del monitor falla, es manté el contenidor de refresc i es pot recuperar el panell complet (incloent filtres) quan la BD torna a estar disponible. Una fallada del fragment no mostra comptadors antics ni un estat d'actualització correcte. Els dos fetch de presència tenen timeout client de 10 s i reintenten en el següent cicle visible. No canvia el timeout d'autenticació ni acredita absència de sessions.
- Prova pendent a DEV: simular error inicial del compte dedicat, restaurar la connexió i verificar recuperació sense recarregar; simular error/timeout en refresc i recuperar; verificar que els filtres en edició no es perden i que 401/403/404 aturen el refresc.

## Inventari de cobertura ampliada (11/12/2026)
Revisió estàtica dels 59 controladors directes de `intranet/app/pages/`. A més de les 13 vistes inicials, els 36 fitxers següents incorporen el tag condicional o el helper de formularis (49 controladors amb tag directe/preparat, inclosos 2 amb barrera de release incondicional). Afegir-los a l'FTP selectiu; **pujar primer `app/IntranetDevPresence.php` actualitzat amb flag OFF**, després les pàgines i `app/SifFiscalAuditNavigation.php`. No substituir fitxers de hosting sense comparar-los.

- `app/pages/alumnes-compensacio-saldo.php`
- `app/pages/alumnes-genera-factura-abans-pagar.php`
- `app/pages/alumnes-recuperacio-pagaments-v1.php`
- `app/pages/facturacio-sif-pagador-escola.php`
- `app/pages/factures-historiques.php`
- `app/pages/uc030-revisio-capcal.php`
- `app/pages/uc075-registre-anullacio.php`
- `app/pages/uc076-registre-subsanacio.php`
- `app/pages/uc090-aprovar-descompte.php`
- `app/pages/uc090-autoritzar-pagador.php`
- `app/pages/uc090-autoritzar-preu.php`
- `app/pages/uc090-correccio-fiscal.php`
- `app/pages/uc090-justificant.php`
- `app/pages/uc090-liquidacio-devolucio.php`
- `app/pages/uc090-liquidacio-saldo.php`
- `app/pages/sif-acces-auditor.php`
- `app/pages/sif-registre-fiscal.php`
- `app/pages/uc090-sollicitud-descompte.php`
- `app/pages/uc116-justificants.php`
- `app/pages/uc130-groups.php`
- `app/pages/administrar-descomptes-sensibles.php`
- `app/pages/validar-descomptes-sensibles.php`
- `app/pages/uc090-contacte-notificacio-familia.php`
- `app/pages/uc090-familia-factures.php`
- `app/pages/uc090-liquidacio-devolucio-familia.php`
- `app/pages/uc090-liquidacio-saldo-familia.php`
- `app/pages/uc090-mandat-pagador-familia.php`
- `app/pages/uc090-pla-liquidacio-familia.php`
- `app/pages/uc090-rectificatives-familia.php`
- `app/pages/uc090-recuperar-notificacio-familia.php`
- `app/pages/uc090-recuperar-notificacio.php`
- `app/pages/uc090-repartiment-fiscal.php`
- `app/pages/uc090-repartiment-pagadors.php`
- `app/pages/uc090-revisio-pagadors-familia.php`
- `app/pages/enllac-pagament-curs.php`
- `app/pages/alumnes-pagaments.php`

- Shell compartit: `gestionar-accessos`, `facturacio-sif-bloquejar-enllac`, `alumnes-validar-descomptes`, `dades-historic-validacio-descomptes`, `registre-accessos` i la vista render-only `notificacions`. No duplicar tags.
- `sif-registres-aeat` passa per `app/SifFiscalAuditNavigation.php`: el descobriment UC035 autoritzat incorpora el tag amb nonce; la barrera UC009 es conserva.
- Redireccions sense HTML propi: `alumnes-descomptes-historics`, `alumnes-validar-descomptes-alternatiu`, `uc130-enrollment` (destí WEB fora de l'abast).
- `alumnes-pagaments` i `alumnes-genera-factura-abans-pagar` mantenen HTTP 503 incondicional; el tag només està preparat en HTML posterior inabastable. No compten com a funcionalitats operatives ni s'aixequen gates. També es preserven tots els flags i ACL dels altres UC.
- Dues pantalles de descomptes sensibles reutilitzen el nonce CSP existent. Els formularis abans sense JS només amb monitor DEV habilitat i després de l'autorització reben nonce exclusiu del script de presència i connect-src self; es conserva default-src none, form-action, base-uri quan existia i frame-ancestors. Sense unsafe-inline o scripts externs nous; OFF conserva CSP anterior. Validar headers reals (incloent Apache) i errors/denegacions.
- Navegació GET de document en iframe/frame reconeguda; polls, AJAX, POST i subrecursos continuen exclosos de la classificació de navegació. Un iframe ocult pot donar senyal mentre el document superior és visible; no acredita ús humà. El senyal no renova autenticació. Validar visibilitat, expiració i diverses pestanyes.
- Inventari del repositori, no cens del hosting: cap prova de navegador, PHP 8.5, MySQL, ACL real ni activació. Provar cada ruta habilitada amb flag ON/OFF, permís/denegació i CSP; verificar cap petició a /dev-presence-heartbeat.php amb flag OFF i cap dada de formulari al registre. Les pàgines amb flags de negoci OFF no s'han d'activar només per provar presència.


### Refresc i canvi de dia (11/12/2026)
- Els resultats mostren l'interval i l'usuari efectivament aplicats. En el canvi de dia, la finestra per defecte s'actualitza amb el formulari si no hi ha edicions ni focus; si s'està editant, es preserven els camps i es mostra el filtre real a l'històric.
- HTTP 400 (interval fora de la finestra) elimina els resultats antics i atura el refresc fins a filtrar de nou o netejar l'interval. HTTP 401/403/404 continuen aturant el refresc; 503 i error de fragment permeten recuperació.
- `node --check intranet/public/js/registre-accessos.js` i `node intranet/tests/test-dev-presence-refresh.cjs`: correctes amb Node 22.16.0, 8 escenaris amb DOM i HTTP simulats. Blob JS local verificat contra GitHub `042a63ae3ef8d12a0c7ad5d8b89707cd27fcf227`. No equival a prova de navegador, PHP 8.5, SQL ni HTTP real. Verificar a DEV canvi de dia, edició de filtres, caducitat, recuperació i canvi de permisos abans d'activar. FTP: pujar JS i controlador amb versió `20261211-3`, a més del helper actualitzat, mantenint flag OFF.


### Coordinació de heartbeat entre pestanyes (11/12/2026)
- Web Locks (no espera si el lock està ocupat) i BroadcastChannel opcionals, per grup derivat del CSRF amb HMAC de propòsit separat. El grup no autoritza peticions; el servidor continua verificant l'autenticació, el token i l'actor. Cap token o grup a localStorage/sessionStorage, ni nou registre personal. No es transmeten identitats al canal, només el missatge de senyal reeixit.
- Revisió d'elegibilitat cada 15 s, separació local i entre senyals correctes de 55 s (cadència nominal 60 s). Només HTTP 204 anuncia èxit; 503/timeout no silencia altres pestanyes. 401/403/404 aturen la pestanya. Sense suport de les dues APIs o amb servei de locks bloquejat, heartbeat independent. SQL conserva el límit de 45 s. La coordinació és de millor esforç: pestanyes noves que no han rebut un missatge anterior, missatges retardats i perfils/navegadors separats poden generar peticions addicionals; no es garanteix una única petició per minut.
- Les pàgines obertes abans del desplegament/activació sense tag no poden començar a enviar heartbeat per si mateixes: cal navegació o recàrrega. No interpretar absència de senyal com absència d'usuaris. Una sessió prèvia detectada per navegació conserva LOGIN_AT NULL.
- Validació local Node 22.16.0: node --check i 10 escenaris del fitxer intranet/tests/test-dev-presence-heartbeat.cjs correctes amb DOM, locks, canal i HTTP simulats. Blobs verificats: JS 51771a726e572088e60ece424b3d9a0ebd9985c9; test 0c94cc09b54504bca9484aed102b06255c185a8c. Sense prova de navegador, PHP 8.5 ni MySQL real. FTP: JS primer, helper amb versió 20261211-6 després, mantenir flag OFF. No canviar l'expiració de sessió ni el contracte del heartbeat.
