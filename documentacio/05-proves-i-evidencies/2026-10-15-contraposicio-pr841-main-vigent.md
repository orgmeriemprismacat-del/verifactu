# Contraposició PR #841 ↔ main real (15/10/2026)

**Tall auditat:** `main=d3a7f647770f2b9995502af99eb3f537f4d0399d`; PR #841 `head=12383c9009d3e1a744bf3d47df5f2bcd7e7ca09f`; merge-base `f2011c08ab8af548de5116aacd4db5f96a3efb58`. Comparador GitHub: **37 commits exclusius a la branca i 305 a main**. Els **15 paths de la PR són nous** (cap path exactament coincident a main). Això **no** descarta regressions semàntiques; no implica cap merge provat.

**Estat:** REVISAT CONTRA CODI `main` / NO-GO de merge directe / cap canvi de configuració, SMTP, DB, FTP o main autoritzat per aquesta auditoria. Aquesta anàlisi no és una nova decisió aprovada ni una prova funcional.

## Solapaments detectats en codi

| Aspecte | main (constatat) | Candidat #841 | Acció necessària |
| --- | --- | --- | --- |
| `notification_outbox`, `notification_delivery_attempt` | `sif/src/Repository/NotificationOutboxRepository.php` i `sif/src/Service/NotificationOutboxDeliveryService.php` implementats | Reutilitza contracte | Conservar les dues classes de main, sense fork |
| Consumer CURS | `sif/scripts/process-course-notification-outbox.php` selecciona `COURSE_PAYMENT_CONFIRMED`, valida hash i reclama via `NotificationOutboxDeliveryService` | `PrivatePaymentNotificationWorker` inclou el mateix template | **No tenir dos consumers actius**. Elegir propietari únic; mantenir l'existent o substituir-lo explícitament després de comprovar paritat |
| PHPMailer | `sif/vendor/phpmailer/src` ja a main i `sif/tests/pay-phpmailer-runtime.test.php` | `NotificationPhpMailerTransport` demana `SIF_NOTIFICATION_PHPMAILER_SRC` | Reutilitzar el vendor PAY ja desplegable; evitar segona configuració de ruta o còpia WEB |
| Secrets SMTP | El consumer existent llegeix `SIF_SMTP_HOST`, `PORT`, `USERNAME`, `PASSWORD`, `FROM_EMAIL`, `ENCRYPTION`, `REPLY_TO` | El nou llegeix `SIF_NOTIFICATION_SMTP_*` | Reconciliar els dos contractes abans del cutover; les credencials de BD de cada entorn són independents |
| Seguretat de correu DEV | Worker CURS envia exclusivament a `SIF_DEV_SMTP_TEST_RECIPIENT` si `SIF_ENV=development`; WEB usa mock/redirect | `--send-real` en development pot apuntar a destinatari real (no hi ha redirect obligatori) | **Bloqueig P1 de seguretat:** implementar sink/redirect i impedir enviament d'alumnes reals en DEV |
| Reserva/bescanvi REGAL | Endpoints signats `gifts/reservation/notifications.php` i `gifts/redemption/notifications.php`; WEB fa claim/complete | Templates i runner alternatius, amb flag `SIF_NOTIFICATION_GIFT_DELIVERY_CUTOVER` | No assumir propietat doble; no activar flag fins a desactivar sender WEB i validar contingut real de 2+6 correus |
| Compra REGAL | `GiftPaymentNotificationService` crea `GIFT_PAYMENT_CONFIRMED`; `RedsysGiftInvoiceService::issueSnapshot()` crida `issueInvoice()` abans de `giftEntitlements->issue()` i `giftNotifications->enqueue()` | Consumer amb plantilla i PDF | Aportació útil, però **enqueue no és dins el mateix commit de `issueInvoice()`**. Garantir replay/reconciliació d'outbox absent sense cobrar de nou |
| PACK per rebut | `PackPaymentNotificationService::enqueueSharedReceipt()` inclou `invoice_allocations` i no atribueix una única factura al rebut | Template `PACK_RECEIPT_CONFIRMED` cobreix múltiples factures | Conservar com a candidat; comprovar import en cèntims, múltiples receptors i guardas de document |
| PDF | Document worker separat; `factura_documents` READY | Consumer bloqueja fins `READY`, verifica SHA-256 | Contracte coherent com a política candidata, però el consumer CURS de main no té aquesta mateixa porta; cal unificar |
| Timeout / at-most-once | `NotificationOutboxDeliveryService` deixa `SENDING` ambigu | Respecta `SENDING`; reencua només `PRE_SEND_CONFLICT`; conciliació acceptació 250 | Recuperable per promoció selectiva, sense reintents SMTP automàtics |
| GRUP / USOC / TALLER | No s'ha identificat productor outbox de notificació de pagament canònic en els respectius serveis Redsys principals | Tampoc n'afegeix | No presentar aquests canals com a suportats pel nou transport |
| FTP | `sif/config/pay-domain-deployment.json` i `sif/scripts/build-pay-dev-overlay.cjs` ja exigeixen manifest complet de `sif/src/*.php` | Nous serveis PHP absents del manifest de main | **El generador de release fallaria** si es fusiona sense ampliar `sifFiles` (conservant les entrades main existents) |

