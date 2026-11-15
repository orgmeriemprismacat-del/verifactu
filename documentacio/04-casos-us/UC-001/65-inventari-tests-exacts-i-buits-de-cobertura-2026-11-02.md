# UC-001 · Inventari de regressions existents i buits de cobertura, per mètode

**Data:** 02/11/2026. **Main inspeccionat:** `dd9fb575890413e0dae155faa0a2c60c76aef890`. **Estat:** inventari **estàtic de fitxers i funcions de test**, encara no execució. Amplia [57 — matriu de proves i acceptació](57-matriu-proves-i-acceptacio-2026-10-29.md) i [64 — protocol sense SSH](64-protocol-acceptacio-sense-ssh-i-evidencies-2026-11-02.md). **No** duplicar scripts ni afirmar PASS perquè els seus mètodes existeixin.

## 1. Cobertura present als fitxers inspeccionats

S'han recuperat d'onze fitxers de test existents els mètodes públics amb prefix `test`; el recompte és un **inventari de mètodes escrits**, no d'assertions ni de tests executats. Els fixtures i suites compartides d'altres UC no entren en aquest recompte.

| Fitxer real | Mètodes públics `test*` | Naturalesa principal |
|---|---:|---|
| [`InvoicePayloadValidatorTest.php`](../../../sif/tests/Unit/InvoicePayloadValidatorTest.php) | **38** | Unitari: sèrie/tipus, imports exactes, exempcions, llistes, identitat i trace |
| [`IssueInvoiceTest.php`](../../../sif/tests/Integration/IssueInvoiceTest.php) | **21** | SIF i MySQL sintètic: graf fiscal, sèrie, cobertura, pagament inicial, rollback |
| [`InternalInvoiceIssuePayloadPolicyTest.php`](../../../sif/tests/Unit/InternalInvoiceIssuePayloadPolicyTest.php) | **11** | Policy de seguretat: no Redsys genèric, no R, no UC004, actor servidor |
| [`PayloadIdempotencyValidatorTest.php`](../../../sif/tests/Unit/PayloadIdempotencyValidatorTest.php) | **5** | Canonicalització, camps traça exclosos, diners i ordre de llista |
| [`InternalInvoiceIssueScopeResolverTest.php`](../../../sif/tests/Unit/InternalInvoiceIssueScopeResolverTest.php) | **3** | Rols d'escriptura i fail-closed |
| [`InternalApiAuthenticatorTest.php`](../../../sif/tests/Integration/InternalApiAuthenticatorTest.php) | **2** | Firma HMAC i nonce anti-replay amb MySQL local |
| [`InvoiceIssueContentionTest.php`](../../../sif/tests/Integration/InvoiceIssueContentionTest.php) | **2** | Concurrència entre dues connexions MySQL |
| [`InvoiceIssueSignedHttpTest.php`](../../../sif/tests/Integration/InvoiceIssueSignedHttpTest.php) | **1** | HTTP real via servidor PHP loopback local i MySQL sintètic |
| [`InvoiceIssuePreproductionVerificationTest.php`](../../../sif/tests/Integration/InvoiceIssuePreproductionVerificationTest.php) | **4** | Verificador de dades, cadena i sanejament d'evidències sobre fixture |
| [`InvoiceIssuePreflightScriptTest.php`](../../../sif/tests/Integration/InvoiceIssuePreflightScriptTest.php) | **1** | Preflight documentat i estructura del script; no preflight executat al hosting |
| [`InvoiceIssueHttpEndpointTest.php`](../../../sif/tests/Integration/InvoiceIssueHttpEndpointTest.php) | **1** | Test d'asserccions sobre codi font d'`issue.php`, **NO HTTP** |
| **Total inspeccionat** | **89 mètodes** | No equival a 89 tests PASS, ni a la totalitat del projecte |

