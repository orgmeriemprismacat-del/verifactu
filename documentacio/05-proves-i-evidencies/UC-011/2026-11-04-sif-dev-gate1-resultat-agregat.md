# UC-011 · Resultats GATE 1 a sif_dev — 04/11/2026

**Procedència:** resultats agregats de phpMyAdmin comunicats per l'operador; el xat no ha connectat a MySQL ni ha executat els SELECT de manera remota. S'ha omès expressament l'UUID del servidor, així com qualsevol identificador fiscal o personal.

## Resultats observats

| Prova | Resultat |
| --- | --- |
| `historical_invoice_legacy_coverage` a la fotografia del GATE 0 | Taula ABSENT |
| Entrada d'aquesta migració al ledger `sif_schema_migration` | **NOT_APPLIED, 0 registres** |
| Primer prefix de migracions del `MigrationRunner` | **8/8 PENDING_OR_NOT_REGISTERED** |
| Columnes exigides per les consultes GATE 1 | **Cap columna absent** |
| 13 famílies de preflight fiscal abans de backfill | **13/13 amb valor enter zero** |
| Rectificatives històriques R existents a SIF | 143 |
| R amb almenys una relació `factura_rectificacio` | 143 |
| Factures HISTORICAL/MIGRACIO i origens històrics de GATE 0 | 63.977 / 63.977 |
| Operacions DDL/DML executades per aquesta revisió | 0 |

Les 13 famílies amb valor zero són `invalid_source_id`, `invalid_relation_type`,
`noncanonical_historical_relation_tokens`, `noncanonical_historical_line_tokens`,
`historical_line_source_mismatch_present`, `historical_r_without_lineage_present`,
`historical_r_lineage_inconsistent_present`, `nonhistorical_target`,
`historic_invoice_missing_legacy_origin`, `duplicate_relation_rows`,
`origin_multiple_invoices`, `invoice_multiple_origins` i
`idempotency_multiple_origins`.

**Diagnòstic:** l'estat d'identitats és favorable com a **candidat** per al backfill dels 63.977 claims; no es tracta d'una migració executada ni d'un GO. La taula i el ledger tenen absència coherent: cal aplicar la migració canònica només en el seu prefix original supervisat, no crear una còpia ad hoc.

## Punt crític del prefix 8

El prefix **no** està restringit a UC-011. Els set fitxers predecessors de la migració de claims inclouen:

- ALTER de restriccions i índexs USOC (inclòs DROP/ADD de CHECK).
- Governança UC-010: alteracions, triggers i un **UPDATE de `sif_version_state`** sota condicions.
- Columna/índex d'intent AEAT.
- Creació de dues taules de reclamació (`debt_claim_case` i `debt_claim_event`).

Per tant, el fet que els 13 comptadors UC-011 siguin zero NO aprova els efectes d'aquestes set migracions. S'han de qualificar les dades i els esquemes afectats, l'estat actual i els triggers, en un laboratori descartable MySQL 8.0.40, abans de qualsevol aplicació a DEV.

## GATE 2 i via d'execució

S'ha preparat [GATE 2 físic i permisos](../../../sif/database/diagnostics/2026_11_04_uc011_sif_dev_gate2_physical_privileges_readonly.sql). Consta de cinc consultes `SELECT` / `WITH`, comprovades estructuralment: deu definicions físiques de columna, dos índexs únics i inventari de vuit taules del prefix.

La migració canònica requereix un `MigrationRunner` PHP en mode CLI; **no** es pot reproduir de manera segura executant el SQL original directament a phpMyAdmin. El guard de recuperació exigeix accés directe **TRIGGER de tot l'esquema** per poder verificar visibilitat de metadades, entre altres requisits. Una consulta amb l'usuari de phpMyAdmin no acredita els privilegis del compte real del runner, llevat que sigui exactament el mateix compte.

Sense SSH al hosting, cal una ruta operativa que executi **aquest mateix PHP CLI** amb fitxers i secrets privats (p. ex. un cron autoritzat pel proveïdor, o PHP CLI local amb connexió DB autoritzada). El fitxer `apply-structure-migration-prefix.php` és explícitament **CLI-only**, valida esquema, UUID, hash del pla, quiescència d'escriptors, prefix original i confirmació independent. No crear endpoint web públic per esquivar el bloqueig.

**No executar ara:** `CREATE TABLE historical_invoice_legacy_coverage`, `INSERT ... SELECT`, altres set migracions, hash de ledger, importació de 293 R, importació de 81 A no-SL ni atribució dels 49 cobraments. Cap d'aquestes accions està autoritzada pel GATE 1.

**Proper estat possible:** GATE 2 net + runner CLI disponible + snapshots/pla reconciliats + proves de laboratori = candidat a revisió operativa d'un prefix 8 controlat en `sif_dev`. Encara exigiria autorització explícita abans d'un canvi real.
