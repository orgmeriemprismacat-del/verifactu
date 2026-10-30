# UC-011 — Errors SQL silenciosos al trial DEV: `COUNT(*)` obligatòriament acreditat

**30/10/2026 · Propietari:** PR #870 (branca `fix/uc011-audit-payload-boundaries-20261014`). **Font:** `#870@fb8ef7618cca6283b8f442b352bc7ef44683b2ee`, `main@bb95be488c51ab96be01252af434f083fad696b6`; propietari del DDL/ledger i l'ordre de migració: #1410, no modificat. És una correcció tècnica fail-closed, sense nova decisió fiscal.

## Defecte reproduït

El CLI propietari `sif/scripts/uc011-historical-dev-trial.php` calculava:
- Duplicat de número històric a GESTIO: `(int)$conflictingLegacy->fetchColumn() !== 0`.
- Existència fiscal SIF: `(int)$present->fetchColumn() > 0`.
- Absència postimport de `factura_registres` i `fiscal_queue`: `(int)$q->fetchColumn() !== 0`.

No es comprovava `execute() === true` i `fetchColumn() === false` es convertia en **0**. Amb `PDO::ERRMODE_SILENT` o errors de recuperació, una consulta no acreditada podia esdevenir un "cap conflicte", "cap factura existent" o "cap registre fiscal" fals. Un SQL que falla no és una evidència de zero.

## Implementació

- Classe pura `HistoricalInvoiceStrictCount::query(mixed $stmt, array $params)`: exigeix `PDOStatement` real i `execute() === true`; el resultat només pot ser enter no negatiu o cadena decimal canònica (admet zeros de farciment i verifica `PHP_INT_MAX` abans de convertir). Qualsevol `false`, `null`, booleà, decimal amb fracció, exponent, valor negatiu o desbordament retorna `UC011_SQL_COUNT_UNAVAILABLE`, sense dades personals.
- Les **tres ubicacions** de recompte del trial utilitzen el mateix lector; s'eliminen els casts permissius. El preflight de claims del SIF i `HistoricalInvoiceLegacyCoveragePreflight` existents romanen intactes.
- Les altres lectures del mateix trial (`factures` GESTIO, `fact_rels`, `INSCRIPCIO/ORIGIN` SIF i estat posterior de factura) comproven ara `prepare` i `execute` de manera explícita, i `fetchAll()` ha de ser una llista. No inferir dades de resultat antic si una consulta falla.
- Reutilitza la importació `HistoricalInvoiceMigrationService`, la transacció SIF i el guard privat del dossier 29. No canvia l'emissor de factures ni el format dels manifests fiscals. Un error abans de l'emissió bloqueja la importació; el postflight comprova activitat AEAT però no fa rollback d'un import ja compromès.

## Proves executades

Runner nou `sif/tests/run-uc011-strict-count-no-db.php`, **21 casos reals amb PHP CLI 8.4.24 i subclasse `PDOStatement` simulada, sense MySQL**. Tres execucions completes: **63 PASS, 0 FAIL**. `php -l` de la classe i el runner PASS; les tres execucions tenen SHA-256 del log `87d3e2428918cc27234c6af1086db3c53d86f51c8cc65d17a15e421e2f5c2186`.

Els casos cobreixen `'0'`, `0`, `'12056'`, `'00099'`, enter màxim, `false`/`null`/`true`, negatius, fraccions, exponent, desbordament, float, `execute()=false`, `fetchColumn()=false`, `prepare` fallit i persistència dels paràmetres. Els SHA de Git dels fitxers exactes provats:
- Classe `5be9e63b50c77a6c9370106f71966241fb75bfc5`.
- Runner `39f97f528149d48bb722a2262f14977a4645d177`.
- Autoloader `90a706911186688d3ef137dddadbd8`.

**Contrast del trial publicat:** tres usos de `HistoricalInvoiceStrictCount::query()`; cap conversió explícita del `fetchColumn` del recompte a zero; comprovació dels resultats de les lectures pre/post. Aquest contrast és **estàtic**, NO una prova executada del CLI íntegre a MySQL8.

[Evidència JSON](../../05-proves-i-evidencies/UC-011/2026-10-30-strict-sql-count-63-php-checks.json).

## Estat i NO-GO

**Implementat i provat:** lector de recomptes i proves amb PDO simulat. **Implementat en branca, pendent d'integració real:** ús del lector al trial DEV. **NO EXECUTAT:** trial complet amb MySQL8 i rollback real de transacció, 51 migracions pendents de qualificar a #1410, conciliació dels 548 casos de revisió fiscal del dump, custòdia de PDF originals i visats fiscals individuals. Cap DDL, cobrament, emissió, remissió AEAT, FTP, flags o merge. No declarar la UC-011 completa per l'execució d'aquesta suite.
