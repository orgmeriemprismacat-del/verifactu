# UC-014/058 · Notificació de cobrament al correu confirmat de facturació — 10/11/2026

## Evidència de PAY-DEV

La responsable comprova que `web_dev.inscripcions.CORREU` està `PRESENT` per a 125314 i 125319, però el SIF marca `CORREU_SNAPSHOT=CORREU_ABSENT` (camp acadèmic) en les intencions de curs. La fallada del worker `Invalid course notification recipient` es produeix **després** dels cobraments i factures SIF:
- `375760856418` — `80,00 €`, `A2026/002923`, `CONFIRMED/ISSUED`, AEAT `PENDING`.
- `622133539556` — `180,00 €`, `A2026/002922`, `CONFIRMED/ISSUED`, AEAT `PENDING`.

La regla aprovada no és recuperar `CORREU` acadèmic: **la persona que confirma les dades de facturació PAY decideix el correu al qual s'ha d'enviar la confirmació del pagament**. El `CourseBillingConfirmationPolicy` ja valida `confirmed_billing.email` abans de crear la intenció signada, i `RedsysCoursePaymentIntentService` el conserva al snapshot.

## Canvi de productor i consumidor

- `CoursePaymentNotificationService` deriva el correu de `confirmed_billing.email`, no de `snapshot.inscription.CORREU`. Guarda exclusivament SHA-256 normalitzat i `recipient_resolution=FROZEN_PAY_BILLING_EMAIL_HASH`.
- `process-course-notification-outbox.php` rellegeix la intenció immutabilitzada al SIF abans i després de reclamar la notificació SMTP, amb prova de `DS_ORDER, SOURCE_TYPE, SOURCE_ID, IDPAG, recipient_hash` i matching contra `confirmed_billing.email`.
- Sense `confirmed_billing.email` vàlid, no hi ha fallback a WEB, ni s'envia res. Qualsevol missatge `PENDING` antic amb font acadèmica `LEGACY_INSCRIPTION_EMAIL_HASH` requereix revisió; `SENT/SENDING/FAILED/CANCELLED` continuen sent estats protegits.
- La redirecció SMTP pròpia de DEV a la bústia de proves continua vigent. `RECIPIENT_TYPE=ALUMNE` és un codi de compatibilitat de la plantilla de confirmació CURS, no la regla de selecció d'adreça.

## Reparació de les dues incidències actuals

**NO** reintentar Redsys, **NO** tornar a invocar el worker econòmic sobre `INCIDENT` ni generar altres F1/CHARGE. Les dues factures estan emeses. Cal un procediment de postcommit independent per reconciliar el valor de `confirmed_billing.email` i l'enllaç fiscal, verificar que `notification_outbox` no tingui ja una missatgeria amb la mateixa clau `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:{DS_ORDER}`, crear un únic outbox idempotent si està justificat i gestionar l'incident de forma auditada. Després, el worker UC-058 SMTP haurà d'executar-se en entorn i mode autoritzats; no donar per enviat cap correu en fusionar codi.

## Fonts i verificació

[Decisió canònica](../../../00-control/01-governanca/DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01.md), `sif/src/Service/CoursePaymentBillingRecipient.php`, `CoursePaymentNotificationService.php`, `sif/scripts/process-course-notification-outbox.php`, `sif/tests/run-uc058-frozen-billing-email-no-db.php`, `sif/tests/Unit/CoursePaymentNotificationContractTest.php`.

No han estat alterats imports, identitat fiscal, cookies Redsys, DDL, cua ni callbacks. Estat: codi preparat a la branca, proves locals/CI i qualitat d'entorn pendents fins executar; Comvive, MySQL, SMTP, PDF/QR i AEAT no verificats en aquest canvi.
