# UC-080 · L'escriptor d'auditoria transversal no pot declarar un INSERT fallit com a èxit

**Data i font:** 27/10/2026. `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. **Estat:** correcció dins la [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), encara **OPEN/DRAFT i NO MAIN**. Cap desplegament, schema, secrets ni flags.

## Defecte de producció reproduït aïlladament

En la ruta UC-080 per document no existent, JSON/ID o HMAC invàlid, la decisió acordada `DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01` reutilitza el writer canònic `SifAuditEventRepository::append()` i la taula preexistent `sif_audit_event`. El **blob original de main `413ec87fa534d139ed7a7ad024f9032e510c7ba2`** feia `$db->prepare(...)->execute([...])` i **ignorava el boolean de `execute()`**; amb `PDO::ERRMODE_SILENT`, `execute=false` retornava un UUID d'event com si la fila existís.

**Reproducció real, PHP 8.4.24:** reconstruït localment el fitxer main exactament (SHA Git comprovat), amb PDO/PDOStatement sintètics. Quan `execute()` retorna `false`, la prova d'exigir 503 falla com era esperable: el writer retorna sense excepció; `exit 255`. *Precisió:* un `prepare=false` ja provocava un `Error` de PHP al blob de main, no una concessió silenciosa. És l'`execute=false` el que permetia certificar un audit inexistent.

## Correcció en branca

`sif/src/Repository/SifAuditEventRepository.php@cca82bdd98446bf54a005ee8e1d1217145fab189`: conservar totes les validacions, la mateixa SQL/ordre de camps i el mateix retorn UUID amb INSERT reeixit; comprovar **tant `prepare===false` com `execute===false`** i llançar `SifException::unavailable('SIF audit persistence failed')` quan no hi ha persistència. Una excepció PDO continua propagant-se cap a l'endpoint que la redacta. **Cap nova taula, journal ni transacció.** El controlador UC-080 ja comprova mode d'errors per excepció i absència de transaccions reversibles; aquesta capa extra tanca explícitament el cas de PDO silenciós.

**Impacte sobre altres UC:** aquest writer és compartit. La correcció substitueix un aparent èxit per error **únicament** quan l'INSERT no s'ha efectuat; no altera el contracte normal, els camps o la signatura. S'ha comprovat que les PR obertes consultades (#929, #903, #992, #1067, #1073, #1188 i #1362) no editen directament aquest fitxer. **Les suites de consumidors d'altres UC en MySQL continuen pendents** i s'han de revisar quan es combinin PRs.

## Evidència executada amb fitxers SHA exactes

`sif/tests/run-uc080-sif-audit-writer-no-db.php@dbd3c7b77decc792d3c6e5bdf60791a5aab6da07`: **22/22 PASS** sobre l'escriptor corregit exacte i `SifException` / `UuidGenerator` exactes. Cobreix INSERT, correlació, anonimització, absència d'UUID de factura inventat, timestamps, `prepare/execute=false`, PDOException, camps obligatoris i reintents. També comprovada fidelitat del blob font i del runner amb `git hash-object`.

S'han reexecutat **les set suites UC-080** dins un subconjunt local de les fonts del repositori amb PHP 8.4.24:

| Runner | PASS | FAIL |
| --- | ---: | ---: |
| `run-uc080-document-access-no-db.php` | 17 | 0 |
| `run-uc080-hmac-claim-no-db.php` | 19 | 0 |
| `run-uc080-http-errors-no-db.php` | 15 | 0 |
| `run-uc080-real-hmac-no-db.php` | 34 | 0 |
| `run-uc080-signed-denial-http-no-db.php` | 91 | 0 |
| `run-uc080-unresolved-attempt-http-no-db.php` | 87 | 0 |
| **Nou `run-uc080-sif-audit-writer-no-db.php`** | **22** | **0** |
| **TOTAL** | **285** | **0** |

**26/26 PHP lint PASS** al subconjunt local. Els tests sobre HTTP utilitzen exclusivament 127.0.0.1, autenticador/replay/audit writer reals quan s'indica i PDO simulat. El checkout GitHub complet, MySQL 8, el servidor PAY i els consumidors d'altres UC **no s'han executat**. La instal·lació de PHP local només disposa de `PDO`, sense `pdo_mysql` o `pdo_sqlite`; no confondre les fixtures amb dades persistides realment.

[Evidència JSON amb SHA de main/fix, reproducció FAIL pre-fix, set PASS i límits](../../05-proves-i-evidencies/UC-080/2026-10-27-writer-audit-silent-failure.json).

## Estat, decisions i pendents

La DEC-UC080 acordada es manté, **sense decisió funcional nova**. El writer reutilitzat és el mateix, ara més defensiu. La política PDF-only / UUID / scope és de [PR #1362 UC-078](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362), encara DRAFT i **no inclosa ni duplicada** a #1363.

**IMPLEMENTAT:** a la PR #1363. **PROVAT:** 285/285 local amb PDO simulat, fonts exactes i 26 lints. **VERIFICAT amb MySQL real, CI i hosting:** NO. **DESPLEGAT:** NO. **NO-GO** de merge fins a revisió, revalidació dels SHAs combinats i autorització expressa. No fer FTP, DDL/migracions, flags, SMTP, AEAT ni prova física crash del PDF #696 (ajornada).
