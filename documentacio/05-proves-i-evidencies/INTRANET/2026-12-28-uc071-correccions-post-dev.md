# UC071 · Canvi de curs 9.17 després de la prova de DEV

28/12/2026 · AL-010 i AL-011 · PARCIAL

La [prova autenticada de 9.16](2026-12-28-uc071-smoke-dev-browser.md) va arribar a la revisió amb imports orientatius i va deixar bloquejada la confirmació. Aquest document no acredita que DEV serveixi 9.17.

## Canvis

- El modal utilitza el títol del marc de Canvi-de-curs-v9. En tornar o recuperar una sol·licitud restaura «Canvi de curs». Es conserven el shell, els selectors i els colors de Generar factures.
- El resum econòmic demana `student_consultation_summary` amb matrícula i DNI contrastats. La consulta signada `uc071_consultation_direct_charge` accepta una sola matrícula de DEV, usa el mateix lector SIF de cobraments directes i exigeix ACL vigent de Consulta alumne i projecció FULL. El lot anterior conserva el seu resolutor. La consulta d’atribució continua exigint les quatre formes, amb verificació de procedència. Un error no acredita absència de diners.
- L’esborrany de correu, la consulta de gestions de pagament i la comprovació prèvia de WEB utilitzen ConnexioWeb de lectura. El correu conserva Template.php i la comprovació exacta de matrícula i DNI. No s’envia cap missatge en previsualitzar.
- La tarifa de gestió es basa en les hores WEB d’origen i el paràmetre vigent despeses-gestio d’INTRANET. Es comproven tant la clau original com l’equivalent enter quan els decimals són zero. S’accepta un import amb coma i fins a dos decimals. Absència, ambigüitat o import invàlid impedeixen continuar amb despeses.
- L’històric original es complementa amb els orígens de la cadena completada i verificada per IntranetCourseChangeFeeHistory. La consulta comprova de nou DNI i estat. No s’envien els identificadors d’enllaç al navegador. Si manca el diari o la vinculació històrica, s’indica la limitació.
- La confirmació conserva el perfil exclusiu COURSE_CHANGE_INTRA. Es distingeixen les comprovacions de configuració, connexió i permisos, taules InnoDB i mode estricte. No hi ha credencial alternativa ni canvis de flags, permisos, esquema, fiscalitat o titularitat.

## QA local

Han passat `node --check intranet/public/js/alumnes-canvi-curs.js`, `node intranet/tests/course-change-v9-read-review.cjs`, `node intranet/tests/course-change-v9-partition.cjs` i `node sif/tests/course-change-notice-release-no-db.cjs`. Inclou el controlador amb DOM aïllat, canvi de títol, tarifa absent, casos de càlcul, comprovacions estàtiques del contracte i les 17 empremtes del paquet de correu. Entorn sense executable PHP. No s’ha executat el servidor, SQL, SMTP ni cap procés amb efectes externs.

## Repetició pendent a DEV

1. Comprovar que el canal SIF admet la nova acció i que la intranet i les plantilles privades corresponen a la mateixa revisió. Repetir la selecció de curs i convocatòria amb pagament nul, parcial i total, import igual, major i menor. Contrastar la matrícula amb i sense factura, despeses de 30 hores, historial i correus.
2. En cas d’error, contrastar les entrades privades INTRA_UC071_ECONOMICS, DIRECT i METHODS amb la referència de PAY si existeix. PREVIEW_MAIL diferencia contacte, camps i plantilla. HISTORY identifica problemes en verificar la cadena.
3. Per a INTRA_UC071_CONFIRM, revisar en ordre la qualificació transitòria, el perfil dedicat i la sessió autoritzada de web_dev. ENROLLMENT_STORAGE, CHANGE_JOURNAL, REQUEST_JOURNAL i CANCELLATION_JOURNAL identifiquen respectivament inscripcions, intra_course_change_2007, intra_course_change_request_2007 i intra_course_cancellation_2008. WRITER_SQL_MODE indica la comprovació de mode estricte. No s’ha determinat quin requisit va fallar en 9.16.
4. Abans del tancament cal acreditar en un cas DEV autoritzat els efectes acadèmics, Moodle, PAY, SIF, devolucions V5 quan pertoqui, correus i recuperació sense duplicats. No hi ha desplegament ni verificació de la nova versió a DEV, PRE o PROD en aquesta intervenció.
