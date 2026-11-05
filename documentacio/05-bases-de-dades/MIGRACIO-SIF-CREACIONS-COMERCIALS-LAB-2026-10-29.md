# SIF — creacions comercials27–37 i continuació del runner

**Continuació19 de #1410: desenvolupament i proves locals, sense aplicació a DEV/producció.**
[EXEC19](../../00-control/01-governanca/EXEC-MIGRACIO-CREACIONS-COMERCIALS-LAB-2026-10-29-19.md) concreta la preparació següent dins de l’encàrrec vigent. Els onze SQL originals27–37 són CREATE TABLE IF NOT EXISTS: incorporen **11 taules, 87 columnes, 30 índexs, 12 FK i 17 CHECK**. Les onze taules no figuren al snapshot inicial de 95 taules. Els cinc pares físics necessaris sí que hi són. Aquest recompte descriu el DDL d’aquest tram; no certifica dades històriques conciliades ni el paquet complet.

## Via canònica i preservació

S’amplia [StructureAdditivePrefixGuard](../../sif/src/Database/StructureAdditivePrefixGuard.php) i es conserva [MigrationRunner](../../sif/src/Database/MigrationRunner.php), amb el seu lock, registre, hashes i ordre original. No hi ha SQL autònom d’aplicació ni ledger alternatiu. Les 146 fonts canòniques romanen immutables; la foto d’origen té 58 registres i 88 pendents. La modalitat delimitada preparada arriba a 37 i rebutja 38 abans de connectar. Per sobre14 continua restringida a laboratoris aïllats acreditats.

Cada CREATE es qualifica com absent o completament exacte. Es comproven engine i col·lació, columnes i ordre, nullable/defaults/EXTRA/generació, charset per camp, índexs complets/unique/visibilitat/prefixos, FK i pares compatibles, CHECK exactes/enforced i col·lisions de noms a tot l’esquema, visibilitat de metadades i triggers. El pare existent enrollment_fund_movement admet només els defaults observats unicode_ci/0900_ai_ci, amb UUID_MOVEMENT explícitament unicode_ci i clau unique completa igualment estrictes; les taules noves i els altres pares no amplien aquest contracte. Les dades preexistents també es contrasten amb les FK i els predicats CHECK. Objecte divergent, òrfen o metadada desconeguda: revisió abans de DDL, sense sobreescriptura.

Absent: només el CREATE original complet. Exacte: DO0. Després d’un CREATE confirmat però encara sense registre, es torna a qualificar tot el contracte i només el runner registra el pas. No s’insereix cap marca provisional. El 30 pot previsualitzar el CREATE 29 anterior seleccionat, amb SHA exacte; aquest forecast no satisfà el postflight ni autoritza executar el fill sense el pare real. El 37 manté CHAR(64) ASCII/ascii_bin i la generated STORED de tres estats. Els camps INT/BIGINT diferents dels SQL es preserven.

El runner també evita repetir plans complets per cada entrada que ja estava registrada a la revisió inicial: replay sense feina té **dos plans complets**, inicial i final, i conserva el postflight físic de cada fitxer. Abans de qualsevol pas pendent, fragment DDL o registre nou es manté la revalidació. Una barrera de retenció exigeix conservar totes les entrades del ledger ja observades; una regressió de visibilitat o contingut bloqueja abans d’INSERT/DDL. No és permís per adoptar una font futura o ometre comprovacions de dades.

Crear aquestes estructures no omple cobertura de factures, totals contractuals, titularitat, verificacions bancàries, revocacions, autoritzacions de deute o eleccions del pagador. No es criden serveis de cobrament, numeració, hash fiscal, AEAT, SMTP o concessió de permisos. En particular, lockInscription() és un writer de coordinació i no és un preflight SELECT-only. L’importador històric UC011 i permisos INTRA conserven els seus propietaris i contractes; una taula d’application grants SIF no els substitueix.

## Fonts, consumidors i decisions contrastats

La taula cobreix tots els passos27–56 de la seqüència original. «Auditat» significa revisió estàtica de font, consumidors i snapshot, sense declarar implementada la seva recuperació ni autoritzar saltar38. Els estats històrics «en branca» dels documents datats es contrasten amb el codi i el registre actual; el nom d’una classe o document no demostra equivalència.

