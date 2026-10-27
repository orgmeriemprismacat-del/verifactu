# UC-029 — evidència de compleció local, 27/10/2026

Baseline de treball: `159745089`, continuació dels canvis locals inicials.
PHP 8.4.27, MySQL 8.4 local de test, Chromium local amb Playwright.
Fixtures sintètiques; cap banc, AEAT, SMTP, dades de client o hosting real.

## Resultats del tall final

| Comprovació | Resultat |
| --- | --- |
| `php sif/tests/run-uc029-tests.php` | **59 PASS / 0 FAIL** |
| `node intranet/tests/credit-creation.browser.cjs` | **5 PASS / 0 FAIL** |
| PHP lint de fonts/tests/configuració modificats | **27 PASS / 0 FAIL** |
| `node --check` de JS i runner navegador | **2 PASS / 0 FAIL** |
| PAY manifest: endpoint, serveis i dependències requerides | PASS, fonts presents |
| `git diff --check` | PASS |
| Regressió dirigida de baixa/canvi/USOC | **32 PASS / 6 FAIL**, mateix resultat al baseline |

No s’afegeixen els recomptes d’afirmacions internes com si fossin mètodes de
prova separats. Els 59 inclouen els guards antics i les proves noves d’alta.
La bateria de navegador cobreix la pàgina i el JS reals amb transport simulat;
no acredita la sessió corporativa del hosting.

## Cobertura nova executada

- [PASS] Prisma\Sif\Tests\Unit\CreditCreationRequestTest::testConfirmationCannotSupplyActorAmountHolderUrlOrKey
- [PASS] Prisma\Sif\Tests\Unit\CreditCreationRequestTest::testReviewRejectsInvalidDatesAndPublicEvidenceLocations
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testPreviewConfirmRecoverAreAtomicAndDoNotGenerateAnotherFiscalOrBankEntry
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testChangedHolderOrAmountCannotCreateAnotherCreditForTheSameRight
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testRolesFlagsAndApproverAreRevalidatedOnEveryCommand
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testPartialPaymentDoesNotTurnUnpaidRectifiedDebtIntoCash
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testUnrelatedRectificationAndMissingOwnershipConsentAreRejected
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testSnapshotChangeAndForeignEnrollmentCannotCommit
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testRequiredOperationalAuditFailureRollsBackCreditAndDecision
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testManualReviewPreservesMoneyAndDoesNotExpireOldCredit
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testDraftCanBeCorrectedButPreviousConfirmationCannotBeUsed
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testRecordedRefundAndCreditShareTheSameAvailableRight
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::testRejectedFiscalStateCannotBeMonetizedAfterPreview
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationHttpConcurrencyTest::testSignedHttpBoundaryAndLostResponseRecovery
- [PASS] Prisma\Sif\Tests\Integration\CreditCreationHttpConcurrencyTest::testSimultaneousConfirmationsOnIndependentMysqlConnectionsCreateOneCredit
- [PASS] Prisma\Sif\Tests\Integration\CreditBalanceActionServiceTest::testAuditedCreditCreationWritesRequestedSucceededAndReused
- [PASS] Prisma\Sif\Tests\Integration\CreditBalancePreproductionScriptTest::testCliUsesDurableWorkflowAndCannotBypassConfirmedOwnershipOrCreateRawValue

Les proves HTTP obren un servidor PHP local i executen l’endpoint real contra
MySQL: 405 en GET, 401 sense HMAC, 403 sense rol, previsualització/confirmació,
nonce HTTP repetit rebutjat, reintent de negoci amb nonce nou reutilitzat i
consulta del resultat. El client Intranet real firma una consulta que arriba
a l’API i recupera el mateix UUID; una URL productiva en TEST es rebutja.

La prova concurrent obre **dos processos i dues connexions MySQL independents**
que confirmen la mateixa proposta. Una resposta nova i una reutilitzada,
mateix UUID, una fila credit_balance, un CREDIT_CREATE i un terminal de decisió.
No és un doble de PDO ni una execució seqüencial d’aquell cas.

La prova d’error obligatori instal·la temporalment un trigger a operational_event
que rebutja la persistència. Es comprova rollback de saldo, ledger i decisió
d’èxit; el trigger es retira en finally i el reintent posterior es completa.

Les proves de CLI obren processos reals: preview no crea valor, confirmació
atòmica, reintent, rebuig d’import afegit a confirmació i de rol no autoritzat.

Els nous casos inclouen cobrament parcial, devolució parcial abans de saldo,
rectificativa aliena, titular/consentiment no confirmats, canvi de rebut i estat
AEAT, canvi autoritzat d’esborrany amb invalidació del hash anterior i revisió
manual que preserva íntegrament import i estat.

