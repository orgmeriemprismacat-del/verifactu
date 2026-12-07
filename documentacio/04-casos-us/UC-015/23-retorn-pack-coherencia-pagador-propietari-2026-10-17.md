# UC-015 — Coherència del pagador, propietari i evidència dels lots

**Data:** 17/10/2026 · **ID:** UC015-RECEIPT-OWNER-SHAPE-01 · **PR:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) · **Base de lectura:** `d4309c4b7e1363b88af41547533b3fda2efc309f`, `main@489c2bcff4a1dae1b95c369c171e817f199a1142`.

## Fonts, decisions i recorregut real

La intenció PACK congela el pagador, les matrícules, l'import i l'operació. La recepció del callback Redsys signat i el worker acaben en un CHARGE únic, assignacions fiscals i lots `enrollment_fund_movement`. `SharedReceiptFundPersistenceService::persist()` genera la propietat original `shared_receipt_fund_ownership` dins de la mateixa transacció. El replay en `SharedReceiptCheckoutPayerResolver::assertReplayEvidence()` no inventa ni substitueix l'evidència de propietat. La migració canònica `sif/database/migrations/2026_10_12_000005_shared_receipt_fund_ownership.sql` exigeix tipus `PERSON/ENTITY`, referències presents, identitat de pagador/propietari per `DIRECT` i `EVIDENCE_REF` per `THIRD_PARTY/ASSIGNMENT`. El pagador d'un rebut és compartit per tots els lots; els propietaris dels fons poden diferir per matrícula.

Es conserven `AGENTS.md`, les decisions de fraccionament (DEC-FRAC-2026-10-11-01..06) i d'integració PACK/GRUP (DEC-INT-PACK-GRUP-2026-10-12-01). **No s'introdueix cap política fiscal nova** ni s'activa l'emissor multireceptor.

## Defecte reproduït

El lector read-only de #1006 validava `OWNER_MOVEMENT`, `OWNER_PAYMENT`, `SOURCE_TYPE=PACK`, `UUID_OPERATION`, correlació bancària i import/lineage; però no llegia ni verificava `PAYER_TYPE`, `PAYER_REF`, `FUND_OWNER_TYPE`, `FUND_OWNER_REF`, `OWNERSHIP_BASIS` o `EVIDENCE_REF`, ni comparava el pagador entre lots. Un CHARGE amb cèntims quadrats podia retornar `CONFIRMED` malgrat una propietat inconsistent. També podia comptar-se dues vegades el mateix `UUID_MOVEMENT` en línies diferents.

Reproducció sobre blobs reals amb dades sintètiques: el test nou aplicat al lector anterior (política `9c27a61c8c0e9d8e1c41c4946c09150298622a68`) produeix **FAIL esperat**: `Expected REVIEW got CONFIRMED for case 106`. L'antic servei també falla davant una propietat d'origen incoherent. No s'ha observat cap incidència de producció.

## Implementació selectiva a la mateixa PR

1. `RedsysPackPaymentStatusService` amplia el SELECT de `shared_receipt_fund_ownership` amb pagador, propietari, base i evidència de propietat, sense cap INSERT/UPDATE.
2. `PackReturnReceiptStatusPolicy` exigeix tipus de persona/entitat i referències no buides; per `DIRECT` compara exactament pagador i propietari. Les bases `THIRD_PARTY` i `ASSIGNMENT` exigeixen una evidència explícita. Una discrepància retorna `REVIEW` sense exposar UUID de pagament o factures al navegador.
3. Tots els lots del **mateix CHARGE** han de compartir `PAYER_TYPE/PAYER_REF`, tot i que poden acreditar propietaris diferents. `UUID_MOVEMENT` i la combinació factura/línia/matrícula són únics.
4. Queden intactes el codi del productor, els guards de signatura i retirada, la validació de `INVOICE_PAYMENT`, l'ordre de matrícules, els límits del snapshot, les sessions, el worker i el manifest compartit #976.

**Límit fiscal explícit:** comprovar la forma de la propietat immutable **no acredita el consentiment d'un tercer**, ni substitueix la comparació completa amb `confirmed_pack_scope` o la fiscalitat de N receptors. Això continua sota els fronts #856/#778/#679. No s'infereix cap factura a partir del pagador.

## Proves executades

PHP CLI **8.4.24** i Node **22.16.0**, runners natius del repositori sobre un subconjunt de fitxers reconstruïts, amb hashes Git exactes i **PDO simulat**:

| Runner original | PASS | FAIL |
| --- | ---: | ---: |
| `php sif/tests/run-uc015-pack-return-no-db.php` | 117 | 0 |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` | 69 | 0 |
| `node web/tests/uc015_pack_return_browser_test.cjs` | 30 | 0 |
| `php sif/tests/run-pay-web-dependencies-parser-test.php` | 16 | 0 |
| `node sif/tests/run-uc015-pack-release-no-db.cjs` | 15 | 0 |
| **TOTAL** | **247** | **0** |

Lint PHP **4/4 PASS**, comprovació de sintaxi Node PASS. Positius: diversos propietaris amb un mateix pagador i `THIRD_PARTY`/`ASSIGNMENT` amb evidència. Negatius: base invàlida, falta de referències, `DIRECT` contradictori, tercer sense evidència, pagador diferent en un lot, o moviment econòmic duplicat. Baseline amb el codi anterior: FAIL reproduït i esperat.

**NO EXECUTAT:** checkout complet, base MySQL8, bloquejos i concurrència reals, Redsys sandbox, HTTP signat, outbox/SMTP, PDF/QR/AEAT, navegador real, PRE/PROD o CI amb passes de runner. Els 247 PASS no acrediten l'entorn.

## Estat i bloquejos

**DOCUMENTAT:** sí · **IMPLEMENTAT:** candidat #1006 · **PROVAT:** 247 comprovacions locals · **INTEGRAT a main:** no · **DESPLEGAT:** no. Manté **NO-GO**.

Pendent l'emissor fiscal multireceptor N F1 / 1 CHARGE (#856/#778/#679), les tres rutes PACK del manifest SIF (#976), l'aplicació de les migracions de journal i ownership amb permisos, MySQL8, Redsys, notificacions i proves de release. No s'ha fet merge, DDL, FTP, activació de flags ni pagaments reals.

[Evidència de SHA i regressions](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-owner-evidence-no-db.json).
