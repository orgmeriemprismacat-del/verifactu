# UC-058 — Lectures privades i ajornament del document fiscal: errors PDO silenciosos

**Tall:** 27/10/2026. Candidata conjunta [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), sense merge a `main`. És un increment acotat al worker privat existent, no un segon consumidor.

## Defecte i correcció implementada

A `PrivatePaymentNotificationWorker::runBatch()`, `execute()` i `fetchAll()` no es comprovaven. Amb `PDO::ERRMODE_SILENT`, un error en seleccionar `notification_outbox` es podia interpretar com una llista buida o generar un `foreach` invàlid, en lloc de fallar inequívocament. `processOne()` feia un `SELECT` sense comprovar-ne l'ACK i podia tornar `NOT_FOUND` quan l'operació SQL havia fallat.

A més, el ramal `WAIT_DOCUMENT` ignorava el resultat de l'`UPDATE NEXT_ATTEMPT_AT` i podia afirmar que s'havia ajornat una notificació malgrat un error SQL.

**Canvis:**
- `runBatch()`: comprovar `PDOStatement`, `execute()===true` i `fetchAll()` de tipus array; una consulta fallida llança excepció, no retorna `[]`.
- `processOne()`: comprovar `PDOStatement` i `execute()===true` abans de `fetch()`. `NOT_FOUND` queda reservat al `SELECT` confirmat sense fila.
- `WAIT_DOCUMENT`: rebutjar `prepare()/execute()` fallits o `rowCount() !== 1` en el `UPDATE` d'ajornament; una transició concurrent de `PENDING` no es confon amb un ajornament confirmat. No hi ha cap `claim()`, `complete()` ni SMTP en aquesta branca.
- No canvia el catàleg de plantilles, les fonts immutables, la numeració fiscal, les transaccions de pagament ni els estats de `SENDING/SENT`.

## Regressions i límits verificats

`sif/tests/run-uc058-private-read-silent-pdo-no-db.php` és un test **nou** per executar en un checkout complet. Conté 12 comprovacions: error `prepare/execute/fetchAll` de lot (3), `prepare/execute` de consulta individual (2), lots buits i UUID inexistents legítims (2), UUID invàlid abans de SQL (1), i ajornament PDF amb `prepare/execute` fallits, `rowCount=0` i cas positiu (4). Les dependències de compositor, claim i transport SMTP s'aïllen amb dobles de prova; no hi ha xarxa ni BD real.

**Execució local acotada:** PHP 8.4.24: **8/8** comprovacions del fragment de mètodes d'entrada reproduïts en una classe local reduïda, més **4/4** del fragment `WAIT_DOCUMENT` amb dobles PDO/compositor/transport. No són execucions de l'arxiu complet del worker ni del runner nou; no publicar-les com a `12/12 PASS` del gate oficial. El nou runner inclou les mateixes situacions per a la font real quan es disposi d'un checkout.

**Gate preparat:** `php sif/tests/run-uc058-implementation-offline.php` conté ara **18 suites**. Sense execució conjunta del checkout complet. MySQL8, locks, HTTP, SMTP QA, Redsys, E2E i DEV continuen ajornats a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). **OPEN/DRAFT/NO-GO** per integrar, FTP, DDL i flags ON. Cap canvi a `main`.
