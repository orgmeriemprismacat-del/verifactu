# INTRANET-DEV · Acceptació de la separació pública/privada (04/11/2026)

**Estat:** DRAFT / NO-GO. Pla d'acceptació i evidència de codi, no certificat
d'Apache, Comvive, MySQL, sessió o desplegament. Afecta només INTRANET-DEV.
Font d'arquitectura física: `DEC-INTRA-PUBLIC-2026-11-04-01`.
El host compartit proposat el 30/10 ha quedat substituït per
l'accés DEV confirmat el 05/11: domini dedicat i URL arrel.

## Arbre candidat

- `intranet/public/`: quatre entrades shell (index, preparar accés, comprovació d'entorn i
  avatar), 53 gateways de pàgines i 83 gateways AJAX que passen directament a
  `app/pages/` i `app/ajax/`; només CSS, JS, assets, imatges públiques i .htaccess.
- `intranet/app/`: pàgines, controladors, classes, serveis i sessió privada; `templates/`,
  `config/`, `database/`, `cli/`, `tests/` fora del DocumentRoot.
- `intranet/*.php`, `intranet/ajax/` i `intranet/inc/`: ponts privats
  **encara existents** per consumidors interns/QA, mai publicables ni eliminables
  en bloc fins a proves de dependències completes.

## Ruta de servidor obligatòria

DEV = **`https://intranet-dev.prisma.cat/`**, amb virtual host Apache propi i
**DocumentRoot = `intranet/public/`**, sense `/intranet-dev/` ni Alias.
PRE és independent i el seu mapatge no s'infereix d'aquest.
`app/`, `templates/`, `private/`, `config/`, `database/`,
`cli/` i `tests/` han de ser físicament privats.
La cookie DEV és host-only: `Path=/`, Secure, HttpOnly i SameSite=Strict.
PHP valida el host, HTTPS, `SCRIPT_FILENAME` a `public/` i
`DOCUMENT_ROOT` exactament igual a `intranet/public/`.
Comvive ha de confirmar el virtual host, `AllowOverride`, RewriteBase,
aïllament PRE i comportament real; `.htaccess` no ho demostra.

## Proves estructurals en checkout complet (PHP 8.4 CLI)

```sh
php intranet/tests/test-direct-public-page-gateways.php
php intranet/tests/test-direct-public-ajax-gateways.php
php intranet/tests/test-private-canonical-includes.php
php intranet/tests/test-private-template-dependencies.php
php intranet/tests/test-physical-private-root.php
php intranet/tests/test-dev-explicit-rewrites.php
php intranet/tests/test-private-page-relocation.php
php intranet/tests/test-dev-url-boundary.php
php intranet/cli/preflight-shared-intranet-host.php
php intranet/cli/audit-private-compat-bridges.php
php intranet/tools/audit-browser-assets.php
python3 intranet/tests/intra_dev_login_http_smoke.py --self-test
```

**Criteris:** inventari i passarel·les sense destins absents/symlinks,
transformacions reversibles de pàgines, sintaxi PHP 8.4 a tot el checkout,
cap PHP privat sota `public/`, cap URL DEV amb el prefix antic ni domini PRE.
Les auditoríes de recursos i ponts poden retornar **exit 2 / NO-GO**
mentre hi hagi absències; aquest resultat no s'ha d'ocultar ni considerar PASS.
No s'han executat aquí els tests sobre un checkout complet.

## Blocadors comprovats per inventari del Git candidat

Sis JS referenciats en pàgines però absents de `public/js/`:
`general.js`, `general_v5.js`,
`alumnes-mostrar-alumne.js`,
`alumnes-mostrar-alumne-economica-sif.js`,
`alumnes-canvi-curs-sif.js` i
`alumnes-mostrar-alumne-uc111.js`.
Els tres últims estan condicionats per flags, però no equivalen a un
paquet funcional validat. Les còpies històriques de
`codi-drive/intranet-actual` no es promocionen sense comparar els bytes
vigents al servidor: algunes criden URLs de producció o endpoints absents.

La llista completa dels consumidors de ponts privats i de rutes dinàmiques
s'ha de produir executant `cli/audit-private-compat-bridges.php`. Aquest
auditor té sortida **NO-GO** fins que `intranet/*.php`,
`intranet/ajax/` i `intranet/inc/` deixin de ser necessaris; no
esborra automàticament fitxers ni substitueix un audit HTTP.

## Acceptació d'entorn abans del cutover

1. Confirmar per escrit el virtual host dedicat i el DocumentRoot `intranet/public/`, i les regles Apache efectives,
   incloent `AllowOverride`/RewriteBase i protecció sense descàrrega
   d'`app/`, `inc/`, `config/`, `private/`, `templates/`,
   `tests/`, SQL, backups i secrets; comprovar PRE separat.
