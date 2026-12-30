# UC-003 — Matriu nominal i semàntica dels 32 oracles històrics de la PR #211

**Tall fix:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, 29/10/2026. **Font històrica:** [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211), HEAD `0dad7c5fafd7e0a0c6becdae94e21fa0c290003c`, **CLOSED/NO MERGED**. Compara els **32 mètodes `test*`** de set fitxers antics amb noms i primeres assercions dels tests actuals, més les rutes runtime inspeccionades. **Cap test executat en aquesta passada**; no és una certificació d'equivalència de fixtures, locks, esquema ni conducta E2E. Completa [29 — inventari de PR](29-reconciliacio-documental-pr211-pr156-2026-10-29.md) sense substituir [28 — pla de QA](28-pla-acceptacio-i-evidencia-reproduible-2026-10-29.md).

## 1. Criteri de comparació

- **Criteri nominal similar (S):** un test actual comprova una propietat aparentment relacionada per nom i assercions inspeccionades. **No** implica que les fixtures, el writer, els locks ni la precondició fiscal siguin equivalents.
- **Manca equivalència específica (P):** no s'ha identificat un test actual amb el mateix oracle complet en els fitxers focalitzats. Pot existir en altra UC; per tant vol dir **PENDENT CONTRAST**, no funcionalitat absent.
- **Antic wiring substituït (W):** el test exigeix una classe/injecció preexistent que **ja no és el contracte de runtime actual**. S'ha de revisar la invariant de negoci que protegia, no recuperar literalment la classe antiga.
- **Esfera aliena (A):** prova pròpia de WEB/UC-014 o de l'empaquetament; la propietat és d'una altra UC.

**Advertiment tècnic important:** `RedsysCoveredInvoicePaymentContract` i `RedsysCoveredInvoicePaymentContractTest` són presents a `main` i el test pur té **6 mètodes**, però **no s'han identificat crides directes a aquesta classe en els fitxers inspeccionats** de `RedsysCourseSettlementHandler`, `RedsysCourseInvoiceService`, PACK, GRUP, USOC i wiring `process-redsys-callback-queue.php`. La seva existència prova un contracte pur versionat, **no** que l'actual worker el faci servir. El camí real CURS observat usa `RedsysCourseSettlementHandler`, `PaymentService`, `InvoiceService`, `CommercialCourseInvoiceCoverageRepository` i `payment_allocation`. No inferir que la classe pura estigui completament òrfena de tot el repositori sense una cerca de referències exhaustiva.

## 2. Evidència antiga i contrast cas per cas

Les rutes antigues de la taula són `sif/tests/Integration/<fitxer>` a la branca #211. El símbol de la columna «test actual» és un mètode **present a main**, no un PASS reproduït. Identificadors H01–H32 creats exclusivament per traçabilitat documental.