| Pas i SQL canònic | Taules | Consumidors i referències de contracte contrastats | Decisió i límit de dades | Estat d’aquesta continuació |
| --- | --- | --- | --- | --- |
| 27 · [2026_10_11_000002_add_commercial_course_invoice_coverage](../../sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql) | `commercial_course_invoice_coverage` | [CommercialCourseInvoiceCoverageRepository](../../sif/src/Repository/CommercialCourseInvoiceCoverageRepository.php), [CommercialOperationRepository](../../sif/src/Repository/CommercialOperationRepository.php), [ManualFirstFractionAtomicPostcondition](../../sif/src/Service/ManualFirstFractionAtomicPostcondition.php), [ManualFirstFractionCanonicalIssuer](../../sif/src/Service/ManualFirstFractionCanonicalIssuer.php), [Uc023CommercialScopeReadModel](../../sif/src/Service/Uc023CommercialScopeReadModel.php) | [Fraccionament01–06](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); Cobertura de factures parcials; no omplir història ni canviar el primer punter de factura. | Implementat; guard natiu PASS180 |
| 28 · [2026_10_11_000002_add_redsys_course_balance_lock](../../sif/database/migrations/2026_10_11_000002_add_redsys_course_balance_lock.sql) | `redsys_course_balance_lock` | [CommercialCourseInvoiceCoverageRepository](../../sif/src/Repository/CommercialCourseInvoiceCoverageRepository.php), [CourseLegacyPaymentSyncService](../../sif/src/Service/CourseLegacyPaymentSyncService.php), [RedsysCourseSifBalanceGuard](../../sif/src/Service/RedsysCourseSifBalanceGuard.php) | [Fraccionament01–06](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); Mutex per inscripció; crear la taula no reconstrueix totals contractuals. | Implementat; guard natiu PASS180 |
| 29 · [2026_10_11_000002_course_redsys_fiscal_links](../../sif/database/migrations/2026_10_11_000002_course_redsys_fiscal_links.sql) | `course_payment_fiscal_link` | [process-course-notification-outbox](../../sif/scripts/process-course-notification-outbox.php), [RedsysCourseSettlementHandler](../../sif/src/Service/RedsysCourseSettlementHandler.php) | [Fraccionament01–06](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); Capçalera immutable rebut→inscripció→factura; no inferir ADVANCE històric. | Implementat; guard natiu PASS180 |
| 30 · [2026_10_11_000003_course_receipt_invoice_allocations](../../sif/database/migrations/2026_10_11_000003_course_receipt_invoice_allocations.sql) | `course_payment_fiscal_allocation` | [RedsysCourseSettlementHandler](../../sif/src/Service/RedsysCourseSettlementHandler.php) | [Fraccionament01–06](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); Assignacions múltiples del mateix rebut; predecessora29 exacta, sense fragmentar CHARGE. | Implementat; guard natiu PASS180 |
| 31 · [2026_10_12_000005_shared_receipt_fund_ownership](../../sif/database/migrations/2026_10_12_000005_shared_receipt_fund_ownership.sql) | `shared_receipt_fund_ownership` | [SharedReceiptFundCoverageRepository](../../sif/src/Repository/SharedReceiptFundCoverageRepository.php), [SharedRecipientScopeRepository](../../sif/src/Repository/SharedRecipientScopeRepository.php), [InvoiceService](../../sif/src/Service/InvoiceService.php), [LateDiscountCommercialPayerEvidenceReader](../../sif/src/Service/LateDiscountCommercialPayerEvidenceReader.php), [ManualSharedExistingInvoicePaymentService](../../sif/src/Service/ManualSharedExistingInvoicePaymentService.php), [ManualSharedReceiptPreviewService](../../sif/src/Service/ManualSharedReceiptPreviewService.php), [RecipientScopedCheckoutPayerResolver](../../sif/src/Service/RecipientScopedCheckoutPayerResolver.php), [RecipientScopedReceiptEvidence](../../sif/src/Service/RecipientScopedReceiptEvidence.php), [RedsysPackPaymentStatusService](../../sif/src/Service/RedsysPackPaymentStatusService.php), [SharedReceiptCheckoutPayerResolver](../../sif/src/Service/SharedReceiptCheckoutPayerResolver.php), [SharedReceiptFundPersistenceService](../../sif/src/Service/SharedReceiptFundPersistenceService.php), [SharedReceiptLegacyProjectionService](../../sif/src/Service/SharedReceiptLegacyProjectionService.php) | [Ordre, pagador i titularitat](../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md); Evidència dels lots originals; no substitueix enrollment_fund_movement. | Implementat; guard natiu PASS180 |
| 32 · [2026_10_12_000006_create_enrollment_payment_flow_lock](../../sif/database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql) | `enrollment_payment_flow_lock` | [EnrollmentPaymentFlowLockRepository](../../sif/src/Repository/EnrollmentPaymentFlowLockRepository.php), [VerifiedIntentRetirementService](../../sif/src/Service/VerifiedIntentRetirementService.php) | [EXEC19](../../00-control/01-governanca/EXEC-MIGRACIO-CREACIONS-COMERCIALS-LAB-2026-10-29-19.md); Coordinació transaccional; lockInscription() fa INSERT IGNORE, no és preflight de lectura. | Implementat; guard natiu PASS180 |
| 33 · [2026_10_12_000007_shared_verified_receipt_owner](../../sif/database/migrations/2026_10_12_000007_shared_verified_receipt_owner.sql) | `shared_receipt_verified_owner` | [SharedReceiptVerifiedOwnerResolver](../../sif/src/Service/SharedReceiptVerifiedOwnerResolver.php) | [Ordre, pagador i titularitat](../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md); Font verificada provider/comptabilitat; no fabricar PROVIDER_VERIFIED/ACCOUNTING_APPROVED. | Implementat; guard natiu PASS180 |
| 34 · [2026_10_12_000008_manual_shared_receipt_payer_source](../../sif/database/migrations/2026_10_12_000008_manual_shared_receipt_payer_source.sql) | `manual_shared_receipt_payer_source` | [ManualSharedIntranetReceiptAdapter](../../sif/src/Service/ManualSharedIntranetReceiptAdapter.php) | [Ordre, pagador i titularitat](../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md); Declaració operativa de pagador manual; no és verificació bancària de33. | Implementat; guard natiu PASS180 |
| 35 · [2026_10_12_000010_add_redsys_intent_revocation](../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql) | `redsys_payment_intent_revocation` | [preflight-redsys-callback-queue](../../sif/scripts/preflight-redsys-callback-queue.php), [RedsysSignedCallbackEvidenceRepository](../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php), [GroupSchoolPayerTakeoverCommitService](../../sif/src/Service/GroupSchoolPayerTakeoverCommitService.php), [PaymentLinkSourceBlockService](../../sif/src/Service/PaymentLinkSourceBlockService.php), [WithdrawnDebtPaymentLinkService](../../sif/src/Service/WithdrawnDebtPaymentLinkService.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); Evidència de revocació; no revocar intents històrics en crear estructura. | Implementat; guard natiu PASS180 |
| 36 · [2026_10_12_000011_add_payment_link_source_block](../../sif/database/migrations/2026_10_12_000011_add_payment_link_source_block.sql) | `payment_link_source_block` | [GroupSchoolPayerTakeoverCommitService](../../sif/src/Service/GroupSchoolPayerTakeoverCommitService.php), [GroupSchoolTakeoverLockedSnapshotReader](../../sif/src/Service/GroupSchoolTakeoverLockedSnapshotReader.php), [PaymentLinkSourceBlockGuard](../../sif/src/Service/PaymentLinkSourceBlockGuard.php), [PaymentLinkSourceBlockService](../../sif/src/Service/PaymentLinkSourceBlockService.php), [WithdrawalDebtEligibilityService](../../sif/src/Service/WithdrawalDebtEligibilityService.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); Bloqueig d’autorització d’origen, separat de factura, deute i diners. | Implementat; guard natiu PASS180 |
| 37 · [2026_10_12_000012_add_withdrawn_course_debt_authorization](../../sif/database/migrations/2026_10_12_000012_add_withdrawn_course_debt_authorization.sql) | `withdrawn_course_debt_authorization` | [GroupSchoolTakeoverLockedSnapshotReader](../../sif/src/Service/GroupSchoolTakeoverLockedSnapshotReader.php), [RedsysWithdrawnDebtSettlementHandler](../../sif/src/Service/RedsysWithdrawnDebtSettlementHandler.php), [WithdrawalDebtAuthorizationService](../../sif/src/Service/WithdrawalDebtAuthorizationService.php), [WithdrawnDebtPaymentLinkService](../../sif/src/Service/WithdrawnDebtPaymentLinkService.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); PREPARED_NOT_PAYABLE; ASCII/ascii_bin i generated antics exactes, cap cobrament. | Implementat; guard natiu PASS180 |
| 38 · [2026_10_12_000013_withdrawn_debt_restricted_pay_link](../../sif/database/migrations/2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql) | `withdrawn_course_debt_authorization` | [GroupSchoolTakeoverLockedSnapshotReader](../../sif/src/Service/GroupSchoolTakeoverLockedSnapshotReader.php), [RedsysWithdrawnDebtSettlementHandler](../../sif/src/Service/RedsysWithdrawnDebtSettlementHandler.php), [WithdrawalDebtAuthorizationService](../../sif/src/Service/WithdrawalDebtAuthorizationService.php), [WithdrawnDebtPaymentLinkService](../../sif/src/Service/WithdrawnDebtPaymentLinkService.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); Substitució de CHECK i generated; proposta no autoritzada. No saltar el pas. | PROPOSTA; no autoritzat |
| 39 · [2026_10_12_000014_add_withdrawn_debt_link_cancellation](../../sif/database/migrations/2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql) | `withdrawn_course_debt_link_cancellation` | [WithdrawnDebtPaymentLinkService](../../sif/src/Service/WithdrawnDebtPaymentLinkService.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); Cancel·lació del link nou; preserva factura, matrícula i rebuts assentats. | Auditat; fora del prefix37 |
| 40 · [2026_10_12_000015_group_school_payer_assumption](../../sif/database/migrations/2026_10_12_000015_group_school_payer_assumption.sql) | `group_school_payer_assumption` | [GroupSchoolPayerTakeoverCommitService](../../sif/src/Service/GroupSchoolPayerTakeoverCommitService.php), [GroupSchoolPayerTakeoverGuard](../../sif/src/Service/GroupSchoolPayerTakeoverGuard.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); Assumpció només del pendent conciliat; preserva receptor fiscal i cobraments antics. | Auditat; fora del prefix37 |
| 41 · [2026_10_12_000016_group_school_administrative_evidence](../../sif/database/migrations/2026_10_12_000016_group_school_administrative_evidence.sql) | `group_school_payer_assumption` | [GroupSchoolPayerTakeoverCommitService](../../sif/src/Service/GroupSchoolPayerTakeoverCommitService.php), [GroupSchoolPayerTakeoverGuard](../../sif/src/Service/GroupSchoolPayerTakeoverGuard.php) | [Deute del curs original](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md); Evidència administrativa nullable; preservar NULL, no inventar declaracions. | Auditat; fora del prefix37 |
| 42 · [2026_10_14_000000_prepare_web_invoice_relation_outbox](../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql) | `web_invoice_relation_outbox`, `web_invoice_relation_projection_event` | [WebInvoiceRelationOutboxMigrationGuard](../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php), [WebInvoiceRelationOutbox](../../sif/src/Service/WebInvoiceRelationOutbox.php) | [Estat operatiu UC047](../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md); Preludi outbox amb pare Unicode; reutilitzar guard existent i completar equivalència física. | Auditat; fora del prefix37 |
| 43 · [2026_10_14_000000_prepare_web_invoice_relation_uuid_compat](../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql) | `web_invoice_relation_outbox`, `web_invoice_relation_projection_event` | [WebInvoiceRelationOutboxMigrationGuard](../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php), [WebInvoiceRelationOutbox](../../sif/src/Service/WebInvoiceRelationOutbox.php) | [Estat operatiu UC047](../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md); Compatibilitat dinàmica; després42 complet, qualificar DO0; no saltar42. | Auditat; fora del prefix37 |
| 44 · [2026_10_14_000001_add_redsys_signed_callback_evidence](../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql) | `redsys_signed_callback_evidence` | [RedsysSignedCallbackEvidenceRepository](../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php), [SharedRecipientScopeRepository](../../sif/src/Repository/SharedRecipientScopeRepository.php), [TpvReconciliationRepository](../../sif/src/Repository/TpvReconciliationRepository.php), [RecipientScopedReceiptSettlementService](../../sif/src/Service/RecipientScopedReceiptSettlementService.php), [RedsysCoursePaymentStatusService](../../sif/src/Service/RedsysCoursePaymentStatusService.php), [RedsysGroupPaymentIntentService](../../sif/src/Service/RedsysGroupPaymentIntentService.php), [RedsysPackPaymentIntentService](../../sif/src/Service/RedsysPackPaymentIntentService.php), [RedsysPackPaymentStatusService](../../sif/src/Service/RedsysPackPaymentStatusService.php), [RedsysPaymentIntentService](../../sif/src/Service/RedsysPaymentIntentService.php), [SharedRecipientPaymentStatusService](../../sif/src/Service/SharedRecipientPaymentStatusService.php), [VerifiedIntentRetirementService](../../sif/src/Service/VerifiedIntentRetirementService.php) | [Fraccionament01–06](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); Callback signat; estructura no acredita una verificació o liquidació històrica. | Auditat; fora del prefix37 |
| 45 · [2026_10_14_000001_add_web_invoice_relation_outbox](../../sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql) | `web_invoice_relation_outbox`, `web_invoice_relation_projection_event` | [WebInvoiceRelationOutboxMigrationGuard](../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php), [WebInvoiceRelationOutbox](../../sif/src/Service/WebInvoiceRelationOutbox.php) | [Estat operatiu UC047](../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md); CREATE històric ASCII no-op després42/43; no convertir UUID ni programar història. | Auditat; fora del prefix37 |
| 46 · [2026_10_16_000001_add_verified_course_intent_retirement](../../sif/database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql) | `redsys_verified_intent_retirement` | [RedsysPaymentIntentRepository](../../sif/src/Repository/RedsysPaymentIntentRepository.php), [SharedRecipientScopeRepository](../../sif/src/Repository/SharedRecipientScopeRepository.php), [PrismaStudentCourseCheckoutService](../../sif/src/Service/PrismaStudentCourseCheckoutService.php), [RedsysPaymentIntentService](../../sif/src/Service/RedsysPaymentIntentService.php), [Uc130ReceiptFence](../../sif/src/Service/Uc130ReceiptFence.php), [VerifiedIntentRetirementService](../../sif/src/Service/VerifiedIntentRetirementService.php) | [Renovació amb verificació bancària](../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md); Retirada verificada, amb prova bancària; absència de callback no prova impagament. | Auditat; fora del prefix37 |
| 47 · [2026_10_16_000044_add_fact_relation_maintenance_commands](../../sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql) | `fact_relation_maintenance_command` | [PdoFactRelationMaintenanceStore](../../sif/src/Repository/PdoFactRelationMaintenanceStore.php) | [Estat operatiu UC047](../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md); CREATE sense IF NOT EXISTS; absent→CREATE, exacte→DO0 després de contracte complet. | Auditat; fora del prefix37 |
| 48 · [2026_10_16_000047_add_legacy_summary_projection_journal](../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) | `sif_legacy_summary_projection`, `sif_legacy_summary_projection_item`, `sif_legacy_summary_projection_event` | [LegacySummaryProjectionJournal](../../sif/src/Repository/LegacySummaryProjectionJournal.php), [LegacyReconciliationSummaryReader](../../sif/src/Service/LegacyReconciliationSummaryReader.php) | [Estat operatiu UC047](../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md); Tres taules de journal; resum operatiu, sense executar projector WEB. | Auditat; fora del prefix37 |
| 49 · [2026_10_16_000048_add_legacy_summary_revisions](../../sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql) | `sif_legacy_summary_revision` | [LegacySummaryRevisionRepository](../../sif/src/Repository/LegacySummaryRevisionRepository.php), [LegacyReconciliationSummaryReader](../../sif/src/Service/LegacyReconciliationSummaryReader.php) | [Estat operatiu UC047](../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md); Revisions i SUPERSEDED_BY nullable; recuperació coordinada amb48, sense síntesi. | Auditat; fora del prefix37 |
| 50 · [2026_10_16_000116_add_discount_evidence_review_work](../../sif/database/migrations/2026_10_16_000116_add_discount_evidence_review_work.sql) | `discount_evidence_access_grant`, `discount_evidence_work`, `discount_evidence_hold` | [DiscountEvidenceAcceptancePreflight](../../sif/src/Service/DiscountEvidenceAcceptancePreflight.php), [DiscountEvidenceCaseAccess](../../sif/src/Service/DiscountEvidenceCaseAccess.php), [DiscountEvidenceCheckoutProvenanceReader](../../sif/src/Service/DiscountEvidenceCheckoutProvenanceReader.php), [DiscountEvidenceCommercialProjectionService](../../sif/src/Service/DiscountEvidenceCommercialProjectionService.php), [DiscountEvidenceEnrollmentStager](../../sif/src/Service/DiscountEvidenceEnrollmentStager.php), [DiscountEvidenceGrantAdminService](../../sif/src/Service/DiscountEvidenceGrantAdminService.php), [DiscountEvidenceIntegrityInspector](../../sif/src/Service/DiscountEvidenceIntegrityInspector.php), [DiscountEvidenceNoticeDeliverySource](../../sif/src/Service/DiscountEvidenceNoticeDeliverySource.php), [DiscountEvidenceNoticeQueueService](../../sif/src/Service/DiscountEvidenceNoticeQueueService.php), [DiscountEvidencePurgeService](../../sif/src/Service/DiscountEvidencePurgeService.php), [DiscountEvidenceResolutionService](../../sif/src/Service/DiscountEvidenceResolutionService.php), [DiscountEvidenceReviewedCustody](../../sif/src/Service/DiscountEvidenceReviewedCustody.php), [SensitiveDiscountApprovedAmountBinder](../../sif/src/Service/SensitiveDiscountApprovedAmountBinder.php), [SensitiveDiscountCheckoutProvenanceReader](../../sif/src/Service/SensitiveDiscountCheckoutProvenanceReader.php), [SensitiveDiscountLegacyStateInspector](../../sif/src/Service/SensitiveDiscountLegacyStateInspector.php), [SensitiveDiscountNeutralNotificationOutboxService](../../sif/src/Service/SensitiveDiscountNeutralNotificationOutboxService.php), [SensitiveDiscountNoticeDeliverySource](../../sif/src/Service/SensitiveDiscountNoticeDeliverySource.php), [SensitiveDiscountPaymentFence](../../sif/src/Service/SensitiveDiscountPaymentFence.php), [SensitiveDiscountProjectionBackend](../../sif/src/Service/SensitiveDiscountProjectionBackend.php), [SensitiveDiscountProjectionCaseAuthority](../../sif/src/Service/SensitiveDiscountProjectionCaseAuthority.php), [SensitiveDiscountProjectionFinalizer](../../sif/src/Service/SensitiveDiscountProjectionFinalizer.php), [SensitiveDiscountProjectionJournal](../../sif/src/Service/SensitiveDiscountProjectionJournal.php), [SensitiveDiscountProjectionPreflight](../../sif/src/Service/SensitiveDiscountProjectionPreflight.php), [SensitiveDiscountProjectionReconfirmation](../../sif/src/Service/SensitiveDiscountProjectionReconfirmation.php), [SensitiveDiscountWebProjectionWriter](../../sif/src/Service/SensitiveDiscountWebProjectionWriter.php) | [UC020b sense reacceptació](../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md); Grants/work/hold d’evidència; confirmar engine real de discount_evidence, omès al dump. | Auditat; fora del prefix37 |
| 51 · [2026_10_17_000020_uc020b_operation_request_grant](../../sif/database/migrations/2026_10_17_000020_uc020b_operation_request_grant.sql) | `uc020b_operation_request_grant` | [SensitiveDiscountCaseIntakeAuthority](../../sif/src/Service/SensitiveDiscountCaseIntakeAuthority.php) | [UC020b sense reacceptació](../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md); Grant específic REQUEST_SENSITIVE_DISCOUNT; no és GRANT MySQL ni permís INTRA. | Auditat; fora del prefix37 |
| 52 · [2026_10_23_000001_uc023_independent_attested_receipt](../../sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql) | `manual_first_fraction_attested_receipt` | [ManualFirstFractionIndependentReceiptIntake](../../sif/src/Service/ManualFirstFractionIndependentReceiptIntake.php), [ManualFirstFractionLockedEvidenceReader](../../sif/src/Service/ManualFirstFractionLockedEvidenceReader.php) | [UC023 i revisió humana](../../documentacio/04-casos-us/UC-023/2026-10-24-promocio-conjunta-f1-revisio-humana.md); Atestació independent; identificadors utf8mb4_bin, sense fabricar signatura/custòdia. | Auditat; fora del prefix37 |
| 53 · [2026_10_23_000002_uc023_human_bank_review](../../sif/database/migrations/2026_10_23_000002_uc023_human_bank_review.sql) | `manual_bank_human_review` | [ManualBankHumanReviewRepository](../../sif/src/Repository/ManualBankHumanReviewRepository.php), [ManualFirstFractionHumanReviewedEvidenceReader](../../sif/src/Service/ManualFirstFractionHumanReviewedEvidenceReader.php), [Uc023FirstManualSettlementDispatcher](../../sif/src/Service/Uc023FirstManualSettlementDispatcher.php) | [UC023 i revisió humana](../../documentacio/04-casos-us/UC-023/2026-10-24-promocio-conjunta-f1-revisio-humana.md); Revisió humana diferenciada de52; mantenir el dispatcher actual sota els seus gates. | Auditat; fora del prefix37 |
| 54 · [2026_10_24_000001_uc023_fiscal_approval](../../sif/database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql) | `uc023_fiscal_approval` | [Uc023FrozenFiscalApprovalRepository](../../sif/src/Repository/Uc023FrozenFiscalApprovalRepository.php), [Uc023FirstManualSettlementDispatcher](../../sif/src/Service/Uc023FirstManualSettlementDispatcher.php), [Uc023FiscalApprovalRecorder](../../sif/src/Service/Uc023FiscalApprovalRecorder.php) | [UC023 i revisió humana](../../documentacio/04-casos-us/UC-023/2026-10-24-promocio-conjunta-f1-revisio-humana.md); Aprovació fiscal no prova cobrament; no crear APPROVED a partir d’una factura. | Auditat; fora del prefix37 |
| 55 · [2026_10_24_000090_uc090_late_discount_customer_choice](../../sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql) | `uc090_late_discount_choice` | [LateDiscountAttestedRefundSettlementService](../../sif/src/Service/LateDiscountAttestedRefundSettlementService.php), [LateDiscountCanonicalOutcomeJournal](../../sif/src/Service/LateDiscountCanonicalOutcomeJournal.php), [LateDiscountChoiceJournal](../../sif/src/Service/LateDiscountChoiceJournal.php), [LateDiscountDirectCreditSettlementService](../../sif/src/Service/LateDiscountDirectCreditSettlementService.php), [LateDiscountNotificationDeliveryJournal](../../sif/src/Service/LateDiscountNotificationDeliveryJournal.php), [LateDiscountNotificationOutbox](../../sif/src/Service/LateDiscountNotificationOutbox.php), [LateDiscountNotificationReconciliationService](../../sif/src/Service/LateDiscountNotificationReconciliationService.php), [LateDiscountPayerChoiceApplication](../../sif/src/Service/LateDiscountPayerChoiceApplication.php), [LateDiscountPayerContext](../../sif/src/Service/LateDiscountPayerContext.php), [LateDiscountPostFiscalChoiceApplication](../../sif/src/Service/LateDiscountPostFiscalChoiceApplication.php), [LateDiscountRefundAttestationImporter](../../sif/src/Service/LateDiscountRefundAttestationImporter.php), [LateDiscountVerifiedPayerChoiceApplication](../../sif/src/Service/LateDiscountVerifiedPayerChoiceApplication.php) | [Elecció UC090](../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md); Elecció del pagador legítim després de conciliació; cap opció/devolució per defecte. | Auditat; fora del prefix37 |
| 56 · [2026_10_26_000001_add_atomic_incident_commands](../../sif/database/migrations/2026_10_26_000001_add_atomic_incident_commands.sql) | `sif_incident_command_actor`, `sif_incident_atomic_command`, `sif_incident_command_binding` | [IncidentCommandReceipt](../../sif/src/Service/IncidentCommandReceipt.php) | [Binding UC008 aprovat en local](../../00-control/01-governanca/DEC-UC008-RECOVERY-BINDING-PROPOSADA-2026-10-26.md); Ordre/journal atòmics; VARBINARY/ASCII i FK BIGINT amb signe exactes, història no rehashed. | Auditat; fora del prefix37 |

