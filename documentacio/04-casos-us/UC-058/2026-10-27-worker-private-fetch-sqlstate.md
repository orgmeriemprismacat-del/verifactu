# UC-058 — Lectura PDO silenciosa del worker privat (27/10/2026)

**Tipus:** correcció d'implementació i regressió de seguretat. **Propietat:** PR #1331, sense segon consumidor ni escriptor fiscal.

## Defecte real

En mode `PDO::ERRMODE_SILENT`, l'operació `fetch()` pot retornar `false` tant per absència de fila com per error SQL. `PrivatePaymentNotificationWorker::processOne()` retornava `NOT_FOUND` davant qualsevol resultat no-array, amagant un error de lectura com una absència de notificació. L'equivalent del lot `runBatch()` tampoc revisava el SQLSTATE després de `fetchAll()` quan aquest retornava una llista aparentment buida.

## Correcció versionada

- `sif/src/Service/PrivatePaymentNotificationWorker.php`: el SELECT per UUID retorna `NOT_FOUND` només davant `fetch() === false` amb SQLSTATE `00000` o `02000` (o buit/no proporcionat pel driver). Un SQLSTATE d'error provoca `RuntimeException` **abans de composer, claim o SMTP**. Una estructura de resultat no-array inesperada també es rebutja.
- `runBatch()` comprova el SQLSTATE després de `fetchAll()`, i només accepta lot buit quan el driver no declara error.
- `sif/tests/run-uc058-private-read-silent-pdo-no-db.php`: extensió dels casos fake-PDO amb `batch_fetch_sql_error` i `single_fetch_sql_error` (`HY000`), conservant els casos de lot realment buit i UUID inexistent. Aquest runner forma part del gate `run-uc058-implementation-offline.php`.

**Commits exactes:** codi `53111011ecdadc53e5c633fec1ce6afe5fb49490` i regressió `6a19b4f9c700bdfd11bd82bab31abdaad3190490`.
**Blobs revisats:** worker `a3d7fb113f55c9daaacbbe60b63ec2e2fea841c9`; test `3f711c2a089db7be7e45d8e57319b550e072e763`.
**Base main revisada:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`.

## Evidència i portes independents

- **10/10 PASS estructurals** executats mitjançant revisió programàtica dels dos blobs de GitHub i del catàleg del runner. Comproven els dos SQLSTATE, el manteniment del NOT_FOUND legítim i la inclusió del test al gate.
- **No executat en aquest tall:** `php -l`, test PHP fake-PDO ni gate complet de 21 suites sobre un checkout real; **no atribuir-los PASS**. Les 76 comprovacions PHP aïllades anteriors del dossier de tall final són d'un altre subconjunt i no cobreixen aquesta nova regressió.
- **Pendent #1239:** proves MySQL8, concurrència, postcommit, HTTP/HMAC, SMTP de QA DEV i E2E del conjunt UC-002/023/047/058. Les validacions destructives segueixen ajornades.
- **Sense efectes de publicació:** no SMTP, DDL, FTP, dades fiscals reals, activació de flags, retirada del 503/410, merge ni desplegament.

## Estat

La UC-058 té el **codi del perímetre aprovat complet en candidata #1331**, amb aquest defecte tancat al codi i regressió preparada. **No declarar DESENVOLUPAMENT COMPLET del recorregut conjunt a main** abans de la integració revisada exigida per `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`. Desenvolupament, validació, fusió i desplegament són estats separats.