**Advertiment de runner:** `run-uc001-reviewed-tests.php --unit` no carrega aquests onze fitxers exactament tots alhora; `--mysql` i `--unit` són dues seleccions diferents. Els recomptes anteriors són del **conjunt de fitxers inspeccionats**; no comparar-los directament amb el total retornat per un runner sense consultar la seva llista de classes i les dependències carregades.

## 2. Contractes verificables, amb nom del test real

| Contracte UC-001 | Mètode/test localitzat | Resultat que es podria acreditar en executar-lo | Límits |
|---|---|---|---|
| Sense firma ni rol d'emissió no hi ha factura | `InvoiceIssueSignedHttpTest::testSignedHttpIssuancePermissionsReplayAndConflict` | 405/401/403 i cap mutació; 200 en rol acceptat | Només PHP loopback, no Apache/PRE |
| Mateix nonce HMAC no es reaprofita | `InternalApiAuthenticatorTest::testAuthenticatesSignedRequestAndRejectsReplay` | 409 anti-replay | No és el hash de negoci |
| Firma falsa no registra nonce | `InternalApiAuthenticatorTest::testRejectsInvalidSignatureWithoutClaimingRequest` | 401 sense nonce | Prova en DB sintètica |
| Nou request ID però mateixa factura de negoci | `InvoiceIssueSignedHttpTest::testSignedHttpIssuancePermissionsReplayAndConflict`; `IssueInvoiceTest::testIssueInvoiceReusesExistingInvoiceForSameIdempotencyKey` | UUID/número iguals | Execució pendent, no inferir from docs |
| Payload divergent amb clau repetida | `PayloadIdempotencyValidatorTest::testChangingMoneyOrListOrderIsConflict`; `InvoiceIssueSignedHttpTest::testSignedHttpIssuancePermissionsReplayAndConflict` | 409, sense segona factura | L'ordre de llista és significatiu |
| El nou request ID no canvia fingerprint fiscal | `PayloadIdempotencyValidatorTest::testTraceMetadataDoesNotChangeBusinessIdempotencyHash` | Hash mateix sense `request_id/correlation_id/actor_role/actor_type` | `created_by` i negoci no exclosos |
| Config de rols absent | `InternalInvoiceIssueScopeResolverTest::testFailsClosedWhenWriteRolesAreNotConfigured` | No autoritzar | No prova permisos de sessió INTRANET |
| REDSYS/R/UC004 només per flux especialitzat | `InternalInvoiceIssuePayloadPolicyTest::testRejectsRedsysInvoiceThroughGenericInternalEndpoint`, `testRejectsRedsysPaymentThroughGenericInternalEndpoint`, `testRejectsInvoiceBeforePaymentBypass`, `testRejectsRectificationsBeforeTheGenericIssuerCanBeCalled` | Rebuig al policy d'`issue.php` | La validesa del flux especialitzat es prova a la UC propietària |
| AEAT fields no acceptats del caller | `InternalInvoiceIssuePayloadPolicyTest::testRejectsCallerSuppliedNativeAeatStructures` | 422 / control de propietat fiscal | No certifica validació XSD AEAT |
| Imports exactes i sense floats | `InvoicePayloadValidatorTest::testRejectsSubcentFloatsScientificNotationAndNonCanonicalMoney`, `testRejectsEvenWholeValuedFloatMoneyAtTheFiscalBoundary` | Rebuig abans de numeració | Format productor comercial separat |
| Capçalera/línies han de quadrar | `InvoicePayloadValidatorTest::testRejectsHeaderTotalThatDoesNotMatchLines`, `testRejectsHeaderDiscountThatDoesNotMatchLines`, `testRejectsHeaderTaxableBaseThatDoesNotMatchLines` | 422 en dissonàncies | No prova totes les combinacions fiscals del producte |
| Exempcions exigeixen causa i IVA 0 | `InvoicePayloadValidatorTest::testRejectsMissingExemptionAtHeaderAndLine`, `testRejectsExemptNonZeroVatWithoutRounding`, `testExemptionCodeValidationDoesNotInferEligibility` | Rebuig d'informes fiscals invàlids | Elegibilitat jurídica de l'exempció segueix separada |
| Una sola ALTA i cua fiscal per factura | `IssueInvoiceTest::testIssueInvoiceCreatesFiscalRecordAndQueue` | 1 registre/cua, UUID fiscal, hash en cadena | No prova recepció AEAT |
| Cap número d'any incorrecte | `IssueInvoiceTest::testRejectsFiscalYearDifferentFromServerIssueYearBeforeMutation`, `testCrossYearReplayUsesOriginalFiscalYearWithoutRenumbering` | Rebuig o replay sense renumerar | Cal confirmar rellotge/hora servidor |
| Pagament inicial estable i atòmic | `IssueInvoiceTest::testInvoiceInitialPaymentRequiresStableMovementDateBeforeMutation`, `testIssueInvoiceWithPaymentCreatesPaymentTransactionAndAllocation` | CHARGE/assignació o rebuig si manca data | No substitueix UC-002/086 |
| Un origen no té dues factures genèriques | `IssueInvoiceTest::testRejectsNewInvoiceKeyForAlreadyCoveredCommercialOperationBeforeNumbering`, `testRejectsSecondCommercialOperationForSameSourceBeforeFiscalNumbering` | Rebuig abans de numeració | Fraccionaments explícits UC-023 tenen ledger propi |
| Commit-hook és atòmic al graf | `IssueInvoiceTest::testBeforeCommitHookRollsBackInvoiceGraphOnFailure` | Rollback en fallo precommit | **No** simula necessàriament ACK ambigu després del COMMIT |
| Contenció dues connexions | `InvoiceIssueContentionTest::testContendedEquivalentCommandReusesOneInvoiceAfterCommit`, `testContendedChangedCommandIsRejectedAfterCommit` | 1 factura/seq/cua/job; reús o conflicte | Local MySQL, no dues sessions d'Apache |
| Hash, cadena, registre i manipulat | `InvoiceIssuePreproductionVerificationTest::testVerifierDetectsTamperedVisibleNumberAndBrokenFiscalChain` | Detector en BD sintètica | No evidència de PRE |
| Verificador només lectura i sanejament | `InvoiceIssuePreproductionVerificationTest::testVerifierIsReadOnlyAndChecksUc001EvidenceChain`, `testVerifierSanitizesPersonalAndSensitiveEvidence` | Sense emissions / sortida controlada | No significa que s'hagi executat sobre factura real |
| HTTP endpoint signat té el contracte esperat | `InvoiceIssueHttpEndpointTest::testGenericIssueEndpointRequiresSignedInternalActorAndWriteScope` | **Inspecció de codi**, no paquet HTTP | No comptar com a E2E |

