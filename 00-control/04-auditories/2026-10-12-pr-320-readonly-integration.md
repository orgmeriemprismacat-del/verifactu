# UC-010: lot de guards purs de #320

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «arregla-les per integrar-les o tancar-es».
Base a8ba02899e9001de33640d4f7cffb906793beca5; font #320 head f1b978bd0cd9de753800f0741a51f26a22a2193c. S'integren només cinc fitxers exactes: dos components SELECT-only, dos tests amb fixtures PDO i runner sense connexió. Cap MigrationRunner, DDL, config o versionservice substituït. Els cinc paths eren absents de main.

## Evidència
PHP 8.3.6 CLI sense php.ini, PDO carregat del mateix paquet: 5 lint PASS, run-uc010-guard-unit.php 29 PASS / 0 FAIL / exit 0. Git blobs locals coincidien amb font GitHub. Els dos tests invoquen els guards reals; els doubles PDO proporcionen només metadades. Es verifiquen casos d'esquema/server UUID, ledger desconegut/hash, DDL parcial, estat singleton/pointer/locks i primer pendent. No MySQL real ni migració.

## Procedència
- sif/tests/run-uc010-guard-unit.php: e4423068e929eba117a32cb4e33e3b5dfd8e2120, exacte.
- sif/src/Database/Uc010MigrationSafetyGuard.php: 3e15b1125905c841c95fe57bc4716005ab5c06af, exacte.
- sif/tests/Unit/Uc010MigrationSafetyGuardTest.php: 7c80aacb82848b4298aa55f07f658fd1099be64c, exacte.
- sif/src/Database/Uc010MigrationReadinessInspector.php: 5809595667c8f098bdde4b0167a65e2240dfb57e, exacte.
- sif/tests/Unit/Uc010MigrationReadinessInspectorTest.php: 32ba586012e51aa9303fecfed18883ecf04ff5da, exacte.

## Abast pendent
#320 continua activa per la resta del lot complet: 12 migracions, governança/versionservice/manifests, config i reconciliació MigrationRunner. No es connecten aquests guards al migrador actual en aquest lot. NO-GO d'activació/deploy/DDL; escriptors aturats i verificació física amb MySQL encara exigits. No es declara UC-010 completa.
