# UC-058 · Errors PDO silenciosos en el ledger central de lliurament (27/10/2026)

**Font de veritat:** implementació en la [candidata conjunta #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), contra `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. `OPEN/DRAFT/NO-GO`; **no** fusionada ni desplegada.

## Defecte verificat i abast

`NotificationOutboxDeliveryService` és el servei central que executa els commits de `claim()`, `cancelPending()` i `complete()`. Els helpers `one()`, `scalar()` i `execute()` no distingien prou els errors silenciosos de PDO:

- Amb `PDO::ERRMODE_SILENT`, un `execute() === false` a una consulta podia interpretar-se com si la fila no existís.
- `fetchColumn() === false` a `SELECT COALESCE(MAX(ATTEMPT_NO),0)+1` podia convertir-se a `0` per cast i generar una numeració d'intent invàlida.
- `INSERT/UPDATE` sense excepció però amb `execute() === false` o `rowCount() !== 1` podien permetre fer `COMMIT` i retornar `CLAIMED`, `CANCELLED`, `SENT` o `FAILED` sense una mutació completa i coherent.

**Implementat al mateix servei, sense segon executor:** els helpers rebutgen `prepare() === false` i `execute() === false`; `scalar()` exigeix enter positiu o cadena d'enters canònica dins el límit del comptador; `execute()` exigeix **exactament una fila** per als cinc `INSERT/UPDATE` actuals. Una excepció dins la transacció invoca el rollback existent i no retorna autorització SMTP.

## Propietat compartida i límits

El servei és compartit per altres casos d'ús, inclòs el gate de decisió docent novell UC-111. **No** s'ha canviat l'ordre de locks `journal → outbox`, el predicat de propietat de cada plantilla, els estats, el transport SMTP, la política de reintents ni cap cobrament, factura o API pública. No s'ha creat cap implementació paral·lela. Si un front compartit modifica el mateix fitxer, cal reconciliar els deltes abans de fusionar.

Això és una correcció defensiva de la regla ja vigent: cap enviament/reintent davant d'un `claim` incert. No constitueix una nova decisió funcional ni una habilitació de SMTP.

## Proves, SHA i límits d'acreditació

- Codi: `sif/src/Service/NotificationOutboxDeliveryService.php` blob `b95eb70875d89238fe28d1b77de1d188096e78c2`, commit `647547b2f812f6550bb9e97cec1fc61f084375db`.
- Regressió versionada: `sif/tests/run-uc058-outbox-pdo-guards-no-db.php` blob `66fb846d15e821d7d5f6d46eacda73dd33e74b8d`, commit `b120a35cb54d0d456e01aa80e21f4f62287faf93`. Exercita directament els helpers reals per reflexió amb PDO sintètic. **Preparada, encara no executada sobre el servei complet del checkout.**
- Gate `sif/tests/run-uc058-implementation-offline.php`: **19 suites preparades, no executades completament**, commit `e2710e794c4a5a2b38d41016cfb66da0a0d3ed36`.
- **PHP 8.4.24 executat, només còpia local reduïda dels tres mètodes exactes:** 21 PASS / 0 FAIL en lectures, comptador i mutacions. Els fragments `one`, `scalar` i `execute` coincideixen caràcter a caràcter amb els blobs GitHub als intervals comparats (FNV1a32 `f6bdf160`, `fd8d908d`, `5783c746`). `php -l` correcte sobre la classe reduïda i el seu harness. **Tres mutacions negatives** (ignorar l'ACK de lectura, ometre el validador de comptador, ometre `rowCount`) provoquen error al harness, i la versió restituïda torna a passar.
- [Evidència tècnica JSON](../../05-proves-i-evidencies/UC-058/2026-10-27-core-outbox-pdo-ack-guards.json).

**Pendent:** executar el test versionat i la totalitat del gate amb el checkout, revisar interacció amb UC-111 i fer MySQL8/concurrència, HTTP, SMTP QA i DEV quan s'autoritzi la fase conjunta [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Sense merge, FTP, DDL, flags ON, pagaments ni AEAT.
