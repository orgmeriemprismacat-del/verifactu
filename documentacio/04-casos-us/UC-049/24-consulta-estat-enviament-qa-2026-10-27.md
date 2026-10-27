# UC-049 · 24 — Consulta d'estat d'enviament DEV QA, sense segon SMTP (27/10/2026)

**Abast tècnic:** recuperació de la resposta d'una comanda `UC049_DEV_INVOICE_QA` després d'HTTP perdut o temps d'espera. No habilita lliurament a alumnes, empreses, GRUP ni representants. La funcionalitat **només és DEV** i requereix HMAC, rol fiscal FULL i mateix actor de la comanda original.

## Recorregut implementat

1. La intranet fa `POST /intranet/ajax/alumnes/sifUc049QaStatus.php` amb sessió, origen i CSRF, rebent únicament `command_id` (UUIDv4).
2. `intranet/SifInternalApiClient::readUc049DevInvoiceQaStatus()` signa la consulta sobre el path exacte `/api/notifications/uc049-status-dev.php`.
3. PAY autentica HMAC, `REQUEST_ID`, actor i rol `FULL`; `Uc049QaDeliveryStatusService` llegeix la comanda per `IDEMPOTENCY_KEY=UC049|DEV_QA|UUID`.
4. Es valida **el mateix `actor_sha256` de l'enqueue**, plantilla, versió, `UUID_FACTURA`, `document_id`, hash PDF i estructura immutable del payload. Una consulta aliena/alterada falla tancada, no retorna email ni PDF.
5. Es consulta `notification_delivery_attempt` de la notificació original. `SENT` **només** amb outbox `SENT`, últim intent `SENT` i `PROVIDER_REF` no buit. Aquest resultat és acceptació SMTP, no recepció ni lectura de l'usuari.
6. `SENDING` retorna `AMBIGUOUS_REVIEW`, mai segon SMTP. `FAILED` retorna `FAILED_REVIEW`; `PENDING` i `CANCELLED` no anuncien enviament. Una transició observada entre dues SELECT independents pot retornar conflicte segur (409); la consulta es pot repetir sense side effects.

**API pública de dades limitada:** `ok`, `uuid_notification`, `status`, `smtp_accepted`, `recipient_scope=DEV_QA_REDIRECT_ONLY` i `real_recipient_authorized=false`. Sense `to`, email, hash, PDF, token, `provider_ref` ni UUID fiscal a la resposta.

**Propietat:** la UC-058 manté outbox, claim, SMTP, ACK, reintents i reconciliació. Aquest lector **no escriu** `notification_outbox`, `notification_delivery_attempt`, `factura` ni fa SMTP.

## Evidència de desenvolupament

PHP 8.4.24, guard i runner **byte-idèntics** als blobs de GitHub de la PR: **31 PASS / 0 FAIL**, lints del servei/HTTP/runner PASS. PDO i repositori d'outbox simulats; cap driver MySQL o SMTP real. **20/20 inspeccions estàtiques** sobre les fonts GitHub del lector, endpoint, client, intranet, contracte, runner i manifest. Evidència [2026-10-27-qa-delivery-status-native.json](../../05-proves-i-evidencies/UC-049/2026-10-27-qa-delivery-status-native.json).

**NO EXECUTAT:** suite PHP/Node completa en checkout, servidor HMAC real, permisos efectius a hosting, MySQL TEST, SMTP, concurrència, observabilitat i UX E2E. Cap desplegament, canvi de flags, correu real ni merge.

**Estat UC049 global:** el desenvolupament de recuperació d'estat **DEV QA** és codi acabat a la branca i localment provat amb mocks. La UC completa encara no pot rebre `DESENVOLUPAMENT COMPLET` mentre falti política autoritzada d'enviament a receptors reals, variants de missatge i integració/test end-to-end de UC058/UC016.
