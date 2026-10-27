# UC081 · Evidència local del 27/10/2026

Base: `159745089`, branca `fix/uc081-opening-replay-audit-20261027`.
[Contracte i auditoria](../../../04-casos-us/UC-081/README.md).
Hashes dels fitxers provats a `source-manifest.json`.

| Execució | Resultat | Evidència |
| --- | --- | --- |
| Control negatiu: servei/repositori de HEAD inicial, tests nous | 37 PASS / 4 FAIL, exit 1 esperat | `negative-control.log` |
| PHP 8.4.27, sintaxi dels 3 fitxers PHP modificats | 3 PASS | `php-contracts-recovery.log` |
| Contractes atòmics de font | 20/20 PASS | `php-contracts-recovery.log` |
| Claus byte-exactes amb dobles PDO | 11/11 PASS | `php-contracts-recovery.log` |
| Recuperació amb classes reals i PDO simulat | 41/41 PASS | `php-contracts-recovery.log` |
| Panell, Node 24.19.0 amb DOM/HTTP simulats | 57/57 PASS | `panel-mutations.log` |
| Conjunt ampli `run-uc008-lifecycle.php`, MySQL 8.4.13 | 160 PASS / 1 FAIL, exit 1 | `mysql-lifecycle-final.log` |
| Rebut atòmic (22) i concurrència (3), MySQL 8.4.13 | 25/25 PASS | `mysql-atomic-concurrency.log` |
| Bateria AEAT amb servei/repositori originals | 0 PASS / 1 FAIL, exit 1 | `baseline-battery.log` |

Els 41 escenaris de recuperació també passen dins del conjunt MySQL ampli.
Els 25 inclouen tres repeticions de mètodes de concurrència del conjunt ampli;
no s'han de sumar com a casos diferents. El control negatiu inicial usa PHP
8.4.24 extret localment; les comprovacions finals i MySQL usen la imatge local
`verifactu-php:8.4`, PHP 8.4.27, ID
`sha256:8edcd39082e743ffa52e0c44b33d878e7ece2f522f3e839e00e0cd411ac070a6`.

## Fallades i correcció durant la verificació

`mysql-lifecycle.log` conserva la primera execució: 159 PASS / 2 FAIL.
La nova comprovació OPEN llegia el snapshot antic del journal després de perdre
un INSERT concurrent. S'ha corregit amb una lectura current `FOR UPDATE` quan
`requireExisting=true`; la prova existent d'obertura concurrent i la seva
repetició final passen. Aquesta primera execució no és el resultat final.

L'única fallada final és
`FiscalLifecycleCoverageTest::testBatteryRejected`: espera `SENT` i obté
`DEAD_LETTER`. S'ha reproduït amb els dos fitxers productius del HEAD inicial
en el mateix MySQL aïllat, abans d'atribuir-la a una regressió del canvi.
No es modifica aquí el contracte del worker AEAT ni s'oculta el resultat vermell.

## Reproducció

Amb PHP amb `pdo_mysql` i un MySQL **local, aïllat i sintètic** configurat com
`SIF_ENV=test`, `SIF_DB_DSN=mysql:host=127.0.0.1;dbname=sif_test_uc081;charset=utf8mb4`
i el seu usuari de proves:

```sh
php sif/tests/run-uc008-lifecycle.php
php sif/tests/run-uc008-atomic-command.php
php sif/tests/run-uc008-atomic-contracts.php
php sif/tests/run-uc008-action-key-exactness.php
php sif/tests/run-uc081-recovery-no-db.php
node sif/tests/run-uc008-panel-mutations.cjs
```

La sessió ha executat els 22 mètodes d'`IncidentAtomicCommandTest` i els tres
d'`IncidentConcurrencyTest` amb un runner temporal que carrega el mateix
bootstrap i descobreix els mètodes públics `test*`; les classes i assertions
són les del repositori. El runner públic atòmic també exigeix un lock de suite.
No s'han executat suites simultànies contra la mateixa BD.

Les migracions del projecte només s'han aplicat al contenidor MySQL efímer
propi. Sense accés a dades reals, activació de flags al hosting, transport AEAT,
SMTP, FTP, validació DEV/PRE/PROD, CI remot o desplegament.
