# UC-058 — Tancament de la implementació de codi de l'outbox vigent (26/10/2026)

**Estat d'aquest tall:** **IMPLEMENTACIÓ DE CODI TANCADA EN CANDIDATA PER ALS CONSUMIDORS ACTUALS ACOTATS**, **NO-GO de merge/desplegament**, proves funcionals ajornades #1239. No declarar implementació/lliurament universal de totes les famílies de notificació.

- Candidata: [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), reconciliada sobre `main@1cd9bfc12737c71e136ea03cd64bdfa88291f2b4`, commit de composició `0efe4f3c63167908a59cf66d38a177bb9ed92c4a`. Continua DRAFT/no merge.
- Font UC-047: [PR #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), **fusionada a main el 26/10/2026** (merge `bf529eff422da73372b4441a9e2944f9456cd4b8`). La candidata conserva els blobs actuals `LegacySyncService.php@179400a29c2f7229294065aa897426dd9c7593d4` i `RedsysLegacySyncingProcessor.php@af08f9c5f8c03b18fe6553ea60f7c4dbe79c23cd`, sense segona còpia propietària.
- Backup: `archive/uc058-1331-before-main1cd-20261026`. La composició és **només dins la branca #1331**. El manifest PAY actual reté 1.196 entrades SIF, 128 WEB i 690 WEB-runtime, i declara els dos helpers postcommit UC-002/023 sense duplicats.

## Recorreguts implementats i exclusivitat

| Família de missatge | Productor | Consumidor / propietat | Estat de codi |
| --- | --- | --- | --- |
| CURS `COURSE_PAYMENT_CONFIRMED` | `CoursePaymentNotificationService` | CLI privat `process-course-notification-outbox.php` | Present a main |
| PACK `PACK_PAYMENT_CONFIRMED`, `PACK_RECEIPT_CONFIRMED` | `PackPaymentNotificationService` | `PrivatePaymentNotificationWorker` | Present a main |
| GRUP `GROUP_RECEIPT_CONFIRMED` | `GroupPaymentNotificationService` | `PrivatePaymentNotificationWorker` | Present a main |
| Compra REGAL `GIFT_PAYMENT_CONFIRMED` | `GiftPaymentNotificationService` | `PrivatePaymentNotificationWorker` | Present a main |
| Canvi CURS USOC `COURSE_CHANGE_CONFIRMED` | Productor USOC propietari | `PrivatePaymentNotificationWorker` + compositor dedicat | Present a main |
| Validació USOC `USOC_VALIDATION_*_ALUMNE` | `UsocSecretaryNotificationPlan` | `process-usoc-secretary-notifications.php` | Present a main |
| Rebut manual `MANUAL_COURSE_RECEIPT` i fracció `MANUAL_INSTALLMENT_RECEIPT` | `ManualCourseReceiptNoticeService` després de COMMIT | `ManualCourseReceiptDeliveryWorker` i CLI privat | Composat a #1331 |

La ruta de pagament única SIF conserva `PaymentActionGateway`; WEB `PROJECTED` no és evidència suficient per enviar un rebut: cal UC-047 `VERIFIED` del mateix `UUID_PAYMENT` i comprovació del receptor/factura original. El recuperador UC-023 (màxim 100 rebuts) no crea F1 ni CHARGE. Les excepcions de postcommit conserven `retry_payment=false`. El worker revalida contingut i destinatari després del claim; `SENDING` incert no es reenvia.

**Exclusions conscients del consumidor SMTP genèric:** reserva REGAL `GIFT_RESERVATION_*` i bescanvi `GIFT_REDEEM_*` tenen fronteres pròpies WEB/API i necessiten cutover separat; `NOVICE_DECISION_*` pertany a la coordinació/autorització del flux de docent novell UC-111. No s'han activat ni improvisat transportadors duplicats en UC-058; **el lliurament final d'aquestes famílies no queda certificat aquí**. `SAVE_SEND` de notes d'UC-002 és una comunicació diferent (#1237). TALLER/REGAL especials romanen en els seus fronts; no es consideren notificacions acreditades perquè existeixi una fila a l'outbox.

## Proves i estat executable

- **23/23 PASS estructurals JS/V8**, comprovats contra blobs de GitHub d'aquesta composició: [evidència](../../05-proves-i-evidencies/UC-058/2026-10-26-coverage-implementation-structural.json). Verifiquen connexió productor/consumidor, exclusivitat, límit 100, UC-047 OFF/ON, guards BEGIN/claim, DEV QA i manifest; **no executen el PHP de producció**.
- **Contracte PHP nou:** `php sif/tests/Contract/uc058-active-template-coverage-no-db.php`, només lectura de fonts; NO EXECUTAT nativament.
- **Gate offline nou de 12 suites:** `php sif/tests/run-uc058-implementation-offline.php`; només tests de font i PDO fals, sense SMTP/BD. **NO EXECUTAT en aquest HEAD**, pendent de checkpoint PHP 8.4 i #1239.
- **Històric separat UC-047:** #946 documenta 247 PASS PHP/0 FAIL i gate offline abans de la composició, no és un PASS del nou HEAD #1331.
- **NO EXECUTATS / NO ACREDITATS** per a aquesta candidata: `php -l` complet, gate de 12 suites, tests natius de PHP contra checkout complet, MySQL8, dos workers concurrents, HTTP/HMAC/CSRF, SMTP fake/QA, builder PAY, Redsys TEST, E2E, DEV/FTP. El no haver-los executat no significa que hagin fallat ni que hagin passat.

## Criteri de tancament i frontera de responsabilitats

**Documentat:** SÍ. **Implementat en codi per als recorreguts indicats:** SÍ, en candidata #1331. **Integrat a main el tram manual/composat:** NO. **Provat en el nou HEAD:** només controls de font; proves PHP ajornades. **Verificat DEV:** NO. **Desplegat:** NO.

**No declarar global UC-058 100% desplegada ni universalment lliurada.** El codi de la família actual de rebuts ja està preparat per a les proves de DEV; les excepcions de titularitat de REGAL/UC-111 i les dependències de pantalla/canals conserven propietaris diferenciats. No fer merge a main, flags ON, SMTP real, DDL, FTP, AEAT ni cap reprocessament bancari per aquesta auditoria.