Aquesta correspondència **no** significa que els tests s'hagin executat ni que tots siguin seleccionats pel mateix runner. És l'inventari exacte que falta en matrius genèriques per decidir quina evidència pot justificar cada gate.

## 3. Gaps demostrats o no coberts per aquest inventari

1. **Distinció HTTP 400/422:** `issue.php` retorna 422 per `json_decode` invàlid i 400 si `file_get_contents('php://input')` falla; els tests HTTP sintètics inspeccionats no tenen un cas explícit separat per al JSON sintàcticament invàlid ni per fallada física del cos. **Cobertura E2E d'aquest detall: PENDENT**; contracte documentat a [54](54-contracte-api-issue-2026-10-29.md).
2. **ACK de COMMIT ambigu:** `TransactionRunner` contempla un `503` quan `commit()` no es confirma i `testBeforeCommitHookRollsBackInvoiceGraphOnFailure` només cobreix el precommit. El **nucli de transaccions SÍ té proves específiques**, localitzades i executades en l'addenda posterior: `TransactionRunnerFailureTest` i `TransactionRunnerTest`. El pendent concret és el recorregut integrat UC-001 (InvoiceService, HMAC, ACK incert, consulta/replay i absència de duplicat), no una manca general de tests del `TransactionRunner`.
3. **E2E en PRE, Apache i cookies/rols reals:** el servidor PHP loopback de `InvoiceIssueSignedHttpTest` no inspecciona el desplegament Apache/PAY, els secrets reals ni els prefixos DEV/PRE de la intranet compartida.
4. **Factures fraccionades i receptors múltiples:** el runner MySQL inclou suites de cobertura comercial, però aquests onze fitxers no tanquen per si sols tots els casos de `commercial_course_invoice_coverage`, `course_payment_fiscal_allocation`, `shared_recipient_payment_request` o el ledger d'UC-088. Són proves a reconciliar amb les UC propietàries i la PR #1410.
5. **PDF immutable/QR/AEAT real:** els asserts de job, hash i cua local no certifiquen que un PDF final sigui descarregable ni que l'AEAT hagi rebut/acceptat un registre.
6. **Còpia real de l'esquema i migracions:** que `TestDatabase::fresh()` recreï `sif_test*` no acredita compatibilitat de `sif_dev` o `sif_pre`, ni migració de dades originals.
7. **Disponibilitat del CLI al hosting:** `preflight` i `verify-preproduction` requereixen CLI; el darrer també `proc_open`. Sense operador autoritzat, gate bloquejat, no superat.

