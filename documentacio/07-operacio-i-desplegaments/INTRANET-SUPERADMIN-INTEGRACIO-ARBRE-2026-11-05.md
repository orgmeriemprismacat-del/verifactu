# Integració de SUPERADMIN amb l'arbre físic d'INTRANET-DEV — revisió 05/11/2026

**Estat:** revisat respecte de `main` després de la fusió de #1554. **NO-GO per fusionar #1539 tal com està.**
Aquesta fitxa és una revisió d'arquitectura i dependències, no autoritza execució
SQL, activació de permisos ni publicació d'una ruta administrativa.

## Punt de partida verificat

- #1554 és MERGED a `main`. `intranet/public/` és l'únic DocumentRoot.
- A `main`, hi ha `intranet/app/pages/` amb les 53 pàgines canòniques i
  `intranet/public/` amb els 53 gateways fixes; els recursos de navegador
  són `public/css`, `public/js` i `public/assets`.
- `app/inc/comprovarSessio.php` és la sessió canònica, amb verificació de
  credencial DB i recàrrega dels rols en cada consulta.
- La branca #1539 continua amb `intranet/gestionar-accessos.php` com a
  controlador/HTML i `intranet/IntranetAccessManagerPolicy.php` com a classe.
  No és la distribució física admesa. La branca divergeix de `main`;
  cal reconciliar-la selectivament i no fusionar-la directament.

## Mapa de promoció aprovat (sense crear una segona aplicació)

| Origen a #1539 | Destí sobre `main` | Responsabilitat |
| --- | --- | --- |
| `intranet/gestionar-accessos.php` | `intranet/app/pages/gestionar-accessos.php` | HTML i controlador privat; els includes passen a `dirname(__DIR__)` |
| (nou) | `intranet/public/gestionar-accessos.php` | Gateway fix `IntranetPublicBoundary::enforce(__FILE__)` amb `require` al privat, no dispatch dinàmic |
| `intranet/IntranetAccessManagerPolicy.php` | `intranet/app/IntranetAccessManagerPolicy.php` | Identitat titular i validació d'IDs de rol |
| codi de BD dins la pàgina | `intranet/app/IntranetAccessManagerService.php` | Escriptures, transaccions, auditories, guardes de concurrència i perímetre DB |
| `intranet/database/2026_11_04_access_manager_dev.sql` | `intranet/database/migrations/2026_11_04_access_manager_dev.sql` | Alta rol i ACL; NO executar sense preflight/backup |
| `intranet/database/2026_11_04_access_manager_acl_extension_dev.sql` | `intranet/database/migrations/2026_11_04_access_manager_acl_extension_dev.sql` | Amplada de les 3 ACL i camps d'auditoria |
| `intranet/database/diagnostics/2026_11_04_superadmin_preflight_readonly.sql` | es conserva | Evidència SQL de només lectura |
| `intranet/tests/access_manager_policy_test.php` | es conserva amb include `../app/` | Proves de política |

No hi ha cap fitxer PHP del controlador/servei/plantilles a `public/`.
L'únic PHP a `public/` és el gateway, igual que
`intranet/public/administrar-descomptes-sensibles.php`.
La URL de la pantalla continua sent `/gestionar-accessos.php`.
L'arrel històrica pot tenir un pont **privat** només quan n'hi hagi
consumidors identificats; no es conserva una segona implementació funcional.

## Bloquejos reals identificats a `main`

1. **Login DEV exclusiu d'un compte.**
   `app/IntranetDevAccess.php` valida el `username` i `account_id`
   del manifest privat (`meriem_developer`, `17`), i la pàgina
   `app/IntranetDevHome.php` consulta el perfil amb `ID=17`.
   Un segon compte `77922662l` no pot iniciar sessió només amb l'alta
   de `SUPERADMIN` a la BD. Cal ampliar l'autenticació per als **dos**
   usuaris autoritzats sense afluixar la protecció del setup ni convertir
   `preparar-acces-dev.php` en un reinici general de contrasenyes.
2. **Menú explícit.**
   `IntranetDevHome::link()` retorna `null` per qualsevol URL que
   no sigui home, perfil o calendaris: el nou apartat apareixeria
   com a `pending-route`, no navegable. Afegir el mapping **literal**
   `/gestionar-accessos.php`, sense dispatch per valor de BD.
3. **IDs exclosos per l'algorisme del menú.**
   `LegacyMenuRoleVisibility::forColumn()` descarta els IDs
   `10`, `11`, `12`, `72` per una regla existent. Si
   `rols.ID` de SUPERADMIN és un d'aquests, no es veurà l'apartat.
   No forçar ni endevinar l'ID: cal inspeccionar `rols` real
   i revisar aquesta regla o el seu contracte abans d'activar.