42/43/45 ja disposen de [WebInvoiceRelationOutboxMigrationGuard](../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php): és una qualificació de compatibilitat seleccionada, amb crides al runner ordinari, i es reutilitzarà. Completar l’equivalència de tots els defaults, columnes, CHECK i triggers és feina addicional; el guard existent no es declara equivalent només pel nom.47 requereix recuperar CREATE sense IF NOT EXISTS.48/49 necessiten context de predecessor/successor per al journal i el camp SUPERSEDED_BY.50 exigeix engine real acreditat perquè el dump de discount_evidence l’omet.52 conserva utf8mb4_bin;56 conserva VARBINARY i les FK BIGINT amb signe.

## ERD del contracte físic27–37

El diagrama representa **les12 FK declarades** d’aquestes onze fonts, comprovades sobre CREATE canònic a MySQL8.0.40. Inclou els cinc pares existents i un subconjunt de columnes de clau. La cardinalitat segueix les claus úniques reals. ID_INSC,IDPAG i altres referències lògiques no es dibuixen com FK si el SQL no les declara; no s’hi afegeixen relacions entre servidors.

```mermaid
erDiagram
    factura {
        bigint ID PK
        char UUID_FACTURA UK
    }
    commercial_operation {
        char UUID_OPERATION PK
    }
    payment_transaction {
        bigint ID PK
        char UUID_PAYMENT UK
    }
    enrollment_fund_movement {
        bigint ID PK
        char UUID_MOVEMENT UK
    }
    redsys_payment_intent {
        char UUID_INTENT PK
        varchar DS_ORDER UK
    }
    commercial_course_invoice_coverage {
        char UUID_FACTURA PK,FK
        char UUID_OPERATION FK
        varchar ISSUANCE_KEY UK
    }
    redsys_course_balance_lock {
        bigint ID_INSC PK
        int IDPAG
    }
    course_payment_fiscal_link {
        varchar DS_ORDER PK
        char UUID_FACTURA FK
        char UUID_PAYMENT UK,FK
        bigint ID_INSC
        bigint IDPAG
    }
    course_payment_fiscal_allocation {
        varchar DS_ORDER PK,FK
        char UUID_FACTURA PK,FK
    }
    shared_receipt_fund_ownership {
        char UUID_MOVEMENT PK,FK
        char UUID_PAYMENT FK
    }
    enrollment_payment_flow_lock {
        varchar SOURCE_TYPE PK
        bigint SOURCE_ID PK
    }
    shared_receipt_verified_owner {
        varchar DS_ORDER PK,FK
        int ID_INSC PK
        char UUID_OPERATION FK
        int IDPAG
    }
    manual_shared_receipt_payer_source {
        varchar RECEIPT_TYPE PK
        varchar RECEIPT_ID PK
        char UUID_OPERATION
        int IDPAG
    }
    redsys_payment_intent_revocation {
        char UUID_INTENT PK,FK
        varchar DS_ORDER UK
    }
    payment_link_source_block {
        bigint ID PK
        varchar SOURCE_TYPE
        varchar SOURCE_ID
        int IDPAG
    }
    withdrawn_course_debt_authorization {
        char UUID_AUTH PK
        char UUID_FACTURA FK
        bigint ID_INSC
        int IDPAG
        char SNAPSHOT_SHA256
        bigint ACTIVE_ID_INSC UK
    }
    factura ||--o| commercial_course_invoice_coverage : fk_course_invoice_coverage_invoice
    commercial_operation ||--o{ commercial_course_invoice_coverage : fk_course_invoice_coverage_operation
    factura ||--o{ course_payment_fiscal_link : fk_course_payment_fiscal_invoice
    payment_transaction ||--o| course_payment_fiscal_link : fk_course_payment_fiscal_payment
    course_payment_fiscal_link ||--o{ course_payment_fiscal_allocation : fk_course_receipt_allocation_header
    factura ||--o{ course_payment_fiscal_allocation : fk_course_receipt_allocation_invoice
    enrollment_fund_movement ||--o| shared_receipt_fund_ownership : fk_shared_receipt_owner_movement
    payment_transaction ||--o{ shared_receipt_fund_ownership : fk_shared_receipt_owner_payment
    redsys_payment_intent ||--o{ shared_receipt_verified_owner : fk_verified_shared_owner_intent
    commercial_operation ||--o{ shared_receipt_verified_owner : fk_verified_shared_owner_operation
    redsys_payment_intent ||--o| redsys_payment_intent_revocation : fk_redsys_intent_revocation
    factura ||--o{ withdrawn_course_debt_authorization : fk_withdrawn_auth_invoice
```

