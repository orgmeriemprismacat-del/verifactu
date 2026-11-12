# PAY-DEV — Manifest de recuperació dels 16 triggers UC010 (sense executar)

**12/11/2026 — PR #1724 Draft — NO-GO DDL.** Evidència V5: `sif_dev` MySQL 8.0.40, `CURRENT_USER()=sif_env_dev@localhost`, recompte de **0 triggers a tot l'esquema**, `log_bin=1`, `log_bin_trust_function_creators=0`. El resultat posterior de `SHOW GRANTS FOR CURRENT_USER()` confirma exactament `GRANT ALL PRIVILEGES ON \`sif_dev\`.* TO \`sif_env_dev\`@\`localhost\``; això inclou `TRIGGER`, i converteix el recompte 0 en **absència física acreditada** per al conjunt observat (no és només invisibilitat de metadades). El grant de base de dades **no** concedeix `SUPER` global ni `SET_USER_ID`.

**Situació:** els 85 SQL encara no registrats no són executables en bloc. L'instal·lació selectiva dels triggers serà un futur acte de recuperació **amb execució i evidència pròpies**, no una justificació per afegir-los retrospectivament al ledger. La nova migració `2026_11_12_000001_uc010_reject_null_payload_hash.sql` pressuposa aquests 16 triggers canònics i rebutja activacions parcials; no pot executar-se ara.

## Inventari verificat en les fonts originals

Llista de **16 definicions finals UC010 anteriors a la reparació del hash NULL**, reconstruïdes per l'últim `CREATE TRIGGER` del catàleg original. L'ordre preserva la precedència original en una mateixa taula/esdeveniment. Són referències a les definicions existents, no les seves instruccions SQL executables.

| Ordre de preparació | Trigger | Taula | Event | Font de l'última definició històrica |
| ---: | --- | --- | --- | --- |
| 1 | `trg_sif_version_activation_no_update` | `sif_version_activation` | BEFORE UPDATE | `2026_10_04_000001_harden_uc010_version_governance.sql` |
| 2 | `trg_sif_version_activation_no_delete` | `sif_version_activation` | BEFORE DELETE | `2026_10_04_000001_harden_uc010_version_governance.sql` |
| 3 | `trg_sif_version_state_no_delete` | `sif_version_state` | BEFORE DELETE | `2026_10_04_000002_harden_uc010_singleton_state.sql` |
| 4 | `trg_sif_declaration_no_update` | `sif_declaration` | BEFORE UPDATE | `2026_10_08_000003_normalize_uc010_declaration_status.sql` |
| 5 | `trg_sif_declaration_no_delete` | `sif_declaration` | BEFORE DELETE | `2026_10_08_000003_normalize_uc010_declaration_status.sql` |
| 6 | `trg_sif_version_no_delete` | `sif_version` | BEFORE DELETE | `2026_10_08_000005_harden_uc010_version_state_machine.sql` |
| 7 | `trg_sif_version_validate_insert` | `sif_version` | BEFORE INSERT | `2026_10_08_000007_harden_uc010_authoritative_clock.sql` |
| 8 | `trg_sif_version_validate_update` | `sif_version` | BEFORE UPDATE | `2026_10_08_000007_harden_uc010_authoritative_clock.sql` |
| 9 | `trg_sif_declaration_validate_insert` | `sif_declaration` | BEFORE INSERT | `2026_10_08_000007_harden_uc010_authoritative_clock.sql` |
| 10 | `trg_sif_version_activation_validate_insert` | `sif_version_activation` | BEFORE INSERT | `2026_10_08_000007_harden_uc010_authoritative_clock.sql` |
| 11 | `trg_sif_version_activation_validate_chain` | `sif_version_activation` | BEFORE INSERT | `2026_10_08_000010_harden_uc010_activation_chain.sql` |
| 12 | `trg_sif_version_state_validate_pointer` | `sif_version_state` | BEFORE UPDATE | `2026_10_08_000011_normalize_uc010_legacy_active_lock.sql` |
| 13 | `trg_sif_audit_event_uc010_no_update` | `sif_audit_event` | BEFORE UPDATE | `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql` |
| 14 | `trg_sif_audit_event_uc010_no_delete` | `sif_audit_event` | BEFORE DELETE | `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql` |
| 15 | `trg_operational_event_uc010_no_update` | `operational_event` | BEFORE UPDATE | `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql` |
| 16 | `trg_operational_event_uc010_no_delete` | `operational_event` | BEFORE DELETE | `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql` |