| ID | Mètode històric de #211 | Test o codi actual contrastat | Grau | Oracle pendent o límit |
|---|---|---|---|---|
| H01 | `RedsysCallbackEvidenceVerifierTest::testReconstructsProcessedAsyncFlowWithoutSensitivePayloads` | `RedsysSignedCallbackEvidenceTest`, `RedsysIngressRecoveryTest`, inspect CLI | P | No s'ha trobat un oracle actual que certifiqui **de punta a punta** notificació→job→factura→payment→orígens, sense exposar dades |
| H02 | `...::testFailsWhenPersistedInvoiceOriginsDivergeFromFrozenSnapshot` | `RedsysCourseSettlementHandler::receiptForOrder` i `fact_rels` | P | Reconciliar divergència d'origen **després** d'un `PROCESSED`, i detectar-la amb verificació read-only |
| H03 | `...::testUnknownOrderReturnsFailedEvidenceWithoutMutation` | `RedsysCallbackTest::testUnknownOrderIsRejectedBeforeNotificationAndJob` | S | Test actual d'**ingrés**, no del verificador retrospectiu; no traslladar l'oracle de no mutació de la consulta a callback |
| H04 | `...::testEvidenceScriptIsReadOnlyAndHidesExceptionMessages` | `inspect-redsys-callback-queue.php` i `preflight-redsys-callback-queue.php` | P | Comprovar contracte del verificador de traça antic; eines actuals no tenen necessàriament el mateix format |
| H05 | `RedsysCourseCandidateAssetTest::testCandidateCoursePaymentPageUsesVersionedRepositoryAsset` | `RedsysCourseCutoverBoundaryTest` i frontend UC-014 | A | Versió/ruta d'asset WEB i manifest de desplegament: propietari UC-014/063, no copiar JS legacy |
| H06 | `RedsysCrossVariantBeforePaymentGuardTest::testInscriptionBasedRedsysVariantsReuseStrictUc004Coverage` | `RedsysPackInvoiceServiceTest`, `RedsysGroupInvoiceServiceTest`, `RedsysUsocInvoiceServiceTest` | P | Contracte **únic i estricte** de cobertura UC-004 multi-origen no es dedueix de proves individuals d'emissió |
| H07 | `...::testDirectVariantProcessorsInjectCoveredInvoiceResolver` | `RedsysCallbackDispatcher`, handlers actuals | W | No exigir literalment injecció de resolver antic; provar que el nou flux **no refactura cobertura** |
| H08 | `...::testCallbackWorkerInjectsCoveredResolverIntoAllInscriptionVariants` | `process-redsys-callback-queue.php` i `RedsysLegacySyncingProcessor` | W | Wiring antic substituït; comprovar contracte observable per cada `SOURCE_TYPE` |
| H09 | `...::testVariantPreflightsRequireCoverageAndOriginMutexTables` | `preflight-redsys-callback-queue.php` i `CommercialCourseInvoiceCoverageRepository` | P | Preflight actual no demostra necessàriament **el mateix esquema/lock** que l'antic `invoice_origin_guard` |
| H10 | `RedsysCoveredInvoiceWorkerContractTest::testWorkerWiresCoveredInvoiceResolverIntoCourseHandler` | `RedsysCourseSettlementHandlerTest`, wiring CLI actual | W | No recuperar l'antic constructor; comprovar emissió/reutilització real en el handler modern |
| H11 | `...::testWorkerPreflightRequiresCoveredInvoicePersistenceTables` | `preflight-redsys-callback-queue.php`, migracions SIF actuals | P | Revisar el contracte físic de `payment_allocation`, `fact_rels`, `course_payment_fiscal_link` i coverage |
| H12 | `RedsysCourseCoveredInvoicePaymentTest::testUpgradeGuardReusesInvoiceCreatedBeforeCoveredResolverWasWired` | `RedsysCourseSettlementHandlerTest::testExistingInvoiceCollectsTwoFractionsWithoutDuplicateFiscalInvoice` | S | La migració d'un estat **anterior al nou handler** no queda demostrada per dos pagaments en esquema actual |
| H13 | `...::testFullRedsysPaymentReusesUc004InvoiceAndIsIdempotent` | `RedsysCourseSettlementHandlerTest::testExistingInvoiceCollectsTwoFractionsWithoutDuplicateFiscalInvoice`; `RedsysCoveredInvoicePaymentContractTest` | S | Comparar import complet + replay del mateix DS_ORDER, no només dues fraccions independents |
| H14 | `...::testPartialThenCompleteRedsysPaymentUsesOneUc004Invoice` | `RedsysCourseSettlementHandlerTest::testExistingInvoiceCollectsTwoFractionsWithoutDuplicateFiscalInvoice` | S | Comprovar mateixa factura, dos `UUID_PAYMENT`, estat PARTIAL→pagat i cap nova F1 |
| H15 | `...::testCoveredInvoiceRejectsRedsysOverpaymentBeforeCreatingSecondCharge` | `RedsysCourseSettlementHandlerTest::testRejectsOverpaymentAndRequiresReconciliationOfUnknownLegacyReceipts` | S | Comparar prova de **no mutació** fiscal i monetària en situació de factura prèvia ja parcialment cobrada |
| H16 | `...::testCoveredResolverRejectsNonChargeRedsysSemantics` | `RedsysCoveredInvoicePaymentContractTest::testRejectsWrongMovementMethodOrChannel` | S | Validator pur existeix; verificar la frontera runtime del handler |
| H17 | `...::testCoveredResolverRequiresDeterministicMovementDate` | `RedsysCoveredInvoicePaymentContractTest::testRejectsSnapshotMismatchAndMissingMovementDate` | S | Validator pur, no transacció real de cobrament |
| H18 | `...::testCoveredResolverRejectsAmountDifferentFromFrozenSnapshot` | `RedsysCoveredInvoicePaymentContractTest::testRejectsSnapshotMismatchAndMissingMovementDate` | S | Al camí fiscal real cal congelació i comparació de cèntims sense float |
| H19 | `...::testCoveredResolverRejectsNonCanonicalPaymentKey` | `RedsysCoveredInvoicePaymentContractTest::testRejectsKeyMismatchAndWrongIdpag` | S | Validar que la clau `PAYMENT|REDSYS|ORDER:<DS_ORDER>` governa el replay real |
| H20 | `...::testCoveredResolverRejectsProviderReferenceDifferentFromOrder` | `RedsysCoveredInvoicePaymentContractTest::testRejectsOtherOrderOrOtherProviderReference` | S | Preservar DS_ORDER signat exacte en `PROVIDER_REF` i ledger |
| H21 | `...::testCoveredResolverRejectsIdpagDifferentFromFrozenSnapshot` | `RedsysCoveredInvoicePaymentContractTest::testRejectsKeyMismatchAndWrongIdpag` | S | Test pur no garanteix que el handler/lector WEB no permeti alteració d'IDPAG |
| H22 | `...::testOriginMutexSerializesUc004AndRedsysAtReadCommitted` | `RedsysCourseSettlementHandler` usa lock d'inscripció; `CommercialCourseInvoiceCoverageRepository`; tests actuals de concurrència Redsys | P | Falta equivalència acreditada de **cursa UC-004 vs Redsys amb dues transaccions a READ COMMITTED** i sense doble numeració/hash |
| H23 | `...::testRedsysInvoiceRaceGuardRefusesNewInvoiceWhenUc004CoverageExists` | `CommercialCourseInvoiceCoverageRepository` + `RedsysCourseSettlementHandlerTest` | P | Test de cursa contra emissió UC-004 preexistent/competidora, no una simple prova de fraccions |
| H24 | `RedsysVariantCoveredInvoiceReuseTest::testPackReusesMatchingMultiOriginUc004Invoice` | `RedsysPackWorkerEndToEndTest::testPackWorkerReplayKeepsFiscalEconomicAndOutboxEffectsIdempotent` | P | Replay PACK no garanteix reutilitzar **factura UC-004 de diversos orígens** |
| H25 | `...::testGroupReusesMatchingMultiOriginUc004Invoice` | `RedsysGroupWorkerEndToEndTest::testFullyCoveredGroupWorkerReplayDoesNotDuplicateFiscalOrEconomicEffects` | P | Replay GRUP no és necessàriament factura UC-004 multi-origen amb recepció posterior |
| H26 | `...::testUsocReusesMatchingUc004StudentInvoice` | `RedsysUsocWorkerEndToEndTest::testConfirmedCheckoutSignedCallbackAndWorkerReplayProjectOnlyStudentTenEuros` | P | USOC alumne pagador + factura prèvia del **receptor adequat** encara requereix oracle explícit |
| H27 | `RedsysMultiOriginCoveredInvoicePaymentTest::testReusesMultiOriginUc004InvoiceAndIsIdempotent` | `RedsysPack/GroupWorkerEndToEndTest`, `PaymentRepository` | P | Acreditar una factura N orígens, un receipt, N assignacions i replay amb UUIDs invariants |
| H28 | `...::testRejectsNewOrderAfterCoveredInvoiceIsFullyPaid` | `RedsysCourseSettlementHandlerTest::testRejectsOverpaymentAndRequiresReconciliationOfUnknownLegacyReceipts` | S | No confondre sobrepagament CURS amb **nova ordre després de factura multi-origen liquidada** |
| H29 | `...::testRejectsPartialCoverageOfFrozenOriginSet` | `fact_rels` + `CommercialCourseInvoiceCoverageRepository` | P | Rebutjar només un subconjunt d'orígens, sense cobrar ni crear registre fiscal |
| H30 | `...::testRejectsOriginsSplitAcrossDifferentUc004Invoices` | `CommercialCourseInvoiceCoverageRepository`; handlers PACK/GRUP | P | Evitar imputar tota l'operació a factura incorrecta si dos orígens tenen factures diferents |
| H31 | `...::testRejectsCoveredInvoiceWithExtraNonInscriptionLine` | `InvoiceService` i validators comercials | P | La línia aliena ha de fallar segons contracte fiscal/multireceptor, no donar per bona cobertura de l'origen |
| H32 | `...::testRejectsDifferentPerInscriptionLineAmounts` | `RedsysPackInvoiceServiceTest::testRejectsPackWhenValidatedRedsysAmountDiffersFromInvoiceLines` | S | Import **global** PACK coincident no acredita imports **per inscripció**; cal prova N:M específica |

