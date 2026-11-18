# PAY DEV — diagnòstic dels crons de correus UC-058 (18/11/2026)

**Objectiu:** interpretar els JSON de Comvive i corregir els llançadors PHP sense
activar SMTP, reprocessar cobraments ni reexpedir correus.

**Abast:** els fitxers de sif/scripts/cron/ són àlies que invoquen
sif/scripts/comvive-*.php. No crear crons duplicats.

## Evidència del 18/11/2026 a les 14:28 (Europe/Madrid)

| JSON | Resultat | Interpretació |
| --- | --- | --- |
| correus-resguards-pack-grup-last.json | BLOCKED / RECEIPT_SMTP_SETUP_FAILED | Llançador amb classe CourseLegacyNoticePolicy consultada abans de registrar l'autoloader. Corregit en el codi; desplegament i prova pendents. |
| correus-avisos-interns-curs-last.json | BLOCKED / LEGACY_SMTP_QA_DISABLED | El flag particular d'enviament no valia 1. |
| avisos-interns-curs-preparar-cua-last.json | SUCCEEDED / INSPECT, 20 elegibles, 0 encolats | El mode per defecte és només lectura. |
| correus-pagaments-denegats-last.json | SUCCEEDED / BATCH_COMPLETED, 0 escanejats, 0 enviats | No demostra que el transport SMTP funcioni: el planificador no va trobar candidats elegibles. |

El llançador comvive-postpayment-course-mail.php tenia el mateix ordre incorrecte
de càrrega. La correcció no canvia destinataris, credencials, gates, estat de les
cues, ni regles fiscals.

## Flags i comprovacions previs

- SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1 autoritza el planificador a
  incorporar avisos interns CURS, després dels controls de font i data.
- SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1 autoritza el consumidor a
  considerar l'enviament, però continua exigint la política QA, el gate
  global SMTP, el perfil únic actiu de web_dev.params i el cutoff.
- SIF_COURSE_LEGACY_NOTICES_START_AT és el tall temporal explícit; no s'ha de
  retrocedir només per generar avisos històrics.
- SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED i
  SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED controlen respectivament CURS i
  PACK/GRUP.
- SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED i
  SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED són dos permisos independents per
  als avisos de pagament denegat.

A DEV, executar primer sif/scripts/comvive-course-legacy-notice-preflight.php
(només lectura); no activar SMTP per una prova de configuració o sintaxi.
No imprimir adreces o secrets als informes. PRE manté SIF_ENV=preproduction,
les BDs PRE i destinataris naturals per la decisió del 17/11/2026; no li
aplicar les adreces QA de DEV.

## Per què 0 denegacions no permet eliminar el filtre Redsys

RedsysCallbackService només crea una feina redsys_callback_queue per a
respostes VALiDATED (autoritzades); les respostes ERROR no són feines de
liquidació. La condició NOT EXISTS en el planificador de denegacions impedeix
notificar automàticament un intent amb una feina de cobrament preexistent.
Aquesta barrera és deliberada i es conserva. Si una ordre té una feina a la
cua, cal reconciliar-la abans de pensar en enviar un avís de denegació.

El lector de denegacions necessita signatura, evidència immutable coherent,
resultat bancari final reconegut, instant original posterior al cutoff,
absència de CHARGE, absència d'enllaç fiscal i cap evidència contradictòria.
No es relaxen aquests criteris sense dades i una decisió expressa.

El cron ara exposa també el recompte agregat eligible_messages.
BATCH_COMPLETED significa una invocació sense errors detectats, no un correu
efectivament enviat.

### SQL opcional només de lectura, sobre sif_dev

Substituïu @cutoff pel valor *real* de SIF_COURSE_LEGACY_NOTICES_START_AT
del mateix entorn. Les categories poden solapar-se; no identifiquen persones,
comandes ni destinatàries. Serveixen per distingir absència de denegacions,
evidència incompleta i proteccions econòmiques, no per desactivar-les.

~~~sql
-- SUBSTITUIR el text amb el cutoff real. NO és una data d'exemple executable.
SET @cutoff = 'AAAA-MM-DD HH:MM:SS';

SELECT
    COUNT(*) AS denegacions_finals_signades,
    SUM(EXISTS (
        SELECT 1 FROM redsys_signed_callback_evidence e
        WHERE e.DS_ORDER = n.DS_ORDER
          AND BINARY e.DS_ORDER = BINARY n.DS_ORDER
          AND BINARY e.PAYLOAD_HASH = BINARY n.PAYLOAD_HASH
          AND e.STATUS = 'CAPTURED'
    )) AS amb_evidencia_capturada,
    SUM(EXISTS (
        SELECT 1 FROM redsys_signed_callback_evidence e
        WHERE e.DS_ORDER = n.DS_ORDER
          AND BINARY e.DS_ORDER = BINARY n.DS_ORDER
          AND (e.STATUS <> 'CAPTURED'
               OR BINARY e.PAYLOAD_HASH <> BINARY n.PAYLOAD_HASH)
    )) AS amb_evidencia_conflictiva,
    SUM(EXISTS (
        SELECT 1 FROM redsys_callback_queue q
        WHERE q.UUID_INTENT = i.UUID_INTENT
    )) AS amb_feina_liquidacio,
    SUM(EXISTS (
        SELECT 1 FROM payment_transaction p
        WHERE p.DS_ORDER = n.DS_ORDER
          AND BINARY p.DS_ORDER = BINARY n.DS_ORDER
    )) AS amb_moviment_economic,
    SUM(EXISTS (
        SELECT 1 FROM course_payment_fiscal_link l
        WHERE l.DS_ORDER = n.DS_ORDER
          AND BINARY l.DS_ORDER = BINARY n.DS_ORDER
    )) AS amb_vincle_fiscal
FROM redsys_notifications n
JOIN redsys_payment_intent i
  ON i.DS_ORDER = n.DS_ORDER
 AND BINARY i.DS_ORDER = BINARY n.DS_ORDER
WHERE i.SOURCE_TYPE IN ('CURS', 'PACK', 'GRUP')
  AND i.CREATED_AT >= @cutoff
  AND n.STATUS = 'ERROR'
  AND n.SIGNATURE_VALID = 1
  AND (CAST(n.RESPONSE_CODE AS UNSIGNED) BETWEEN 101 AND 299
       OR n.RESPONSE_CODE IN ('9754', '9915'));
~~~

Si denegacions_finals_signades és 0, comprovar l'entrada bancària i el
cutoff; no forçar SMTP. Si és positiu però el planificador encara escaneja 0,
contrastar evidència i exclusions, sense posar SENT/SENDING a PENDING ni
repetir correus amb acceptació SMTP ambigua. Aquesta consulta no substitueix
la validació congelada completa del planificador.

## Proves de regressió sense BD/SMTP

~~~bash
php sif/tests/run-uc058-comvive-smtp-policy-bootstrap-no-db.php
php sif/tests/run-uc058-comvive-receipt-mail-scope-no-db.php
php sif/tests/run-uc058-denied-worker-contract-no-db.php
~~~

Després de pujar els fitxers concrets per FTP, tornar a mirar els JSON privats.
Per confirmar un enviament real cal evidència de SMTP i estat SENT de l'outbox.
La fusió a main no és un desplegament ni una prova real de correu.

Decisions vigents: DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01 i
DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.