**Ordre crític:** `trg_sif_version_activation_validate_insert` abans de `trg_sif_version_activation_validate_chain` perquè comparteixen `BEFORE INSERT ON sif_version_activation`. MySQL fixa l'ordre per creació o `FOLLOWS/PRECEDES`; no ordenar alfabèticament ni confiar en l'ordre d'una taula de metadades. Les altres definicions s'han de comparar amb les originals byte a byte/semànticament en una prova MySQL8 i amb els resultats de `MigrationTriggerInventory`.

**Hash NULL:** les dues definicions de `2026_10_08_000007_harden_uc010_authoritative_clock.sql` són encara les versions històriques abans del canvi `IS NULL`. La candidata de la PR #1724 les substitueix només **després** d'una instal·lació completa i una evidència de pre/post. No deixar la instal·lació intermèdia en servei amb fluxos UC010 d'escriptura.

## Requisits previs per provar-ho fora de DEV

1. Preparar una base de dades *descartable* `sif_test_uc010_*` a MySQL 8, amb estructura suficient per a les taules i claus utilitzades, sense dades personals ni factures. Construir-la amb un procés aïllat revisat, no copiant secrets de PAY-DEV.
2. Comparar les 16 definicions finals i referències SQL amb el manifest i el catàleg de migracions. Provar primer l'absència total i fallar si n'hi ha algun de parcial, alien o amb un altre cos. A DEV no fer `DROP TRIGGER IF EXISTS` com a mecanisme de recuperació genèric.
3. Decidir un **`DEFINER` permanent de mínims privilegis**, diferent de `root`. MySQL executa triggers en context de `DEFINER`: revisar `TRIGGER` de taula subjecta, `SELECT` sobre `OLD/NEW`, `UPDATE` quan hi ha `SET NEW`, i els drets dels `SELECT` interns. L'actor d'instal·lació administratiu pot necessitar `SUPER` per la configuració de binlog i `SET_USER_ID` o equivalent per assignar un `DEFINER` diferent. No atorgar aquests privilegis globals al runtime `sif_env_dev`.
4. En una **finestra d'aïllament dels escriptors UC010**, crear les 16 definicions sobre la fixture respectant l'ordre, comprovar `SHOW CREATE TRIGGER`, `DEFINER`, característiques `sql_mode`, `ACTION_ORDER` i hashes/normalització del cos. Triggers tenen DDL amb commit implícit: simular una fallada al 1r, al 8è i a l'últim, deixar estat `REVIEW` i no registrar èxit parcial.
5. Executar **només en fixture** la reparació dels 2 `BEFORE INSERT` i el test `sif/tests/run-uc010-null-hash-mysql8.php`: hash vàlid, NULL, malformat, DRAFT/APPROVED, immutabilitat, errors `SQLSTATE 45000` i `ROLLBACK`. Verificar que el `DEFINER` definit pot executar-los, sense tenir permisos elevats per a operacions habituals.
6. Preparar una acta separada per a una instal·lació DEV autoritzada: operari, compte, backup restaurable, freeze dels escriptors, fitxers/hash, ordre, resultats per trigger, `DEFINER`, postflight i procediment d'aturada. **No deduir cap execució de les 85 migracions absents** només perquè un trigger de la seva font existeix.

## Bloquejos i criteri de sortida

- A **DEV** actualment 0/16 triggers; el recompte 0 amb privilegi `TRIGGER` és evidència d'absència, no prova de la causa ni del moment en què es van ometre.
- Cal validar en fixture el procediment de creació amb binlog i permisos, les dues definicions amb `NULL`, el resultat de transaccions i el contracte UC010. No canviar cap variable global només per fer passar la prova.
- Encara que s'instal·lin correctament els triggers, `SCHEMA_AUDIT` continuarà fallant mentre faltin registres acreditats de les 85 SQL i del seed. Cal resoldre la conciliació dels efectes i el ledger amb un procediment auditable separat. El worker AEAT segueix sense cap bypass.

**Acció d'aquest document:** només planificació i font de veritat per al futur paquet de reparació. **No hi ha cap DDL, cap fix de ledger, cap `root`, cap enviament AEAT ni fusió a `main`.**
