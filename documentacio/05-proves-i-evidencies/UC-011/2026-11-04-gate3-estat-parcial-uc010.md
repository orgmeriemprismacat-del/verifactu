# UC-011 / GATE 3 — Efectes UC-010 ja presents sense ledger

**Data:** 04/11/2026. **Estat: REVIEW_REQUIRED, cap autorització d'aplicar estructura o dades.**

## Evidència aportada per l'operador

El GATE 3 a `sif_dev` ha mostrat:

- La columna generada `sif_version.ACTIVE_UNIQUE_GUARD`: **EXISTEIX**, tipus `tinyint`, `STORED GENERATED`, però **el segon fitxer del prefix figura pendent al ledger**.
- L'índex `uq_sif_version_single_active`: **EXISTEIX**, sense entrada de migració aplicada.
- `chk_sif_version_status_uc010`, `chk_sif_version_activation_status_uc010`, `chk_sif_version_state_singleton_uc010`: **EXISTEIXEN** tot i que les migracions UC-010 originals 2–3 continuen pendents.
- `chk_usoc_lifecycle_operation`: **EXISTEIX**, però encara cal comparar-ne el predicat exacte.
- `usoc_validation_decision.ACTIVE_ID_INSC`, `aeat_submission_attempt.RELEASE_ID` i `usoc_lifecycle_execution.ACTIVE_COURSE_CHANGE_KEY`: **ABSENTS**, coherent amb les migracions pendents.
- Els **vuit controls de compatibilitat de dades** retornats són `0`, inclosos estats UC010, USOC, duplicats, pointer ACTIVE pendent i singleton ID diferent d'1.
- Sis taules afectades de les migracions predecessores figuren `BASE TABLE / InnoDB`.
- La consulta GATE3 #1 (columnes d'entrada inexistents) **no consta explícitament** en el missatge: no la qualificarem com a PASS sense resposta.

Aquestes observacions mostren **efectes físics preexistents amb ledger pendent**, que podrien provenir d'una aplicació parcial o d'un esquema inicial avançat. **No permeten concloure com s'han originat**, ni que el contingut dels CHECKs o de la columna generada sigui canònic. No fer `ALTER TABLE` manual ni marcar les migracions com a aplicades.

## Qualificació del codi

La PR #1515 sobre la base estructural C38/PR #1410 conté `Uc010MigrationSafetyGuard::firstBlockRecoverySql()` i `assertAfterFirstBlockRecovery()`, consumits pel mateix `MigrationRunner`. Revisió del codi: les accions de recuperació verificades són **`ALTER TABLE` additiu o `CREATE TRIGGER` qualifikat** per als fitxers 1–3. Quan la columna, l'índex o el CHECK són presents i coincideixen amb el contracte natiu exactament, el recuperador els reconeix i **no els torna a crear**; el ledger només s'actualitza després del postflight canònic.

**Condició addicional crítica que encara no ha estat comprovada**: `firstBlockRecoveryGovernance()` exigeix que `sif_version`, `sif_version_activation` i `usoc_lifecycle_execution` estiguin **buides**, i que `sif_version_state` tingui exactament una fila `ID=1, ACTIVE_UUID_VERSION IS NULL, LOCK_VERSION=0`. Els vuit zeros GATE3 són comprovacions de validesa/duplicació, **no** d'aquesta absència de dades. Si aquesta condició falla, el recuperador s'ha d'aturar i no s'ha de forçar.

## GATE 4 nou

[GATE4: estat de governança, columna generada, CHECKs, índex i triggers](../../../sif/database/diagnostics/2026_11_04_uc011_gate4_partial_uc010_recovery_readonly.sql).

Cinc consultes SELECT-only amb esquema fix `sif_dev` i sortida agregada/metadades sense dades personals. Validades estàticament: 5/5 sentències SELECT, zero DDL/DML. L'objectiu és verificar les condicions del guard abans de preparar cap pla de recuperació. Encara no s'han executat al servidor.

## Decisió pendent

Si GATE4 #1 mostra un estat inicial no qualificat, cal revisar el contracte amb la governança UC010; **NO cal ni és lícit inventar un UPDATE/DELETE que el deixi artificialment buit**. Si tot és qualificable, encara falta la inspecció física completa del prefix pel runner, els SHA dels originals, l'assaig amb replay/interrupció de MySQL 8.0.40 aïllat, els permisos del compte PHP CLI real, l'aprovació dels efectes d'USOC/UC010/AEAT/UC012 i l'autorització de DEV.

No s'ha tocat cap taula o fila real; els 63.977 claims UC011 encara **no han estat creats**. Les 293 R i 81 A no-SL no estan autoritzades per importar; les 49 atribucions requereixen evidència bancària independent.