4. **Protecció de pàgines.**
   El controlador traslladat ha de fer
   `require dirname(__DIR__) . '/inc/comprovarSessio.php'`
   (sense `require_once`) i usar `app/SifAuthenticatedActor`.
   A més de la identitat `meriem_developer` o `77922662l` i
   el rol `SUPERADMIN` recarregat, cal validar la URL contra
   `apartats.ROLS_VISUALITZAR` mitjançant
   `LegacyInvoiceReadAuthorization::assertCanView($user, '/gestionar-accessos.php')`.
   L'autorització s'aplica de nou a cada POST; no dependre del menú.
   Cal aplicar el contracte temporal/timeout de sessió de DEV també
   a la nova pàgina, perquè l'entrypoint actual verifica `dev_seen_at`.
5. **Configuració privada.**
   `app/IntranetRuntimeEnvironment::allowedKeys()` accepta una
   allowlist de claus SIF/gestió; no llegeix per defecte
   `INTRANET_ACCESS_MANAGER_ENABLED` ni `INTRANET_ACCESS_MANAGER_DB_*`
   de `private/config/runtime-secrets.ini`.
   Cal ampliar controladament la configuració privada o fer un
   carregador separat mínim, amb credencial BD escriptora de menys
   privilegis i comprovació `DATABASE(),@@server_uuid`.
   `IntranetDevCredentialWriter` només crea la primera contrasenya
   d'un compte existent i **no** és el servei genèric d'aquest panell.
6. **Proves de nombre fix.**
   `intranet/tests/test-direct-public-page-gateways.php` exigeix
   exactament 53 pàgines/gateways i fallarà si n'afegim la 54a;
   cal actualitzar l'inventari a 54 i conservar els 53 originals.
   `test-private-page-relocation.php` té hashes congelats de les
   53 pàgines originals: no s'han de substituir ni falsificar;
   cal introduir el nou mòdul com a ampliació explícita i conservar
   els SHA originals.
7. **Mecanisme de bootstrap públic.**
   `public/preparar-acces-dev.php` existeix a `main` i és un
   bootstrap de contrasenya només si és buida; no equival al panell
   d'administració. Cal limitar-lo a l'operació de preparació
   existent i verificar flags/expiració, no eliminar-lo a cegues.
8. **Manifest privat.**
   `PRISMA_INTRA_DEV_ACCESS_V2` continua essent privat;
   a `main` el mapa de hashes de fitxers és una auditoria CLI
   assessora, no un pin que es revalida a cada petició HTTP.
   No inventar un nou `intra-dev-access.json` ni publicar-lo a Git.

## Contracte funcional que ha de conservar-se

- Rol nou **`SUPERADMIN`**, amb `rols.ID` numèric real; només als
  comptes `77922662l` i `meriem_developer`.
- Afegir l'ID a `apartats.ROLS_VISUALITZAR` de tots els apartats
  sense eliminar cap ID preexistent; al nou apartat el permís és
  exclusiu. `ROLS_EDITAR` i `ROLS_ENVIAR_MSG` dels antics
  apartats **no s'alteren automàticament**.
- `ADMIN` continua com a rol funcional ordinari.
  No existeix l'herència `ADMIN` -> `SUPERADMIN`.
- Canvis de `usuaris.ROLS`, `apartats` i contrasenyes són
  operacions separades, auditades i protegides contra CSRF.
  Ni reassignar `SUPERADMIN` ni alterar els dos titulars des del panell.
  El reset de contrasenyes continua desactivat fins a validar
  el login real; no es publica cap contrasenya o secret a Git.
- No donar drets SIF ni fiscals addicionals per la visibilitat
  del menú d'INTRANET.

## Ordre d'integració recomanat

1. Crear una branca neta **des del `main` ja actualitzat** (o fer
   un merge/rebase controlat de `main` a #1539), i portar
   selectivament els 8 fitxers funcionals/documentals de #1539,
   sense duplicar implementacions de #1554.
2. Reorganitzar `public/app/pages` i dependències com a dalt,
   revisar auth, configuració privada i menú, i afegir els tests
   estàtics i d'autorització.
3. Executar proves PHP CLI, gateway, sessió i navegador en un
   entorn local aïllat; la presència del gateway no és suficient.
4. Fer preflight SQL **de només lectura** a `intra_dev`,
   còpia de seguretat, dues migracions de DEV i comprovació
   postflight. No tocar PRE/PROD.
5. Validar login/home/logout amb els dos comptes (el segon requereix
   l'adequació d'autenticació anterior), accés denegat per `ADMIN`,
   operacions d'ACL, CSRF, auditories i revocacions.
6. Només després, desplegar el gateway i els fitxers privats de DEV.
   No afirmar que un `main` correcte està desplegat automàticament:
   les pujades són manuals via FTP i els secrets resideixen al servidor.

**Criteri de fusió:** PR #1539 NO-GO fins a reconciliació amb
`main`, proves i revisió de seguretat del panell. Aquesta revisió
no modifica `main`, no crea comptes i no executa SQL.
