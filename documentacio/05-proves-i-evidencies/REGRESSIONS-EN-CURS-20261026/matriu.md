# Matriu de revisió dels 270 casos inicials

Cada cas té log, fitxer, línia, UC relacionada, prioritat, referència i acció a [review.json](review.json). Les UC indiquen el front de revisió relacionat, no un owner personal ni una auditoria funcional acabada. P1: integritat econòmica/fiscal abans d’integrar; P2: proves/contractes/infra; P3: front aparcat.

| Front | Casos inicials | Resolts | Pendents | Entorn | UC relacionades | Referències |
| --- | ---: | ---: | ---: | ---: | --- | --- |
| entorn-cli | 13 | 1 | 12 | 0 | UC-010, UC-011, UC-007, UC-008, UC-014, UC-015 | [#814](https://github.com/orgmeriemprismacat-del/verifactu/pull/814), [#873](https://github.com/orgmeriemprismacat-del/verifactu/pull/873), [#1336](https://github.com/orgmeriemprismacat-del/verifactu/pull/1336), [#1311](https://github.com/orgmeriemprismacat-del/verifactu/pull/1311) |
| runtime-secrets | 1 | 1 | 0 | 0 | UC-101 | Codi canònic de main |
| cobrament-i-fraccions | 22 | 0 | 22 | 0 | UC-002, UC-023, UC-047, UC-058 | [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), [#1235](https://github.com/orgmeriemprismacat-del/verifactu/pull/1235), [#1228](https://github.com/orgmeriemprismacat-del/verifactu/pull/1228) |
| reclamacions | 11 | 0 | 11 | 0 | UC-012, UC-024 | [#865](https://github.com/orgmeriemprismacat-del/verifactu/pull/865) |
| canvi-curs | 45 | 0 | 45 | 0 | UC-013, UC-006, UC-071 | [#826](https://github.com/orgmeriemprismacat-del/verifactu/issues/826), [#927](https://github.com/orgmeriemprismacat-del/verifactu/pull/927) |
| baixa-i-refund | 2 | 0 | 2 | 0 | UC-006, UC-074 | [#826](https://github.com/orgmeriemprismacat-del/verifactu/issues/826), [#1316](https://github.com/orgmeriemprismacat-del/verifactu/pull/1316) |
| correccio-fiscal | 43 | 0 | 43 | 0 | UC-005, UC-074, UC-075, UC-076 | [#1316](https://github.com/orgmeriemprismacat-del/verifactu/pull/1316), [#1296](https://github.com/orgmeriemprismacat-del/verifactu/pull/1296), [#1333](https://github.com/orgmeriemprismacat-del/verifactu/pull/1333), [#880](https://github.com/orgmeriemprismacat-del/verifactu/pull/880) |
| regal-aparcat | 19 | 0 | 19 | 0 | UC-017, UC-018, UC-069 | [#837](https://github.com/orgmeriemprismacat-del/verifactu/pull/837) |
| incidencies | 6 | 1 | 5 | 0 | UC-008, UC-081 | [#1336](https://github.com/orgmeriemprismacat-del/verifactu/pull/1336) |
| factura-abans-cobrament | 1 | 0 | 1 | 0 | UC-004, UC-069 | [#1143](https://github.com/orgmeriemprismacat-del/verifactu/pull/1143) |
| grup | 18 | 2 | 16 | 0 | UC-016, UC-069, UC-088 | [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), [#1334](https://github.com/orgmeriemprismacat-del/verifactu/pull/1334), [#1312](https://github.com/orgmeriemprismacat-del/verifactu/pull/1312) |
| pack | 20 | 0 | 20 | 0 | UC-015, UC-069 | [#1311](https://github.com/orgmeriemprismacat-del/verifactu/pull/1311), [#1286](https://github.com/orgmeriemprismacat-del/verifactu/pull/1286), [#1330](https://github.com/orgmeriemprismacat-del/verifactu/pull/1330) |
| curs-callback | 10 | 0 | 10 | 0 | UC-014, UC-063, UC-112, UC-069 | [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096) |
| model-usoc-cobrament | 2 | 0 | 2 | 0 | UC-019, UC-014 | [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317), [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096) |
| rebuts-compartits | 7 | 0 | 7 | 0 | UC-015, UC-016, UC-023 | [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), [#1311](https://github.com/orgmeriemprismacat-del/verifactu/pull/1311), [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) |
| evidencia-redsys | 4 | 0 | 4 | 0 | UC-025, UC-063 | [#916](https://github.com/orgmeriemprismacat-del/verifactu/pull/916), [#927](https://github.com/orgmeriemprismacat-del/verifactu/pull/927) |
| usoc-emissio | 14 | 0 | 14 | 0 | UC-013, UC-019, UC-069 | [#826](https://github.com/orgmeriemprismacat-del/verifactu/issues/826), [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317) |
| descomptes-legacy | 2 | 0 | 2 | 0 | UC-019, UC-020, UC-116 | [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317) |
| secretaria-usoc | 14 | 14 | 0 | 0 | UC-019 | [#1004](https://github.com/orgmeriemprismacat-del/verifactu/pull/1004), [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317) |
| promocio-novell | 2 | 0 | 2 | 0 | UC-111, UC-020, UC-069 | [#1109](https://github.com/orgmeriemprismacat-del/verifactu/pull/1109), [#1046](https://github.com/orgmeriemprismacat-del/verifactu/pull/1046) |
| governanca-versio | 4 | 1 | 2 | 1 | UC-010, UC-011 | [#873](https://github.com/orgmeriemprismacat-del/verifactu/pull/873), [#814](https://github.com/orgmeriemprismacat-del/verifactu/pull/814) |
| matricula-persistent | 7 | 7 | 0 | 0 | UC-106 | [#933](https://github.com/orgmeriemprismacat-del/verifactu/pull/933) |
| revocacio-enllac | 3 | 3 | 0 | 0 | UC-112, UC-016 | [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) |

## entorn-cli · P2

Configuració TEST heretada en canviar només SIF_ENV. La frontera de credencials pot rebutjar abans del guard CLI esperat. Preparar un escenari de configuració coherent i provar separadament denegació de configuració i denegació operativa; no relaxar la política de BD.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [MigrationInfrastructureTest.php](../../../sif/tests/Database/MigrationInfrastructureTest.php) | 2 | PENDENT: 2 |
| [FiscalRecordCliTest.php](../../../sif/tests/Integration/FiscalRecordCliTest.php) | 1 | PENDENT: 1 |
| [GoNoGoPreproductionScriptTest.php](../../../sif/tests/Integration/GoNoGoPreproductionScriptTest.php) | 1 | PENDENT: 1 |
| [IncidentPanelE2eScriptTest.php](../../../sif/tests/Integration/IncidentPanelE2eScriptTest.php) | 2 | PENDENT: 2 |
| [IncidentPanelManagerE2ePreparationScriptTest.php](../../../sif/tests/Integration/IncidentPanelManagerE2ePreparationScriptTest.php) | 1 | PENDENT: 1 |
| [IncidentPanelPreproductionVerificationScriptTest.php](../../../sif/tests/Integration/IncidentPanelPreproductionVerificationScriptTest.php) | 1 | PENDENT: 1 |
| [InvoiceQueryScriptTest.php](../../../sif/tests/Integration/InvoiceQueryScriptTest.php) | 1 | PENDENT: 1 |
| [ReadinessExecutionTest.php](../../../sif/tests/Integration/ReadinessExecutionTest.php) | 1 | PENDENT: 1 |
| [RedsysCoursePreproductionBoundaryTest.php](../../../sif/tests/Integration/RedsysCoursePreproductionBoundaryTest.php) | 1 | PENDENT: 1 |
| [RedsysPackPreproductionBoundaryTest.php](../../../sif/tests/Integration/RedsysPackPreproductionBoundaryTest.php) | 2 | PENDENT: 1, RESOLT: 1 |

## runtime-secrets · P2

Fixture de secrets privat complet per a DEV, amb contrasenya sintètica i lectors opcionals buits; les credencials TEST heretades no han de barrejar-se amb DEV.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [RuntimeSecretsConfigTest.php](../../../sif/tests/Unit/RuntimeSecretsConfigTest.php) | 1 | RESOLT: 1 |

## cobrament-i-fraccions · P1

Contrastar el rebut original, canal/mètode, assignacions fiscals i provider_ref amb la candidata conjunta. No convertir una col·lisió idempotent en un cobrament nou ni substituir confirmació fiscal per dades del navegador.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [BankReceiptPaymentServiceTest.php](../../../sif/tests/Integration/BankReceiptPaymentServiceTest.php) | 3 | PENDENT: 3 |
| [CreditBalanceServiceTest.php](../../../sif/tests/Integration/CreditBalanceServiceTest.php) | 1 | PENDENT: 1 |
| [ManualInstallmentIntranetContractTest.php](../../../sif/tests/Integration/ManualInstallmentIntranetContractTest.php) | 1 | PENDENT: 1 |
| [ManualInstallmentPaymentServiceTest.php](../../../sif/tests/Integration/ManualInstallmentPaymentServiceTest.php) | 2 | PENDENT: 2 |
| [ReviewedCourseReceiptSettlementTest.php](../../../sif/tests/Integration/ReviewedCourseReceiptSettlementTest.php) | 13 | PENDENT: 13 |
| [Uc002LegacyPaymentBoundaryTest.php](../../../sif/tests/Integration/Uc002LegacyPaymentBoundaryTest.php) | 1 | PENDENT: 1 |
| [Uc002ReconciledReceiptSavepointTest.php](../../../sif/tests/Integration/Uc002ReconciledReceiptSavepointTest.php) | 1 | PENDENT: 1 |

## reclamacions · P2

Contractes d’API i ponts Intranet legacy encara divergents/absents. Reconciliar els noms, flags i rutes amb el front de reclamacions; no restaurar escriptures legacy perquè coincideixi una cerca de text.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [ClaimPaymentInternalApiContractTest.php](../../../sif/tests/Integration/ClaimPaymentInternalApiContractTest.php) | 1 | PENDENT: 1 |
| [ClaimPaymentLegacyBoundaryTest.php](../../../sif/tests/Integration/ClaimPaymentLegacyBoundaryTest.php) | 9 | PENDENT: 9 |
| [DebtClaimInternalApiContractTest.php](../../../sif/tests/Integration/DebtClaimInternalApiContractTest.php) | 1 | PENDENT: 1 |

## canvi-curs · P1

Wiring i deltes compartits explícitament pendents a issue #826: falten mètodes i paths USOC. Els fixtures de fons usen canal TEST no admès. Separar fixture invàlid de funcionalitat absent i reconciliar al front de canvi de curs, preservant diners i checkpoints.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [CourseChangeCommandServiceTest.php](../../../sif/tests/Integration/CourseChangeCommandServiceTest.php) | 9 | PENDENT: 9 |
| [LegacyPrismaStudentCourseChangeBoundaryTest.php](../../../sif/tests/Integration/LegacyPrismaStudentCourseChangeBoundaryTest.php) | 1 | PENDENT: 1 |
| [LegacyUsocCourseChangePricingResolverTest.php](../../../sif/tests/Integration/LegacyUsocCourseChangePricingResolverTest.php) | 1 | PENDENT: 1 |
| [UsocCourseChangeContractTest.php](../../../sif/tests/Integration/UsocCourseChangeContractTest.php) | 6 | PENDENT: 6 |
| [UsocCourseChangeDestinationBindingServiceTest.php](../../../sif/tests/Integration/UsocCourseChangeDestinationBindingServiceTest.php) | 6 | PENDENT: 6 |
| [UsocCourseChangeExecutionPreparationServiceTest.php](../../../sif/tests/Integration/UsocCourseChangeExecutionPreparationServiceTest.php) | 6 | PENDENT: 6 |
| [UsocCourseChangeExecutionServiceTest.php](../../../sif/tests/Integration/UsocCourseChangeExecutionServiceTest.php) | 6 | PENDENT: 6 |
| [UsocCourseChangeLegacyHandoffContractTest.php](../../../sif/tests/Integration/UsocCourseChangeLegacyHandoffContractTest.php) | 1 | PENDENT: 1 |
| [UsocCourseChangeLegacyHandoffServiceTest.php](../../../sif/tests/Integration/UsocCourseChangeLegacyHandoffServiceTest.php) | 5 | PENDENT: 5 |
| [UsocCourseChangePreflightScriptTest.php](../../../sif/tests/Integration/UsocCourseChangePreflightScriptTest.php) | 1 | PENDENT: 1 |
| [UsocCourseChangePreviewBoundaryTest.php](../../../sif/tests/Integration/UsocCourseChangePreviewBoundaryTest.php) | 1 | PENDENT: 1 |
| [UsocIntranetRuntimePreflightScriptTest.php](../../../sif/tests/Integration/UsocIntranetRuntimePreflightScriptTest.php) | 1 | PENDENT: 1 |
| [UsocLegacyLifecycleSecurityTest.php](../../../sif/tests/Integration/UsocLegacyLifecycleSecurityTest.php) | 1 | PENDENT: 1 |

## baixa-i-refund · P1

Reproduir el límit ACTION de la traça i les fases de refund/baixa amb els consumidors UC074. No ampliar o truncar silenciosament una acció auditable ni simular confirmació de devolució bancària.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [EnrollmentCancellationFinalizeServiceTest.php](../../../sif/tests/Integration/EnrollmentCancellationFinalizeServiceTest.php) | 1 | PENDENT: 1 |
| [ManualRefundServiceTest.php](../../../sif/tests/Integration/ManualRefundServiceTest.php) | 1 | PENDENT: 1 |

## correccio-fiscal · P1

Aprovació humana, identitat de factura/font i snapshot immutable han canviat. Contrastar proves/consumidors amb #1316 i UC005; els rebuigs de fingerprint/actor/request no acrediten per si sols un defecte del guard. Conservar la validació fiscal i els deltes de la branca propietària.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [FiscalCorrectionApprovalServiceTest.php](../../../sif/tests/Integration/FiscalCorrectionApprovalServiceTest.php) | 2 | PENDENT: 2 |
| [FiscalCorrectionClassifierTest.php](../../../sif/tests/Integration/FiscalCorrectionClassifierTest.php) | 2 | PENDENT: 2 |
| [FiscalCorrectionUc005EndToEndTest.php](../../../sif/tests/Integration/FiscalCorrectionUc005EndToEndTest.php) | 3 | PENDENT: 3 |
| [FiscalLifecycleCoverageTest.php](../../../sif/tests/Integration/FiscalLifecycleCoverageTest.php) | 1 | PENDENT: 1 |
| [InvoiceFiscalFamilyQueryTest.php](../../../sif/tests/Integration/InvoiceFiscalFamilyQueryTest.php) | 1 | PENDENT: 1 |
| [InvoiceTypeCoverageAuditServiceTest.php](../../../sif/tests/Integration/InvoiceTypeCoverageAuditServiceTest.php) | 2 | PENDENT: 2 |
| [LegacyRelationsTest.php](../../../sif/tests/Integration/LegacyRelationsTest.php) | 1 | PENDENT: 1 |
| [ManualRectificationPreproductionScriptTest.php](../../../sif/tests/Integration/ManualRectificationPreproductionScriptTest.php) | 1 | PENDENT: 1 |
| [ManualRectificationPreviewScriptTest.php](../../../sif/tests/Integration/ManualRectificationPreviewScriptTest.php) | 1 | PENDENT: 1 |
| [ManualRectificationServiceTest.php](../../../sif/tests/Integration/ManualRectificationServiceTest.php) | 1 | PENDENT: 1 |
| [RectificationCommandServiceTest.php](../../../sif/tests/Integration/RectificationCommandServiceTest.php) | 4 | PENDENT: 4 |
| [RectificationHttpEndpointTest.php](../../../sif/tests/Integration/RectificationHttpEndpointTest.php) | 1 | PENDENT: 1 |
| [RectificationIntranetProxyContractTest.php](../../../sif/tests/Integration/RectificationIntranetProxyContractTest.php) | 1 | PENDENT: 1 |
| [UsocCancellationExecutionServiceTest.php](../../../sif/tests/Integration/UsocCancellationExecutionServiceTest.php) | 22 | PENDENT: 22 |

## regal-aparcat · P3

Front expressament APARCAT a #837. Fixtures sense província, FK d’outbox i contractes antics de projecció/retorn. Conservar fallades visibles i reprendre amb el productor fiscal confirmat quan es reobri; no promoure el monòlit antic.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [GiftAeatInvoicePayloadEnricherTest.php](../../../sif/tests/Integration/GiftAeatInvoicePayloadEnricherTest.php) | 4 | PENDENT: 4 |
| [GiftCheckoutWebCutoverBoundaryTest.php](../../../sif/tests/Integration/GiftCheckoutWebCutoverBoundaryTest.php) | 1 | PENDENT: 1 |
| [GiftLegacySyncProjectionTest.php](../../../sif/tests/Integration/GiftLegacySyncProjectionTest.php) | 2 | PENDENT: 2 |
| [GiftPaymentNotificationServiceTest.php](../../../sif/tests/Integration/GiftPaymentNotificationServiceTest.php) | 1 | PENDENT: 1 |
| [LegacyGiftInvoicePayloadBuilderTest.php](../../../sif/tests/Integration/LegacyGiftInvoicePayloadBuilderTest.php) | 3 | PENDENT: 3 |
| [ManualGiftInvoiceServiceTest.php](../../../sif/tests/Integration/ManualGiftInvoiceServiceTest.php) | 2 | PENDENT: 2 |
| [ManualGiftPreproductionScriptTest.php](../../../sif/tests/Integration/ManualGiftPreproductionScriptTest.php) | 1 | PENDENT: 1 |
| [RedsysGiftInvoiceServiceTest.php](../../../sif/tests/Integration/RedsysGiftInvoiceServiceTest.php) | 2 | PENDENT: 2 |
| [RedsysGiftPaymentIntentServiceTest.php](../../../sif/tests/Integration/RedsysGiftPaymentIntentServiceTest.php) | 1 | PENDENT: 1 |
| [RedsysGiftPreproductionScriptTest.php](../../../sif/tests/Integration/RedsysGiftPreproductionScriptTest.php) | 1 | PENDENT: 1 |
| [RedsysGiftWorkerEndToEndTest.php](../../../sif/tests/Integration/RedsysGiftWorkerEndToEndTest.php) | 1 | PENDENT: 1 |

## incidencies · P2

PDO sense namespace i nom incident_action corregits ja a #1336; request_id absent en fixtures de gestió. No duplicar el nou lifecycle de la PR oberta. Completar els callers restants i reexecutar-los amb el nucli propietari.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [IncidentConcurrencyTest.php](../../../sif/tests/Integration/IncidentConcurrencyTest.php) | 1 | PENDENT: 1 |
| [IncidentLifecycleTest.php](../../../sif/tests/Integration/IncidentLifecycleTest.php) | 1 | PENDENT: 1 |
| [IncidentNotificationSyncPageTest.php](../../../sif/tests/Integration/IncidentNotificationSyncPageTest.php) | 1 | RESOLT: 1 |
| [IncidentOpenJournalAtomicTest.php](../../../sif/tests/Integration/IncidentOpenJournalAtomicTest.php) | 1 | PENDENT: 1 |
| [IncidentReadProjectionTest.php](../../../sif/tests/Integration/IncidentReadProjectionTest.php) | 2 | PENDENT: 2 |

## factura-abans-cobrament · P1

La via llegada arriba sense província fiscal. Exigir confirmació completa abans de l’emissió i contrastar reserva/claims amb UC004; no inventar dades fiscals per completar el payload.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [InvoiceBeforePaymentLegacyPreparationServiceTest.php](../../../sif/tests/Integration/InvoiceBeforePaymentLegacyPreparationServiceTest.php) | 1 | PENDENT: 1 |

## grup · P1

Receptor i abast confirmats, signatura actual de la projecció WEB, identitat de lector escolar i taules del fixture. Reconciliar amb #1099 i els seus companions abans d’integrar; receptor únic per cobrament i imports originals es mantenen.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [LegacyGroupInvoicePayloadBuilderTest.php](../../../sif/tests/Integration/LegacyGroupInvoicePayloadBuilderTest.php) | 2 | PENDENT: 2 |
| [LegacyGroupPaymentProjectionTest.php](../../../sif/tests/Integration/LegacyGroupPaymentProjectionTest.php) | 2 | PENDENT: 2 |
| [ManualGroupInvoicePayloadBuilderTest.php](../../../sif/tests/Integration/ManualGroupInvoicePayloadBuilderTest.php) | 2 | PENDENT: 2 |
| [ManualGroupInvoiceServiceTest.php](../../../sif/tests/Integration/ManualGroupInvoiceServiceTest.php) | 1 | PENDENT: 1 |
| [RedsysGroupInvoiceServiceTest.php](../../../sif/tests/Integration/RedsysGroupInvoiceServiceTest.php) | 2 | PENDENT: 2 |
| [RedsysGroupPaymentIntentServiceTest.php](../../../sif/tests/Integration/RedsysGroupPaymentIntentServiceTest.php) | 5 | PENDENT: 5 |
| [RedsysGroupWorkerEndToEndTest.php](../../../sif/tests/Integration/RedsysGroupWorkerEndToEndTest.php) | 1 | PENDENT: 1 |
| [GroupBillingConfirmationPolicyTest.php](../../../sif/tests/Unit/GroupBillingConfirmationPolicyTest.php) | 2 | RESOLT: 2 |
| [GroupSchoolDebtReadServiceBoundaryTest.php](../../../sif/tests/Unit/GroupSchoolDebtReadServiceBoundaryTest.php) | 1 | PENDENT: 1 |

## pack · P1

Contrast amb PACK d’un receptor #1311: confirmació per IDPAG, província, evidència exacta i projecció postcommit. Les comprovacions de fitxers retirats/documentació són diferents de les proves de cobrament. No absorbir GRUP o multireceptor.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [LegacyPackInvoicePayloadBuilderTest.php](../../../sif/tests/Integration/LegacyPackInvoicePayloadBuilderTest.php) | 2 | PENDENT: 2 |
| [ManualPackInvoicePayloadBuilderTest.php](../../../sif/tests/Integration/ManualPackInvoicePayloadBuilderTest.php) | 2 | PENDENT: 2 |
| [ManualPackInvoiceServiceTest.php](../../../sif/tests/Integration/ManualPackInvoiceServiceTest.php) | 1 | PENDENT: 1 |
| [PackCheckoutBoundaryTest.php](../../../sif/tests/Integration/PackCheckoutBoundaryTest.php) | 1 | PENDENT: 1 |
| [PackDocumentationConsistencyTest.php](../../../sif/tests/Integration/PackDocumentationConsistencyTest.php) | 1 | PENDENT: 1 |
| [RedsysPackEvidenceVerifierTest.php](../../../sif/tests/Integration/RedsysPackEvidenceVerifierTest.php) | 6 | PENDENT: 6 |
| [RedsysPackInvoiceServiceTest.php](../../../sif/tests/Integration/RedsysPackInvoiceServiceTest.php) | 2 | PENDENT: 2 |
| [RedsysPackPaymentIntentServiceTest.php](../../../sif/tests/Integration/RedsysPackPaymentIntentServiceTest.php) | 3 | PENDENT: 3 |
| [RedsysPackWorkerEndToEndTest.php](../../../sif/tests/Integration/RedsysPackWorkerEndToEndTest.php) | 1 | PENDENT: 1 |
| [LegacyPackSnapshotRepositoryTest.php](../../../sif/tests/Unit/LegacyPackSnapshotRepositoryTest.php) | 1 | PENDENT: 1 |

## curs-callback · P1

Fixtures/callbacks antics i emissió directa sense receptor confirmat. Contrastar les seqüències amb el checkout canònic i el snapshot immutable; una fallada del worker pot ser conseqüència d’un payload rebutjat abans de crear factura/cobrament.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [ManualCourseInvoiceServiceTest.php](../../../sif/tests/Integration/ManualCourseInvoiceServiceTest.php) | 2 | PENDENT: 2 |
| [RedsysAsyncFlowTest.php](../../../sif/tests/Integration/RedsysAsyncFlowTest.php) | 1 | PENDENT: 1 |
| [RedsysCourseEndToEndSimulatedTest.php](../../../sif/tests/Integration/RedsysCourseEndToEndSimulatedTest.php) | 4 | PENDENT: 4 |
| [RedsysCourseInvoiceServiceTest.php](../../../sif/tests/Integration/RedsysCourseInvoiceServiceTest.php) | 3 | PENDENT: 3 |

## model-usoc-cobrament · P1

Model WEB de finançament USOC absent o ambigu al fixture/contracte. Resoldre amb els owners del productor comercial i del checkout; no assumir un repartiment a partir del TIPUS_DESC.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [RedsysCoursePaymentIntentServiceTest.php](../../../sif/tests/Integration/RedsysCoursePaymentIntentServiceTest.php) | 2 | PENDENT: 2 |

## rebuts-compartits · P1

Validar ordre bancària, cobertura fiscal i atribució per matrícula abans de modificar l’assignació de fons. Els fixtures actuals inclouen ordres invàlides o dades fiscals incompletes; el cas mixed requereix reproducció amb cobertura coherent.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [RedsysLegacySyncingProcessorTest.php](../../../sif/tests/Integration/RedsysLegacySyncingProcessorTest.php) | 1 | PENDENT: 1 |
| [SharedReceiptAtomicSettlementTest.php](../../../sif/tests/Integration/SharedReceiptAtomicSettlementTest.php) | 5 | PENDENT: 5 |
| [SharedEnrollmentOrderedMixedReceiptTest.php](../../../sif/tests/Unit/SharedEnrollmentOrderedMixedReceiptTest.php) | 1 | PENDENT: 1 |

## evidencia-redsys · P1

Col·lisió del journal d’evidència signada en recuperació/rotació de clau. Comparar bytes i identitat bancària originals i semàntica de quarantena; no sobreescriure evidència ni tolerar signatures diferents com si fossin el mateix rebut.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [RedsysIngressRecoveryTest.php](../../../sif/tests/Integration/RedsysIngressRecoveryTest.php) | 2 | PENDENT: 2 |
| [RedsysSignedCallbackEvidenceTest.php](../../../sif/tests/Integration/RedsysSignedCallbackEvidenceTest.php) | 2 | PENDENT: 2 |

## usoc-emissio · P1

Dobles PDO incomplets, imports d’entitat exactes i receptor fiscal incomplet. Preparar metadades/fixtures fidels i contrastar el finançament amb el productor vigent abans d’emetre alumne/entitat; no substituir el repository compartit per l’arxivat.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [LegacyUsocInvoicePayloadBuilderTest.php](../../../sif/tests/Integration/LegacyUsocInvoicePayloadBuilderTest.php) | 4 | PENDENT: 4 |
| [RedsysUsocInvoiceServiceTest.php](../../../sif/tests/Integration/RedsysUsocInvoiceServiceTest.php) | 3 | PENDENT: 3 |
| [RedsysUsocWebCutoverBoundaryTest.php](../../../sif/tests/Integration/RedsysUsocWebCutoverBoundaryTest.php) | 2 | PENDENT: 2 |
| [UsocEndToEndFlowTest.php](../../../sif/tests/Integration/UsocEndToEndFlowTest.php) | 1 | PENDENT: 1 |
| [UsocEntityInvoiceServiceTest.php](../../../sif/tests/Integration/UsocEntityInvoiceServiceTest.php) | 4 | PENDENT: 4 |

## descomptes-legacy · P2

Contractes de rutes/rols legacy pendents de reconciliar amb Secretaria i la candidata UC020; consulta de descompte no dóna permís de decidir o cobrar.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [LegacyUsocDiscountValidationSecurityTest.php](../../../sif/tests/Integration/LegacyUsocDiscountValidationSecurityTest.php) | 2 | PENDENT: 2 |

## secretaria-usoc · P1

Diagnòstic reproduït: fixture WEB usa un nom rebutjat pel guard fiscal i MySQL 8.4 escapa les cometes de GENERATION_EXPRESSION. Separar el guard de fixture WEB i normalitzar només presentació, conservant expressió exacta/columna STORED/índex únic.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [UsocValidationDecisionServiceTest.php](../../../sif/tests/Integration/UsocValidationDecisionServiceTest.php) | 14 | RESOLT: 14 |

## promocio-novell · P2

Província de factura absent i contracte de preflight promocional desfasat. Validar amb JASOM/postpagament i el receptor confirmat; no inventar concessions ni reenviar SMTP.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [NovicePromotionPostPaymentFlowTest.php](../../../sif/tests/Integration/NovicePromotionPostPaymentFlowTest.php) | 1 | PENDENT: 1 |
| [NovicePromotionPreproductionBoundaryTest.php](../../../sif/tests/Integration/NovicePromotionPreproductionBoundaryTest.php) | 1 | PENDENT: 1 |

## governanca-versio · P1

Dues divergències d’evidència d’activació i un cas de col·lacions en concurrència. Comparar server/session/database collations amb el baseline idèntic abans d’atribuir el canvi al codi; preservar maker/checker i backup evidence. Literal PHP del test UI corregible aïlladament.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [SifVersionServiceTest.php](../../../sif/tests/Integration/SifVersionServiceTest.php) | 3 | PENDENT: 2, SENSIBLE_ENTORN: 1 |
| [VersionPanelUiContractTest.php](../../../sif/tests/Integration/VersionPanelUiContractTest.php) | 1 | RESOLT: 1 |

## matricula-persistent · P2

Fixture inscripcions TEMPORARY és incompatible amb la consulta real que torna a llegir la mateixa taula. Taula local descartable i esquema complet, sense canviar la consulta ni l’exigència d’IDPAG únic.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [Uc106UnpaidEnrollmentLookupTest.php](../../../sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php) | 7 | RESOLT: 7 |

## revocacio-enllac · P1

El doble PDO no respon la consulta de metadades del takeover escolar afegit al guard. Simular explícitament esquema sense ledger opcional, mantenint el bloqueig de source i la denegació d’identitat invàlida.

| Fitxer de prova | Casos | Estat |
| --- | ---: | --- |
| [PaymentLinkSourceBlockGuardTest.php](../../../sif/tests/Unit/PaymentLinkSourceBlockGuardTest.php) | 3 | RESOLT: 3 |
