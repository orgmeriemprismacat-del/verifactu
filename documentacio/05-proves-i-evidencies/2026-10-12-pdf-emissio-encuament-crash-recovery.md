# PDF SIF — prova integrada d'emissió, encuament, caiguda i recuperació (12/10/2026)

**Estat:** PROVA IMPLEMENTADA; EXECUCIÓ MYSQL/tFPDF PENDENT. **NO ÉS UN PASS** ni una autorització de desplegament.
**Origen:** petició de comprovar conjuntament #682 (outbox PDF transaccional) i #686 (recuperació immutable després de caiguda).
**Font:** `sif/tests/Integration/FiscalDocumentJobProcessorTest.php::testRealPhpProcessExitsAfterTfpdfPublicationBeforeSqlCommit`.

## Contracte executable

1. `IssueInvoiceTest::serviceFor()->issueInvoice(payload)` emet una factura SIF nova i deixa **un job PDF PENDING directament**, sense passar pel connector específic d'UC-004. Validar 1 factura, 1 registre, 1 `fiscal_queue`, 1 `document_job`, cap `factura_documents`.
2. El procés fill `sif/tests/Support/DocumentCrashAfterPublishWorker.php` reclama el job, renderitza amb tFPDF real, publica el fitxer immutable amb hard link i força `exit(92)` **abans de `registerDocument` i del commit SQL de completitud**.
3. El procés pare valida `PROCESSING` amb `ATTEMPTS=1`, mateix `UUID_JOB`, 0 registres `factura_documents`; comptadors fiscals inalterats; bytes originals contenen `%PDF-`, `/CreationDate`, `%%EOF` i es calcula SHA-256.
4. Es caduca artificialment la lease **només a `sif_test*`**. El segon worker rep un renderer que genera excepció si és invocat. Ha de recuperar l'artefacte físic verificat, **sense re-render**, i completar `COMPLETED` amb `ATTEMPTS=2`, un sol registre READY, mateix path, bytes i SHA-256.
5. Repetir `issueInvoice` amb la clau i el payload idèntics: ha de retornar `idempotency_reused=true`, el mateix `UUID_FACTURA`, número, ordre fiscal i `UUID_JOB`, `document_status=COMPLETED`. Una segona passada del worker retorna `null`. Comptadors finals 1/1/1/1/1 i fitxer immutable idèntic.

La prova incorpora el trajecte complet en un únic test; les proves fragmentades de #682/#686 es conserven.

## Alternativa al hosting només FTP + HTTPS

S'ha afegit **un executor temporal HTTP, separat de la suite**, a `sif/tools/pdf-crash-http-test.php`, que s'ha de copiar manualment a PAY-TEST amb FTP. Implementa el buit entre publicació de bytes i SQL en peticions HTTP successives sense `proc_open`, sense `TestDatabase::fresh()`, sense neteges, amb BD independent `sif_test_pdf_crash`, preflight de només lectura, token privat i recuperació sense re-render. **NO EXECUTAT**, no és un PASS.

Procediment i límits: [prova PDF crash HTTP només FTP](2026-10-12-pdf-crash-http-ftp-test.md).

## Requisits per executar la prova REAL

- Checkout íntegre del commit de la branca, PHP CLI, extensions `pdo_mysql`, `mbstring`, `openssl` i dependències tFPDF/fonts disponibles.
- MySQL LOCAL exclusiu, BD `sif_test` o `sif_test_*`, amb DSN a `127.0.0.1`/`localhost` i `SIF_ENV=test`; **mai `sif_dev`, `sif_pre`, `factures`**.
- El runner `php sif/tests/run-tests.php` adquireix `GET_LOCK` i executa `TestDatabase::fresh()`: migra i **TRUNCA** les taules de la BD de proves. Requereix autorització de destruir exclusivament dades sintètiques.
- `proc_open` disponible; procés fill amb el mateix DSN; directori temporal privat writable; cap crida remota AEAT.

```bash
# Configurar les credencials d'una BD local sif_test* descartable,
# i comprovar el DSN abans de llançar el runner destructiu.
export SIF_ENV=test
php -l sif/tests/Integration/FiscalDocumentJobProcessorTest.php
php -l sif/tests/Support/DocumentCrashAfterPublishWorker.php
php sif/tests/run-tests.php | tee /tmp/sif-pdf-crash-suite.log
# Filtre d'evidència dins del log complet:
grep 'FiscalDocumentJobProcessorTest::testRealPhpProcessExitsAfterTfpdfPublicationBeforeSqlCommit' /tmp/sif-pdf-crash-suite.log
```

**NO-GO:** si es produeix `SKIP`, `FAIL`, error d'infraestructura o manca prova física de bytes/hash. Abans de PRE/PROD cal conservar SHA de commit, versió PHP, DSN anonimitzat, sortida PASS del test + resultat global, les dues comptabilitats de BD i verificació de custòdia/permisos al hosting. La prova local no acredita durabilitat del volum davant tall d'energia ni QR decodificat dins del PDF final.

## Estat de l'entorn disponible en preparar la prova

Verificació local de dependències: PHP 8.4.24 CLI disponible; `pdo_mysql`, `mbstring` i `dom` absents; cap executables `mysql`/`mariadb`/`mysqld` disponibles; no hi ha checkout privat complet ni `sif_test*` connectable en aquest entorn. **No s'ha executat la suite MySQL/tFPDF en aquesta preparació.** No inferir PASS de l'estat de GitHub Actions.
