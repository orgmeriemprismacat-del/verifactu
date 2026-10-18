# UC-047 · Frontera WEB d'escriptura postcommit (18/10/2026)

**Estat:** nova implementació en PR #946, **inactiva per defecte**. No configura cap credencial, no crea cap usuari SQL ni concedeix privilegis. No merge ni desplegament. Consulta [DEC-BD-CREDENCIALS-2026-10-15-01](../../../00-control/01-governanca/registre-decisions.md) i `sif/config/ENVIRONMENTS.md`.

## Defecte revalidat

PAY utilitza `SIF_LEGACY_DB_*` per **llegir** WEB (`ConnectionFactory::makeLegacy`). L'arquitectura de credencials distingeix explícitament el lector SIF→WEB. No és segur pressupostar `UPDATE inscripcions/regal`, `INSERT sif_legacy_summary_history` o `UPDATE sif_legacy_summary_state` sobre aquell mateix PDO: amb un lector de mínims privilegis, la sincronització UC-047 seria impossible. No canviar el lector ni proporcionar-li privilegis globals. `ConnectionFactory::makeUsocSecretaryWriter` és exclusiu de la mutació USOC/VALID_DESC i tampoc no és un writer genèric.

## Nova frontera pròpia

`sif/src/Database/Uc047LegacyWebWriterConnection.php` proveeix `preflight(config, credentials)` **sense connexió** i `open(config, readerPdo)` **només amb opció explícita**. El writer independent:

- Exigeix exactament `SIF_UC047_WEB_WRITE_ENABLED=1`; qualsevol altre valor denega.
- Exigeix quatre variables privades del procés PAY: `SIF_UC047_WEB_WRITE_DSN`, `SIF_UC047_WEB_WRITE_USER`, `SIF_UC047_WEB_WRITE_PASSWORD` i l'habilitació anterior. No hi ha valors de reserva, ni contrasenyes al repositori.
- Requereix DSN **idèntic** al lector de WEB i usuari MySQL diferent del compte lector. No accepta la mateixa contrasenya fiscal quan correspon a una altra BD física.
- Solament admet `development -> web_dev`, `test -> sif_legacy_test` i `preproduction -> web_pre`. `production`, `local` i entorns desconeguts queden bloquejats en codi.
- Amb l'escriptura habilitada i després d'obrir PDO, confronta `SELECT DATABASE()` de les dues connexions amb el nom esperat abans de retornar writer. Valida error mode d'excepcions i codificació `utf8mb4`; mai no propaga detalls de connexió o secrets.
- La connexió de lectura comercial continua fent servir `makeLegacy`. Les 8 CLI directes manual/Redsys CURS/PACK/GRUP/REGAL obren el writer **només en executar el pas de resum optatiu**, després de la confirmació fiscal. `recover-legacy-summary.php` i `refresh-legacy-summaries.php` no obren writer en inspecció/dry-run; `--apply` el requereix.

**Privilegis a provisionar més endavant** amb compte limitat a la BD WEB de l'entorn: `SELECT` als registres de font consultats, `UPDATE` a `inscripcions.FACTURA_RELACIONADA/OBSERVACIONS` i `regal.OBSERVACIONS`, i `SELECT/INSERT/UPDATE` a `sif_legacy_summary_state`/`sif_legacy_summary_history`, amb `information_schema` llegible. No atorgar DDL, DROP, GRANT, UPDATE fiscal ni accés a altres BDs. `history` append-only a nivell de servei (cap UPDATE/DELETE).

## Dependència operativa encara no resolta

El worker PAY Redsys `sif/scripts/process-redsys-callback-queue.php` —propietat de la candidata GRUP **#976**— construeix `RedsysLegacySyncingProcessor` amb un sol `$legacyDb` de lectura. Els projectors monetaris de CURS/PACK/GRUP i les notificacions són també d'altres fronts. **No s'edita aquest bootstrap en #946.** Cal que el front propietari injecti un writer WEB amb permisos adequats, mantenint el lector separat i respectant la seqüència monetària→resum i la propietat de fons. Sense aquest canvi, la via worker resta NO-GO.

Un altre bloqueig independent: `sif/config/pay-domain-deployment.json` encara no empaqueta els serveis UC-047; el nou writer `src/Database/Uc047LegacyWebWriterConnection.php` també s'ha d'afegir al manifest SIF abans de validar el release. Per tant el gate requereix **8 paths SIF + 1 WEB**, no 7+1. Aquest manifest és propietat de #976; només afegir els paths **després** de compondre fonts i provingències.

## Verificacions i límits

`php sif/tests/Contract/uc047-web-writer-credentials-no-db.php` és un runner pur amb credencials fictícies, sense connexió, que cobreix habilitació, usuari diferent, DSN, secretes fiscals i tres entorns admesos. `uc047-cli-projection-contract.php` rebutja que els vuit scripts passin directament el lector al resum; el runner agregat els inclou. Proves PHP del nou HEAD, PDO/host, permisos físics, transaccions i treballadors reals estan **NO EXECUTADES** fins que consti evidència. La mera existencia del fitxer no es considera PASS.

Criteri de GO operatiu: credencial específica provisionada fora Git, privilegis auditats a TEST/PRE, configuració explícita aprovada, manifest complet, worker integrat pel front propietari, tests de fallada/reintent i E2E. **No és autorització d'activació**.

## Distinció de writers comercials i evidència local

**Execució real focalitzada:** PHP 8.4.24, classe `Uc047LegacyWebWriterConnection.php` hash Git `8a1e2a5554bcac191a899ec3f79ee94e29c8ed41`, runner `uc047-web-writer-credentials-no-db.php` hash `6d8b0c54764b843c80db6d1df249e3973bbe1af2`. **14 PASS / 0 FAIL**, dos `php -l` PASS, sense obrir MySQL. Cobreix també no reutilitzar la contrasenya d'INTRA, transacció lectora en curs i denegació de writer desactivat **abans de qualsevol consulta**, amb fake PDO.

**Les escriptures comercials no es tornen segures per aquest canvi:** les vies directes `process-redsys-course.php`, `process-redsys-pack.php` i `process-redsys-group.php`, així com el worker, mantenen els seus projectors de `PAGAMENT`, `DATA PAG`, `INSC CURS` o altres camps econòmics, que actualment encara reben `$legacyDb` lector. L'UC-047 **no** amplia els permisos del seu writer de resum per modificar diners. La composició de writers comercials pertany als fronts de CURS/PACK/GRUP i #976, i és un bloqueig explícit de l'E2E. Un resultat `VERIFIED` del **resum** no acredita que el projector monetari extern hagi finalitzat; l'ordre nominal del producte s'ha de verificar de manera integrada.

**Error silenciós denegat:** `LegacySyncRepository::syncInscripcioSummary/syncGiftSummary` ara comproven també `prepare=false` i `execute=false`. PDO estricte acostuma a llançar, però els connectors reals/dobles en mode silent no poden reportar falsament `VERIFIED`; es retorna 503 i la transacció WEB del resum es reverteix. Proves afegides en `run-uc047-postcommit-no-db.php`, encara no reexecutades sobre el HEAD actual.
