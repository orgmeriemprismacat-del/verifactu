# UC-002 — Confirmació de rebut manual, cua privada i recuperació

**Data:** 2026-10-17 (Europe/Madrid) · **Candidata propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) · **Base revisada:** `main@89859625f94629c56d83649cf7c62358a962f22d`.

**Estat:** IMPLEMENTAT EN BRANCA, PROVAT LOCALMENT EN PART, **NO INTEGRAT / NO ACTIVAT / NO DESPLEGAT**. UC-002 global PARCIAL. Les entrades HTTP del workspace continuen amb 503 incondicional; els mutadors GET retirats continuen en 410. Cap secret, flag ni paràmetre real modificat.

## Regla de negoci revalidada

El cobrament manual/transferència és un **CHARGE CONFIRMED** que ja té `UUID_PAYMENT`, una única assignació fiscal `INVOICE_PAYMENT` i un moviment `EXTERNAL_ALLOCATION` vinculat a la línia fiscal positiva de la matrícula. El SIF és l'únic escriptor econòmic. **Desar un cobrament i enviar-ne la confirmació són operacions diferents**. Una fallada de WEB o correu no pot registrar un segon CHARGE, modificar la factura o convertir una resposta HTTP ambigua en "no s'ha cobrat".

`CoursePaymentNotificationService` i el worker CURS de main són propis de cobrament Redsys i exigeixen `DS_ORDER`; no s'inventa cap ordre Redsys per cobraments manuals. Un missatge d'observacions/fraccionament procedent del modal legacy tampoc no és automàticament una confirmació de rebut. Aquest lot **no** modifica #969 (productor/worker CURS), #902 (PACK/REGAL), #929 (fraccions), #911 (reclamacions) ni #946 (projecció documental).

**Decisions:** DEC-GOV-2026-10-11-01 (registre immutable i separació estats), DEC-IDEMP-2026-10-12-01 (replay i referència), DEC-FRAC-2026-10-11-01/03/05 (factura abans de pagar, descomptes i traça de fons). No es proposa cap nou criteri fiscal: els casos d'altres receptors i excepcions queden **PENDENT VALIDACIÓ FISCAL** i en rutes especials.

## Recorregut de codi afegit

1. `ManualCourseReceiptNoticeService::preview`: SELECT de `payment_transaction`, `payment_allocation`, `factura`, `factura_linia`, `fact_rels`, `enrollment_fund_movement` i `inscripcions` WEB. Només una matrícula ordinària, una factura ISSUED, una assignació exacta, un moviment CONFIRMED de fons, un origen INSCRIPCIO directe i una línia fiscal positiva coincidint amb `ID_FACTURA_LINIA`; qualsevol buit o ambigüitat falla tancat. No accedeix a `original/` ni `codi-drive/`.
2. `ManualCourseReceiptNoticePlan::build`: contracte pur, UUID estrictes, import de cèntims exacte, pagador/matrícula vinculats, correu WEB vàlid. Construeix una única clau `NOTIFY|MANUAL_COURSE_RECEIPT|PAYMENT:<UUID_PAYMENT>` i hash SHA-256 del destinatari i de la referència externa. No persisteix correu ni banc en text pla al payload d'outbox.
3. `ManualCourseReceiptNoticeService::queue`: transacció SIF pròpia amb `NotificationOutboxRepository::enqueue` i rollback per qualsevol error, sense iniciar cap cobrament, factura, PDF/QR o enviament. Reintentar l'encuatge reutilitza la mateixa identitat o dona conflicte material. No hi ha cua automàtica per un cobrament silenciós; és **opt-in** explícit.
4. `ManualCourseReceiptMailComposer::prepare`: valida el tipus/versió i torna a llegir font econòmica, titular i correu WEB abans de preparar el missatge, contrastant tot l'outbox i la referència bancària via hash. La plantilla diu que el rebut no garanteix haver liquidat tot el deute. No adjunta documents fiscals: són una altra operació de custòdia/permisos.
5. `ManualCourseReceiptDeliveryWorker::processOne`: inspecció per defecte, revisió del PENDING, preparació abans del claim, relectura després de claim exclusiu, SMTP només després de nou contrast. SENDING/FAILED/SENT/CANCELLED no es reenviaran automàticament. Si SMTP és ambigu, conserva SENDING per revisió; si falla abans del transport, es pot registrar FAILED_PRE_SEND. Transport `NotificationPhpMailerTransport` redirigeix a bústia QA en DEV.
6. CLI `queue-uc002-manual-receipt-notice.php` / `process-uc002-manual-receipt-notice.php`: exclusives de consola, inspecció per defecte, parella de BD real revalidada `sif_dev/web_dev`, `sif_pre/web_pre` o fixtures TEST `sif_test_uc002_notice/sif_test_uc002_notice_web`, producció prohibida; enqueue requereix `SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED=1` i enviament real només DEV amb `SIF_UC002_MANUAL_RECEIPT_SMTP_ENABLED=1` addicional. **Cap flag habilitada** ni credencial creada.

