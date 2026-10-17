# UC-020c — Evidència PHP offline reproduïble

## Addició 17/10/2026 — protecció write-once del snapshot (NO EXECUTADA EN BD)

**Nou codi de PR, no integrat a main:** `web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql` (blob `22d9b90a2153ff644705e50464af8844689b319c`) crea exclusivament dos triggers `BEFORE UPDATE` / `BEFORE DELETE` amb `SIGNAL SQLSTATE '45000'`. Test de contracte `web/tests/uc020c_immutability_sql_contract_test.cjs` (blob `0a82c1011306aa7d705d6f14efc7f5bb0268119b`) inclòs al workflow.

**11/11 PASS de comprovacions estàtiques executades directament sobre els textos retornats per GitHub**, de migració base, nova migració i diagnosi `TIPUS=15`: PK, fingerprint, dos triggers, no DROP automàtic, postflight TRIGGERS, privilegi mínim, bypass TRUNCATE/DROP TABLE documentat i SQL de diagnosi read-only. **Això NO és execució nativa de Node, ni CREATE TRIGGER ni prova MySQL.**

El postflight `information_schema.TRIGGERS` és de responsabilitat del DBA: segons MySQL, exigeix privilegi TRIGGER sobre la taula; **el compte WEB PHP no l'ha de tenir**. Un grant a la taula no elimina permisos globals/heretats: revisar el conjunt de rols i GRANTs efectius, protegir també DROP/TRUNCATE. La instal·lació i prova de rebuig UPDATE/DELETE en DEV són condicions abans d'activar les promocions temporals.

A la mateixa PR hi ha dues regressions noves de `TIPUS=15` (precedència inferior i dues files solapades) **publicades però sense execució PHP nativa acreditada al HEAD més recent**. Les evidències PHP anteriors continuen referides als SHA que consten a les taules de sota; no es presenten com a PASS del nou HEAD. CI de GitHub segueix amb `failure` i zero passos visibles, sense prova d'execució real.

**Cap MySQL, FTP, SQL migrat, INSERT fiscal, flag ni desplegament.**

---

### Històric d'evidències offline anteriors (SHA exactes)



## Tall actual — preflight de concurrència, snapshot i fraccionament (16/10/2026)

**SUPERADA PARCIALMENT** la xifra 21/21 mysqli de l'apartat anterior i qualsevol afirmació que no hi havia un assert d'import persistit abans de snapshot. El codi de UC-020c ja inclou:

- Comprovació en lectura de `@@session.transaction_isolation = REPEATABLE-READ` i de l'índex `idx_desc_price_window` amb prefix (`ID_PREU`, `DATAI`). El SQL bloquejant força l'índex: `FORCE INDEX (idx_desc_price_window) ... FOR UPDATE`. El checkout falla tancat abans IDPAG si no es compleix; el nivell `READ COMMITTED` no bloqueja insercions als gaps. Documentació del motor: https://dev.mysql.com/doc/refman/8.4/en/innodb-transaction-isolation-levels.html.
- Abans de crear el snapshot, `CourseTemporalPromotionEnrollment::insertSnapshot` rellegeix amb `FOR UPDATE` la matrícula acabada d'inserir i valida `IDPAG`, `A_PAGAR`, `TIPUS_DESC`, `CURS` i `MES` contra el contracte aprovat, dins de la transacció UC-107. Una divergència provoca rollback abans de qualsevol prova fiscal immutable.
- `web/database/diagnostics/2026_10_16_uc020c_temporal_catalog_readonly.sql` inclou inspecció **SELECT només** de l'aïllament i l'índex. No executada al hosting.

### PASS executat sense entorns externs

