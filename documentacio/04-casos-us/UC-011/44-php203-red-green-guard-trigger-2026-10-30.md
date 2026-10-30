# UC-011 · Dossier 44 — 203 comprovacions PHP i tancament del fals positiu de permisos de triggers

**30/10/2026.** Coordinació: #870 (owner UC-011), #1410 (únic owner de migracions/guards estructurals), #1432 (integració C26). **Estat: PROVAT LOCALMENT, DRAFT / NO-GO d'aplicació fiscal.**

## Incidència provada i corregida

El guard compartit `sif/src/Database/DirectTriggerMetadataVisibility.php` de #1410 consultava `CURRENT_USER()`, `@@partial_revokes` i els grants directes de triggers. Una resposta aparentment correcta, però amb `PDOStatement::errorCode() === 'HY000'` després de llegir-la, podia qualificar indegudament els permisos. Aquesta comprovació és crítica abans de la migració UC-011 perquè condiciona la visibilitat de triggers i constraints.

Amb una fixture que fa servir el **guard real** i PDO/PDOStatement simulats, s'han reproduït **9 falsos positius** sobre 13 casos: abans del canvi, `4 PASS / 9 FAIL`. S'ha reforçat el mateix guard en #1410 per exigir `SQLSTATE 00000` **després de fetchColumn/fetchAll** tant per als dos escalar com per als grants. Ara rebutja `HY000`, `02000` i excepcions durant la lectura del SQLSTATE. Prova local després del canvi: **13/13 PASS**. Blobs Git de classe `90138723e70275938db8b43508291ec565868759` i test `6ef0aaf1c84e509aeda1cd740225c8a254026424`; ambdós coincidents byte per byte amb el que s'ha executat.

La correcció està a **#1410**, no en una classe paral·lela a #1432. La candidata #1432 integra el commit estructural i de prova via un merge de dos pares **`930fa1f44b79942a915c384fec283e36910f19d8`**, base actual **`bb411d6b462fff480332adf0ad5e98d2a5ac6f74`**. A la comparació amb #1410, #1432 manté set fitxers propis i **0 commits de retard**, es manté DRAFT i no s'ha fusionat a main.

## Regressió de la suite de recuperació (test, no fallada de migració)

El runner `run-historical-identity-recovery-no-db.php` de #1432 injectava un mateix SQLSTATE `HY000` a **tots** els SELECT. Després de reforçar el guard de triggers, ara s'aturava correctament en aquest primer guard i deixava d'arribar al cas específic de preflight, de manera que fallava una expectativa massa general de la fixture.

S'ha corregit la fixture per assignar l'error **només a la consulta objetivo**, amb tres casos nous que comproven individualment `CURRENT_USER()`, `@@partial_revokes` i la lectura dels grants. El cas específic de preflight conserva la seva expectativa de `UC011_COVERAGE_SQL_READ_FAILED`, sense disfressar-la per una fallada anterior. Codi de test integrat al blob Git `a1809991a1cc1c9c105d32daa6ca8e3dc5905a81`. Suite reexecutada **52/52 PASS**.

## Proves efectivament executades, PHP 8.4.24

| Suite local sobre codi pinat de Git | PASS | FAIL |
| --- | ---: | ---: |
| `run-uc011-coverage-readiness-no-db.php` | 32 | 0 |
| `run-uc011-coverage-inspect-fake-pdo.php` | 50 | 0 |
| `run-uc011-coverage-silent-read-no-db.php --require-assoc-ledger --require-prepared-reads` | 56 | 0 |
| `run-historical-identity-recovery-no-db.php` | 52 | 0 |
| `run-trigger-visibility-silent-sqlstate-no-db.php` | 13 | 0 |
| **Total de comprovacions de les cinc suites** | **203** | **0** |

Les fonts, runners i SQL utilitzats s'han reconstruit des de GitHub amb verificació del SHA del blob de cadascun. Només la classe `CommercialPdoBoundary` s'ha extret **sense modificar-ne el cos** del fitxer canònic `CommercialOperationRepository.php` per a l'execució offline, amb la classe SifException i l'autoload originals; no s'ha desplegat aquesta extracció. [Rebut JSON de totes les execucions i SHA dels logs](../../05-proves-i-evidencies/UC-011/2026-10-30-php-203-readonly-sqlstate-verified.json).

**Aquests PASS no proven un MySQL 8 real.** En l'entorn local no hi ha `pdo_mysql`, servidor MySQL ni Docker/Podman. Les proves amb PDO simulats no executen DDL, no escriuen claims, no acrediten el ledger real i no certifiquen la fiscalitat, la simultaneïtat dels snapshots ni l'host.

## Tancament parcial i NO-GO

**Resolts en codi i provats localment:** transport de lectura C23/C26, cinc suites PHP incloent recuperació, casos de silencis SQL i control directe de permisos de triggers. **Pendent abans d'un GO:** laboratori MySQL8 amb interrupció/replay/postflight real, snapshots i destí actual verificats, merge selectiu del runtime econòmic owner de #870, originals i custòdia, revisió individual de 293 R, 81 A no-SL, 49 assignacions CHARGE sense prova individual externa i cinc dates; 121 A-SL excloses.

**Cap acció sobre DEV/PRE/PROD**: zero DDL/DML fiscal real, zero alteracions de saldo, cap factura ni pagament, cap AEAT, FTP, activació o merge a main.
