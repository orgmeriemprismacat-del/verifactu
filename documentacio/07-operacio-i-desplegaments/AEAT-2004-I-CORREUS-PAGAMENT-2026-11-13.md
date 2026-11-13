# PAY-DEV: error AEAT 2004 i correus de pagament que no surten

13/11/2026 · Revisió del llançador AEAT, control temporal i missatges de CURS.

## Diagnosi

1. `FechaHoraHusoGenRegistro` es genera **una sola vegada**, amb zona Europe/Madrid, en crear el registre de facturació i queda inclòs en la huella SHA-256.
2. El `run-aeat-worker.php` actual crida `SerialWorker::runOnce`, **un registre per execució**. El control de flux AEAT exigeix normalment esperar 60 segons entre remeses. Per tant, programar Comvive cada minut NO garanteix que l'últim registre generat arribi abans de 240 segons: si s'acumulen pendents, les factures poden acabar en `ACCEPTED_WITH_ERRORS/2004`. L'altra possible causa és un rellotge de PHP/BD desfasat.
3. Mai recalcular el camp de data/hora abans d'enviar una factura ja congelada ni substituir el hash: això trencaria la cadena.
4. El worker de CURS `CoursePaymentFiscalMailAttachment` només permetia `ACCEPTED`, i per això `ACCEPTED_WITH_ERRORS` amb el 2004 es quedava a `notification_outbox.PENDING` amb `REVIEW_AEAT`. Pot haver-hi altres causes independents de no enviar: flag SMTP OFF, outbox absent, PDF no READY, param SMTP no vigent o missatge `SENDING` ambigu. No atribuir automàticament tots els silencis al 2004.

## Font oficial AEAT

`Validaciones_Errores_Veri-Factu.pdf`, v1.2.2, 08/04/2026, apartat **4.3.1, pàgina 21**:
indica que l'error del camp FechaHoraHusoGenRegistro (diferència temporal amb l'AEAT) està **exceptuat de l'obligació de subsanació**. Un registre `AceptadoConErrores` existeix a l'AEAT; no s'ha d'editar ni reenviar per aquest motiu.

Font: https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf

## Solució mail a DEV — només 2004

`AeatTimeWarningMailEligibility` comprova, sobre la mateixa factura i el seu últim registre ALTA:

- `factura.ESTAT_AEAT=ACCEPTED_WITH_ERRORS`;
- `fiscal_queue.STATUS=SENT` amb codi error 2004;
- `factura_registres` amb `ESTAT_AEAT=ACCEPTED_WITH_ERRORS`;
- prova completa de `FiscalSubsanationAeatState::terminalProof`: hash, XML congelat, vincle registre/intent, darrera resposta, HTTP 200 i hash d'evidència;
- intent `ACCEPTED_WITH_ERRORS`, `RESPONSE_CODE=AceptadoConErrores`, error 2004 i CSV AEAT no buit i concordant;
- cap duplicat ni intents anteriors amb enviament incert o terminal divergent;
- segueixen obligatoris CHARGE confirmat, email fiscal congelat, PDF READY en custòdia i SHA-256 verificat.

La comprovació és de **només lectura**, no crea cap subsanació ni modifica el resultat AEAT. Les incidències continuen a SIF.

Protecció: per evitar canviar el comportament abans de proves, la nova excepció està OFF per defecte i només s'habilita amb:

    SIF_UC058_AEAT_2004_COURSE_MAIL_ENABLED="1"

**No** habilitar si no s'han verificat les proves i la bústia QA. Cap altre `ACCEPTED_WITH_ERRORS` queda autoritzat. A DEV només s'envia a `SIF_DEV_SMTP_TEST_RECIPIENT`, mai al correu real de l'alumne ni al resguard real. En PRE/PROD l'activació SMTP és una altra revisió independent.

## Un sol diagnòstic privat i sense arguments

Nou script de només lectura:

    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-mail-diagnostic.php > /dev/null

