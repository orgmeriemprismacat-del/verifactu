# UC-011 — Integració del preflight fiscal estricte amb el MigrationRunner existent

**Data:** 30/10/2026. **Branca candidata:** `integration/uc011-strict-preflight-1410-20261030`. **Base immòbil inicial:** PR #1410 `cfe5eb3ac2688d1285f6f1ac0ca63c5290989ce6`. **Font funcional:** PR #870 `fix/uc011-audit-payload-boundaries-20261014`.

## Abast efectivament integrat

El fitxer `sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php` és **exactament el blob Git** `2af6198a5da3ba370a0a1f12d4976daf14882a96` de la PR #870, sobre el contracte físic de la PR #1410. Conservar una sola classe i una sola via de claims. No crear una taula alternativa de cobertura, un altre importador ni un segon ledger.

Aquesta versió preserva les comprovacions originals de #1410: claims, unicitat d'identitat, SQL de `sif_schema_migration`, migració canònica, hash registrat i classificació del destí. Afegeix tres grups materials bloquejants:

1. `historical_line_source_mismatch_present`: les línies de factures històriques amb procedència `HISTORIC_WEB_FACTURES` han d'enllaçar exactament amb la seva relació fiscal/origen.
2. `historical_r_without_lineage_present`: les R històriques sense vinculació a cap original queden bloquejades.
3. `historical_r_lineage_inconsistent_present`: bloquejar originals inexistents o incompatibles, sèrie, estat AEAT, modalitat, motiu o procedència indeguts.

Alhora `tableExists`, consultes de comptadors i lectura del SHA del ledger comproven `prepare/execute` i `PDOStatement::errorCode() === '00000'`: cap SQL erroni que retorni 0 o una cadena aparentment vàlida pot aprovar una importació.

**Integració amb l'únic MigrationRunner:** no s'ha modificat `sif/src/Database/MigrationRunner.php`, ni `sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php` ni cap SQL original. Ambdós referencien el mateix nom de classe; aquesta candidata incorpora la versió estricta al mateix path. La qualificació física existent (taula InnoDB, columnes, claus, CHECKs, triggers, hash canònic) continua governada per #1410.

## Regressions incloses en aquesta candidata

- `sif/tests/run-uc011-coverage-inspect-fake-pdo.php`: 23 casos de classificació, 503/SQLSTATE, ledger i grups de bloqueig. Aquest runner ve del blob de #870 `dfda741c3a3ecaf6eae36dd446c9b18a6dc44ba4`.
- `sif/tests/run-uc011-coverage-readiness-no-db.php`: 17 casos purs de preparació d'importació. Aquest runner ve del blob de #870 `7f24aa83840c407ca127e986892b950f5a06c964`.
- `sif/tests/run-historical-identity-recovery-no-db.php`: fixture existent de #1410 adaptada per reconèixer els tres SELECT EXISTS nous i retornar SQLSTATE net; afegeix casos que impedeixen superar el guard quan hi ha R sense originals, originals incompatibles, línies sense SOURCE_ID o SQLSTATE erroni.
- `sif/tests/run-historical-identity-recovery-mysql.php`: fixture MySQL 8.0.40 de #1410 corregida perquè modelitzi les columnes fiscals `factura.ESTAT_AEAT`, `TIPUS_SERIE`, `TIPUS_FACTURA`, `factura_linia.SOURCE_ID` i la taula `factura_rectificacio` que el nou preflight consulta. Els INSERT de fixtures passen a declarar columnes explícites. Es conserven els límits `migration_lab_*`, server UUID i mysql socket esperats. S'hi afegeixen tres casos bloquejants amb dades *sintètiques*.

### Comprovacions exigides abans de preparar un merge

En checkout coherent d'aquesta branca, amb PHP CLI 8.4:

```sh
php -l sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php
php -l sif/tests/run-uc011-coverage-inspect-fake-pdo.php
php -l sif/tests/run-historical-identity-recovery-no-db.php
php -l sif/tests/run-historical-identity-recovery-mysql.php
php sif/tests/run-uc011-coverage-inspect-fake-pdo.php
php sif/tests/run-uc011-coverage-readiness-no-db.php
php sif/tests/run-historical-identity-recovery-no-db.php
```

La suite MySQL requereix un **laboratori MySQL8.0.40 aïllat i descartable**, amb `PRISMA_IDENTITY_RECOVERY_MYSQL_SOCKET` i `PRISMA_IDENTITY_RECOVERY_SERVER_UUID` fixats a la màquina de laboratori. Només llavors:

```sh
php sif/tests/run-historical-identity-recovery-mysql.php
```

Aquestes ordres són instruccions reproduïbles, **no una afirmació que s'hagin executat en aquest nou checkout**. Els PASS dels SHA anteriors de #870 i #1410 no es transfereixen a aquesta combinació.

## Criteri d'acceptació i frontera fiscal

**Status d'aquesta branca:** CANDIDATA INTEGRADA DE CODI, NO desplegable encara. El 95/95 de reconstrucció econòmica, 23/23 de numeració i 19/19 de paquet privat R de #870 proven mòduls separats, no la BD real després del merge.

La migració real de UC-011 continua en NO-GO fins que es compleixin tots els elements següents:

- VALIDACIÓ MySQL8 de la combinació i replay/rollback; classificació exacta de les migracions presents, `sif_schema_migration` i origen/claims.
- Revisió fiscal documental **individual** de les 293 R, 495 factures històriques sense vincle SIF, 49 atribucions econòmiques ambigües i cinc discrepàncies de dates. Cap mode/motiu R ni CHARGE s'infereix dels dumps. No reimportar els 17 àlies D.
- Custòdia verificable dels originals (bytes/SHA-256 en ubicació privada, sense PDF històric inventat).
- Snapshot coherent GESTIO/SIF/WEB/INTRA, restauració de prova i conciliació de saldos sense deute fictici.
- Reconciliació selectiva dels 21 fitxers compartits divergents de #870 amb el `main` vigent i acceptació formal d'entorn.

**No executat:** DML/DDL, backfill fiscal real, AEAT, emetre o reemetre factura, CHARGE/REFUND, flags, FTP, merger a main, desplegament.

Aquesta branca s'ha d'utilitzar només per revisar el contracte de preflight amb #1410, sense afegir-hi treball propietari d'altres UCs, sense canviar l'ordre de migracions o hashes històrics i sense suplantar cap decisió fiscal pendent.
