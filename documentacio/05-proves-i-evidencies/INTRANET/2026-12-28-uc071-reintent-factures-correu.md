# UC071 · Reintent, factures i correu de Canvi de curs (28/12/2026)

Àmbit: AL-010 i AL-011. Contrast del V9 i el context original, sense canviar el shell comú, la fiscalitat ni els propietaris.

- Reintent de la consulta després d'una resposta invàlida/no disponible o catàleg/context incomplets. Reobre la mateixa matrícula i, si escau, el mateix expedient FAC044. Només lectura.
- Tarifa WEB: etiquetes originals per als codis 1, 2 i 4–8. Els desconeguts es mantenen com a codi; no se'n recalcula el preu històric.
- PDF: mostra l'acció només per a identificadors positius vàlids de documents exclusius. Utilitza el proxy UC080 existent amb el context UC042, DNI, matrícula, CSRF, same-origin i revalidació del servidor. No lliura una resposta obsoleta ni un MIME diferent de PDF. No amplia ACL ni flags.
- Manifest UC071 de correu privat: reconciliació de tres SHA-256 amb els fitxers canònics actuals (Preview, SMTP i MailSMTPComvive). L'assemblatge de 17 fitxers no sobreescriu lliuraments existents; no s'ha desplegat.
- Curs d'origen que és una jornada: la lectura i el càlcul estan disponibles, l'execució continua bloquejada. El camí original d'execució consulta curs; no s'ha ampliat l'autorització al propietari de jornades sense prova de l'àmbit econòmic i acadèmic.

## Evidència local
- node --check dels dos JS: PASS.
- node intranet/tests/course-change-v9-read-review.cjs: PASS (context, previsualització, reintent, controls PDF exclusiu, contracte/CSRF, MIME i resposta obsoleta; fixtures sense xarxa).
- node intranet/tests/course-change-v9-partition.cjs: PASS (particions, despeses, ajustos, fiscalitat orientativa i reserva).
- node sif/tests/course-change-notice-release-no-db.cjs: PASS (17 empremtes i no sobreescriptura).

## Pendent
QA visual en navegador i operació HTTP/MySQL DEV amb WEB, PAY, SIF, Moodle i SMTP reals; proves PHP no executades (runtime PHP no disponible localment). Cap flag, desplegament, migració o canvi en un altre apartat. NO GO operatiu fins a verificar els propietaris i els efectes.
