# UC-002 — Matriu funcional de proves i registre d'evidències

**Snapshot de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Aquesta matriu NO és un registre de proves executades.** A la preparació documental d'aquesta PR **no s'ha executat** `php -l`, PHP, Node, MySQL, HTTP, navegador, Redsys, AEAT ni SMTP. Continuïtat d'acceptació: [issue #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Regles funcionals: [fitxa](2026-10-29-fitxa-funcional-vigent.md); contractes: [API](2026-10-29-contractes-api-i-arquitectura.md).

## 1. Catàleg canònic de les 24 suites que realment enumera el runner

**Comprovació estàtica addicional (29/10):** els 24 fitxers enumerats pel runner s'han recuperat individualment de GitHub a `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, sense absències. Els blobs de la taula identifiquen exactament les fonts preparades (**24/24 PRESÈNCIA**, **0/24 RESULTATS D'EXECUCIÓ ACREDITATS en aquesta revisió**). El SHA de la porta `sif/tests/run-uc002-acceptance-gate.php` és `63201568afc657a837e09c2d8a4642ad15cac00a`. Aquesta xifra no esborra evidències històriques parcials i no atribueix FAIL als scripts.

**Runner:** `sif/tests/run-uc002-acceptance-gate.php`, `UC002_OFFLINE_SUITES=13`, `UC002_FRONTEND_SUITES=11`. `--list` inventaria, `--offline` executaria les suites en entorn local autoritzat; `--mysql-test` exigeix `SIF_ENV=test`, `UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS=1`, mòduls PHP, DSN MySQL local i BD `sif_test*` aïllada. **No executar** amb bases DEV/PRE/PROD. Un runner `--list` o fitxers presents no són un PASS.

