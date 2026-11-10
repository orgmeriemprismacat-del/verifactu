# UC-058 · Recuperació de dues notificacions postcommit sense tocar factures — 10/11/2026

## Evidència real

Les comandes Redsys `375760856418` i `622133539556` tenen `redsys_callback_queue.STATUS=INCIDENT` i cap registre a `notification_outbox`. Les factures `A2026/002923` (80,00 EUR) i `A2026/002922` (180,00 EUR) estan `ISSUED`, els CHARGE Redsys `CONFIRMED` i la comunicació AEAT `PENDING`. El snapshot de cadascuna conserva `confirmed_billing.email`; el productor antic buscava `inscription.CORREU` i fallava després del commit fiscal. La correcció de la regla d'adreça és la PR #1672; aquesta acció és una recuperació additiva de les notificacions que no van arribar a crear-se.

## Eina d'inspecció / reparació

`sif/scripts/comvive-course-notice-recovery.php` només accepta invocació CLI, sense arguments perquè Comvive permet seleccionar un fitxer PHP però no un argv. Default `INSPECT` (lectures SIF/WEB i JSON privat). Només després de comprovar els resultats, `APPLY` amb doble habilitació en configuració privada pot crear una única fila PENDING a `notification_outbox` per cada DS_ORDER. Les dues execucions són independents; si una queda BLOCKED no es transforma la seva cua ni s'infereix un rebut.

El servei `CoursePaymentPostcommitNoticeRecovery` comprova, amb les mateixes identitats que l'emissor canònic, el callback signat i validat, l'incident obert amb causa exacta, la intenció immutabilitzada, una sola operació de cobrament `CONFIRMED REDSYS`, un sol pagament per IDPAG, l'enllaç fiscal canònic, la factura ISSUED, una assignació exacta, `fact_rels` ORIGIN i l'estat WEB projectat. També exigeix saldo inicial zero. No intenta crear missatges sobre una història complexa de fraccions, refunds, saldos oberts, operacions multireceptor o un document fiscal ambigu. El hash de destinatari és el correu de facturació de PAY, mai `WEB.CORREU`.

La inserció empra el `CoursePaymentNotificationService` i `NotificationOutboxRepository` ja existents; es fa en transacció SIF, protegida amb bloqueig de la intenció original i clau idempotent `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:{DS_ORDER}`. Si la notificació ja existeix, torna `EXISTING_NOTICE_REQUIRES_REVIEW` i no fa cap enviament, reescriptura o reenviament. Mai es modifica Redsys, `payment_transaction`, `factura`, les incidències ni WEB. El resultat escrit no és una confirmació d'SMTP.

## Procediment Comvive

1. Desplegar des de `main` els dos fitxers privats:
   - `sif/scripts/comvive-course-notice-recovery.php` → `htdocs/scripts/comvive-course-notice-recovery.php`
   - `sif/src/Service/CoursePaymentPostcommitNoticeRecovery.php` → `htdocs/src/Service/CoursePaymentPostcommitNoticeRecovery.php`
   - Cal que el productor `CoursePaymentNotificationService.php` i el resolver `CoursePaymentBillingRecipient.php` de PR #1672 també estiguin desplegats.
2. Confirmar `SIF_ENV=development` i escriure a `htdocs/private/config/runtime-secrets.ini`:
```ini
SIF_UC058_COURSE_RECOVERY_DEV_ORDERS="375760856418,622133539556"
SIF_UC058_COURSE_RECOVERY_DEV_MODE="INSPECT"
SIF_UC058_COURSE_RECOVERY_DEV_ENABLED="0"
```
3. Al panell Comvive, executar puntualment `htdocs/scripts/comvive-course-notice-recovery.php` amb «Ejecutar un archivo PHP». Llegir el fitxer privat `htdocs/private/logs/course-notice-recovery-last.json` per FTP, sense publicar-lo a cap URL.
4. Si les dues ordres són `READY_TO_ENQUEUE` i la revisió fiscal i de destinatari està acceptada, habilitar puntualment `APPLY/1` i tornar a executar la mateixa tasca. Després deixar de nou `INSPECT/0` i retirar la tasca de recuperació puntual.
5. Confirmar que `notification_outbox` només té un `PENDING` per DS_ORDER; continuar amb la verificació del worker SMTP UC-058 i amb la conciliació separada de les incidències `REDSYS_CALLBACK`. No reencuar el worker econòmic, no enviar un correu directe ni fer SQL manual.


## Diagnòstic de recurrència (sense un altre Redsys)

Quan `redsys_callback_queue.STATUS=INCIDENT`, `LAST_ERROR` és històric i no desapareix en actualitzar el PHP. En el codi actual de `main`, `CoursePaymentNotificationService` ja no llança literalment `Invalid course notification recipient`: el destinatari surt de `confirmed_billing.email`. Si apareix aquest text en un **nou** treball, abans d'atribuir-lo a una regressió cal comprovar el desplegament.

El llançador privat incorpora la comprovació `source_parity` abans d'obrir MySQL. Els quatre camps són `course_notification_producer`, `billing_email_resolver`, `course_notification_sender` i `postcommit_recovery_service`; només poden ser `MATCH` o `MISMATCH_OR_MISSING`. Si qualsevol és diferent, retorna `RECOVERY_DEPLOYMENT_VERSION_MISMATCH` i no permet `APPLY`, ni tan sols després d'activar-ne els flags. Si el JSON no inclou aquests camps, també cal actualitzar el llançador per FTP. Després de verificar totes les còpies, executar `INSPECT` i estudiar la fase de bloqueig que consti a `results[].stage`, sense tocar els UUID econòmics.

## Límits de verificació

Tests de codi sintètic a `sif/tests/run-uc058-course-notice-recovery-no-db.php`. Encara no hi ha prova real MySQL8/Comvive/SMTP/AEAT/PDF; els indicadors READY o ENQUEUED no equivalen a EMAIL SENT. El merge no desplega ni modifica dades, i les operacions d'aplicació s'han de fer sota l'aprovació operativa de DEV.

[Decisió canònica](../../../00-control/01-governanca/DEC-UC058-POSTCOMMIT-NOTICE-RECOVERY-2026-11-10-01.md)
