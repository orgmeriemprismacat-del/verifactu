> **Increment de replay immutable:** el repositori de runs compara també abast, entorn, versió, inventari i descriptors/hores de finalització congelats amb el pla; el mateix INPUT_HASH amb SUMMARY_JSON alterat és conflicte. L'ordre de claus JSON no és semàntic. Prova PDO simulada afegida; execució encara pendent.\n\n# UC-082 — Captures transaccionals i finalització verificable (20/10/2026)

**Estat:** modificacions publicades en la branca propietària #992; NO INTEGRAT A MAIN / NO-GO GLOBAL. Font: main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54 i #992@10faabfb7f7b1ceba3eec88c7a118fe99959545e.

## Regla i recorregut
- `LegacyReconciliationSnapshotCapture`: només DEV/PRE amb parell SIF/WEB físic reconegut, dues sessions diferents, verificació de les quatre taules InnoDB mitjançant INFORMATION_SCHEMA abans de començar cap transacció READ ONLY/REPEATABLE READ. Taula absent, motor desconegut, motor MyISAM, lectura fallida o permisos insuficients => error; no emet un manifest d'abast complet.
- Les dues càpsules independents enregistren `captured_at` i `read_finished_at` dins dels bytes lligats al SHA-256. `LegacyReconciliationBatchPlan` valida el final contra l'inici i el transporta a `summary.source_evidence.*.read_finished_at`, només quan l'export inclou aquest marcador.
- `LegacyReconciliationBatchService::revalidate`: les dues captures posteriors han de començar estrictament després del més tardà dels dos finals de la captura anterior, quan existeixen aquests marcadors. L'inventari històric sense marcador no es modifica i manté el criteri antic només per diagnòstic.
- **No implica atomicitat entre hosts ni autenticació de les dades externes.** `COMPLETED` vol dir inventari, no conciliació. No crea CHARGE, REFUND, factura, AEAT, reparació WEB ni resolució de sentinella UC-081/UC-053.

## Dependències de les altres branques
- #1027 és propietària de `LegacyReconciliationEconomicCoverageGate`: ha de rebutjar proofs que no comencin després dels **dos finals** de captura i inventaris sense final; no copiar aquí.
- #918 aporta lector/inspector UC-053; #926 aporta RunIdentity; ambdues PR continuen separades. DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01 encara és una decisió versionada només a #1027, no integrada en main.
- Aquest dossier complementa 07-connector-economic-a-uuid-run-2026-10-18.md sense invalidar-ne les proves històriques. SUPERADA PER aquest increment únicament la descripció de la captura sense control de motor i la comparació de recheck basada sempre en l'inici de la lectura.

## Proves
Afegides regressions a `sif/tests/run-uc082-batch-no-db.php`: preflight vàlid InnoDB, MyISAM SIF, taula absent, MyISAM WEB, persistència de final de lectura, dates normalitzades invàlides, recheck encavalcat i superposició entre hosts. Aquestes són proves **PDO simulades**; no substitueixen INFORMATION_SCHEMA/MySQL/InnoDB físic. Execució PHP local i CI del nou SHA pendent d'evidència; MySQL real, dues sessions, permisos, HTTP, DEV/PRE i E2E: **NO EXECUTAT**.

**Sense merge, DDL, FTP, activació de flags, cron, desplegament ni proves ajornades d'entorn.**

## Precisió de commit — 21/10/2026

El marcador `read_finished_at` és capturat **només després** del `commit()` reeixit de cadascuna de les dues transaccions de lectura. Si el commit falla, no es retorna cap càpsula ni es publica un final aparent; el camí d'error executa rollback quan PDO encara és en transacció. La prova de contracte PDO simulat inclou un commit WEB fallit (expectativa: excepció i cap transacció oberta). És un control del codi en branca, no una garantia E2E entre hosts. 

## Enduriment de la persistència del recheck — 21/10/2026

El repositori `LegacyReconciliationRunRepository::linkRevalidation` torna a validar l'autorització tècnica i, dins dels bloquejos transaccionals dels dos runs, compara `captured_at` de les dues captures noves amb el màxim entre els dos finals previs (amb fallback diagnòstic històric quan no hi ha marcador). Es corregeix el bypass possible si una invocació directa superava la comprovació antiga per font mentre solapava l'altra. Regressió amb PDO simulat afegida a `run-uc082-batch-no-db.php`; no equival a MySQL/concurrència real.
