# Reintent del PDF després de publicació i abans del commit

Decisió: DEC-PDF-2026-10-12-01 al registre canònic. Branca observada:
`codex/durable-invoice-pdf`, baseline `61168923b4502aa0d4161b5900f497138e479328`,
amb canvis locals en curs.

`CreationDate` depenia de l'hora i zona del procés. `TfpdfPdfEngine` omet
aquesta metadada volàtil mitjançant `_putinfo` i conserva la resta de
metadades i la data fiscal del contingut congelat. No modifica el vendor
ni relaxa la comprovació estricta de bytes/hash de `PrivateDocumentWriter`.

## Reproducció i resultat

Configurar PHP amb DOM, mbstring, zlib i pdo_mysql, els vendors inclosos,
`SIF_ENV=test`, `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD`, i una BD
local descartable `sif_test*`. Executar:

```text
php -d error_reporting=24575 sif/tests/run-pdf-retry.php
```

El runner comparteix lock i guard amb la suite general. La integració buida
la BD de tests seleccionada. `24575` exclou avisos de deprecació del vendor
QR amb PHP 8.4 sense ocultar errors ni advertiments.

Execució local del 12/10/2026: **23 PASS, 0 FAIL**, PHP 8.4 i MySQL 8.4.0,
BD dedicada `sif_test_pdf_retry` a `127.0.0.1:33318`.

- PDF UTF-8 amb QR real: renderitzacions separades per dos segons, canvi de
  zona horària i instància del motor; bytes i SHA-256 idèntics.
- Renderer fiscal, tFPDF i QR reals: excepció injectada a `PDO::commit`
  després de publicar el PDF i registrar/completar dins la transacció.
  Rollback: cap document registrat i PDF privat conservat.
- Reintent `RETRY` i recuperació de `PROCESSING` caducat: el segon intent
  completa el mateix job amb `storage_reused=true`, un sol document READY,
  bytes, SHA-256 i mtime originals, hashes iguals al document i al job.
  L'estat de mort de procés sense `fail()` es modela explícitament; no és
  una prova de kill físic o tall elèctric.
- Regressions del worker i custòdia, inclòs rebuig de contingut diferent.

## Abast i límits

Determinisme per al mateix snapshot, plantilla i runtime inclòs. Un canvi
de generador/dependències necessita una versió pròpia. PDFs publicats amb
el motor anterior no es reescriuen ni s'accepten automàticament: si els bytes
divergeixen, el guard falla tancat. Recuperar aquests orfes antics necessita
evidència verificable del hash original i un procediment separat.

DOCUMENTAT i IMPLEMENTAT localment; PROVAT/VERIFICAT en aquest abast.
Main, CI, hosting i DESPLEGAT: no acreditats. Sense crides AEAT.
