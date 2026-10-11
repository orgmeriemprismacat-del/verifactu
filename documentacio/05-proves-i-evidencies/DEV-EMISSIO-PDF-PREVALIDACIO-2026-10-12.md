# Prevalidació d'emissió i dades del PDF — 2026-10-12

Decisió: DEC-PDF-DEV-2026-10-12-01. Abast: UC-001/004/005/078,
InvoicePayloadValidator, FiscalSnapshotFactory, InvoiceService i render PDF.

La comprovació d'adreces només s'executava a PRE/PROD malgrat que el render
les exigeix en tots els entorns. DEV podia crear un registre immutable que
després no es podia representar com a PDF.

Ara el contracte compartit InvoiceDocumentRequirements exigeix nom, adreça,
CP, població i país del destinatari per a factures completes. F2 manté
l'excepció postal; R5 conserva l'excepció del render històric però continua
exclosa de l'emissió nova. La validació prèvia de nom/NIF no canvia.
Per a l'emissor es comproven identitat i adreça congelades, també la longitud
màxima de 250 bytes i la província opcional. No s'inventen dades en runtime.

InvoiceService comprova la configuració abans de qualsevol reserva de
numeració o escriptura fiscal nova, després de la cerca idempotent. El
snapshot torna a comprovar-la dins la transacció. El replay existent conserva
la identitat congelada i no exigeix la configuració actual de l'emissor.
Els errors 422 identifiquen els camps absents o invàlids.

Fixtures: adreça del destinatari completada al test del validador i al test
de congelació; Fixtures::issuerEnvironment proporciona un emissor sintètic
explícit. La plantilla development.runtime-secrets.example.ini inclou totes
les dades sintètiques de l'emissor. Les fonts comercials DEV han d'aportar
adreça/CP/població/país reals del seu joc de dades sintètiques; no es completa
silenciosament un payload incomplet ni es modifica cap BD del hosting.

Validació local amb PHP 8.4.26:

```
php sif/tests/run-pdf-fiscal-unit.php
42 passed, 0 failed
```

Inclou camps absents, buits, whitespace i tipus invàlids en DEV/TEST/PRE/PROD,
adreça d'emissor absent o massa llarga, rollback sense escriptura ni reserva
de numeració amb PDO simulat, F1/F2 congelades i renderitzades amb motors
PDF/QR sintètics, i regressions de render i validador. No és una prova MySQL
ni un PDF binari generat pel motor real ni una certificació al hosting.

DOCUMENTAT/IMPLEMENTAT/PROVAT localment. DESPLEGAT: no.
