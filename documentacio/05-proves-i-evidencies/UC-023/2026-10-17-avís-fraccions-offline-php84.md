# UC-023 — Proves natives PHP del contracte d'avís de fraccions (17/10/2026)

**Tipus:** regressió local amb fonts PHP byte-idèntiques de la PR propietària #903. **Entorn:** PHP CLI 8.4.24, sense connexió MySQL, HTTP, DNS, HMAC real ni SMTP. La prova no ha modificat cap BD ni cap entorn extern. Correspon a la implementació de `MANUAL_INSTALLMENT_RECEIPT`, no a l'emissió d'una F1 ni a tot el lifecycle de l'UC.

## Identitat exacta dels fitxers executats

S'han recuperat per l'accés autenticat al repositori, materialitzat com a còpies selectives locals i contrastat amb `git hash-object`. Els **quatre blobs de producció** verificats coincideixen exactament amb els publicats a GitHub a la branca #903:

| Fitxer | Git blob SHA |
| --- | --- |
| `sif/src/Service/ManualCourseReceiptNoticePlan.php` | `00bdba4975f0a8f506a4b6e20d32aacd1a708972` |
| `sif/src/Service/ManualCourseReceiptNoticeService.php` | `d8eb308c75d3dc1acebc744aac42df9a98c0dac6` |
| `sif/src/Service/ManualCourseReceiptMailComposer.php` | `c42f31dd923317fb47e95155cd94b086f9b06003` |
| `sif/src/Service/ManualCourseReceiptDeliveryWorker.php` | `940c3c286b2223b1b7b97988e0027d254da45199` |

`php -l` dels quatre: **PASS**, sense errors de sintaxi. Els fitxers auxiliars `SifException`, `StrictMoneyCents`, `UuidGenerator`, `NotificationOutboxRepository`, `NotificationOutboxDeliveryService` i `NotificationMailTransportInterface` eren **dobles mínims aïllats**; els PDO, el correu i l'outbox també estaven simulats. Els executors locals no són la suite completa versionada al repositori.

## Resultats

| Conjunt executat | PASS | FAIL | Abast |
| --- | ---: | ---: | --- |
| `ManualCourseReceiptNoticePlan` | 20 | 0 | Template diferenciat, imports, hash/PII, clau immutable, sèrie F1, origen, rol econòmic, tipus CHARGE i bloqueigs |
| `ManualCourseReceiptNoticeService` | 15 | 0 | Lectures PDO simulades, factura/lot, descomptes negatius, família rectificada, multiinscripció, 503 opt-in i rollback simulat |
| `ManualCourseReceiptMailComposer` | 9 | 0 | Relectura d'outbox i matrícula, assumpte fracció, protecció de destinatari, referència, import i estat |
| `ManualCourseReceiptDeliveryWorker` | 12 | 0 | Dry-run, terminal sense reenviament, 403 sense flags, not-due, rectificativa i destinatari canviat |
| **Total local acotat** | **56** | **0** | No són proves de BD real o enviament SMTP |

La primera execució dels tests del compositor amb un PDO doble incomplet va donar dos errors de destinatari: el doble havia retornat `ID` en lloc de `CORREU` per `SELECT CORREU`. S'ha corregit **només el doble de prova local**, reproduint la projecció de columna que ja té el runner versionat de #903. La repetició completa del compositor ha acabat **9 PASS / 0 FAIL**, amb els fitxers de producció sense cap modificació addicional.

## Proves versionades i pendents

El runner `sif/tests/run-uc002-manual-notice-offline.php` de #903 també inclou regressions UC-023 de mateix contingut funcional, però **no s'ha executat el runner versionat complet** en aquest tall. Els resultats d'aquí proven directament els quatre fitxers exactes sota dobles locals, no la combinació real amb el repositori ni el motor MySQL.

**NO EXECUTAT:** MySQL 8/dues connexions, bloquejos transaccionals reals, notificació outbox persistent i intents SMTP, GET/POST darrere del 503, sessió/ACL/CSRF/HMAC reals, navegador autenticat, DEV/PRE/PROD, PDF/QR/AEAT, dades històriques i canvi de flags. CI de GitHub amb jobs sense passos: no és test funcional acreditat.

**Prohibicions preservades:** cap mail real, cap nou CHARGE, cap backfill de fons, cap F1, cap migració, cap merge i cap activació. No declarar la UC global acabada a partir d'aquest resultat.
