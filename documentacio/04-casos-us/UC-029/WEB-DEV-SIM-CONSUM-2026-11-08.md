# WEB-DEV — Consum aïllat de saldo fictici (08/11/2026)

**Seguiment:** issue #1619. **Branca candidata:** feat/web-dev-session-credit-consume-20261108.
**Decisió:** proposta de QA aïllat, pendent validació d'ús. No altera el NO-GO de l'economia real establert a DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01.

## Problema
PR #1603 permet editar el saldo fictici del formulari, però el checkbox està bloquejat als tres punts del checkout. L'objectiu és poder deduir saldo *de prova*, veure'n el restant i verificar reintents abans de connectar saldos reals.

## Implementació en aquesta branca
- Afegeix un botó independent «Consumir saldo de prova» a WEB-DEV, visible només amb SIF_ENV=development, WEB_DB_NAME=web_dev, WEB_CREDIT_BALANCE_MODE=simulation i el feature flag privat habilitat.
- Requereix una clau de QA introduïda al formulari; no apareix a HTML ni a JavaScript, només a la configuració privada del servidor.
- Backend POST same-origin HTTPS: saldo de sessió PHP, cèntims estrictes, consum parcial o total, reintents idempotents amb UUID, reset explícit i error davant imports superiors al saldo.
- El saldo de prova de la mateixa sessió passa de 35 € a 15 € després de consumir-ne 20 €; si el curs net és 90 €, mostra pendent teòric de 70 €. El saldo real SIF, la matrícula, Redsys i les factures romanen intactes.
- Es manté expressament el bloqueig COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE en JS, enviarInscripcio.php i CourseRegistrationPriceGuard.php. Aquesta eina NO és un checkout ni una compensació econòmica.

## Configuració privada prèvia a WEB-DEV
Definir SIF_ENV=development, WEB_DB_NAME=web_dev, WEB_CREDIT_BALANCE_MODE=simulation, WEB_DEV_CREDIT_SIMULATION_CONSUME_ENABLED=1 i WEB_DEV_CREDIT_SIMULATION_TEST_KEY amb un secret aleatori de com a mínim 24 caràcters. No publicar-lo, commitar-lo o posar-lo al DocumentRoot. La plantilla web/config/dev-credit-simulation-consume.example.ini és només d'exemple.

## Fitxers per a FTP de WEB-DEV (després de revisar i integrar la branca)
- web/app/inc/DevCreditSimulationLedger.php -> htdocs/app/inc/
- web/public/ajax/dev_credit_simulation_consume.php -> htdocs/public/ajax/
- web/app/InscripcioCurs.php -> htdocs/app/
- web/public/js1619773569/mostrarInscripcions.min.js -> htdocs/public/js1619773569/
- web/public/css1619773569/inscripcio.min.css -> htdocs/public/css1619773569/
- web/public/pagina_inscripcions.php -> htdocs/public/
Reconciliar PR #1603 i qualsevol avanç concurrent de main abans de copiar fitxers. No desplegar scripts de test o documents públics.

## Proves (pendents d'execució d'entorn)
- php -n web/tests/dev_credit_simulation_ledger_test.php
- node web/tests/dev_credit_simulation_wiring_test.cjs
- node web/tests/course_credit_preview_test.cjs
- php -l web/app/inc/DevCreditSimulationLedger.php
- php -l web/public/ajax/dev_credit_simulation_consume.php
Cal també un HTTP/HTTPS real amb flag OFF, clau incorrecta, Origin absent, PRE/PROD, imports 0/20/35, sobreconsum, dues pestanyes, reintent d'ACK perdut, reset i caducitat de sessió.

## Límits i següent fase
El consum monetari real *ja existeix* al servei SIF CreditBalanceService::applyCreditByUuidInTransaction i a l'API privada /api/credits/apply.php. Per integrar-lo a inscripcions WEB cal identitat real del titular (issue #1494/PR #1598 DRAFT), identificació de saldo elegible, factura coherent, compensació transaccional amb assignació i cobrar el pendent només amb Redsys TEST. Si es cobreix tot el curs no s'ha d'obrir Redsys de 0 €. Això continua NO-GO i està documentat a #1619.

**Estat verificat 09/11/2026:** PR #1620 i dependència #1603 integrades a `main@a42d6a26946595c253d483a30b194dbd13d0179b` (GitHub MERGED). És únicament integració de codi, flag OFF i sense desplegament WEB-DEV. Proves PHP, HTTP, MySQL, Redsys, SIF i FTP pendents. Issue #1619 continua oberta: consum real WEB→PAY→SIF no implementat.