# INTRANET-DEV — Reconciliació de fonts legacy (05/11/2026)

**Estat: quatre JS preparats a `public/js/` (2 menú + 2 lectures SIF); dos scripts amb fluxos de negoci encara privats. DRAFT/NO-GO d'HTTP i desplegament.**

S'han contrastat el Git tree candidat de PR #1554, els fitxers històrics de
codi-drive/intranet-actual, public.zip (85 entrades) i
INTRANET_DEV_ZIP_REVISAT_NO_DESPLEGAR.zip (51 entrades).
**No s'han llegit els bytes vigents de Comvive.**
Els dos ZIP són parcials i no contenen aquests sis JS ni les tres
plantilles pendents. L'existència d'un Git blob antic no equival
a byte-parity de l'FTP actual.

## Sis scripts recuperats i normalitzats

S'han conservat sis fonts candidates de revisió a la carpeta privada
intranet/tools/dev-shell-migration/candidates-js/ (no pública).

| Script | Git blob original | Adaptació | Bloqueig |
| --- | --- | --- | --- |
| general.js | b408129d284b89a436e8d0225719833748026236 | Host DEV i nou `ajax/menu.php` de només lectura | Tests HTTP / paritat FTP pendents |
| general_v5.js | 2313ec0507b3ee8af8bccc2c789d84c7454ef666 | Host DEV i nou `ajax/menu.php`, preferència visual sense POST | Tests HTTP / paritat FTP pendents |
| alumnes-mostrar-alumne.js | e2c11a4db8b19b3783ac859a46fabe1ea91dec95 | URL d'API i host intern corregits | endpoints legacy absents; revisar GET mutadors |
| alumnes-mostrar-alumne-economica-sif.js | bf3db65d951e4477733a13f21ece7dc29a0b65af | Endpoint nou `sifSituacioEconomica.php` i CSRF | Flags OFF; tests E2E i byte-parity pendents |
| alumnes-canvi-curs-sif.js | c3549ab4262395b801cc4c04f16023514c938b78 | Preview SIF separat amb sessió/CSRF i relectura WEB | Canvi efectiu antic no migrat; USOC es rebutja explícitament |
| alumnes-mostrar-alumne-uc111.js | 787605d9fb23257ae432a5a34345f4f819ab978e | Endpoint nou `mostrarPromocioDocentNovell.php` amb sessió/CSRF | Depèn del carregador original d'alumne, encara no migrat |

Els sis candidats continuen privats com a fonts de contrast. A `public/js/` de la branca DRAFT s'han preparat **quatre** recursos: `general.js`, `general_v5.js`, `alumnes-mostrar-alumne-economica-sif.js` i `alumnes-mostrar-alumne-uc111.js`. **El JS principal d'alumnes i el JS de canvi de curs continuen només privats.**
Conserven lògica històrica per a comparació i no autoritzen producció
ni publiquen pàgines econòmiques incompletes.

## Vuit endpoints del menú: compatibilitat sense duplicar lògica

El menú canònic de DEV és `public/ajax/menu.php` →
`app/ajax/menu.php`, amb accions limitades de lectura. Ara s'han afegit
passarel·les públiques amb els 8 noms històrics, totes dirigides al
mateix controlador, a través de petits adaptadors `app/ajax/`.
Els fitxers originals de `codi-drive/intranet-actual/ajax/` són
fonts històriques i **no** s'han copiat ni executat.

L'accés a totes les rutes exigeix el `IntranetPublicBoundary` del vhost
DEV dedicat `intranet-dev.prisma.cat`, GET per a les set consultes, sessió
revalidada amb rols actuals i política d'origen. Les respostes HTML/text
es mantenen per compatibilitat. Els rols del navegador continuen sent
només pistes visuals: cap endpoint de negoci n'ha de confiar.

`actualitzarDesplegableMenu.php` és **POST exclusiu**; el controlador
únic exigeix Origin o Referer del vhost DEV, XHR, token de sessió CSRF,
`menuExt=0/1` i identitat verificada. L'escriptura es limita a
`usuaris.MENU_EXT` del mateix usuari i exigeix correspondència de
credencial vigent. L'adaptador `IntranetMenuPreferenceWriter` confirma
en BD el valor, i s'executa **només** amb
`INTRA_LEGACY_MENU_WRITE_ENABLED=1` (per defecte OFF). Si el compte BD
no té permisos UPDATE, falla tancat. Els dos JS candidats nous
fan servir `menu.php` i `sessionStorage`, de manera que **no fan
aquest POST**.

