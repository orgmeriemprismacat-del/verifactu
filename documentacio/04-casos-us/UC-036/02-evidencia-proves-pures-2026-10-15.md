# UC-036 · Evidència d'execució del 15/10/2026

**Abast real:** la prova de validació de `document_id` és pura; no toca BD, storage fiscal, AEAT ni secrets. L'execució s'ha fet en PHP 8.4.24 CLI GNU/Linux sobre una **reconstrucció local dels tres fitxers exactes** recuperats de GitHub, perquè no hi havia checkout Git autenticat del repositori privat a l'entorn d'execució. Els Git blob SHA de les còpies han coincidit amb GitHub.

## Fonts i control d'identitat

| Fitxer | SHA blob contrastat |
|---|---|
| `sif/src/Exception/SifException.php` (main, intacte) | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Service/DocumentDownloadId.php` (branca) | `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` |
| `sif/tests/run-uc036-document-id-pure.php` (branca) | `9b593b38a2f146ca382f9f67c8782bafaf218e32` |
| `sif/public/api/documents/download.php` (branca, revisió estàtica) | `28ef88fc0ff648fad4cba81313bc8a8727fa869a` |

## Comandaments executats

```sh
php -l sif/src/Service/DocumentDownloadId.php
php -l sif/tests/run-uc036-document-id-pure.php
php sif/tests/run-uc036-document-id-pure.php
git hash-object sif/src/Exception/SifException.php
git hash-object sif/src/Service/DocumentDownloadId.php
git hash-object sif/tests/run-uc036-document-id-pure.php
```

*Els paths de prova anteriors són relatius al subdirectori de reconstrucció local.*

**Sortida obtinguda:**

```text
No syntax errors detected in sif/src/Service/DocumentDownloadId.php
No syntax errors detected in sif/tests/run-uc036-document-id-pure.php
27 passed, 0 failed
```

Cobertura de 27 assercions: enter i cadena canònica 1 i 2147483647, absència, 0, negatius, overflow, zeros inicials, text extra, espais, notació científica, floats, booleans, arrays/objectes, dígits Unicode i tres descodificacions JSON malformades.

## Revisions estàtiques addicionals (NO són execució PHP)

Consulta del fitxer actual de la branca per comprovar 7 invariants de wiring. **7/7 PASS estàtic:** endpoint crida el parser, no queda coerció anterior, PSR-4 localitza la nova classe, parser rebutja amb 422, worker PDF filtra tipus PDF, `InvoiceService` encua PDF, script pur només CLI.

## Proves pendents / NO EXECUTAT

- `php -l` de l'endpoint PHP complet i smoke HTTP directe sobre el checkout de la branca: **NO EXECUTAT** (checkout complet no disponible).
- Suite completa `sif/tests/run-tests.php` i suites MySQL: **NO EXECUTAT**, poden reinicialitzar `sif_test`; cap connexió a BD proporcionada.
- Integració real HMAC, antireplay, policy FULL, PDF private store, denegació amb auditoria, dades d'empresa/grup i rectificativa: **NO EXECUTAT**.
- Lector òptic independent del PDF final en DEV/PRE, binaris/cron/FTP i SMTP: **NO EXECUTAT**. Les evidències d'altres PR amb data anterior no són evidència nova d'aquest canvi.

**Conclusió de la prova:** correcció del defecte d'entrada validada com a unitat pura; cap afirmació de completitud E2E ni de desplegament de UC-036.
