# DEC-AEAT-INCIDENT-CRON-JSON-2026-11-16-01 — Resultat privat del cron de correus AEAT

**Data:** 16/11/2026  
**Estat:** ACORDADA explícitament per la responsable: «però jo no puc veure la sortida per això necessitem el json».  
**Àmbit:** `comvive-aeat-incident-mail.php`, registrador privat de resultats del cron, documentació i proves. Només diagnòstic; no canvia la fiscalitat ni la política dels destinataris.

## Problema

El fitxer `postpayment-aeat-test-last.json` informava `SUCCEEDED` amb `processed_job=false` / `reason=EMPTY`, però aquest JSON és del **worker de tramesa fiscal**, no del **worker d'avisos AEAT per SMTP**. Comvive no exposa la sortida del cron d'avisos a la responsable. A `sif_dev` hi havia esdeveniments `AEAT_REJECTED` de les cues 15 i 19, però cap notificació `AEAT_INCIDENT_ALERT` a `notification_outbox`. Sense evidència del cron no es pot diferenciar un procés no executat, un bloqueig SMTP/configuració, un esdeveniment que no supera validació o un SMTP ambigu.

## Regla aprovada

1. El cron de correus ha de registrar `htdocs/private/logs/aeat-incident-mail-last.json`, independent del JSON d'enviament fiscal `postpayment-aeat-test-last.json`.
2. Armar el registre **abans de llegir `config/sif.php`** per observar bloquejos del runtime i del perfil SMTP. Si el registre privat inicial no és escrivible, **no realitzar el processament**.
3. Reutilitzar `PostPaymentCronResultRecorder`, amb fitxer només privat, permisos `0600`, substitució atòmica, `STARTED` i estat terminal. La manca de fitxer després del desplegament és motiu de revisió de cron/PHP CLI/permisos.
4. Comptar separadament incidents revisats/encolats, resolucions, notificacions comprovades, `smtp_sent`, resultat incert, pre-send fallit, incidències `REVIEW_REQUIRED` i dry-run. **`ok=true` no és sinònim de correu enviat**; sense acceptació SMTP, l'estat ha de ser `IDLE_NO_EMAIL`, `NO_EMAIL_SENT`, `DRY_RUN` o `DISABLED`, no `SUCCEEDED`.
5. Només registrar codis sanitaris de fase (`CONFIG_BOOTSTRAP`, `SMTP_SOURCE`, `SIF_DATABASE`, `SMTP_TRANSPORT`, `NOTIFICATION_PROCESS`) i motius constants. No publicar SMTP, contrasenyes, adreces, UUID, factura, XML, SQL, stack traces ni sortides crues.
6. No canviar idempotència de `notification_outbox`, `SENDING` ambigu, `operational_event`, `fiscal_queue`, factura, hash, AEAT, Redsys ni cap altre cron.

## Alternatives

- Dependre de STDOUT/STDERR de Comvive: **descartada** perquè la responsable no ho pot consultar.
- Reutilitzar el JSON de `comvive-postpayment-aeat-test.php`: **descartada** perquè són processos diferents i el seu resultat no acredita SMTP.
- Modificar l'outbox per forçar un correu o reenviar una factura AEAT: **descartada** sense conciliació i evidència; risc de duplicació i mutació fiscal.

## Traçabilitat

- Codi: `sif/scripts/comvive-aeat-incident-mail.php`, `sif/src/Service/PostPaymentCronResultRecorder.php`.
- Prova sintètica: `sif/tests/run-aeat-incident-worker-web-qa-no-db.php` (sense MySQL/SMTP/AEAT).
- Manual: `sif/docs/aeat-incident-email-alerts.md` i `sif/scripts/README.md`.
- PR: correcció del registre del cron preparada sobre `main`; la fusió i el desplegament s'acrediten per separat.
- Relació: complementa `DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01` i no modifica `DEC-DEV-MAIL-REDIRECT-2026-10-26-01`.

**Acceptació després de FTP:** comprovar fitxer amb `STARTED` i estat final, errors de configuració, `DRY_RUN` sense SMTP, una execució real sense incidents (`IDLE_NO_EMAIL`), un esdeveniment REJECTED íntegre amb dues notificacions, acceptació real SMTP a QA registrada i cron repetit sense doble enviament. No afirmar una prova d'entorn no executada.