2. Conciliar els JS/actius del servidor amb SHA i dependències; completar
   només els assets verificats, sense reintroduir GET mutadors.
3. Reconciliar manualment el manifest privat `PRISMA_INTRA_DEV_ACCESS_V2`
   (48 pins) amb els fitxers exactes de l'host. No generar-lo ni
   regenerar-lo a cegues; mantenir `DEV_ACCESS_PACKAGE_HASH_MISMATCH`
   fail-closed i cap secret dins Git.
4. Amb compte DEV autoritzat, demostrar GET login 200/CSRF/cookie amb
   `Path=/`, POST login 303/rotació SID, GET home 200,
   POST logout 303/CSRF i retorn al formulari. Revisar cookies
   separades de PRE sense imprimir contrasenyes.
5. Provar negativament ACL de consulta/escriptura, CSRF, mètodes, AJAX
   503 de UCs OFF, rutes retirades i URL directa a fitxers privats.
   Registrar resultats HTTP reals sense dades personals o fiscals.
6. Preparar backup/rollback i només llavors plantejar integració a
   `main` i desplegament supervisat. Cap flag SIF, SQL, SMTP ni
   pagament no s'activa per aquesta migració física.

**L'estat es manté NO-GO fins que totes les evidències obligatòries
siguin reals i revisades.**

## Prova addicional i comparació del ZIP (passada posterior)

- S'ha incorporat `tests/test-private-canonical-includes.php`, validat sintàcticament amb PHP CLI com a fitxer aïllat. Està **pendent d'execució en un checkout complet** i no constitueix prova d'inici de sessió, Apache, permisos o CSRF.
- La comparació de **13 fitxers representatius** del `public.zip` amb els Git blobs de la branca confirma que els 13 tenen destí canònic; 3 recursos estàtics tenen contingut idèntic, els 10 restants presenten diferències. No s'ha de substituir el shell actual pels bytes antics perquè les modificacions de host, prefix i proteccions s'han de revisar i provar funcionalment.
- Les dependències literals de classes dels controladors/pàgines canònics s'han adaptat a `app/`; mantindre els ponts `intranet/*.php`, `ajax/` i `inc/` fins a evidència real d'absència de consumidors.

**Aquest document continua sent un NO-GO.**

## Nova auditoria de classes internes i plantilles (04/11/2026)

- Classes/serveis de `app/` també estaven carregant alguns fitxers via `intranet/*.php`. S'han reescrit els `require/include` literals resolubles cap a la ubicació canònica `app/`, conservant els accessos expressos a `private/`, `templates/` i `public/`. Els dos monòlits de més d'1 MB, `Intranet.php` i `IntranetProva.php`, requereixen lint i auditoria local del checkout complet perquè la lectura individual limitada del connector no permet inspeccionar-los de cap a peus.
- La prova de procedència de 53 pàgines `test-private-page-relocation.php` manté els SHA històrics i ara fixa a més els SHA Git de les pàgines canòniques després dels canvis aprovats de dependències, sense fingir que només s'ha canviat el prefix URL.
- La prova nova `test-private-template-dependencies.php` detecta **3 plantilles privades absents** que `app/Template.php` encara requereix: `templates/inscripcions/dades/dadesNecesariesVerificacioDescompte.php`, `templates/inscripcions/enviaments/inscripcio.php` i `templates/inscripcions/enviaments/novell_usoc.php`. No apareixen tampoc a l'inventari de les dues carpetes històriques conegudes de GitHub. No crear cap plantilla fictícia ni copiar contingut privat a `public/`.
- Encara resten sis JS legacy absents. El `public.zip` actual conté únicament l'antic shell parcial i **cap** d'aquests sis JS. Còpies històriques al repositori apunten a host de producció o endpoints que no existeixen al candidat: aquesta absència impedeix afirmar que la consulta legacy d'alumne funciona. Mantindre flags OFF i no habilitar aquesta interfície fins a migrar endpoints de manera explícita i validar-los.
- **NO-GO**: el mapatge del virtual host DEV, els pins privats V2, les proves de PHP 8.4 de tot el checkout, el login `index → home → logout`, permisos, CSRF i aïllament DEV/PRE no s'han pogut comprovar sobre Comvive. No s'han modificat fitxers al hosting ni secrets.

## Frontera HTTP del domini DEV dedicat — revisió del 05/11

