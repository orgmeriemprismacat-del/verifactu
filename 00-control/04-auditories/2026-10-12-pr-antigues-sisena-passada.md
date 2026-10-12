# Sisena passada de PR antigues — 12/10/2026

Continuació de DEC-PR-HYGIENE-2026-10-12-01 per «continua». Base observada: `3644e5f8f45fc4e2d1ff1604a47d07a5ad9a069d`. Arxiu administratiu de candidates històriques, no declaració d'absorció completa ni descart funcional. Branch/commits/font de cada ruta preservats.

## Fonts i pendents

| Fonts històriques | Seguiment obert | Continuació preservada |
|---|---|---|
| #147/#210/#240 | #714 | #234 per UC-016A/B; workers actuals i #713 propietaris |
| #219 | #715 | #645 consulta/paginació/sessió |
| #170 | #716 | #386/#543 registres UC-002; #711 replay compartit, UC-022 exclusiu pendent |
| #174 | #717 | #393 lifecycle/claim-payment, #705 deltes de morositat |

[Manifest de les 235 rutes font](historic/PR147-210-240-219-170-174-fonts-pendents-2026-10-12.json). Les comparacions de blobs no es converteixen en PASS de tests ni GO de fusió.

## Evidència

| Font | Comparació | Rutes | Idèntiques | Absents | Diferents |
|---|---|---:|---:|---:|---:|
| #147 | #234 | 49 | 13 | 3 | 33 |
| #210 | #234 | 35 | 17 | 3 | 15 |
| #240 | #234 | 22 | 0 | 6 | 16 |
| #219 | #645 | 59 | 2 | 21 | 36 |
| #174 | #393 | 26 | 0 | 1 | 25 |
| #170 | main, només core | 8 | 0 | 5 | 3 |

#170 té 44 rutes al patch, però només les 8 core s'han contrastat a main en aquesta passada. La resta queda preservada per commit i pendent de revisió. Alguns fitxers absents d'una candidata existeixen a main: RedsysGroupPaymentIntentService n'és un exemple; no usar el recompte d'absències com a defectes funcionals.

## Troballes concretes

- DEC-INT-PACK-GRUP-2026-10-12-01 declara **SUPERADA** la factura única de #240 com a model general. El patch antic de RedsysGroupInvoiceService usa UUID_FACTURA únic de l'obligació i registerSubsequentPayment; no recuperar-lo en bloc sobre el routing compartit actual. Altres deltes de snapshots/intents/replay/sync continuen recuperables i pendents de contrast.
- GroupPricingSnapshotRepository/migració de #210 i EnrollmentFundDispositionService/idempotència credit_balance de #147 són absents a les rutes main inspeccionades. Cal mapatge amb snapshots comercials i disposició de fons actuals, no descartar-los silenciosament.
- #234 manté alta/baixa de participants, però confirm remot depèn de gateway acadèmic real, causalitat fiscal i procedència de fons. Abans de tancar #210 com a font, reorientar #234 a main preservant el seu head i registrant les omissions a #714; no presentar el retarget com a rebase funcional ni validació.
- #645 encara és DRAFT/NO-GO: el seu InvoiceReadRepository antic pot retrocedir controls del main. La font #219 conté cleanup/preflight/replay/ACL/addaptadors que s'han de reconciliar separadament; no es declara íntegrament coberta.
- UC-022 #170 té endpoint manual-transfer i quatre serveis específics absents de main; conservar-los com a font de requisits, però definir el camí actual de transferència sense duplicar CHARGE ni servei de pagaments. #711 no tanca aquest subflux.
- UC-024 #174 té prova ClaimPaymentLegacyRecoveryTest absent de #393, i sis core actuals amb contingut diferent. Les proves de recuperació i saldo històric es mantenen pendents a #717.

## Límits i estat

Inventaris/patches i comparacions de SHA: sí. Les conclusions funcionals estan limitades als components i decisions citats. No auditoria exhaustiva de tots els hunks, ni PHP/MySQL/E2E/SMTP/AEAT executats. No codi executable fusionat ni flags/DDL/servidor modificats. Les fonts arxivades continuen com a feina oberta als issues; no donar les UC per acabades.

## Matriu de blobs contra candidates

