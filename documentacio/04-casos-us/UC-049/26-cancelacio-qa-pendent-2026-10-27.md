# UC-049 · 26 — Cancel·lació segura de notificacions DEV QA pendents (27/10/2026)

**Perímetre:** només `UC049_DEV_INVOICE_QA` de la PR #1188. **No és cap cancel·lació de factura o cobrament**, ni una funcionalitat de lliurament a clients reals. La UC-058 continua sent propietària de `NotificationOutboxDeliveryService::cancelPending()`, intents, SMTP i conciliació.

## Contracte implementat

L'operador amb sessió d'INTRANET, rol de lectura fiscal FULL i CSRF envia `POST /intranet/ajax/alumnes/sifUc049QaCancel.php` amb `command_id` UUIDv4 i confirmació exacta `CANCEL_UNSENT_DEV_QA`. `SifInternalApiClient::cancelUc049DevInvoiceQa()` signa la petició HMAC cap a `POST /api/notifications/uc049-cancel-dev.php` del PAY de DEV.

`Uc049QaCancellationService` exigeix autocommit i PDO exception mode, fa la consulta d'estat **amb l'actor original** (per hash de la comanda, identitat fiscal congelada i plantilla QA) i permet cancel·lar només `PENDING` o recuperar el resultat de `CANCELLED`. Els estats `SENT`, `AMBIGUOUS_REVIEW` i `FAILED_REVIEW` es rebutgen abans de qualsevol escriptura. Si el correu passa a `SENDING` entre la consulta i la cancel·lació, el lock/CAS del servei canònic impedeix marcar-lo falsament com a cancel·lat.

La cancel·lació persistent queda a `notification_outbox.CANCELLED`, amb raó `UC049_QA_OPERATOR_CANCEL`. Seguidament s'afegeix un esdeveniment `UC049_DEV_QA_CANCEL` a `sif_audit_event`; si aquesta auditoria addicional falla, es retorna 503 **sense fingir que la cancel·lació es pugui revertir**. La consulta d'estat UC049 existent permet recuperar-ne el resultat sense SMTP ni requeue. No s'envien adreces, hashes, PDFs ni dades fiscals a HTTP.

## Codi i QA

- Nou servei `sif/src/Service/Uc049QaCancellationService.php`.
- Nova API PAY `sif/public/api/notifications/uc049-cancel-dev.php`.
- Client intranet signat i ruta amb sessió/CSRF `intranet/ajax/alumnes/sifUc049QaCancel.php`.
- Nou runner `sif/tests/run-uc049-qa-cancel-no-db.php`: fixtures PHP amb PDO i dependències simulades, per replay, timeout/SMTP en curs, cursa postlectura, denegacions d'actor, errors d'auditoria i DEV-only.
- Integrats manifest PAY, suite offline, workflow i contracte estructural de seguretat. **24 PASS / 0 FAIL de comprovacions estàtiques** sobre els blobs Git exactes en aquesta continuació, no del runner PHP complet. **NO EXECUTAT** MySQL, HTTP HMAC real, SMTP, hosting o QA amb proves de concurrència.

## Estat

El nou subflux de **cancel·lació de correu de proves QA no enviat** està **IMPLEMENTAT EN BRANCA**, pendent de prova nativa completa i d'entorn. La UC-049 global encara no és `DESENVOLUPAMENT COMPLET` perquè la política específica d'autorització de destinataris reals de factura/document/avís continua **PENDENT** a [issue #1374](https://github.com/orgmeriemprismacat-del/verifactu/issues/1374) i les dependències #1017/UC058 s'han de conciliar en l'abast propi. Cap fusió, SMTP real, DDL, FTP o desplegament en aquest treball.
