# WEB DEV · SMTP de Secretaria (30/12/2026)

Incidència CURS `44eb27ada7a7ca09`: `PRECOMMIT_SMTP_SECRETARIA`, `committed=0`, `mysql_errno=0`. La còpia curta anterior ha retornat confirmació de transport; el segon avís no. No ha arribat a l'INSERT, però existeixen efectes previs possibles (reserva IDPAG, journal i còpia de recuperació). No repetir automàticament ni alliberar a cegues.

## Correcció transitòria
Es manté [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md): els dos perfils vigents de WEB.params, transport Comvive, From visible Secretaria, plantilles, destinacions QA i controls UC106/107. En redirect DEV el reverse-path SMTP usa el mateix compte autenticat si és una adreça vàlida, en lloc de fer servir automàticament el From visible com a MAIL FROM. No es prova un altre compte ni es modifica PRE/PROD. El resultat SMTP continua requerint acceptació; no s'inventa un enviament ni es reintenta. La causa real del rebuig anterior encara no està acreditada: pot ser autenticació, envelope, política DATA o transport. PHPMailer ara conserva la categoria i es registra només una classificació segura, sense ErrorInfo, credencials o dades personals.

## Comprovar sense matrícula ni correu
Carregar els cinc fitxers WEB d'execució de la PR a les rutes corresponents. Obrir `https://web-dev.prisma.cat/ajax/dev-course-preflight.php`, introduir el token privat existent `WEB_DEV_PREFLIGHT_TOKEN` i seleccionar **Comprovar SMTP sense enviar**. La comprovació és exclusivament DEV, necessita redirect existent i token, llegeix WEB.params de web_dev en transacció de només lectura, prova AUTH/MAIL FROM/RCPT QA, fa RSET/QUIT i no fa DATA ni send. No publica valors de perfil, remitents, destinataris o respostes SMTP.

- `auth=SMTP_AUTH_REFUSED`: revisar el compte vigent `autentificacioInscripcio` al servidor SMTP, sense compartir passwords.
- `legacy_envelope=REFUSED`, `authenticated_envelope=ACCEPTED`, `qa_recipient=ACCEPTED`: acredita el problema del MAIL FROM i el pas reparat, però no l'acceptació de DATA ni el lliurament a la bústia.
- Si tot és ACCEPTED, resta acreditar el pas DATA i l'arribada a QA. No canviar el From o el transport sense una nova decisió expressa.

Per a l'intent afectat, contrastar journal, rebut UC107, IDPAG i còpia QA amb el circuit de reconciliació autoritzat; conservar l'històric, no suprimir registres ni reutilitzar IDPAG. L'operador ha de verificar la inexistència d'una matrícula i l'estat dels efectes previs abans de tancar l'intent. La prova SMTP no concilia ni modifica intents.

**Estats:** codi i prova de contracte amb PHP 8.3 WASM i transport fake; cap contacte real amb SMTP/MySQL del hosting, cap desplegament verificat ni cap prova d'inscripció repetida. Sense flags ni canvis PAY/Redsys/SIF fiscals. El mirall privat conserva el codi compartit del mailer/journal/diagnòstic, però la nova acció HTTP és només WEB.
