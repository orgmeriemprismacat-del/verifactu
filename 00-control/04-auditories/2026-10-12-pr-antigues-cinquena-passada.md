# Cinquena passada de PR antigues — 12/10/2026

Continuació de DEC-PR-HYGIENE-2026-10-12-01. Meriem manté l'encàrrec de reduir PR antigues i preservar les que es treballen ara, amb «continua». Base de contingut: `5e9fc468b47dca6f9a100621c93ff57b7a76a399`.

## Disposició administrativa de fonts històriques

#140 i #152 deixen de ser candidates de fusió directa. **El seu tancament no significa integració ni cobertura completa.** Els deltes exclusius continuen oberts a [#705](https://github.com/orgmeriemprismacat-del/verifactu/issues/705) (UC-012) i [#706](https://github.com/orgmeriemprismacat-del/verifactu/issues/706) (UC-013), enllaçats a #393 i #223. No es descarta cap requisit funcional; l'avaluació de cada delta queda explícitament pendent. Branques i commits originals conservats. [Manifest complet de 126 rutes i SHA](historic/PR140-PR152-fonts-pendents-manifest-2026-10-12.json).

Això actualitza el dictamen administratiu inicial de conservar aquestes fonts com a PR obertes: es conserva la feina i es trasllada el seguiment a issues i candidates actuals. Alternativa descartada: fusionar un snapshot històric sencer o donar la PR antiga per totalment absorbida sense evidència. No canvia cap decisió funcional/fiscal.

## Contrast de fonts

| Font | Continuació | Rutes | Idèntiques | Absents | Diferents | Seguiment |
|---|---|---:|---:|---:|---:|---|
| #140 | #393 | 43 | 0 | 22 | 21 | #705 |
| #152 | #223 | 83 | 22 | 7 | 54 | #706 |
| #174 | #393 | 26 | 0 | 1 | 25 | CONSERVAR: revisió de recuperació de cobrament UC-024 pendent |

Els comptes són de rutes/blobs a dues branques, no de requisits absents ni tests. Les diferències no proven manca funcional. Els patches íntegres han estat recuperats; només es fan conclusions funcionals sobre els components explícitament llegits.

## Troballes tècniques comprovades

- #140 i #393 creen les mateixes taules debt_claim_case/debt_claim_event amb columnes incompatibles: UUID_CLAIM/STATUS/VERSION_NO contra UUID_CASE/STATE/LOCK_VERSION. `CREATE TABLE IF NOT EXISTS` no converteix esquemes; no afegir la migració antiga com si fos additiva al model posterior. No s'ha executat cap DDL.
- #140 incorpora DebtClaimCoordinator, DebtSnapshotRepository, bridges i proves que no existeixen a les mateixes rutes de #393. Cal mapatge de requisits abans de declarar-los substituïts. No declarar UC-012 completa.
- Les 7 rutes exclusives de #152 també són absents a main observat: tres peces de reserva destí legacy, prova de reserva, OfficialAeatInvoicePayloadPolicy, el seu test i evidència de 04/10. La reserva antiga usa request marker/mutex i validació d'identitat USOC; revisar-ho contra target/binding actuals. No crear destí acadèmic simplificat ni importar policy fiscal antiga a InvoiceService.
- #174 té ClaimPaymentLegacyRecoveryTest absent de #393; la resta de blobs difereixen. No es tanca com a absorbida en aquesta passada.
- #166 és una branca amb 814 fitxers de diff: snapshot ampli del repositori, no un lot a fusionar íntegrament. Metadata/patch recuperats, però no auditats exhaustivament ni tancats.

## Manifest de comparacions

