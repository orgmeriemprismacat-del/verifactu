# PAY-DEV — 2004 recurrent i correus de pagament no enviats

Data: 13/11/2026. Diagnòstic operatiu de només lectura; no modifica cap factura.

## Situació tècnica verificada

- `FechaHoraHusoGenRegistro` és un instant congelat en crear el registre,
  i està inclòs en la huella del registre. No recalcular en enviar.
- `SerialWorker::runOnce()` processa **un sol registre fiscal per tasca**.
  Si hi ha més registres pendents de 240 segons, una tasca cada minut no pot
  garantir que s'enviïn dins el marge. El control de flux AEAT pot imposar 60 s
  entre enviaments; no saltar-se'l.
- Un altre possible origen és que el rellotge host PHP sigui diferent de MySQL
  o de l'hora oficial AEAT. No atribuir la causa fins a veure el diagnòstic.
- La norma AEAT **v1.2.2 / pàgina 21 / apartat 4.3.1** exceptua la incidència
  de FechaHoraHusoGenRegistro de la necessitat de subsanació.
  https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf
- El registre amb `ACCEPTED_WITH_ERRORS` no s'ha d'editar ni reenviar:
  continua registrat a l'AEAT, amb la incidència fiscal separada.

## Correu de pagament CURS

La **PR #1751**, integrada en main, ha fet que
`CoursePaymentFiscalMailAttachment` accepti `ACCEPTED` i
`ACCEPTED_WITH_ERRORS` si la factura està emesa. **No** admet REJECTED.
Encara exigeix CHARGE confirmat, recepció de PDF READY, custòdia
privada amb hash verificat i destinatari fiscal autoritzat.
No tornar a restringir aquest canvi a només el 2004 ni introduir una
segona política contradictòria.

El correu pot no arribar per altres motius independents:
- l'últim main encara no està publicat a PAY-DEV;
- `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED` no està a 1;
- `SIF_NOTIFICATION_SMTP_ENABLED` no està a 1;
- `SIF_DEV_SMTP_TEST_RECIPIENT` no és un email de proves vàlid;
- WEB_DEV.params, `TIPUS='autentificacioPagament'`, no està disponible
  o el valor no és únic/vigent;
- no existeix una fila `COURSE_PAYMENT_CONFIRMED` a l'outbox, no hi ha
  PDF READY, destinatari no coincideix, o el missatge és `FAILED`/
  `SENDING` i no s'ha de reintentar automàticament.

A PAY-DEV **el correu de l'alumne i els rebuts de packs/grups van només a
la bústia QA configurada**, no al correu real del client.

El log `private/logs/postpayment-course-mail-last.json` mostra
a partir d'aquesta PR:

- `worker_result.mail.smtp_sent`: correus confirmats per SMTP en el lot;
- `worker_result.mail.waiting_aeat`: notificacions a PENDING per AEAT;
- `worker_result.mail.waiting_pdf`: notificacions a PENDING per PDF;
- `worker_result.mail.review`: incidències de pre-SMTP, fiscal o SMTP.

ATENCIÓ: `worker_result.processed` és el nombre de notificacions
**examinades**, no necessàriament el nombre de correus enviats.
Un estat del cron `SUCCEEDED` tampoc prova que la bústia final hagi rebut
el missatge.

## Diagnòstic puntual, sense arguments i sense enviament

Script privat DEV:

    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-mail-diagnostic.php > /dev/null

Executar **una vegada** des del planificador Comvive i desactivar la tasca.
NO és un quart worker de cobrament, no modifica cua ni envia SOAP/SMTP.

Resultat privat:

`private/logs/postpayment-aeat-mail-diagnostic-last.json`

Inclou només comptadors i IDs de cua:

- `clock.php_vs_database_seconds`: comparar hora PHP i MySQL; una
  diferència marcada exigeix intervenció del hosting.
- `queue[].age_at_attempt_start_seconds`: edat del registre congelat
  quan va començar l'intent. Si és > 240, el 2004 és compatible amb
  **espera en cua**. Si és < 240, cal considerar retard de transport,
  rellotge AEAT/host o altres causes abans de concloure.
- `queue[].age_at_diagnostic_seconds`: antiguitat actual de la fila;
  compara PENDING amb la cadència d'enviaments.
- `mail.outbox_counts`: estats i tipus de notificacions sense PII;
- `mail.course_worker_enabled`, `mail.smtp_enabled`,
  `mail.qa_recipient_valid`, `mail.smtp_profile_status`.

No guarda ni mostra NIF, email, noms, XML, credencials ni números visibles.

## Consulta de només lectura per A2026/002930

    SELECT f.NUM_VISIBLE, f.ESTAT_AEAT,
      q.ID AS CUA_ID, q.STATUS AS ESTAT_CUA, q.ATTEMPTS,
      q.AEAT_ERROR_CODE,
      JSON_UNQUOTE(JSON_EXTRACT(q.PAYLOAD_JSON,
        '$.aeat.record.FechaHoraHusoGenRegistro')) AS REGISTRE_GENERAT,
      a.STARTED_AT, a.FINISHED_AT,
      a.STATUS AS ESTAT_INTENT, a.ERROR_CODE AS CODI_INTENT,
      NOW() AS MYSQL_NOW, UTC_TIMESTAMP() AS MYSQL_UTC_NOW
    FROM factura f
    JOIN fiscal_queue q ON q.UUID_FACTURA = f.UUID_FACTURA
    LEFT JOIN aeat_submission_attempt a ON a.FISCAL_QUEUE_ID = q.ID
    WHERE f.NUM_VISIBLE = 'A2026/002930'
    ORDER BY q.ID DESC, a.ID DESC;

Per saber per què no surt el correu de curs:

    SELECT n.TEMPLATE_CODE, n.STATUS, n.NEXT_ATTEMPT_AT,
           n.SENT_AT
    FROM notification_outbox n
    JOIN factura f ON f.UUID_FACTURA = n.UUID_FACTURA
    WHERE f.NUM_VISIBLE = 'A2026/002930'
    ORDER BY n.ID;

No passar automàticament SENDING/FAILED a PENDING ni forçar un reintent
fiscal. La causa s'investiga des dels resultats, no actualitzant DB.

## Limitació i futur

Amb un SOAP per minut, una cua sostinguda de més d'un registre per minut
pot tornar a causar 2004. Un canvi de cron sol no l'elimina. Si el
diagnòstic confirma l'espera com a causa, cal desenvolupar remeses
AEAT **agrupades**, respectant el control de flux i les respostes
individuals. Això necessita disseny i proves fiscals independents
abans de posar-ho en producció.

**Estat de lliurament**: codi GitHub; publicar els fitxers de la PR al
servidor, executar diagnosi, comprovar actualització dels logs i fer
una única prova SMTP a QA. No s'han executat aquests passos al hosting.
