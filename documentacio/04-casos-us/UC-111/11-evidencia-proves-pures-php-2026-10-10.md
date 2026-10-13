# UC-111 — Evidència real de proves pures amb PHP 8.4.24 (10/10)

**Data de la validació:** 10/10/2026 (Europe/Madrid).  
**Branca candidata:** `fix/uc-111-preclaim-journal-gate-2026-10-09` / [PR #390](https://github.com/orgmeriemprismacat-del/verifactu/pull/390), dependent de [PR #364](https://github.com/orgmeriemprismacat-del/verifactu/pull/364).  
**Execució:** PHP **8.4.24 CLI** a entorn local aïllat, sense `pdo_mysql` ni cap MySQL configurat.  
**Resultat:** **10 PASS / 0 FAIL**. **Cap test MySQL o SMTP executat.**

## 1. Obstacles reals identificats

El runner habitual `sif/tests/run-uc111-tests.php` valida `pdo_mysql`, `openssl`, `mbstring`, adquireix lock MySQL i inicialitza `TestDatabase::fresh()` abans de carregar qualsevol prova. Impedeix separar validacions pures de migracions destructives del test DB. Això **no demostra** que el CI sigui correcte ni que el seu error provingui només de MySQL (els jobs d'Actions consultats apareixien com `failure` sense passos legibles).

**Nou fitxer a la PR #390:** `sif/tests/run-uc111-pure-tests.php`.

- Importa `sif/tests/bootstrap.php`, carrega *només* quatre classes unitàries conegudes i executa els mètodes `test*` sense paràmetres.
- No connecta MySQL, no fa migracions, cap HTTP ni SMTP, ni crea cobrament, factura o dret.
- Imprimeix `[PASS]`/`[FAIL]`, resum i codi exit no nul en errors. No converteix cap manca d'entorn en falsa aprovació.
- Ús a una còpia de la branca amb les migracions candidates: `php sif/tests/run-uc111-pure-tests.php`.
- **El fitxer està creat a GitHub a la PR #390**, però no hi ha cap prova al servidor de preproducció.

## 2. Evidència reproduïble i hashes exactes

S'han reconstruït localment els fitxers originals **sense modificar-ne el contingut**; la comparació dels SHA dels blobs Git ha confirmat identitat abans d'executar-los. S'han fet `php -l` a tots els fitxers PHP reproduïts, sense errors.

| Fitxer | Git blob SHA verificat |
| --- | --- |
| `sif/tests/run-uc111-pure-tests.php` (nou) | `11dbc58e5e4116b944333c2c67fb8266e4c2624c` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/tests/bootstrap.php` | `36d925aeaedb0bf83b62ef02736514554d22389f` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/src/Service/NovicePromotionSecretaryNotificationPlan.php` | `325f5f6eb6a24df77375857a3a6e26af12db4584` |
| `sif/tests/Unit/NovicePromotionSecretaryNotificationPlanTest.php` | `27fb137a44cf16c0fb44a4111a4132229f362e2e` |
| `sif/src/Service/NoviceSecretaryDecisionJournalPolicy.php` | `789cc9b60a763526ddae55f0143641467f77b1a5` |
| `sif/tests/Unit/NovicePromotionSecretaryJournalPolicyTest.php` | `4f0a56a63b84d8d99afbba1a03968c035e50a1ab` |
| `sif/src/Service/NoviceSecretaryOutboxDeliveryGate.php` | `15f6698caad0c3012086b53619dea61fcfb03356` |
| `sif/tests/Unit/NovicePromotionSecretaryOutboxDeliveryGateUnitTest.php` | `5424aa8d20369bfcea378e8edab174cd34d36c5f` |
| `sif/tests/Unit/NovicePromotionSecretaryJournalMigrationContractTest.php` | `6ccf8741821289a6ab81b8edb6aabd3bce831d9c` |
| `sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql` | `10b5186f42efa0a64cbf42926c06d454a6842ccf` |
| `sif/database/migrations/2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql` | `57c90fb571605f655680cd234950c4a045a6e55d` |
| `sif/database/migrations/2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql` | `70d015afc1f757f2ade9a1469ec09f2579c5d3c6` |

## 3. Resultat executat (PHP local real)

```text
[PASS] NovicePromotionSecretaryNotificationPlanTest::testMakesTwoDistinctDeterministicIntentsWithoutExposingAddresses
[PASS] NovicePromotionSecretaryNotificationPlanTest::testRejectedDecisionSelectsSeparateTemplatesButSameImmutableRecipientKeys
[PASS] NovicePromotionSecretaryNotificationPlanTest::testFailsClosedOnUncommittedDecisionInvalidOriginAndRecipients
[PASS] NovicePromotionSecretaryJournalPolicyTest::testStagesAreStrictAndIdempotent
[PASS] NovicePromotionSecretaryJournalPolicyTest::testCannotSkipPhasesOrRecoverReviewRequiredWithoutApproval
[PASS] NovicePromotionSecretaryJournalPolicyTest::testLegacyStatusesHaveSingleSifMeaning
[PASS] NovicePromotionSecretaryOutboxDeliveryGateUnitTest::testDetectsCanonicalUc111NoticeKeyOrTemplate
[PASS] NovicePromotionSecretaryOutboxDeliveryGateUnitTest::testOtherNoticesDoNotBecomeBlockedByJournalGate
[PASS] NovicePromotionSecretaryJournalMigrationContractTest::testJournalMigrationIsImmutableAndRecipientHashesUseAnAdditiveMigration
[PASS] NovicePromotionSecretaryJournalMigrationContractTest::testJournalMembershipLookupIsIndexedAdditively
UC-111 pure gates: 10 passed, 0 failed, 10 total
NOTE: no MySQL, HTTP, SMTP, concurrency or production behavior tested.
```

Aquest és el resultat del runner de la PR #390 sobre una còpia local mínima dels **mateixos fitxers verificats amb SHA Git**. Les proves de migració contrasten text SQL, **no apliquen DDL**. Les proves del gate comproven la classificació `applies()`, **no** `lockReady()` amb PDO real.

## 4. Límits de l'evidència i portes pendents

- **Verificat aquí:** sintaxi PHP dels fitxers PHP reproduïts, integritat dels blobs, regressions pures del pla de notificació, política d'estats, classificació UC111 i contracte textual de migracions. **PASS**.
- **No verificat:** migracions aplicades en MySQL 8, integritat FK/índexs, `TestDatabase::fresh()`, journal `begin/confirm*`, locks de dues connexions, crash/replay, permisos/CSRF, binding SMTP final, projecció legacy→SIF, preproducció. **PENDENT**.
- **No desplegat / NO MERGE:** les PR #290, #327, #349, #364 i #390 es mantenen candidates. El bloqueig P0 [#311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311) continua obert.
- No s'ha escrit a `original/`, `codi-drive/`, entorns reals ni bases de dades de producció.

**Dictamen parcial:** PURE TESTS PASS (10/10); MYSQL E2E NOT RUN; SECRETARY SMTP CUTOVER NO-GO.