| Prova | Blobs exactes comprovats amb `git hash-object` | Resultat |
| --- | --- | --- |
| Motor comercial WEB | `CourseTemporalPromotionProof.php@4cd51bd0e239b3e15b57ac97a4e0634d6ee4c72b`; test `uc020c_temporal_promotion_proof_test.php@bc04af439adb5cd5dbed8e1dd8ab51e6c5296ed1` | **51/51 PASS** |
| Validador intenció SIF | `CourseIntentSnapshotValidator.php@da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1`; test `Uc020cIntentSnapshotOfflineTest.php@3cd10d3c1d08995cef972bd3fd32d25fa357d0b8` | **15/15 PASS** |
| Lector PDO estricte | `TemporalCourseSnapshotReader.php@0d6c9b7fae486da9f6313a7766e441c12d56718a`; test `Uc020cTemporalReaderOfflineTest.php@7346c5c92b7063025c3b6dc7fb92a95bd6ffabbb` | **11/11 PASS** |
| WEB mysqli simulat | `CourseTemporalPromotionEnrollment.php@fedc41aab75a8a65d98edd393dec9e79468fd3ee`; test `uc020c_temporal_mysqli_simulated_test.php@643a2851f91aa4613614e2ba3954fc4145d5a626` | **36/36 PASS** |
| Fraccionament fiscal real | `CourseInstallmentDiscountAllocator.php@791bdbe1203f91f936bdd4d32107c9bce83124ba`; test `Uc020cTemporalInstallmentOfflineTest.php@637be6c40ff881f0bceb4cdbe46fca07ab4f2344` | **20/20 PASS** |

**Revisió estàtica separada:** 74/74 assercions reals sobre blobs GitHub dels contractes WEB, DDL, PAY/SIF i proteccions UC-106/107; 24/24 assercions sobre el recorregut PAY → intenció signada → snapshot → constructor fiscal (sense Node natiu). Aquestes no són proves de servei o transacció.

**Node real, sintaxi només:** Node v22.16.0 `node --check web/tests/uc020c_redsys_intent_wiring_test.cjs` **PASS**, blob `9d272b0cd29936e668e2115431526bc8f7ca7bd7` confirmat amb `git hash-object`. No es presenta com a Node test funcional executat contra tots els fitxers del checkout, que segueix NO EXECUTAT.

**Encara NO EXECUTAT:** test PDO-spy del builder fiscal complet amb checkout sencer; CI Actions amb passos reals (els jobs consultats fallen amb `steps=[]`); InnoDB de dues sessions, HTTP, SMTP, Redsys, sandbox, PDF, AEAT i E2E DEV/PRE. No s'ha fet merge, DDL, migració, FTP, activació de flags ni desplegament. El SIF només pot ser GO després de validar la política de `TIPUS=15`, `PERCENTATGE` i acumulacions.

---

### Històric anterior (SUPERAT PARCIALMENT pel tall de concurrència i fraccionament)

## Tall posterior: PK i lector PDO estricte verificats — 16/10/2026

**SUPERADA PARCIALMENT** la prova mysqli 19/19 i la verificació de lectura SIF només estàtica de l'apartat inferior. Després de reforçar el contracte de PK s'han executat sobre PHP 8.4.24, amb blobs verificats:

| Fitxer PHP | SHA blob | Resultat |
| --- | --- | --- |
| WEB `CourseTemporalPromotionEnrollment.php` | `45f4d45cab7624a8cb2ca2c76b1c401124391b9a` | lint PASS, preflight PK executat en simulació |
| WEB `uc020c_temporal_mysqli_simulated_test.php` | `69bb49d8505bee3bb1ad2c009472fc72055c8206` | **21/21 PASS**, inclou clau composta/no única |
| SIF `TemporalCourseSnapshotReader.php` | `0d6c9b7fae486da9f6313a7766e441c12d56718a` | lint PASS, lector real invocat per test PDO |
| SIF `Uc020cTemporalReaderOfflineTest.php` | `7346c5c92b7063025c3b6dc7fb92a95bd6ffabbb` | **11/11 PASS**, zero/una/dues files i error de consulta |

La resta de regressions del fingerprint v2 s'han repetit, sense canvis de blobs: **51/51** de prova comercial, **15/15** validador d'intenció SIF i **13/13** smoke de política fiscal; lints PHP PASS. **67/67 PASS estàtic** sobre els fitxers GitHub WEB+DDL+lector PDO+SIF; aquesta darrera comprovació és de fonts, NO una execució Node de checkout íntegre.

**No execució d'entorn:** ni dues sessions MySQL, ni DDL, ni HTTP, SMTP, Redsys, AEAT, migracions, flags, E2E. El test complet PDO-spy que també passa pel builder fiscal encara no té PASS natiu sobre el checkout íntegre. Cap font `original/` ni `codi-drive/` alterada.