| Font | Continuació | Ruta | Blob font | Blob continuació | Estat |
|---|---|---|---|---|---|
| #140 | #393 | .github/workflows/intranet-ao-checks.yml | d2ef837224058b5fd3089c7748564ab62f76df3a | bd4215a4e3c59a4541666302986ce45248930919 | DIFERENT: revisar delta |
| #140 | #393 | .github/workflows/sif-checks.yml | 75d8404b7456f8475fbab48985fe743b98e67445 | 00dd52ce346f5df0b604749e382db69d6005f4b9 | DIFERENT: revisar delta |
| #140 | #393 | .github/workflows/sif-tests.yml | 4edfc39d9610070793b0f6951ca609c309752b88 | 71f922acd3a5dda81f92976c8382d9a9c776243e | DIFERENT: revisar delta |
| #140 | #393 | .github/workflows/uc004-sif-checks.yml | 9c7e8e5d55abc342b099ec245bfb747c40ccefde | 4a006a28cdecda35a6d883fdd4efefcbbb42a025 | DIFERENT: revisar delta |
| #140 | #393 | .github/workflows/uc111-integration.yml | 602d75c8d49ccedc334366a20f393305532e1cd1 | 64c43d9b6ac106cb5d6edde8327958e51eea2c05 | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/Intranet.php | a912bd46888ec71fcdb4c332beaa3b62cef7c132 | 37d9ec4394a372a7c2a77f160e6da7f0f1bf0437 | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/LegacyDebtClaimContext.php | 9db878af3f0009a3fcedf4fc76d01bdd0e952091 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | codi-drive/intranet-actual/LegacyDebtClaimProjection.php | d9c43d082ce73c6539082c9bfc8aa0f73ff22499 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | codi-drive/intranet-actual/SifInternalDebtClaimClient.php | 4fd7dac15d4fe78f08371a57f526b9884b587cbc | cd192a0f7ca52500e7f69ca6b5b2ce5f098ff19a | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/ajax/facturacio/sifDebtClaim.php | 87fc322c53e11f7e83db8722134f97a09fc3bd4a | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | codi-drive/intranet-actual/facturacio-control-morosos.php | e0b7732cd4586587577d485fd88fa5783423591c | 004b83721f79d94cc403f85deb159c35a2f7df5d | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/facturacio-primera-reclamacio-pagament.php | 81a5468a49482d740ca7e6686931df51337801c9 | 492b24123ab4d1a6d8f6b5b9358f4b774d895bc5 | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/facturacio-reclamacio-final.php | ebdc62b6c6295eb97bb4326229de277f11f8de16 | ff93c25c21b90d0c3c7b750b58792c2199310b5e | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/facturacio-recordatori-pagament-final.php | 2557495e0ef6081394bde9c8cf141ffed33acc2d | 7d011cfb9dd4444013fb9b197b0709fe1fc1f458 | DIFERENT: revisar delta |
| #140 | #393 | codi-drive/intranet-actual/js/sif-debt-claim-bridge.js | 36cad93ea2f42827e074f5bf48f0625591b63d4a | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | documentacio/06-fitxes-funcionals/uc-012.md | 790bf55dfe2a6b612b8e489c026cb5c6b92eac4c | 2858a937c24e948c743fe4f8385813de68d872e5 | DIFERENT: revisar delta |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-auditoria-tracabilitat-2026-10-03.md | 25887d1057bf48fde920c646dce2adf5e91a91bc | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-classes-actual-final.md | 0051c55a3f0c813055bfb7e71ac3f225d6568fc7 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-implementacio-sif-2026-10-03.md | 76e1407a103b58fe5b4ff119bb424ff3f7a29efb | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-inventari-codi-php-js-actual-final-2026-10-03.md | a540cbb0bc1fcc39731e3a93dd31fae37c99b232 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-morositat-reclamacio.md | 8f0ee1ebf41a6f0233a254b33f914c42a1a12a12 | 5d2617a7be1be687a53b96d9ee46d64f215fc1a0 | DIFERENT: revisar delta |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-sequencies-activitats-actual-final.md | 23818a40f1c8a53bb27d0bdb9b89bb4e2aa2cab8 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | documentacio/07-uml-integrat/uc-012-tancament-auditoria-2026-10-03.md | 5dd7eb97a2f087231953876857cd99b1d728bffa | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/config/sif.php | fe66d81999659d8630ee051df3f88a5159f41d2f | 50180d2eab5580965b77112c4cbf4788162a4a7a | DIFERENT: revisar delta |
| #140 | #393 | sif/database/migrations/2026_10_03_000033_add_debt_claim_case.sql | 82b71f133cb9b4f2bc4e86c850a295d83b6c3bd8 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/public/api/debt-claims/manage.php | dffbc0c4a9fa1c927f3a4380e4eceee3bd22ec2a | bded1471defe77bfc4931c51cfd804a622efc46a | DIFERENT: revisar delta |
| #140 | #393 | sif/scripts/preflight-debt-claim.php | b8cee4504dc35859672593f1e840c2399d19b911 | 2fcad5c467cb378a89831b77d076da0dc419211c | DIFERENT: revisar delta |
| #140 | #393 | sif/scripts/preview-debt-claim.php | cab172fbd726530f351f517613e1339a3033344c | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/scripts/process-debt-claim.php | ef96d38b814cd24a8c8e498d8b891394822d6128 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/src/Repository/DebtClaimCaseRepository.php | 0d8e3935488d40d825117a88294bd44dff93f3ed | 5db8567baa594a9f7f7e3b0a277ca419440b00f4 | DIFERENT: revisar delta |
| #140 | #393 | sif/src/Repository/DebtSnapshotRepository.php | e5a879d33232a753bc85c4bcbab4efdb9045d39d | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/src/Repository/NotificationOutboxRepository.php | 477df106a51585553b8a97fa25f86c356894c55a | 40e45329e0ce462b345871d7519d4a52abc56282 | DIFERENT: revisar delta |
| #140 | #393 | sif/src/Service/DebtClaimCoordinator.php | 49d6584d768866c867252dee78471461731a251e | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/src/Service/NotificationOutboxDeliveryService.php | 6e21a15f2c1d6095ea06961b3eb7042b72e3cc18 | 4ae0aa3164eb89a8e7353073e89cc10bcc55fb2e | DIFERENT: revisar delta |
| #140 | #393 | sif/tests/Integration/DebtClaimCoordinatorGuardsTest.php | 09a5a8a09cdc739836ce276eac1585ac0b14cab9 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/DebtClaimCoordinatorReconciliationTest.php | 7bcd2cd91fb13519cbfb33e948545c08d7677b44 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/DebtClaimCoordinatorSmokeTest.php | 2d4fd23f158f3c5ad3190275423d7c8d829a7f2e | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/DebtClaimCoordinatorTest.php | c54ff653e4bfc132c3ef83c0112c9d3844973905 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/DebtClaimEnrollmentResolverTest.php | 8e5a19f41d3916a970241339826a1db9cdc72e6a | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/DebtClaimInternalApiContractTest.php | cad0aae64037a238dbdaf2cc843e4f138d829199 | c0d5b2f9289327b1167bba9d878cbda68c413fa7 | DIFERENT: revisar delta |
| #140 | #393 | sif/tests/Integration/DebtClaimIntranetBoundaryTest.php | 381b424b690fe57fd5697e6f2bf8ad9a8c28f25a | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/DebtClaimScriptsContractTest.php | ea3e17a2da283c9406387c3cf8ac8f9bca3fa784 | ABSENT | ABSENT: revisar substitució |
| #140 | #393 | sif/tests/Integration/NotificationOutboxDeliveryServiceTest.php | 2e2b8f0c8550f59a72d7ce6bae0f51abdfaa4b6f | 6111a563e7663749748e0f9a43ca4c7c0d958c41 | DIFERENT: revisar delta |
| #152 | #223 | .github/workflows/sif-checks.yml | 8674aa275d7731ad3563db501fc87b45bcfd1b30 | 00dd52ce346f5df0b604749e382db69d6005f4b9 | DIFERENT: revisar delta |
| #152 | #223 | .github/workflows/sif-tests.yml | 772601cbca662a0aa556d5af08f5319981ee6695 | 71f922acd3a5dda81f92976c8382d9a9c776243e | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/Intranet.php | 5a788cdd2d82b8383c9e9ef0f37d5b3adfe00133 | d26a00eb532d3783d34b6316e00cb0de3464c57f | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/LegacyUsocCourseChangeDestinationMysqlStore.php | db7859ee6ba450a03a556c807e50d8437b3ac782 | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | codi-drive/intranet-actual/LegacyUsocCourseChangeDestinationReservationService.php | ece15b00ebe4da8b734e446d279755dbbbe927ba | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | codi-drive/intranet-actual/LegacyUsocCourseChangeDestinationStoreInterface.php | bce74b1997910a8dd2688998fee29ea0c28d7b3e | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | codi-drive/intranet-actual/LegacyUsocCourseChangePricingMysqlSource.php | 53b41d1677a86859623f4b7d2420418a07ab1ec0 | 53b41d1677a86859623f4b7d2420418a07ab1ec0 | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/LegacyUsocCourseChangePricingResolver.php | c973af36cca30115404080a86d10cecaebd59964 | c973af36cca30115404080a86d10cecaebd59964 | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/LegacyUsocCourseChangePricingSourceInterface.php | 5e6d0e885d6cdad7454b63351510fa201cf70144 | 5e6d0e885d6cdad7454b63351510fa201cf70144 | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/SifInternalUsocClient.php | d1dd3a6472419a9967e95c83e16a9c23b1313993 | d1dd3a6472419a9967e95c83e16a9c23b1313993 | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php | c49503ace95c2866fb869f90cacf8861bebd1d73 | f6ce4934a99babf551e5cfdf34e19eb637847e83 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/ajax/alumnes/sifUsoc.php | df9d2371e07445520d09d7895d649c4799d9dd4c | 26aae613c3920c2d5db809010b821cdef0b72041 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/ajax/alumnes/sifUsocCourseChangePrepare.php | 0bdbe071b0ee9e64c060429cfc85f6986dd57953 | cb507bc63c205e2b500baeed58789dbe8632b4c4 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/ajax/alumnes/sifUsocCourseChangePreview.php | 15e64f1f62d2b6f649e1e7b15fef3c5970939195 | 15e64f1f62d2b6f649e1e7b15fef3c5970939195 | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php | b5d71c8bfbd120bd1d4106e9ca5188c8396f95f9 | a5cf948502f6d6dc0aa82924dde8b91ea1e4be41 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/ajax/mostrarSideBarMenu.php | dd60a377202d6b708cbfeb477cd350e2594d8dc8 | dd60a377202d6b708cbfeb477cd350e2594d8dc8 | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/alumnes-mostrar-alumne.php | 2c3b74171de854276307345ea08279ccdcea0373 | b8d975d7a6b09d646343e88418f40f167aa69a4c | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/alumnes-usoc-financament.php | 7b7037fc7bc906ed5fd313550ea1933fd4a99c2f | 7b7037fc7bc906ed5fd313550ea1933fd4a99c2f | IDÈNTIC |
| #152 | #223 | codi-drive/intranet-actual/js/alumnes-canvi-curs-sif.js | 72d0116e6635bf1665de660cd74a6c432fc6a43e | 4883b2a9e6ffe2bf6e68009ce4ee4034dc05d826 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/js/alumnes-mostrar-alumne-usoc.js | ce704d0202e01f98812eebb7593522560806e0af | 8d876977563cf94e5a7668d9afe1a1a75a2a18f2 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/js/alumnes-usoc-lifecycle-preview.js | a35cf5c9f0fc5ea7755cdc91f05ab6c8a7f50652 | a21d091989ce23eb6ff6bd97e239d77034426b10 | DIFERENT: revisar delta |
| #152 | #223 | codi-drive/intranet-actual/preflight-sif-usoc-runtime.php | 807a4ced3d2a2cdb1ccc6d4085f9d6abf3e0f95c | ae12715652eed35b33b205fc64e37ceb5ff94919 | DIFERENT: revisar delta |
| #152 | #223 | documentacio/06-fitxes-funcionals/uc-013.md | af384b99a8690736cf0002a5eb56deddea280e2d | 46f4cfa1864041e614a77a3f8418f742c4836686 | DIFERENT: revisar delta |
| #152 | #223 | documentacio/07-uml-integrat/uc-013-activitats-pagines-actual-final.md | 362524e853673109497c8a6d2d193dc684a92206 | 3a0cf8d015245b7104e18f01a319de15bd05fd9a | DIFERENT: revisar delta |
| #152 | #223 | documentacio/07-uml-integrat/uc-013-auditoria-tracabilitat-2026-09-29.md | a41ec9eb0fc41dc8ea63e1bb7107bd997ecb9672 | d9031667bc02d07dc91b95c7dba3dab58355210b | DIFERENT: revisar delta |
| #152 | #223 | documentacio/07-uml-integrat/uc-013-canvi-curs-usoc-contracte-final.md | c76a693502d57e890c70b741ce07e1cb0edb5f70 | 2ba5e3aecf1228db26c50eca0f52a33b3686636a | DIFERENT: revisar delta |
| #152 | #223 | documentacio/07-uml-integrat/uc-013-classes-actual-final.md | 460c022005e9b245a5893e8068f7aab2ecab390a | 07c441b68240d34598806308b11cd2a35052bc55 | DIFERENT: revisar delta |
| #152 | #223 | documentacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md | 48a677a90279e1487b53448dc8fa60c679455686 | 08f26d6afe1f6c3ef04a530f34209add1b69c5e4 | DIFERENT: revisar delta |
| #152 | #223 | documentacio/07-uml-integrat/uc-013-sequencies-actual-final.md | 04dcc4a7fed41042ccd82cfeaa1ebc456ba0e0be | b658d409294f2babe8c791f44eacf7a1b49b31d9 | DIFERENT: revisar delta |
| #152 | #223 | documentacio/09-proves-qa/uc-013-evidencia-auditoria-2026-10-04.md | 00041ecc78f4f456bdbdd4855ccddbba84ccff7e | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | sif/config/sif.php | 717fda33f2fde414901d2500cfc879648df51777 | 8d1437e89a6a5a59feafcc457d2aacca08cdb4e9 | DIFERENT: revisar delta |
| #152 | #223 | sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql | b8e1b2118d75d07ad3677ca3229cb4a7786232fa | b8e1b2118d75d07ad3677ca3229cb4a7786232fa | IDÈNTIC |
| #152 | #223 | sif/public/api/usoc/manage.php | bf65cd398e2f1796092a35bd5af2d525fa5a1c40 | 17a180ca82b5f6ded77e186c512422ae2998aa53 | DIFERENT: revisar delta |
| #152 | #223 | sif/scripts/compare-usoc-preflight-evidence.php | c0a2c938a70b898310918c38c37628d0f43c4f12 | 765b45835c05e27626b2d3ec3b05b748a61549c9 | DIFERENT: revisar delta |
| #152 | #223 | sif/scripts/preflight-usoc-course-change.php | 4e58aea97e1078144c935e62f49b3046fdf752ea | 913e3b9f7a7b9f41ab99e4db3a33569446accfb9 | DIFERENT: revisar delta |
| #152 | #223 | sif/scripts/preflight-usoc-intranet.php | 86361cd0d72dfdd054ed3551b92241f9e5f824a1 | 97452fab2bc151cf71561c35234c1f48c8493317 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Domain/DecimalAmount.php | 5d7f3fd62b07de3b638ed4b2315091d1f9d7445f | 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Repository/EnrollmentFundMovementRepository.php | 7045aadf25f13ea14cb7cb1f44722d0a3bc60e72 | 024541b783cdcd3c1a2b6e4837bb4deaafb9c163 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Repository/LegacyUsocSnapshotRepository.php | 7d55dc43ad88549584e366122380cbe13c98bbc7 | 7d55dc43ad88549584e366122380cbe13c98bbc7 | IDÈNTIC |
| #152 | #223 | sif/src/Repository/UsocFinancingCaseRepository.php | 61362d81bc60be5fb3a96e49723a44711688e85c | 61362d81bc60be5fb3a96e49723a44711688e85c | IDÈNTIC |
| #152 | #223 | sif/src/Repository/UsocLifecycleExecutionRepository.php | 99e79b95ff43ae04322248d1ea4d9e35f4093024 | 0ed0d3e1ccbd9915d072b0ec84e5846800e6c927 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Repository/UsocStudentInvoiceLinkRepository.php | 54bebfa2e073795bebc71e63b9716427fd226c69 | 54bebfa2e073795bebc71e63b9716427fd226c69 | IDÈNTIC |
| #152 | #223 | sif/src/Service/InternalInvoiceIssuePayloadPolicy.php | 6938a270902db3df8f854919dc95fe71a1d5c7d4 | 1e98f899c31ea388b243d93c73d8a7a491732401 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/InvoiceService.php | 26cd709d960fe249d3a240e0c113259486e7c1a5 | 7380e6bd2c19f8db069c27d4e66468eee61381f8 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/LegacyUsocInvoicePayloadBuilder.php | 20355a8e6e96fec0fe674a72ef2e3accd2987c3a | 20355a8e6e96fec0fe674a72ef2e3accd2987c3a | IDÈNTIC |
| #152 | #223 | sif/src/Service/OfficialAeatInvoicePayloadPolicy.php | 62c3a46b0c1ee757b3295af0e4272b10e9f96c16 | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | sif/src/Service/RedsysUsocInvoiceService.php | db7004914eef8612a65df574f374863591314623 | db7004914eef8612a65df574f374863591314623 | IDÈNTIC |
| #152 | #223 | sif/src/Service/UsocCaseReconciler.php | 6ee52655f0ebe0c125429f99302c07dbe5f723a3 | 6ee52655f0ebe0c125429f99302c07dbe5f723a3 | IDÈNTIC |
| #152 | #223 | sif/src/Service/UsocCourseChangeDestinationBindingService.php | 6a6d842dd898110a4d02849129e7cdb85e1003d5 | 6a6d842dd898110a4d02849129e7cdb85e1003d5 | IDÈNTIC |
| #152 | #223 | sif/src/Service/UsocCourseChangeExecutionPreparationService.php | 86220351a8a2345b4def32367432ef292f2dd493 | b20b24068033843d3fdcb81c67b2a0770a4cf817 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/UsocCourseChangeExecutionService.php | 3da13a06fbfaa421220661cf3328665a1cd063fc | ccc2038f86238b942150d71d98921080be236dec | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/UsocCourseChangeFundPlanService.php | 57673c76c0f126e555c410e0df5aa466ac12f0b0 | 57673c76c0f126e555c410e0df5aa466ac12f0b0 | IDÈNTIC |
| #152 | #223 | sif/src/Service/UsocCourseChangeIdempotency.php | 99c63abe870993a11d9461b54da22c84e1db163b | 5c81af678af9118cf5d9770ebde0af8bf8221378 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/UsocCourseChangeInvoicePayloadBuilder.php | c9b0c7d260a90ecd4d8ef70aaa0cf1cfdd621cf9 | c9b0c7d260a90ecd4d8ef70aaa0cf1cfdd621cf9 | IDÈNTIC |
| #152 | #223 | sif/src/Service/UsocCourseChangeLegacyHandoffService.php | 12029192464c043e401c79c5b6f809c608f35cde | f1bc6b7a5baa1e360083ff10adb1b9e47bfac702 | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/UsocCourseChangePreviewService.php | 35d5b67274414ea4e606ba73ab83cae7807b376b | 54acb32138ab8def6dc01804e1375367988d44ee | DIFERENT: revisar delta |
| #152 | #223 | sif/src/Service/UsocCourseChangeTargetResolver.php | 2a8852f92a2dc7e2bd9272ed550e09e3c339ef78 | 2a8852f92a2dc7e2bd9272ed550e09e3c339ef78 | IDÈNTIC |
| #152 | #223 | sif/src/Service/UsocEntityInvoiceService.php | 803ffa0264042318522c215beac901788de56612 | 803ffa0264042318522c215beac901788de56612 | IDÈNTIC |
| #152 | #223 | sif/tests/Integration/LegacyUsocCourseChangeDestinationReservationServiceTest.php | 87aaecc8fd972135e87de33054b23d408ff8df7c | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | sif/tests/Integration/LegacyUsocCourseChangePricingResolverTest.php | 232a3fd744b1359c83d932260c0cc4d51cf5580c | 18a4bc9b6b60275af908d7084073c8ede7d43616 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/LegacyUsocInvoicePayloadBuilderTest.php | 3cb2d41c2b3da30256faac09e4311b80bb2d18f6 | 3cb2d41c2b3da30256faac09e4311b80bb2d18f6 | IDÈNTIC |
| #152 | #223 | sif/tests/Integration/OfficialAeatInvoicePayloadPolicyTest.php | 9c5673b5b249a5e3058fa4ad6602f94f164dba9a | ABSENT | ABSENT: revisar substitució |
| #152 | #223 | sif/tests/Integration/RedsysUsocInvoiceServiceTest.php | acd4f79fffc22e55cb6d69069d61d20df33c25f8 | 08f44bfc92c1dd0a316948931e692983c3bb71e2 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeContractTest.php | 3ec94ce0b0901eba1a2b6510ebcaff458e2d0bc4 | e04ad1cea4e0e81addd614d7b764f83fbbf0977d | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeDestinationBindingServiceTest.php | 909dbf2fbe0ec6fa77c0392a125b93614ada269b | 909dbf2fbe0ec6fa77c0392a125b93614ada269b | IDÈNTIC |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeExecutionPreparationServiceTest.php | fa14c6bc4facc339347d576e0380073988399df0 | 49c7b94fb15d17a9f45022917ef24d8456de9272 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeExecutionServiceTest.php | c153a9725453bcb23e9e74e5891912097a40362a | 2a7e8d33f0d68775f7337511b69d3c8a6d3a4815 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeFundPlanServiceTest.php | f82b04c32cab4957289b0e1ace783bc9c83d3f84 | c1741bb5e59aeae15fbd05a3a0a498b9608d75fc | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeIdempotencyTest.php | 0596b3e07952105bfd70761198d3744ec1239f42 | a8ef43736f29c9c515a71dcbe80a5c674ed77cf8 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeLegacyHandoffContractTest.php | e7a64233900ca9edcfd03e2d7e3660e87cb06b0e | 9245f4b3b86ea0cb7ec2e1c9732f9b4104dd0987 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeLegacyHandoffServiceTest.php | 30dd562805256ee0a51a794c78fa499805bd3d59 | 0d9c057c302bb4514935ea960229305ad8533b70 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangePreflightScriptTest.php | c8afacc5953ec4b9f6a5407e764969c6cb9f97bb | 667dc3b9c6b9d4feed82b4e63a242f9a63e87779 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangePreviewBoundaryTest.php | 209cbd9da7117c0eaff78eb6c9b51a3cc7e5d4fd | fa9fa40946ab0f1f24949b7af821eaeee40290b5 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangePreviewServiceTest.php | 46ba487bdc1af0756cab907eee65dd39863bf003 | cd9aae7408c20e0b97b8a3ac974020a92a15a923 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocCourseChangeTargetResolverTest.php | edcd58553bf216288fefa76c53af9dc6ca23d14b | f6bdf904e9b98eac3da246d328ae7475724a2fab | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocEntityInvoiceServiceTest.php | 781514c67003bd789961db34060e0f68737ed839 | 1ff72ab9b43f9b6d19eb12b1148e88c369fa2409 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocInternalApiContractTest.php | ca42bcc8d8dbdc61c5ba75cc8d391a26afe0c4e0 | 155402d40e4a128a214cae04e2ffe062e3890973 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocIntranetMenuContractTest.php | 095e47b85a0422faf9fd1a54a6fd1bfd22551160 | 2ea8c81667ca1ed277bca59bc64fc78e33dc59d9 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocIntranetPreflightScriptTest.php | 1be69f1a09417d28898249270ac9ed27a9526b8c | 317acfbf645cc8dfba3266b346390180f577faab | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocIntranetRuntimePreflightScriptTest.php | 61f851ec0d37f786d51635210ae5556792dc0cc1 | 166e173b441960041196b486039962462dceebbd | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocIntranetUiContractTest.php | 528e89db73f33b5498ffa3040e72830baf81bad4 | 6ccf27b93dbb59c9b69cd8b0f27ef11f1b75a531 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Integration/UsocPreflightEvidenceCompatibilityTest.php | 9f7675584f402e8cdc013de6a0725d4016c3bcde | 3eea459ebe15de8791cec58caad3bb8cf2223cf8 | DIFERENT: revisar delta |
| #152 | #223 | sif/tests/Unit/DecimalAmountTest.php | 9c330b7f016ac47fd60a2b17d866484b686ae62d | 9c330b7f016ac47fd60a2b17d866484b686ae62d | IDÈNTIC |
| #174 | #393 | codi-drive/intranet-actual/Intranet.php | 7207f05917ce88a510db2b39e4092d5efa06d403 | 37d9ec4394a372a7c2a77f160e6da7f0f1bf0437 | DIFERENT: revisar delta |
| #174 | #393 | codi-drive/intranet-actual/ajax/facturacio/registerClaimPaymentSif.php | 5316efb14e64244c3d0b171d3430502dd72b1d5d | c2e235eace0eacd3ab5f7a11517077c1609b0209 | DIFERENT: revisar delta |
| #174 | #393 | codi-drive/intranet-actual/js/claim-payment-sif.js | c2c2699d13ac61247dc3967088641fe35069e417 | 060cef72242e7d1f430b089e478f3613e095e34c | DIFERENT: revisar delta |
| #174 | #393 | documentacio/04-estat-final/33-casos-us-sif.md | 71d2264292444d52a1db688c81cdc181b233f999 | 8b9859348c30b4d271c8a891445e125ea81a846e | DIFERENT: revisar delta |
| #174 | #393 | documentacio/06-fitxes-funcionals/uc-024.md | 8a11239293b703bbdc36db22356011e03a6e417c | f92952b7f2c68037edccdad9200393b0206d40ed | DIFERENT: revisar delta |
| #174 | #393 | documentacio/07-uml-integrat/uc-024-auditoria-tracabilitat-2026-10-03.md | 1d55b964175f790d874ca2eb21b3e281d3debd9c | b32685f9521365af0b000d222d53aa45d9f82baf | DIFERENT: revisar delta |
| #174 | #393 | documentacio/07-uml-integrat/uc-024-matriu-proves-evidencia.md | ca31e8dab8a49f9c8010cdaf0f507aeb24c795e8 | cc9f2b95319852971ade4cf9885d1cf67b1092ae | DIFERENT: revisar delta |
| #174 | #393 | documentacio/07-uml-integrat/uc-024-validacio-preproduccio.md | 3b1707dd40242d73b755843ea83563a758f1d35d | 591ffb7f16c298ec9f6cc029f780344c0620f70d | DIFERENT: revisar delta |
| #174 | #393 | sif/config/README.md | 034efd718ddf1b4f1907f2d555b02f990cbe8845 | 6d9a631fb65631ec8d767ab78a56292359ee9077 | DIFERENT: revisar delta |
| #174 | #393 | sif/public/api/claim-payments/register.php | 5a549231e260671aad55f02aaefa7f2ba943bd20 | 9eb6acf18932d3ec2837d4f8e5ae6775c2706acc | DIFERENT: revisar delta |
| #174 | #393 | sif/scripts/preflight-claim-payment.php | ec95c887deda71618087faa5a295bcd162737657 | 8fe811e9c0af29f44faeb051bd1ea26fd50aca0d | DIFERENT: revisar delta |
| #174 | #393 | sif/src/Repository/ClaimPaymentInvoiceLinkRepository.php | 2fa3d6fc3c2df31637a4bd44fd68ff90c98498c0 | d9f8d50a307c799fb3fdf43cdf248ce1d29bb1ec | DIFERENT: revisar delta |
| #174 | #393 | sif/src/Repository/PaymentRepository.php | 1bb96c31addfe7562e7051e0a2fdfaa06804bdb7 | 5910092a7e7c369a41c41940d7c73e3457b75fd7 | DIFERENT: revisar delta |
| #174 | #393 | sif/src/Service/ClaimPaymentBalanceGuard.php | 436b96d40c7e43bd4ea29f88df68aa9b05c5eb62 | d0b03aba48ff22205dc6f205d1c1321aaee93eb2 | DIFERENT: revisar delta |
| #174 | #393 | sif/src/Service/ClaimPaymentLegacySyncService.php | e43fee096e19de53bd13eca04b3f630f57beed89 | c85edfef9787656bd17e6d2106820364164a3466 | DIFERENT: revisar delta |
| #174 | #393 | sif/src/Service/ClaimPaymentPayloadBuilder.php | 44a5e4b010858a7515b31df5313081e2869773a5 | fe585e70f6b60cb7588853c1bd243a95c4c90e98 | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentBalanceGuardTest.php | 663a2e566d8595b15aa13382fc91ed94bae5867b | b4483c7b5d1fb13bec506305ce7a13202a1c2dae | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentInternalApiContractTest.php | a049c211e35a56b9565d0936e37cdb7f984efd75 | 3aa0b833bb2bd24dcd8f8799e4380b84e73647c6 | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentIntranetBoundaryTest.php | ce3e9c7635235d778d560c85d9daee5629d9f706 | 9fc146e402ad84a475386c02bc17c0840d5c176d | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentInvoiceLinkRepositoryTest.php | 1a607d91119e251f24b5a680f2465901353df957 | 86218dc9034890009d083ee0aec61e250648d654 | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentLegacyRecoveryTest.php | 8921e51548696b71147fd5c0d37f008df22e2539 | ABSENT | ABSENT: revisar substitució |
| #174 | #393 | sif/tests/Integration/ClaimPaymentLegacySyncServiceTest.php | 30b7a6e8b9f79c81239675aca2cb08b6b1a0a37e | 38d1130413368cc02ced06e0a0218428fa972590 | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentPreproductionScriptTest.php | 70d123e534c152e797568682d15caa9af1630634 | e6ed3c7996adfb65b0571c6ecdf66ffc2a531634 | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/ClaimPaymentServiceTest.php | 8aaca55cf28054ab7600e3aeed338bb5989d66d2 | 519461dc8c2a90e49c86ed9b0f16388f2941e51b | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Integration/RegisterPaymentTest.php | 86a9ced144a704e449ff8e17dc23b97168d58690 | bb6ffcddd7e0def334d8d37ea42824ecb4e6e968 | DIFERENT: revisar delta |
| #174 | #393 | sif/tests/Unit/ClaimPaymentPayloadBuilderTest.php | 6ee47381bc9875ffb1916b0cb482832965411f54 | 33056a7441d1469c2429668c134da6fd5dd37580 | DIFERENT: revisar delta |