NO és un cron recurrent: executar-lo una sola vegada des de Comvive i desactivar-lo.

Log privat: `private/logs/postpayment-aeat-mail-diagnostic-last.json`

Mostra, sense dades personals:
- `clock.php_vs_database_seconds`: diferència entre el rellotge PHP i MySQL. Si és elevada, cal sincronitzar host/PHP/BD amb Comvive;
- `queue[].age_at_attempt_start_seconds`: segons reals entre la creació del RF i l'inici de l'intent AEAT;
- `queue[].exceeds_240_seconds_at_attempt`: si el registre era vell **abans** del SOAP. Comparar també amb el temps de transport, sense inferir la causa si és prop del límit;
- `queue[].age_at_diagnostic_seconds` per a registres PENDING acumulats;
- `mail.outbox_counts` amb estats `PENDING/SENDING/SENT/FAILED`;
- `mail.course_worker_enabled`, `mail.smtp_enabled`, `mail.qa_recipient_valid`, `mail.smtp_profile_status` (sense credencials).

Log cron de curs després del canvi:
`private/logs/postpayment-course-mail-last.json`; el camp
`worker_result.mail.smtp_sent` distingeix els SMTP confirmats dels registres inspeccionats. `worker_result.mail.waiting_aeat`, `waiting_pdf` i `review` expliquen els bloquejos sense exposar destinataris.

## Consulta SQL d'una factura concreta — només lectura

    SELECT f.NUM_VISIBLE, f.ESTAT_AEAT,
      q.ID AS QUEUE_ID, q.STATUS AS QUEUE_STATUS, q.ATTEMPTS,
      q.AEAT_ERROR_CODE,
      JSON_UNQUOTE(JSON_EXTRACT(q.PAYLOAD_JSON,
        '$.aeat.record.FechaHoraHusoGenRegistro')) AS GENERATED_AT,
      a.STARTED_AT, a.FINISHED_AT, a.STATUS AS ATTEMPT_STATUS,
      a.ERROR_CODE AS ATTEMPT_ERROR_CODE,
      NOW() AS MYSQL_NOW, UTC_TIMESTAMP() AS MYSQL_UTC_NOW
    FROM factura f
    JOIN fiscal_queue q ON q.UUID_FACTURA = f.UUID_FACTURA
    LEFT JOIN aeat_submission_attempt a ON a.FISCAL_QUEUE_ID = q.ID
    WHERE f.NUM_VISIBLE = 'A2026/002930'
    ORDER BY q.ID DESC, a.ID DESC;

No incloure NIF, nom ni PDF en els logs.

## Límit: una remesa per minut no drena pics

El codi actual segueix fent UN `runOnce()` per cron; el problema temporal
en situació de cua llarga **no queda resolt per una sola modificació de flag**.
La solució de volum, després de mesurar el diagnòstic, és implementar
**remeses SOAP agrupades**, amb respostes per registre, encadenament i
intents idempotents dins del límit oficial de control de flux AEAT. Cal
disseny i proves específics: no enviar més d'una remesa per minut saltant
el control de flux, ni modificar la huella ni el timestamp congelats.

## Acceptació real

1. Publicar els fitxers del manifest de manera coherent a PAY-DEV.
2. Diagnòstic de només lectura; comprovar la cua i la diferència de rellotge.
3. Verificar PHPMailer, WEB_DEV.params/autentificacioPagament,
   `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`,
   bústia QA i `notification_outbox`.
4. Si la factura té **únicament 2004 amb evidència completa**, activar
   `SIF_UC058_AEAT_2004_COURSE_MAIL_ENABLED=1` i executar una vegada
   `comvive-postpayment-course-mail.php`. Verificar el log
   `worker_result.mail.smtp_sent` i el `notification_outbox.STATUS=SENT`.
5. L'execució del SMTP no equival a lliurament final a la safata. No
   reintentar automàticament `SENDING` o `FAILED`; conciliació manual.

Les proves de codi encara no equivalen a E2E amb Comvive.
