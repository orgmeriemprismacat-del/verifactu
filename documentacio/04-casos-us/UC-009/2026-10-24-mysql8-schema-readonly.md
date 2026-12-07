# UC-009 — Validació física de l'esquema AEAT sense mutacions (24/10/2026)

**Abast:** únicament la cua, el ledger d'intents, l'ancoratge de les evidències i els registres fiscals requerits pels dos recorreguts `REVIEW` i `UNCERTAIN`. Candidata DRAFT #1297; **cap GO de migració ni d'activació**.

## Fitxer executable a phpMyAdmin

`sif/database/diagnostics/UC009_AEAT_SCHEMA_PREFLIGHT_READ_ONLY.sql`.

Seleccionar manualment l'esquema de prova correcte i executar aquest SQL com a **consultes de només lectura** a phpMyAdmin. Registrar les sortides privadament amb data, nom de l'entorn, esquema i commit; sense dades personals, identificadors d'alumnes ni secrets.

El script fa cinc blocs: identificació de MySQL 8/esquema; presència de quatre taules InnoDB; camps i tipus crítics; claus úniques; i claus foranes. Cada fila retorna `PASS` o `FAIL`. Els camps reflecteixen el bootstrap de la BD i les migracions `2026_10_04_000033`, `2026_10_04_000034`, `2026_10_08_000001` i el `CLAIM_TOKEN` de 2026_09_29. L'únic resultat acceptable és **totes les files PASS**, però això només prova existència i metadades d'esquema, no dades correctes, índex de rendiment, bloquejos o operació real.

**Bloqueig per defecte:** si el SELECT retorna FAIL (per exemple, falta `EVIDENCE_RESPONSE_SHA256` o la FK entre intents i registre fiscal) **no executar cap ALTER ni migració des d'aquest dossier**. Primer confrontar inventari i migracions físiques aplicades, revisar l'error i obtenir autorització de l'entorn. No executar `sif/tests/run-uc009-tests.php` a `sif_dev`, `sif_pre` o `factures`: utilitza `TestDatabase::fresh()`, que pot destruir dades; fer-ho únicament amb fixture efímer dedicat `sif_test*` i preflight previ.

## Per què no hi ha un nou canvi funcional del worker

La inspecció a la candidata ha verificat que ambdós camins de conciliació invoquen `AeatLatestSubmissionAttemptGuard::assertLatest()` i `AeatReconciliationRecordGuard::assertBound()` dins la mateixa transacció abans de mutar la cua. No s'ha identificat en aquesta passada cap defecte funcional nou reproduït que justifiqui canviar el worker, els serveis de reconciliació o duplicar l'orquestració. La prova de capçals/índex/locks real amb dues sessions resta **pendent**.

**Execució del SQL:** NO EXECUTADA en cap base en aquesta passada. Validació local de text estàtica, no contra MySQL real. 503 incondicional a les dues entrades d'Intranet, PROD OFF, sense merge, FTP, DDL, flags ni SOAP. Seguir proves reals a #1309; E2E a #712; #723/#732 i política UC-054 als seus propietaris.