## Límits

No PHP/MySQL/E2E/SMTP/AEAT executats en aquesta passada. No fusionar candidates com a desplegament ni aplicar migracions. Les dades de prova al hosting no s'han pressuposat disponibles. El tancament administratiu de fonts no modifica l'estat pendent dels issues ni el NO-GO de les candidates actuals.


## Continuació: fonts #143 i #166

#143 passa a font històrica amb deltes oberts a #708; #288/#637/#223/#608 conserven continuacions. Comparació de 45 rutes amb #288: 2 idèntiques, 17 absents i 26 diferents. Això NO afirma que les 17 faltin a main: UsocIntentSnapshotValidator i UsocFinancingTermsStateHasher sí hi existeixen. Migració de termes, repository/service de termes i proves de termes/economic contract són absents en les rutes main inspeccionades. Conservar la feina i resoldre-la abans de tancar UC-019/020.

#166 passa a font històrica amb extracció pendent a #709; continuacions #221/#703. 814 rutes de diff i 2.153 commits: inventari/patch recuperats i procedència fixada, NO auditoria funcional de tots els fitxers. El seu dictamen anterior de preservar com a PR oberta queda actualitzat administrativament; no afirma substitució completa.

[Manifest #143/#166](historic/PR143-PR166-fonts-pendents-manifest-2026-10-12.json). Les quatre fonts de la cinquena passada es tanquen sense fusionar ni descartar funcions; feina pendent en issues #705/#706/#708/#709, candidates posteriors obertes i branques originals preservades.

| Ruta #143 | Blob font | Blob #288 | Estat |
|---|---|---|---|
| codi-drive/intranet-actual/SifInternalUsocClient.php | c633f9ec3b6844430c5b16b5a55427771c7b8cda | ffa8f1a657b9ece9c17e55cfff68f30721c96536 | DIFERENT |
| codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php | 0b151ac4fc37e1172361cb0f9852aa1900c67bc8 | a8ff0df3782e5e2cf53400cc48f9c044804427af | DIFERENT |
| codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php | afdcd0dcd28cf4e3158ab689eddf7c4ff43d02f7 | a5cf948502f6d6dc0aa82924dde8b91ea1e4be41 | DIFERENT |
| codi-drive/intranet-actual/alumnes-usoc-financament.php | a1029bf330c484d17306b4ebf954b6bea84ee227 | b1cf6107734848c28af18a950ca3023dffa2ab44 | DIFERENT |
| codi-drive/intranet-actual/js/alumnes-usoc-financament.js | 9704e1e53d088e7036702e83936bfce7f10e7e05 | f678a8c43b7367b9db85443689829ef911587a68 | DIFERENT |
| codi-drive/intranet-actual/js/alumnes-validar-descomptes.js | 765805adea8dae6ec489145a0cb2950d9b4758e9 | dce06c04c5cb8b0ac476fc19b1ce482ef194fede | DIFERENT |
| documentacio/06-fitxes-funcionals/uc-019.md | 8b39f7834f5270865a0913ba19d9ace01ca17eac | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-activitats-pagines-actual-final.md | 4a967d152b554b12c5a900dc9a8d699cbe3e6f52 | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-auditoria-2026-10-03.md | 15d97c70dcdf8fb8ce7ea0e6c51118c7a2804ca8 | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-classes-actual-final.md | be6424008ffa36d2108b82f879402685f86e50bd | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-matriu-tancament.md | e780af1ed4de93c3d39540e5c219a08ea29dbcfe | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-pla-validacio-preproduccio.md | 1f77ed8d222aa554ec2464744cd23cac14cd929d | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-refactor-notificacions-outbox.md | 43c0eb7b2bae40ce75e110a1971aa13526dc1310 | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-sequencies-actual-final.md | 9779b41294f6458d36133588b4e046f96f85c55a | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019-validar-afiliacio-usoc.md | 04faa62e667000a3be16f5335599b8d071166f9d | ABSENT | ABSENT A #288 |
| documentacio/07-uml-integrat/uc-019a-facturar-part-alumne-usoc.md | 27c5b68025c628b24787f1dc3b58df26035cb3c2 | ABSENT | ABSENT A #288 |
| sif/database/migrations/2026_10_04_000033_serialize_usoc_validation_by_inscription.sql | 7256c0bb2ba73bf6218098ba443c22c692ee5b18 | 7256c0bb2ba73bf6218098ba443c22c692ee5b18 | IDÈNTIC |
| sif/database/migrations/2026_10_04_000034_add_usoc_financing_terms.sql | 633b0549f680a07f03e9cdede1a6cbed38f4957d | ABSENT | ABSENT A #288 |
| sif/public/api/redsys/course-intent.php | ae1772b831816e55f985db7a50a6b4c9511bb545 | cc708611a4134b61a9aa0375cd4a09a7feddbce3 | DIFERENT |
| sif/public/api/usoc/manage.php | eeda7fc4abe99ee358eef3f431105a386d33e38e | c7624f4ca33ce97e489e05ec9a6222cc18215e8b | DIFERENT |
| sif/scripts/preflight-redsys-usoc.php | 463f6368b240935586366a6f4ef57bc4ee9c2b91 | cb5b9150478474eca4afda69ac4c536da7955465 | DIFERENT |
| sif/scripts/preflight-usoc-intranet.php | 334f936639efb5ee5fecbe65944538abc0786432 | 970d2d215849a2f3e66d6ba97b223a96739465a1 | DIFERENT |
| sif/src/Repository/LegacyUsocSnapshotRepository.php | bbcd9bb4382a18ef57d358282ea471432558ec3e | 37f8edae744c0cda306e7524b69ba937656ce341 | DIFERENT |
| sif/src/Repository/UsocFinancingTermsRepository.php | aca177c5a7e853824a3d129d7f18ce04c59ca44d | ABSENT | ABSENT A #288 |
| sif/src/Repository/UsocValidationDecisionRepository.php | b25f9b639c0e2c0740164ceebdf2bfbf596342d1 | b25f9b639c0e2c0740164ceebdf2bfbf596342d1 | IDÈNTIC |
| sif/src/Service/LegacyUsocInvoicePayloadBuilder.php | e78020a4124de985018a202c41d0695a85775abf | e0f4fb142a21d06d6687ab9d54ad3071ab70e5e1 | DIFERENT |
| sif/src/Service/RedsysCoursePaymentIntentService.php | dcb5545481f78a7c83398446abc70482560eae10 | 516eb8f2274af7a7452ed66914bca4b853343960 | DIFERENT |
| sif/src/Service/RedsysPaymentIntentService.php | 983a3ec61268d066a76059c8c999b555135bc7eb | acc973a82d664ca75aa01dd84aa684d7141ddbc4 | DIFERENT |
| sif/src/Service/UsocFinancingTermsService.php | b445808ca21caf6b43204bbda32be81a06931127 | ABSENT | ABSENT A #288 |
| sif/src/Service/UsocFinancingTermsStateHasher.php | 0d5450b0811cf213c4b2178b18195143021d6fd7 | ABSENT | ABSENT A #288 |
| sif/src/Service/UsocIntentSnapshotValidator.php | 2cf92ab91d6d8affb744f4f9ea5fd702c89b8026 | ABSENT | ABSENT A #288 |
| sif/src/Service/UsocValidationDecisionService.php | 5d57eed39e9af266d49912e9f42e75ca42714f05 | e183adca94e3e92f26251b83835a654424f5bc56 | DIFERENT |
| sif/tests/Integration/LegacyUsocDiscountEconomicContractTest.php | 6b4f6a66ba3dc66ea4efd616d6f703d9b6ad3880 | ABSENT | ABSENT A #288 |
| sif/tests/Integration/LegacyUsocDiscountValidationSecurityTest.php | 6909ed0d78f8466402ea749f527692e941188f17 | 3fb39ad3437c75077a2c8cfc869b6553717dbfc6 | DIFERENT |
| sif/tests/Integration/LegacyUsocInvoicePayloadBuilderTest.php | 304d4fb318c85bbed70b313e49fce3aecc9749da | 36717b2d0261c7cedd7cd55946e9c2032d80b109 | DIFERENT |
| sif/tests/Integration/RedsysCoursePaymentIntentServiceTest.php | a0848d4022b97c93c1299e1f31bfaa15055bb56e | 300503791af90de9a535b3f373feaf431e3e5e35 | DIFERENT |
| sif/tests/Integration/RedsysPaymentIntentTest.php | f7ad1ce5513338774835791e818720d978cdb4a8 | 8432bbf4714e185b2a405fcd6770176376aceb7b | DIFERENT |
| sif/tests/Integration/RedsysUsocInvoiceServiceTest.php | 7efe8348a5c9254ad29c45795a4054e190637ade | f5c184316f3c17ef57d8678ca3427305fd503502 | DIFERENT |
| sif/tests/Integration/RedsysUsocPreflightScriptTest.php | 4cbca25d710bb81e6e60e19c9c5d81ccc9d965d3 | 49457812ff8d6eb7ed5afd4b57d6feb42a72997c | DIFERENT |
| sif/tests/Integration/UsocFinancingTermsServiceTest.php | 2bea341f58af228d2d96cf8916fbd88316313dd3 | ABSENT | ABSENT A #288 |
| sif/tests/Integration/UsocInternalApiContractTest.php | 09e41d2f6b3300d5de7c00a7c0da109aa1a535eb | 7938e65e16cd9aa61c4f16a8d8a6a5154c808ec7 | DIFERENT |
| sif/tests/Integration/UsocIntranetPreflightScriptTest.php | aaff8786939bc6034b8cbcd46b7d2d15aef146a9 | 317acfbf645cc8dfba3266b346390180f577faab | DIFERENT |
| sif/tests/Integration/UsocIntranetUiContractTest.php | d64b1a46f3984b0297ba17ddaf7581f277f93f39 | 46752cad38d60a24440d81cf828e0d95997210a1 | DIFERENT |
| sif/tests/Integration/UsocValidationDecisionServiceTest.php | 120fec7a84b85f4c78376c7aae84890d05e09ffe | 41d6ed8fea9fb7aa45f186112e741f7872fd9e77 | DIFERENT |
| sif/tests/Unit/LegacyUsocSnapshotRepositoryTest.php | 1b71916357baf5f53066d33c8d52ffc17859b85e | ddb527974b96104df97b5028cc6ffdd2d72f774d | DIFERENT |


## Execució confirmada

#140/#143/#152/#166 tancades com a fonts històriques, sense fusionar ni donar les funcions per recuperades. Issues #705/#708/#706/#709 oberts abans de tancar; branques i heads comprovats i preservats. Manifest #140/#152: 126 rutes amb blobs. Manifest #143: 45 rutes amb blobs; #166: 814 rutes del patch fixades a commit, sense afirmar comparació funcional íntegra. Candidates #393/#288/#223/#221 enllaçades als pendents.

Total acumulat de tancaments de l'auditoria: 16; dels quals 4 són arxius administratius amb deltes encara pendents. Recompte de PR obertes al tall de verificació: 57. Activitat paral·lela pot canviar la xifra. Cap codi executable/migració/flag desplegat o modificat en aquesta passada.
