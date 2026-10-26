# UC-090 · Verificació nativa de cobertura persistent i fraccions

**Data:** 26/10/2026. **Codi:** candidat de PR #1295 sobre el pare `1b65ebd5fcb733efc6e82b8a1b8fcb7c5e7801a1`, amb main revisat `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Els blobs de fonts/tests de sota identifiquen exactament els bytes executats.

## Resultat executat

- PHP 8.3.6 CLI natiu, amb PDO; execució UTC `2026-10-26T07:48:34.747596+00:00`.
- **22/22 scripts PASS; 711 afirmacions PASS / 0 FAIL.**
- **41/41 lints PHP PASS; zero warnings, deprecations o stderr.**
- Hash de cada font/test comprovat abans i després: cap canvi durant l’execució.
- Les quatre dependències reutilitzades de main coincideixen byte a byte amb GitHub abans i després de la prova final.
- Baseline inicial separat: 21 scripts, 578 PASS i 39 lints. No s’atribueixen aquests resultats al nou codi.

El primer contrast local havia detectat un LF final extra en tres dependències materialitzades. S’ha eliminat només aquell LF i s’ha repetit l’execució amb els bytes exactes de GitHub. Les dependències no formen part del delta publicat.

## Abast i límits

Les classes PHP de la UC s’executen realment. PDO és simulat, i la font externa de concessió comercial del test és sintètica. El nou runner carrega el journal, lector d’aprovació, cobertura, lector WEB, scope global i repositori de locks reals; no substitueix el collector per una funció de retorn prefixat. S’ha materialitzat el subarbre necessari, no un checkout complet ni totes les suites del repositori.

Provat: cobertura multipagament/multifactura, rectificacions, provenance, reversió transversal, crèdit consumit fora de la matrícula, compensació amb PROVIDER_REF sense lot, àncora aliena, hash/timestamp alterats, canvi de tipus PDO, replay sense refresc, errors de persistència, límits i ordre WEB→locks SIF→CHARGE. El lector de pagador prova la segona fracció i consumeix el resolver canònic PACK/GRUP.

No executat: MySQL real, DDL, concurrència física, HTTP/ACL/HMAC/CSRF, Redsys, AEAT, banc, SMTP, FTP, DEV/E2E o desplegament. No és un certificat d’implementació completa de la UC ni un GO de merge.

## Resultat per runner

| Runner (`sif/tests/Unit/`) | Afirmacions PASS |
|---|---:|
| `LateDiscountChoiceJournalFakePdoTest.php` | 28 |
| `LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php` | 73 |
| `LateDiscountCustomerChoicePolicyPureTest.php` | 18 |
| `LateDiscountFundBridgePureTest.php` | 23 |
| `LateDiscountFundLineageReaderFakePdoTest.php` | 35 |
| `LateDiscountLineDeltaPreviewPureTest.php` | 21 |
| `LateDiscountPayerConsentProofPolicyPureTest.php` | 14 |
| `LateDiscountPayerGroupBindingPureTest.php` | 24 |
| `LateDiscountPaymentGroupBindingPureTest.php` | 23 |
| `LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php` | 11 |
| `LateDiscountPaymentScopeReaderFakePdoTest.php` | 40 |
| `LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php` | 45 |
| `LateDiscountPostpaymentApprovalJournalFakePdoTest.php` | 51 |
| `LateDiscountPostpaymentCoverageJournalFakePdoTest.php` | 87 |
| `LateDiscountPostpaymentGroupBindingPureTest.php` | 40 |
| `LateDiscountPostpaymentLedgerCoveragePureTest.php` | 38 |
| `LateDiscountPrepaymentLinkPolicyPureTest.php` | 12 |
| `LateDiscountSettlementPreviewPureTest.php` | 26 |
| `LateDiscountSifLedgerEvidenceReaderFakePdoTest.php` | 37 |
| `LateDiscountUseCasePlannerPureTest.php` | 10 |
| `LateDiscountWebEnrollmentEvidenceReaderFakePdoTest.php` | 32 |
| `LateDiscountWebSifEvidenceBridgePureTest.php` | 23 |