## Proves executades i límits

| Àmbit | Resultat acreditat |
| --- | --- |
| Guard additiu i compatibilitat amb els casos anteriors | **180 casos MySQL8.0.40 /3586 assertions/0 fallades** sobre el guard50b7,77 casos sense connexió i3 lints PHP; inclou les3 regressions del pare0900 |
| Prefix/CLI i límit abans de connexió |145 casos purs;38 rebutjat, seleccions originals1–37 i contextos històrics comprovats |
| Governança |207 casos purs |
| Dashboard i binding del perfil de creació |94 casos purs i36 natius; perfil legacy sense CHECK diferenciat de creació amb8CHECK |
| Planificador |13 casos purs |
| Replay sense feina i retenció del ledger |6 casos natius i145 purs sobre el runner final i els10 helpers actuals (repeticióR3); aquests145 són repetició del conjunt de frontera, no145 casos nous |
| Recorregut canònic complet1–37 amb totes les fonts finals | **PASS actual:**1 unittest real,642,163s, dues còpies noves i111 comprovacions PDO;58→95 via37 registres canònics, CREATE27 interromput abans de registrar i reprès, originals preservats, onze taules noves buides i replay0. Perfils dashboard0/8; el fracàs anterior es conserva |
| Increment sobre còpia acreditada84→95 amb totes les dades preexistents | **PASS actual:**1 unittest real,396,844s; onze CREATE/onze registres naturals, CREATE27 interromput i reprès amb el mateix binding,294.413 originals/63.977 claims/totes84 entrades i timestamps/comptadors preservats;12grups d’identitat a zero abans/després; replay0INSERTprepare/DDL/registres amb dos plans i37postflight |
| Preparació material completaR2 amb el guard50b actual | **PASS**,515,233s:40scripts/13contractes,95taules/903camps,0bloquejos/3revisions,3.075candidates/60lots/37destins; payloads idèntics a continuation12 i zero connexions |

