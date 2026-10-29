# UC-011 — Reconciliació segura de números fiscals i origen de línia (29/10/2026)

**Responsabilitat:** PR #870, sota la mateixa font de veritat fiscal SIF; no duplicar `HistoricalInvoiceMigrationService`, `payment_transaction`, `payment_allocation` o estructures de la #1410. **Baseline d'aquesta iteració:** `main@bb95be488c51ab96be01252af434f083fad696b6`, #870 `dd905b3f04d3baa5ed69561690adacf43d93ff2b`, #1410 `094f9d46593eb5948c7602bb9ee0de1aad48ecae`. Consultats AGENTS.md, el protocol de decisions, dossiers UC-011, preflight canònic, classes de builder, repo i tests reals.

## Defecte A — LIMIT 1 oculta col·lisions fiscals

`HistoricalInvoiceMigrationPreflight::findClaimedNumber()` consultava dues claus alternatives (`NUM_VISIBLE` o `TIPUS_SERIE/ANY_FACT/NUM_SEQ`) amb `LIMIT 1 FOR UPDATE`. Si una factura coincidia pel número visible i una altra pels components, es llegia només una fila. En particular, una d'elles podia dur el mateix `IDEMPOTENCY_KEY` i activar la branca de retry mentre l'altra quedava invisible.

**Correcció:** `LIMIT 2 FOR UPDATE`, `fetchAll`, rebutjar amb 409 si hi ha dues coincidències, tot i que la primera tingui clau idempotent correcta. Per una coincidència, preservar la comprovació de NIF d'emissor i clau d'idempotència; per cap coincidència, continuar el checkpoint fiscal. Aquest canvi no altera la numeració ni reutilitza un número nou: deixa la reconciliació al propietari fiscal.

`fiscal_sequence.LAST_NUM` ara es valida com a enter en rang `0..2147483647`, sense conversions a zero de valors com `1e0`, `0.5`, negatius o desbordaments. Els checkpoints absents d'any actual continuen bloquejats.

## Defecte B — línia fiscal amb SOURCE_ID d'altra factura

L'API canònica exigia una única relació `HISTORIC_WEB_FACTURES/HISTORIC_LINK` a nivell de factura, però una línia podia identificar `SOURCE_TYPE=HISTORIC_WEB_FACTURES` amb un `SOURCE_ID` diferent o no vàlid. `HistoricalInvoiceMigrationService::assertLegacySourceBinding()` valida ara que **cada línia que es declara del document històric** tingui exactament l'ID d'aquell document. Rebutja amb 422 identificadors diferents, `NULL`, decimals/flotants, exponents o valors no canònics; accepta IDs enters o cadenes decimals amb zeros a l'esquerra. **No altera línies d'altres tipus** (`INSCRIPCIO`, curs...), ni inventa relacions.

S'ha afegit `sif/database/diagnostics/2026_10_29_uc011_historical_line_source_consistency_readonly.sql`: diagnòstic **SELECT-only agregat**, sense noms/NIF, que detecta línies SIF històriques que no coincideixen amb l'origen material declarat a `fact_rels`. La consulta és complementària al control del writer i encara no s'ha executat en un MySQL real.

## Evidència reproduïble

| Verificació | Estat | Contracte |
|---|---|---|
| `sif/tests/run-uc011-number-preflight-collision-no-db.php` | **19/19 PASS**, PHP 8.4.24 local, exactament el runner GitHub | FakePDO, 2 coincidències, emisor, idempotència, SELECT false, valors LAST_NUM |
| Codi executat de `HistoricalInvoiceMigrationPreflight.php` | SHA exacta GitHub `6dc04a9e589334e25a1d957dc067a09eba811ccc` | Parser i consultes canònics, `php -l` PASS |
| Runner numèric executat | SHA exacta GitHub `c9676c86388e302e6bf49499195cd4f9e4ef5531` | Prova sense MySQL ni escriptures |
| `sif/tests/run-uc011-line-source-provenance-no-db.php` | **Versionat, no executat encara amb checkout complet** | 17 casos purs via Reflection sobre servei canònic |
| `HistoricalInvoiceMigrationServiceTest` | Dues regressions d'integració afegides, **no executades** | Divergència de línia abans de SQL, mateixa línia amb zero-padding i sense pagament |
| SQL de coherència de línies | Versionat i **no executat** | Comptatge no destructiu d'inconsistències SIF |

Prova local complementària de 16 escenaris sobre la mateixa classe de preflight `git hash-object` idèntic (resultat 16/16); no sumar-la com una segona execució de 19 perquè es solapa.

## Dependències i punts pendents

1. **#1410:** el paquet estructural segueix separat, amb la via dels quatre SQL autònoms abandonada com a procediment d'aplicació. Claims `historical_invoice_legacy_coverage` mitjançant MigrationRunner, ledger, backfill i postflight 1:1; cap DDL alternativa a #870.
2. **Imports R:** 293 R sense autorització material d'original/mode; les 143 R ja importades conserven 145 vinculacions fiscals, incloses dues amb múltiples originals; les 17 renumeracions D aprovades conserven SOURCE_ID i UUID. No inventar originals per coincidència de grup.
3. **Cobrament i saldos:** 49 assignacions sense atribució individual; `SOURCE_CHANNEL=MIGRACIO` és procedència SIF, no prova bancària. `data_pagament` és dada de document i no CHARGE. No acreditar deute exigible amb l'històric incomplet.
4. **Documentació:** originals no custodiats als dumps; les còpies PDF reconstruïdes no són originals recuperats.
5. **Proves pendents:** MySQL 8 en `sif_test*`, esquema/guards, dues escriptures concurrents i reintents d'ACK incert, validació completa de la suite sobre HEAD, reconciliació física d'imports/relacions/documentació.

**Estat:** codi IMPLEMENTAT en PR #870, preflight de numeració PROVAT localment 19/19, integració de línies PENDENT D'EXECUCIÓ en checkout/MySQL. Cap SQL real, factura, pagament, hash fiscal, AEAT, canvi de permisos, merge o deploy. **NO-GO d'importació fiscal global**.