**No es tracta automàticament de bugs del codi.** El qualificatiu correcte és **buit de prova dins del conjunt inspeccionat / verificació pendent**. No crear issues o targetes duplicades sense contrast amb #294, #444 i les proves compartides que tenen altres branques.

### Revisió del supòsit «ACK incert sense proves» — cobertura compartida confirmada

La llista inicial d'onze fitxers **no era una cerca exhaustiva de tot el repositori**. La revisió de les suites compartides a `main@dd9fb575890413e0dae155faa0a2c60c76aef890` ha localitzat aquests **tests addicionals escrits**, que **no modifiquen el recompte d'89 mètodes dels onze fitxers**:

| Font compartida real | Comportament específic inspeccionat | Límit d'atribució |
|---|---|---|
| [`run-uc020b-commit-acknowledgement-offline.php`](../../../sif/tests/run-uc020b-commit-acknowledgement-offline.php) | Un doble PDO prova `success`, `false`, excepció *before commit*, excepció *after commit* (que podria haver deixat efecte durable), i garanteix una sola crida a `commit()`; també prova rollback best-effort | Cobreix `SensitiveDiscountCommitAcknowledgement` de **UC-020b**, **no** el `TransactionRunner` de UC-001 ni un HTTP HMAC amb resposta perduda |
| [`run-uc002-postcommit-ack-guard-offline.php`](../../../sif/tests/run-uc002-postcommit-ack-guard-offline.php) | Rebutja `recovery_required=true`, `HTTP 202`, `204`, `502`, replay que muta i respostes contradictòries | Cobreix `Uc002PostcommitAckGuard`, **no** el commit físic de `issueInvoice` |
| [`PaymentActionGatewayTransactionTest.php`](../../../sif/tests/Unit/PaymentActionGatewayTransactionTest.php) | Rollback si fallen el negoci o terminal d'auditoria, terminal `REUSED` en replay i petició `REQUESTED` abans de la mutació | És una prova amb PDO en memòria, no la prova d'ACK ambigu de MySQL/UC-001 |
| [`PaymentActionReconciliationTest.php`](../../../sif/tests/Integration/PaymentActionReconciliationTest.php) | Esdeveniments `REQUESTED` orfes, conciliació, detecció de `MISSING_TERMINAL`, `AMBIGUOUS` i incidència idempotent | MySQL sintètic UC-086; no certifica que un reintent de factura UC-001 després d'ACK perdut no dupliqui efectes al hosting |
| [`TransactionRunner.php`](../../../sif/src/Database/TransactionRunner.php) | El codi de producció emet `503` quan `commit()` torna `false`, sense repetir automàticament el callback | **Codi implementat**, no resulta en un PASS de prova sense execució |

