# UC-058 — Comprovació de propietat fiscal del rebut CURS abans d'SMTP

**Data:** 21/10/2026. **Implementació propietària:** PR [#969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), no a main. **Base de l'auditoria:** `main@ab6bed85cbab626661c80c9c4a422af69f9535a3`. Codi i regressions versionats; proves PHP nadiues i d'entorn ajornades, cap activació.

## Risc detectat

El guard `assertConfirmedCourseReceipt()` afegit anteriorment exigia `payment_transaction` `CHARGE/CONFIRMED/REDSYS`, amb `DS_ORDER`, `IDPAG`, `UUID_PAYMENT` i import exacte. **No contrastava la propietat fiscal del rebut**, és a dir, que aquell cobrament i la factura de la notificació pertanyessin a la matrícula concreta. Una fila d'outbox corrupta podia referir un cobrament real aliè i semblar apta per enviar correu.

El circuit autoritzat `RedsysCourseSettlementHandler::completeInTransaction()` registra `course_payment_fiscal_link` amb `DS_ORDER`, `ID_INSC`, `IDPAG`, `UUID_FACTURA`, `UUID_PAYMENT` i `IMPORT` en la liquidació SIF atòmica, **abans** de la projecció WEB i de l'`enqueue` de `CoursePaymentNotificationService` a través de `RedsysLegacySyncingProcessor`. És, per tant, la font canònica de propietat que cal llegir, sense inventar nous identificadors o decisions fiscals.

## Codi corregit dins la PR existent

Al mateix `sif/scripts/process-course-notification-outbox.php`, `assertConfirmedCourseReceipt()` conserva la comprovació de `payment_transaction` i afegeix un `SELECT` parametritzat:

`SELECT ID_INSC, IDPAG, UUID_FACTURA, UUID_PAYMENT, IMPORT FROM course_payment_fiscal_link WHERE DS_ORDER = ?`.

Exigeix fila existent i coincidència exacta amb `payload.inscription_id`, `payload.idpag`, `row.UUID_FACTURA`, `row.UUID_PAYMENT` i import convertit a cèntims enters. També verifica UUID canònic de factura. La consulta és read-only, no retorna o exposa dades fiscals al CLI.

La parella `CHARGE` + vincle fiscal s'executa dues vegades quan hi ha enviament real: **abans de claim** i **després de claim i de la relectura WEB/SIF, abans del primer `send()`**. El camí estable consulta l'outbox dues vegades i aquestes dues fonts fiscals dues vegades: sis SELECT SIF en total. És comprovació optimista, no transacció distribuïda SIF/WEB/SMTP.

Recuperació:
- Sense vincle, amb factura aliena, IDPAG o matrícula discordants, o amb import erroni **preclaim**, l'intent no es reclama i la fila queda `PENDING`; el lot registra error `PRECLAIM_FAILED` i continua segons decisió aprovada.
- Si el vincle canvia **postclaim** però abans d'SMTP, s'atura i completa `FAILED/PRE_SEND_CONFLICT` quan és possible, amb revisió manual. Si la compleció falla, persisteix `SENDING` com a estat conservador.
- Qualsevol `send() === false` o excepció després de l'handoff és `SENDING` ambigu, mai reintent automàtic.
- `--dry-run` només comprova plantilla i destinatari; no afirma validació fiscal i no consulta aquestes taules.

## Proves escrites, no executades

`sif/tests/run-uc058-worker-preflight-pure.php` amplia el PDO sintètic amb discriminació de `course_payment_fiscal_link` i comprovació del paràmetre `DS_ORDER`. Inclou casos de vincle absent, inscripció/IDPAG/factura/pagament/import discordants i canvi de factura posterior al claim; comprova el nombre de SELECTs en cada camí i que cap fallada anterior a SMTP invoqui la sentinella PHPMailer. `sif/tests/Contract/uc058-course-preclaim-pure.php` amplia el contracte de doble lectura, concordança i prohibició d'INSERT/UPDATE/DELETE/FOR UPDATE al helper.

**PASS únicament estructural:** comparació de posició de guards, SQL i assertions escrits als blobs GitHub. **NO EXECUTAT:** lint i runners natius PHP, MySQL/locks, SMTP fals en PHP, SMTP real, Redsys, AEAT, PDF/QR, builder PAY, hosting/FTP, E2E.

## Dependències i NO-GO operatiu

**Prerrequisit:** `course_payment_fiscal_link` i `payment_transaction` han d'existir i estar migrades en l'entorn real SIF. Codi present no demostra DDL aplicada. La manca de taula provoca error abans del claim (fail-closed), no autorització per crear-la des del worker. No tocar `original/` ni `codi-drive/`.

#1020 és el lector read-only complementari i té el manifest privat amb dues rutes declarades **només en candidata**; la issue [#1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165) continua bloquejant qualificació i integració del release. #903 rebut manual, #976/1099 GRUP i #902 ja integrada PACK/REGAL no es modifiquen.

**Estat:** protecció de propietat fiscal implementada **a #969**, sense proves nadiues/entorn ni merge, DDL, flags, SMTP, FTP o desplegament.