## 3. Relleus actuals inspeccionats i límits

| Fitxer de main i blob a 29/10 | Evidència existent al fitxer | No permet afirmar |
|---|---|---|
| `sif/tests/Integration/RedsysCourseSettlementHandlerTest.php` · `97e844a544e62f837363b88e2a277f58b3ec817d` | 6 mètodes: factura prèvia fraccionada, descompte, anticipaments, fraccions postinici, notificació invàlida, sobrepagament | Cursa amb UC-004/READ COMMITTED i tots els casos N:M |
| `sif/tests/Unit/RedsysCoveredInvoicePaymentContractTest.php` · `7e032f9adbbe113976f686a036a11727e0418172` | 6 mètodes de contracte pur de `DS_ORDER`, canal, IDPAG, data, import i subcèntims | Que s'invoqui necessàriament des del worker |
| `sif/tests/Integration/RedsysPackInvoiceServiceTest.php` · `8e81cde8f548ec514358c55af390cf2a14262eff` | 5 mètodes de notificació, import i snapshot | Reutilització automàtica de factura UC-004 multiorigen |
| `sif/tests/Integration/RedsysGroupInvoiceServiceTest.php` · `63a07a25481f18bb9cf9f20704408b4b65d112eb` | 4 mètodes; primera fracció i segona ordre controlades | Cobertura de tots els receptors o equivalència amb el resolver històric |
| `sif/tests/Integration/RedsysUsocInvoiceServiceTest.php` · `227319cf8d521c58b53389958fd62253f6003fbf` | 5 mètodes de split/instantània, import i admissió | Reutilització de la mateixa factura prèvia per al receptor estudiant |
| `sif/tests/Integration/RedsysPackWorkerEndToEndTest.php` · `7f6ec0af0be0deaf353eda63f25c1049bcdd0409` | 1 mètode de replay fiscal/econòmic/outbox | Cursa amb factura emesa abans de Redsys |
| `sif/tests/Integration/RedsysGroupWorkerEndToEndTest.php` · `1fb011c2b8eac6f4f5292f7251ff31be9afcf9cf` | 1 mètode de replay de grup cobert | Els sis oracles negatius del multi-origen antic |
| `sif/tests/Integration/RedsysUsocWorkerEndToEndTest.php` · `146fb77a221d6080f8c41d2aa31c8ca4e01c8c35` | 17 mètodes de checkout, callback, retry i notificació USOC | Receptor/UC-004 idèntic per a tots els casos de finançament |

