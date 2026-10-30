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


## Continuació de verificació amb el CLI DEV exacte (30/10)

Un harness d'integració en checkout temporal ha detectat un segon defecte de codi que les proves del lector pur no podien veure: el `catch` del CLI només permetia codis formats amb `[A-Z_]`, de manera que `UC011_SQL_COUNT_UNAVAILABLE` i els errors nous de consulta es convertien tots en `VALIDATION_OR_DATABASE_FAILURE`. El refús era correcte, però es perdia el codi d'incidència necessari per al diagnòstic de migració.

**Correcció:** mantenir el filtre existent per a errors coneguts sense dígits i permetre exclusivament cinc codis `UC011_...` enumerats: `UC011_SQL_COUNT_UNAVAILABLE`, `UC011_SOURCE_READ_UNAVAILABLE`, `UC011_ORIGIN_READ_UNAVAILABLE`, `UC011_SOURCE_RELATIONS_UNAVAILABLE` i `UC011_POSTFLIGHT_STATUS_UNAVAILABLE`. Tot text inesperat continua sanititzat.

**Verificació executable:**
- `php -l` del CLI modificat: PASS; hash Git exacte `425bcc8c33aea6057e51b98167a0248174c7d3c9`.
- `scripts/migration/tests/test_uc011_trial_strict_count_integration.py`: **19/19 PASS**, executa el CLI PHP complet amb la configuració temporal, `PDO` simulat i serveis de writer falsos que mai fan SQL ni emeten factures. Comprova preflight de factures, duplicats legats, `COUNT(*)` SIF, errors de lectura, i postflight simulat de `factura_registres/fiscal_queue`, incloses les fallades `execute=false` i `fetchColumn=false`.
- Execució conjunta de quatre suites Python sobre els CLI reals: **53/53 PASS** (19 trial SQL + 13 trial manifest + 11 importador directe + 10 preview/importació). SHA-256 del log complet `007b728754b8c2beef4a26df2cd400a20255d795b729ab7648ac9f191b3ce554`.
- El runner de 21 casos PHP de `HistoricalInvoiceStrictCount` ha passat **tres vegades, 63/63**, SHA-256 del log `87d3e2428918cc27234c6af1086db3c53d86f51c8cc65d17a15e421e2f5c2186`.
- El nou script d'integració és el mateix blob provat `4f931d2eea5d17cffe0d51d9bebce2a44b784b50`.

El nom d'un estat `EXECUTED_CONTROLLED_DEV_TRIAL` en les respostes de l'harness **no significa execució de cap importació real**: només s'executa un writer simulat dins la carpeta efímera, amb els mateixos controls d'entrada i postflight del CLI real. Cap MySQL8, PHP-FPM, FTP, AEAT ni factura fiscal. La prova de concurrency, rollback MySQL real i les decisions fiscals individuals segueixen **NO EXECUTADES / PENDENTS**. No extrapolar 53/53 PASS a una migració de producció.

[Evidència JSON de 53 casos](../../05-proves-i-evidencies/UC-011/2026-10-30-strict-sql-trial-53-cli-tests.json).
