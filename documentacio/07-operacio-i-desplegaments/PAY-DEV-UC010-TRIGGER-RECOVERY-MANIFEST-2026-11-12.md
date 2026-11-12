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

## Pla revisat: sense crear cap base de dades addicional

**Restricció explícita de la responsable del projecte:** no crear noves bases de dades de prova, ni `sif_test_uc010_*` ni clons de `sif_dev`. No oferir ni executar proves destructives sobre cap dels entorns existents. La prova `sif/tests/run-uc010-null-hash-mysql8.php` conserva per seguretat el seu bloqueig de connexió a `sif_dev`; queda **pendent/no executable amb aquesta estratègia**. No retirar el bloqueig per fer-la passar sobre dades existents.

### Preparació sense canvis de base de dades

1. Verificar amb tests offline l'origen i la comparació de les 16 definicions finals, incloent ordre dels dos `BEFORE INSERT ON sif_version_activation`, hash `NULL`, signatures, diferències i dependències. No presentar una inspecció estàtica com una prova funcional MySQL 8.
2. Completar consultes `SELECT` / `information_schema` sobre `sif_dev`: esquema, permisos, contraintes CHECK, integritat dels registres UC010, seed fiscal i reconciliació dels 85 fitxers sense assentament. Cap `CREATE/DROP/ALTER`, `UPDATE` ni inserció al ledger.
3. Preparar el paquet **operatiu encara no executable** amb les 16 definicions canòniques, una aplicació controlada posterior de les dues correccions `IS NULL`, comprovacions de `DEFINER` de mínims privilegis, binlog, còpia restaurable i instruccions de parada. Comprovar que els fitxers de migració històrics no canvien de hash. No executar `run-migrations.php`.
4. Avaluar la finestra de manteniment real sobre `sif_dev` amb escriptors UC010 aturats, còpia restaurable verificada, persona/actor autoritzat, pla de retorn al servei i autorització **explícita i separada** per al DDL. La instal·lació de triggers no és transaccional; en cas d'error, interrompre, inspeccionar estat i revisar manualment. No experimentar amb interrupcions de DDL sobre DEV.
5. **Només després d'autorització específica**, executar les definicions sobre `sif_dev` per ordre verificat i validar amb `SHOW CREATE TRIGGER`, `information_schema.TRIGGERS` i metadades de `DEFINER`/`ACTION_ORDER`. Les proves funcionals eventuals sobre DEV necessiten autorització independent i un pla de neteja auditable: no és lícit fingir que una transacció amb `ROLLBACK` reverteix DDL.

Aquest pla **no equival** a executar una prova funcional completa MySQL 8 en un entorn aïllat. Cal deixar les proves de trigger amb dades mutades, els escenaris d'interrupció i el runner de fixture com a **no executats/no acreditats**, i acceptar conscientment aquesta limitació abans de qualsevol operació a DEV. No utilitzar `sif_pre` o producció per substituir el laboratori sense un mandat explícit.

## Bloquejos i criteri de sortida

- A **DEV** actualment 0/16 triggers; el recompte 0 amb privilegi `TRIGGER` és evidència d'absència, no prova de la causa ni del moment en què es van ometre.
- Queden pendents les proves funcionals en MySQL8 aïllat perquè no es crearà cap BD addicional. A DEV, només observacions de lectura fins que s'autoritzi un paquet de recuperació controlada. No canviar cap variable global només per fer passar una prova.
- Encara que s'instal·lin correctament els triggers, `SCHEMA_AUDIT` continuarà fallant mentre faltin registres acreditats de les 85 SQL i del seed. Cal resoldre la conciliació dels efectes i el ledger amb un procediment auditable separat. El worker AEAT segueix sense cap bypass.

**Acció d'aquest document:** només planificació i font de veritat per al futur paquet de reparació. **No hi ha cap DDL, cap fix de ledger, cap `root`, cap enviament AEAT ni fusió a `main`.**
