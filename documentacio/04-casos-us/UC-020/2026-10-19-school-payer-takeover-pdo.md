# UC-020 / UC-016 — Barrera del pagador escolar abans del pagament individual

**Data:** 2026-10-19 · **main analitzat:** `2e896a69ed75921cf65d157b1264f8590341eec5` · **PR candidata:** #1162 (DRAFT, sense merge). Aquest canvi endureix només el tractament d'errors PDO, sense aprovar cap canvi de pagador, sense activar flags o DDL i sense modificar les regles comercials o fiscals de GRUP.

## Frontera executable

`PrismaStudentCourseCheckoutService::stageAndCreateIntent()` consulta `PaymentLinkSourceBlockGuard::assertCourseLinkUsable()`, que sempre executa primer `GroupSchoolPayerTakeoverGuard::assertOriginalIndividualCheckoutAllowed()` per comprovar si una escola ha assumit un deute i revocat l'enllaç individual original. Això continua vigent encara que `SIF_PAYMENT_LINK_REVOCATION_ENABLED=0`. La segona barrera afecta també grups i callbacks Redsys: només un `CHARGE` **ja confirmat** pot reproduir-se després d'una cessió escolar COMMITTED.

El codi de `main` `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` (blob `c31c034ccd613cfd240a8b05cdd900306689e3a0`) podia interpretar errors com a inexistència de cessió:
- `PDO::query('SELECT DATABASE()')` sense validar retorn: `false` o valor nul podia convertir-se a cadena buida i desviar la ruta fora de DEV/TEST (sense consultar el ledger).
- `prepare/execute/fetchColumn` de `information_schema.TABLES` podia retornar `false` que es transformava en count 0, considerant l'esquema absent i deixant passar una operació si la flag era OFF.
- `committed()` i `assertOriginalIndividualCheckoutAllowed()` no distingien `fetch=false` correcte de l'error SQL; podien permetre links originals sense lectura fiable.
- La consulta de pagaments confirmats per a replay no diferenciava `fetchAll=false` de resultat buit; retornava un conflicte comercial en lloc d'indisponibilitat tècnica.

No s'ha afirmat que una cessió real hagi estat vulnerada a DEV o PROD; són defectes reproduïts en PDO sintètic.

## Correcció de la mateixa font canònica

| Fitxer | SHA |
| --- | --- |
| `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` de `main` | `c31c034ccd613cfd240a8b05cdd900306689e3a0` |
| `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` de la PR | `170bd1fdcf6e4c54d202de4e5c953e2852124c8a` |
| `sif/tests/run-uc020-school-payer-guard-pdo-offline.php` | `280876e4cc2aa78818125856ea7c6579eb569a97` |

**Sense noves decisions funcionals ni fiscals:**
- Preserva la política `sif_dev/sif_test` d'identitat d'entorn i el comportament quan la taula opcional no existeix realment: COUNT(*)=0 amb flag OFF pot continuar; flag ON continua bloquejant. Fora DEV/TEST es conserva la negativa amb flag ON i el comportament original amb flag OFF quan `SELECT DATABASE()` és vàlid.
- `PDOException`, retorn `false` de `query/prepare/execute/fetch/fetchAll` i SQLSTATE indeterminat no acrediten absència de cessió: produeixen `SifException::unavailable(503)` sense detalls privats.
- `committed()` conserva `COMMITTED` com a únic estat concedit; no hi ha nova via de pagament. Lectura correctament buida amb SQLSTATE `00000/02000` continua representant cap cessió.
- `assertOriginalIndividualCheckoutAllowed` manté el contracte exacte de `PARTICIPANTS_JSON`, la validació d'identitats i la prohibició de reutilitzar l'enllaç de la persona després de l'assumpció.
- `assertOriginalGroupReceiptReplayOnly` conserva el SELECT `LIMIT 2 FOR UPDATE` i permet exactament un cobrament bancari confirmat; el resultat de consulta fallit és 503, però resultat buit/duplicat continua sent conflicte 409.
- El SQL, el protocol de locks, `IDPAG`, `SOURCE_ID`, les transaccions, la flag d'execució i els documents fiscals no canvien.

## Concurrència, propietaris i procedència

Aquest servei és una **dependència real del bloqueig de pagament AP** però és compartit amb UC-016 GRUP. La PR #1162 fa un canvi tècnic puntual al fitxer ja canònic a `sif/`; no s'ha detectat solapament del mateix path en les PR d'integració examinades (#1099, #976, #1006, #1115, #1060 i #1098). No importar arxius de `original/` o `codi-drive/` i no substituir polítiques de pagador escolar aprovades.

La ruta PAY ja inclou `src/Service/GroupSchoolPayerTakeoverGuard.php` exactament una vegada a `sif/config/pay-domain-deployment.json` (manifest `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`); no es modifica el manifest d'altres fronts.

**Bloqueig encara pendent d'un altre front:** `PrismaStudentCourseCheckoutService.php` a #1060 continua amb `assertNoUnsettledIntent()` i `one/execute` sense tot el tractament PDO; el patch d'aquest servei no es duplica a #1162. `InvoiceBeforePaymentCoverageRepository` pertany a #1143 i `RedsysPaymentIntentRepository` a #976; cal reconciliació separada.

## Proves i estat

[Evidència byte-exacta amb 46 escenaris](../../05-proves-i-evidencies/UC-020/2026-10-19-school-payer-guard-pdo-46-pass.md):
- Baseline exacte de `main`: **18 PASS / 28 FAIL** (exit 1) amb dobles PDO.
- Correcció: **46/46 PASS**, exit 0, `php -l` codi/test PASS (PHP 8.4.24).
- Fixtures cobreixen identificació de BD, esquema absent sota flags ON/OFF, cessió COMMITTED, fonts i participants, replay de rebut confirmat, errors de prepare/execute/fetch i retorns SQLSTATE.

**NO EXECUTAT / ajornat:** MySQL real, dues sessions/locks, taula real `group_school_payer_assumption`, pagament de grup, callbacks Redsys, revocacions en entorn, HTTP, SIF factura/PDF/QR/AEAT, DEV/PRE/PROD. La bandera no s'ha activat ni desactivat al hosting. **Estat:** implementat i provat offline a PR DRAFT; UC-020 global PARCIAL/NO-GO.
