# Segona passada — auditoria de contingut PR antigues · 12/10/2026

Continuació de DEC-PR-HYGIENE-2026-10-12-01 per encàrrec «CONTINUEM?». Fonts: patches íntegres de #416/#501/#516/#627/#656, blobs de main i heads originals. 63 parelles de fitxers comprovades (126 lectures). Identitat Git és evidència d'integració de contingut, no prova runtime. PHP CLI absent en aquest runtime; no s'han executat PHP/MySQL/CI. Cap canvi executable ni desplegament.

## Dictamen

| PR | Acció | Evidència / preservació |
|---|---|---|
| #416 | Tancar després de conservar snapshot històric | Worker exactament idèntic a main; fencing/ATTEMPTS i journal OPEN implementats; script conserva afegits; main reforça recuperació DS_ORDER amb comparació BINARY, té tots 18 mètodes de test antics més 2, les comprovacions OPEN i els tests unitaris antics. Runner actual té més proves: no reinstaurar el recompte antic de 7. Documents absents preservats al snapshot JSON; no són evidència de proves actuals. |
| #516 | Tancar com a codi ja recuperat, corregir dossier | 7 blobs idèntics: guards, validador, 3 tests i runner. El servei conserva tots els afegits funcionals del patch i ja crida ambdós guards. Dossier present però afirmació «no integrat» caducada; actualitzar, conservant límits causals, fingerprint, multi-factura i E2E. |
| #627 | Tancar font redundant després de preservar dos artefactes | Planner, test i runner són blobs idèntics a main. Contracte i workflow originals absents es conserven íntegres al snapshot JSON històric; workflow no s'activa durant neteja. Integració operativa segueix #687/#690, que resten obertes. Actualitza el dictamen inicial de preservar #627: ja no és necessària com a candidata de codi. |
| #656 | Recuperar selectivament 8 canvis documentals i tancar | 2 documents absents i 6 avisos; conservar contingut actual de documents existents i afegir avisos. Nou avís datat: #655 ja merged, commit 4a0e1db4b320e97880f26c7387fff7ca58b182c9, al contrari del tall antic. Corregir enllaç relatiu incorrecte al nou índex. Sense revalidació automàtica de funcionalitat. |
| #501 | CONSERVAR, pendent real | CommercialTaxSnapshotGuard, el seu test i política E1 no existeixen a main en les rutes de la PR; altres blobs fiscals divergeixen. No es pot tancar com absorbida. Necessita reconciliació selectiva i validació fiscal, sense restaurar en bloc InvoiceService/InvoiceRepository. |

## Matriu completa de blobs observats

