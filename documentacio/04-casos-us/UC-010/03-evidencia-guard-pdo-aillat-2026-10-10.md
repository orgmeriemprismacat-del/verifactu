# UC-010 · Evidència executable del guard de migracions amb PDO simulat

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


**Data:** 2026-10-10 · **Estat:** VALIDAT LOCALMENT (només test unitari aïllat) / MYSQL 8 PENDENT / PRODUCCIÓ NO AUTORITZADA.

## Fitxers i procedència exacta

- Guard real comprovat: `sif/src/Database/Uc010MigrationSafetyGuard.php`, Git blob SHA `3e15b1125905c841c95fe57bc4716005ab5c06af`.
- Suite de 20 proves: `sif/tests/Unit/Uc010MigrationSafetyGuardTest.php`, blob `7c80aacb82848b4298aa55f07f658fd1099be64c`.
- Runner independent: `sif/tests/run-uc010-guard-unit.php`, blob `662abe1024b40b19971837b4cec3af1f9c3ea419`.
- Test incorporat al runner selectiu `sif/tests/run-uc010-tests.php`; workflow `.github/workflows/uc010-sif-checks.yml` executa primer el runner aïllat amb PHP 8.4.
- Validació de correspondència: `git hash-object` del guard i dels dos fitxers de test locals va coincidir amb el SHA dels Git blobs candidats, abans de crear aquest paquet a la PR.

## Execució real registrada

Entorn d'execució: PHP **8.4.24 CLI**, extensió `PDO` disponible; sense extensió `pdo_mysql` ni servidor MySQL. No hi ha cap connexió remota ni dades persistides. La prova usa subclasses de `PDO`/`PDOStatement` amb respostes SELECT predeterminades. Comanda portable:

```bash
php -l sif/src/Database/Uc010MigrationSafetyGuard.php
php -l sif/tests/Unit/Uc010MigrationSafetyGuardTest.php
php -l sif/tests/run-uc010-guard-unit.php
php sif/tests/run-uc010-guard-unit.php
```

Resultat observat en l'execució local del 10/10/2026: **20 PASS / 0 FAIL**. Sintaxi PHP dels tres fitxers: sense errors.

| Prova | Resultat observat |
|---|---|
| Trigger absent abans de 000001 | PASS |
| Detectar trigger existent després de DDL parcial 000001 | PASS |
| Detectar índex únic ja creat abans de 000002 | PASS |
| Rebutjar UUID activats duplicats a 000002 | PASS |
| Rebutjar estats històrics incompatibles a 000003 | PASS |
| Rebutjar aprovació històrica incompleta a 000003 | PASS |
| Rebutjar trigger amb cos ja migrat a 000009 | PASS |
| Rebutjar lock=0 amb journal no buit a 000011 | PASS |
| Acceptar lock=0 coherent i journal buit a 000011 | PASS |
| Rebutjar trigger de pointer creat sense ledger a 000004 | PASS |
| Rebutjar trigger de state machine creat sense ledger a 000005 | PASS |
| Exigir trigger de versió anterior a 000006 | PASS |
| Rebutjar trigger d'INSERT parcialment creat a 000006 | PASS |
| Rebutjar trigger d'horari amb NOW(6) ja actualitzat a 000007 | PASS |
| Acceptar absència de ledger de seeds abans de 000008 | PASS |
| Rebutjar ledger de seeds creat però no registrat a 000008 | PASS |
| Acceptar trigger antic sense LOCK_VERSION a 000009 | PASS |
| Rebutjar trigger de cadena creat sense ledger a 000010 | PASS |
| Rebutjar trigger d'auditoria creat sense ledger a 000012 | PASS |
| Rebutjar pointer de singleton inconsistent a 000011 | PASS |

Actualització incremental del 10/10/2026: s'ha identificat el cas omès a la migració `000008` (`CREATE TABLE IF NOT EXISTS`); el guard falla si `sif_seed_migration` existeix sense que la migració s'hagi registrat. Dos casos PDO simulats nous executats localment, 20/20. Aquesta validació no implica execució sobre MySQL.

La suite també comprova que **totes les consultes que ha fet el guard són SELECT** i que no queden consultes esperades sense executar.

## Límits i gates pendents

Aquesta prova verifica decisions i errors retornats pel guard exacte contra dobles de PDO, **no** que els resultats de `information_schema`, triggers, `GET_LOCK` i DDL real de MySQL 8 coincideixin amb el model simulat. No s'ha provat el `MigrationRunner` complet, ni l'actualització real de declaracions, ni l'atomicitat (que no està garantida), ni el backup/restore UC-85.

Abans de tancar i fusionar [PR #320](https://github.com/orgmeriemprismacat-del/verifactu/pull/320), exigir: PHP lint de tots els fitxers, suite de BD aïllada, upgrade històric/clean, interrupcions 000003/000011, concurrència de migradors, demostració de restauració i E2E UC-010. Els errors d'Actions amb 0 runner/0 steps no són evidència de regressió ni de superació de proves.

Enllaçat amb el [protocol de recuperació ja fusionat a main](02-gate-migracions-i-recuperacio-2026-10-09.md). **Cap desplegament ni activació de producció**.
