# UC-002 — Porta executable d'acceptació del desenvolupament

**Data:** 23/10/2026. **Branca:** #1218 (candidata integrada), encara DRAFT i NO-GO. No es modifica #903, main, flags o rutes econòmiques.

La nova ordre `php sif/tests/run-uc002-acceptance-gate.php --offline` executa de manera seqüencial **12 suites reals**: guards d'ACK i origen, CHARGE històric, DATA PAG, replay, àlies, projecció WEB i recuperació CLI, compositor PAY, CLI PAY, release checker i preflight estàtic compost. Atura l'execució a la primera fallada, distingeix una suite absent o no segura i informa `NO_GO_TEST_FAILURE`. Quan totes passen retorna `OFFLINE_PASS_MYSQL_PENDING`: **mai GO**.

`--mysql-test` és un mode separat i **destructiu**. Exigeix `SIF_ENV=test`, `UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS=1`, extensions `pdo_mysql`, `mbstring` i `openssl`, DSN explícit `mysql:host=localhost|127.0.0.1;dbname=sif_test*` i primers 12 tests offline superats. Només llavors executa `run-uc002-reconciled-receipts-mysql.php`, que pot aplicar migracions i `TRUNCATE` a la BD sintètica local. **No s'ha executat** aquest mode en aquest entorn; no s'han modificat BD ni dades de l'usuari. Encara que passés, l'estat seria `MYSQL_FIXTURES_PASS_HTTP_PENDING`, no un permís de desplegament.

`--list` mostra els 12 runners i informa que les proves MySQL són destructives. `run-uc002-acceptance-gate-selftest.php` prova en un entorn temporal i amb processos PHP sintètics el llistat, el bloqueig del mode MySQL sense autorització, arguments invàlids, l'agregació de 12 suites superades i l'aturada a la 5a fallada. Aquests **no són tests funcionals de pagament**.

**Evidència disponible:** el runner `run-uc002-acceptance-gate.php`, blob `be1f6df8b93bcb8e2a30137c32779c0f6a438d28`, supera `php -l` natiu. La versió inicial del self-test `875bae836e385a4f69819410fbc66a1a490cb2a8` ha superat **3/3 PHP 8.4.24 natius**; posteriorment s'ha ampliat a cinc casos (blob `28878f7b0485d32f61d894f45f16776a357d6783`), **ampliació publicada però sense execució nativa del nou blob**. El runner `--offline` sobre un checkout local sense les 12 dependències ha retornat un NO-GO explícit, no una prova funcional completa.

Per certificar la implementació cal executar el runner sobre un checkout complet i després el mode MySQL en fixture local aïllada, més HTTP HMAC/CSRF/ACL, navegació i COMMIT/ACK amb fallades reals. **No retirar cap 503/410, no passar PR a ready ni merge a main abans de l'acceptació.**