| PR | Fitxer | Blob font | Blob main | Resultat |
|---|---|---|---|---|
| #416 | .github/workflows/uc003-redsys-guard-unit.yml | aba2315de0f63c1260f2e7603062a69647688b50 | aba2315de0f63c1260f2e7603062a69647688b50 | IDÈNTIC |
| #416 | 00-control/04-auditories/uc-003-worker-guards-reconciliats-2026-10-09.md | 987fbbc11f6fdc8ce35289b8b0fa90ae18ed2e90 | ABSENT | ABSENT A MAIN |
| #416 | documentacio/04-casos-us/UC-003/05-reconciliacio-fencing-i-resultat-2026-10-09.md | 6ab6fb77fc39549813152d3901a84261667a4629 | ABSENT | ABSENT A MAIN |
| #416 | documentacio/04-casos-us/UC-003/06-evidencia-unitats-sense-mysql-2026-10-09.md | 268e1c963fd02639c5f78dfd0e27fa4ddfbe18b8 | ABSENT | ABSENT A MAIN |
| #416 | documentacio/04-casos-us/UC-003/README.md | c890b584661531175500da782607d2f1ed717657 | dcda777d865c84506a40479e32c6601dacf6e59f | DIFERENT: contrast de patch |
| #416 | documentacio/04-casos-us/UC-008/10-integracio-redsys-fenced-journal-2026-10-10.md | ef0faab11eeccc4f7b958dd3acee747947c9501e | ABSENT | ABSENT A MAIN |
| #416 | sif/scripts/process-redsys-callback-queue.php | 6e1b211550e2cb8cbbc856e479d0ea365bc232a5 | 6de03459298300277eb72bcb16d9b5560b4dbf3c | DIFERENT: contrast de patch |
| #416 | sif/src/Exception/StaleRedsysJobClaimException.php | 46e64605830b8cdb093aaf4b4b14cfaee3e4c432 | 46e64605830b8cdb093aaf4b4b14cfaee3e4c432 | IDÈNTIC |
| #416 | sif/src/Repository/RedsysCallbackQueueRepository.php | c2cdd9de9da44ba44ec1aa46f9696e4f8ec64780 | 23d49386d24a9155891e7e88c3e187fc70b435d6 | DIFERENT: contrast de patch |
| #416 | sif/src/Service/RedsysCallbackWorker.php | 1f98f973feb9e4025bca17912829970a1106435f | 1f98f973feb9e4025bca17912829970a1106435f | IDÈNTIC |
| #416 | sif/tests/Integration/RedsysCallbackWorkerTest.php | 4f64b248bd0c00d937b793a55689a38aea43dc2f | b3dcd232e4724158737bd06fc969224639373a81 | DIFERENT: contrast de patch |
| #416 | sif/tests/Unit/RedsysCallbackGuardUnitTest.php | ec5696edfba356a196707fab078eab1847caa1b7 | 5ee60fc4b3003922944c3f39ec0107b24372d0a7 | DIFERENT: contrast de patch |
| #416 | sif/tests/run-uc003-guard-unit.php | b31f78d2c5f29f5fe8bb7d82a6b264ff5f511d52 | 2065851b3b061f081a58cbf76a51f8ed3a2e8137 | DIFERENT: contrast de patch |
| #516 | documentacio/04-casos-us/UC-027/00-evidencia-fiscal-baixa-2026-10-10.md | 9dfc2cd743a979bb43d42e7459a20fe923e9b66c | 5d08c4c31c012e9c99e17d11b3de208c9489f7a3 | DIFERENT: contrast de patch |
| #516 | sif/src/Service/CancellationNoFiscalEffectEvidenceGuard.php | 3e5dadf4fe423c83144ac937e61478dffe765913 | 3e5dadf4fe423c83144ac937e61478dffe765913 | IDÈNTIC |
| #516 | sif/src/Service/CancellationRectificationEvidenceGuard.php | 7515820aa03d9f11b883606b58aadce3880e2a33 | 7515820aa03d9f11b883606b58aadce3880e2a33 | IDÈNTIC |
| #516 | sif/src/Service/EnrollmentCancellationDecisionValidator.php | b01c79beee50f56b9ecc347253a5c6a76e990a9d | b01c79beee50f56b9ecc347253a5c6a76e990a9d | IDÈNTIC |
| #516 | sif/src/Service/EnrollmentCancellationExecutionService.php | 5cb8bb0c10e528fb0ff0e7bb1367a257a2b3fcf4 | f70d431148f03aec5ea97231431de3e955e8bb34 | DIFERENT: contrast de patch |
| #516 | sif/tests/Unit/CancellationNoFiscalEffectEvidenceGuardTest.php | 462db352f81636c6a91475630b786b702c2b4ce8 | 462db352f81636c6a91475630b786b702c2b4ce8 | IDÈNTIC |
| #516 | sif/tests/Unit/CancellationRectificationEvidenceGuardTest.php | 324d9af462c24a0dea741f9ef13e8e004a7e3a9d | 324d9af462c24a0dea741f9ef13e8e004a7e3a9d | IDÈNTIC |
| #516 | sif/tests/Unit/EnrollmentCancellationDecisionValidatorTest.php | 7655f0eeb2e508ddee7c558d7c3dddd96ade5dae | 7655f0eeb2e508ddee7c558d7c3dddd96ade5dae | IDÈNTIC |
| #516 | sif/tests/run-cancellation-no-fiscal-effect-pure.php | 98ea10ffb462b7224b3a398808b316e826ca5f23 | 98ea10ffb462b7224b3a398808b316e826ca5f23 | IDÈNTIC |
| #627 | .github/workflows/economic-distribution-pure.yml | bc7633bf57651d959f7c4d0ffb0877bc7668a9e0 | ABSENT | ABSENT A MAIN |
| #627 | sif/docs/economic-payment-distribution-contract-2026-10-11.md | c4bf5c1893193cdc02904a6a47aa3812f2cc41b6 | ABSENT | ABSENT A MAIN |
| #627 | sif/src/Service/EconomicPaymentDistributionPlanner.php | 37798d62c1e75e007b2421a996a1ecba92c48e8c | 37798d62c1e75e007b2421a996a1ecba92c48e8c | IDÈNTIC |
| #627 | sif/tests/Unit/EconomicPaymentDistributionPlannerTest.php | 1d9dd57ba802a6fe65bd0f16eece776b12ce263b | 1d9dd57ba802a6fe65bd0f16eece776b12ce263b | IDÈNTIC |
| #627 | sif/tests/run-economic-payment-distribution-pure.php | f5343058ac1a151e9f3ff93b2249456b11b8c7ab | f5343058ac1a151e9f3ff93b2249456b11b8c7ab | IDÈNTIC |
| #656 | 00-control/04-auditories/revalidacio-baselines-dossiers-2026-10-11.md | c1b1ba7e80f46b6efe94a39a8cc9255ccc6abaa6 | ABSENT | ABSENT A MAIN |
| #656 | 00-control/04-auditories/uc-006-reconciliacio-2026-10-09.md | 498d42a8de40effe6cf11fed4551f9201861776f | d9b73a57111ee52f3d8ff1ff40ffde04873d77c0 | DIFERENT: contrast de patch |
| #656 | documentacio/04-casos-us/UC-006/00-auditoria-reconciliada-2026-10-09.md | a57d6446f8794cd27c9d4d43ad8f30e2f4e5ab03 | 8bda5aaac34ee38655b51f907c5a49b52fd0039d | DIFERENT: contrast de patch |
| #656 | documentacio/04-casos-us/UC-006/01-fitxa-funcional-i-tracabilitat.md | 263322e219743aa551b8283069d876f0077d636a | 836ba09544c16dd534a99eff6e14785561bdd4cc | DIFERENT: contrast de patch |
| #656 | documentacio/04-casos-us/UC-006/02-uml-actual-main-i-final-candidat.md | 8e928d34f76e9df0801435dbfecb6d3a455ad3b3 | 516f2407a320880767e5f7aaf1b7972bc348d666 | DIFERENT: contrast de patch |
| #656 | documentacio/04-casos-us/UC-006/03-proves-evidencies-i-gates.md | f2f7c69110b58c9bd7eeebe69355008e755f3953 | 7435dd9b40fac7fea6206477caa06e6753e5a517 | DIFERENT: contrast de patch |
| #656 | documentacio/04-casos-us/UC-006/07-revalidacio-baseline-main-2026-10-11.md | 84a478af6da5439996c7043001093dca15659a14 | ABSENT | ABSENT A MAIN |
| #656 | documentacio/README.md | 592758994cfd6dea2e4776e323df4a4b5edc9a95 | 5b6031976db69837844e5ea119b941a69e7f082d | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/00-index-i-pla/documentacio-verifactu.md | 4481a35c9c2b296f7fb4e8a3a585da682778670d | b919ced0013360665ba03ecf42d8bd87c3a3346b | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/01-compliment-aeat/README.md | e867fc936bc361decd60f9211abb3a031b5fcf75 | 231f5411880afef4da40be40bbaab12290fc9d7e | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/01-compliment-aeat/documentacio-sif-aeat.md | a59383c3df8607dac3cee0d8e73449f32fc037ee | a00c2a231ffe3a8ad484393812169add97efe33f | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/01-compliment-aeat/politica-fiscal-cursos-exempts-e1.md | 6982465726f9b51f1b1d2062600874f8117b4009 | ABSENT | ABSENT A MAIN |
| #501 | documentacio-pendent-validacio/03-canvis-pendents/04-fluxos-facturacio.md | a98da44e50e9fcd4d0edf664d7fb884bab355565 | 6e4ba63c4e62a0ae9a61b40f8af33a3ee6e475cc | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/05-governanca-operacio/24-diccionari-camps-i-valors.md | b58940b3975dc0edffb0aade5de4560334287479 | 5c6f1c1ceb3331338ecc45c903092de761760795 | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/07-uml-integrat/uc-069-confirmar-congelar-dades-fiscals.md | bd699c2cbbe0fe0f890238915a2caf048bf8cedf | 497c14c250d9b2a25e46d5e3937ec30930a41c55 | DIFERENT: contrast de patch |
| #501 | documentacio-pendent-validacio/07-uml-integrat/uc-112-congelar-snapshot-abans-tpv.md | f78048720332750388ff58cfdb6e89268f899b70 | 770189c9228798ca4d9d2856b5e2a8087e888aca | DIFERENT: contrast de patch |
| #501 | sif/src/Aeat/FiscalSnapshotFactory.php | f90e64f824a2749591e9fe5c24ed64b27290fc85 | e8aa13be3d2e6305a0d3a83a2daf168a0f1351bf | DIFERENT: contrast de patch |
| #501 | sif/src/Repository/InvoiceRepository.php | bce210a7ccaea64acce59a368169e0d279e5eb21 | 64e29624e4a68a551c2af3774cbc6877beaaed72 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/CommercialTaxSnapshotGuard.php | 1c245f5bd3ca01473752c060672e9345daf93d32 | ABSENT | ABSENT A MAIN |
| #501 | sif/src/Service/GroupInvoiceCommercialStager.php | b6421a64277949a77fdc56b1657941f52146169a | 52325e893fe5d7950b2d434cbed865c3abbe1205 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php | bb8c6117d01f37d5caacdefe04da10c496d40527 | fcf7e1bc0e7d574f3b9c5cd7dc9945eb3b36a2b3 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/InvoicePayloadValidator.php | a188324c8fb4a1d0a9ea37ca230046e39dd9922e | 75b78a691239cec49135781a2b23cac4f51acde1 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/InvoiceService.php | fd45aaf90b245258b45f7532d7be234e8844f7a6 | 925110abc49edd7ef919db15c55ca158eeb5ce30 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php | 1eb819f08d43009e72cfb85cffa91283b1113d72 | 40b32fdee1aa6ed85ae03e5e97dadfb1ec3fe0f4 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/ManualInvoicePayloadBuilder.php | 22d3e97100ff896aaf0f6b3687d3f2f6d9fe6d75 | faad458e9ca4a68e1eea6856c9de1abb0812a645 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/ManualRectificationPayloadBuilder.php | 8dff0b566ff6a123eb1bf56b18a4af01656647b3 | c914d23d1d310454fb4a61c2e7c47fbcc0009478 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/PrismaStudentCourseCheckoutService.php | e5828d250ead999707878dd1255520f93441d4a9 | 33e6eeec3db757e491e7c0890bd748e63dd80c81 | DIFERENT: contrast de patch |
| #501 | sif/src/Service/UsocCommercialStager.php | aaee8325f93e74e13b7a64a31c8fb9ec9e8094ff | 6a6eecb067402e788a30de434f099fc65214da11 | DIFERENT: contrast de patch |
| #501 | sif/tests/Integration/IssueInvoiceTest.php | b89466213509845d9e57b404cac72c716e67d702 | 0241ea1527f40898421bf35794118527ecce120b | DIFERENT: contrast de patch |
| #501 | sif/tests/Integration/PrismaStudentCommercialSnapshotImmutabilityTest.php | 0ff489a077bc0a6e0d5c1e6b5ea0225d241c94f5 | c946b632448a4c92b940d2b9583fa82700f6b426 | DIFERENT: contrast de patch |
| #501 | sif/tests/Integration/PrismaStudentCourseCheckoutServiceTest.php | fd44081f83bdb6359af1e26cbfd974312c60f599 | bba314f51a0f834a1b23b2880af47f86852d14e7 | DIFERENT: contrast de patch |
| #501 | sif/tests/Integration/RedsysCoursePaymentIntentPrismaStudentTest.php | 896b8f19e2e0908c9929e63f7a9d4126ca0ce367 | 59f024c0513160f1fa994bf36c8dc58b28c1fa91 | DIFERENT: contrast de patch |
| #501 | sif/tests/Unit/CommercialTaxSnapshotGuardTest.php | 47c2d5df6bfff6ee69cf10e29704c2791e1f917b | ABSENT | ABSENT A MAIN |
| #501 | sif/tests/Unit/InvoicePayloadValidatorTest.php | 8a5cb9094e5869d69c83f8184764e2d7a3248ba9 | 40036ce5b57b7de38d84a1515b94dddb9d30da83 | DIFERENT: contrast de patch |
| #501 | sif/tests/Unit/ManualInvoicePayloadBuilderTest.php | 8200e7cc77f4b42e406d8981d525d655cd79390b | eab00f9ef9ac54cc39013cc63637102253a6eb95 | DIFERENT: contrast de patch |
| #501 | sif/tests/Unit/ManualRectificationPayloadBuilderTest.php | 7ce8fdb3d8d184a5f9a32cf9e01794583a24e913 | 3b9eee68f894f81f81520ef57661e81af866e0b0 | DIFERENT: contrast de patch |

