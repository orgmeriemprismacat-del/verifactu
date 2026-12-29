# DEC-UC107-MISSATGE-DUPLICAT-2026-12-29-01 · Missatge clar de matrícula duplicada

**ACORDADA**, 29/12/2026, per Meriem: si hi ha una matrícula duplicada, mostrar l'avís explícit; implementar i integrar a main en mode transitori, sense activar cap flag.

Complementa DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01 i DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01. En el POST ordinari CURS, només el conflicte exacte UC107_EXISTING_ACTIVE_ENROLLMENT classificat com a CURS_ACADEMIC_CONFLICT i HTTP 409 mostra «Ja estàs inscrit/a en aquest curs i edició. Si necessites modificar la teva inscripció o tens dubtes, contacta amb Secretaria.» Substitueix només el text de l'avís ordinari; no el predicat ni el modal UC020b. Es descarta tractar qualsevol 409 com a duplicat o mostrar codi/referència al modal. El codi de màquina del header es conserva per compatibilitat amb el client; la referència queda al log. Fallback del modal només amb el cos fix literal i 409 sense header de codi. Caps altres errors, incloent neteja de lock, col·lisió documental, COMMIT incert o pendent de revisió, s'assimilen al duplicat.

No es restaura el GET anònim, no es retorna identitat, ID, pagament ni resguard, no es modifica l'autorització, replay, mutex, criteri acadèmic, fiscalitat, SMTP ni dades. Persisteix el risc de privacitat i revisió antiabús ja documentat a DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01. No s'autoritza cap activació, publicació PRE/PROD ni desplegament.

**Traçabilitat:** web/app/inc/Uc107CourseFailureDiagnostic.php; web/public/js1619773569/mostrarInscripcions.min.js; web/public/pagina_inscripcions.php (versió JS); proves web/tests/uc107_course_failure_diagnostic_test.php i web/tests/uc107_duplicate_enrollment_alert_contract.test.cjs.

**DOCUMENTAT / IMPLEMENTAT:** candidat amb fusió sol·licitada. **PROVAT:** node --check del JS i contracte Node de duplicat PASS local. PHP CLI no disponible: regressió PHP preparada, no executada. HTTP/MySQL/Chromium DEV i CI no verificats; no desplegat. GO de codi; no certificació operativa. Transferir només els tres fitxers runtime WEB, verificar el modal amb el duplicat existent i que no hi hagi nous efectes.
