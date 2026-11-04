# UC-011 · GATE 5 superat; preparació del prefix 8

**Data:** 04/11/2026. **Font:** sortida de phpMyAdmin aportada per l'operador; no s'ha fet cap connexió directa al hosting des de l'assistent. **Estatus de la migració: NO-GO d'aplicació, candidat a planificació canònica.**

## Resultat tècnic observat

| Comprovació | Valor retornat | Decisió |
| --- | --- | --- |
| Entrades de `sif_schema_migration` | **58** | Coincideix amb el baseline esperat per quantitat, però encara no prova els SHA per fila |
| Hashes de format invàlid | **0** | Format correcte, no prova correspondència amb la font |
| Entrades registrades del prefix inicial de 8 | **0** | Cap pas del prefix està registrat |
| Metadades físiques de 7 columnes de governança | **0 divergències** | Favorable |
| Expressió nativa de `ACTIVE_UNIQUE_GUARD` | `EXACT_CANONICAL_GENERATED_EXPRESSION_MATCH` | Favorable byte a byte segons el SQL comparador |
| Quatre CHECK UC010/USOC | **4/4 `EXACT_CANONICAL_CHECK_MATCH`** | Favorable, incloent la restricció USOC predecessora `CANCELLATION` |
| Les 13 columnes de migracions predecessores | **0 absències** | Favorable |

La revisió no inclou un control directe amb els 58 SHA canònics, no inspecciona el context de definició dels triggers des de la futura sessió PHP ni prova cap `CREATE/ALTER`, `REPLAY`, recuperació, dades reals o postflight. Són condicions independents.

## Preparació del codi / fitxers

La candidata #1515 es basa en #1410/C38 i manté el mateix `MigrationRunner`, `Uc010MigrationSafetyGuard`, `HistoricalInvoiceIdentityMigrationRecoveryGuard`, el ledger i els SQL immutables; no s'han editat ni reemplaçat.

- S'ha recuperat l'arxiu històric original `sif_dev (5).zip` (28/10) des de la biblioteca en una carpeta privada de treball. SHA-256 calculat sobre **els bytes reals**: `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9`. Concorda exactament amb el pin versionat a `scripts/migration/4bd-2026-10-29/source_snapshots_2026_10_29.json`.
- Aquest arxiu històric habilita únicament la preparació **OFFLINE** del manifest amb el preparador canònic, després de tenir un checkout íntegre. **No autoritza considerar actual la fotografia de 28/10**.
- S'ha afegit una [guia d'ordres exactes i codis de sortida](../../05-bases-de-dades/UC011-PREFIX8-PLA-CANONIC-DES-DE-GATE5-2026-11-04.md), sense secrets, i un [SQL de postflight de laboratori de només lectura](../../../sif/database/diagnostics/2026_11_04_uc011_prefix8_lab_postflight_readonly.sql).
- Validació estàtica del SQL postflight: **5/5 SELECT purs**, sense cap `CREATE/ALTER/INSERT/UPDATE/DELETE` executable, amb referències `sif_dev` explícites. **No executar-lo abans d'existir la taula de claims**.
- `php` 8.4.24 està disponible a l'entorn local de revisió, però **`pdo_mysql` no està disponible**, ni connexió al MySQL del hosting. El manifest complet canònic **no s'ha executat** en aquesta sessió perquè no disposem del checkout íntegre de la branca GitHub en aquest sistema, ni de la connexió autoritzada; no inferir un PASS del codi real.

## Següent fita operativa: OFFLINE / LIVE PLAN / LAB / GO

1. Amb un checkout íntegre #1515 i el ZIP pinat, executar `prepare_pending_migrations.py` amb sortida **privada**, conservar SHA i els 90 pendents; inspeccionar els primers vuit.
2. Executar `plan-structure-migrations.php` en mode **OFFLINE** (exit 1 esperat quan genera pla). **Cap connexió ni execució SQL** en aquesta fase.
3. Establir via PHP CLI autoritzada (cron de comanda del hosting o MySQL remot restringit) amb `pdo_mysql`, secrets privats i permisos del compte **real**. Llançar `--live-readonly` i `apply-structure-migration-prefix.php --plan --limit=8` sense `--execute`.
4. Provar interrupció/replay en clon MySQL 8.0.40 aïllat i comprovacions postflight amb 63.977 claims esperats si l'estat no ha variat.
5. Només després d'una autorització operacional expressa, preparar una aplicació DEV controlada; **mai phpMyAdmin/SQL manual per registrar el ledger o els claims**.

**No s'ha executat:** cap migració de base de dades; cap inserció dels 63.977 claims; cap factura, cobrament, AEAT, PDF, FTP o fusió a main. Les revisions materials de 293 R, 81 A no-SL, 49 atribucions bancàries, cinc dates i 81 identitats continuen separades.
