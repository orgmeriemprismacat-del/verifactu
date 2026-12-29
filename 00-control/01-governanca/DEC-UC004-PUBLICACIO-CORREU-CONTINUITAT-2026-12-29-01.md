# DEC-UC004-PUBLICACIO-CORREU-CONTINUITAT-2026-12-29-01

Data: 29/12/2026. Aprovació: encàrrec explícit de Meriem per corregir la publicació i el correu pendent d'una factura ja emesa a DEV, integrar a main i no reemetre ni activar flags.

## Evidència i límits

L'operadora acredita una factura original existent, outbox primari v8 PENDING amb reintents, còpia v8 SENT i absència de fila de l'enllaç; en un informe privat del cron hi ha dues esperes de liquidació, zero processats. Els logs previs mostren 409 a ISSUE i només el constructor de l'excepció, no la condició original. La prova física de la causa exacta de l'últim 409 no està disponible. La revisió del codi identifica una projecció WEB repetida fins i tot quan la projecció original és verificable sota la custòdia del cobrament. El resultat proposat corregeix aquesta redundància i fa observable el bloqueig real restant; no certifica que la factura DEV hagi passat a ACTIVE/SENT.

## Decisió i abast

- Per a la primera publicació UC004 V7 ordinària, només membres amb IDPAG únics, factura original, saldo exacte complet, sense cobertura parcial, incidència bancària ni exclusions de fracció, aprofitar la prova del propietari existent: mateix bloqueig, journal, ACK WEB, imatge actual WEB, fons i historial de rebuts, reserva, historial d'enllaços, bloqueig de fonts i publicació transaccional. No repetir escriptura de projecció quan tota aquesta prova és positiva.
- Si l'ACK canònic requereix recuperació abans d'entrar a la publicació, executar la projecció existent i tornar a validar l'abast complet. Si l'abast no és l'ordinari acreditat, mantenir el camí existent. No repetir una publicació que ja ha entrat a la seva transacció; no tractar altres 409 com un ACK recuperable. Rotacions, propietari compartit i entitat USOC mantenen el circuit anterior.
- El worker no envia un primari amb enllaç no disponible. Els estats WAIT_SETTLEMENT mantenen els reintents existents i el recorder privat agrega `link_waits` (fase, codi, fitxer PHP, línia, SQLSTATE, errno, estat i recompte), sense UUID, token, destinataris, contingut d'excepcions o dades personals. El resultat de l'operació fiscal i la còpia ja enviada no canvien.
- Alternatives descartades: reemissió, publicar sense custòdia ni prova de saldo, manipular outbox o historial, repetir cegament la projecció amb escriptures, ampliar ports o flags, o editar la base de dades a mà. Cap canvi fiscal, DDL, secrets, ACL, flags, numeració, hash, AEAT o SMTP.

## Proves i desplegament

Offline PHP WASM: 34 comprovacions noves de continuïtat segura i agregació de diagnòstics; 60 de recuperació d'exclusions de font; suites de token/pla congelat, cobrament compartit i correu vinculat unificat PASS; lint dels sis serveis modificats/nous PASS. No són execucions de MySQL, PHP del hosting, SMTP ni HTTP DEV. Revisar de nou sota les condicions físiques actuals.

FTP PAY: `src/Service/InvoicePaymentLinkDiagnostic.php` (nou, primer), `InvoicePaymentLinkService.php`, `ManualWorkspaceInvoiceMail.php`, `PrivatePaymentNotificationWorker.php`, `ManualInvoiceMailCronReport.php` i `PostPaymentCronResultRecorder.php` (mateix directori). El test no és necessari al hosting. Mantenir el mode transitori i els flags actuals. Esperar el reintent ordinari del primari existent, no tocar la còpia; consultar l'informe privat `correus-factures-manuals-last.json` i verificar fila ACTIVE de la factura original i primari SENT. Si persisteix l'espera, llegir `worker_result.link_waits` i el log PHP contemporani abans d'una altra correcció. No accedir a phpMyAdmin ni canviar dades operatives des de l'assistent.
