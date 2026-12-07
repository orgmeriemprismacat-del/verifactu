# DEC-UC014-PAY-RETORN-CURS-CORREU-5MIN-2026-11-19-01 — Avís dels 5 minuts al retorn de pagament de CURS

**Data:** 19/11/2026
**Estat:** ACORDADA expressament per la responsable, després de veure la captura amb l'antic missatge de CURS i demanar aplicar el canvi dels 5 minuts.
**Àmbit:** UC-014, retorn de CURS de PAY, només text de la UI amb cobrament CONFIRMED.

## Regla funcional
- Amb resultat canònic signat CONFIRMED: mantenir «El pagament s’ha registrat correctament», «Hem confirmat el cobrament d’aquest pagament.» i l'avís «Si has escollit un pagament fraccionat, poden quedar imports pendents.»
- Substituir el paràgraf tècnic sobre la factura i l'enviament del correu per «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.».
- L'estimació no és un màxim garantit, ni prova que el correu s'hagi enviat ni que el PDF sigui disponible. No presentar aquests detalls tècnics a la pantalla d'èxit.
- No mostrar l'avís a PENDING, PROCESSING, REVIEW, REJECTED, CANCELLED, errors o sessions caducades. No inferir que tota la matrícula estigui liquidada.

## Precedència i decisions relacionades
**SUPERADA PARCIALMENT** només la línia «Límit documental» de DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01; les restriccions d'autorització i el comportament dels altres estats es mantenen. Extensió de paritat amb DEC-PAY-RETORN-RECEPTOR-CORREU-5MIN-2026-11-17-01 i DEC-PAY-RETORNS-PACK-GRUP-CORREU-5MIN-2026-11-17-01, que inicialment no incloïen CURS.

## Implementació i proves
- Codi canònic web/public/js1619773569/pay-course-return.js i rèplica sif/private/checkout-release/js1619773569/pay-course-return.js.
- Canvi de versió només de l'asset CURS a pay-course-return.js?ver=3 en les pantalles OK i KO, canòniques WEB i còpies privades PAY; GRUP conserva ver=2.
- Actualització SHA-256 de les tres rutes modificades al manifest privat, mantenint la resta d'entrades sense alteracions.
- Regressions actualitzades: web/tests/pay_course_return_frontend_test.cjs, web/tests/pay_course_return_browser_test.py i sif/tests/pay-course-return-private-mirror-no-db.cjs.

**No canvia:** Redsys, callbacks, cobrament, SIF/AEAT, factures, PDFs, SMTP, workers, cues, base de dades, sessions, reintents, seguretat ni dades personals.

**DOCUMENTAT:** decisió i índex canònics.
**IMPLEMENTAT:** codi i proves de contracte en la branca GitHub.
**PROVAT/VERIFICAT:** comprovacions estàtiques de text, paritat dels tres miralls i hashes del manifest; proves natives Node/PHP/Chromium, HTTP, SMTP i E2E pendents.
**DESPLEGAT:** no acreditat; fusionar una PR no equival a publicar-la per FTP al servidor.
