# UC-011 · Dossier 45 — recuperació immutable: SQLSTATE després de fetchAll, 207 proves PHP

**Data:** 30/10/2026. **Estat:** validació local de codi satisfactòria; migració real/fiscal **NO-GO**. Owner funcional #870, owner estructural #1410, candidata d'integració #1432.

## Troballa reproduïda — SQLSTATE silenciós a les metadades de recuperació

Després de blindar la visibilitat de triggers (dossier 44), s'ha auditat també `HistoricalInvoiceIdentityMigrationRecoveryGuard::rows()`. L'implementació anterior podia obtenir una llista de metadades aparentment vàlida amb `PDOStatement::fetchAll(PDO::FETCH_ASSOC)` i, **sense consultar `errorCode()`**, retornar SQL de recuperació fins i tot si PDO indicava `HY000` després de la lectura.

**Prova RED real local:** amb el guard anterior (blob `6c3b4fc7486606a69fa73487784f726710d2bf58`) i una fixture que injectava `HY000` només a `SELECT TABLE_TYPE,ENGINE FROM information_schema.TABLES`, la suite del recuperador donava **52 PASS / 1 FAIL**: l'error inesperadament permetia preparar SQL en lloc de bloquejar l'operació. SHA-256 log RED `4854e502010f53aab2d6b316407fe488951d8ea34b72d937a57b0491622841da`. No es va executar el SQL preparat.

**Correcció a #1410 (owner estructural):** després de cada `fetchAll` del guard, exigir estrictament `$statement->errorCode() === '00000'`. Un estat `HY000`, `02000`, nul o una excepció ja no acredita una lectura de metadades per a un CREATE, reintent o postflight. Codi Git SHA blob `25ae8a19f36464bda91b9a0d252a5ffb917fd5ce`, byte-idèntic al fitxer executat localment. No s'ha modificat el SQL canònic de claims ni el ledger.

**Prova GREEN:** la mateixa fixture inicial passa (53 PASS / 0 FAIL); afegits tres casos complementaris: `02000`, `NULL` i un error de recompte de `fact_rels`. Runner d'integració #1432 `sif/tests/run-historical-identity-recovery-no-db.php` blob `e12eaa6939b69d9f7622dcd50ecd68afa3b9fc98`: **56/56 PASS** amb quatre casos nous. Dos escenaris equivalents s'han documentat com a fixtures en el runner antic de #1410, però **la seva suite completa no ha estat executada**.

## Efectes sobre les altres UCs

El guard `DirectTriggerMetadataVisibility` és compartit amb UC-010 i altres fluxos de migració. La seva validació de SQLSTATE després de fetch (dossier 44) va posar de manifest que diverses fixtures antigues feien servir un `PDOStatement` simulat sense `errorCode()`, fet que PHP 8.4 no pot llegir d'un PDO no inicialitzat.

S'han corregit a #1410 quatre fixtures (la de recuperació UC-011 antiga i tres de UC-010: first-block, first-block-recovery i governance-prefix-recovery) perquè els SELECT sintètics satisfactoris retornen el SQLSTATE `00000`. S'ha conservat el fail-closed a producció, **sense relaxar la protecció per fer passar un test**. La candidata #1432 conserva la seva fixture més extensa amb error injectat a una consulta concreta.

**Pendent:** executar les suites UC-010 completes per descartar regressions transversals; només s'han verificat localment els canvis al guard compartit i les suites UC-011 especificades més avall.

## Integració i recompte real de les proves

La PR #1432 incorpora el HEAD estructural #1410 `0f7e10a99743b27567215b4638c6c358f2211268` per commit merge de dos pares `ca48380b3df36713baac7a0ee0578b9c53030c6c`. GitHub confirma base actual, **0 commits de retard**, només set fitxers propis de diff, `mergeable=true`; segueix **DRAFT**, sense fusió a `main`.

| Suite PHP 8.4.24, exactes dels fitxers Git | PASS | FAIL |
| --- | ---: | ---: |
| Readiness del preflight UC-011 | 32 | 0 |
| Inspecció fake-PDO UC-011 | 50 | 0 |
| Lectures silencioses estrictes | 56 | 0 |
| Recuperació amb interrupció, claims i estats SQL | 56 | 0 |
| Metadades de permisos de triggers SQLSTATE | 13 | 0 |
| **Total** | **207** | **0** |

Totes les suites sobre PHP 8.4.24 s'han executat localment sense servidor MySQL ni `pdo_mysql`, amb SELECT simulats en dobles PDO i comprovació de blobs Git. Aquestes són comprovacions de codi, **no el comportament físic de DDL a MySQL8, reintents fiscals o el destí real**.

**Traçabilitat:** [evidència JSON sanejada](../../05-proves-i-evidencies/UC-011/2026-10-30-php-207-recovery-sqlstate-evidence.json) amb empremtes dels set fitxers, cada log de suite, dos RED→GREEN i el SHA del ZIP lliurat a la conversa. El paquet conté logs sintètics i cap dada personal.

## Criteris abans de donar GO a UC-011

1. Execució integrada amb un MySQL **8.0.40 aïllat**, comprovant l'SQL immòbil, metadades/privilegis directes, DDL/INSERT, interrupció, recuperació només de les files absents, reintents i postflight. Sense aquest resultat no s'autoritza migració real.
2. Exports actuals autoritzats i simultanis, verificació del destí i del ledger, amb control de possibles aplicacions parcials per FTP/hosting.
3. Conciliació original documental, especialment **293 R rectificatives**, **81 A no-SL**, **49 pagaments no atribuïbles a alumne sense evidència independent**, cinc dates conflictives i 17 àlies; les 121 A-SL continuen excloses.
4. Promoció selectiva de dependències econòmiques de #870 (vuit fitxers propietaris encara absents de la candidata #1432) després de la seva revisió i proves. El manifest C26 de cinc CSV és transport, no GO fiscal.

**Sense efectes fiscals reals:** cap DDL/DML sobre DEV/PRE/PROD, numeració fiscal, factura, CHARGE, ledger, AEAT, FTP, despliegament o merge a `main`.
