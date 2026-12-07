# INTRANET-DEV — comparació `public.zip` i porta d'acceptació del login

**Data:** 04/11/2026. **Decisió existent:** DEC-INTRA-PUBLIC-2026-11-04-01.
**Origen:** `public.zip`, instantània parcial de `htdocs/public` del servidor, no inventari en temps real.
**Destí inspeccionat:** PR #1546, branca `refactor/intranet-public-gateways-and-private-tree-20261104`.
**Estat:** DOCUMENTAT i COMPARAT ESTÀTICAMENT; cap prova de login HTTP amb credencial real, ni manifest privat, FTP, MySQL, Apache o PHP-FPM validats. **NO-GO de desplegament/merge.**

## Ordre acordat

1. Acabar la separació física del **shell DEV** de manera que `intranet/public/` sigui DocumentRoot i `intranet/app/` privat, sense barrejar-hi els altres AJAX.
2. Contrastar els fitxers del shell amb `public.zip`, conservant les millores de DEV i sense restaurar codi històric indiscriminadament.
3. Demostrar, en el servidor i amb un compte real, el login, el portal autenticat, la rotació de sessió i el logout.
4. **Només després** abordar altres pàgines, AJAX, permisos i rutes antigues (PR #1547 / #1548 amb dependències pròpies).

## Inventari independent del ZIP

| Tipus | Fitxers | Destí de la migració |
| --- | ---: | --- |
| Serveis/classes PHP actius | 15 | `intranet/app/` inclòs `app/inc/comprovarSessio.php`; adaptacions per nous paths |
| Punts públics actius i shell CSS/JS | 5 | `public/index.php`, `public/preparar-acces-dev.php`, `public/comprovar-entorn-dev.php`, `public/css/intra-dev-access.css`, `public/js/intra-dev-shell.js` |
| Recursos estàtics `assets/` no personals | 13 | `intranet/public/assets/`, **13/13 amb SHA de blob Git idèntic al ZIP** |
| Fotografies personals | 15 | `private/media/assets/img/profiles/`, **no versionar dades/persones** |
| Còpies datades/backup | 27 | Excloses del paquet; no es mantenen sota DocumentRoot |
| Diagnòstic temporal | 1 | `comprovar-paquet-dev-20261104.php` exclòs; usar comprovació privada CLI |
| **Total** | **76** | No és una aplicació completa |

Els blobs exactes dels 13 recursos públics són: `assets/css/access.css`, `general.min.css`, `general_v5.min.css`, `inici.min.css`, `variables.css`; 2 fonts; `img/bg-login.jpg` i `img/sidebar.jpg`; 3 llicències i `vendor/bootstrap.min.css`. El fitxer `app/IntranetDevAccess.php` no té el mateix SHA que el monòlit del ZIP perquè s'han adaptat la ruta privada, els fitxers protegits i el manifest **V2**; coincidència d'origen no equival a equivalència funcional verificada.

**Comprovació local independent:** `php -l` a **19/19 PHP actius** del ZIP amb PHP 8.4.24: 19 PASS, 0 errors. Això no valida els fitxers transformats ni les connexions de producció.

## Frontera real de la PR

La PR #1546 conserva `intranet/public/index.php` que delega a `../app/IntranetDevAccess.php`; la capa privada carrega `app/inc/comprovarSessio.php` i manté l'autenticació del shell. Els assets són al webroot. Els clients, configuracions i dades personals no s'han de posar sota `public/`.

**Bloquejos per acreditar el login real:**
- Manifest privat de desplegament `PRISMA_INTRA_DEV_ACCESS_V2` amb 48 pins, coherent amb els fitxers efectivament pujats i emmagatzemat fora del DocumentRoot. No regenerar/passar per alt hashes a cegues.
- `runtime-secrets.ini` privat, PHP 8.4 real del host, `intra_dev` / `web_dev`, el compte i clau de xifrat actuals, `DocumentRoot=htdocs/public` i regles Apache comprovades.
- Accés al domini DEV amb compte real: GET formulari 200/CSRF; POST credencials vàlides 303 i nova cookie; GET autenticat 200 i menú; logout POST 303; GET final torna a login. No imprimir contrasenyes ni usar proves sobre producció.
- No executar directament les passarel·les AJAX preparades a la PR fins a la seva pròpia autorització, proves i compatibilitat de sessió.

**Criteri de tancament:** només marcar `LOGIN_VERIFICAT` amb evidència HTTP **abans i després** del tall i sense canvis de permisos/rols. La preparació offline i un test sintàctic només permeten `LOGIN_PENDENT_VALIDACIO_HOSTING`.

**Relació entre branques:** #1547 (rutes PHP/plantilla) i #1548 (CSS/JS) són branques apilades sobre #1546, NO integrades a `main`. No fusionar-les ni desplegar el conjunt com un login validat fins a aquesta porta. La PR #1543 (perfil) també té dependència de sessió i rutes separada.
