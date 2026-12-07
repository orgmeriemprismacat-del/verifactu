# SUPERADMIN · Candidata integrada amb l'arbre de #1554

**Branca:** `feat/intranet-superadmin-public-app-20261105`  
**PR:** #1584 (substitueix #1539, tancada sense merge)  
**Data:** 05/11/2026  
**Estat:** integració de codi preparada per a `main` amb `INTRANET_ACCESS_MANAGER_ENABLED` desactivat per defecte. **NO-GO per desplegament/activació, SQL o ús operatiu fins a proves de DEV.**

## Destí físic canònic
```
intranet/
  public/gestionar-accessos.php                # Únic gateway accessible per URL
  app/pages/gestionar-accessos.php             # Controlador + HTML privats
  app/IntranetAccessManagerPolicy.php          # Política del rol numèric
  app/IntranetDevAllowedAccount.php            # Allowlist de login i ID pinat
  app/IntranetDevAccess.php                    # Login existent; més 2n compte pinat
  app/IntranetDevHome.php                      # Perfil dinàmic i menú explicit
  app/IntranetRuntimeEnvironment.php           # Accepta secrets de panel
  database/migrations/2026_11_04_access_manager_dev.sql
  database/migrations/2026_11_04_access_manager_acl_extension_dev.sql
  database/diagnostics/2026_11_04_superadmin_preflight_readonly.sql
  tests/test-superadmin-dev-allowed-accounts.php
  tests/test-superadmin-private-tree.php
  tests/access_manager_policy_test.php
```

URL després del desplegament: `https://intranet-dev.prisma.cat/gestionar-accessos.php`, amb DocumentRoot `intranet/public/`. No cal Apache Alias ni una altra carpeta pública.

La pantalla comparteix la sessió `PRISMA_INTRA_DEV_SESSION`; requereix sessió no caducada, contrasenya vigent, un dels dos titulars, rol `SUPERADMIN` carregat de BD i autorització del registre `apartats`. Les operacions POST exigeixen CSRF i validació d'origen. La pàgina no hauria de ser accessible directament fora del gateway.

## Visibilitat i privilegis

- `rols.ROL = 'SUPERADMIN'` té un ID numèric real, assignat únicament a `meriem_developer` i `77922662`.
- Aquest ID s'afegeix a tots els `apartats.ROLS_VISUALITZAR` existents, sense eliminar els IDs previs. Es conserva `ROLS_EDITAR` i `ROLS_ENVIAR_MSG` d'aquests apartats.
- El nou apartat només té el rol SUPERADMIN a les tres ACL; `ADMIN` és funcional i no hereta SUPERADMIN.
- L'enllaç nou és literal en `IntranetDevHome::link()`; no s'executen rutes arbitràries derivades de la taula apartats. Per als dos titulars, el sidebar reconeix el rol SUPERADMIN encara que el seu ID sigui 10, 11, 12 o 72, sense eliminar l'exclusió d'aquests IDs per als altres rols.
- Editar ACL en el panell no permet assignar ni revocar el rol SUPERADMIN; la visibilitat del menú no substitueix les autoritzacions del SIF.

## Abans de qualsevol escriptura (obligatori)

1. Executar amb PHP 8.4 al checkout complet:
   `php intranet/tests/test-superadmin-dev-allowed-accounts.php`,
   `php intranet/tests/access_manager_policy_test.php`,
   `php intranet/tests/test-superadmin-private-tree.php`,
   `php intranet/tests/test-direct-public-page-gateways.php`,
   `php intranet/cli/preflight-physical-cutover.php`.
   La suite de blobs històrics de 53 pàgines es conserva sense regenerar.
2. Executar només la consulta
   `intranet/database/diagnostics/2026_11_04_superadmin_preflight_readonly.sql`
   a **intra_dev**. Comprovar que els dos usuaris són diferents,
   els IDs reals, `HAS_CREDENTIAL` per a cadascun, motor InnoDB,
   rols existents i absència de duplicats/assignacions indegudes.
3. Fer una còpia de seguretat verificable. Després, executar en ordre
   `database/migrations/2026_11_04_access_manager_dev.sql` i
   `database/migrations/2026_11_04_access_manager_acl_extension_dev.sql`;
   revisar les consultes postflight. Els ALTER DDL fan commits implícits,
   i un ROLLBACK no reverteix aquests canvis d'esquema.
