# Auditoria BD SIF: migracions, contractes i entorns — 10/10/2026

**Actualització 10/10/2026:** els noms físics que abans constaven pendents han estat confirmats documentalment: PAY `sif_dev`/`sif_test`/`sif_pre`/`factures`, WEB `web_dev`/`web_pre`/`gestio`, INTRANET `intra_dev`/`intra_pre`/`intranet_prisma`. Això NO confirma desplegament ni estructura real a MySQL. Per a la inspecció sense SSH, usar el [procediment read-only](../../documentacio/05-bases-de-dades/PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md). Les referències històriques de sota a “nom a verificar” corresponen a l'estat anterior.


> **Integració documental selectiva de #454 (10/10/2026):** aquesta auditoria descriu els commits històrics indicats, no un nou contrast MySQL de DEV/TEST/PRE/PROD. El DDL/CSV/script diagnòstic de #454 encara no estan fusionats; no s'han aplicat migracions ni creat taules.

**Repositori:** orgmeriemprismacat-del/verifactu  
**Base auditada:** main (fotografia inicial c116aef9fba62df4930751ff416fb797c61c34a1; revalidació posterior 46bfb9103b9fb612661e2c2668cb64c63507ea98)  
**Estat:** INCOMPLET / NO-GO per executar totes les migracions a DEV/TEST/PRE/PROD.  
**Abast:** lectura estàtica del repositori; NO s'ha accedit a MySQL remot, NO s'han creat taules en cap entorn, NO s'ha executat DDL/DML.

## 1. Inventari versionat

- 56 fitxers SQL a sif/database/migrations/.
- Un seed SQL separat i una plantilla SQL de privilegis; no equivalen a migracions de l'esquema.
- 87 noms diferents de taules declarats en CREATE TABLE (comptatge estàtic; inclou taules superposades entre migracions).
- sif_schema_migration és una taula addicional creada dinàmicament pel MigrationRunner; no entra en el recompte anterior.
- Les taules course_change_event, reconciliation_run i reconciliation_item són declarades més d'un cop. CREATE TABLE IF NOT EXISTS no certifica compatibilitat entre definicions.
- El MigrationRunner registra fitxer + hash SHA-256 després d'executar cada SQL. DDL MySQL pot fer commit implícit; una fallada a mig fitxer pot deixar esquema parcial sense registre.
- El preflight actual comprova presència de taules i columnes i ledger, però no garanteix contractualment tots els índexs, FKs, CHECKs, triggers, dades d'upgrade ni privilegis reals.

## 2. Bloquejos detectats

### DB-01 · Canvi de curs (bloquejant)
La migració 2026_09_15_000003_add_functional_audit_control.sql crea course_change_event(UUID_CHANGE), però 2026_10_04_000035_add_course_change_orchestration.sql necessita course_change_event(UUID_EVENT) com a clau referenciada. A BD buida això provoca error MySQL 3734 reportat i reproduït a PR #391. Cal resoldre el contracte de taula antiga/nova abans de bootstrap. PR #391 conté migració prèvia conservadora que reanomena l'antiga (no converteix les dades). PR #217 introdueix altres migracions econòmiques, pendents. NO modificar el SQL històric registrat.

### DB-02 · UC-010, governança i integritat (bloquejant)
PR #320, en esborrany, incorpora 12 migracions addicionals: immutabilitat, normalització de declaracions, singleton, activacions, triggers i ledger de seeds. Alguns passos fan DROP/CREATE TRIGGER, UPDATE i ALTER amb comportament DDL no transaccional. Executar solament després de preflight i restauració validada d'un snapshot representatiu. No són encara a main.

### DB-03 · Conciliació TPV (bloquejant)
2026_09_15_000003_add_functional_audit_control.sql i 2026_10_04_000035_add_tpv_reconciliation_ledger.sql declaren reconciliation_run i reconciliation_item amb diferències de tipus, longituds, nul·labilitat i índexs. Cal una única compatibilitat efectiva i proves d'upgrade, sense substituir migracions aplicades.

### DB-04 · UC-111 journal de secretaria (dependent de PR)
PR #364 afegeix novice_secretary_decision_journal; PR #390 hi amplia hashes i índexs (stacked). No desplegar-les independents dels serveis i dels gates del mateix flux, ni comptar-les com a taules disponibles a main.

### DB-05 · Conjunt de proves i preparació
PR #399 documenta 1.694 PASS / 31 FAIL a la suite completa MySQL sintètica en una composició amb PR #391 i les reparacions PHP. Després d'una repetició específica, resten 30 fallades obertes. Aquesta dada NO equival a una validació completa de main, de PRE, de MySQL 8.4 ni del desplegament.

### DB-06 · Estat aplicat desconegut
El repositori no acredita el llistat real de taules, columnes, FKs, triggers, hashes i permisos a sif_dev, sif_test, sif_pre ni a la BD SIF de producció. Sense inventari read-only d'aquestes instàncies, l'estat és NO VERIFICAT, no “faltant” ni “aplicat”.

## 3. Topologia / destins per a la preparació