El natiu additiu prova absència, replay exacte amb cel·les i comptadors preexistents, totes les 17 restriccions NOT ENFORCED rebutjades, col·lisions FK/CHECK, ordre/default/nullable/width, prefix/invisibilitat d’índex, regles FK, òrfens, pares absents/incompatibles, triggers desconeguts i ASCII/generated/estats de37. Les dades de prova són sintètiques i inerts; la font 33 es prova buida, sense fabricar verificacions provider/comptabilitat. Les connexions del guard només poden fer SELECT.

L’oracle sintètic inicial es creava amb default Unicode i no cobria el default0900 heretat del pare enrollment_fund_movement del snapshot. L’assaig canònic complet va detectar aquesta limitació abans de crear27; aquell intent conserva el resultat fallit. La correcció només admet els dos defaults observats d’aquell pare i manté UUID_MOVEMENT Unicode/unique estrictes. La repetició180 sobre el guard corregit comprova CREATE i preservació amb el default0900 i rebutja UUID amb col·lació divergent; no converteix el pare. El rebut177 de la versió anterior es conserva com a antecedent, sense acreditar els bytes actuals.

El cas negatiu d’òrfen es prepara exclusivament en una fixture nova amb FK temporalment desactivades i restaurades en finally abans d’invocar el guard. La migració i el seu preflight no desactiven restriccions.