## Preservació

Snapshots #416 i #627 en `00-control/04-auditories/historic/PR416-snapshot-2026-10-12.json` i `PR627-snapshot-2026-10-12.json`: metadades, patch i continguts font amb SHA Git. No són codi runtime ni política vigent. Branques font conservades. Dossiers #516/#656 actualitzats selectivament; historial Git conserva versions anteriors.

## Estat

DOCUMENTAT i contrast de contingut: sí. Tancaments condicionats a completar preservació/correccions; verificar estat remot abans de donar-los per fets. PROVAT/VERIFICAT runtime: no en aquesta passada. DESPLEGAT: no. Treballs actuals #666/#678/#681/#687/#690 i noves #695–#700 preservats. Els pendents de les UC no es tanquen per tancar les PR duplicades.

## Execució confirmada i inspecció addicional

#416, #516, #627 i #656 tancades sense merge en bloc; caps revalidats abans del tancament. Snapshots #416/#627 rellegits i verificats. Sis dossiers existents de #656 conserven exactament el contingut anterior en retirar els avisos afegits; dos documents recuperats amb avisos històrics. Total acumulat de contingut inspeccionat en aquesta passada: 97 parelles de fitxers (194 lectures de font/main), més verificacions de preservació.

| PR addicional | Dictamen de contingut |
|---|---|
| #288 | CONSERVAR: migració de serialització USOC i preflight absents de main; repo/servei/tests diferents. |
| #290 | CONSERVAR: helper i test purs i 2 docs idèntics, però endpoint intranet absent de main; no és integració completa. |
| #315 | CONSERVAR: les 10 rutes de la PR són absents a main; frontera d'incidències intranet encara no recuperada en aquestes rutes. |
| #550 | CONSERVAR: test RefundInvoiceLotIsolationTest absent; repositori/runner difereixen. La semàntica de procedència per factura exigeix revisió, no inferir substitució. |
| #637 | CONSERVAR: els 3 fitxers difereixen. Dos són codi-drive; cal promoció revisada a intranet amb proves, no desplegament de codi-drive. |
| #645 | CONSERVAR: bootstrap de sessió, runner/tests i 2 auditories absents; repo fiscal/test diferents. No restaurar InvoiceReadRepository antic en bloc. |

