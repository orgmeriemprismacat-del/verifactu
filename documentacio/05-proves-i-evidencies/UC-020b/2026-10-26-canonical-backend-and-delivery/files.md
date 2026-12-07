# Fitxers corregits en aquesta continuació

Codi qualificat: `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`. Baseline anterior: `e83617f55d7c16843ea2789dd9538d6fe27e23e5`. Els SHA són blobs Git complets; el JSON conserva també el blob anterior i el de main. Cada identificador de prova apunta al log adjacent. IMPLEMENTAT/PROVAT només en desenvolupament; cap verificació de hosting o desplegament.

| Fitxer | Blob candidat | Prova | Estat |
|---|---|---|---|
| sif/config/pay-domain-deployment.json | `905f481c0dda635b7d17017499c62dcdfc4a3c69` | UC116-12, MANIFEST | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/config/uc020b-projection-hooks.example.php | `57ce8ce21cbe7ebd25529c2492a93634be8eec67` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/scripts/inspect-uc020b-legacy-projections.php | `1a56022882fb5d57dbad95eedd77b164808a8943` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/scripts/process-discount-evidence-notices.php | `4fa2bdc35fcaf03d390e35029291fa80382f86e6` | DOC-46, UC116-12, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Repository/EnrollmentFundMovementRepository.php | `fd2f10eff0b31d40d3b7134a25638685f3c35514` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Repository/InvoiceRepository.php | `a88943b9ffc0cbd54ead7edac2a904b9530f4558` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Repository/PaymentRepository.php | `81db57f2d41bb686f53be424ef4abf3a90041396` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Repository/RedsysPaymentIntentRepository.php | `3c4c304dd41623c7cb218878920d3139f25f5a33` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/DiscountEvidenceCommercialProjectionPolicy.php | `b4bcbd7b51d98f89b33b199c18a6c35e403fde87` | UC116-12, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/DiscountEvidenceDenialAcceptancePolicy.php | `2df0cbda3a464d657709f37f07b4857c67313216` | EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/DiscountEvidenceEnrollmentPolicy.php | `779c73542f2cb6b12daa132b08a3af12e9507e40` | EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/DiscountEvidenceNoticeContent.php | `1cd00842670220ee86f5cac8a7a6bca96a98ece0` | DOC-46, UC116-12, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/DiscountEvidenceNoticeDeliverySource.php | `f5cef59c108e00b72ca5b849fbdb0850178fda4b` | DOC-46, UC116-12, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/EnrollmentFundTransferService.php | `61dc80d6c0f055235658a4e813d395c3a67b19fe` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/InvoiceService.php | `345e8faa8eb4f05c80fe996ae5837c1fab4beb9e` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/ManualFirstFractionCanonicalIssuer.php | `bf9c28274ba86a8f6aeba2cc9f07915b1169087f` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/PaymentService.php | `3a0e6d6262c973e5d3d60b735245f1e1a51235ed` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/RedsysCoursePaymentIntentService.php | `c7524576b5b98d2c6129fc90f3012d29ac8a21bb` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/RedsysPaymentIntentService.php | `10bfda86e28a84d7f87d4751190db840b4f27985` | DOC-46, INTEGRATION-16, EXTRA-7, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountApprovedAmountBinder.php | `80e3283c76e42c4d7c672e42b1591b874fb1e878` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountCheckoutProvenanceReader.php | `444e1352a1565351222245142cd818b85844d181` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountEconomicEffectGuard.php | `66d6daac545e9e48638bb2a79add6a53acd6a1fa` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountLegacyStateInspector.php | `125daacd0cb669af1bb9a5377155fcd136605b9f` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountNeutralNotificationOutboxService.php | `93641f9bbfd7628f1263c070c1b078a0d53bb125` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountNoticeDeliverySource.php | `2eead7bcd9b0f0fe7a75cedf6c803028d6d15bf9` | DOC-46, UC116-12, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountPaymentFence.php | `84ecccea1a47642901ee7a0e0e11406483b22c79` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountProjectionBackend.php | `fc6144ae2d8b4151613dc163a1d99cd1a863d4c1` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountProjectionFinalizer.php | `9461522c38fcb837c4202849d273a2cae5f70331` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountProjectionJournal.php | `4decca0ed5170510433dc683dd0d968fe153c2a3` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountProjectionPreflight.php | `743164ce4f4754fbe05c1968cfa10e484954ca6c` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/SensitiveDiscountWebProjectionWriter.php | `579aebb8f669f794f2bfee2fa10684c6a286e50e` | DOC-46, PHP-LINT | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/src/Service/Uc116ReleaseManifestGuard.php | `e9b5518f5ba22244b5574999c6d15584331d2c19` | UC116-12, PHP-LINT, MANIFEST | IMPLEMENTED_AND_PASSED_OFFLINE |
| sif/tests/Support/Uc020bProjectionFlowPdo.php | `7a4ecba6991afbc62b16a4e7275a9f11e7158c8d` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-approved-amount-fakepdo.php | `5a585231a024254bd3d4538594344df1ef703c41` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-canonical-backend-fakepdo.php | `87edf7d04c8e025ee522ce1fff777cf45fecee89` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-economic-effects-offline.php | `fb529a7f439c0225530452b7db98c68a19ce1b1d` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-legacy-inspector-pure.php | `1145edc6a59ba36a175e35ed605541e9517b3669` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-offline-suite.php | `64c2fb907ef1bf390d51b7c534c347e0e303b184` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-projection-finalizer-fakepdo.php | `84d236eb5e69322a853d1cb3ab022900d251ab08` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-projection-journal-fakepdo.php | `de84f97a33505a048d7081c4177ee766a9ae6e43` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php | `99274204593a52167765afded7ae7d78c3d87c16` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-projection-route-config-offline.php | `41f701a4e3270a29478e4ad81576e7a0d5df36a8` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc020b-web-projection-writer-fakepdo.php | `227534831c50278e1e9e46f42af04c536c68f899` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc112-specialized-bank-reuse-no-db.php | `d8c7c4a541eb4bfd9388ed93599d81d68047e2df` | EXTRA-7, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc116-commercial-projection-policy-pure.php | `758b8b57a0ba626704e52d1d0cc2e13684c6d3e1` | UC116-12, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc116-denial-acceptance-pure.php | `2b692c9b18e739c88ade88e64c0e5585c66c8d00` | EXTRA-7, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc116-enrollment-policy-pure.php | `734df11f3f16bf0c707e9142642a1b15c95f6e18` | EXTRA-7, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc116-notice-delivery-source-fakepdo.php | `7a9de510fc6fbeea91ca35233ffb13c7040c6fcc` | DOC-46, PHP-LINT | EXECUTED_NATIVE_OFFLINE |
| sif/tests/run-uc116-release-manifest-guard-pure.php | `2e6a4b2e8bf0fdbbccf7dbf628fb489469dbf16c` | UC116-12, PHP-LINT, MANIFEST | EXECUTED_NATIVE_OFFLINE |
