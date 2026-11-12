# PAY-DEV / sif_dev — evidència V4 rebuda el 12/11/2026

**Origen:** quatre conjunts de resultats proporcionats per l'operadora a partir del diagnòstic `sif/database/diagnostics/2026_11_12_aeat_migration_reconciliation_v4_readonly.sql`. **Només lectura, cap reparació.**

## Context observat

- `diagnostic=SIF_DEV_V4_READ_ONLY`, `selected_schema=sif_dev`, `guard_status=TARGET_OK`.
- MySQL `8.0.40`; `observed_at_utc=2026-11-12 18:48:06.186513`.
- Aquest resultat és de DEV i **no constitueix** l'execució de la prova MySQL8 aïllada `sif_test_uc010_*` de la PR.

## Resultats mesurats dels conjunts retornats

| Element | Observació | Lectura probatòria |
| --- | --- | --- |
| Migracions històriques V3 | 85/85 `NOT_REGISTERED` i `recorded_sha256=NULL` | Cap evidència addicional d'execució històrica |
| Conflictes de replay V3 | 13 | Continua prohibida la reexecució indiscriminada |
| SQL dinàmic V3 | 2 | No inferir efectes de SQL generat |
| Objectes V4 | 129/129 `PRESENT_ONLY`, motor `InnoDB` a les taules consultades | Només presència, no comparació integral |
| Detall dels objectes | 82 referències de taules (78 noms diferents), 28 columnes, 7 índexs, 9 CHECK i 3 FK | Alguns objectes es repeteixen perquè diverses migracions els referencien |
| UC010 | 16/16 `NOT_VISIBLE`, sense taula, definició ni DEFINER retornats | Investigar el compte de lectura i privilegis; no afirmar instal·lació |
| UC087 `commercial_operation_party.NIF_CIF` | `VARCHAR(20) NULL`, `utf8mb4_unicode_ci`, resultat `REVIEW_TYPE_OR_WIDTH` | Amplada física pendent: contracte acadèmic de mínim 30, sense alterar límits fiscals |
| UC090 `uc090_postpayment_reviewer_grant.ACTION_CODE` | `VARCHAR(40) NOT NULL`, `utf8mb4_unicode_ci`, `WIDTH_GE_40_ONLY` | Amplada física satisfeta; no acredita execució de la nova migració |

Els camps `CHECK_CLAUSE` i alguns noms de fitxer estan truncats en la còpia de phpMyAdmin. Per tant **no** existeix evidència completa que els 9 CHECK coincideixin amb les expressions originals. L'índex/constraint nominal tampoc acredita altres propietats, backfills o l'ordre d'aplicació.

La migració UC087 existent és `2026_10_26_000002_uc087_academic_participant_capacity.sql`. Amplia només la columna compartida `commercial_operation_party.NIF_CIF` quan la metadada compleix el contracte; no és un canvi de la dada fiscal a `factura.BILLING_NIF_CIF`. **No s'ha executat.**

**Actualització V5:** la consulta següent s'ha executat a DEV a les 19:11:57 UTC. [Resultats V5 i decisió operativa](PAY-DEV-AEAT-MIGRATION-V5-RESULTS-2026-11-12.md). Aquest informe V4 conserva l'evidència de les 18:48 UTC.

## Decisions derivades — NO-GO mantingut

1. **No** executar `run-migrations.php`, ni les 85 SQL pendents, ni registrar SHA manualment o per equivalència física.
2. **No** instal·lar la correcció dels 2 triggers nous: el seu `Uc010MigrationSafetyGuard` exigeix primer 16 triggers canònics verificats.
3. **No** instal·lar triggers usant `root` sense revisar l'actor autoritzat, el DEFINER de mínim privilegi i la restricció de binlog; la visibilitat amb el compte consultat ha de quedar acreditada.
4. **No** tocar seed fiscal, factures, hashes, cadena, AEAT o worker. La revisió de la cadena completa encara és pendent.

## Prova complementària preparada, sense executar

`sif/database/diagnostics/2026_11_12_aeat_uc010_uc087_v5_readonly.sql`

Conté quatre `SELECT` de només lectura, per executar a phpMyAdmin amb `sif_dev` seleccionat:

- Compte efectiu de MySQL, banderes binlog i nombre de triggers visibles de l'esquema/UC010. Quan es requereixi, obtenir `SHOW GRANTS FOR CURRENT_USER()` només per lectura.
- Metadades completes dels camps UC087/UC090, inclosos `DEFAULT`, `EXTRA`, comentari i `sql_mode` que la migració condiciona.
- Recomptes i longitud màxima dels valors UC087 existents, sense retornar cap identificador personal.
- Recomptes de ledger, seed, versions/declaracions/activacions i precondicions de singleton UC010.

**Pendents abans de qualsevol autorització:** comprovació actual de grants del compte V5, CHECK/índex/FK de la resta del catàleg, 3 migracions V3 amb efectes de dades, 2 amb SQL dinàmic, 16 triggers verificats i provats en MySQL8 descartable, execució/registre real del seed i auditoria fiscal de cadena. No hi ha cap prova MySQL8 real ni cap canvi de dades derivat d'aquest document.
