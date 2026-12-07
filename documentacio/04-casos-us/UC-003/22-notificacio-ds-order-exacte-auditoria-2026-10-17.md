# UC-003 — Auditoria selectiva i DS_ORDER exacte al registre de notificacions (17/10/2026)

## 1. Tall, decisions i abast real

- Repositori: orgmeriemprismacat-del/verifactu.
- Main inicial de l'auditoria: `e61fb18b00840cf59219fb6d20077e73304e186c`. Base exacta de la branca: `main@3b1f78a1ce1bd832d1c7702a83570335a4ae4eda`. La branca no equival a main ni a cap entorn desplegat.
- Fitxer canònic adaptat: `sif/src/Repository/RedsysNotificationRepository.php`, blob `e71ab197f16c14bdda6c663bb3e36b1b052cab64` → `f3b36682c0ef3013c0392319ba9341e898ac4e92`.
- Regressió nova: `sif/tests/run-uc003-notification-order-exact-no-db.php`, blob `e93b394bb9c6b69bc83d609122c50805b54c7485`.
- Evidència reproduïble, local i sense BD: [evidencia-notification-order-exact-2026-10-17.json](evidencia-notification-order-exact-2026-10-17.json).
- Regles consultades: `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/README.md`, registre canònic i protocol `DEC-GOV-2026-10-11-01`, `DECISIONS-FRACCIONAMENT-2026-10-11`, i els dossiers històrics UC-003. No s'aprova ni es canvia cap criteri comercial/fiscal.

**Objectiu únic del delta executable:** fer que la consulta de la notificació autenticada i la recuperació de duplicats per error SQL 1062 exigeixin el mateix identificador bancari signat `DS_ORDER` **byte a byte**. No és una nova via de cobrament, ni una migració de l'esquema, ni una reescriptura del worker.

## 2. Recorregut contrastat: entrades → efectes → sortides

