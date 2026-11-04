# UC-011 · GATE 0 sobre sif_dev — 04/11/2026

**Origen:** resultats SQL agregats lliurats per l'operador des de phpMyAdmin. No s'ha establert cap connexió SQL des d'aquesta sessió. **READ-ONLY; NO-GO d'importació.** No publiquem el UUID del servidor ni dades d'alumnes, factures individuals o credencials.

| Control | Resultat |
| --- | ---: |
| Esquema | `sif_dev` |
| Versió MySQL | `8.0.40` |
| Taules examinades existents | 7/8 |
| Motor de les set existents | InnoDB |
| `historical_invoice_legacy_coverage` | **ABSENT** |
| `sif_schema_migration` | **PRESENT**; contingut encara no consultat |
| Factures `HISTORICAL` / `MIGRACIO` | 63.977 |
| Files `fact_rels` / `HISTORIC_WEB_FACTURES` | 63.977 |
| Orígens tècnics distints | 63.977 |
| UUID de factures distints | 63.977 |
| Estat AEAT històric incorrecte | 0 |
| SOURCE_ID invàlid | 0 |
| Tokens de relacions no canònics (GATE 0) | 0 |
| Origen amb més d'una relació | 0 |
| UUID amb més d'un origen | 0 |
| Relació sense factura HISTORICAL vàlida | 0 |

**Interpretació estricta:** el GATE 0 ha superat els seus controls agregats, però NO és el preflight de les 13 famílies bloquejants abans de crear claims. No acredita cap registre de ledger per a la migració, SHA canònic, tipus/índexs/constraints, accés a triggers, visibilitat de metadades, snapshots simultanis, custòdia de factures ni prova bancària. Per tant no s'ha de fer cap CREATE/INSERT, ni modificar el ledger, ni executar la migració UC-011 directament a phpMyAdmin.

## Següent prova: GATE 1, SELECT-only

Utilitzar el SQL [`2026_11_04_uc011_sif_dev_gate1_ledger_lineage_readonly.sql`](../../../sif/database/diagnostics/2026_11_04_uc011_sif_dev_gate1_ledger_lineage_readonly.sql), que conté exactament **cinc SELECT/CTE sense escriptures**:
1. Estat del ledger per a la migració canònica de claims; hash comparat amb l'original fixat al guard de recuperació.
2. Estat de les vuit migracions del primer prefix canònic, que també inclou migracions d'altres UCs.
3. Columnes requerides absents (resultat esperat: cap fila).
4. Les **13 famílies bloquejants de pre-backfill** derivades de la classe `HistoricalInvoiceLegacyCoveragePreflight`. Es requereixen **13 zeros** i cap error SQL.
5. Recompte agregat de R històriques ja presents al SIF.

Si hi ha un registre de ledger de UC-011 però no hi ha taula, o una consulta falla, aturar. Si no hi ha registre ni taula i tots els bloquejos són zero, el resultat continua sent **PREPARED_FOR_CANONICAL_LAB_PREFLIGHT**, no autorització per aplicar a DEV.

Només `MigrationRunner` amb pla i prefix aprovats pot executar el SQL canònic després de comprovació física i prova en MySQL8 aïllat. Els GATE 0/1 no poden aprovar la importació de les 293 R, 81 A no-SL o 49 atribucions bancàries; continuen en revisió separada.
