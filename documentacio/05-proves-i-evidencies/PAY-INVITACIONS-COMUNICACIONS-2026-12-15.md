# Invitacions PAY per a comunicacions acadèmiques — 15/12/2026

Candidat tècnic de CUR-010, coordinat amb #2192, #2194 i #2195. Reutilitza el generador existent CoursePaymentContinuationLink i el lector OTP d'enllaços històrics #2173, sense un segon format ni un segon generador. CURS conserva /pagament/; PACK i GRUP utilitzen /pagaments/. El resguard i l'alumne comparteixen el mateix enllaç.

HistoricalPaymentAccess::issueEnrollmentInvitation és un servei PHP intern, no una ruta HTTP ni una autorització autònoma. L'invocador ha d'acreditar l'esdeveniment vigent i els imports confirmats; el servei contrasta la projecció WEB, l'edició activa, la inscripció i el contacte actual amb els mecanismes existents. L'OTP es torna a verificar quan s'obre l'enllaç. No equival a autorització de pagament ni validació fiscal independent.

Limitat a DEV/PRE i als gates existents de recuperació/OTP, revocació i cutover. No s'activen flags. PROD no habilitat. Pendent validar casos especials (inclòs USOC), el contracte del propietari econòmic i la crida autenticada Intranet→PAY.

Evidència: PHP 8.4.24, lint del generador exacte GitHub blob fa0617a6b80703127b855124c2255060cd6e61b2 i 7 comprovacions PASS: rutes de les tres famílies, HMAC/desxifrat amb clau sintètica i compatibilitat de la ruta per defecte. AcademicPaymentInvitationTest.php preparat, no executat; falta la prova conjunta amb BD/OTP real i PHP 8.5. No s'han generat enllaços reals, enviat correus, alterat dades ni desplegat.

Sense DDL, nova cua o canvi de criteri fiscal. L'inventari global CUR-010 es coordina a #2195; aquest servei candidat no canvia l'estat operatiu de la funcionalitat.


## Conciliació 15/12: elegibilitat i postcommit
El servei privat issueEnrollmentInvitation refusa transaccions actives de WEB/SIF (no executar des del writer acadèmic), manté el filtre d'alumnes amb un dels flags originals d'avís pendent=1 de #2192 i reutilitza la restricció del generador de continuació CURS per descompte USOC no validat. S'han ampliat les fixtures, no executades encara. Les 7 comprovacions del generador de la revisió anterior no acrediten aquestes proves. No s'ha publicat endpoint HMAC: cal que el propietari del gestor acrediti l'event vigent i els imports autoritzats, no només una operació o import aportats al JSON. L'API autenticada existent d'economia UC42 és una consulta, no aquesta autorització. No crear rol d'usuari, bypass, journal ni autoritat paral·lela. Sense flags ni desplegament.