## Dependències reutilitzades sense modificar

| Fitxer | Blob Git verificat |
|---|---|
| `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` | `f32d4647c90c19405ee48b23640cee689ec396ff` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Service/SharedDeclaredPayerIdentityPolicy.php` | `71b7911a35bf635b8b03d676f45483da67efb0fe` |
| `sif/src/Service/SharedReceiptCheckoutPayerResolver.php` | `32032a61663ae165bd8463f92e7ceb379245528c` |

## Blobs de fonts i proves executats

| Fitxer | Blob Git |
|---|---|
| `sif/src/Service/LateDiscountChoiceJournal.php` | `757beb0b21fd84396c0bebd993858dc5010a9430` |
| `sif/src/Service/LateDiscountCommercialPayerEvidenceReader.php` | `201c599963764a594b199e29e5a334ed90f4558f` |
| `sif/src/Service/LateDiscountCustomerChoicePolicy.php` | `294a38d03b63ce69877374e87eb8877b80f41a35` |
| `sif/src/Service/LateDiscountFundLineageReader.php` | `5cc0014bba238acbea5051774293cb8bb872d41b` |
| `sif/src/Service/LateDiscountLineDeltaPreview.php` | `12a798f87844277bba31bf39495b0bf177b8e8e8` |
| `sif/src/Service/LateDiscountPayerConsentProofPolicy.php` | `9a0767b10017ea7906fea09b74831175ab2f66e7` |
| `sif/src/Service/LateDiscountPaymentGroupBinding.php` | `ae2eae45642fd777240ad4164473a5a994cf1790` |
| `sif/src/Service/LateDiscountPaymentGroupEvidenceService.php` | `df683040037b729c4d56b2ca8aa182947ce608ca` |
| `sif/src/Service/LateDiscountPaymentScopeReader.php` | `aeb5340fc2057dfb6241a13c00908eb77ba56608` |
| `sif/src/Service/LateDiscountPostpaymentApprovalEvidenceReader.php` | `afdd9c5a27ab2094894f9807d3839efc4b1401c5` |
| `sif/src/Service/LateDiscountPostpaymentApprovalJournal.php` | `c8ea314220e7d9a5a96ed53df76f3d8dd60b5f6a` |
| `sif/src/Service/LateDiscountPostpaymentCoverageJournal.php` | `983b08d8d203acd0f186b8a684c24534cc271248` |
| `sif/src/Service/LateDiscountPostpaymentGroupEvidenceService.php` | `fa0fdc4d1daca56091ce897198b9cb5f8ecfa119` |
| `sif/src/Service/LateDiscountPrepaymentLinkPolicy.php` | `d772d19c591591ac92bb19b0fc06574fe6788b59` |
| `sif/src/Service/LateDiscountSettlementPreview.php` | `c3a12ee9398a6da297fbae0880285a5fc766ed14` |
| `sif/src/Service/LateDiscountSifLedgerEvidenceReader.php` | `db695d6add9ee87e048ea56e1cecac8e06995862` |
| `sif/src/Service/LateDiscountUseCasePlanner.php` | `abdcf7b3bd79037316cdef1463e8bde406b31729` |
| `sif/src/Service/LateDiscountWebEnrollmentEvidenceReader.php` | `256473004c4b6524e6ea8b1fa6e6c7242a8be0a1` |
| `sif/src/Service/LateDiscountWebSifEvidenceBridge.php` | `3aabc14ce6d467f63f430873f0f0cfae262d3dee` |
| `sif/tests/Unit/LateDiscountChoiceJournalFakePdoTest.php` | `2a3e497e1f0b0ad83b6c68d83c22067ae5d61fb2` |
| `sif/tests/Unit/LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php` | `174f24058d9be0848e5be1402037418ed6f03052` |
| `sif/tests/Unit/LateDiscountCustomerChoicePolicyPureTest.php` | `c23ea38d5c33235ce7dcb97c8e72313041e06470` |
| `sif/tests/Unit/LateDiscountFundBridgePureTest.php` | `fc380290cae421a53489b9d08192549fb7ee3e2f` |
| `sif/tests/Unit/LateDiscountFundLineageReaderFakePdoTest.php` | `ffa398f30ae59bdd729fcc46565e6f99639b9f99` |
| `sif/tests/Unit/LateDiscountLineDeltaPreviewPureTest.php` | `2ae8cea7e6b2150d2514878e3ef2c9531e47c5d3` |
| `sif/tests/Unit/LateDiscountPayerConsentProofPolicyPureTest.php` | `e3ba2ef09db165d9684ea110f4092006d0a421ed` |
| `sif/tests/Unit/LateDiscountPayerGroupBindingPureTest.php` | `00cff7ed29a2fd5ffaaa356b8be000ba0e7f024e` |
| `sif/tests/Unit/LateDiscountPaymentGroupBindingPureTest.php` | `74b25362928bb21c56a7eda114de46b17314ef57` |
| `sif/tests/Unit/LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php` | `888d4bf5fafdc0e41c9511eb7ef6111be9ec94db` |
| `sif/tests/Unit/LateDiscountPaymentScopeReaderFakePdoTest.php` | `6e2ecb52017a403e11bc31f15c2e8923de8f779c` |
| `sif/tests/Unit/LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php` | `8dd44d6a45f775beed7035227a053b7bc8ffff07` |
| `sif/tests/Unit/LateDiscountPostpaymentApprovalJournalFakePdoTest.php` | `2092622f81be228221939bc590ad4db4757b5081` |
| `sif/tests/Unit/LateDiscountPostpaymentCoverageJournalFakePdoTest.php` | `c0777ddfc8fc5ca6459df450e32c08ff0ed6ad7d` |
| `sif/tests/Unit/LateDiscountPostpaymentGroupBindingPureTest.php` | `d938aa395845c48d841895a5f66518fa66a636b1` |
| `sif/tests/Unit/LateDiscountPostpaymentLedgerCoveragePureTest.php` | `6a2102edfb52deefb6bbf7203863305bec3c3c5f` |
| `sif/tests/Unit/LateDiscountPrepaymentLinkPolicyPureTest.php` | `ad4471e30a4365bc4945d553f9dbb9b9275b21f7` |
| `sif/tests/Unit/LateDiscountSettlementPreviewPureTest.php` | `f533f6fe1764e12aa9474b50c380afcd0597f037` |
| `sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php` | `0e04b055c064b144ab444b8bbecd82cc878532e4` |
| `sif/tests/Unit/LateDiscountUseCasePlannerPureTest.php` | `c3c18c17561ceeac0120e4ab5939ade1712b040d` |
| `sif/tests/Unit/LateDiscountWebEnrollmentEvidenceReaderFakePdoTest.php` | `ab50b1ff7c107655694995413dd71f8ba8de622c` |
| `sif/tests/Unit/LateDiscountWebSifEvidenceBridgePureTest.php` | `c5ca4d2d4ff35d38167734675f8f82fa248318bb` |

## Reproducció local

Executar cada runner en un procés PHP separat amb PDO habilitat. No carregar tots els tests en un sol procés, perquè diversos dobles de PDO tenen noms globals. Exemple per al recorregut nou:

```bash
php sif/tests/Unit/LateDiscountPostpaymentCoverageJournalFakePdoTest.php
php sif/tests/Unit/LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php
```

[JSON amb resultats, stdout/stderr i manifest de hashes](2026-10-26-cobertura-persistent-i-fraccions.json). [Dossier d’implementació i mancances restants](../../04-casos-us/UC-090/11-expedient-multipagament-i-origen-pagador-2026-10-26.md).