4. A `private/config/intra-dev-access.json` (fora de Git), **només després**
   de comprovar l'ID real, l'operador autoritzat pot afegir
   `"additional_admin_account": {"username":"77922662","account_id": 1}`.
   No publicar secrets ni inventar IDs. Si `HAS_CREDENTIAL=0`, el segon
   compte encara no pot entrar; el bootstrap `preparar-acces-dev.php`
   continua reservat a meriem_developer i no s'ha d'ampliar a cegues.
5. Configuració privada a `private/config/runtime-secrets.ini`.
   Exemple: `intranet/config/superadmin.runtime.example.ini`.
   Mantenir `INTRANET_ACCESS_MANAGER_ENABLED=0` fins a validar el servei
   escriptor i la BD correcta, i
   `INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0` fins a verificar
   el login del compte afectat. Autoritzar SQL només per SELECT de rols,
   apartats i usuaris, UPDATE dels camps necessaris i INSERT de l'auditoria.
6. Desplegar els fitxers de `app/` i el gateway `public/` via FTP
   només amb còpia de seguretat del servidor i pla de reversió. No
   modificar PRE ni PRO. Activar el flag del panell **només després**
   dels preflights i comprovacions de l'entorn.

## Acceptació HTTP pendent

- Les credencials correctes permeten login/logout als dos comptes aprovats; un usuari aliè no pot entrar al panel ni a l'únic gateway.
- `SUPERADMIN` apareix al menú de tots dos comptes, amb URL navegable;
  `ADMIN` sense SUPERADMIN no veu ni pot carregar la pàgina (403).
- URL manipulada, sessió caducada, CSRF incorrecte, petició des de
  un origen extern i ID de rol indegut són denegats.
- El panell desa un canvi d'ACL preservant els altres IDs,
  genera auditoria abans/després i no modifica el registre exclusiu.
- Un canvi de contrasenya (amb el flag encara 0) retorna denegació;
  la futura activació exigirà prova del format legacy i flux obligatori
  de canvi en el primer accés.
- El menú original, inici, perfil, AJAX i assets de #1554 no tenen
  regressions. El manifest privat V2 es manté privat.

**Verificació local 05/11/2026:** PHP 8.4.24: `access_manager_policy_test.php` i `test-superadmin-dev-allowed-accounts.php` PASS sobre els quatre blobs Git amb SHA idèntic als fitxers provats. Revisió estructural de 16 controls de sessió, gateway, menú, rol, perfil i flag PASS; sense CI remot disponible. Aquesta verificació permet integrar el codi **desactivat** en `main`, no activar-lo. **No hi ha prova del conjunt complet PHP CLI, cap MySQL/HTTP real, cap FTP ni edició de comptes al servidor.** Estat independent: CÓDI INTEGRABLE / FUNCIONALITAT NO VERIFICADA / NO DESPLEGADA.

## Preflight de dades reals (06/11/2026)

La fila `usuaris.ID=1` s'identifica com a `77922662`, sense lletra final, amb rols `6|7|70|71|77|0` i **sense PASSWORD**; `usuaris.ID=17`, `meriem_developer`, té rols `1|8` i contrasenya configurada. La migració ha quedat corregida per exigir aquests IDs i noms exactes i no sobreescriure ni perdre rols anteriors. Cap compte s'ha creat ni reanomenat.

L'absència de contrasenya a la fila 1 és un bloqueig **de login secundari**, no un motiu per alterar-la directament via SQL en clar. Cal dissenyar i provar una alta de credencials DEV autenticada, segura i excepcional abans d'activar aquest login. No utilitzar el bootstrap `preparar-acces-dev.php` del compte 17 per convertir-lo en un reset arbitrari.

L'absència del rol i de l'apartat a la consulta de phpMyAdmin confirma que la migració **encara no s'ha aplicat**. Després de validar que les taules són InnoDB i els permisos de l'operador, executar les migracions en ordre i comprovar els resultats. No donar per fet que phpMyAdmin permet CREATE PROCEDURE/ALTER sense comprovació.