## Riscos específics que no es resolen amb un merge mecànic

1. El mateix UUID `COURSE_PAYMENT_CONFIRMED` pot ser reclamat pel runner antic o nou. El lock evita duplicació ordinària, però el contingut del correu, destinatari de DEV i exigència del PDF dependran del worker guanyador. **No hi ha un únic contracte de lliurament**.
2. Les proves fake de #841 comproven serveis nous, no el consumer CURS executable existent. Cal una prova creuada de propietat única/compatibilitat.
3. En REGAL, persistir factura i després afegir outbox en una segona crida deixa finestra de caiguda. La tolerància a replay de Redsys no equival automàticament a prova que sempre es recuperarà l'outbox.
4. La PR és 305 commits darrere de main: un cherry-pick total, rebase o merge no examinat pot reintroduir contractes envellits. Aquest informe **no valida un cherry-pick**.
5. No hi ha execució acreditada de MySQL/SMTP capture/FTP ni CI útil (`steps=[]`), ni desplegament. No confondre `mergeable` intermitent de GitHub amb GO.

## Proposta de consolidació selectiva (pendent de validació)

- **Conservar exactament de main:** outbox, delivery service, vendor PHPMailer, worker CURS com a propietari provisional, configuració SMTP i redirect de DEV, manifest FTP vigent.
- **Promoure de #841 després de reconciliar:** compositor de `PACK_RECEIPT_CONFIRMED` i `GIFT_PAYMENT_CONFIRMED`, comprovació PDF READY/SHA, `NotificationPreSendRetryService` i `NotificationManualAcceptanceReconciliationService`, transport fake i casos de concurrència.
- **No activar/portar directament:** un segon consumer de CURS, configuració SMTP divergent, flags de REGAL sense cutover i plantilles de bescanvi sense paritat del correu antic.
- Crear candidata **des del nou `main`**, no superposar en bloc la #841 antiga. Afegir els fitxers `src` al manifest FTP actualitzat; provar que `build-pay-dev-overlay.cjs` genera paquet i que `sif/tests/run-payment-notification-tests.php` passa sobre `sif_test*`.
- Criteri GO mínim: 1 consumer per template i entorn, DEV només correu capturat, at-most-once davant 2 workers i acceptació SMTP incerta, document pendent→READY, no alteració de factura/CHARGE, evidència de CI i revisió de les plantilles REGAL.

**Traça:** [PR #841](https://github.com/orgmeriemprismacat-del/verifactu/pull/841), `sif/scripts/process-course-notification-outbox.php` (main), `sif/config/pay-domain-deployment.json` (main), `sif/scripts/build-pay-dev-overlay.cjs` (main), `sif/src/Service/RedsysGiftInvoiceService.php` (main), `web/tests/course_dev_smtp_redirect_test.php` (main). No modificar `original/` o `codi-drive/`.