**Conclusió actualitzada amb la prova local posterior:** la gestió d'ACK incert de `TransactionRunner` **sí està provada a nivell unitari (11/11 PASS)** i la prova dirigida completa inclou també **8/8 PASS d'idempotència i rols** (**19/19 PASS**), a més de les proves parcials UC-002/020b/086. No s'ha acreditat encara el recorregut conjunt `InvoiceService::issueInvoice` + `TransactionRunner` + HTTP HMAC amb `commit` possiblement durable, ACK perdut, nou nonce i **mateixa clau fiscal**, verificant que no es dupliquen factura, registre, cua ni pagament. Aquest és el gap QA-003 que es conserva.

### Execució local real dirigida: transaccions, idempotència i rols (02/11/2026)

**IMPORTANT: a diferència de l'inventari inicial, aquesta és una execució real i delimitada.** S'han recuperat exactament deu fitxers de `main@dd9fb575890413e0dae155faa0a2c60c76aef890`, en còpies temporals **fora del repo i sense secrets**, i s'ha comprovat `git hash-object` de cadascuna abans d'invocar per reflexió els mètodes `test*` amb **PHP CLI 8.4.24**:

| Font exacta GitHub | Git blob SHA-1 contrastat |
|---|---|
| [`TransactionRunner.php`](../../../sif/src/Database/TransactionRunner.php) | `2d34fbabf9b24c6cebcfb1a848f6b05644347da9` |
| [`SifException.php`](../../../sif/src/Exception/SifException.php) | `666b776e462322f5112b52908a178e9a026cc979` |
| [`Assert.php`](../../../sif/tests/Support/Assert.php) | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| [`TransactionRunnerFailureTest.php`](../../../sif/tests/Unit/TransactionRunnerFailureTest.php) | `bf78767bfe7b6b050f7bf694e358bb16a972e0e8` |
| [`TransactionRunnerTest.php`](../../../sif/tests/Unit/TransactionRunnerTest.php) | `695cb6be558393cbdd466f9c8e8f83cb815e304c` |
| [`PayloadIdempotencyValidatorInterface.php`](../../../sif/src/Contract/PayloadIdempotencyValidatorInterface.php) | `68412d61dc0ca9976fcfd825e4cb4067ccd0bc9a` |
| [`PayloadIdempotencyValidator.php`](../../../sif/src/Service/PayloadIdempotencyValidator.php) | `6d2403e986e3e9e552bab898b6eaa24a7e13d109` |
| [`PayloadIdempotencyValidatorTest.php`](../../../sif/tests/Unit/PayloadIdempotencyValidatorTest.php) | `d2d4c2cec2ae7a2b1e3e896f57dd3cdc81bdb09f` |
| [`InternalInvoiceIssueScopeResolver.php`](../../../sif/src/Service/InternalInvoiceIssueScopeResolver.php) | `e004513caaf54a3dc49c11ce5d609d09e00471be` |
| [`InternalInvoiceIssueScopeResolverTest.php`](../../../sif/tests/Unit/InternalInvoiceIssueScopeResolverTest.php) | `dbe39af64d1eaf07aa29bc4314ba459e3d0a9acf` |

**Resultat efectiu:** `TransactionRunnerFailureTest` **5/5 PASS**, `TransactionRunnerTest` **6/6 PASS**, `PayloadIdempotencyValidatorTest` **5/5 PASS** i `InternalInvoiceIssueScopeResolverTest` **3/3 PASS**; en total **19 PASS / 0 FAIL**, procés PHP amb **exit 0**. Casos executats:

- **FailureTest:** `testFalseBeginNeverInvokesTheWriter`, `testFalseCommitCannotReturnFiscalSuccess`, `testRollbackExceptionNeverHidesTheCommitFailure`, `testRollbackExceptionNeverHidesTheCallbackFailure`, `testCommitExceptionAfterDurabilityNeverRetriesTheCallback`.
- **TransactionRunnerTest:** `testRollbackFailurePreservesOriginalErrorAndUncertainState`, `testConnectionLossDuringStateCheckPreservesOriginalError`, `testSilentBeginFailureNeverRunsCallback`, `testSilentCommitFailureRollsBackAndCannotReturnSuccess`, `testRunCommitsSuccessfulCallback`, `testRunRollsBackWhenCallbackThrows`.
- **PayloadIdempotencyValidatorTest:** `testCanonicalAssociativeKeysHaveSameHash`, `testTraceMetadataDoesNotChangeBusinessIdempotencyHash`, `testChangingMoneyOrListOrderIsConflict`, `testRejectsMissingHashAndMalformedPayload`, `testLiteralLegacyBytesHaveDifferentMeaningFromCanonicalArray`.
- **InternalInvoiceIssueScopeResolverTest:** `testAllowsConfiguredWriteRole`, `testRejectsActorWithoutWriteRole`, `testFailsClosedWhenWriteRolesAreNotConfigured`.

**Entorn i abast:** tests unitaris de transaccions amb dobles de `PDO` i tests purs d'idempotència/rols; **sense obrir MySQL**, sense `TestDatabase::fresh()`, sense HTTP, cap emissió, cap AEAT/PDF/FTP. L'harness temporal de la sessió només ha fet `require` dels **deu blobs exactes** i ha invocat per reflexió les **19 funcions**, sense alterar el seu contingut. **No s'ha executat el runner canònic global `run-uc001-reviewed-tests.php --unit`** (en aquest runtime falta `mbstring`), i, dels **89 mètodes dels onze fitxers de la secció 1**, n'ha executat **8** (idempotència 5 i rols 3), mentre que **81** continuen no executats. Aquest PASS no resol la CI remota sense logs descrita a continuació, ni acredita el commit fiscal complet en SIF.

### CI real de la PR documental: fallada no atribuïble a un test

[GitHub Actions — Developed channels checks, run 41404049642](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/41404049642), workflow `.github/workflows/developed-channels-checks.yml`, associat al HEAD `4d77c26c460985ffa8ffd91f085563cc24902327` de PR #1414:

- Workflow: `completed / failure` a GitHub.
- Job `isolated-php-checks` (ID `125141960466`): `completed / failure`, resposta de passos **`[]`**.
- Logs del job: **404 BlobNotFound**; artefactes de l'execució **`[]`**.
- Estats combinats GitHub per aquell SHA: sense registres útils, **0**; no s'ha obtingut output d'assertions.

Per tant, **CI no verda**, però **no hi ha evidència per concloure que el PHP del codi hagi fallat**. Classificar `FAILURE_SENSE_PASSOS_NI_LOGS` o `BLOCKED-INFRA/INDETERMINAT` com a diagnosi del gate; conservar el `failure` del servidor GitHub. No rerun automàtic, no desactivar checks ni atribuir PASS o defecte a tests sense logs.

## 4. Estat i tancament

| Eix | Veredicte |
|---|---|
| Tests escrits i inventariats per nom | **89 mètodes en 11 fitxers localitzats** |
| Tests executats en aquesta continuació | **19/19 PASS** en 4 suites: 11 tests de `TransactionRunner` i 8 tests d'idempotència/rols que formen part dels 89 de l'inventari inicial; en resten 81 sense executar, així com MySQL/HTTP |
| G-DOC Mermaid | **9/9 render real PASS**, segons [63](63-evidencia-render-mermaid-2026-11-02.md) |
| G-UNIT, G-MYSQL, G-HTTP | **PARCIAL**: 19 tests unitaris dirigits PASS amb blobs exactes; runner global UC-001, MySQL, HTTP i hosting **NO EXECUTATS** |
| G-READBACK TEST/PRE, AEAT, PDF/QR, hosting | **NO VERIFICAT** |
| GO de release | **NO ACREDITAT** |

**Proper responsable d'execució:** equip QA/dev amb un MySQL sintètic aïllat, operador de hosting amb CLI privat si se n'obté accés, i propietaris UC-002/003/008/009/014/023/080/086/088. Aquesta PR es limita a documentar les proves; no executa les suites destructives ni altera el sistema.