| PR | Fitxer | Blob font | Blob main | Comparació |
|---|---|---|---|---|
| #288 | sif/database/migrations/2026_10_04_000033_serialize_usoc_validation_by_inscription.sql | 7256c0bb2ba73bf6218098ba443c22c692ee5b18 | ABSENT | ABSENT |
| #288 | sif/scripts/preflight-usoc-validation-serialization.php | 6844f2aa5c5b905e6255197603189fd696e50eec | ABSENT | ABSENT |
| #288 | sif/src/Repository/UsocValidationDecisionRepository.php | b25f9b639c0e2c0740164ceebdf2bfbf596342d1 | 6cf1a83efbfaf70f60c43a74df998c4e07678922 | DIFERENT |
| #288 | sif/src/Service/UsocValidationDecisionService.php | e183adca94e3e92f26251b83835a654424f5bc56 | ef2ea474a9abe28305abba1666c515eb06711456 | DIFERENT |
| #288 | sif/tests/Integration/UsocValidationDecisionServiceTest.php | 41d6ed8fea9fb7aa45f186112e741f7872fd9e77 | 84adae5addc8d64bc51442fd7d395704cafad63a | DIFERENT |
| #290 | 00-control/04-auditories/uc-111-idempotencia-secretaria-2026-10-09.md | 228498a4791d4fd6eba17e73e7a7c4ac11ff6cee | 228498a4791d4fd6eba17e73e7a7c4ac11ff6cee | IDÈNTIC |
| #290 | documentacio/04-casos-us/UC-111/04-idempotencia-secretaria-candidat-2026-10-09.md | dcd72e53fe2c54dc31dfdb11164f13b2e4fa6b1d | dcd72e53fe2c54dc31dfdb11164f13b2e4fa6b1d | IDÈNTIC |
| #290 | documentacio/04-casos-us/UC-111/README.md | a05f1a1bf4030f37ff9e29e1a8339a7e1a77c54d | bf7fa3c8632a5dc90c70a71c770a6210b523cd0d | DIFERENT |
| #290 | intranet/NoviceValidationRequestMemo.php | f5b2717714dff8ac3aa00495dd6e4413534f3b7f | f5b2717714dff8ac3aa00495dd6e4413534f3b7f | IDÈNTIC |
| #290 | intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php | 00846e5970377e469423efca631e50394ebf585d | ABSENT | ABSENT |
| #290 | intranet/tests/uc111-decision-request-memo-test.php | 8c12e7c2221220f9501f000834c8fe73f1fb4df9 | 8c12e7c2221220f9501f000834c8fe73f1fb4df9 | IDÈNTIC |
| #315 | .github/workflows/uc008-intranet-boundary.yml | e3dbfbe86682c9866be4bfc9679431b633ac712a | ABSENT | ABSENT |
| #315 | documentacio/04-casos-us/UC-008/04-lot-intranet-frontera-entorn-2026-10-09.md | 4f4b7bda2065f6addd3bf969aaceb154687eae1b | ABSENT | ABSENT |
| #315 | intranet/SifInternalIncidentClient.php | 8fb9b8d9e9e4084adcf0916f2e62d6877ad76ecb | ABSENT | ABSENT |
| #315 | intranet/SifPanelLaunchToken.php | 69d9de368ee0aaa576abc360c503b7568e43c259 | ABSENT | ABSENT |
| #315 | intranet/ajax/sif/sifIncidents.php | 87aa720f9d4b8aab102a29baacdc75cf2732d20a | ABSENT | ABSENT |
| #315 | intranet/ajax/sif/sifPanelLaunch.php | 482a98e77402cdb9a45fc75c22410ecbc471ca26 | ABSENT | ABSENT |
| #315 | intranet/css/sif-verifactu.css | 538e4fe27aed5a407a17c4617ecd376c452636af | ABSENT | ABSENT |
| #315 | intranet/js/sif-verifactu.js | 17fc401500ad96c636547168d5e2f430f7127276 | ABSENT | ABSENT |
| #315 | intranet/sif-verifactu.php | 2fd8df0bd7cf4475f52717c4db4f09fb45ee0641 | ABSENT | ABSENT |
| #315 | intranet/tests/test-uc008-intranet-boundary.php | 4524de6db5089f4974e333017d459118d5ac248e | ABSENT | ABSENT |
| #550 | sif/src/Repository/EnrollmentFundMovementRepository.php | 3b65316186fca648b45fc025b2df56c042155567 | b1625adb2194cff92e2fabdea074175bddf00ce3 | DIFERENT |
| #550 | sif/tests/Integration/RefundInvoiceLotIsolationTest.php | 03499053bc6919ee30865e39e71f4206b564eaa5 | ABSENT | ABSENT |
| #550 | sif/tests/run-uc006-tests.php | 40073844d2a43678156ae4a21b9804c3dbfcece0 | 938a234480e2f1f6cea79e83029c01360e555b97 | DIFERENT |
| #637 | codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php | f78cc097eb76981bae294a8d069ff73393448394 | a8ff0df3782e5e2cf53400cc48f9c044804427af | DIFERENT |
| #637 | codi-drive/intranet-actual/js/alumnes-validar-descomptes.js | 1b74e56e8af0b6e858c0d3b9a856c9543b387d2b | dce06c04c5cb8b0ac476fc19b1ce482ef194fede | DIFERENT |
| #637 | sif/tests/Integration/LegacyUsocDiscountValidationSecurityTest.php | 749cc6c86a1344ba3ef3be78790441d9bad2950d | 3fb39ad3437c75077a2c8cfc869b6553717dbfc6 | DIFERENT |
| #645 | 00-control/04-auditories/uc-007-lot-6-session-bootstrap-2026-10-10.md | 6490df03e9ed7a472f96df7e96b6b00c0482795f | ABSENT | ABSENT |
| #645 | 00-control/04-auditories/uc-007-paginacio-i-rectificatives-2026-10-09.md | 3920816b9124a2ef9a3a536833c7cbfedf611c7b | ABSENT | ABSENT |
| #645 | intranet/inc/comprovarSessio.php | eb46b40b68933e7075e4faa90396fb220721f916 | ABSENT | ABSENT |
| #645 | intranet/tests/run-uc007-session-bootstrap.sh | 87ceefe0bf4ac1ab8e5ba07b865ae65a05f4c5c5 | ABSENT | ABSENT |
| #645 | intranet/tests/test-uc007-session-bootstrap.php | 1844804d5163ef0f4859ea320fd15705d497e95e | ABSENT | ABSENT |
| #645 | sif/src/Repository/InvoiceReadRepository.php | b2a6c422fddb6eb4864be9583431a31069dd00f8 | a72035c336502f382bfe299e451342a7f583aa9b | DIFERENT |
| #645 | sif/tests/Integration/InvoiceQueryServiceTest.php | fd75719dcde098c06936e573f8e9010d89247c85 | 19918ebd64f13bb6b61bb5ab990817b2ea5e5b3c | DIFERENT |