Es conserva un intent natiu anterior interromput per MySQL1615 en un cas antic. No és PASS ni s’ha afegit retry al producte. La repetició amb els mateixos bytes s’ha fet en una instància MySQL8.0.40 nova, networknone/sense TCP, amb capacitat de catàleg de laboratori acreditada; no s’han canviat configuracions d’aplicació o producció. Les interrupcions del harness també es conserven separades dels resultats satisfactoris. Un altre intent del guard actual es va aturar per MySQL3680/errno28 creant un esquema de prova; la causa de la falta d’espai no està acreditada. Es conserven aquella fallada i les observacions de filesystem. La repetició satisfactòria només es va iniciar després d’un preflight nou de disc, UUID i xarxa, amb els mateixos bytes i paràmetres. No es van eliminar BD o evidències ni afegir retries al producte.

La continuació17 publicada a b78161b0fd892e07249b3b76040f0b782a1c1678 qualificava1–20, sis substitucions sobre cinc noms de triggers15/16/18 i l’increment72→78. La preparació18 incorpora21–26, inclosa la diferència entre dashboard legacy0CHECK i nou8CHECK. Aquests antecedents i els seus rebuts conserven els seus bytes i abast; no són prova de37. La19 manté l’excepció de triggers, no executa DROP CHECK i no activa cap circuit fiscal.

