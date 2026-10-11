# Desbloqueig de sintaxi i càrrega PHP del SIF · 2026-10-09

**Propietari:** Codex GENERAL. **PR:** [#399](https://github.com/orgmeriemprismacat-del/verifactu/pull/399). **Branca:** `codex/sif-php-parse-repair-2026-10-09`. **Base:** `8f5e6c8faadbaf91810061e9755f634f9d2e0e69`. **Commit del codi provat:** `0dc155705cb0d1207acfe51b952f625e78d0ce32`.

Després de superar les migracions amb la candidata de [#391](https://github.com/orgmeriemprismacat-del/verifactu/pull/391), la suite global no podia carregar les classes de test per un error de parser. El lint complet va revelar també un error al servei de saldos. Corregits aquests dos errors, la càrrega va detectar un tercer defecte de resolució del tipus PDO. Es corregeixen en aquest lot separat de les migracions.

| Fitxer | Defecte | Canvi acotat / propietat |
|---|---|---|
| [CreditBalancePayloadBuilder.php](../../sif/src/Service/CreditBalancePayloadBuilder.php) | Dos `\n` literals apareixen dins de `movementDate(...)`; PHP rebutja el fitxer | Substituir-los per salts de línia reals. Es manté la validació de data introduïda al commit `9929c6e12`. PR compartides #166/#147 contrastades |
| [BankReceiptPaymentContractTest.php](../../sif/tests/Integration/BankReceiptPaymentContractTest.php) | Tres fragments de codi entre cometes dobles intenten interpolar `$payload` i `$actor` | Escapar els dòlars per comparar el text literal. Cap asserció eliminada ni suavitzada. #229 també conservava el defecte al HEAD `39cdc906581fe14112175e27ca3deec4139695e6` |
| [RedsysGroupPaymentIntentServiceTest.php](../../sif/tests/Integration/RedsysGroupPaymentIntentServiceTest.php) | El fake PDO resol `PDOStatement` dins del namespace dels tests, classe inexistent; el lint no ho detecta | Afegir `use PDOStatement` per resoldre el pare i el tipus de retorn. Mateix defecte a #229 i a `main@74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a` |

La candidata #166 (`c85b6ea14abed733e10046d8aa34d0abf82bce52`) conserva el mateix defecte del builder. #147 (`2d13fb1226f02ec25ce8d3c2b4faf591c8daf3e7`) conté una versió anterior amb altres diferències funcionals; no s'ha importat el fitxer sencer. No es canvia cap contracte de pagament, endpoint, SQL, original o snapshot.

La nova auditoria UC-016 [#394](https://github.com/orgmeriemprismacat-del/verifactu/pull/394), HEAD `4a10b7f84a81d9453308d0a238f5309c7998054a`, afegeix només quatre documents i assenyala explícitament proves de grup pendents. S'ha llegit el seu dossier d'evidències i contrastat la llista de fitxers: no implementa aquesta reparació. Aquest lot no valida el ledger individual ni les candidatures UC-016A/B.

## Validació directa

PHP CLI 8.4.22, Windows. Executats tots els mètodes públics `test*` de les dues classes existents, amb errors PHP convertits en excepcions:

- `CreditBalancePayloadBuilderTest`: **5 PASS**, incloses data impossible i futura, compensació normalitzada i import invàlid.
- `BankReceiptPaymentContractTest`: **3 PASS**, identitat/rols del servidor, dependències de preflight i gate global.
- Lint de `sif/src`, `sif/tests`, `sif/scripts`, `sif/public` i `sif/config`: **938 fitxers correctes, exit 0**.
- Després del tercer canvi, càrrega conjunta amb `tests/bootstrap.php` i els mateixos tres globs del runner: **412 fitxers / 412 classes / 1.725 mètodes descoberts**, exit 0. És una comprovació de càrrega; no són 1.725 proves executades. Lint del fitxer de grup també correcte.
- `git diff --check`: correcte.

La comprovació de sintaxi s'ha fet per lots de 30 fitxers, convertint qualsevol sortida no nul·la a 1 perquè `xargs` no abandoni la resta de l'inventari quan PHP retorna 255. El recompte no inclou els artefactes ignorats de `sif/var/`.

```bash
find sif/src sif/tests sif/scripts sif/public sif/config -type f -name '*.php' -print0 |
  xargs -0 -n 30 bash -c 'php -l "$@" || exit 1' _
```

## Composició de la prova global

La font QA parteix dels blobs Git exactes de la base, amb les tres correccions d'aquest lot i **només** la migració preparatòria de #391 (blob `9c914b416c622ffd8bb2f4df125030ca21e931d6`). Aquesta composició és local; la migració no forma part del diff d'aquesta branca. Sense #391, la base encara falla preparant `course_change_event`.

Entorn: PHP 8.4.22, MySQL 8.0.40 nou a `127.0.0.1:13319`, MySQL X i log binari desactivats, usuari amb permisos només a tres bases sintètiques, INI privat buit explícit, `SIF_ENV=test`, AEAT desactivat. Runner canònic: `php sif/tests/run-tests.php`. No substitueix Linux/MySQL 8.4 de CI ni acredita serveis externs, preproducció o desplegament.

## Estat de la candidata

**DOCUMENTAT / IMPLEMENTAT:** tres correccions delimitades, sense canvis funcionals deliberats ni assertions relaxades. **PROVAT / VERIFICAT:** les vuit proves directes, el lint i la càrrega conjunta descrits; la suite completa arriba al recompte final. **PENDENT:** 30 fallades de la composició continuen obertes després de resoldre una omissió de la còpia de QA; CI executable i contrast de les UC afectades. La candidata roman DRAFT. **DESPLEGAT:** no.

`main` recontrastat a `74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a`: cap diferència respecte la base en els tres fitxers reparats, migracions, motor de migració, suport o runner de tests. Els nous canvis de domini UC-012/guards de rectificació d'aquest `main` no formen part de la composició provada.

CI externa: el workflow dedicat de #391, [run 37986461960](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37986461960), acaba `failure` amb `steps=null` al job `114009563269`; no és cap prova executada. El bloqueig de compte acreditat a #308 continua pendent de resolució externa. Cap merge en aquest lot.

## Resultat final de la suite local

Runner canònic, sense canviar ni ometre cap test: **1.694 PASS / 31 FAIL**, **1.725 mètodes executats**, exit 1. La durada de 807,3 s inclou preparar i aturar MySQL. No és una suite verda. S'han registrat també **22 warnings PHP**, que el runner no transforma automàticament en FAIL.

Els vuit tests del builder/contracte bancari tornen a passar dins la suite. `RedsysGroupPaymentIntentServiceTest` executa **5 PASS / 3 FAIL**: passen el replay, import contradictori, callback pendent de sync, cobrament històric abans de SIF i dues fraccions amb una factura; fallen els tres casos de cobertura UC-004 anterior al cobrament. Aquesta evidència és útil per a #394, però no acredita tot UC-016.

La còpia QA contenia 4.573 fitxers exportats amb bytes Git exactes i els tres fitxers corregits. El filtre de fonts de `codi-drive/` havia omès `.htaccess`: **F20 és una incidència de preparació de QA**, no un defecte atribuït a UC-015. Després de finalitzar la suite s'ha restaurat el blob `eafeb7b895344cad698a44a1bc892e1b0d25b3e5` i repetit tota `PackConfirmationTokenBoundaryTest`, amb warnings convertits en excepcions: **4 PASS / 0 FAIL**. Els quatre casos ja figuraven a l'execució global; no s'afegeixen com a cobertura nova ni es reescriu el seu resultat original. Resten **30 fallades obertes**. No s'ha repetit la suite global després de restaurar el fitxer.

La comprovació de processos i del port 13319 confirma que la instància MySQL sintètica està aturada. No hi ha cap procés de QA pendent.

## Classificació i coordinació de les fallades

Els identificadors corresponen al llistat F01–F31 de sota. La columna de coordinació indica amb qui contrastar el contracte o la candidata; no atribueix una correcció encara inexistent.

| Casos | Evidència / següent contrast | Coordinació |
|---|---|---|
| F01 | El contracte exigeix `registerByNumVisibleInTransaction`, mentre l'API resol la factura abans de registrar per UUID. Revisar el contracte complet, sense eliminar la comprovació per fer-lo passar | UC-024/012, #174/#224 |
| F02 | Dues compensacions legítimes amb claus explícites diferents topen amb una clau duplicada; cal resoldre servei/índex i conservar idempotència | UC-006/029a; #166/#217 i solapament #147 |
| F03 | L'acció `CANCELLATION_ACCESS_RECONCILIATION_REQUIRED` té 43 caràcters i `academic_economic_state_event.ACTION` és VARCHAR(40). La recuperació de Moodle falla amb SQL 1406 | UC-027/072/095; esquema compartit, no canviar migracions aplicades |
| F04, F10 | Els mateixos tests canvien `SIF_ENV` a preproducció abans de `TestDatabase::fresh()`; el guard destructiu els rebutja correctament | QA GENERAL / UC-001/017. Mantenir el guard; separar preparació de fixture i entorn de servei |
| F09, F11, F23 | Interpolació accidental de `$normalized`, `$tipusDesc` i `$validDesc` en patrons literals. També hi ha warnings de `$status` i de `$canReconcile` en tests que el runner compta com PASS | Següent lot QA acotat; UC-001/009/006/017, #217/#223 quan pertoqui |
| F05–F07, F24 | Contractes de cutover/projecció de regal, FK de l'outbox amb factura i replay del worker. Cal distingir fixture desfasada de defecte funcional abans de modificar codi | UC-017/018/003 i components UC-004 compartits |
| F08, F12, F17 | Discrepàncies de consulta de família fiscal, recompte de sincronització i enllaç a factura rectificada | UC-008/005/004/063; contrast de resultats i fixtures |
| F13–F16, F30 | Contracte de referència bancària, tres casos de fraccions/reconciliació i contracte de factura prèvia | UC-002/019; #215 i seguiment #383/#386 |
| F18 | El preflight no conté el check de taula exigit pel test | UC-111, revisar contra el preflight i runner canònics vigents |
| F19, F21 | Checkout de pack i tests que encara llegeixen documents de `documentacio/07-uml-integrat/`, absents a la base i preservats sota `documentacio-pendent-validacio/` | UC-015, auditoria #392; no restituir documents antics silenciosament |
| F20 | Omissió local de `.htaccess`, resolta amb el blob exacte i repetició 4/4 | QA GENERAL, tancada en aquesta sessió |
| F22 | Comparació estricta d'ID: enter 710 vs cadena '710' | UC-014; contrastar contracte de tipus i PDO entre entorns |
| F25–F29 | Idempotència de factura de grup, tres casos de cobertura prèvia i replay del worker. No són errors de càrrega després d'importar PDOStatement | UC-016/004/003; contrastar amb #394, sense integrar #240/#234 en bloc |
| F31 | El contracte USOC exigeix un patró de tractament d'error que no troba al llegat | UC-013/006; #223/#217 |

Els 30 FAIL restants **no són necessàriament 30 defectes funcionals independents**. Els patrons literals, fixtures i comprovacions d'entorn necessiten correcció/contrast específic; les diferències econòmiques, de cobertura i de replay mantenen els seus gates oberts.

### Llistat observat

Primera línia exacta de cada fallada del runner, sense el prefix de namespace comú `Prisma\\Sif\\Tests\\Integration\\`. Els missatges multilínia íntegres es conserven al log amb hash indicat a continuació.

```text
F01 ClaimPaymentInternalApiContractTest::testSignedClaimPaymentApiKeepsIdentityAndAuditServerSide: Expected string to contain 'registerByNumVisibleInTransaction'
F02 CreditBalanceServiceTest::testAllowsTwoLegitimateSameAmountCompensationsWithDifferentExplicitKeys: Duplicate key detected, but existing compensation could not be loaded.
F03 EnrollmentCancellationFinalizeServiceTest::testMoodleFailureBecomesRecoverableAcademicReview: SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'ACTION' at row 1
F04 GiftAeatInvoicePayloadEnricherTest::testPreproductionGiftBuildsOfficialAeatSnapshotAndPersistsIt: Destructive test actions require SIF_ENV=test.
F05 GiftCheckoutWebCutoverBoundaryTest::testLegacyWwwBrowserReturnsFailClosedAfterCutoverAndEscapeLegacyEmail: Expected string to contain 'SIF_REDSYS_GIFT_CUTOVER_ENABLED'
F06 GiftLegacySyncProjectionTest::testCandidatePaymentPageRecognisesSifPaidProjection: Expected string to contain 'SIF\\s+\\S+\\s+PAID'
F07 GiftPaymentNotificationServiceTest::testEnqueuesBuyerNotificationWithoutRawGiftCode: SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row: a foreign key constraint fails (`sif_test_general`.`notification_outbox`, CONSTRAINT `fk_notification_invoice` FOREIGN KEY (`UUID_FACTURA`) REFERENCES `factura` (`UUID_FACTURA`))
F08 InvoiceFiscalFamilyQueryTest::testMultiParticipantRectificationSearchStillHonoursResolvedInvoiceScope: Expected '0,0', got ''
F09 InvoiceIssuePreproductionVerificationTest::testVerifierSanitizesPersonalAndSensitiveEvidence: Expected string to contain 'str_contains(, \'secret\')'
F10 IssueInvoiceTest::testQualifiedEnvironmentBuildsOfficialSnapshotServerSide: Destructive test actions require SIF_ENV=test.
F11 LegacyPrismaStudentCourseChangeBoundaryTest::testLegacyAdapterRunsWithInlineCommunicationsDisabled: Expected string to contain '\'true\',
F12 LegacyRelationsTest::testLegacySyncRunsOnlyWhenCalledAfterSifSuccess: Expected 1, got 2
F13 ManualInstallmentIntranetContractTest::testPaymentsWorkspaceRoutesInstallmentsThroughCanonicalSifPaymentFlow: Expected string to contain 'Cal indicar una referència bancària estable'
F14 ManualInstallmentPaymentServiceTest::testRegistersInstallmentsAgainstExistingInvoiceWithoutDuplicatingFiscalRecord: External receipt already exists with a different amount
F15 ManualInstallmentPaymentServiceTest::testReconcilesExistingTransferInsteadOfCreatingSecondManualCharge: Expected true, got false
F16 ManualInstallmentPaymentServiceTest::testRejectsCrossChannelReferenceWhenAmountDiffers: Expected exception Prisma\Sif\Exception\SifException was not thrown
F17 ManualRectificationServiceTest::testRectificationUsesCurrentIssueYearInsteadOfOriginalInvoiceYear: Expected 'A2025/000123', got NULL
F18 NovicePromotionPreproductionBoundaryTest::testPreflightCoversRequiredUc111RuntimeSurfaces: Expected string to contain '\'commercial_operation_table\''
F19 PackCheckoutBoundaryTest::testPackCheckoutUsesServerAuthoritativeHolderAndEscapesPostedHtml: Expected string to contain '$redsysPaymentUrl = $validatedPackCheckout !== null'
F20 PackConfirmationTokenBoundaryTest::testBrowserPostsTokenAndUsesScopedHttpOnlyCookie: Could not read PACK fragment routing boundary
F21 PackDocumentationConsistencyTest::testIntegratedPackDocumentationMatchesExecutablePackNContract: Could not load UC-015 documentation
F22 RedsysCoursePaymentIntentServiceTest::testCreatesIntentFromAuthoritativePendingBalance: Expected 710, got '710'
F23 RedsysGiftPreproductionVerificationTest::testVerifierSanitizesSensitiveEvidence: Expected string to contain 'str_contains(, \'secret\')'
F24 RedsysGiftWorkerEndToEndTest::testGiftCallbackWorkerAndReplayKeepInvoicePaymentAndEntitlementIdempotent: Expected false, got true
F25 RedsysGroupInvoiceServiceTest::testIssuesInvoiceAndPaymentFromValidatedRedsysGroupNotification: Idempotency key already exists with different payload
F26 RedsysGroupPaymentIntentServiceTest::testBeforePaymentGroupInvoiceIsReusedForFirstRedsysCharge: Expected 2, got 0
F27 RedsysGroupPaymentIntentServiceTest::testPartialBeforePaymentCoverageBlocksGroupCheckout: Expected 1, got 0
F28 RedsysGroupPaymentIntentServiceTest::testLinkedBeforePaymentInvoiceRequiresLegacyAndSifPaidProjectionToMatch: Expected exception Prisma\Sif\Exception\SifException was not thrown
F29 RedsysGroupWorkerEndToEndTest::testPartialGroupWorkerReplayDoesNotDuplicateFiscalOrEconomicEffects: Expected true, got false
F30 Uc002LegacyPaymentBoundaryTest::testInvoiceBeforePaymentCannotCreateAnotherInvoice: Expected string to contain '\'resolution\' => \'INVOICE_ISSUED_WITH_INITIAL_PAYMENT\''
F31 UsocLegacyLifecycleSecurityTest::testCourseChangeAndCancellationArePostCsrfAndFailClosedForUsoc: Expected string to contain 'if ($status >= 500)'
```

## Traçabilitat de QA i CI

Evidència local ignorada a `sif/var/qa-sif-parse-20261009/` (no s'inclouen bases, secrets ni artefactes generats al commit):

| Artefacte | SHA-256 |
|---|---|
| `sif-lint-all.log` | `894aef300a885e8f7d4d2291644beea46bf7fe702e474a7ff32ccff365ae119b` |
| `attempt-v2/sif-suite.log` | `d8cb73760c3c4fb6b1fb5a57b2c084e881a17e6288fcd6ed695505877e69e1b6` |
| `attempt-v2/sif-suite.stderr.log` | `1115e92c921b63a2f5d239421ef97c259dcb4e36bb08902c20c60eb432b35078` |
| `attempt-v2/pack-recheck.log` | `ab098343815d1834a05aa6e9f85581698f0ff45d3b05567591e2f3763559d2f8` |

Al commit de codi `0dc155705`, GitHub [SIF checks 37988150830](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37988150830) (job `114015221807`) i [SIF PHP MySQL tests 37988150633](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37988150633) (job `114015221120`) acaben `failure` amb `steps=null`. No aporten evidència d'execució remota.

**Següent treball general executable:** lot separat de reparació dels patrons literals i preparació segura de fixtures, després de recontrastar els propietaris. Les divergències de servei/esquema s'han de resoldre en lots de la UC amb proves dirigides; no canviar assertions funcionals per convertir el resum en verd. #391 conserva la seva validació independent de vuit escenaris de migració i els seus requisits d'upgrade. Aquest recompte no acredita un lliurament funcional ni un desplegament.
