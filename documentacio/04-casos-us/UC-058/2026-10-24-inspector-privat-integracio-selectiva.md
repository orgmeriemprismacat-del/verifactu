# UC-058 · Integració selectiva de l'inspector privat de notificacions

**Data:** 24/10/2026. **Main de partida:** `09ad726be7184097e29de0e2f993f39c643368e4`. **Font:** candidata [#1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221) HEAD `5307d5803e3f12e32498af8d522577d2a57af615` (propietària de la resta de la consolidació de la UC-058).

## Codi incorporat

- `sif/src/Service/NotificationOutboxStatusInspector.php` — Git blob `6b058ed2cd57db17af7dff7887e085c803e090ef`: `SELECT` d'un UUID de notificació i cinc intents com a màxim; exclou missatge, destinataris, dades SMTP i referència del proveïdor; `SENDING` i `FAILED` exigeixen revisió.
- `sif/scripts/inspect-notification-outbox.php` — blob `5440b7a9dc4e19a163541d45338d6b6eff286226`: CLI privada `PHP_SAPI=cli`, una notificació identificada explícitament i error sanititzat. No claim, reintent, emissió de rebut, SMTP, CHARGE ni F1.
- `sif/tests/run-uc058-status-inspector-pure.php` — blob `1bd9f647a4d8be2b88262f54d71d0cc0533567d2`: fake PDO SELECT-only; inclou límits i supressió de dades sensibles.

## Límits i dependències conjuntes

La promoció és **byte-idèntica**, sense alterar el productor de CURS, workers, manifest PAY, cron o polítiques de correu. Això deixa una eina d'inspecció al repositori, **no certifica que sigui present al hosting**. Requereix les taules `notification_outbox` i `notification_delivery_attempt` i el suport PHP/PDO del runtime. No s'ha executat la prova PHP del nou checkout en aquesta integració, ni consulta MySQL8 ni SMTP.

La notificació UC-058 només pot sorgir **després de CHARGE confirmat i persistit** i mai s'ha de confondre amb `SAVE_SEND` de notes de UC-002 (#1237). La completitud del circuit conjunt continua dependent de la fusió supervisada i regressió UC-002 #1218, UC-023 #1235/#1238, UC-047 #946/#976 i UC-058 #1221, així com l'acceptació ajornada #1239.

**Estat:** INSPECTOR IMPLEMENTAT a main després del merge; productor/worker i notificacions E2E encara NO-GO. Cap flag activat, SQL/DDL aplicat, SMTP real, FTP, pagament, AEAT o cutover.