1. WEB crea/prepara el checkout i demana a PAY/SIF una intenció: `redsys_payment_intent` conserva `DS_ORDER`, import, moneda, terminal, origen i instantània. El navegador pot tornar a WEB; **el retorn no confirma un cobrament**. Les rutes i lògica WEB continuen sota els fronts dels canals, no es traslladen en aquest lot.
2. Redsys fa POST servidor a servidor a `sif/public/api/redsys/callback.php`. `RedsysSignatureValidator` verifica signatura i configuració. La custòdia del callback bancari signat (`RedsysSignedCallbackEvidenceRepository`) és independent de la liquidació econòmica; la ruta de revisió de clau retirada/anomalies pertany a UC-051 (#968).
3. `RedsysCallbackService::receiveAuthorizedCallback` valida els camps, llegeix l'intent sota transacció, compara `DS_ORDER` exacte, import en cèntims, moneda i terminal; rebutja identitats discordants. Un primer callback VALIDATED vàlid passa a `RedsysNotificationRepository::recordReceived` i crea, com a màxim, un `redsys_callback_queue` associat. Una denegació queda ERROR sense feina de liquidació; una autorització caducada/no PENDING queda REVIEW amb incidència.
4. Un 1062 en `redsys_notifications` recupera la fila per `DS_ORDER` i contrasta import, resposta, moneda, terminal, versió de signatura i hash; el **mateix** callback pot ser idempotent. En el main anterior, aquesta relectura i el `findByDsOrder(..., true)` del servei feien només `WHERE DS_ORDER = ?`: col·lacions SQL insensibles a caixa poden retornar `1234abcd` en demanar `1234AbCd`. El nou repositori afegeix `AND BINARY DS_ORDER = BINARY ?` i envia l'ordre dues vegades, també en `FOR UPDATE`. Es manté el predicat indexable precedent i es preserven les signatures públiques.
5. L'operador/cron invoca `sif/scripts/process-redsys-callback-queue.php` amb `worker-id` i opcionalment `--ds-order`. `RedsysCallbackQueueRepository` recupera jobs obsolets i fa claim transaccional `QUEUED/RETRY → PROCESSING` amb `LOCKED_BY + ATTEMPTS`. La recuperació per ordre compara la identitat en binari; el reaper no ha de robar un lock de sessió viu.
6. `RedsysCallbackWorker` adquireix el lock MySQL de l'ordre, torna a comprovar el claim **abans** dels efectes, i `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle` impedeix liquidar evidència conflictiva/revocada. `RedsysCallbackDispatcher` despatxa `CURS / PACK / GRUP / REGAL / USOC_ALUMNE` als handlers configurats al CLI, inclòs el camí específic de deute retirat quan està configurat. El càlcul fiscal i el pagament pertanyen als serveis SIF corresponents; UC-004 prèvia i fraccions han d'evitar una segona factura/CHARGE.
7. El processador postcommit `RedsysLegacySyncingProcessor` sincronitza les projeccions WEB/llegat, la relació factura/pagament i l'outbox de notificacions que siguin aplicables, amb reexecució idempotent. Documents fiscals privats, PDF/QR, AEAT i SMTP són serveis/consumidors posteriors, **no** efectes atribuïbles a la resposta HTTP de Redsys ni acreditats aquí.
8. La cua només passa a `PROCESSED` amb `ok === true`, `uuid_factura` i `uuid_payment` vàlids i contracte del classificador; `fiscal_status` conserva la projecció fiscal. L'UPDATE terminal també exigeix `STATUS=PROCESSING`, `LOCKED_BY` i `ATTEMPTS`. Els errors funcionals/definitius acaben a INCIDENT amb journal; errors recuperables a RETRY amb esperes 1/5/15/60 minuts; el claim obsolet no pot canviar l'estat del nou propietari.

**Error residual conegut que no toca aquest lot:** una excepció de `RELEASE_LOCK` abans o després de `markProcessed` podia induir una segona transició contradictòria al `catch` general del worker. La PR propietària [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) conté la correcció i el runner de 10 casos; **continua en branca**, no es torna a implementar aquí. La recuperació manual d'un INCIDENT no queda habilitada per aquest document.

## 3. Procedència i classificació dels fitxers necessaris

| Fitxer / relació | Procedència contrastada i estat | Acció |
| --- | --- | --- |
| `sif/src/Repository/RedsysNotificationRepository.php` | Canònic en main; defecte de frontera exacte reproduït. No hi ha un front propietari coincident entre #1043, #968, #976 o #966. | **ADAPTAT en aquesta branca:** només predicat BINARY i segon binding; cap nou efecte fiscal. |
| `sif/tests/run-uc003-notification-order-exact-no-db.php` | No existia a la base; prova sobre classe real amb PDO simulat. | **NOU / PENDENT DE PROMOCIÓ** fins a integració autoritzada. |
| `sif/public/api/redsys/callback.php` i `RedsysSignatureValidator.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` i `9bdcb779cfc40b205ee7330674596a3560605bb8` a main inicial; #968 és propietària del receptor/anomalies. | **JA CONSOLIDATS** en aquest perímetre; no duplicats. |
| `RedsysCallbackService.php` / `RedsysSignedCallbackEvidenceRepository.php` | Blobs `fbbbe4430615c08f9d7e659bae877c82e54a1221` / `b96637a22f49f4252aff313ed9676ae888a46671` contrastats. | **JA CONSOLIDATS**, revisió estàtica, E2E pendent. |
| `RedsysCallbackQueueRepository.php`, `RedsysWorkerResultClassifier.php` | Blobs `2d46056012135c5a491ce6d4b0ce82dbe69f9042` / `05e865b069ee58a59d9d72e2f00843bae073d105`; correccions de #1014 integrades. | **JA CONSOLIDATS**, cap nova còpia. |
| `RedsysCallbackWorker.php` | Blob main `9ed38792d5c23dbac187b4b8b2e27320b38388e6`; #994 integrat; postterminal #1043 no integrat. | **JA CONSOLIDAT + PENDENT DE PROMOCIÓ #1043**. |
| `sif/scripts/process-redsys-callback-queue.php` | Blob main `8d05b39845751d936058ed3b21fbce33f5613c08` i CLI integrat #901; #976 conserva la propietat dels canvis concurrents. | **JA CONSOLIDAT** per aquest recorregut; sense duplicar CLI. |
| `sif/config/pay-domain-deployment.json` | Main observat posteriorment `2f9595d5...`, blob `ec313701ccb289f3f2db05cade8525830b56fbe8`: 908 entrades SIF i 124 WEB; la llista exacta del runner `run-uc003-release-manifest-contract.php` (blob `b3b87c1770638e055b78d447200a68eb8b30d496`) dona **23/23 paths de nucli + 2/2 de projecció = 25/25 declarats, 0 omissions i 0 duplicats** en comparació estàtica. No s'ha executat el runner PHP ni el builder. #976 és front propietari. | **JA DECLARAT per al subconjunt revisat**; builder complet NO EXECUTAT. |
| `web/inc/SifPaymentIntentClient.php` i `web/inc/apiRedsys.php` | Main i ambdues còpies drive tenen respectivament el mateix blob `92cfc8cf05d3e21fcef95b82ee4905db71938b2b` i `d1bd132bfb63ebd8abcd7658c62e28570f2096fa`. | **JA CONSOLIDATS byte a byte**. |
| `web/realitzaPagamentAutomatic.php`, `web/pagina_efectuar_pagament_automatic.php`, `web/respostaOkPagamentAutomatic.php` | Els blobs de main `25dec43354acb7d369650c93e8800129b2ee87d4`, `361cfe89ca969c24c8742a84da45db31609c5d6e`, `cceb8dc3f434d7c5797298f16b5252b76f3fe74f` difereixen dels drive/original: el canònic conté la separació actual WEB/PAY i guards. | **ADAPTATS prèviament / PRESERVATS**; no restaurar escriptures fiscals ni callback llegat. |
| `codi-drive/pay-prisma-cat-canvis-verifactu/*`, `codi-drive/web-actual/*`, `original/web/*` | Referències de comportament i origen, no PAY/SIF canònic ni prova del desplegat. | **SUBSTITUÏTS per al flux fiscal nou**; immutables, cap promoció en bloc. |
| Dependències transversals PACK/GRUP/REGAL/USOC, PDF/SMTP/AEAT i manifests d'altres canals | Integració de totes les variants no exercitada E2E, PR propietàries actives. | **PENDENT DE DETERMINAR** per al tancament transitiu total; no declarar absència ni completitud. |

La diferència entre drive/original i web/sif canònics **no** és un error per si sola; les millores de main i el desacoblament fiscal prevalen sobre el llegat. Ni `original/` ni `codi-drive/` s'han modificat.

## 4. Proves, contraprova i límits

- **Prova negativa executada** contra els bytes exactes del repositori anterior (SHA Git verificat `e71ab197...`), PHP CLI 8.4.24, PDO sense connexió amb col·lació CI simulada: **5 PASS / 6 FAIL, exit 1 esperat**. Les sis fallades demostren el predicat/binari i el replay incorrecte, no sis incidències de producció.
- **Prova executada** amb bytes exactes del repositori adaptat (SHA Git `f3b36682...`) i runner publicat (SHA Git `e93b394b...`): **11 PASS / 0 FAIL, exit 0**. Identitat exacta, lookup amb lock, bindings, reintent duplicat idèntic i col·lisió de caixa negada.
- **Sintaxi PHP executada:** `php -l` sobre repositori i runner: **2 PASS / 0 FAIL**.
- La dependència `autoload` i `SifException` locals es van simular per executar un subconjunt byte a byte; el runner versionat carrega l'autoload canònic quan existeix un checkout complet. No s'ha executat tota la suite ni una connexió MySQL. La prova de col·lació és un **doble PDO**, no un MySQL 8 real.
- **Revisió estàtica**: font de main, signatures, separació de claims, manifests i dependències; no comptabilitzada com a PASS dinàmic.
- **NO EXECUTAT expressament:** MySQL 8 real, dos workers, reap/reclaim >15 min, crash postcommit, callback Redsys real/sandbox, WEB→PAY→SIF complet, PDF/QR, AEAT, SMTP, hosting i cron, builder PAY complet, PHP d'altres versions i flags.
- Ordre de prova reproduïble en checkout aïllat: `php -l sif/src/Repository/RedsysNotificationRepository.php`; `php -l sif/tests/run-uc003-notification-order-exact-no-db.php`; `php sif/tests/run-uc003-notification-order-exact-no-db.php`. Cap connexió o mutació BD.

## 5. Dependències i vigència documental

- [#994](https://github.com/orgmeriemprismacat-del/verifactu/pull/994) i [#1014](https://github.com/orgmeriemprismacat-del/verifactu/pull/1014): **MERGED**; no reutilitzar els seus textos antics que diuen OPEN com si fossin estats actuals.
- [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) HEAD `b20c4f04e26abf347caa588ed261ccf3272e9464`: **OPEN/DRAFT**, owner del worker, runners postterminal i workflow; el canvi no és aquí.
- [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968) HEAD `5f9a2c553c112ee926b90ef308d5b05381b98d5e`: **OPEN/DRAFT**, owner receptor/anomalies UC-051.
- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) HEAD `a9016ff0b36c77567936f16b18006b9ff04341a5`: **OPEN/DRAFT**, owner del manifest/CLI i consolidació GRUP.
- [#966](https://github.com/orgmeriemprismacat-del/verifactu/pull/966) HEAD `ae913b93b98c28476c595889f4d951b75115c60d`: **OPEN/DRAFT**, owner del README i de la certificació/governança UC003. No s'ha reescrit.
- [#1042](https://github.com/orgmeriemprismacat-del/verifactu/pull/1042) HEAD `04b2ffd12fa38e60a72842759c10e707725abcb0`: **OPEN/DRAFT**, preflight/contracte de release UC052. La declaració de taula de revocació no demostra migració aplicada.
- [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946): projecció WEB/postcommit en branca, sense reclamar-la integrada.
- **SUPERADA PER la fotografia estàtica de manifest `ec313701...`** la nota dels dossiers UC-003/19 i UC-003/20 que atribuïa 3 dependències absents al manifest de **main d'aquell tall antic**. Es conserva el fet històric i no se'n dedueix ni builder PASS ni paquet desplegat.
- **SUPERADA PARCIALMENT** la fotografia de #966/fitxa del 09/10 que tractava guards de cua i resultat terminal com encara no integrats. La certificació documental de #966 no prova el `RELEASE_LOCK` pendent de #1043 ni l'E2E.

## 6. Posterior a aquesta PR: configuració, dades i proves d'entorn

Validar només en el procés d'acceptació autoritzat: versionat del paquet PAY i paritat de PHP/SQL, claus/signatures i merchant per entorn, credencials separades, intents/notificacions/cua/journal/revocacions a `sif_test` de manera controlada, índexs/collations i migracions ja aplicades, dos processos/locks reals, callbacks aprovats/denegats/duplicats i contradictoris amb ordre de caixa diferent, reintents i recuperació després de commit, conciliació de factura/pagament i assignacions, outbox WEB i notificacions, custòdia PDF/QR i AEAT, i finalment PRE amb evidència i decisió de GO/NO-GO.

Correspondència dels entorns documentats: PAY-DEV `sif_dev`, TEST `sif_test`, PRE `sif_pre`, PROD `factures`; WEB-DEV `web_dev` es relaciona només amb PAY-DEV. No utilitzar `gestio` ni `factures` productives com a fixtures.

**Conclusió limitada:** aquesta branca resol el defecte concret del repositori de notificacions i publica prova/doc; no modifica altres fronts, no completa el desplegament UC003, no aprova fiscalitat pendent ni autoritza merge, FTP, migracions, activacions, pagaments reals o cron.