## Navegador

```text
PASS preview, safe text, explicit confirmation and double-click protection
PASS reload restores only the recovery reference and never creates automatically
PASS lost response requires status recovery and preserves the committed credit
PASS a late preview cannot confirm edited form data
PASS manual review preserves money and records the next review date
UC029 browser: 5 PASS / 0 FAIL

```

No s’injecta codi dins l’aplicació per saltar la sessió real. El harness serveix
el cos HTML real amb un CSRF sintètic i intercepta exclusivament el transport
JSON; no s’atribueix aquella simulació a les proves HTTP/MySQL reals.

## Regressions prèvies contrastades

`php sif/tests/run-uc029-upstream.php` reprodueix cinc casos econòmics dirigits
de canvi i les classes de finalització de baixa i execució USOC. S’ha repetit
amb els quatre serveis/repositoris modificats del lot inicial substituïts pels
bytes de HEAD; restauració amb try/finally abans del test final UC029.
Tant candidata com fonts originals: 32 PASS / 6 FAIL, amb línies idèntiques:

```text
FAIL Prisma\Sif\Tests\Integration\CourseChangeCommandServiceTest::testEconomicCompleteRejectsLedgerDriftAfterConfirmation: UC020b payment fence requires an owning transaction.
FAIL Prisma\Sif\Tests\Integration\CourseChangeCommandServiceTest::testEconomicCompleteReallocatesFundsBeforeAcademic: UC020b payment fence requires an owning transaction.
FAIL Prisma\Sif\Tests\Integration\CourseChangeCommandServiceTest::testLedgerBackedExcessCreatesCreditWithoutSifInvoice: UC020b payment fence requires an owning transaction.
FAIL Prisma\Sif\Tests\Integration\CourseChangeCommandServiceTest::testCreditCompensationBindsReplacementInvoiceToTarget: UC020b payment fence requires an owning transaction.
FAIL Prisma\Sif\Tests\Integration\EnrollmentCancellationFinalizeServiceTest::testMoodleFailureBecomesRecoverableAcademicReview: SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'ACTION' at row 1
FAIL Prisma\Sif\Tests\Integration\UsocCancellationExecutionServiceTest::testPreflightRejectsSpentSourceFundsBeforeAnyFiscalMutation: UC020b payment fence requires an owning transaction.
```

Cinc fallades són fixtures que criden el fence UC020b sense transacció; l’altra
és longitud d’ACTION a la finalització acadèmica. No s’han canviat aquests
consumidors per ocultar errors fora del circuit UC029. La suite bancària ampliada
del primer lot conservava també tres errors previs, documentats a l’evidència
inicial. **No s’informa CI o suite global verda.**

## Fonts exactes del tall (SHA-256)

