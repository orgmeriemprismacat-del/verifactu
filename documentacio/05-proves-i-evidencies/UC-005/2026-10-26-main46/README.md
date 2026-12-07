# Evidència UC005 — main46 + deltes propietaris

Data: 26/10/2026, Europe/Madrid. PHP8.4.27 en Docker local, Node/Chromium del workspace. `final-results.json` i `ui-results.json`: 9+9 suites locals, totes exit0. `lint.json`: 9 PHP, 3 JS i diff-check PASS. Els grups i les assertions de diferents runners poden solapar-se.

Main fixat46da43261aa29de0360ac4d99bf7830c6a7c5e6a; fonts anteriors #880 b3ad8d3, #1296 a00494e, #1322 3204963 i #1333 3eb803f. `source-provenance.json` fixa get_included_files del tram SIF amb blobs:78 runtime,72 de main,6 deltes de propietaris. Fonts del nou lot i comparació d'orígens a `changed-sources.json`. Codi als commits contenidors dels respectius fronts; sense merge complet ni paquet desplegable.

Comandes des de la composició:

```sh
php sif/tests/run-uc074-case-source-no-db.php
php sif/tests/run-uc074-case-executor-no-db.php
php sif/tests/run-uc074-typed-reader-no-db.php
php sif/tests/run-uc074-approval-snapshot-no-db.php
php sif/tests/run-uc074-case-workflow-no-db.php
php sif/tests/run-uc074-recipient-proposal-no-db.php
php sif/tests/run-uc074-rectification-snapshot-no-db.php
php sif/tests/run-uc005-confirm-path-no-db.php
php sif/tests/run-uc005-approved-context-no-db.php
node intranet/tests/invoice-fiscal-case.test.cjs
node intranet/tests/invoice-treatment-review.test.cjs
node intranet/tests/invoice-treatment-workflow.test.cjs
node intranet/tests/invoice-treatment-workflow-browser.test.cjs
PHP_BINARY=php python3 intranet/tests/test-invoice-fiscal-case-http.py
PHP_BINARY=php python3 intranet/tests/test-invoice-treatment-workflow-http.py
PHP_BINARY=php python3 intranet/tests/test-invoice-treatment-review-http.py
php intranet/tests/test-invoice-treatment-workflow.php
php intranet/tests/test-invoice-fiscal-case-consumer.php
```

Els logs baseline documenten defectes reproduïts amb codi anterior:31/5 font,35/4 executor,23/3 lector i la proposta comuna desactivada al navegador. La fixture incompleta de main del productor alternatiu es completa amb dades sintètiques coherents perquè el preflight més estricte sigui exercitat; no es relaxa runtime. Les altres fallades intermèdies de preparació local (dependències de scratch absents, versions d'asset antigues i assert transaccional massa restrictiu) no són defectes de producte i s'han corregit abans dels resultats finals.

Serveis/mapper/emissor reals amb persistència modelada en memòria; HTTP/HMAC PHP real només en loopback amb sessió/política/SIF de fixture; navegador real amb transport interceptat. NO EXECUTAT: MySQL/locks/constraints/durabilitat/crash, hosting/identitat real/HMAC TLS entre servidors, PDF final/QR/AEAT/SMTP/banc. TestDatabase::fresh no executat perquè migra/trunca. CI es consulta separadament després de publicar. Cap merge/deploy/FTP/DDL/flags.
