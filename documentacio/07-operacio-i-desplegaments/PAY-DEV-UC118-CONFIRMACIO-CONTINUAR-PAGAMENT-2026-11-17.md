# PAY-DEV · Comprovant GRUP amb continuació de pagament · 17/11/2026

## Fitxers FTP conjunts
WEB: app/inc/GroupEnrollmentConfirmation.php, public/ajax/mostrar_confirmacio_inscripcio_grup.php, public/pagina_confirmacio_inscripcio_grup.php, public/js1619773569/mostrarConfirmacioInscripcioGrup.js i public/pagina_continuar_pagament_grup.php.
PAY: pujar els cinc miralls físics equivalents de sif/private/checkout-release/, la configuració canònica de sif/config/pay-web-routes.php i el manifest release-manifest.json. Un desplegament parcial deixarà el botó sense ruta o amb un controlador antic.
No hi ha noves DDL, variables d'entorn, credencials, canvis SIF/AEAT ni re-enviament de correus.

## Comprovacions prèvies
Validar PHP -l dels PHP tocats i el nou controlador, així com els tests:
- node web/tests/uc118_group_payment_continuation_contract_test.cjs
- node web/tests/uc118_group_confirmation_hash_contract_test.cjs
- node sif/tests/run-pay-group-confirmation-mirror-no-db.cjs
- node web/tests/uc087_group_confirmation_browser_pure.cjs
- php -n web/tests/uc087_group_confirmation_read_no_db.php
- php sif/tests/run-pay-original-hash-routes-no-db.php

## Proves funcionals a PAY-DEV
1. Obrir un gc2.HASH real existent sense repetir una matrícula: comprovar títol, convocatòria, 3 participants, dates si existeixen i correu emmascarat.
2. Prémer Continua amb el pagament: esperar 303 cap a /pagaments/HASH directe (no #fragment ni ?view), amb el codi d'accés del checkout si està habilitat.
3. Comprovar que el comprovant no declara pagament ni factura confirmats i que el clic no crea intent Redsys, DS_ORDER, F1 o CHARGE.
4. Negatives: GET del POST (405), Origin aliè (403), cookie absent o caducada, view manipulat, matrícula no coherent, clau activa absent o duplicada. Cap de les negatives pot redirigir a PAY.
5. Tornar a obrir gc2 i comprovar noves cookies, separació entre pestanyes, compatibilitat amb el ?view antic quan hi ha cookie, i absència de duplicació d'inscripció.

Estat: implementat en branca, no provat nativament ni desplegat. NO-GO fins a proves PHP/MySQL/HTTP/OTP i verificació FTP conjunta.

## 18/11/2026 · Comprovació dels codis acadèmics

- Provocar una alta de prova **nova** de GRUP escollint la targeta visual `descompte-grup-tel`: el camp acadèmic, el pressupost GET i el `course_code` del consentiment han de ser `TEL`, sense inconsistències de hash ni 409.
- Repetir amb la ruta directa del curs i comprovar que no canvia la semàntica de la sessió ni els participants. Provar també un codi sintètic que contingui guió (`CURS-A`) sense truncament del sufix.
- El comprovant anterior amb `CURS=tel` ha de mostrar codi `TEL` (i títol si hi ha un únic `informacio.TITOL`), però **no** fer cap UPDATE de matrícules, journal, factura ni cua AEAT.
- Comprovar `php -n web/tests/uc118-group-form-transport-no-db.php` i `node web/tests/uc118_group_course_code_case_contract.cjs` juntament amb les proves originals. Cap execució HTTP/FTP queda acreditada per aquest document.

## 18/11/2026 · QA visual que substitueix el primer pas anterior

**SUPERATS** el pas de revisar les sis files acadèmiques i l'exigència de mostrar el codi al rebut. Amb un gc2.HASH existent, comprovar la confirmació amb la mateixa presentació que PACK: títol, text, instruccions de pagament, botó «Vull pagar ara», transferència, contacte i header/footer reals. No han d'aparèixer les dades de curs, any, edició, participants, dates ni correu.
Els passos d'accés de pagament, 303, OTP, no duplicació de matrícula, tokens V1/gc2 i codis canònics segueixen igual. Executar els tests de contracte actualitzats i publicar conjuntament les dues vistes WEB/PAY i el release-manifest.json. Cap nova DDL ni config.