La consulta i el registre poden consumir `UUID_PAYMENT` que ja existeix després del commit; cap trucada de notificació crea `payment_transaction`. L'executor SMTP no corre en background, ni cap worker està programat o activat.

## Reproducció prevista (NO EXECUTAR sobre entorns reals sense autorització)

```bash
# Inspecció privada: read-only
php sif/scripts/queue-uc002-manual-receipt-notice.php UUID_PAYMENT
# Opt-in amb credencials/grants i autorització posteriors: només insereix outbox
php sif/scripts/queue-uc002-manual-receipt-notice.php UUID_PAYMENT --enqueue
# Simulació de compositor i destinatari: cap SMTP, cap claim
php sif/scripts/process-uc002-manual-receipt-notice.php UUID_NOTIFICATION
# --send NOMÉS és possible després d'habilitació DEV/QA separada; no s'ha executat.
php sif/tests/run-uc002-manual-notice-offline.php
```

## Proves de la continuació

**Proves realment executades localment (PHP 8.4.24, fonts exactes comprovades per Git blob SHA):**
- Pla pur i invariants: **23 PASS / 0 FAIL**.
- Servei SELECT/queue/rollback amb PDO simulat: **10 PASS / 0 FAIL**.
- Compositor i worker dry-run, canvis de destinatari, SENDING sense resend i bloqueig d'enviament: **9 PASS / 0 FAIL**.
- **Total 42 PASS / 0 FAIL**; tests dirigits en harness temporal, no suite del repositori complet. `php -l` dels quatre serveis materialitzats exactes: **PASS**.
- `sif/tests/run-uc002-manual-notice-offline.php`: **21 escenaris escrits a #903, encara NO EXECUTAT en el checkout remot complet**. No traslladar els 42 casos del harness com si fossin un PASS d'aquest runner.

**NO EXECUTAT:** MySQL 8/InnoDB dues connexions, outbox real, grants WEB SELECT-only, enviament QA, SMTP, pàgina autenticada/rol/CSRF/HMAC, navegador, entrades 503, flags, migracions, producció, PR completa i GitHub Actions verd. L'error de runner Actions pre-step conegut tampoc no és prova d'una regressió funcional.

## Procedència, regressions i límits

- Reutilitza `NotificationOutboxRepository`, `NotificationOutboxDeliveryService`, `NotificationPhpMailerTransport` i `SifException` ja integrats; cap modificació compartida.
- La projecció econòmica ordinària WEB, l'ACK estricte, el ledger, la idempotència i la recuperació de postcommit continuen sent responsabilitat de #903.
- Els nous serveis, CLI i runner són **nous canònics en #903**, no una restauració de fonts legacy. No hi ha escriptura fiscal antiga ni modificació d'`original/`/`codi-drive/`.
- **SUPERADA PER aquest lot:** l'absència total d'un contracte separat per a la confirmació de rebut manual sense DS_ORDER. **NO SUPERADA:** el modal save/send, la connexió de la notificació a una acció intranet autenticada, la publicació de l'endpoint, les proves d'entorn, el tractament PACK/GRUP/USOC/UC-023/024 i la validació de fiscals especials.
- Un canvi d'email després d'encuar es considera REVIEW i no envia el mateix correu a una altra persona; cal valoració operativa abans de reenviar.
- Rols reals, destinataris, consentiments, etiquetatge de plantilles, FKs/migracions existents i cutover són portes independents abans de cap GO.

**Dictamen:** documentació + codi preparats en PR #903. UC-002 **NO ACABADA**, sense merge ni desplegament.