Les 53 passarel·les de pàgina i les 83 AJAX executen el control privat
`app/IntranetPublicBoundary.php` abans de delegar en els controladors.
S'exigeix host DEV, URL des de `/`, HTTPS, `SCRIPT_FILENAME` exacte
i DocumentRoot exactament igual a `intranet/public/`. Només s'accepten els
tres deep links explícits reescrits per Apache.

Prova sintètica: `php intranet/tests/test-public-http-boundary.php`
(12 casos sense BD ni xarxa, executats amb PHP 8.4 en una fixture local).
No és una prova d'Apache o del servidor real. La conciliació dels recursos,
ponts, manifest privat V2, login i ACL/CSRF continua pendent.
**DRAFT / NO-GO. Cap merge ni desplegament.**


## Passada de preflight físic integrada — 04/11/2026

S'ha preparat un únic preflight **només CLI i sense canvis de dades**:

```sh
php intranet/cli/preflight-physical-cutover.php
```

Recorre els PHP del checkout (incloent els ponts de compatibilitat), n'executa
el lint amb el mateix PHP CLI i agrega les 12 comprovacions estàtiques
d'estructura, gateways, dependències privades, URL, fitxers JS/CSS,
plantilles i host. Emet un JSON de problemes. El codi no executa proves
HTTP, no obre BD, no actualitza secrets ni fa deploy. Un resultat
`STATIC_PASS_SERVER_EVIDENCE_PENDING` **no implica GO**.

S'ha ampliat el denylist de `public/.htaccess` amb els arbres privats
`inc/`, `cli/`, `scripts/`, `integration/`, `legacy-idpag/`,
`prototypes/` i `uc130/`, sense afegir cap rewrite general ni canviar
les rutes AJAX i de pàgina. La prova estàtica de rewrites verifica
aquesta regla. És defensa addicional: **no substitueix** el DocumentRoot
del servidor i el virtual host Apache que ha de validar Comvive.

Inventari contrastat amb el Git tree de la branca: els històrics
`codi-drive/intranet-actual/js/general.js` i `general_v5.js`
referencien set gateways AJAX de menú absents d'aquesta branca:
`mostrarSideBar.php`, `mostrarSideBarUser.php`,
`actualitzarDesplegableMenu.php`, `mostrarSideBarMenu.php`
(o `mostrarSideBarMenu_v5.php`), `consultaMenuLateralDesplegat.php`,
`consultaRolsEdicio.php` i `consultaRolsUsuari.php`.
`general.js` a més força el host de PROD. No s'han copiat aquests JS
ni generat endpoints ficticis: cal reconciliar els fitxers del servidor
vigent i migrar explícitament els controladors necessaris, amb
autenticació, CSRF i permisos, abans de publicar el menú.

La resta de bloquejos previs continua: 6 scripts JS pendents,
3 plantilles privades absents, 327 ponts antics que requereixen auditoria
i retirada progressiva, els 48 hashes del manifest DEV, els tests
integrals sobre checkout, el mapatge real Apache, el login i el control
d'accés HTTP. Aquesta passada és de preparació i prova **NO-GO**;
sense merge a `main` ni desplegament.


## Reconciliació de JS/plantilles — 05/11/2026

Hi ha sis versions històriques normalitzades **només com a candidats privats**
a tools/dev-shell-migration/candidates-js/; no estan sota public/js.
El manifest detallat és RECONCILIACIO_LEGACY_JS_TEMPLATES_2026-11-05.md.
Han quedat detectats vuit endpoints AJAX de menú històrics sense port segur
i tres plantilles originals no disponibles en els ZIP revisats.

Nova prova estructural, inclosa al preflight de tall (ara 13 comprovacions):

~~~sh
php intranet/tests/test-private-js-reconciliation.php
~~~

PASS d'aquesta prova significa que els candidats segueixen privats i
revisables; **no** significa que el menú, la fitxa d'alumne, les
operacions de pagament o els correus funcionin. Sense bytes vigents
del hosting, controls dels endpoints, manifest V2 i HTTP E2E, resta NO-GO.

---

## Primer objectiu separat: poder entrar i veure la HOME DEV (05/11/2026)