| # | Suite exacta dins repo | Tipus | Blob Git a main | Estat de l'evidència a aquest tall |
| ---: | --- | --- | --- | --- |
| 01 | `sif/tests/run-uc002-acceptance-gate-selftest.php` | PHP | `18b9cd14b07a5758fc1ec672dda83b0b3b45c193` | VERSIONADA; no execució conjunta acreditada |
| 02 | `sif/tests/run-uc002-postcommit-ack-guard-offline.php` | PHP | `ec238322bf35cecaa6b94318021b05efe3d041ba` | VERSIONADA; no execució conjunta acreditada |
| 03 | `sif/tests/run-uc002-postcommit-receipt-source-offline.php` | PHP | `397a26673f811c2f4638fd7215c1d2d627a696ac` | VERSIONADA; no execució conjunta acreditada |
| 04 | `sif/tests/run-uc002-ordinary-invoice-charge-scope-offline.php` | PHP | `d176f6b6c41010ca5208222ae6bb8d3885dbbae4` | VERSIONADA; no execució conjunta acreditada |
| 05 | `sif/tests/run-uc002-payment-date-postcondition-offline.php` | PHP | `c137af1834a1ed6c763657a23e4ddf307686a134` | VERSIONADA; no execució conjunta acreditada |
| 06 | `sif/tests/run-uc002-manual-replay-identity-offline.php` | PHP | `024f60fb1f0bceeb228407d23a71f71fb56b2b4d` | VERSIONADA; no execució conjunta acreditada |
| 07 | `sif/tests/run-uc002-manual-receipt-alias-consistency-offline.php` | PHP | `c3fdc7bf5e26959367f6eeb0cf6a00481b05ac17` | VERSIONADA; no execució conjunta acreditada |
| 08 | `sif/tests/run-uc002-web-projection-offline.php` | PHP | `6b3d9edcf8592e7cc1a79a11087885caf8b9c7ca` | VERSIONADA; no execució conjunta acreditada |
| 09 | `sif/tests/run-uc002-web-projection-cli-offline.php` | PHP | `58d293ccbd16a37555e09a2e6a33836a6fc061e6` | VERSIONADA; no execució conjunta acreditada |
| 10 | `sif/tests/run-uc002-pay-manifest-candidate-offline.php` | PHP | `585efcda15a3444cb460e5fc2ea549ebfe11aebd` | VERSIONADA; no execució conjunta acreditada |
| 11 | `sif/tests/run-uc002-pay-manifest-cli-offline.php` | PHP | `765ea5da55ff9b6dfa74b5905905019761f401c9` | VERSIONADA; no execució conjunta acreditada |
| 12 | `sif/tests/run-uc002-release-contract-no-db.php --self-test` | PHP | `f28af21d4ab89ea62c6c0ec4f80b60e0ac169b89` | VERSIONADA; no execució conjunta acreditada |
| 13 | `sif/tests/run-uc002-composed-release-preflight-no-db.php` | PHP | `5dcdfb2ee38dab0bb38243f51c6e68f0d39001ff` | VERSIONADA; no execució conjunta acreditada |
| 14 | `intranet/tests/uc002-ambiguous-payment-ui.test.cjs` | Node | `a010b60a92441c1b574de4a60830c30828e30349` | VERSIONADA; no execució conjunta acreditada |
| 15 | `intranet/tests/uc002-confirmed-browser-ack.test.cjs` | Node | `1487fda9bc86763332dfca5d5bad2d43eeb5d26c` | VERSIONADA; no execució conjunta acreditada |
| 16 | `intranet/tests/uc002-inflight-reopen.test.cjs` | Node | `0e8855ab6b88d4c61f6cd03773f554b277926c43` | VERSIONADA; no execució conjunta acreditada |
| 17 | `intranet/tests/uc002-invoice-journal-reload.test.cjs` | Node | `c64e6a38a26be34910c60e0b1437c1d79322d6bd` | VERSIONADA; no execució conjunta acreditada |
| 18 | `intranet/tests/uc002-note-editor-modal-offline.test.cjs` | Node | `6188e620985bd95804b5ad0a6992dad515fff1c7` | VERSIONADA; no execució conjunta acreditada |
| 19 | `intranet/tests/uc002-consulta-alumne-minimal-bridge.test.cjs` | Node | `5dad2e3f4c2f3e956d7b584fe038bd7d6047e1d4` | VERSIONADA; no execució conjunta acreditada |
| 20 | `intranet/tests/uc002-existing-search-shortcut.test.cjs` | Node | `04c8606e60eff10434649614c790369d4dce8c69` | VERSIONADA; no execució conjunta acreditada |
| 21 | `intranet/tests/uc002-legacy-modal-guard.test.cjs` | Node | `e4732719dd45767c14ef783baf10a1beeab32371` | VERSIONADA; no execució conjunta acreditada |
| 22 | `intranet/tests/uc002-legacy-modal-ui.test.cjs` | Node | `2fe30c8f0241910be3c3adc07ed5a5dae9deaea5` | VERSIONADA; no execució conjunta acreditada |
| 23 | `intranet/tests/uc002-composed-release-fences.test.cjs` | Node | `8b6cb0716aa22516816501d6ef6d4c6a86a520c3` | VERSIONADA; no execució conjunta acreditada |
| 24 | `intranet/tests/uc002-note-editor-composition.test.cjs` | Node | `f1e273c870585cd9025409a181d770ef375c09c7` | VERSIONADA; no execució conjunta acreditada |

