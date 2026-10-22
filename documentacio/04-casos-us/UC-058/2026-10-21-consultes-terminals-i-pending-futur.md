# UC-058 · Consultes terminals històriques i PENDING futur sense efectes

**Data:** 21/10/2026. **Propietari:** [PR #969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), només en branca; **main revisat** `917a77c4c9e3547e31fae4ad6826cbf01428d0f2`. **Abast:** exclusivament el CLI privat `sif/scripts/process-course-notification-outbox.php` i els seus tests. No modifica el productor CURS, el servei canònic de `claim`, els escriptors fiscals, cap taula o flag.

## Defectes de codi comprovats

**Consulta terminal:** `loadCourseNotification` exigia `UUID_FACTURA` i `UUID_PAYMENT` abans de saber si una notificació era `SENT`, `SENDING`, `FAILED` o `CANCELLED`. Una fila històrica legítima amb una d'aquestes dues columnes absent no podia ni informar el seu estat, tot i que l'operació no pretén enviar res. Això contradeia el contracte de consulta terminal sense dependències WEB/SMTP integrat a #951.

**PENDING futur:** la invocació amb UUID explícit d'una fila `PENDING` amb `NEXT_ATTEMPT_AT` futur podia arribar a validar destinatari, requerir flags i preparar PHPMailer abans que `NotificationOutboxDeliveryService::claim()` retornés `NOT_DUE_YET`. Si WEB o SMTP estaven desconfigurats, reportava un error preclaim en lloc de l'estat que ja justificava no fer transport.

## Correcció selectiva a la mateixa #969

1. `loadCourseNotification()` continua comprovant `TEMPLATE_CODE=COURSE_PAYMENT_CONFIRMED` i `RECIPIENT_TYPE=ALUMNE`, però deixa de rebutjar un UUID de factura/pagament absent **en una lectura d'estat**. Els quatre estats terminals retornen sense WEB, PHPMailer, SMTP, `claim` ni canvi d'outbox. Un `SENDING` continua ambigu i no reintenta.
2. Per a **`PENDING` enviable**, tots dos UUID són **obligatoris immediatament després del guard terminal**, abans de versió/entorn/WEB. No es relaxa cap contracte de cobrament, idempotència, destinació o fiscalitat.
3. `loadCourseNotification()` llegeix ara `NEXT_ATTEMPT_AT`. Després de validar el `TEMPLATE_VERSION=v1`, si `NEXT_ATTEMPT_AT` és futur i **no** s'ha passat `--dry-run`, retorna `status=PENDING, reason=NOT_DUE_YET`, `ok=true`, només un UUID; sense WEB/SMTP ni side effects. Es compara amb `DateTimeImmutable('now', Europe/Madrid)`, exactament el domini temporal del `claim`. És una comprovació optimista: el **claim sota lock conserva l'autoritat definitiva** sobre el venciment.
4. `--dry-run` manté només `TEMPLATE_AND_RECIPIENT_ONLY`, encara que el missatge sigui futur; no prova pagament, PDF, enviament, permisos SMTP o dret a executar el claim.

## Regressions de branca escrites

- `sif/tests/run-uc058-worker-preflight-pure.php`: els quatre estats terminals amb `TEMPLATE_VERSION` històrica i UUID fiscals nuls; `PENDING` amb UUID de factura o de pagament absent, bloquejat abans de WEB; `NEXT_ATTEMPT_AT=9999-12-31 23:59:59.999999` amb `SIF_ENV=test` i SMTP OFF, retorn informatiu `NOT_DUE_YET` només amb dues observacions `SIF_OPEN/SIF_SELECT`; `--dry-run` futur encara executa els renderitzadors i no crea intents.
- `sif/tests/Contract/uc058-course-preclaim-pure.php`: ordre dels guards terminals, UUID fiscals PENDING, versió, venciment, entorn i transport; comprovació que el loader només selecciona identificadors però no els exigeix abans del guard terminal; ús d'Europe/Madrid i del mateix token `NOT_DUE_YET`.
- No s'ha alterat `NotificationOutboxDeliveryService::claim()`, que ja tenia el guard `NEXT_ATTEMPT_AT > nowMadrid` després de bloquejar la fila.

**Verificació real:** 17 comprovacions estructurals JS/V8 sobre els blobs GitHub han donat PASS, no equivalent a execució PHP. **NO EXECUTAT per ajornament exprés:** PHP lint i runners PHP, MySQL/concurrència, Node, SMTP fake en PHP o real, Redsys, AEAT, E2E, hosting i builder PAY.

## Propietat i límits

L'inspector genèric #1020 ofereix també una lectura read-only per UUID independent de CURS; el canvi aquí millora el comportament operatiu del worker CURS sense reutilitzar, exposar o duplicar la CLI de #1020. El manifest PAY de #1020 i l'issue #1165 continuen tenint el seu propi gate de release. `original/` i `codi-drive/` no es toquen.

**Estat:** correcció implementada a la candidata #969, sense merge a main, DDL, flags, SMTP, FTP o desplegament. Validació nativa/entorn segueix NO-GO.
