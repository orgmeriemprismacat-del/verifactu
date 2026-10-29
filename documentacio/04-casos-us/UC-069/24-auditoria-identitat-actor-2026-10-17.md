# UC-069 · Integritat de l'actor que confirma el snapshot fiscal

**17/10/2026 · Implementat en candidata #1067 DRAFT, no a main, NO-GO.** Durant l'auditoria del callback atòmic s'ha comprovat que el rol i l'identificador de l'actor només rebutjaven controls ASCII C0/DEL; una cadena amb Unicode de format ocult `U+200B`, `U+202E` o `U+FEFF` podia superar aquest primer filtre. Això podia fer visualment ambigua l'atribució d'una confirmació encara que el token HMAC autentiqués el missatge. No consta cap evidència d'explotació.

## Delta executable propietari

A `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php` s'exigeix **UTF-8 vàlid** i s'impedeix `\\p{Cf}` tant al `actorId` com al `actorRole`, mantenint la validació preexistent de longitud, controls C0/DEL i comes al rol. La comprovació es fa **abans** de qualsevol escriptura fiscal, auditoria o creació de factura. Commit `4d4e64d5af51ca63662ce8cd4fc0e02da37783de`, blob nou `fccfa294df1a73667da7873f5b6bebe1958afe4a`.

El runner canònic `sif/tests/run-uc069-confirmation-no-db.php` afegeix un grup amb set negatives: identificador d'actor amb U+200B/U+202E/U+FEFF/byte UTF-8 invàlid i rol amb U+200B/U+202E/UTF-8 invàlid. Per a totes exigeix **403**, sense inventar permisos ni modificar la petjada fiscal. Commit `984da5963d9ba11030efea0d142f74b5ed526b24`, blob `54f657a53f1db4d717d454f000309bb40efe4c2e`. El runner preveu ara **21 grups**, però **no s'ha executat sobre aquest HEAD**, i no es declara 21/21 PASS fins a disposar del log real.

## Propietat i límits

Aquesta correcció afecta només la confirmació de l'operador UC004 dins de #1067; no canvia la capa HMAC/CSRF, cap rol de negoci ni la política fiscal internacional. La prova amb sessió real, transacció MySQL8, idempotència/replay i factures/PDF/AEAT continua pendent d'entorn. Les sis rutes UC004 INTRANET continuen bloquejades amb **HTTP 503 incondicional**. No s'ha fet merge, desplegament, DDL, modificacions de dades, activació de flags ni crides als serveis externs.
