# UC-011 · Primera extracció executable de la PR #222: identitat d'origen

**Tall:** `main@9691409823372435639b9878806d495a508a0d1f`. **Branca:** `fix/uc-011-legacy-origin-unique-2026-10-09`. **Abast únic:** el claim transaccional que vincula exactament un `web.factures.id` amb una única factura SIF.

## Fonts contrastades
- PR #132 (ja integrada a main), PR #222 (draft divergent) i PR #305 (documentació general de la UC).
- Reutilitzats de #222 els conceptes `historical_invoice_legacy_coverage`, el repository `HistoricalInvoiceLegacyCoverageRepository` i la crida transaccional `reconcileLegacyIdentity`; no s'importen ni les seves rutes documentals desfasades ni els gates productius.
- **Correcció nova sobre #222:** `assertLegacySourceBinding` valida abans de la transacció que `legacy_id` és un enter positiu i que existeix **exactament una** relació `HISTORIC_WEB_FACTURES/HISTORIC_LINK` amb el mateix ID. A #222 el claim podia existir sense una relació equivalent quan el JSON aportava `relations` explícites.

## Fitxers modificats
- `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`: tabla `historical_invoice_legacy_coverage`, 3 UNIQUE, CHECK, FK i backfill fail-closed de `fact_rels`.
- `sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php`: `claim` + `findClaim FOR UPDATE`.
- `sif/src/Service/HistoricalInvoiceMigrationService.php`: verificació de binding abans de mutar i claim dins la transacció abans d'`E_FACT`/audit.
- `sif/tests/Integration/HistoricalInvoiceLegacyIdentityTest.php`: tests de reintent, col·lisió/rollback, mismatch, absència o duplicació de relació històrica.

## Garanties i limitacions
- Mateix `legacy_id` amb nova clau/numero → 409, rollback; mateix UUID/key en reintent → REUSED.
- Relació històrica absent, duplicada o amb ID divergent → 422 sense INSERT.
- Es conserva el `HistoricalInvoiceMigrationRepository` actual de main i el hash de payload; no es reescriuen altres peces compartides.
- **Migració no aplicada en aquesta revisió:** abans d'executar cal preflight read-only dels orígens i de possibles duplicats en dades reals. Els UNIQUE tenen intenció de fallar davant dades ambigües. `MigrationRunner::migrate` pot deixar DDL parcialment creat per commits implícits de MySQL; cal procediment de recuperació, no executar a cegues. 
- `TestDatabase::fresh` trunca taules en BD `sif_test*` i està protegit amb SIF_ENV=test: **mai executar contra una base que contingui dades a conservar**.
- **NO EXECUTATS:** php -l, integració MySQL 8, prova concurrent, regressió general i preproducció. GitHub Actions actualment no proporciona evidència runner completa.
- **NO-GO** per activar migracions productives o fer merge de codi sense CI/validació MySQL.
- Els UML de la PR #305 descriuen aquests elements com a candidats fins al merge; després actualitzar els estats i la traçabilitat sense copiar documentació històrica.

## Criteris d'acceptació d'aquesta PR
1. PHP lint de fitxers canviats.
2. Aplicar migració a MySQL 8 de test i executar suite UC-011 + regressió SIF dirigida.
3. Provar existent/reused, col·lisió concurrent i doble origen (409), JSON inconsistent (422), orígens sense relació i coherència E_FACT.
4. Abans de migrar dades reals: inventari/duplicats, còpia i retorn segur si el backfill falla.
5. Comparar amb main i altres PR d'UC-004/007/010. Aprovar revisió de seguretat.
6. Deixar `production_enabled=false`; cap desplegament inclòs.

## Preflight de migració de només lectura

Nou `sif/scripts/preflight-uc011-legacy-coverage.php` i `HistoricalInvoiceLegacyCoveragePreflight::inspect`: analitza, sense modificar dades, els orígens SIF inconsistents o duplicats, el tipus `HISTORIC_LINK`, la correspondència amb factures `HISTORICAL/MIGRACIO`, les claus idempotents amb múltiples orígens i el ledger de migracions. Retorna només comptadors agregats, sense NIF ni identificadors de factures. Rebutja execució en producció i detecta `PARTIAL_TABLE_WITHOUT_LEDGER` o `LEDGER_WITHOUT_TABLE`.

`ready_for_schema_migration` només pot ser cert si encara no existeix la migració i tots els comptadors bloquejants són zero. **No substitueix** l'inventari de la BD `web.factures`, la prova amb MySQL 8, l'auditoria d'originals ni cap aprovació de producció. S'afegeixen dues proves d'integració de diagnòstic **NO EXECUTADES**. La suite `TestDatabase::fresh()` és destructiva sobre `sif_test*`.