## Següents passos i dependències

Completar els tres assaigs finals pendents de la taula anterior i vincular-ne rebuts als bytes publicats. Després cal resoldre la [proposta limitada de CHECK](MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md), qualificar els passos38–88 i conservar els contractes de totes les peces existents. No s’executa 38 ni es marca aplicat per poder continuar 39.

La revisió detecta dos defectes concrets UC090 que el DDL no resol: quatre codis requerits pels serveis falten a l’allowlist del constructor i ACTION_CODE VARCHAR(30) no pot allotjar un codi existent de 35 caràcters. La proposta els separa de les proves de hosting i de l’excepció de DROP. Cal corregir-los coordinadament amb UC090, sense grants reals, segon authorizer o mutacions de factures. La preparació global de migració de dades i la integració UC011 continuen requerint la seva reconciliació i postflight propis.


La preparacióR2 verifica les79 evidències segons procedència:77 pertanyen al
repositori candidat i dues a classes propietàries UC011 del perfil126b.
Els mateixos noms de ruta no són prova d’igualtat entre branques. No es copia
l’importador ni es canvien pins per fer-los coincidir. El report i la resta
de rebuts privats es contrasten amb els bytes exactes publicats abans del commit.

[Evidència pública agregada de continuació19](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix37-creacions-comercials-lab.json).


L’increment19 usa la mateixa còpia històrica acreditada amb84 entrades;
no restaura dades ni fabrica una baseline anterior. Els checkpoints privats
abans dels efectes i el resultat PHP es persisteixen0600 abans de stdout,
amb46 fases diferenciades. El PASS exigeix també l’exit0 real del unittest
exterior i les comparacions posteriors. Les dues fallades inicials de forma
del fixture es van produir abans de connectar o modificar la còpia i es
conserven: claus amb prefix de ruta versus basename, i tuple buit de PyMySQL.
No són fracassos del SQL ni execucions reeixides. El nou assaig només s’inicià
després de revisar i congelar la correcció del fixture; la baseline84 s’ha
consumit naturalment fins95 i no es reinicia manualment.
