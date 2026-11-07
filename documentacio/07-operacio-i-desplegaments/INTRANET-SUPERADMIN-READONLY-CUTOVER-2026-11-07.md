# INTRANET-DEV · SUPERADMIN en mode consulta (07/11/2026)

**Abast:** exclusivament intranet-dev.prisma.cat / intra_dev. **No activa escriptures.**

## 1. Dades migrades i verificades: NO repetir SQL de canvi

El rol SUPERADMIN és rols.ID=78; usuaris.ID=1 (77922662) conserva 6|7|70|71|77|0|78, però no té contrasenya; usuaris.ID=17 (meriem_developer) conserva 1|8|78 i és el compte de proves. Els 110 apartats contenen 78 en la visualització i el menú protegit ID=125 té només 78 a les tres ACL. La taula access_manager_audit existeix en InnoDB amb les 7 columnes requerides. No executar de nou les migracions 000003 o 000004; no ALTER, information_schema, procedures ni triggers.

## 2. Conciliació del codi

La PR #1543 del perfil ja està integrada a main. El gestor d'accessos està integrat a main des de #1584, amb correccions #1599/#1607/#1608/#1609. Aquesta nova branca separa les connexions de base de dades:
- Mode WRITE_ENABLED=0: obre ConnexioIntranet, amb les credencials SIF_LEGACY_INTRANET_DB_* que ja utilitza el login. Executa SET SESSION TRANSACTION READ ONLY i valida DATABASE()=intra_dev i @@server_uuid contra el manifest privat existent.
- Mode WRITE_ENABLED=1: continua exigint INTRANET_ACCESS_MANAGER_DB_DSN/USER/PASSWORD separades, amb validació d'identitat. **No activar-lo.**
- POST en consulta: HTTP 403 sense començar cap transacció d'escriptura. Es conserven els controls DEV host/TLS, sessió, CSRF, titularitat, rol 78 i apartats.

Cap canvi a rols, usuaris, apartats, auditoria, perfil, login ni endpoints fiscals.

## 3. Desplegament selectiu (encara no executat)

Verificar abans de qualsevol FTP que el servidor manté les dependències canòniques de main, especialment:
- intranet/public/gestionar-accessos.php -> htdocs/public/gestionar-accessos.php
- intranet/app/pages/gestionar-accessos.php -> htdocs/app/pages/gestionar-accessos.php (**fitxer runtime modificat en aquesta PR**)
- app/IntranetAccessManagerPolicy.php, app/IntranetRuntimeEnvironment.php, app/ConnexioIntranet.php, app/LegacyInvoiceReadAuthorization.php, app/inc/comprovarSessio.php i app/IntranetDevHome.php, ja integrats.

El DocumentRoot ha de continuar essent htdocs/public. No exposar app/private. No sobreescriure el servidor amb un ZIP antic; contrastar primer els fitxers FTP i fer còpia de la versió prèvia.

Al fitxer privat htdocs/private/config/runtime-secrets.ini, conservar SIF_ENV=development i els SIF_LEGACY_INTRANET_DB_* vigents, sense duplicar claus. Per a la primera prova, només després de verificar el runtime:
- INTRANET_ACCESS_MANAGER_ENABLED=1
- INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0
- INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0

En consulta **ja no són necessàries** les tres credencials de writer INTRANET_ACCESS_MANAGER_DB_*. Mai publicar secrets al xat ni al repositori. No activar INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED, perquè l'ACL definida per la responsable és la taula legacy apartats. El segon compte (77922662) continuarà bloquejat fins a una alta segura de contrasenya separada.

## 4. Proves de codi (abans del FTP)

- php -l intranet/app/pages/gestionar-accessos.php
- php intranet/tests/test-superadmin-readonly-stage.php
- php intranet/tests/test-superadmin-private-tree.php
- php intranet/tests/test-superadmin-dev-allowed-accounts.php
- php intranet/tests/access_manager_policy_test.php
- php intranet/cli/preflight-physical-cutover.php

També hi ha un diagnòstic SQL SELECT/SHOW de només lectura. Un PASS offline no acredita el hosting.

## 5. Acceptació real a INTRANET-DEV

1. Entrar com meriem_developer, obrir /gestionar-accessos.php i comprovar HTTP 200, usuaris, rols i apartats; missatge de mode consulta i botons de desar/reset deshabilitats.
2. Clicar foto i nom del perfil: ruta /perfil/mostra-perfil/ amb dades reals. PR #1611 sobre ?vista=perfil és compatible i independent.
3. POST amb WRITE_ENABLED=0: HTTP 403 fins i tot amb CSRF vàlid, sense UPDATE/INSERT a BD.
4. Sessió absent o caducada: 401. Compte sense rol/titularitat: 403. Flag OFF: 503. Host fora DEV: denegat.
5. Validar menú, logout, fotos privades i no exposició dels directoris app/private.
6. Comparar lectures de usuaris/apartats/access_manager_audit abans i després dels GET i POST denegats: cap mutació.
7. Fer proves amb PHP 8.4, MySQL8 i navegador al servidor real. No declarar GO si no es poden executar.

## 6. Reversió

Per apagar el gestor: INTRANET_ACCESS_MANAGER_ENABLED=0, amb WRITE_ENABLED=0 i PASSWORD_RESET_ENABLED=0. Conservar rol 78, permisos de 110 apartats, menú 125 i access_manager_audit ja migrats. Restaurar únicament el PHP anterior si cal revertir la capa de codi.

**Estat:** preparada la fase de consulta en branca; proves de Comvive/FTP/HTTP encara no executades. **NO-GO d'escriptura.**
