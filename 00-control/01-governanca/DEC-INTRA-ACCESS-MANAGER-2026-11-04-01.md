# DEC-INTRA-ACCESS-MANAGER-2026-11-04-01 — SUPERADMIN a la intranet

**Aprovació:** 2026-11-04, instruccions expresses de la responsable en la conversa.  
**Estat:** ACORDADA · implementació inicial a PR #1539; reconciliada amb #1554 en branca `feat/intranet-superadmin-public-app-20261105`.  
**Desplegament:** PENDENT (SQL de DEV no executat; sense proves HTTP/MySQL al hosting).

## Model de rols real: els identificadors són numèrics

La taula `rols` conté `ID` i `ROL`. `usuaris.ROLS` conté els
**IDs numèrics** separats per `|`, no els noms dels rols.
`apartats.ROLS_VISUALITZAR`, `ROLS_EDITAR` i `ROLS_ENVIAR_MSG`
contenen també IDs separats per `|`. El menú original compara els
IDs de `usuaris.ROLS` i `apartats.ROLS_VISUALITZAR`.

## Decisió funcional

- El nou rol es diu **`SUPERADMIN`** (`rols.ROL`); se n'obté l'ID
  real després de crear-lo. No s'utilitza com a text literal en `usuaris.ROLS`.
- `ADMIN` continua essent el rol de l'administrador funcional, amb
  els permisos existents. No s'atorga `SUPERADMIN` per ser `ADMIN`.
- `SUPERADMIN` només s'assigna als comptes
  `77922662` i `meriem_developer`; no a altres comptes.
- A **tots els registres existents de `apartats`** s'afegeix l'ID
  de `SUPERADMIN` a `ROLS_VISUALITZAR`, sense eliminar-ne cap ID.
  L'operació és idempotent (no duplica l'ID).
- Els camps `ROLS_EDITAR` i `ROLS_ENVIAR_MSG` dels apartats
  existents es conserven. Visualitzar no implica editar, enviar missatges
  o autoritzar operacions fiscals.
- El nou apartat «Superadministració», amb URL
  `/gestionar-accessos.php`, només té `SUPERADMIN` en les tres columnes
  ACL; cap altre rol, ni tan sols `ADMIN`, pot veure aquest element.
- La pàgina i les seves operacions **verifiquen al servidor** el
  `rols.ID` de `SUPERADMIN`, la sessió revalidada contra la BD
  i la identitat exacta d'un dels dos comptes autoritzats.
  No n'hi ha prou amb ocultar el menú.
- La pantalla pot restablir contrasenyes i gestionar els rols funcionals existents
  existents a `rols`, excepte `SUPERADMIN`. `ADMIN` es gestiona com
  qualsevol altre rol funcional.

## Procediment DEV i cauteles

1. Verificar a `intra_dev` els dos comptes (exactament dos registres
   diferents), el nom del rol, els apartats existents i el motor InnoDB.
   Fer còpia de seguretat.
2. Executar `intranet/database/2026_11_04_access_manager_dev.sql`.
   El SQL crea `SUPERADMIN` si falta, n'utilitza l'ID autogenerat,
   amplia columnes curtes si cal, l'assigna als dos comptes i afegeix
   l'ID a tots els apartats existents.
3. Executar tot seguit `intranet/database/2026_11_04_access_manager_acl_extension_dev.sql` (idempotent), que amplia `ROLS_EDITAR` i `ROLS_ENVIAR_MSG` i afegeix els camps d'auditoria `before_value` i `after_value`, necessaris per a l'edició dels permisos per apartat. Les alteracions DDL no són reversibles amb ROLLBACK.
4. Comprovar les consultes posteriors: dos titulars del rol, cap titular
   inesperat, tots els apartats amb visualització concedida i pàgina
   tècnica accessible només al rol nou.
5. Configurar de forma privada: `SIF_ENV=development`,
   `INTRANET_ACCESS_MANAGER_ENABLED=1`,
   `INTRANET_ACCESS_MANAGER_DB_DSN=mysql:host=...;port=3306;dbname=intra_dev;charset=utf8mb4`,
   `INTRANET_ACCESS_MANAGER_DB_USER` i
   `INTRANET_ACCESS_MANAGER_DB_PASSWORD`. Mantenir `INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0` fins a validar el login desplegat. Concedir al compte SQL només
   els SELECT necessaris sobre `rols`/`usuaris`, UPDATE de
   `usuaris.ROLS`/`usuaris.PASSWORD`, UPDATE de les tres columnes ACL d'`apartats` i INSERT a `access_manager_audit`.
6. Validar sessions 401/403, CSRF, rols revocats i llegibilitat del
   nou hash de contrasenya amb l'autenticació que realment estigui
   desplegada a DEV. No activar al hosting fins a superar les proves.

Les contrasenyes de prova usen temporalment el contenidor criptogràfic
legacy (AES-128-CBC + HMAC). Aquesta compatibilitat resta pendent de
revisió i de migració a un format de verificació modern; una contrasenya
generada no es considera automàticament caducada, i cal definir el
canvi obligatori al primer inici.