| Font | Continuació | Ruta | Blob font | Blob continuació | Estat |
|---|---|---|---|---|---|
| #147 | #234 | 00-control/auditoria-uc-016-2026-10-03.md | 4a0054caa5d62a7d0b7c2f63bf4e7c34283793f9 | ABSENT | ABSENT |
| #147 | #234 | codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php | de7c41810d72f29c7bbf44059396d3aca7460212 | 33b19aed11903e761a2664730b4d96d621a61bb6 | DIFERENT |
| #147 | #234 | codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php | f45c3535734e62a2de11955cad5f945d3c3529ad | f45c3535734e62a2de11955cad5f945d3c3529ad | IDÈNTIC |
| #147 | #234 | codi-drive/web-actual/inc/GroupPaymentGate.php | de7c41810d72f29c7bbf44059396d3aca7460212 | 33b19aed11903e761a2664730b4d96d621a61bb6 | DIFERENT |
| #147 | #234 | codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php | dfce21eb23dd01abc85d874076dee0458e4bc3bc | dfce21eb23dd01abc85d874076dee0458e4bc3bc | IDÈNTIC |
| #147 | #234 | documentacio/06-fitxes-funcionals/uc-016.md | 901c7810f9054e223921d022f00cf7422d191cd5 | 1a0d5571f33e9c766dab748263f1ae09f75e9508 | DIFERENT |
| #147 | #234 | documentacio/06-fitxes-funcionals/uc-016a.md | 3c8ec0bc4788e1ebe403a3f710888010a15103c6 | 28bf4de5b16e10afd051f4f3f0295a2229aa8f9c | DIFERENT |
| #147 | #234 | documentacio/06-fitxes-funcionals/uc-016b.md | e91c0511134415533c2f822a45f16a661509e499 | 1607811f0a83a4a18706f1f8f0e1c3d0b668d4c7 | DIFERENT |
| #147 | #234 | documentacio/07-uml-integrat/uc-016-activitats-pagines-actual-final.md | 08d1793eb53f7d4947276fefdbb0a74c4817cb07 | c2b3b2b332a8a3c2999700b9a6932616905f78dc | DIFERENT |
| #147 | #234 | documentacio/07-uml-integrat/uc-016-facturar-grup.md | ac2295113e01d66e843593492f64feeab6628694 | 1f9af9ed0c65603271aa117e59b105f534a32a90 | DIFERENT |
| #147 | #234 | documentacio/07-uml-integrat/uc-016a-afegir-participant-grup-emes.md | c6e1ab2532f00569ef56322a8a5c25598de9e08f | b1a24d4931e0898551db28314ae09db11247e254 | DIFERENT |
| #147 | #234 | documentacio/07-uml-integrat/uc-016b-treure-participant-grup-emes.md | 3d1e0c4e525d5899b7e08847a1c2f7476b61b86d | 9aa63250c7c272bd083cb77c7006ffdaeaa9ab9e | DIFERENT |
| #147 | #234 | sif/config/sif.php | 6ab6a6d3e4b9f15f5438a4ea95644669fd9012a9 | 49d0c0970411618d3639beefd465468eeccf51bb | DIFERENT |
| #147 | #234 | sif/database/migrations/2026_10_04_000034_add_group_participant_change_execution.sql | 413e02420d35ed03ac96972d2cf52ee40f6bfe5f | 413e02420d35ed03ac96972d2cf52ee40f6bfe5f | IDÈNTIC |
| #147 | #234 | sif/database/migrations/2026_10_04_000035_add_credit_balance_idempotency.sql | 4d05f0eb24326ce216ea0a06ec43747357d4c152 | ABSENT | ABSENT |
| #147 | #234 | sif/public/api/groups/participants.php | d4f169bb1f419a395e0bb2fcc2a25e531993eb5e | 3427aec42bc4b3fd2e48056db95be54f7d4b9eb1 | DIFERENT |
| #147 | #234 | sif/scripts/preflight-group-participant-change.php | b16255cb70031078fac4a7f55592a0ac75235c3a | 1d79ec3735a7e87fb41ba4808f4ebbc403d2afe8 | DIFERENT |
| #147 | #234 | sif/scripts/process-redsys-callback-queue.php | 9ac20d9270768ab5532df551debcbb413dbfb973 | e1f25bbd982fd5b99e092c91fbb3f4b921d18d07 | DIFERENT |
| #147 | #234 | sif/src/Contract/GroupParticipantAcademicGatewayInterface.php | e111b9776aa366155e23efe17d7e1d86f45903cc | e111b9776aa366155e23efe17d7e1d86f45903cc | IDÈNTIC |
| #147 | #234 | sif/src/Repository/CreditBalanceRepository.php | a3052e6fc1aa20d80e35d8fe644db0318d43aac7 | c00046ead25765fb852b3494485550d7b13f140e | DIFERENT |
| #147 | #234 | sif/src/Repository/EnrollmentFundMovementRepository.php | baed1b8f9cd20c6656012a6761634e2dc0ce8026 | 7b5514715e8805d53965e5580ca4c9520b214707 | DIFERENT |
| #147 | #234 | sif/src/Repository/GroupParticipantChangeExecutionRepository.php | 79db3bc27ba538b5cfaa436d06e7e22d0b2c76cc | 79db3bc27ba538b5cfaa436d06e7e22d0b2c76cc | IDÈNTIC |
| #147 | #234 | sif/src/Repository/LegacySyncRepository.php | d0f71075946cf0d7838c35c3bd85c33e05d96e5f | 63487d18a58cab1a03bef15e1ad7f121ad1db418 | DIFERENT |
| #147 | #234 | sif/src/Service/CreditBalancePayloadBuilder.php | 3ec75e58afff0eab9061dfa40aedc30187e2ee3f | a2ea3fa01a0c7ec69141a138ebcd5f19b42b54ae | DIFERENT |
| #147 | #234 | sif/src/Service/CreditBalanceService.php | 96d74526977438cb512b89d008c18532a380220e | 1ecee2381a277307e67265f84d7dd4f9a9698fbd | DIFERENT |
| #147 | #234 | sif/src/Service/EnrollmentFundDispositionService.php | cf100b88b4ab471268a5bf7a479882c93ac90523 | ABSENT | ABSENT |
| #147 | #234 | sif/src/Service/GroupEnrollmentFundAllocationService.php | e8e646906b702bf5c71f83cdba538fcb517e1959 | e8e646906b702bf5c71f83cdba538fcb517e1959 | IDÈNTIC |
| #147 | #234 | sif/src/Service/GroupIntentSnapshotValidator.php | cb4b4b8ab81fe1375e49f06f164c5dc799e5c54c | af726e2438a2f014b4742560ae659047c65860da | DIFERENT |
| #147 | #234 | sif/src/Service/GroupParticipantAdditionCoordinator.php | 4c956fa20a9b787ad04caadb2b2eda5fff55a100 | 4c956fa20a9b787ad04caadb2b2eda5fff55a100 | IDÈNTIC |
| #147 | #234 | sif/src/Service/GroupParticipantAdditionDecisionService.php | 5946a8b9d4fb0bbdaf6c00c59845ab6cacab2a6f | 6619345060912ab1c001f5f8bb95321237e7f6b5 | DIFERENT |
| #147 | #234 | sif/src/Service/GroupParticipantAdditionPreviewService.php | 96426f23713d65ae8b934ad0365eabacaa23e9a3 | 96426f23713d65ae8b934ad0365eabacaa23e9a3 | IDÈNTIC |
| #147 | #234 | sif/src/Service/GroupParticipantChangeFingerprint.php | 4e87e3a54ac34dfb166637bbc916e3df7dba683f | 4e87e3a54ac34dfb166637bbc916e3df7dba683f | IDÈNTIC |
| #147 | #234 | sif/src/Service/GroupParticipantRemovalCoordinator.php | d4c600f16f3bcc6fb4d38d1baccec82a5474b18c | 34fb0fd5575adedb1e8996a7c235d1e88f10f317 | DIFERENT |
| #147 | #234 | sif/src/Service/GroupParticipantRemovalDecisionService.php | 5fa8954f4fa3114b0d1d9f9765bb664a202791c1 | 54e194855b6930631ba646a89265cf122dad12a3 | DIFERENT |
| #147 | #234 | sif/src/Service/GroupParticipantRemovalPreviewService.php | 1d4ce65e827d2b6a836babec7742452bc48cc107 | cb46766fc2eb9f7ad246d7f7a310a8c5ab0fe5a3 | DIFERENT |
| #147 | #234 | sif/src/Service/GroupParticipantSupplementalInvoiceService.php | 516732844725f029d3c6f85d618a92edf0904167 | 516732844725f029d3c6f85d618a92edf0904167 | IDÈNTIC |
| #147 | #234 | sif/src/Service/LegacyGroupInvoicePayloadBuilder.php | 0e74039664276646c89908c5139d58e0298e6ccd | 2ed443a8f98dea5fcc0d860f4b0655f44cfaae4b | DIFERENT |
| #147 | #234 | sif/src/Service/LegacySyncService.php | f23479be5d9e142c2722038210f735932fdef973 | e3551bd58b32651d57e9c2fa9741318147812e38 | DIFERENT |
| #147 | #234 | sif/src/Service/RedsysGroupInvoiceService.php | 35af7e574ece5e4aeb61bd958ea7f731a393c308 | 35af7e574ece5e4aeb61bd958ea7f731a393c308 | IDÈNTIC |
| #147 | #234 | sif/src/Service/RedsysLegacySyncingProcessor.php | 2de084a3b2ad817325c6f07859b7c5efadd21711 | 2de084a3b2ad817325c6f07859b7c5efadd21711 | IDÈNTIC |
| #147 | #234 | sif/src/Service/RedsysPaymentIntentService.php | 5c019e1fcba850a94e8186a36d454765353c477d | dea88e12049b1f54f5b49408a830bbdf71e94b66 | DIFERENT |
| #147 | #234 | sif/tests/Integration/CreditBalanceServiceTest.php | cd00102329e28504ab1d4182bb8646b6b9cfe074 | eefaff36f02fc03cb2dff0c85f8790ee03ec1c63 | DIFERENT |
| #147 | #234 | sif/tests/Integration/GroupParticipantAdditionCoordinatorTest.php | c486ae98c7d203e2f89ad8ae8ef62691597d2579 | 43ba80aee3697c1602d0d84a8ad1dec4bc2afd42 | DIFERENT |
| #147 | #234 | sif/tests/Integration/GroupParticipantRemovalCoordinatorTest.php | 56e3d594b44e146752ad6ad29309e87181717dc3 | 738891b025ee000fb9ca077146a99919433ddb10 | DIFERENT |
| #147 | #234 | sif/tests/Integration/LegacyGroupInvoicePayloadBuilderTest.php | 57589daeb18f4fe051666571aca69c8c5edef2af | 57589daeb18f4fe051666571aca69c8c5edef2af | IDÈNTIC |
| #147 | #234 | sif/tests/Integration/RedsysGroupInvoiceServiceTest.php | 56b8644d63592afa76d04d2b64b6869b797e0ae8 | a13f1845b38dbd8a8ee433231880e8baace5db06 | DIFERENT |
| #147 | #234 | sif/tests/Integration/RedsysGroupWorkerEndToEndTest.php | 8038ec133706d6dfed6ac0d99f61c69b87c52163 | 3ff09b19fce0811bf32f7f0cefb6666c53c4ae7b | DIFERENT |
| #147 | #234 | sif/tests/Integration/RedsysPaymentIntentTest.php | 2c17a16fb9f002d91514fd6749dd6844fdeeb8f4 | de195c9c026661f9c670485195a87a821e503ecf | DIFERENT |
| #147 | #234 | sif/tests/Unit/GroupPaymentGateTest.php | bece6bf4ad240df568990e9ab7a3640a0959932d | 664bc78f8eddc28e947066a24eb7ffa3ebf0da2d | DIFERENT |
| #210 | #234 | 00-control/auditoria-uc-016-2026-10-07.md | 770efe2696024b0220308a89174317c40fa5a6d1 | 770efe2696024b0220308a89174317c40fa5a6d1 | IDÈNTIC |
| #210 | #234 | codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php | 33b19aed11903e761a2664730b4d96d621a61bb6 | 33b19aed11903e761a2664730b4d96d621a61bb6 | IDÈNTIC |
| #210 | #234 | codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php | f45c3535734e62a2de11955cad5f945d3c3529ad | f45c3535734e62a2de11955cad5f945d3c3529ad | IDÈNTIC |
| #210 | #234 | codi-drive/web-actual/inc/GroupPaymentGate.php | 33b19aed11903e761a2664730b4d96d621a61bb6 | 33b19aed11903e761a2664730b4d96d621a61bb6 | IDÈNTIC |
| #210 | #234 | codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php | dfce21eb23dd01abc85d874076dee0458e4bc3bc | dfce21eb23dd01abc85d874076dee0458e4bc3bc | IDÈNTIC |
| #210 | #234 | documentacio/07-uml-integrat/uc-016-activitats-pagines-actual-final.md | d40ef6733b51bae026fb137c6aab7521e92e2caf | c2b3b2b332a8a3c2999700b9a6932616905f78dc | DIFERENT |
| #210 | #234 | documentacio/07-uml-integrat/uc-016-facturar-grup.md | 1f9af9ed0c65603271aa117e59b105f534a32a90 | 1f9af9ed0c65603271aa117e59b105f534a32a90 | IDÈNTIC |
| #210 | #234 | documentacio/07-uml-integrat/uc-091-descompte-grup-per-trams.md | 789289bad646e578421c2c0ceb710dddf6599f5b | 789289bad646e578421c2c0ceb710dddf6599f5b | IDÈNTIC |
| #210 | #234 | sif/database/migrations/2026_10_08_000001_add_group_pricing_snapshot.sql | c49909a547401505cb2eb68979e710b8f0bc1272 | ABSENT | ABSENT |
| #210 | #234 | sif/scripts/preflight-manual-group.php | 2f0b7b87224ae943e4291a1baa6654e7be4a5874 | afb9516e8d2b3c215451094bf3d6bd206519a6fa | DIFERENT |
| #210 | #234 | sif/scripts/preflight-redsys-group.php | 1a196f99476cdfbc2e25beb029bbc0a9cc9c6335 | 4a8aae0a49405910291caf2d11d6025bad0de8f9 | DIFERENT |
| #210 | #234 | sif/scripts/process-manual-group.php | d07feb7d418d938b8648a34361228f1081198dad | 30f5d6fbcea0f44ec81b833f1d71ff75c045ac72 | DIFERENT |
| #210 | #234 | sif/scripts/process-redsys-callback-queue.php | 29a2a72bc86aed6650b825729e2ffcfe72316bcb | e1f25bbd982fd5b99e092c91fbb3f4b921d18d07 | DIFERENT |
| #210 | #234 | sif/scripts/process-redsys-group.php | 9dfc6b1ab498e70c519dfa92ec9438855ea9c120 | 12b9c9a2c98e489a069b614201b6590552aff1f1 | DIFERENT |
| #210 | #234 | sif/src/Repository/GroupPricingSnapshotRepository.php | 0825b58887614e967bb10622e0d6877826097406 | ABSENT | ABSENT |
| #210 | #234 | sif/src/Repository/LegacyGroupSnapshotRepository.php | 909a30f2407c780e1f4babd608c02189f1af616c | 8a3c59d0d0b85dc8fdb8f8c758f37e75a264a730 | DIFERENT |
| #210 | #234 | sif/src/Repository/LegacySyncRepository.php | 63487d18a58cab1a03bef15e1ad7f121ad1db418 | 63487d18a58cab1a03bef15e1ad7f121ad1db418 | IDÈNTIC |
| #210 | #234 | sif/src/Service/GroupEnrollmentFundAllocationService.php | e8e646906b702bf5c71f83cdba538fcb517e1959 | e8e646906b702bf5c71f83cdba538fcb517e1959 | IDÈNTIC |
| #210 | #234 | sif/src/Service/GroupIntentSnapshotValidator.php | af726e2438a2f014b4742560ae659047c65860da | af726e2438a2f014b4742560ae659047c65860da | IDÈNTIC |
| #210 | #234 | sif/src/Service/LegacyGroupInvoicePayloadBuilder.php | 2ed443a8f98dea5fcc0d860f4b0655f44cfaae4b | 2ed443a8f98dea5fcc0d860f4b0655f44cfaae4b | IDÈNTIC |
| #210 | #234 | sif/src/Service/LegacySyncService.php | e3551bd58b32651d57e9c2fa9741318147812e38 | e3551bd58b32651d57e9c2fa9741318147812e38 | IDÈNTIC |
| #210 | #234 | sif/src/Service/ManualGroupInvoiceService.php | 34f6c88963083e6dfeb352fbe1d5691c5fae236e | b2109ff32959e17b90a17704b7316e30a2afe275 | DIFERENT |
| #210 | #234 | sif/src/Service/RedsysGroupInvoiceService.php | 03ca9681a4818dddabd252d6ed940c365277cfe2 | 35af7e574ece5e4aeb61bd958ea7f731a393c308 | DIFERENT |
| #210 | #234 | sif/src/Service/RedsysLegacySyncingProcessor.php | 2de084a3b2ad817325c6f07859b7c5efadd21711 | 2de084a3b2ad817325c6f07859b7c5efadd21711 | IDÈNTIC |
| #210 | #234 | sif/src/Service/RedsysPaymentIntentService.php | dea88e12049b1f54f5b49408a830bbdf71e94b66 | dea88e12049b1f54f5b49408a830bbdf71e94b66 | IDÈNTIC |
| #210 | #234 | sif/tests/Integration/GroupPricingSnapshotRepositoryTest.php | f5d42d92f57b746e6760d529d33b0d3b0d112dc8 | ABSENT | ABSENT |
| #210 | #234 | sif/tests/Integration/LegacyGroupInvoicePayloadBuilderTest.php | 57589daeb18f4fe051666571aca69c8c5edef2af | 57589daeb18f4fe051666571aca69c8c5edef2af | IDÈNTIC |
| #210 | #234 | sif/tests/Integration/ManualGroupInvoiceServiceTest.php | ead81c2ed8760790ce96a364018811cc847d1b0f | 223724b1b2165cd7da439ebe3c862d126f9555a0 | DIFERENT |
| #210 | #234 | sif/tests/Integration/ManualGroupPreproductionScriptTest.php | 6c61a23470bc8a4c19d0950d6d0a392bae915d17 | 4f67b985a47e72acaf51b6eb06cdefc66e6d2479 | DIFERENT |
| #210 | #234 | sif/tests/Integration/RedsysGroupInvoiceServiceTest.php | 8dfb77285810e05a57cf2dce48565f15890103d5 | a13f1845b38dbd8a8ee433231880e8baace5db06 | DIFERENT |
| #210 | #234 | sif/tests/Integration/RedsysGroupPreproductionScriptTest.php | 1a65d12eb05051f2e3f75d9e35ca475ad1915f05 | 39ae4ff4d786d65185fba0fc2ffc6b354e82c145 | DIFERENT |
| #210 | #234 | sif/tests/Integration/RedsysGroupWorkerEndToEndTest.php | 415aeabcc78bae35e897d64ec3c66f6186374b9c | 3ff09b19fce0811bf32f7f0cefb6666c53c4ae7b | DIFERENT |
| #210 | #234 | sif/tests/Integration/RedsysPaymentIntentTest.php | de195c9c026661f9c670485195a87a821e503ecf | de195c9c026661f9c670485195a87a821e503ecf | IDÈNTIC |
| #210 | #234 | sif/tests/Unit/GroupPaymentGateTest.php | 664bc78f8eddc28e947066a24eb7ffa3ebf0da2d | 664bc78f8eddc28e947066a24eb7ffa3ebf0da2d | IDÈNTIC |
| #210 | #234 | sif/tests/Unit/LegacyGroupSnapshotRepositoryTest.php | 68990286ecca740a58e21edeae36c82b52646481 | 2ff33e47232e13aa7b51fae0269ffe9aad6c0aa7 | DIFERENT |
| #240 | #234 | codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php | fa271e74ff2c8cd46dcada41f0782d6317e980d7 | 33b19aed11903e761a2664730b4d96d621a61bb6 | DIFERENT |
| #240 | #234 | codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php | 95bb85bf09442c80fe5dd714aea6a01fd7c331e8 | f45c3535734e62a2de11955cad5f945d3c3529ad | DIFERENT |
| #240 | #234 | codi-drive/web-actual/inc/GroupPaymentGate.php | fa271e74ff2c8cd46dcada41f0782d6317e980d7 | 33b19aed11903e761a2664730b4d96d621a61bb6 | DIFERENT |
| #240 | #234 | codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php | 286aba88ce5a98f10de09bdd438c91422c6fdaac | dfce21eb23dd01abc85d874076dee0458e4bc3bc | DIFERENT |
| #240 | #234 | documentacio/07-uml-integrat/uc-016-f119-group-commercial-payments-2026-10-08.md | fde8726b83ec18098c0380f106d43d49b96c9616 | ABSENT | ABSENT |
| #240 | #234 | sif/public/api/redsys/intents/create.php | 4e137b33587b6e74b5194c4d33b2b9dd0a698cd8 | 0609366d02eff7c0eacbe4d22befc299f77070c8 | DIFERENT |
| #240 | #234 | sif/scripts/go-no-go-preproduction.php | 98be9170e2081ef0431b3739b880cf416cd6cad3 | 77c68ad40625b7e91d890c007d98b665e8eb09c9 | DIFERENT |
| #240 | #234 | sif/scripts/preflight-redsys-group.php | 0f4f0c15d6568ce6e84da9c122861e626de73986 | 4a8aae0a49405910291caf2d11d6025bad0de8f9 | DIFERENT |
| #240 | #234 | sif/scripts/process-redsys-callback-queue.php | faf67813eed8490cd5d966be9b957db42f8d2fb4 | e1f25bbd982fd5b99e092c91fbb3f4b921d18d07 | DIFERENT |
| #240 | #234 | sif/scripts/process-redsys-group.php | 2b11f3c754219ac74bdba5327b6068b544ae1623 | 12b9c9a2c98e489a069b614201b6590552aff1f1 | DIFERENT |
| #240 | #234 | sif/src/Service/GroupLegacyPaymentSyncService.php | 56c02c64d5303a7fd32654d7633e0a34d29e025b | ABSENT | ABSENT |
| #240 | #234 | sif/src/Service/GroupPaymentCommercialStager.php | b660728e13db2bc9acbc8f37998fae245af65d48 | ABSENT | ABSENT |
| #240 | #234 | sif/src/Service/LegacyGroupInvoicePayloadBuilder.php | b9115ae95e8553716f37274f256777eff3eadeb2 | 2ed443a8f98dea5fcc0d860f4b0655f44cfaae4b | DIFERENT |
| #240 | #234 | sif/src/Service/RedsysGroupInvoiceService.php | 07c7cc51633e5987f6020963218bd327397467de | 35af7e574ece5e4aeb61bd958ea7f731a393c308 | DIFERENT |
| #240 | #234 | sif/src/Service/RedsysGroupPaymentIntentService.php | 4ffad6760291844cc777600b2508cbb9d9197caf | ABSENT | ABSENT |
| #240 | #234 | sif/src/Service/RedsysLegacySyncingProcessor.php | d6a95e17205f3104091bc10041e37195239e0262 | 2de084a3b2ad817325c6f07859b7c5efadd21711 | DIFERENT |
| #240 | #234 | sif/tests/Integration/GoNoGoPreproductionScriptTest.php | 9742ba1f29898b7a201a40902dd333b169f4a914 | e74e0a86b98f7be937c989f6d8952df3a2081dc7 | DIFERENT |
| #240 | #234 | sif/tests/Integration/GroupCheckoutBoundaryTest.php | 70f5d4fda5012c5d281af1e823a8fb699aa629aa | ABSENT | ABSENT |
| #240 | #234 | sif/tests/Integration/LegacyGroupInvoicePayloadBuilderTest.php | fabf58df697b676ded9de7eb889d77f80de18971 | 57589daeb18f4fe051666571aca69c8c5edef2af | DIFERENT |
| #240 | #234 | sif/tests/Integration/RedsysGroupPaymentFlowTest.php | b7442f6d76b1f8d626f8d66472ad9270ec7b81a4 | ABSENT | ABSENT |
| #240 | #234 | sif/tests/Integration/RedsysGroupPreproductionScriptTest.php | 53289846ac39eb2a6eb136483767be5083c7c7b6 | 39ae4ff4d786d65185fba0fc2ffc6b354e82c145 | DIFERENT |
| #240 | #234 | sif/tests/Unit/GroupPaymentGateTest.php | 92528165edb209739af7e543ecdc7acff8a41617 | 664bc78f8eddc28e947066a24eb7ffa3ebf0da2d | DIFERENT |
| #219 | #645 | .github/workflows/uc007-sif-checks.yml | c88a58a71195ae7ea7af388a9944360d5bb5979a | ABSENT | ABSENT |
| #219 | #645 | codi-drive/intranet-actual/Intranet.php | dbcf4ccc6fec322d0426ce2d862ffc593ec515d2 | 1c264f683a9030c3e9954e0dd69dd6b42aeeef17 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/LegacyInvoiceMutationAuthorization.php | 81608f829b6cb36ff2a1772a760f7b415751c025 | ecaa201f0c55ee776ac048afac13f330ea6d3799 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php | adfc2237f30b1df9739f948750da8d9e5da72638 | 15cd5532ce058a68938c2e80593d5c9a61d9b99d | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/consultaUsuarisFacturaRelacionada.php | 5c41090ff9e521a4e875e9aa41aae667447d8232 | 2f67b8b560409960fe1f4e638c263473956000ba | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php | ff4aa3355764ee0cf74eed5cc8e34ee8139cb968 | 0c3c1d923331409c909684e06d8864a3e57d03c5 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/mostraModalConsultaInformacio_Factures.php | d43c3eda9f30d7e21eb39f5d442228b8c245e9da | 1603e1a49711189a9c34f9f5b1da2b9d3125c3cc | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/mostraModalPrevFactura_Factures.php | 29e003e9ddec839c883d0eb3c586f17e6e7f7ccc | d0900ef359847f28f1ee89a8b41c5cb3e3a7838b | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/mostrarTaulaUsuaris2.php | 4990ec9dd653d9659b7e55e38e4edd48cbd67917 | 8af03f2f1e8a2dc7d3cc145f2d14340daa3914e7 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php | ba2542db1ebd076752f6904203ecbf963ee0bbb0 | c0d6c0d4968b4600a8510b9b27bb59478b9d8df4 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/sifDocument.php | 5b5a5a8bd44edaed42e236d61e56c60b0be5ea57 | a3983004bf86e00b4f7014cd743f31e18dd56568 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/ajax/alumnes/sifFactures.php | 01abd58b0cc1a0ca70d3aaf9cce5ceb5cee5bc83 | 05c0107eedb7b8c42eaf8576321d12f39f7128d4 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/alumnes-factura.php | b1b7833abcebbba966674204393e8741f8b91510 | 46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/alumnes-mostrar-alumne.php | 9cddeb7e9c4661d65c4e8cbc2fc58e9c33419eb7 | 83d6165b3e0fb243e475cbf5663b0dd6cc316e69 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/js/alumnes-factura.js | 5b574d60582cc9b39a46a8d193d9929b00c5e86a | 967395873d063b2b6564c331878c4b9e6a7a02bf | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/js/alumnes-mostrar-alumne-economica-sif.js | 6fc8a2821597342081ed06389cece910ae3964ed | bf3db65d951e4477733a13f21ece7dc29a0b65af | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/js/alumnes-mostrar-alumne-sif.js | ERROR | 17f71f5019737d487d70ff6aa48fc6642b789107 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js | e80d44a409c428e626eee5e18a36c3a7f7d36015 | e2c11a4db8b19b3783ac859a46fabe1ea91dec95 | DIFERENT |
| #219 | #645 | codi-drive/intranet-actual/preflight-uc007-invoice-query.php | cab95eb2e969b246bd4e360a7ee87030c16c0000 | ABSENT | ABSENT |
| #219 | #645 | codi-drive/intranet-actual/uc007-runtime.example.env | abe9101394d9d7f23df19ae66588c0c3811fcdae | ABSENT | ABSENT |
| #219 | #645 | documentacio/05-governanca-operacio/uc-007-consulta-factures-desplegament.md | 82d11846b944e6c9bbe1b50a82cde4f3905b61df | ABSENT | ABSENT |
| #219 | #645 | documentacio/06-fitxes-funcionals/uc-007.md | 3dee7513dca32cd89c64d08ecde26c59d8baa536 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/03-proves-pendents-uc-007-implementacio.md | 841079483d976a0d8f4dd479f76c27c6f5eaad75 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/08-auditoria-tancament-uc-007-2026-10-08.md | ff09647e330a655e6ec911e8aa8d9fafb57a67bc | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/09-evidencia-ci-uc-007-pr219-2026-10-08.md | aa4d753319be0354af967868b1118ad1353af348 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/uc-007-activitats-pagines-actual-final.md | 6dd8ccd6cae924d9fef9d5317f8eb7ca154f9228 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/uc-007-classes-actual-final.md | 5cfda25eb3134bad7d72091ed6726c296006f3e3 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/uc-007-consultar-factura-estat-document.md | 69d75f23531540b20e39f5556fdfa80677e23977 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/uc-007-inventari-codi-php-js-actual-final.md | 3a7b715dd04e80a3fda874172273cebb83ae7799 | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/uc-007-sequencies-actual-final.md | cdeee82266a591f7eb44da1264717f581920761a | ABSENT | ABSENT |
| #219 | #645 | documentacio/07-uml-integrat/uc-007-tracabilitat-estats-2026-10-03.md | c6da8808e8d2c042df60e7e1a7bb11184b8c8b21 | ABSENT | ABSENT |
| #219 | #645 | sif/config/README.md | e17bc0b27a3b2ff0721ad38d63c349032ac4ebbb | 67538e7af6fe4d346d372b0e4e92437ba96d79e8 | DIFERENT |
| #219 | #645 | sif/config/environments/development.runtime-secrets.example.ini | 765a7ac401b9e7a660c08dac6d30a017b18dfafa | 99bf571a4ec13a3319dfb0182d790c6819a4840d | DIFERENT |
| #219 | #645 | sif/config/environments/preproduction.runtime-secrets.example.ini | 4db0a470e702ead3449496aafb4eeb3756bcbd66 | a77bb3cb80bd1d867dc29ab7649b355c26ca4f78 | DIFERENT |
| #219 | #645 | sif/config/environments/production.runtime-secrets.example.ini | f0a304c6130c4551aaad33a2a94d95dc1df9cbb3 | 106445df52dfa7ec07266427e61177f71975d36d | DIFERENT |
| #219 | #645 | sif/config/environments/test.runtime-secrets.example.ini | 8174103f83aa7c023177ebbdcbd2572398034b7c | 70fdc70d2398cb0861306de08b6042de442623eb | DIFERENT |
| #219 | #645 | sif/config/sif.php | 93e1232ab20d72d9818387b40f44eddc473eab78 | e2991538d9ab2d7db1ac80d0ce22eb4ce36fcb22 | DIFERENT |
| #219 | #645 | sif/public/api/documents/download.php | 9d6042bf6f6233b8feae38b5126e2965515b8f29 | 584c22ab6313b677feb7061a9becbbfc7903d2c7 | DIFERENT |
| #219 | #645 | sif/public/api/factures/query.php | 87207710c3c956633bb011b28359edc0f53d48b3 | 79d590f4ead2f0105e973d3e38b0e92744a2fe30 | DIFERENT |
| #219 | #645 | sif/scripts/cleanup-internal-api-requests.php | 817824140b7e23dc83c9c5a557590af09c47c82e | ABSENT | ABSENT |
| #219 | #645 | sif/scripts/preflight-invoice-query.php | 46aacbff6d6db60a1e55dcf83942c28a26223595 | ABSENT | ABSENT |
| #219 | #645 | sif/src/Repository/DocumentRepository.php | 694b16603827299b90fb380cd1c7e0d4999fcaac | c16b28fd85c56951eb2358056ba12d0fe7a6e446 | DIFERENT |
| #219 | #645 | sif/src/Repository/InvoiceReadRepository.php | b2a6c422fddb6eb4864be9583431a31069dd00f8 | b2a6c422fddb6eb4864be9583431a31069dd00f8 | IDÈNTIC |
| #219 | #645 | sif/src/Service/InternalInvoiceScopeResolver.php | 62fe7c967c8fc84c7162066617e98bb84918d90e | 9b684ed9da47c893265ac65fc1ebaf107f480f27 | DIFERENT |
| #219 | #645 | sif/src/Service/InvoiceDocumentAccessService.php | 11ba39e46dcff00bf78343e306118a0765e4fbc6 | c8a81f2afa767af7e929b62eacb5a3687337d76a | DIFERENT |
| #219 | #645 | sif/src/Service/InvoiceQueryService.php | 8a6e4e18a8424a460eca9b5f9bc0d48e86135b0b | 8a6e4e18a8424a460eca9b5f9bc0d48e86135b0b | IDÈNTIC |
| #219 | #645 | sif/src/Service/PrivateDocumentStore.php | e63dc9b99e47132b35905ef5a51bb93eb1bac6f5 | f0cd570e0626347bd39dd8085846a864b4ab24f9 | DIFERENT |
| #219 | #645 | sif/tests/Integration/DocumentsAndIncidentsTest.php | acb8059174e9074ef9f28744a1e1d3285641e12a | 54c60161280e546f53131738a325aa9129add7aa | DIFERENT |
| #219 | #645 | sif/tests/Integration/InternalApiReplayRetentionScriptTest.php | df748092d3f4e1164a31b866f8850d90cff3d556 | ABSENT | ABSENT |
| #219 | #645 | sif/tests/Integration/InvoiceDocumentAccessServiceTest.php | 7916e364786e0205e1b4b55e486f055dd0756e60 | e2d49d5b6f7d115bd25a71530b58b4cea3b05144 | DIFERENT |
| #219 | #645 | sif/tests/Integration/InvoiceQueryHttpBoundaryTest.php | 681d1d3fe647f134af19c14e9468968b772c39cb | ABSENT | ABSENT |
| #219 | #645 | sif/tests/Integration/InvoiceQueryIntranetPreflightScriptTest.php | ae4fc8d3d89314fa5752db8e2763b625a567070d | ABSENT | ABSENT |
| #219 | #645 | sif/tests/Integration/InvoiceQueryPreflightScriptTest.php | 9f0a5bcaab6cd5e09a335673651dc0c561b68714 | ABSENT | ABSENT |
| #219 | #645 | sif/tests/Integration/InvoiceQueryServiceTest.php | 51fd1f448c06be9bad966ee930dd3966c532b291 | fd75719dcde098c06936e573f8e9010d89247c85 | DIFERENT |
| #219 | #645 | sif/tests/Integration/LegacyInvoiceMutationGuardTest.php | 52f41370df21f182c2093ead92503a137ecc6a17 | ABSENT | ABSENT |
| #219 | #645 | sif/tests/Integration/StudentEconomicMostrarAlumneBoundaryTest.php | 3c4af2123bc13860e12cd9d67b804069450c5725 | 6bfba61442a284e5aad7f1d02173d54873256ef9 | DIFERENT |
| #219 | #645 | sif/tests/Integration/Uc007IntranetBoundaryTest.php | 4110c0ced63cbf4c76b09495278ec992866918bf | 85f1fd75aae07a6fa13714bef3dd8e03ea473aac | DIFERENT |
| #219 | #645 | sif/tests/Unit/InternalInvoiceScopeResolverTest.php | 879aece6581b21d3a85f2a9f63e293df89d88587 | a75769682d9985a0d8062bd1a57115a5e4e297ac | DIFERENT |
| #219 | #645 | sif/tests/run-tests.php | 2009835add72e100ec8155e5ce4c25df17a0495a | bd7e5d07fd1e1e10bd5d54e0aa6df769dedf4fbf | DIFERENT |