La presència de `Integration` o `EndToEnd` en el nom és una etiqueta del test; **no s'ha executat** ni es pot extrapolar un PASS de MySQL/HTTP o entorn real.

## 4. Oracles prioritaris a recuperar sense copiar arquitectura antiga

1. **P0 — integritat de retorn** [#368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368): `PROCESSED` ha de lligar la factura, el cobrament i les assignacions correctes; H01–H02 i H27–H32 hi afegeixen procedència.
2. **P0 — cursa factura prèvia UC-004 versus cobrament Redsys:** H22 i H23 (READ COMMITTED, dues connexions, no doble número/hash), propietat UC-002/004/014.
3. **P1 — variants N:M, receptor i imports per línia:** H24–H32, propietat UC-015/016/088 i USOC. No reinstaurar una «factura única global» si contradiu el contracte actual de múltiples factures o receptors.
4. **P1 — verificador de prova retrospectiva read-only:** H01–H04, propietat UC-003/052 i registre d'auditoria; provar què aporta respecte a journal signat actual.
5. **P2 — asset JS i PRE:** H05 i H09/H11, propietat WEB/UC-014 i release; cap còpia de fonts legacy al desplegable.

**Criteri de tancament de la reconciliació històrica:** cada Hxx necessita una decisió explícita `VERIFICAT EN TEST ACTUAL`, `SUBSTITUÏT AMB EQUIVALÈNCIA PROVADA`, `NO APLICABLE AMB DECISIÓ` o `PENDENT AMB OWNER`. Aquesta versió **només** documenta similitud nominal i l'abast d'oracles llegits; cap Hxx passa a `VERIFICAT` en aquesta auditoria.