---

### Evidències del tall comercial anterior (SUPERADES PARCIALMENT per aquest bloc)

## Tall actual: fingerprint v2 i context immutable — 16/10/2026

**SUPERADA PARCIALMENT la taula històrica més avall** perquè els SHA i recomptes d'aquell primer tall corresponen al format previ. Els sis fitxers PHP següents són **byte-a-byte idèntics als blobs GitHub** segons `git hash-object` al runner PHP 8.4.24, sense DB ni credencials:

| Fitxer | SHA verificat | Execució local |
| --- | --- | --- |
| `web/inc/CourseTemporalPromotionProof.php` | `4cd51bd0e239b3e15b57ac97a4e0634d6ee4c72b` | lint PASS, prova 51/51 |
| `web/inc/CourseTemporalPromotionEnrollment.php` | `f8226aa9ac2856fb4b43ede2aae5cd2bedef3976` | lint PASS, simulador 19/19 |
| `web/tests/uc020c_temporal_promotion_proof_test.php` | `bc04af439adb5cd5dbed8e1dd8ab51e6c5296ed1` | lint PASS; **51/51 PASS** |
| `web/tests/uc020c_temporal_mysqli_simulated_test.php` | `99c8637c8467d0f8864a73da6e75f36981c01712` | lint PASS; **19/19 PASS**, php -n |
| `sif/src/Repository/TemporalCourseSnapshotPolicy.php` | `3d1ce63c556874657d8803bab19f10640d4ec857` | lint PASS, validator 15/15 |
| `sif/tests/Offline/Uc020cIntentSnapshotOfflineTest.php` | `3cd10d3c1d08995cef972bd3fd32d25fa357d0b8` | lint PASS; **15/15 PASS** |

També verificats els dos fitxers productius immutats utilitzats pel test: `SifException.php` SHA `666b776e462322f5112b52908a178e9a026cc979`, `CourseIntentSnapshotValidator.php` SHA `da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1`.

- El fingerprint porta el domini `UC020C:ENROLLMENT:v2` i congela curs, hores i edició originals; l'instant de revalidació es comprova a part per no invalidar un checkout vàlid quan avança el rellotge entre preview i lock.
- **15/15 PASS** inclou canvi posterior d'ID_PREU/HORES a `curs` sense recalcular el descompte, i rebutjos de canvis al context congelat, dues fraccions, imports incoherents i deute excedit.
- **64/64 PASS de revisió estàtica** executats sobre les fonts reals de GitHub: correspondència de 18 columnes, placeholders, tipus bind, DDL, preflight WEB, lector SIF, fingerprint v2 i cap consulta a `descomptes` a PAY. Aquesta és revisió de fonts, no Node executat ni MySQL.
- Diagnosi de només SELECT posterior a migració: `web/database/diagnostics/2026_10_16_uc020c_snapshot_postmigration_readonly.sql`, **NO EXECUTADA**.

**NO EXECUTAT:** la prova completa PDO-spy amb constructor de factura sobre checkout íntegre, Node natiu de tota la PR, MySQL de dues sessions/phantoms, HTTP, SMTP, Redsys, AEAT, PRE/PROD ni migració. Les fallades CI amb `steps=[]` no proven execució real de tests. DDL, flags i desplegaments segueixen pendents d'autorització expressa.

---

### Evidència anterior, conservada (SUPERADA PARCIALMENT pel tall v2)

**Data:** 16/10/2026. **Entorn:** PHP CLI 8.4.24, sense MySQL, xarxa, SMTP, cobrament ni credencials reals. Es van recuperar les fonts de la PR #978 i copiar temporalment per executar les proves. Les SHA de les fonts executades s'han validat amb git hash-object contra GitHub.

