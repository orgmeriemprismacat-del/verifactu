# INTRANET-DEV — Reconciliació de fonts legacy (05/11/2026)

**Estat: candidats privats preparats; NO-GO de publicació/HTTP.**

S'han contrastat el Git tree candidat de PR #1554, els fitxers històrics de
codi-drive/intranet-actual, public.zip (85 entrades) i
INTRANET_DEV_ZIP_REVISAT_NO_DESPLEGAR.zip (51 entrades).
**No s'han llegit els bytes vigents de Comvive.**
Els dos ZIP són parcials i no contenen aquests sis JS ni les tres
plantilles pendents. L'existència d'un Git blob antic no equival
a byte-parity de l'FTP actual.

## Sis scripts recuperats i normalitzats

S'han creat sis candidats de revisió a la carpeta privada
intranet/tools/dev-shell-migration/candidates-js/ (no pública).

| Script | Git blob original | Adaptació | Bloqueig |
| --- | --- | --- | --- |
| general.js | b408129d284b89a436e8d0225719833748026236 | 13 URLs PROD corregides | set endpoints de menú absents; POST sense CSRF nou |
| general_v5.js | 2313ec0507b3ee8af8bccc2c789d84c7454ef666 | 8 URLs AJAX, 4 redirects i base DEV | set endpoints de menú absents; POST sense CSRF nou |
| alumnes-mostrar-alumne.js | e2c11a4db8b19b3783ac859a46fabe1ea91dec95 | URL d'API i host intern corregits | endpoints legacy absents; revisar GET mutadors |
| alumnes-mostrar-alumne-economica-sif.js | bf3db65d951e4477733a13f21ece7dc29a0b65af | 2 URLs AJAX corregides | sifSituacioEconomica.php absent; sifDocument.php present |
| alumnes-canvi-curs-sif.js | c3549ab4262395b801cc4c04f16023514c938b78 | depèn del path global de consulta normalitzat | sifCanviCursPreview.php absent i flux de mutació |
| alumnes-mostrar-alumne-uc111.js | 787605d9fb23257ae432a5a34345f4f819ab978e | 1 URL AJAX corregida | mostrarPromocioDocentNovell.php absent |

Aquestes versions són font candidata **no executable des del navegador**.
Conserven lògica històrica per a comparació i no autoritzen producció
ni publiquen pàgines econòmiques incompletes.

## Vuit endpoints legacy del menú sense port segur

Els originals estan a codi-drive/intranet-actual/ajax però no són
controladors nous amb sessió/CSRF/RBAC validats:

- mostrarSideBar.php
- mostrarSideBarUser.php
- actualitzarDesplegableMenu.php
- mostrarSideBarMenu.php
- mostrarSideBarMenu_v5.php
- consultaMenuLateralDesplegat.php
- consultaRolsEdicio.php
- consultaRolsUsuari.php

Els antics usen session_start i unserialize directes, inclouen links
de PROD i actualitzarDesplegableMenu.php fa POST sense el nou CSRF.
No s'han copiat a public/ajax ni app/ajax. Cal portar-los contra
l'autoritat de sessió/RBAC canònica, sense confiar en rols calculats a JS.

## Tres plantilles privades no localitzades

- templates/inscripcions/dades/dadesNecesariesVerificacioDescompte.php
- templates/inscripcions/enviaments/inscripcio.php
- templates/inscripcions/enviaments/novell_usoc.php

app/Template.php crida les dues primeres a
getTemplate_Inscripcions_EnviamentInscripcio i la tercera a
getTemplate_Inscripcions_EnviamentNovellUsoc.

No consten ni als ZIP ni al codi-drive/intranet-actual examinat.
No s'han creat plantilles fictícies. El resolver privat fa fallar
l'accés al fitxer absent i es manté fora de public/.

## Proves preparades

~~~sh
php intranet/tests/test-private-js-reconciliation.php
php intranet/cli/preflight-physical-cutover.php
~~~

La nova prova comprova procedència dels candidats, URL amb prefix DEV,
que els scripts segueixen fora de public/js i detecta endpoints i
plantilles pendents. Està integrada al preflight estructural.
**No s'han executat tests sobre el checkout complet en aquesta sessió**;
una comprovació de procedència privada no substitueix proves HTTP.

## Per tancar la reconciliació definitiva

1. Obtenir per FTP, amb permisos adequats, les versions vigents dels
   sis JS, vuit AJAX i tres plantilles (o constància de la seva absència).
2. Contrastar els bytes/hash actuals amb els Git blobs històrics i els
   candidats normalitzats. No publicar una còpia antiga sense verificar.
3. Reimplementar endpoints necessaris amb control de sessió, RBAC,
   CSRF i mètode HTTP. Retirar GET mutadors.
4. Passar PHP 8.4 lint, tests de frontend, HTTP 200/403/404/503,
   Apache/Alias, cookies DEV/PRE, RBAC i CSRF.
5. Reconciliar el manifest privat V2 amb 48 pins, sense repinar a
   cegues; preparar rollback abans de cutover.

**PR #1554 DRAFT/NO-GO. Sense merge, deploy, FTP, secrets, SQL ni flags.**


## Probe de paritat dels fitxers vigents a Comvive

S'ha afegit **intranet/scripts/intra_dev_legacy_sources_probe.php**,
un script de lectura privada que inspecciona una allowlist fixa de
17 recursos (6 JS + 8 AJAX + 3 plantilles). Comprova versions sota public/js,
js, public/ajax, app/ajax, ajax i templates, sense copiar ni modificar-les.

Si s'instal·la al directori privat scripts de l'arbre real de la intranet,
es pot executar amb el PHP CLI autoritzat de Comvive:

~~~sh
php /RUTA_REAL/intranet/scripts/intra_dev_legacy_sources_probe.php > /RUTA_PRIVADA/intra_dev_legacy_sources_result.json
~~~

El JSON llista per a cada ruta si existeix, si conté symlinks i,
quan existeix, bytes i hashes per a contrastar amb els Git blobs
històrics. No llegeix credencials, ni BD, ni fa requests HTTP,
ni crea arxius, ni activa flags; el destí de la redirecció CLI
ha de ser privat. Sempre retorna estat EVIDENCE_ONLY_NO_GO.

**No s'ha executat contra Comvive:** falta accés a l'arbre FTP/CLI.
La conciliació de bytes del servidor resta pendent fins a obtenir aquest
inventari o una exportació equivalent.
