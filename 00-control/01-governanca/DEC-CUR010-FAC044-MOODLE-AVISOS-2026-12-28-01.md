# DEC-CUR010-FAC044-MOODLE-AVISOS-2026-12-28-01 · Revisió de final a final de CUR-010

- Data: 28/12/2026.
- Aprovació: Meriem demana comprovar tot el circuit (incloent FAC044, Moodle i avisos), corregir els bloquejos i integrar a main, mode transitori, cap flag activat.
- Abast: CUR-010, AL-012 i FAC-044; complementa DEC-CUR010-FAC044-FI-CIRCUIT-2026-12-28-01. Mateixos propietaris PAY/INTRA, arrel i ACL, sense augmentar cobertura fiscal ni permisos.
- Estat: implementació de codi i contractes locals provats; hosting, desplegament i proves físiques NV.

## Correccions

1. INTRA normalitza la llista de claus d'ACK d'alumnes abans de segellar els avisos a PAY i en relectura. L'ordre de matrícula no és l'ordre lexicogràfic del hash; abans podia bloquejar tots els enviaments per discrepància del segell. No s'elimina la comparació exacta i es rebutgen duplicats, falta de dependència i canvi de destinatari.
2. En un comunicat d'anul·lació, el telèfon i cognom absents no són prova econòmica; el tutor sense correu personal conserva el corporatiu acreditat. Si el perfil de l'operador no porta nom o departament, s'utilitza el nom del compte de Secretaria configurat i la signatura de Secretaria (el journal manté l'actor real). No s'inventen adreces ni s'altera l'activació/avís ordinari; no es rebaixa el control de destinatari o document. Identitats congelades i contingut comparat amb el segell.
3. SMTP QA: resoldre el destinatari amb el mateix MailConfig de DEV (inclòs fallback FastCGI); configurar, crear i verificar localment el missatge i el transport abans del claim durable; només després d'aquest es fa SMTP. Si l'acceptació positiva s'ha produït i falla el rebut PAY, es consulta el mateix outbox i, si escau, es repeteix exclusivament l'ACK del mateix intent. Mai tornar a enviar un intent SENDING/UNKNOWN, mai destinatari natural en DEV. QA no equival a acceptació natural. No activar transport ni altres flags.
4. Moodle: consultar ambdós campus i descartar ambigüitat manual abans de la primera baixa; rellegir identitats dins transacció, comprovar cada execució, establir absència efectiva de les files d'inscripció manual i rol de curs, acreditar commit i considerar també la revocació de rol sense fila manual. Fallada/rebut desconegut no és ABSENT. La recuperació verifica l'absència sense repetir efectes indeguts. Mateix àmbit de curs i usuari del servei original; no relaxar la protecció d'altres accessos vigents.
5. FAC044: enllaç de la reserva històrica completa del fill CUR010 a «Anul·lació de curs» només amb traça UC006 verificada, decisió històrica REVIEW íntegra, cap retenció/split/settlement, comunicació individual suprimida i request de l'arrel durable. Mateix expedient, lots, saldo, ACL i nota d'origen; no nou retorn ni nova assignació. Relectura nativa de l'expedient etiquetat accepta exactament aquesta evidència, amb digest canònic independent de l'ordre JSON. No reetiquetar retrospectivament els expedients ja enllaçats per altres operacions.

## Proves i límits

- Lint PHP WASM de 11 fitxers runtime i 2 suites noves.
- cur010-end-to-end-boundaries-no-db.php: 16 comprovacions (3 alumnes, 1 tutor sense correu personal, equivalència PAY/INTRA, dependències negatives, signatura, transport preclaim i dues connexions Moodle fake PDO, inclòs rollback i idempotència).
- cur010-historical-fac044-linked-display-no-db.php: 3 comprovacions de reserva històrica completa, relectura amb ordre JSON diferent i denegació sense l'evidència original.
- 21 suites PHP de regressió CUR010 (incloent 68 checks del segell d'avisos/ACK i commit d'edició, contracte de baixa, activació i invitacions PACK/GRUP) i cur010-workspace-regression.cjs PASS local. Les proves de transport no obren connexió ni envien correus. Les proves fake PDO no són qualificació d'esquema MySQL.
- Cap DDL, cron, trigger, secret, pin ni canvi d'ACL/flags. No s'ha executat l'anul·lació de LOGO ni consultat/escrit DEV físic. Evidència insuficient real, falta de permisos, SMTP incert o pèrdua de lease mantenen revisió; no certificar l'acceptació natural a DEV.

## Desplegament

PAY primer: sif/src/Service/{PendingRefundCases,NativeCourseCancellationReservation,CourseCancellationNoticeOutbox}.php.
INTRA després: intranet/app/{CourseCancellationNoticeHandoff,CourseStatusCommunicationPlanner,Cur010ActivationNoticeSnapshot,Cur010CommandDiagnostics,Cur010IntranetBatchOwner,MailConfig,MailSMTPComvive,UsocMoodleCourseWithdrawal}.php.
Conservar també els fitxers desplegables de la decisió prèvia si encara no s'han transferit. Cap migració. Recuperar la referència original b9d3ae7f38c3b72f84b67bac139e87a6, no crear una altra anul·lació. Comprovar rebuts i resum per a baixa, expedients, edició, Moodle i avisos QA. Les proves físiques i les acreditacions de concurrència ajornades continuen pendents.