| Entorn | Endpoint PAY | BD fiscal destí | Altres sistemes implicats |
| --- | --- | --- | --- |
| DEV | pay-dev.prisma.cat | sif_dev | web-dev.prisma.cat; intranet-pre.prisma.cat amb rol DEV |
| TEST | pay-test.prisma.cat | sif_test | proves destructives exclusivament en BD de test aïllada |
| PRE | pay-pre.prisma.cat | sif_pre | web-pre.prisma.cat; intranet-pre.prisma.cat amb rol PRE |
| PROD | pay.prisma.cat | BD fiscal productiva (nom a verificar al servidor) | prisma.cat; intranet productiva |

La BD SIF és diferenciada de les BD legacy web i intranet. NO replicar indiscriminadament les taules fiscals a les BD legacy. Inventariar per separat els esquemes web/intranet i les modificacions necessàries per als seus adaptadors. L'endpoint SIF i les credencials es resolen al servidor.

## 4. Com obtenir l'estat REAL sense modificar dades

Per cada PAY amb configuració privada i usuari MySQL de lectura, executar **des del servidor de l'entorn** amb la topologia física comprovada:

    # PAY-DEV pla: a htdocs/
    php scripts/inventory-schema-readonly.php

    # PAY amb estructura imbricada: a <arrel-entorn>/
    php sif/scripts/inventory-schema-readonly.php

No crear un directori htdocs/sif ni canviar el DocumentRoot de PAY-DEV: el desplegament real utilitza htdocs/public i htdocs/scripts, database, src i config com a germanes. Per les consultes read-only equivalents a phpMyAdmin, veure sif/database/diagnostics/2026_10_10_readonly_mysql8_inventory.sql. El pla de correccions per cas consta a 00-control/06-desplegaments/pla-solucio-problemes-bd-2026-10-10.md.

L'script només fa consultes SELECT a DATABASE(), VERSION(), information_schema i al ledger, i compara contra els SQL de la versió desplegada. Cal SIF_ENV i SIF_DB_DSN explícits. Els destins permesos per defecte són development=sif_dev, test=sif_test i preproduction=sif_pre. A producció s'ha d'establir SIF_SCHEMA_EXPECTED_DATABASE amb el nom REAL, obtingut de la configuració segura; no s'infereix.

Resultat: JSON amb migracions pendents, hashes canviats, entrades desconegudes del ledger, taules absents, columnes potencialment absents i CREATE TABLE solapats. L'estat inventory_ok NO certifica integritat de FK/índexs/triggers ni autoritza execució DDL.

Repetir-lo per cada entorn i conservar: commit desplegat, resultat, versió MySQL, data, identitat de l'entorn, matriu de diferències i revisió de permisos **sense incloure credencials ni dades personals**.

Consultes read-only complementàries (per a un administrador i només després de confirmar el destí):

    SELECT DATABASE(), @@hostname, @@port, VERSION();
    SELECT TABLE_NAME FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME;
    SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
      FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
      ORDER BY TABLE_NAME, ORDINAL_POSITION;
    SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME
      FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
      ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
    SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
      FROM information_schema.KEY_COLUMN_USAGE
      WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL;
    SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION
      FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE();

Consultar el ledger només si la taula existeix: SELECT MIGRATION_FILE, SHA256, APPLIED_AT FROM sif_schema_migration ORDER BY APPLIED_AT, MIGRATION_FILE.

## 5. Lots petits, sense barrejar responsabilitats

1. **DB-01A:** revisar PR #391, fixar nom/hash de la migració prèvia i determinar compatibilitat amb #217.
2. **DB-01B:** provar bootstrap complet des de zero i dos upgrades representatius MySQL 8, incloent interrupció a mig DDL.
3. **DB-02A:** comparar els dos contractes de reconciliation_run, índexs i NULL.
4. **DB-02B:** comparar els dos contractes de reconciliation_item, índexs i NULL; preparar correcció additiva a PR separada.
5. **DB-03A:** revisar individualment les 12 migracions UC-010 de #320 i el gate d'upgrade.
6. **DB-03B:** provar DDL/trigger failure i recuperació UC-010 en BD efímera; conservar logs.
7. **DB-04A:** inventari read-only DEV, TEST i PRE; verificar nom real, ledger i esquema.
8. **DB-04B:** inventari read-only PROD sense DDL ni dades de negoci.
9. **DB-05A:** inventari de columnes requerides pels adaptadors legacy WEB i intranet, separant propietaris de taula.
10. **DB-05B:** ordenar migracions dependents de PR #217, #364, #390 i d'altres UC obertes, sense merge prematur.
11. **DB-06A:** verificar rols runtime (sense DDL) i migrator (DDL només a BD autoritzada), backups i restauració real.
12. **DB-06B:** aplicar només migracions aprovades a DEV → TEST → PRE amb un commit immutable i evidències per entorn; decidir GO/NO-GO per PROD separadament.

## 6. Gate de desplegament

**NO-GO mentre el canvi de curs, la governança UC-010 i la conciliació dels contractes duplicats continuïn sense gate i proves.** També cal tenir registre complet de migracions i hash, permisos reals, integritat estructural, proves MySQL verdes, còpia/restauració verificada i aprovació explícita de release. A producció l'script existent run-migrations.php bloqueja SIF_ENV=production: preservar aquesta protecció fins que existeixi un procediment de producció revisat i supervisat.

**No executat:** cap ALTER/CREATE/DROP sobre BD real, cap reset, cap seed, cap merge a main, cap activació funcional.
