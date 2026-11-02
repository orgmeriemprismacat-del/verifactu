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
2. **ACK de COMMIT ambigu:** `TransactionRunner` contempla un `503` quan `commit()` no es confirma. `testBeforeCommitHookRollsBackInvoiceGraphOnFailure` comprova el precommit, que és una condició **diferent**. No s'ha identificat dins dels onze fitxers un test complet de fallada després de COMMIT sense duplicat; cercar abans de crear una nova prova en el front de codi propietari.
3. **E2E en PRE, Apache i cookies/rols reals:** el servidor PHP loopback de `InvoiceIssueSignedHttpTest` no inspecciona el desplegament Apache/PAY, els secrets reals ni els prefixos DEV/PRE de la intranet compartida.
4. **Factures fraccionades i receptors múltiples:** el runner MySQL inclou suites de cobertura comercial, però aquests onze fitxers no tanquen per si sols tots els casos de `commercial_course_invoice_coverage`, `course_payment_fiscal_allocation`, `shared_recipient_payment_request` o el ledger d'UC-088. Són proves a reconciliar amb les UC propietàries i la PR #1410.
5. **PDF immutable/QR/AEAT real:** els asserts de job, hash i cua local no certifiquen que un PDF final sigui descarregable ni que l'AEAT hagi rebut/acceptat un registre.
6. **Còpia real de l'esquema i migracions:** que `TestDatabase::fresh()` recreï `sif_test*` no acredita compatibilitat de `sif_dev` o `sif_pre`, ni migració de dades originals.
7. **Disponibilitat del CLI al hosting:** `preflight` i `verify-preproduction` requereixen CLI; el darrer també `proc_open`. Sense operador autoritzat, gate bloquejat, no superat.

**No es tracta automàticament de bugs del codi.** El qualificatiu correcte és **buit de prova dins del conjunt inspeccionat / verificació pendent**. No crear issues o targetes duplicades sense contrast amb #294, #444 i les proves compartides que tenen altres branques.

## 4. Estat i tancament

| Eix | Veredicte |
|---|---|
| Tests escrits i inventariats per nom | **89 mètodes en 11 fitxers localitzats** |
| Tests executats per aquesta auditoria | **0** (NO EXECUTAT), no imputar PASS |
| G-DOC Mermaid | **9/9 render real PASS**, segons [63](63-evidencia-render-mermaid-2026-11-02.md) |
| G-UNIT, G-MYSQL, G-HTTP | **PENDENT / NO EXECUTATS** |
| G-READBACK TEST/PRE, AEAT, PDF/QR, hosting | **NO VERIFICAT** |
| GO de release | **NO ACREDITAT** |

**Proper responsable d'execució:** equip QA/dev amb un MySQL sintètic aïllat, operador de hosting amb CLI privat si se n'obté accés, i propietaris UC-002/003/008/009/014/023/080/086/088. Aquesta PR es limita a documentar les proves; no executa les suites destructives ni altera el sistema.