- `intranet/CreditCreationAccess.php`: `88f670783d5f3c3cf3073f9a06aee7aed1ea08fcbff7bd1334633ec5d6931442`
- `intranet/CreditCreationClient.php`: `7b7f4e9f474dd8c6132cc9d90baf1235d96a39a45abfab64c0ef5e1e4a790692`
- `intranet/ajax/alumnes/sifCrearSaldo.php`: `6e9f1f03bd04b078d239d85832305d410cdd14653b740aa4511fd11d08ea684c`
- `intranet/config/credit-creation-deployment.json`: `51f8829061ec275e20fa3e67945c90c5cd95b883f96d1f144e1d77afc6814286`
- `intranet/config/credit-creation.runtime.example.ini`: `e7a3ee08645f650b2ce7008fc6dd86885789a45c2b5595b48c1a10a8a0c16349`
- `intranet/css/credit-creation.css`: `cb8b21d715494e67a49dbb46a25499385e5a6501cd4e4efa992b34e28f08b2b8`
- `intranet/factura-tractament.php`: `61bea21a6c8e13580d533d7f99c4c0ea27b4b0857ebfbc1615831ef9f1311893`
- `intranet/js/credit-creation.js`: `903fd8f01f60242ed2bab06e62f01ad4ede7650617e74876499270b016521086`
- `intranet/saldos-crear.php`: `ceb33a3be6e8a37350e651af32950ef1f5a2605d26618eb871e2f32a2c8e8a67`
- `intranet/tests/credit-creation.browser.cjs`: `287240b68a5fb1fed41485ed970da8db65313bc3f245f223c3a532e76511f04a`
- `sif/config/pay-domain-deployment.json`: `597d2eae7311d8c1e0b88211f71e276b03df6669aec4f0c19d00af8f778e7e19`
- `sif/config/pay-domain.development.runtime-secrets.example.ini`: `c83f1fb8936302f22d775392d8267037e65dfedb2b2601d742ad741ff8778b86`
- `sif/config/sif.php`: `afcbe951b5073b568854e9224375d174fba018d6b3d3f4501e26fd0d9fec1210`
- `sif/public/api/credits/create.php`: `5dccb7ea4c51bef71e5b94b4b80b5402182791d03c30083ad4cf052df4e017fc`
- `sif/scripts/preview-credit-balance.php`: `99f0083587b683a3251358d7cbd20bbf1689c5143bafb254abecb28bd1b0183c`
- `sif/scripts/process-credit-balance.php`: `3528a44d44d77053d6d98089fc991594479b379770dbe5af10bb6d745e01ea81`
- `sif/src/Repository/EnrollmentFundMovementRepository.php`: `52c7ddefbbbc18f5e196c580197fb2fdcd413b23d96be02a54b36a2fe2c94c5f`
- `sif/src/Repository/PaymentRepository.php`: `01474236d74314a0c190a1fc64fed716f5c0013e6c49e65228168da1a9dab27f`
- `sif/src/Service/CreditBalanceActionService.php`: `3e3c75901c37011bc58a0a64e7b3d35f570a5e2eb3ec6db6e538e9c4a5387c98`
- `sif/src/Service/CreditBalancePayloadBuilder.php`: `c25542ecd183a8cd28df6f730569b67aa5c805cdba60213c4fba4401b6edd6ef`
- `sif/src/Service/CreditCreationRequest.php`: `27d52ae70051131437b8608fe65dd4cb5fe25550234d3091450cba2ced77edea`
- `sif/src/Service/CreditCreationSourceResolver.php`: `79ffb6b10d2d9e6cb8294a9aa95851f69a89a9e40f8394fb8ab63a2dec5d5109`
- `sif/src/Service/CreditCreationWorkflow.php`: `15e55a3066fc3611c097af138d3b31e65e0a4993d3fe4bd5e1bf0178c7be573e`
- `sif/tests/Integration/CreditBalanceActionServiceTest.php`: `173f1aee927d07905f241132f86acab0df2776eca1c26b4297055e7265d6c6dc`
- `sif/tests/Integration/CreditBalancePreproductionScriptTest.php`: `7db16964b29557c06f579f233a91ad7ca03ab68978923d842f21d706a928dc47`
- `sif/tests/Integration/CreditBalanceServiceTest.php`: `9a5b7a5e8eb4433a91664a74dfc58da98a1f9bf9b8cc45319f91262cddcdcf22`
- `sif/tests/Integration/CreditCreationHttpConcurrencyTest.php`: `e16515b886a11451bdb61f336fbc2dc8a0735c82cc406237216655a2051f9c04`
- `sif/tests/Integration/CreditCreationWorkflowTest.php`: `c628a4ba358a8e2d1024d56a6848d947329eccbe10b51ab763abb15d7efe9b92`
- `sif/tests/Integration/CreditInvoiceLotIsolationTest.php`: `91e326520f67da86bbb64a75a548b7dc697cfc15aaf4b8209d5e240de9920699`
- `sif/tests/Support/CreditCreationFixture.php`: `15e91b1cc84a16e3d1a25ca3a9582c3d12c2e372b5cac2af8323fd3787255d52`
- `sif/tests/Unit/CreditBalancePayloadBuilderTest.php`: `0f5a5a9b092e55788e96f5832a3747ad93917b0d23480688b653b9ef76dbe886`
- `sif/tests/Unit/CreditCreationRequestTest.php`: `502d9f75f4cdf6438ffa8fd0d8c49b09b121702e7d1b00a6d046bab78ae35271`
- `sif/tests/run-uc029-tests.php`: `cc4dd6c460e47ddfe3e302fafdc50b929e92fa85b64d550e749ce7f2c3d38f45`
- `sif/tests/run-uc029-upstream.php`: `75ad3a8a0376bc6ebd7da6c856a271d4e1d588ea91ecb70307094b1b2ff90391`

## Estat de lliurament

DOCUMENTAT/IMPLEMENTAT/PROVAT localment. No commit nou ni PR/fusió a main,
CI, verificació corporativa DEV/PRE, activació de flags o desplegament.
Proves privades de titularitat i consentiment representades per referències
sintètiques; el programari registra l’aprovació comptable autoritzada, no
certifica un banc. La validació fiscal dels casos reals continua separada.

[Contracte i activitats](../../04-casos-us/UC-029/02-implementacio-completa-2026-10-27.md).