Per decisió de projecte, **no cal esperar** la promoció de `alumnes-mostrar-alumne.js` i `alumnes-canvi-curs-sif.js` per provar `login → home → logout`. La migració de fitxa, cercador, observacions, baixa i canvi de curs queda ajornada a [issue #1568](https://github.com/orgmeriemprismacat-del/verifactu/issues/1568), coordinada amb #1120 i UC-002. Els fitxers candidats romanen a `tools/dev-shell-migration/candidates-js/` i no s'han de copiar a `public/js/` sense reconciliació funcional.

**Abast mínim d'acceptació (sense obrir altres pantalles):**
1. Confirmar per hosting el vhost dedicat `https://intranet-dev.prisma.cat/`, PHP 8.4, `DocumentRoot` físic `intranet/public/`, i denegar HTTP directe a `app/`, `config/`, `private/` i `templates/`. Cap Alias ni prefix `/intranet-dev/`. PRE ha de continuar aïllat.
2. Disposar d'una còpia local **fidel** del paquet instal·lat al servidor: `intranet/public/`, `intranet/app/` i el manifest privat vigent `intranet/private/config/intra-dev-access.json`, juntament amb els recursos privats signats. No enviar aquests fitxers a Git, correu ni xat.
3. Al mirror local, executar `php intranet/cli/preflight-dev-login-only.php` amb PHP 8.4. Reporta **només els camins** dels pins absents/no coincidents, sense mostrar contrasenyes ni SHA; no modifica l'original. Si falta el manifest privat o hi ha algun mismatch, no intentar iniciar sessió fins que l'operador autoritzat hagi reconciliat i aprovat la instal·lació i els **48 hashes V2**. No desactivar `DEV_ACCESS_PACKAGE_HASH_MISMATCH` ni repinar a cegues.
4. Fer `python3 intranet/tests/intra_dev_login_http_smoke.py --self-test`; després `--preflight` (només GET). La prova utilitza ara l'URL root `https://intranet-dev.prisma.cat/`, no la subruta antiga.
5. Amb l'accés DEV ja autoritzat i la contrasenya introduïda **només localment**, executar `python3 intranet/tests/intra_dev_login_http_smoke.py` per verificar GET login 200, formulari CSRF, cookie host-only `Path=/`, POST 303, rotació de sessió, home 200, logout POST 303 i retorn al login. Cap credencial a fitxers, Git, logs o correus.
6. Registrar resultats de GET a CSS/JS/font de shell, denegacions de fitxers privats i aïllament DEV/PRE. Si alguna comprovació falla, recuperar snapshot/rollback. Aquesta prova mínima **no** autoritza facturació, pagaments, canvis d'alumne, flags SIF ni desplegament general.

**Distinció important:** `preflight-physical-cutover.php` continua sent un auditor de *tota* la migració i pot retornar NO-GO per plantilles, ponts i JS aliens al login; aquest resultat no implica per si sol que `login/home/logout` depengui dels dos JS ajornats. L'auditoria mínima només informa sobre la integritat del paquet d'accés local i no substitueix proves HTTP/Apache/BD reals.

**Estat real:** codi i diagnòstic preparats a la branca DRAFT. No s'ha executat el login real al servidor, no s'han llegit els 48 SHA privats vigents i no s'ha fet cap desplegament/merge. Fins a l'acceptació amb evidència real, mantenir **NO-GO** del cutover.


## Reconciliació dels canvis singulars de #1546, #1547, #1548, #1552 i #1553

L'acta revisada i la matriu SEC-01 a SEC-08 són a
`RECONCILIACIO_PRS_SINGULARS_2026-11-05.md`. L'auditoria original de
#1546 es conserva **com a històric**, no com a autorització del tall.

**Comprovacions reproduïbles en un checkout local de la PR #1554 (PHP 8.4, Python 3):**

```sh
php intranet/tests/test-sif-incident-session-serialization.php
php intranet/tests/test-intra-legacy-origin-allowlist.php
php intranet/tests/test-uc001-legacy-read-context-security.php
python3 intranet/tests/test_dev_login_v2_manifest_probe.py
php intranet/tests/test-private-template-dependencies.php
php intranet/cli/preflight-physical-cutover.php
```

- El preflight físic inclou les tres proves PHP de sessió SIF, origen fiscal i lectura UC-001. La prova de manifest V2 en Python és independent i només utilitza un arbre temporal sintètic.
- Cap d'aquestes ordres substitueix la prova del mirror Comvive del paquet signat o un login HTTP real. Si un test falla, mantenir NO-GO; no canviar pins, cookies, ACL ni els flags per fer-lo passar.
- `LegacyInvoiceMutationAuthorization` només accepta l'origen DEV si `INTRANET_ALLOWED_ORIGINS` està configurada **exactament** com `https://intranet-dev.prisma.cat` per al host dedicat; no hereta el fallback de PROD.
- Abans de provar pantalla de factura/inscripció amb context legacy, resoldre `$_SESSION['intranet']` amb una identitat validada (no fabricar un objecte de sessió) i confirmar els consumidors de les plantilles retirades.
- Aquest runbook no pressuposa SSH a Comvive. Els tests CLI es poden executar en un checkout/mirror privat local; els resultats HTTP depenen de l'accés autenticat real i de l'operador.
