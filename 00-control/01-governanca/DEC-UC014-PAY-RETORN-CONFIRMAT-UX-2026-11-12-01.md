# DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01 — Confirmació de pagament clara a PAY

- **Estat de la decisió:** ACORDADA.
- **Data d’aprovació:** 2026-11-12.
- **Aprovació:** la responsable del projecte, que després de revisar la proposta de restaurar un missatge comprensible i prudent a la pantalla de cobrament, confirma «fem-ho».
- **Àmbit:** UC-014 (compra de curs), retorn PAY CURS, projecció de lectura del SIF. Sense canvis fiscals ni monetaris.
- **Decisions relacionades:** `DEC-UC014-UC107-RESTORE-PRISMA-SHELL-DIRECT-HASH-2026-11-09-01` (estil PrisMa i separació de confirmacions) i `DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01` (correus separats del cobrament).

## Problema i criteri aprovat

A `/respostaOkPagamentAutomatic.php?view=...`, l'estat canònic `CONFIRMED` es presentava a l'alumne com «Cobrament d’aquest intent confirmat» i explicava el funcionament intern del SIF. És veritat tècnica, però no és una confirmació comercial clara. Recuperem el sentit del text original («El pagament s'ha registrat correctament») sense recuperar la suposició de correu ja enviat ni exposar l'adreça de correu a la URL.

Només amb resposta signada de la ruta SIF `/api/redsys/course-status.php`, validada pel servidor PAY i vinculada a DS_ORDER/IDPAG amb sessió i selector opac, es pot mostrar:
- **Títol:** «El pagament s’ha registrat correctament».
- **Text:** «Hem confirmat el cobrament d’aquest pagament».
- **Advertiment:** «Si has escollit un pagament fraccionat, poden quedar imports pendents».
- **Límit documental:** «La factura i el correu de confirmació es gestionen per separat. Aquesta pantalla no acredita que el PDF estigui disponible ni que el correu s’hagi enviat».

La pantalla pot ser de retorn OK o KO: l'estat del banc per navegació no substitueix la verificació signada del SIF. Mostrar icona visual d'èxit únicament si el mateix servei confirma `CONFIRMED`; amagar l'enllaç redundant a Secretaria en aquest estat i recuperar-lo si l'estat posterior és no disponible. Mai confondre un cobrament d'una fracció amb el total de matrícula liquidat. La comprovació de `document_status` continua en `NOT_CHECKED`; no fer consultes noves, no inventar estats de PDF/correus, no mostrar PII.

En `PENDING`, `PROCESSING`, `REJECTED`, `REVIEW`, `CANCELLED` o errors de lectura es conserva el text prudent, la possibilitat de reconsulta, la protecció anti-repagament i el mateix nombre límit de reintents. No hi ha cap POST monetari ni efecte de negoci des d'aquesta pàgina.

**Alternativa descartada:** mostrar «tot el curs pagat», «factura disponible» o «correu enviat» quan el lector només confirma la transacció actual.

## Implementació i traçabilitat

- `web/public/js1619773569/pay-course-return.js`: projecció visual condicionada només per estat existent, sense canviar l'API.
- `web/public/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css` i `...Ko...`: indicador de confirmació i jerarquia del text.
- `web/public/respostaOkPagamentAutomatic.php` i `...Ko...`: invalidació de memòria cau amb versió d'assets.
- `web/tests/pay_course_return_frontend_test.cjs` i `web/tests/pay_course_return_browser_test.py`: regressions de text, estats, recàrrega i no duplicació de cobrament.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT en branca. Comprovació local 12/11/2026: `node --check` sobre `pay-course-return.js` i **68 comprovacions sintètiques amb Node VM**, totes correctes, sobre una còpia de contingut verificada amb el blob Git SHA `c06a2339c39d3dd4bd4cfa2b1cab816a8b428a4f`; sense xarxa, banc ni SIF real. El petit harness de smoke és local, no equival a executar les suites oficials versionades. Les suites completes Node/Chromium, MySQL, SIF real i HTTP/FTP del hosting tenen estat separat: no es donen per aprovades sense executar-les. `main` no significa desplegament a PAY-DEV. No calen DDL, flags nous, ni cap activació Redsys/AEAT/PDF/SMTP.

**Validació en DEV després de publicar:** descarregar de nou el JS i CSS sense memòria cau, retornar a una referència confirmada de la mateixa sessió i comprovar la pantalla; comprovar amb casos pendents, de revisió i d'error que no apareix la marca d'èxit ni s'intenta un segon cobrament. La pàgina requereix la cookie de sessió original, no es pot verificar completament només copiant el paràmetre `view` en un altre navegador.