Verificació offline a `tests/test-legacy-menu-compat.php`, inclosa
al preflight. **No equival a proves HTTP, BD/SQL, sessió, RBAC, CSRF,
Apache ni paritat FTP real**. S'ha de mantenir DRAFT/NO-GO fins
al circuit d'acceptació. Els dos JS del menú estan preparats a
`public/js/` dins la branca DRAFT, els quatre JS de negoci resten
privats, i cap versió s'ha desplegat a Comvive.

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

La nova prova comprova procedència dels candidats, URL relatives a l'arrel del domini DEV,
que els scripts segueixen fora de public/js i detecta endpoints i
plantilles pendents. Està integrada al preflight estructural.
**No s'han executat tests sobre el checkout complet en aquesta sessió**;
una comprovació de procedència privada no substitueix proves HTTP.

## Adaptació executada a la PR #1554 (05/11/2026)

- Els dos JS generals ja no criden els vuit noms antics. Lectures
  concentrades a `public/ajax/menu.php`, amb controlador privat a
  `app/ajax/menu.php` que revalida sessió, rols, apartats i escapa HTML.
  La visibilitat del menú no substitueix el RBAC dels controladors.
- `actualitzarDesplegableMenu.php` no s'ha portat: `ConnexioIntranet`
  només permet SELECT. El nou JS desa l'expansió al `sessionStorage`
  del navegador i respecta el logout POST amb CSRF del shell DEV.
- Nous endpoints `sifSituacioEconomica.php`, `sifCanviCursPreview.php`
  i `mostrarPromocioDocentNovell.php` a `app/ajax/alumnes/` i gateways
  equivalents a `public/ajax/alumnes/`. Tots utilitzen
  `DevStudentAjaxReadContext` amb sessió revalidada, origen DEV,
  permisos de consulta i CSRF. La consulta econòmica envia la capçalera
  `X-CSRF-Token`. El preview de canvi denega explícitament USOC
  mentre falti el guard especialitzat.
- Nombre esperat de gateways públics AJAX: **87** (83 + 1 + 3).
- Les operacions d'escriptura de fitxa, observacions, baixes, canvi
  de curs efectiu i la cerca antiga NO estan portades. El JS central
  encara les crida i alguns mutadors fan servir GET. No és segur
  publicar-lo.
- Els sis candidats continuen a `candidates-js/`, però els dos JS del menú i els dos clients de lectura SIF també s'han copiat a `public/js/` només a la branca. Els altres dos scripts (consulta central i canvi de curs) continuen exclusivament privats. Els tres endpoints nous
  estan preparats en codi, amb flags d'UI OFF, no certificats
  en servidor. Nova prova estructural
  `tests/test-dev-student-menu-read.php` incorporada al preflight.
- Resten pendents: bytes vius de Comvive, PHP 8.4 de tot el checkout,
  proves autenticades HTTP/Apache/ACL/CSRF, tres plantilles privades
  i els 48 SHA del manifest `PRISMA_INTRA_DEV_ACCESS_V2`.

**DRAFT / NO-GO:** cap merge, desplegament, SQL, secret ni flag canviat.

## Per tancar la reconciliació definitiva

1. Obtenir per FTP, amb permisos adequats, les versions vigents dels
   sis JS, vuit AJAX i tres plantilles (o constància de la seva absència).
2. Contrastar els bytes/hash actuals amb els Git blobs històrics i els
   candidats normalitzats. No publicar una còpia antiga sense verificar.
3. Reimplementar endpoints necessaris amb control de sessió, RBAC,
   CSRF i mètode HTTP. Retirar GET mutadors.
4. Passar PHP 8.4 lint, tests de frontend, HTTP 200/403/404/503,
   virtual host Apache sense Alias, cookies DEV/PRE, RBAC i CSRF.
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

## Correcció de domini (05/11/2026)

Els sis candidats continuen privats i bloquejats. Les URL literals de revisió
s'han normalitzat de l'antic prefix a `/`, ja que l'accés confirmat és
`https://intranet-dev.prisma.cat/` amb DocumentRoot `intranet/public/`.
Això **no** valida endpoints ni permet publicar aquests JS.