## Core manual/reclamació contra main

| Font | Ruta | Blob font | Blob main | Estat |
|---|---|---|---|---|
| #170 | sif/public/api/payments/manual-transfer.php | a0bae4289eef6e22b43c848012487433468da21e | ABSENT | ABSENT |
| #170 | sif/src/Service/GeneratedInvoiceLegacyPaymentSyncService.php | b3d8933d973d788c79b217879e5881489f9bf5a9 | ABSENT | ABSENT |
| #170 | sif/src/Service/ManualPaymentPayloadBuilder.php | cb5f42399c8b2c27dd44cbd10a2171f49964a726 | f206d1c5bdccbf5755d4f365d7153efffef2d594 | DIFERENT |
| #170 | sif/src/Service/ManualPaymentService.php | 3225654245a38d4d2de27df4dd27e65e112d8e05 | 361c45076ea80342b94e284cfd5c642227279aaa | DIFERENT |
| #170 | sif/src/Service/ManualTransferCommandService.php | 6b31acb396fd0914ea9f0d9166357a4c613e2463 | ABSENT | ABSENT |
| #170 | sif/src/Service/ManualTransferLegacyProjectionService.php | 8719fa900bfaa688fe847137a0caca751190107c | ABSENT | ABSENT |
| #170 | sif/src/Service/ManualTransferNotificationService.php | 1c0dcf3b85bf5b482d96bdc5e956ea24d00d90be | ABSENT | ABSENT |
| #170 | sif/src/Service/PaymentActionGateway.php | d473b4ff041e3b50b679406cb641945045faeba2 | 1c3495d4e86a15963a8183597b8bc80c2a467987 | DIFERENT |
| #174 | sif/public/api/claim-payments/register.php | 5a549231e260671aad55f02aaefa7f2ba943bd20 | 3d42ae50809748db90e6629eac8a602bff75f355 | DIFERENT |
| #174 | sif/src/Repository/ClaimPaymentInvoiceLinkRepository.php | 2fa3d6fc3c2df31637a4bd44fd68ff90c98498c0 | d9f8d50a307c799fb3fdf43cdf248ce1d29bb1ec | DIFERENT |
| #174 | sif/src/Repository/PaymentRepository.php | 1bb96c31addfe7562e7051e0a2fdfaa06804bdb7 | 4071b452edd61bfe9c9f59756daf01061ef8c104 | DIFERENT |
| #174 | sif/src/Service/ClaimPaymentBalanceGuard.php | 436b96d40c7e43bd4ea29f88df68aa9b05c5eb62 | ec212207ca20bee54b4bb9b38d1c158b3aba8b95 | DIFERENT |
| #174 | sif/src/Service/ClaimPaymentLegacySyncService.php | e43fee096e19de53bd13eca04b3f630f57beed89 | c85edfef9787656bd17e6d2106820364164a3466 | DIFERENT |
| #174 | sif/src/Service/ClaimPaymentPayloadBuilder.php | 44a5e4b010858a7515b31df5313081e2869773a5 | fe585e70f6b60cb7588853c1bd243a95c4c90e98 | DIFERENT |


## Execució confirmada

#147/#210/#240/#219/#170/#174 tancades administrativament amb branques, heads i 235 rutes preservades; issues #714/#715/#716/#717 oberts i enllaçats abans del tancament. #234 reorientada a main amb head e35b744c61de68388b371ee58fc226981bc29463 exactament igual al del tall anterior; no rebase ni canvi de codi. #645/#386/#393 continuen obertes amb enllaç als subfluxos pendents.

Verificació final per l'endpoint REST paginat de pulls obertes, no només índex de cerca: 53 PR obertes i cap de les sis fonts encara oberta. Total acumulat executat per l'auditoria: 22 tancaments, 12 de recuperació/consolidació contrastada i 10 arxius administratius amb feina funcional encara pendent. No es donen les UC per acabades.