| Fitxer i tipus | Blob GitHub verificat | Resultat |
| --- | --- | --- |
| WEB CourseTemporalPromotionProof.php | 2f1939ca065dfebacd997718ab0ebedc852f1180 | Lint PASS, test pur **47/47 PASS** |
| WEB uc020c_temporal_promotion_proof_test.php | c88d938ba1b8d6e6f1f1fc2204bf386dbaa1c1d0 | Lint PASS, **47/47 PASS** |
| SIF TemporalCourseSnapshotPolicy.php | 9945fcd481f65fe782ff957be5b6e55f6d0fcbef | Lint PASS, 13/13 assertions de harness sintètic |
| WEB CourseTemporalPromotionEnrollment.php | 5bf067b79ccb77efafafc0913288271d01457513 | Lint PASS, invocat pel simulador |
| WEB uc020c_temporal_mysqli_simulated_test.php | af27a5d5ec3d97fd982d9cb2bd900c5d2a1f5263 | Lint PASS, **18/18 PASS** amb php -n |
| SIF CourseIntentSnapshotValidator.php (main) | da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1 | Lint PASS, invocat pel test d'intenció |
| SIF Uc020cIntentSnapshotOfflineTest.php | f02c0f6e701340418cfbc0e8d68aa55dc8d527fb | Lint PASS, **11/11 PASS** amb política fiscal WEB/SIF real |
| SIF SifException.php (main) | 666b776e462322f5112b52908a178e9a026cc979 | Original exacte usat al test d'intenció |

## Abast acreditat

- 47 comprovacions reals de regla comercial pura: àmbits, períodes inclusius, import base/net i percentatge exacte en cèntims, empremta, anomalies, net zero.
- 13 comprovacions locals de la política SIF exacta contra la classe WEB exacta: origen, preu original, descompte, identitat i rebutjos de falsificació. En aquesta comprovació el petit SifException era un doble de test: **no** es tracta d'una execució del repository SIF complet.
- 18 comprovacions natives de l'adaptador WEB exacte amb simuladors PHP de mysqli/mysqli_stmt i un doble de CourseRegistrationPriceGuard::cents: InnoDB, esquema, top TIPUS, ambigüitat, FOR UPDATE a la consulta, relectura, binding de 15 camps i error. Aquest simulador **no** acredita ni sessions MySQL reals ni el guard complet.
- **26/26 PASS de revisió estàtica** del tall que inclou UC-106/107, amb dos gates específics UC-020c. Fonts GitHub: enviarInscripcio.php afe03c12a5557740f4ddc6cf031fed64441282cc; adaptador WEB 5bf067b79ccb77efafafc0913288271d01457513; lector SIF f95ddaca7dc9b7a9fb0b16ccf076b76d89ecc5c0; DDL 8743b9ab4f071b8489f54cbdb29a13575659dfde. Són asserts JS avaluats sobre codi, **no proves PHP/MySQL**.

- **11/11 PASS PHP natiu amb blobs originals:** el test invoca CourseIntentSnapshotValidator + TemporalCourseSnapshotPolicy + CourseTemporalPromotionProof, tot amb SifException real. Cobertura: rebut complet, dues fraccions, IDPAG, identitat, canvi de contracte i reducció, sobrecobrament, origen absent i import zero. No crea cap intent ni factura al servidor.

## Comandes sobre un checkout real

    php -l web/inc/CourseTemporalPromotionProof.php
    php web/tests/uc020c_temporal_promotion_proof_test.php
    php -l web/inc/CourseTemporalPromotionEnrollment.php
    php -l sif/src/Repository/TemporalCourseSnapshotPolicy.php
    php -n -l web/tests/uc020c_temporal_mysqli_simulated_test.php
    php -n web/tests/uc020c_temporal_mysqli_simulated_test.php
    php sif/tests/Offline/Uc020cIntentSnapshotOfflineTest.php
    node web/tests/uc020c_enrollment_contract_test.cjs
    php sif/tests/Offline/Uc020cTemporalSnapshotWiringTest.php

**NO EXECUTAT en aquest tall:** últims dos tests en checkout natiu, MySQL InnoDB amb dues sessions, migració, HTTP, SMTP, Redsys, callback, factura/AEAT, E2E DEV/PRE. Les fallades del workflow de GitHub amb steps buits no són proves executades ni FAIL funcional acreditat. Cap merge, flag, FTP ni desplegament. Gates fiscals i operatius encara NO-GO fins a autorització i evidència.
