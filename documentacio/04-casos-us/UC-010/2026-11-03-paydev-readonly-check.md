# UC-010 · Diagnosi HTTP temporal de només lectura a PAY-DEV (03/11/2026)

## Propòsit i abast

A PAY-DEV de PrisMa l'accés d'operació és per FTP, sense SSH/CLI. Les eines canòniques `sif/scripts/preflight-version-governance.php` i `sif/scripts/preflight-uc010-migration-readiness.php` són CLI-only. Aquesta continuació aporta **només una comprovació temporal protegida**, sense crear una segona via d'activació de versions.

- Font versionada: `sif/tools/uc010-dev-readiness.php`. **No** està sota `sif/public/`; no s'instal·la amb la publicació ordinària.
- Executable en proves: `php sif/tests/run-uc010-dev-readiness-no-db.php` (17/17 casos sintètics executats en PHP 8.4.24, incloent transacció `READ ONLY`/`ROLLBACK` i denegació; evidència amb SHA Git exactes: [rebut 04/11](../../05-proves-i-evidencies/UC-010/2026-11-04-paydev-readiness-php84-17-native.json)).
- Integració de codi: [PR #1516](https://github.com/orgmeriemprismacat-del/verifactu/pull/1516) fusionada a `main` el 04/11/2026 (commit `6d0d9ea9635f2610aea0e1273fd08eec6cd2b7b9`). Només el codi versionat; el diagnòstic temporal no s'ha desplegat a PAY-DEV.
- Guardes: HTTPS, host literal `pay-dev.prisma.cat`, POST amb token aleatori privat de 32–256 caràcters i antiguitat màxima d'una hora; `SIF_ENV=development`, DSN `dbname=sif_dev`, schema connectat `sif_dev`, servidor MySQL lligat per `@@server_uuid`.
- Aïllament SQL addicional: després d'obrir la connexió, l'inspector exigeix `SET TRANSACTION READ ONLY` i `beginTransaction()`. Totes les consultes de diagnòstic comparteixen aquesta transacció; `finally` invoca `ROLLBACK` també en errors o denegacions. Si MySQL rebutja l'aïllament, es retorna un error genèric 500 sense efectuar cap inspecció.
- Aquest control és una protecció en profunditat, **no** un substitut del compte MySQL de lectura amb privilegis mínims. L'ordre `SET NAMES utf8mb4` de `ConnectionFactory` continua sent configuració de sessió, no DML.
- Comprovacions: fitxer privat de secrets carregat; activació de versions desactivada; presència de les 7 taules de governança/ledgers; primer pas de migració pendent via `Uc010MigrationReadinessInspector`; manifest, SHA/revision i esquema via `RuntimeVersionInspector`.
- Sortida: resum sense credencials, DSN, rutes de secrets, UUID de servidor ni contingut de declaracions, amb `sql_writes_executed=false` i `activation_authorized=false`. `ok=true` significa que la diagnosi ha pogut executar-se, **no** que el runtime estigui preparat. `runtime_readiness=BLOCKED` recull els impediments. `READY_FOR_MANUAL_REVIEW` tampoc és una autorització de DDL.

## Procediment manual — només quan s'autoritzi la prova a PAY-DEV

1. Comprovar **fora del navegador i sobre la BD de destinació `sif_dev`** a phpMyAdmin, en mode lectura: `SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid;`. Contrastar que el servidor és el previst. No assumir que una captura anterior equival a l'entorn actual.
2. Sense substituir ni publicar `runtime-secrets.ini`, afegir-hi **només si manca** `SIF_UC010_DEV_EXPECTED_SERVER_UUID="<UUID verificat>"` al `htdocs/private/config/runtime-secrets.ini` de PAY-DEV. Conservar `SIF_VERSION_ACTIVATION_ENABLED="0"`; no encendre ni alteracions fiscals ni flags de cobrament. El valor d'aquesta variable és una dada de verificació de l'entorn, no una clau secreta ni una decisió de migració.
3. Generar un token aleatori nou d'almenys 32 caràcters fora de Git i deixar-lo al fitxer **privat** `htdocs/private/config/uc010-readiness.token`. Restringir-ne l'accés al compte PHP; permisos recomanats `0600` quan el hosting ho permeti. El programa rebutja tokens absents, incorrectes, caducats, inferiors a 32 o superiors a 256 caràcters.
4. Publicar **manualment i temporalment** només `sif/tools/uc010-dev-readiness.php` com a `htdocs/public/uc010-dev-readiness.php`, sense crear `htdocs/sif/` ni `public/public/`. No copiar carpetes en bloc.
5. Obrir `https://pay-dev.prisma.cat/uc010-dev-readiness.php` sobre HTTPS, introduir el token i conservar **només el resum JSON sanejat** com a evidència. Si hi ha `403`, `422` o `500`, aturar la prova; no ajustar el DSN a una BD diferent. `422` amb `MIGRATION_IDENTITY_OR_PREFLIGHT_FAILED` obliga a comprovar l'UUID independentment, no a desactivar-ne la comprovació.
6. Eliminar **immediatament** `htdocs/public/uc010-dev-readiness.php` i `htdocs/private/config/uc010-readiness.token`, encara que la prova hagi fallat. No deixar el diagnòstic exposat permanentment. No copiar-lo a TEST, PRE o PROD.

Aquest procediment exigeix autorització i execució manual de la responsable; aquesta PR **no fa cap desplegament** ni configura secrets reals.

## Proves i límits de confiança

- **PROVAT localment (04/11):** PHP 8.4.24, lint PASS als dos fitxers versionats i **17/17 proves sintètiques PASS** amb subprocessos PHP i FakeDb, comprovats contra els blobs Git exactes `6bc95f0604578e97974fccb023c87637530b4aa5` (runner) i `03356a0dea9a576c721037e27a4b53467a6d7bdd` (endpoint). Denegacions HTTPS/host/mètode/token; token caducat; entorn de producció; BD aliena; UUID absent o erroni; sortida sense secrets; activació/SQL no autoritzats; transacció READ ONLY, rollback i bloqueig si no s'estableix. [Evidència nativa](../../05-proves-i-evidencies/UC-010/2026-11-04-paydev-readiness-php84-17-native.json).
- **NO EXECUTAT:** MySQL 8 real, lectura de `sif_dev` del hosting, HTTPS real del servidor, FTP, navegador real, validació de snapshots sota concurrència, rollback físic, CI GitHub Actions PASS.
- **DOCUMENTAT:** sí. **IMPLEMENTAT:** a `main` (PR #1516). **PROVAT:** 17/17 proves sintètiques PHP natives. **VERIFICAT a PAY-DEV:** no. **DESPLEGAT:** no. **ACTIVACIÓ/DDL/FISCALITAT:** NO-GO.
- Es conserva la separació de la PR #1410, propietària de migracions 4BD. Una preparació o una qualificació en laboratori no prova que els SQL s'hagin aplicat. El treball de UC-010 **no edita** `MigrationRunner`, SQL, dades, factures, hash chain, AEAT o versions actives.

## Continuació després del resultat real

Només amb el JSON sanejat i identificació fiable de l'entorn es pot decidir si cal reparar primer manifest, seeds, esquema/ledger, permisos o credencials. Una futura execució SQL necessita el circuit de migració separat, backup/restauració, quiescència i autorització pròpia. No fer mai migració per arreglar un simple avís de panell sense reconciliar primer les dades i la versió canònica.

Fonts internes: [fitxa UC-010](uc-010-fitxa-funcional.md), [revisió de completitud del 30/10](2026-10-30-revisio-completitud-candidata.md), [entorns i topologia PAY](../../../sif/config/ENVIRONMENTS.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).