**Fora de la porta de 24 però rellevants:** `sif/tests/run-uc002-reconciled-receipts-mysql.php` és destructiu en fixture local, NO EXECUTAT; `sif/tests/run-uc002-ordinary-pilot-policy-offline.php` tenia evidència històrica **17/17 PASS PHP 8.4** sobre dos blobs concrets del 23/10 (#1244), **no** sobre la bateria completa de `main`; el control estructural previ **18/18** és inspecció estàtica, no prova PHP/SQL. Altres scripts UC-002 existents requereixen propietat i entrada al catàleg si es decideix ampliar la porta; no comptar-los automàticament dins el 24.

## 2. Casos funcionals i de fallada a executar

| ID | Escenari i entrada controlada | Resultat esperat | Evidència necessària | Estat |
| --- | --- | --- | --- | --- |
| F-01 | Visitar `alumnes-pagaments.php` amb o sense flag | HTTP **503**, cap require de writer ni CHARGE | resposta HTTP + log/BD sense mutació | PENDENT execució |
| F-02 | Invocar `efectuarPagament.php` amb POST vàlid o maliciós mentre 503 | HTTP **503** `UC002_PRE_DISPATCH_503`, sense dispatch | HTTP, DB immutable | PENDENT execució |
| F-03 | GET monetaris antics, incloent `save-send` | HTTP **410**, no escrit ni SMTP | HTTP i control de DB/logs | PENDENT execució |
| F-04 | `SAVE_SEND` contra notes, fins i tot després de futur cutover de notes | **403** dins política, correus no enviats | PHP pur + HTTP aïllat, SMTP sink | PENDENT execució |
| F-05 | F1/A `ISSUED`, CURS, 1 rebut MANUAL real, import exacte | Un `CHARGE` + una assignació + procedència, mateixa `UUID_FACTURA` | SIF `sif_test*`, 2 snapshots | PENDENT execució |
| F-06 | Duplicat mateix `command_id` i mateix payload | `REUSED`, mateix `UUID_PAYMENT` | SQL abans/després + ACK | PENDENT execució |
| F-07 | Mateixa referència externa amb idempotència diferent | Bloqueig/reutilització coherent segons igualtat; mai segon cobrament | prova d'àlies/claim | PENDENT execució |
| F-08 | Referència externa associada a pagaments diferents | HTTP 409/CONFLICT, cap mutació nova | SQL claims i API | PENDENT execució |
| F-09 | Dues sessions simultànies sobre pendent insuficient | No sobrefacturar ni superar saldo, locks efectius | prova d'InnoDB a dos processos | PENDENT execució |
| F-10 | Import d'assignacions ≠ import del rebut, cents residuals | Validació negativa, no CHARGE | unit+MySQL | PENDENT execució |
| F-11 | F1/A no `ISSUED`, factura rectificada, font absent/alien | Reject o ruta fiscal, no cobrament | DB fixture per variant | PENDENT execució |
| F-12 | PACK/GRUP/USOC/REGAL/empresa amb writer ordinari | `ROUTE_SPECIAL_PAYMENT`, cap mutació | `SifPaymentWorkspace::decide` + HTTP futur | PENDENT execució |
| F-13 | RECLAMACIÓ/REFUND/COMPENSACIÓ/UC-105 | Només endpoint propi; no registre CHARGE genèric | tests de routing/guard | PENDENT execució |
| F-14 | Transferència sense banc/referència | Error de validació, cap saldo monetari | PHPUnit/PHP + HTTP SIF | PENDENT execució |
| F-15 | Fora pilot amb `derive_enrollment_order` (camp present) | Conflict abans de registrar; **el flag OFF no prova bloqueig universal de l'endpoint compartit** | test directe SIF + env OFF, incloent caller HMAC intern amb i sense camp | PENDENT execució |
| F-16 | ACK SIF perdut després de COMMIT | `recovery_required`, relectura `UUID_PAYMENT` original | tall de xarxa simulat + SQL | PENDENT execució |
| F-17 | COMMIT SIF correcte, WEB indisponible | `web_projection=PENDING`, `retry_payment=false`, cap segon CHARGE | dos esquemes aïllats / fault injection | PENDENT execució |
| F-18 | WEB `PROJECTED`, resum UC-047 no `VERIFIED` | UC-058 no enviable; resultat pendent | prova runtime postcommit | PENDENT execució |
| F-19 | Repetir avís ja `SENT`/`SENDING` | Reutilitzar/REVIEW, mai segon email amb estat ambigu | outbox fixture + SMTP sink | PENDENT execució |
| F-20 | CLI de recuperació `--list` amb més de 100 factures | Paginació i cap mutació de diners; `has_more/next_after` | stdout, DB abans/després | PENDENT execució |
| F-21 | `--apply` sobre factura no coherent | `PENDING_OR_REVIEW`, `retry_payment=false` i sense nou rebut | entorn test autoritzat | PENDENT execució |
| F-22 | Notes `SAVE` amb versió concurrent, replay i rolling back | Només notes WEB; `HOLD_POLICY` si escau; cap `payment_transaction` | test en WEB fixture; no SMTP | PENDENT execució |
| F-23 | Permís/CSRF/HMAC/nonce invàlids | Denegació prèvia al writer, traces sense filtració de dades | HTTP i auditoria | PENDENT execució |
| F-24 | Comprovació integral PAY/SIF + WEB + UI abans de cutover | Sense divergència d'import ni emissió fiscal doble, codis d'error coherents | E2E segur i manual d'acceptació | PENDENT execució |

**Important:** els F-05 a F-24 amb mutations positives són **escenaris per a fases futures** a `sif_test*` local autoritzat. No retirar els 503 ni activar flags ni aplicar DDL per executar aquesta matriu ara. La parella F-01/F-02 valida el límit actual.

**Escenari de seguretat complementari F-15b (NO EXECUTAT):** intentar en un fixture autoritzat un `CHARGE` `INTRANET`/`MANUAL` sobre F1/A amb flag UC-002 OFF, però **sense** `derive_enrollment_order`, tant sense pla com amb `enrollment_allocations` explícites. Verificar el resultat de `assertAttributionContract`, la identitat del rebut i la presència/absència del guard fiscal especial; comprovar que cap caller intern pot eludir el perímetre funcional aprovat. No afirmar que existeixi un bypass fins a obtenir evidència real. L'endpoint `register.php` és compartit i continua atenent altres fluxos autoritzats, mentre la pantalla Intranet preserva 503. Propietari: API SIF compartida, seguiment #1239.

## 3. Fonts de verificació tècnica ja existents

- [Dossier de porta 24 suites](2026-10-23-gate-24-suites-selectiu.md) i runner `sif/tests/run-uc002-acceptance-gate.php`.
- [Diagnòstics SIF/WEB](2026-10-24-preflight-esquemes-readonly.md) i els dos SQL `UC002_*_PREFLIGHT_READ_ONLY.sql`, encara **sense output MySQL** acreditat.
- [Dossier de postcommit](2026-10-26-recuperacio-postcommit-uc023-047-058.md) amb evidència **estructural**, diferent de resultat funcional i amb part del relat històric de #1331 superat.
- Evidència històrica `documentacio/05-proves-i-evidencies/UC-002/2026-10-26-*.json`, **presència ≠ reexecució a HEAD**.
- [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239): autorització i control de no executar proves destructives contra DEV/PRE/PROD.

## 4. Registre obligatori per a cada prova executada en fase posterior

| Camp | Dada a omplir després de l'execució (ara PENDENT) |
| --- | --- |
| ID de cas i suite | F-xx / ruta de test exacta |
| Commit i blobs | SHA Git d'executable, fixture i expectativa |
| Execució | Data, actor autoritzat i ordre reproduïble |
| Entorn | `SIF_ENV`, versió PHP/Node/MySQL, nom de **fixture**, mai secrets |
| Precondicions | ID anònims/sintètics, esquema i migracions aplicades |
| Resultat | `PASS`/`FAIL`/`BLOCKED`/`NOT_RUN` amb exit code |
| Evidència | Log o JSON amb hash, rutes versionades i diferències DB |
| Incidència | Issue/PR de defecte, estat de resolució i rerun |
| Gate de release | Aprovació separada, validació d'host, flags i desplegament, **mai inferida** del PASS local |

## 5. Criteri de sortida

El dossier només pot canviar a **validació funcional completa** quan les 24 suites s'hagin executat i vinculat a l'HEAD correcte, els casos MySQL/concurrència/HTTP/CSRF/HMAC/ACK/recuperació que pertoquen hagin passat, els errors es trobin corregits i la responsable hagi autoritzat els gates corresponents. Les proves d'AEAT i de declaració responsable són **globals del SIF** o del subflux fiscal emissor, no una nova sèrie d'altes per cada CHARGE UC-002.

**Estat actual de les 24 suites:** 24 scripts declarats i versionats; execució conjunta **NO ACREDITADA**. **Proves funcionals de l'HEAD:** PENDENTS, no falsejar PASS.