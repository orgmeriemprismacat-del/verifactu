# PR #686 — Evidència d'execució local de custòdia immutable (2026-10-12)

**Àmbit:** regressió de publicació i relectura física de documents immutables.  
**Comanda reproduïble:** `php sif/tests/run-immutable-pdf-custody-offline.php`.  
**Runtime d'execució:** PHP CLI 8.4.24, Linux/POSIX.  
**Resultat executat:** **12 PASS, 0 SKIP, 0 FAIL**.  
**Seguretat:** només directori temporal sintètic, sense PDO/MySQL, sense crides AEAT, sense dades fiscals reals, sense migracions ni TRUNCATE.

## Verificació de procedència dels fitxers

Les còpies de fonts utilitzades per a les comprovacions locals s'han contrastat bit a bit amb SHA de blob Git:

| Fitxer | SHA de blob verificat | PHP -l |
|---|---|---|
| `sif/src/Contract/DocumentStorageWriterInterface.php` | `5d53464cfcae727a206ca43d3c9108b96418e17e` | PASS |
| `sif/src/Exception/SifException.php` (dependència) | `666b776e462322f5112b52908a178e9a026cc979` | PASS |
| `sif/src/Service/PrivateDocumentWriter.php` | `a9f70c6dddeac8a7e0541936f9f83c9aabf2b6ff` | PASS |
| `sif/tests/Support/DocumentCrashAfterPublishWorker.php` | `b73bb8764e830045159ac427fb5a2ce0f1cf7f23` | PASS |
| `sif/tests/run-immutable-pdf-custody-offline.php` | `0c78d3900611b1c6adf511fa7241c6247903108a` | PASS |

Aquestes proves de sintaxi són **PHP CLI real** (no sols anàlisi textual). Les fonts del worker SQL i repositori van passar una comprovació estàtica de delimitadors en aquesta revisió; **encara manca executar `php -l` d'aquests fitxers amb un checkout íntegre**.

## Transcript resumit d'execució del runner

```text
[PASS] missing target returns null
[PASS] first publication is immutable
[PASS] read back exact bytes and SHA-256
[PASS] same bytes reuse immutable key
[PASS] different contents cannot overwrite original
[PASS] traversal path forbidden
[PASS] private file mode 0600
[PASS] private directory mode 0700
[PASS] reject symlinked parent on read
[PASS] reject symlinked parent on write
[PASS] reject symlinked target
[PASS] original bytes remain unchanged after rejected operations
RESULT: 12 passed, 0 skipped, 0 failed
```

El runner comprovat és byte a byte el mateix que s'ha incorporat a la PR; la dependència del writer també s'ha comparat amb el SHA Git. Els permisos són els d'un fitxer temporal **en aquest Linux**, no acrediten ACL/umask/FTP del hosting.

## Gates encara pendents

- **NO EXECUTAT:** test integrat `FiscalDocumentJobProcessorTest::testRealPhpProcessExitsAfterTfpdfPublicationBeforeSqlCommit` amb dependències tFPDF reals i MySQL `sif_test*`; el procés de prova existeix a la PR però l'entorn de verificació no disposa de `pdo_mysql`, `mbstring`, `DOM` ni MySQL. Cap `sif_test` local disponible.
- **NO EXECUTAT:** integració de l'últim intent exhaurit, prova de concurrència del worker, suite MySQL completa i validació de QR final.
- **NO ACREDITAT:** modes i ACL efectius a PAY DEV/PRE ni persistència real del sistema de fitxers del hosting.
- **CI NO FIABLE:** GitHub Actions mostrava jobs fallits sense passos (`steps=[]`) i descàrrega de logs sense blob (`BlobNotFound`). Aquest estat no és un resultat de proves PASS ni acredita que el runner s'hagi executat.

**Estat:** codi de la PR #686 + tests de custòdia OFFLINE **PROVATS** en local. Recuperació worker tFPDF/MySQL **NO VERIFICADA**. **NO-GO PRE/PROD** i sense fusió de #686 a `main`.
