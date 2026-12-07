# UC-036 — circuit complet local amb MySQL, HTTP i PDF

Continuació expressa «continua amb la implementacio». Mateixes decisions de
formats, PDF immutable, custòdia i accés del dossier anterior. Canvis locals,
encara sense integració o desplegament acreditats.

## Increment

L'endpoint aplica ara `private, no-store`, `no-cache` i `nosniff` abans de qualsevol
resposta, també 401/403/405/413/422/503/500. Una denegació o absència de document
no ha de quedar a la memòria cau. El 405 declara `Allow: POST`.

Dos runners nous, limitats a BD locals `sif_test_uc036*`, prenen el mateix lock
que la suite general abans de reinicialitzar fixtures:

- `run-uc036-documents-mysql.php`: repositoris, worker, leases, reintents,
  recuperació després de crash, immutable snapshot i custòdia històrica.
- `run-uc036-signed-download-mysql-http.php`: emissió real amb job transaccional,
  renderitzador tFPDF i QR, worker, SQL, custòdia i HTTP signat real. Els bytes
  rebuts per HTTP es comparen amb els custodiats i es rasteritzen amb Poppler;
  zbarimg ha de llegir exactament l'URL del snapshot amb QR de 35 mm.
  Cobreix també replay SQL, HMAC alterat, MINIMAL, ID invàlid, CREATED/ARCHIVED,
  hash incorrecte, fitxer absent i fallada real de persistència de l'auditoria
  abans del lliurament. No es crea una altra factura en descarregar.

El workflow UC-036 incorpora MySQL 8.4, PHP 8.4 amb GD, Poppler/zbarimg, aquests
dos runners i la generació/lectura òptica amb els dos motors existents.

## Execució local

Imatges locals `mysql:8.4` i `uc036-php:8.4` (basada en `verifactu-php:8.4`,
amb GD, poppler-utils i zbar-tools). MySQL sense ports publicats i sense xarxa
externa; PHP comparteix només el namespace de xarxa del contenidor MySQL.
BD efímeres `sif_test_uc036_http` i `sif_test_pdf_qr_20261027`. Només dades
sintètiques, claus HMAC generades per al procés fill i fitxers temporals.

| Prova | Resultat |
| --- | --- |
| Integració MySQL de documents | 41 PASS, 0 FAIL |
| Emissió → worker → custòdia → HTTP HMAC → QR òptic | 24 PASS, 0 FAIL |
| Generació tFPDF i Dompdf: F1, R1 diferències, R1 substitució i 100 línies | 8/8 PASS |
| Lectura òptica independent dels vuit PDF finals | 8/8 PASS |
| Regressió HTTP prèvia a SQL | 6 PASS, 0 FAIL |
| Regressió servei/custòdia SQLite | 31 PASS, 0 FAIL |

[Evidències i hashes dels fonts](../../05-proves-i-evidencies/UC-036/2026-10-27-local/).
Les 144 comprovacions del primer increment continuen documentades separadament;
no es presenten totes com a reexecutades en aquesta continuació.

La primera generació va fallar per GD absent a la imatge local; afegida la
dependència a la imatge de proves i al job CI, els vuit variants passen. La
biblioteca QR de tercers emet avisos de deprecació float→int a PHP 8.4; no s'han
silenciat ni s'ha modificat la biblioteca. No impedeixen generar ni verificar
òpticament els PDF; queden com a deute de compatibilitat de la dependència.

## Reproducció

Amb PHP 8.4, pdo_mysql, mbstring, DOM, GD, Poppler, zbarimg i MySQL 8.4 locals:

1. Crear una BD sintètica exclusiva `sif_test_uc036_local`, configurar `SIF_ENV=test`
   i `SIF_DB_DSN/USER/PASSWORD` només per a aquesta BD a 127.0.0.1.
2. Executar `php sif/tests/run-uc036-documents-mysql.php`.
3. Executar `php sif/tests/run-uc036-signed-download-mysql-http.php`.
4. Per als dos motors, utilitzar una altra BD `sif_test_pdf_qr_<digits>` i executar
   `php sif/tests/run-pdf-worker-e2e.php <directori-privat-nou>`.
5. Executar `php sif/scripts/verify-custodied-pdf-qr.php <directori>/manifest.json`.

Els runners MySQL reinicialitzen les dades de la seva fixture. No apuntar-los a
BD amb dades que cal conservar. Els logs òptics són de documents locals, no de
fitxers procedents del hosting. CI està preparat, però encara no executat a GitHub.

## Estat

Implementació i proves locals del circuit aprovades pels resultats anteriors.
SUPERADA la manca de prova local MySQL/HTTP/HMAC/òptica del dossier anterior.
No se'n dedueix validació del hosting, integració a main, FTP, flags, autorització
fiscal ni desplegament. No s'envia cap registre a AEAT, cap correu ni cap pagament.
