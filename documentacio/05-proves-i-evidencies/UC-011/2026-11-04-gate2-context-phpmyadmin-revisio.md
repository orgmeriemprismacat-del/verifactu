# UC-011 · GATE 2 — resultats parcials i correcció de context de phpMyAdmin

**Data:** 04/11/2026. **Origen:** resultats agregats aportats per l'operador. Cap connexió remota ni SQL DML/DDL executat des del xat. **NO-GO de migració.**

## Problema detectat

La versió inicial de `sif/database/diagnostics/2026_11_04_uc011_sif_dev_gate2_physical_privileges_readonly.sql` filtrava les consultes de `information_schema` amb `TABLE_SCHEMA=DATABASE()` o `CONSTRAINT_SCHEMA=DATABASE()`. L'operador ha retornat un resultat de la quarta consulta amb `DATABASE() = information_schema`, no `sif_dev`. Aquesta diferència de context fa que la consulta de grants de `sif_dev` pugui retornar zeros artificials i que l'inventari posterior mostri taules absents encara que existeixin a `sif_dev`. **No interpretar el resultat com a absència de les vuit taules, ni com a denegació confirmada de TRIGGER.**

La correcció substitueix tots els filtres d'esquema per `'sif_dev'` literal; deixa `DATABASE()` únicament com a dada informativa del context actiu. El comparador del `CURRENT_USER()` i de `GRANTEE` és binari, però continua sent una comprovació **només del compte de phpMyAdmin**: el `MigrationRunner` ha d'avaluar els seus permisos des de la seva pròpia connexió. La PR segueix en estat DRAFT.

## Lectura dels resultats rebuts

| Apartat | Dada reportada | Decisió |
| --- | --- | --- |
| 1. Columnes | No s'han inclòs files d'error en el missatge | No afirmar PASS definitiu sense la comprovació amb esquema fix |
| 2. Índex de `UUID_FACTURA` | `QUALIFIED_SINGLE_COLUMN_UNIQUE_KEY` | Favorable per a aquella execució |
| 2. Índex de `IDEMPOTENCY_KEY` | `QUALIFIED_SINGLE_COLUMN_UNIQUE_KEY` | Favorable per a aquella execució |
| 3. Col·lisions | Resultat buit | Revalidar explícitament contra `sif_dev` |
| 4. Grants | `information_schema`; dos comptadors zero | **NO CONCLOENT**, consulta mal acotada |
| 5. Inventari del prefix | Vuit files `ABSENT` | **NO CONCLOENT**, consulta mal acotada |

### Versió corregida

[GATE 2, mateix camí corregit](../../../sif/database/diagnostics/2026_11_04_uc011_sif_dev_gate2_physical_privileges_readonly.sql). S'han verificat **5/5 SELECT/CTE**, **10 especificacions de columna**, **2 comprovacions d'índex** i **8 entrades d'inventari**, sense `CREATE/ALTER/INSERT/UPDATE/DELETE`. La comprovació és estàtica sobre el fitxer Git, no una execució MySQL del SQL corregit.

## Bloquejos mantinguts

- No establir que el prefix 8 està qualificat fins a tenir les cinc consultes correctament acotades, el mateix compte del runner i l'inspector canònic.
- El GATE 1 té 13/13 zeros i el ledger UC011 encara sense fila, però les set migracions predecessores inclouen canvis UC-010/USOC/AEAT/deute. Cal assaig de laboratori i pla amb hashes, sense salts de migració.
- No crear ni editar directament taules, triggers, grants, `historical_invoice_legacy_coverage` o `sif_schema_migration` a phpMyAdmin.
- Les importacions de 293 R, 81 A no-SL, les 49 atribucions i les identitats no qualificades continuen separades i pendents d'acreditació material.
