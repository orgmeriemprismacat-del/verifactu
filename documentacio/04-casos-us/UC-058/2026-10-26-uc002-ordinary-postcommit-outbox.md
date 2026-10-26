# UC-002 → UC-047 → UC-058 · Rebut ordinari després del COMMIT (26/10/2026)

## Problema i decisió aplicada

La PR [#1243](https://github.com/orgmeriemprismacat-del/verifactu/pull/1243) proposava afegir `SifInternalApiClient::queueManualReceiptNotice()` apuntant a `/api/payments/manual-notice.php`. **L'endpoint ja existeix a `main`** (blob `d3a9868475c4b8fb91bb09d6df19e57e54bd4bab`), i és un adaptador HMAC sobre el mateix `ManualCourseReceiptNoticeService`, però manté **503 incondicional abans d'autenticació, SQL o cua**. La crida proposada a #1243 no es troba al client d'Intranet integrat a `main`: importar-ne només la crida continuaria produint 503 i no faria automàtic el rebut postcommit. Existeixen, però, l'API HMAC **canònica** `sif/public/api/payments/register.php`, la projecció UC-002 de WEB després del COMMIT, el journal versionat UC-047 i el servei privat/worker de rebut manual UC-058.

**Decisió d'implementació (sense regla funcional nova):** reutilitzar **aquests** serveis i connectar un consumidor postcommit en la mateixa API SIF existent, només per un CHARGE manual ordinari amb **una sola factura F1/A, una inscripció i un moviment de fons original**. No crear ni activar un **segon** endpoint; preservar el `manual-notice.php` existent en 503, sense segona factura, segon CHARGE, SMTP inline, canvi de receptor o sortida de la barrera 503 d'Intranet. Aplica la decisió vigent [DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01](../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md), mantenint els tipus de notificació diferents de les notes `SAVE_SEND`.

## Implementació exclusiva en candidata #1331

1. `register.php` continua executant **un sol** `PaymentActionGateway::run`. Només dins la branca `$uc002Pilot`, després del COMMIT, crida l'únic projector monetari `Uc002WebPaymentProjectionRuntime` i un nou **orquestrador sense propietat monetària**, `Uc002OrdinaryManualReceiptPostcommitRuntime`. Qualsevol `Throwable` posterior al COMMIT retorna estat de notificació `PENDING` i el cobrament original continua confirmat.
2. L'orquestrador només treballa sota SIF `development|test|preproduction` i `SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED=1`, `SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED=1`, `SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED=1` i `SIF_UC047_WEB_WRITE_ENABLED=1`. **Cap flag s'ha activat.** El pilot ordinari i la projecció WEB segueixen tenint les seves pròpies barreres.
3. Abans de tocar el journal: verifica l'ACK SIF original, `UUID_PAYMENT` canònic, identitat d'idempotència servidor `INTRANET|PAGAMENT|COMMAND:...`, tipus CHARGE, origen i referència bancaris/manuals, una assignació `INVOICE_PAYMENT`, factura idèntica al resultat WEB, imports decimals exactes sense duplicar i **una sola inscripció projectada** amb import positiu.
4. Per no duplicar UC-047, `Uc047PostcommitInvoiceSummaryRuntime` permet un *flow gate* constant i restringit. Manté el flag UC-023 anterior com a predeterminat, però accepta només el nou `SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED` per a aquesta ruta. Reutilitza `LegacySyncService::refreshPaymentSummaries` i exigeix el **`UUID_PAYMENT` original** i exactament un resum `VERIFIED`. No es canvia la font ni la semàntica del journal.
5. Només després, `ManualCourseReceiptNoticeService::queue` resol amb compte WEB **SELECT-only** el destinatari, revalida CHARGE, assignació, `enrollment_fund_movement`, factura F1/A i receptor/hash original; reutilitza `NotificationOutboxRepository` idempotent. Resultat només `QUEUED_OR_REUSED` (no enviat) o `PENDING`; `SENDING/SENT` reutilitzats no impliquen nou SMTP.
6. `SifInternalApiClient` d'Intranet **no necessita una nova ruta**. Manté el POST de cobrament existent i les barreres HTTP 503/410/flags OFF. `SAVE_SEND` de notes continua `HOLD_POLICY`, separat.

## Codi i proves preparades

## Represa del mateix cobrament després d'un ACK perdut

A més del camí en línia de `register.php`, el **CLI original privat** `sif/scripts/recover-uc002-web-payment.php` conserva `--list` i `UUID_FACTURA` com a consultes sense escriptura. Amb `UUID_FACTURA --apply` i un `OrdinaryEnrollmentPaymentProjection::sync` confirmat, reprèn *per cada `UUID_PAYMENT` SIF confirmat* el mateix `Uc002OrdinaryManualReceiptPostcommitRuntime`.

Els camps d'origen no venen d'un navegador: es llegeixen de `payment_transaction` i `payment_allocation` (`IDEMPOTENCY_KEY`, `BANK_NAME`, referència, mètode, import, UUID_PAYMENT, factura). La consulta SIF de detall disposa de `LIMIT 101`, i qualsevol lot de més de 100 rebuts es rebutja **abans** d'obrir un writer WEB, sense truncar-ne silenciosament la història. El runner existent `sif/tests/run-uc002-web-projection-cli-offline.php` incorpora un cas sintètic `oversized`, preparat però **no executat** en aquest HEAD. El resum/avís només es consumeixen sota els mateixos flags privats OFF; si hi ha més de 100 rebuts, import incert o dependències postcommit absents, es retorna `PENDING` sense repetir CHARGE/F1/SMTP. El constructor, el journal i l'outbox postcommit estan **aïllats de l'ACK WEB ja confirmat**. Les execucions, permís del writer i MySQL estan ajornats a #1239.


- `sif/src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php`: orquestració sense escriptor fiscal o SMTP.
- `sif/public/api/payments/register.php`: consumidor després de l'ACK de WEB i del COMMIT SIF, envoltat d'un `catch (\\Throwable)` específic.
- `sif/src/Service/Uc047PostcommitInvoiceSummaryRuntime.php`: gate UC-002 restringit sense alterar l'UC-023 predeterminat.
- `sif/config/pay-domain-deployment.json`: un fitxer executable nou afegit al paquet PAY sense eliminar-ne cap altre.
- `sif/tests/run-uc002-ordinary-postcommit-notice-no-db.php`: proves preparades amb PDO sentinella i callbacks injectats: flags OFF, una sola matrícula, import/cobertura, UUID originals, resum UC-047 `VERIFIED`, `SENT` reutilitzat, `SENDING` fals, excepcions i no SMTP/CHARGE.
- `sif/tests/Contract/uc002-023-047-058-code-wiring-pure.php`: regressió estructural del cablejat i manifest.

**NO EXECUTAT:** lint i proves natives PHP, 24 suites UC-002, MySQL8/DDL, HTTP/HMAC/ACL, concurrència, SMTP sink, DEV/FTP o E2E. L'evidència estàtica de GitHub, si és verda, només verifica predicats de font; no prova la integració econòmica. Proves d'entorn ajornades per [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## Dependències i límits

Aquesta composició tanca **el cablejat de codi candidat** del rebut manual ordinari, però no totes les variants de UC-058, ni l'operativa activa d'UC-002, ni `SAVE_SEND` (#1237), ni les candidates divergents de #946. Provar després dues sessions, mateixa clau idempotent, ACK perdut, import mixt, multiinscripció, nota sense SMTP, resposta de resum parcial i outbox `SENDING` ambigu. No fusionar fins a reconciliació selectiva amb `main`, comprovacions i autorització explícita; cap modificació de `original/` o `codi-drive/`.
