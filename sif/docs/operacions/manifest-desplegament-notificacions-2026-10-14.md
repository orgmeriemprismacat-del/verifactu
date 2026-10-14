# Desplegament privat de notificacions — PR #841 (14/10/2026)

**Estat:** preparat per revisió tècnica, **NO AUTORITZA SMTP REAL EN PRE/PROD** sense evidències de test i cutover. Mai executar l'ordre de producció com a prova.

## Fitxers nous, destinació prevista

| Repo | Destinació en entorn PAY | Execució |
| --- | --- | --- |
| `sif/src/Service/NotificationMailComposer.php` | `<SIF_PRIVAT>/src/Service/` | Dependència interna |
| `sif/src/Service/NotificationMailTransportInterface.php` | `<SIF_PRIVAT>/src/Service/` | Dependència interna |
| `sif/src/Service/NotificationPhpMailerTransport.php` | `<SIF_PRIVAT>/src/Service/` | Dependència interna |
| `sif/src/Service/NotificationPreSendRetryService.php` | `<SIF_PRIVAT>/src/Service/` | Dependència interna |
| `sif/src/Service/NotificationManualAcceptanceReconciliationService.php` | `<SIF_PRIVAT>/src/Service/` | Dependència interna |
| `sif/src/Service/PrivatePaymentNotificationWorker.php` | `<SIF_PRIVAT>/src/Service/` | Dependència interna |
| `sif/scripts/run-payment-notifications.php` | `<SIF_PRIVAT>/scripts/` | **Només CLI, fora de DocumentRoot** |
| `sif/tests/Integration/*Notification*Test.php` | TEST; excloure PROD | Proves simulades |
| `sif/docs/operacions/notificacions-pagament-cli-2026-10-14.md` | Documentació repositori | Operativa |

`<SIF_PRIVAT>` és la ruta real del projecte SIF protegida en cada entorn; **no suposar** que la disposició repo és la mateixa que la disposició FTP. DocumentRoot és `/htdocs/public` en DEV, amb `/htdocs/private` separat. El runner i els secrets no han de quedar públics. No desplegar `original/` ni `codi-drive/` com a codi nou.

## PRE-FLIGHT

1. Confirmar branques `main` i PR, `php -l` per cada arxiu i execució de `sif/tests/run-tests.php` amb `SIF_ENV=test`, `sif_test*` en localhost, `pdo_mysql`, `mbstring` i MySQL disponibles. El harness `TestDatabase::fresh()` **esborra** dades del `sif_test*` configurat; mai fer-lo apuntar a DEV/PRE/PROD.
2. Verificar schema de `notification_outbox`, `notification_delivery_attempt` i columnes `CANCELLED_*`. No introduir migració nova per aquest PR.
3. Comprovar el productor real per canal: el worker SMTP no crea les notificacions que un productor no haja encolat. GRUP, USOC i TALLER queden pendents si no hi ha l'outbox propi.
4. PHP CLI privat executable, connexions SIF i BD WEB/legacy llegibles, `SIF_DOCUMENT_ROOT` fora del webroot, ruta PHPMailer src privada i amb permisos de lectura.
5. Validar que la WEB **ja no consumeix** els missatges `GIFT_RESERVATION_*` i `GIFT_REDEEM_*` abans d'autoritzar el cutover. Per defecte, `SIF_NOTIFICATION_GIFT_DELIVERY_CUTOVER=0`.

## Dry-run sense enviament

```sh
php sif/scripts/run-payment-notifications.php --limit=25
php sif/scripts/run-payment-notifications.php --uuid=<UUID_NOTIFICATION>
```

No reclamar, no modificar `SIF`, no trucar SMTP. Estat `SIMULATED_READY` = preparat per al transport, **no** prova de missatge acceptat.

## Resultats i incidències

- `WAIT_DOCUMENT`: el document encara no és READY; sense `claim`. En mode real ajornar 5 min. Cap enviament; no alterar el cobrament.
- `FAILED_PRE_SEND`: error de preparació **abans de transportar**, sense enviament. Després de reparar la causa i auditant un operador, executar només la reencua explícita:
  `SIF_NOTIFICATION_RETRY_ENABLED=1 php sif/scripts/run-payment-notifications.php --requeue-pre-send=<UUID> --operator=admin.audit --reason=SOURCE_RECONCILED`
- `SENDING`, `AMBIGUOUS_REVIEW`, `ACCEPTED_UNRECORDED_REVIEW`: mai tornar a reclamar. Revisar logs SMTP i Message-ID determinista, i **només quan s'ha acreditat la resposta SMTP 250**:
  `SIF_NOTIFICATION_RECONCILE_ENABLED=1 php sif/scripts/run-payment-notifications.php --reconcile-accepted=<UUID_NOTIFICATION> --attempt=<UUID_DELIVERY_ATTEMPT> --operator=admin.audit --provider-ref=<REFERENCIA_PROVEIDOR> --evidence-ref=LOG:ABC123`
  Aquesta operació audita el resultat i marca `SENT` sense enviar un altre correu. Si el proveïdor no pot confirmar, l'estat continua ambigu. Mai donar per lliurat al destinatari pel simple SMTP 250.
- `LEGACY_GIFT_DELIVERY_OWNER`: sender WEB continua essent únic propietari de reserva/bescanvi REGAL fins al canvi verificat.
- `SENT`: terminal, cap reintent.

## Activació i rollback

Només en entorn validat, amb secret privat i operador autoritzat: `SIF_NOTIFICATION_SMTP_ENABLED=1`, `SIF_NOTIFICATION_PHPMAILER_SRC`, `SIF_NOTIFICATION_SMTP_HOST`, `SIF_NOTIFICATION_SMTP_USER`, `SIF_NOTIFICATION_SMTP_PASSWORD`, `SIF_NOTIFICATION_SMTP_FROM`, configuració TLS/port i `SIF_NOTIFICATION_ALLOW_PRODUCTION=1` exclusivament després del GO. No publicar aquestes credencials en GitHub, cron, captures o logs. El servidor de proves SMTP ha de capturar correus sense enviar-los a destinataris reals.

**Cron** (exemple de plantilla; **no s'ha instal·lat**):

```sh
# PRE/PROD només després de l'acceptació formal:
# cd <SIF_PRIVAT> && php scripts/run-payment-notifications.php --limit=25 --send-real
```

Desfer el lliurament SMTP: deshabilitar `SIF_NOTIFICATION_SMTP_ENABLED`, aturar el cron i deixar els intents conservats. **No esborrar files** `notification_outbox` ni `notification_delivery_attempt`, no tornar enrere els assentaments fiscals, no reciclar `SENDING` automàticament. La funció de desactivació no implica permisos per activar el sender WEB alternatiu sobre missatges ja reclamats.

## Bloquejos observats durant revisió de PR #841

- El 14/10/2026 els workflows GitHub de PR i diversos workflows recents de `main` mostren fallades sense passos disponibles; no hi ha evidència de PHP lint ni de test MySQL completat. El contenidor d'anàlisi només disposa de PHP CLI sense l'extensió `pdo_mysql`, `mbstring` o un servidor MySQL test accessible. **NO-GO** per a la fusió per motius de validació, no afirmar que el producte fiscal és incorrecte per aquest estat de CI.
- Revalidació visual i funcional de la plantilla del bescanvi REGAL (incloent resguard, adjunts i rols) abans de poder migrar el sender WEB.
- Entorn TEST SMTP de captura, permisos i verificació E2E PAY→SIF→PDF→correu encara pendents.