## Alternativa descartada i límits

No introduir `SUPERADMIN_INFORMATIC`, `GESTOR_ACCESSOS` ni noms
de rol en els camps numèrics. No atribuir privilegis fiscals a partir de
la visibilitat d'un menú. No substituir ni eliminar els rols anteriors.
Cap fitxer `original/` ni `codi-drive/` es modifica; només s'utilitzen
com a referència de l'arquitectura real.

**Traçabilitat:** PR #1539, migració SQL, política PHP,
`gestionar-accessos.php` i prova de política.

## Ampliació implementada a la mateixa PR
El panell també permet seleccionar un rol funcional existent i modificar per separat `ROLS_VISUALITZAR`, `ROLS_EDITAR` i `ROLS_ENVIAR_MSG` d'un apartat. La pantalla conserva els altres IDs, no modifica el rol `SUPERADMIN` i impedeix editar els permisos del mateix apartat de superadministració. L'auditoria conserva els ACL abans/després; per als reinicis de contrasenya no registra mai el valor ni el hash. El reinici de contrasenyes queda desactivat per defecte amb un flag separat. Les proves de la política d'ACL s'han preparat, però no s'ha provat el recorregut HTTP ni l'SQL real contra `intra_dev`.

## Integració amb l'arbre privat de #1554 (05/11/2026)

El controlador ha passat a `app/pages/gestionar-accessos.php`, amb un gateway fix a `public/gestionar-accessos.php` i una única política a `app/IntranetAccessManagerPolicy.php`. El document de migració `intranet/database/migrations/2026_11_04_access_manager_dev.sql` afegeix el rol numèric als apartats, i l'extensió de les ACL i auditoria s'aplica amb `intranet/database/migrations/2026_11_04_access_manager_acl_extension_dev.sql`.

El login DEV manté `meriem_developer`/ID 17 i només pot habilitar `77922662` quan el fitxer privat `private/config/intra-dev-access.json` inclou l'ID real explícit en `additional_admin_account`. La dada no s'inventa ni es publica. L'entrada a l'apartat exigeix sessió, caducitat, rol SUPERADMIN i permís de visualització de la taula `apartats`. `ADMIN` no hereta cap accés.

Les 53 pàgines històriques romanen intactes; hi ha una pàgina addicional (54 gateways públics). Les proves de blobs congelats originals es conserven sense regenerar-ne els SHA.

## Correcció d'identitat verificada a intra_dev (06/11/2026)

El diagnòstic real de phpMyAdmin mostra **`usuaris.ID=1, USUARI='77922662', ROLS='6|7|70|71|77|0'`** i **`usuaris.ID=17, USUARI='meriem_developer', ROLS='1|8'`**. La lletra final que constava a la petició inicial del primer compte no forma part del nom real de la BD. No duplicar ni reanomenar aquest usuari per corregir la discrepància.

La primera fila actualment té `PASSWORD` buida, de manera que podrà rebre el rol però no iniciar sessió fins a completar un procediment segur d'alta de credencials. La segona fila sí que té contrasenya configurada. La migració ha de fallar si aquests dos identificadors i noms no continuen coincidint amb els de `intra_dev` i ha de conservar tots els permisos anteriors, inclòs el token legacy `0`.

**Estat:** canvi de codi proposat a una PR de correcció, sense executar SQL ni modificar usuaris reals. La validació de `rols`, `apartats`, els motors InnoDB, els permisos SQL i les dades del servidor continua essent prèvia a l'activació.


## Actualització de l'estat i primera prova segura (07/11/2026)

**SUPERADA l'afirmació històrica que el SQL encara no s'havia executat.** La responsable ja ha verificat a intra_dev: rol SUPERADMIN ID 78, assignació als comptes reals ID 1/17, 110/110 apartats amb permís de visualització, apartat protegit ID 125 i access_manager_audit (7 columnes, InnoDB). No repetir els scripts antics ni fer ALTER, information_schema, procediments o triggers.

**Continuació tècnica en branca (PENDENT VALIDACIÓ D'ENTORN):** primer accés al panell amb ENABLED=1, WRITE_ENABLED=0 i PASSWORD_RESET_ENABLED=0. La lectura reutilitza la connexió de login SIF_LEGACY_INTRANET_DB_* i una sessió MySQL READ ONLY; la configuració d'un writer separat només és necessària per a una futura fase amb WRITE_ENABLED=1. Això no amplia els permisos de cap usuari, no modifica la semàntica de les ACL ni autoritza escriptures. S'ha de verificar abans el codi real del hosting.

Aquest refinament implementa el desplegament gradual de consulta ja previst en el projecte; **no és autorització per activar flags sense el diagnòstic HTTP/DB**, ni aprovació del canvi de contrasenya. L'entrada del compte ID 1 continua bloquejada per falta de contrasenya; primeres proves només amb meriem_developer (ID 17).

Runbook: documentacio/07-operacio-i-desplegaments/INTRANET-SUPERADMIN-READONLY-CUTOVER-2026-11-07.md.
