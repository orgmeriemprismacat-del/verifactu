# Auditoria de claus privades INTRA · 25/12/2026

Base: `main@52fc02ddd11e925f99b0f5ac67bc1c374288e02b`. S'han revisat 925 blobs diferents PHP/config de l'arbre operatiu (inclòs app/Intranet.php), una segona passada de 944 fitxers PHP incloent plantilles i fitxers arrel, i el seguiment dels consumidors dinàmics en APP. Sense errors de lectura en les passades. Exclosos snapshots de còpia, tercers, assets estàtics i tests com a oracles de producció. No equival a verificació HTTP ni a inventari del fitxer real al servidor.

**249 claus exactes addicionals** admeses. Cap *default*, valor, activació, credencial, ACL, codi de negoci, migració o permís modificat. Desconegudes continuen ignorades, duplicats i INI malformat rebutjats; l'entorn de procés conserva precedència. Els selectors d'entorn i els secrets fora del canal continuen separats. No s'implanta un wildcard SIF/INTRA.

## Què afegir al runtime privat

El login de DEV continua exigint `SIF_ENV=development` i els tres camps DSN/USER/PASSWORD de `SIF_LEGACY_INTRANET_DB` (intra_dev) i `SIF_LEGACY_DB` (web_dev). No cal afegir cap clau nova per iniciar sessió.

[Fragment additiu comentat](../config/runtime-reconciled.private.example.ini) amb totes les claus noves, agrupades. No substitueix ni duplica el runtime real. Per a factura manual, els nou flags nous es poden deixar absents o fixar individualment a 0 segons la configuració existent. La creació de crèdits és separada i resta OFF. Els URLs/rutes només s'emplenen quan el consumidor no disposa d'un default adequat; HMAC i credencials actuals mantenen els valors privats aprovats. No inventar rols, secrets, pins o dominis. Els comptes de perfil PRE/PROD corresponen exclusivament a l'entorn seu, amb grants qualificats; no copiar-los a DEV ni duplicar passwords d'altres canals. Els noms en comparacions són noms de comptes, no credencials de connexió.

**Pre-desplegament:** si un flag anteriorment desconegut ja figurava amb valor 1 (o equivalent admès pel consumidor), ara sí que pot ser importat; validar localment l'efectiu (fitxer i entorn de procés) abans de transferir el carregador. Deixar els nous flags operatius absents o 0, preservar controls protectors existents i els pins aprovats. No recalcular/acceptar automàticament `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256`: el carregador forma part del digest i PRE/PROD necessiten nova qualificació. No hi ha desplegament autoritzat.

## Inventari de les claus addicionals

| Clau | Consumidor o font de configuració (base auditada) |
| --- | --- |
| `INTRANET_LEGACY_RECOVERY_EXPECTED_HOST` | `intranet/app/LegacyPaymentRecoveryIntranetGate.php:14` |
| `INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED` | `intranet/app/LegacyPaymentRecoveryIntranetGate.php:17` |
| `INTRA_ACADEMIC_IDENTITY_AUDIT_KEY` | `intranet/app/IntranetStudentIdentityWriter.php:25` |
| `INTRA_ACADEMIC_IDENTITY_DEV_DSN` | `intranet/app/IntranetStudentIdentityWriter.php:36` |
| `INTRA_ACADEMIC_IDENTITY_DEV_PASSWORD` | `intranet/app/IntranetStudentIdentityWriter.php:38` |
| `INTRA_ACADEMIC_IDENTITY_DEV_USER` | `intranet/app/IntranetStudentIdentityWriter.php:37` |
| `INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED` | `intranet/app/IntranetStudentIdentityWriter.php:18`; `intranet/app/IntranetStudentIdentityEditor.php:16`; `intranet/app/pages/alumnes-mostrar-alumne.php:46` |
| `INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED` | `intranet/app/IntranetAcademicIdentityProjection.php:23`; `intranet/app/IntranetStudentIdentityWriter.php:17`; `intranet/app/pages/alumnes-mostrar-alumne.php:41` |
| `INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED` | `intranet/app/IntranetAcademicIdentityProjection.php:28`; `intranet/app/pages/alumnes-mostrar-alumne.php:43` |
| `INTRA_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED` | `intranet/app/IntranetStudentIdentityWriter.php:19` |
| `INTRA_ACADEMIC_PROJECTION_AUDIT_KEY` | `intranet/app/IntranetAcademicIdentityProjection.php:213` |
| `INTRA_ACADEMIC_PROJECTION_DEV_DSN` | `intranet/app/IntranetAcademicIdentityProjection.php:180` |
| `INTRA_ACADEMIC_PROJECTION_DEV_PASSWORD` | `intranet/app/IntranetAcademicIdentityProjection.php:182` |
| `INTRA_ACADEMIC_PROJECTION_DEV_USER` | `intranet/app/IntranetAcademicIdentityProjection.php:181` |
| `INTRA_CANCELLATION_2008_DEV` | `intranet/app/EnrollmentCancellationRuntime.php:16`; `intranet/app/ajax/alumnes/consulta.php:546` |
| `INTRA_CANCELLATION_2008_PAID` | `intranet/app/IntranetCancellationCommand.php:187`; `intranet/app/IntranetCancellationCommand.php:502`; `intranet/app/IntranetCancellationCommand.php:559`; `intranet/app/IntranetCancellationCommand.php:601` |
| `INTRA_CANCELLATION_2008_QA` | `intranet/app/IntranetCancellationQaMail.php:18` |
| `INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET` | `intranet/app/IntranetConsultaInformacioEdit.php:18` |
| `INTRA_CONSULTA_INFO_EDIT_DEV` | `intranet/app/IntranetConsultaInformacioEdit.php:14` |
| `INTRA_COURSE_TERMS_DEV` | `intranet/app/SifInternalApiClient.php:1534`; `intranet/app/IntranetCourseChangeTerms.php:31`; `intranet/app/IntranetEnrollmentPaymentReader.php:58`; `intranet/app/IntranetEnrollmentPaymentReader.php:215` |
| `INTRA_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:33` |
| `INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:14`; `intranet/app/ManualLinkedCollectionSession.php:18`; `intranet/app/ManualLinkedCollectionSession.php:34` |
| `INTRA_MANUAL_LINKED_INVOICE_MAIL_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:30`; `intranet/app/ajax/facturacio/facturaManual.php:59`; `intranet/app/ajax/facturacio/facturaManual.php:64` |
| `INTRA_MANUAL_LINKED_UC023_DEV_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:18` |
| `INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:26`; `intranet/app/ManualWorkspaceRectificationSession.php:27`; `intranet/app/ManualWorkspaceRectificationSession.php:46`; `intranet/app/ajax/facturacio/facturaManual.php:147` |
| `INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:15`; `intranet/app/ManualLinkedCollectionSession.php:18`; `intranet/app/ManualLinkedCollectionSession.php:34` |
| `INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:28`; `intranet/app/ajax/facturacio/facturaManual.php:599`; `intranet/app/ajax/facturacio/facturaManual.php:723` |
| `INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:24` |
| `INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED` | `intranet/config/manual-invoice.runtime.example.ini:21`; `intranet/app/ajax/facturacio/facturaManual.php:323`; `intranet/app/ajax/facturacio/facturaManual.php:343`; `intranet/app/ajax/facturacio/facturaManual.php:355` |
| `INTRA_MOODLE_CURRENT_DEV_DATABASE` | `intranet/app/IntranetCourseChangeMoodle.php:34` |
| `INTRA_MOODLE_OLD_DEV_DATABASE` | `intranet/app/IntranetCourseChangeMoodle.php:34` |
| `INTRA_NOTIFICATION_DB_DSN` | `intranet/scripts/sync-sif-incidents.php:27` |
| `INTRA_NOTIFICATION_DB_PASSWORD` | `intranet/scripts/sync-sif-incidents.php:29` |
| `INTRA_NOTIFICATION_DB_USER` | `intranet/scripts/sync-sif-incidents.php:28` |
| `INTRA_NOTIFICATION_RECIPIENT_ROLE_IDS` | `intranet/scripts/sync-sif-incidents.php:37` |
| `INTRA_PAYER_DIRECTORY_WRITE_DEV` | `intranet/app/IntranetPayerDirectory.php:58` |
| `INTRA_PAYER_V2_DEV` | `intranet/app/IntranetEnrollmentPaymentReader.php:270`; `intranet/app/IntranetPayerV2.php:114` |
| `INTRA_PAYER_V2_WRITE_DEV` | `intranet/app/IntranetPayerV2.php:203`; `intranet/app/IntranetPayerV2.php:268` |
| `INTRA_PAYMENT_AUDIT_DEV` | `intranet/app/ajax/alumnes/consulta.php:208` |
| `INTRA_PAYMENT_AUDIT_SECRET` | `intranet/app/IntranetPaymentNoteAudit.php:9` |
| `INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV` | `intranet/app/pages/gestio-devolucions.php:51` |
| `INTRA_PENDING_REFUNDS_RECOVERY_DEV` | `intranet/app/pages/gestio-devolucions.php:52`; `intranet/app/pages/gestio-devolucions.php:54` |
| `INTRA_PENDING_REFUNDS_RETENTION_DEV` | `intranet/app/pages/gestio-devolucions.php:47` |
| `INTRA_TPV_RECONCILE_DEV_ENABLED` | `intranet/app/ajax/facturacio/analitzadorTPV.php:19` |
| `PRISMA_UC130_ENABLED` | `intranet/uc130/HttpBootstrap.php:101`; `intranet/scripts/uc130-preflight.php:196`; `intranet/scripts/uc130-preflight.php:197` |
| `PRISMA_UC130_WEB_UC107_URL` | `intranet/app/pages/uc130-enrollment.php:17` |
| `SIF_AEAT_READ_ROLES` | `intranet/config/uc035-fiscal-audit.env.example:12`; `intranet/app/SifAeatAccess.php:30` |
| `SIF_BANK_RECEIPT_API_URL` | `intranet/app/SifInternalApiClient.php:1097` |
| `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` | `intranet/app/SifLegacyInvoiceMutationGuard.php:316` |
| `SIF_BUSINESS_TIMEZONE` | `intranet/app/SifPaymentWorkspace.php:1153`; `intranet/app/pages/alumnes-compensacio-saldo.php:11`; `intranet/app/pages/alumnes-pagaments.php:20` |
| `SIF_CLAIM_PAYMENT_UI_ENABLED` | `intranet/app/ajax/facturacio/uc012Morosos.php:37`; `intranet/app/ajax/facturacio/uc012Morosos.php:73`; `intranet/app/ajax/facturacio/uc012Morosos.php:81`; `intranet/app/pages/facturacio-control-morosos.php:31` |
| `SIF_CLAIM_WEB_WRITER_USER` | `intranet/app/TransitionalLegacyWriterGuard.php:34` |
| `SIF_COURSE_CHANGE_API_URL` | `intranet/app/SifInternalApiClient.php:66` |
| `SIF_COURSE_CHANGE_MANAGE_API_URL` | `intranet/app/SifInternalApiClient.php:71` |
| `SIF_CREDIT_APPLY_API_URL` | `intranet/app/SifInternalApiClient.php:128` |
| `SIF_CREDIT_CREATION_UI_ENABLED` | `intranet/config/credit-creation.runtime.example.ini:3`; `intranet/app/CreditCreationAccess.php:12`; `intranet/app/pages/factura-tractament.php:70` |
| `SIF_DB_USER` | `intranet/uc130/runtime.example.php:55`; `intranet/app/CourseOutcomeWriter.php:16`; `intranet/app/IntranetConsultaInformacioCertificate.php:101` |
| `SIF_DEV_SMTP_TEST_RECIPIENT` | `intranet/app/CourseCancellationQaDelivery.php:15`; `intranet/app/CourseCancellationQaDelivery.php:17` |
| `SIF_ENROLLMENT_CANCELLATION_API_URL` | `intranet/config/uc006-cancellation.env.example:6`; `intranet/app/SifInternalApiClient.php:93` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_DATABASE` | `intranet/config/uc006-cancellation.env.example:19` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_DSN` | `intranet/config/uc006-cancellation.env.example:18` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_PASSWORD` | `intranet/config/uc006-cancellation.env.example:21` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_DATABASE` | `intranet/config/uc006-cancellation.env.example:23` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_DSN` | `intranet/config/uc006-cancellation.env.example:22` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_PASSWORD` | `intranet/config/uc006-cancellation.env.example:25` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_USER` | `intranet/config/uc006-cancellation.env.example:24` |
| `SIF_ENROLLMENT_CANCELLATION_MOODLE_USER` | `intranet/config/uc006-cancellation.env.example:20` |
| `SIF_ENROLLMENT_CANCELLATION_UI_ENABLED` | `intranet/app/EnrollmentCancellationRuntime.php:15`; `intranet/config/uc006-cancellation.env.example:4`; `intranet/app/EnrollmentCancellationEndpoint.php:22`; `intranet/app/pages/alumnes-baixa-sif.php:11` |
| `SIF_ENROLLMENT_CANCELLATION_WEB_DATABASE` | `intranet/config/uc006-cancellation.env.example:13` |
| `SIF_ENROLLMENT_CANCELLATION_WEB_DSN` | `intranet/config/uc006-cancellation.env.example:12` |
| `SIF_ENROLLMENT_CANCELLATION_WEB_PASSWORD` | `intranet/config/uc006-cancellation.env.example:15` |
| `SIF_ENROLLMENT_CANCELLATION_WEB_USER` | `intranet/config/uc006-cancellation.env.example:14` |
| `SIF_GROUP_SCHOOL_ADMIN_API_URL` | `intranet/app/SifInternalApiClient.php:240` |
| `SIF_GROUP_SCHOOL_ADMIN_ENABLED` | `intranet/app/SifSchoolPayerAdminAccess.php:13`; `intranet/app/SifPaymentLinkAdminService.php:33` |
| `SIF_INTERNAL_AEAT_OPERATIONS_SIGNED_PATH` | `intranet/app/SifInternalAeatClient.php:20` |
| `SIF_INTERNAL_AEAT_URL` | `intranet/app/SifInternalAeatClient.php:18` |
| `SIF_INTERNAL_BANK_RECEIPT_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:1095` |
| `SIF_INTERNAL_COURSE_CHANGE_MANAGE_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:72` |
| `SIF_INTERNAL_COURSE_CHANGE_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:67` |
| `SIF_INTERNAL_CREDIT_APPLY_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:123` |
| `SIF_INTERNAL_CREDIT_CREATION_API_URL` | `intranet/config/credit-creation.runtime.example.ini:6`; `intranet/app/CreditCreationClient.php:15` |
| `SIF_INTERNAL_CREDIT_CREATION_SIGNED_PATH` | `intranet/config/credit-creation.runtime.example.ini:7`; `intranet/app/CreditCreationClient.php:36` |
| `SIF_INTERNAL_DOCUMENT_API_URL` | `intranet/app/SifInternalDocumentClient.php:24`; `intranet/app/Uc001HistoricalDocumentRuntime.php:35` |
| `SIF_INTERNAL_DOCUMENT_SIGNED_PATH` | `intranet/app/SifInternalDocumentClient.php:25`; `intranet/app/Uc001HistoricalDocumentRuntime.php:36` |
| `SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:98` |
| `SIF_INTERNAL_FISCAL_AUDIT_GRANTS_URL` | `intranet/config/uc035-fiscal-audit.env.example:7`; `intranet/app/SifFiscalAuditGrantClient.php:18` |
| `SIF_INTERNAL_FISCAL_AUDIT_URL` | `intranet/config/uc035-fiscal-audit.env.example:6`; `intranet/app/SifFiscalAuditClient.php:18` |
| `SIF_INTERNAL_GROUP_SCHOOL_ADMIN_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:238` |
| `SIF_INTERNAL_INSTALLMENT_SIGNED_PATH` | `intranet/app/SifInternalInstallmentClient.php:26` |
| `SIF_INTERNAL_INSTALLMENT_URL` | `intranet/app/SifInternalInstallmentClient.php:25` |
| `SIF_INTERNAL_INVOICE_ISSUE_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:133` |
| `SIF_INTERNAL_LEGACY_RECOVERY_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:1071` |
| `SIF_INTERNAL_PAYMENT_LINK_BLOCK_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:1364` |
| `SIF_INTERNAL_PAYMENT_RECONCILIATION_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:113` |
| `SIF_INTERNAL_PAYMENT_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:103` |
| `SIF_INTERNAL_QUERY_API_URL` | `intranet/app/InvoiceFiscalCaseClient.php:17`; `intranet/app/CreditCreationClient.php:17`; `intranet/app/RefundRegistrationClient.php:20`; `intranet/app/Uc030RejectedHeadClient.php:17` |
| `SIF_INTERNAL_RECTIFICATION_SIGNED_PATH` | `intranet/app/InvoiceTreatmentWorkflowRuntime.php:39`; `intranet/app/SifInternalApiClient.php:78`; `intranet/app/ajax/alumnes/sifRectificarFactura.php:77` |
| `SIF_INTERNAL_SHARED_PREVIEW_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:1081` |
| `SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH` | `intranet/app/SifInternalApiClient.php:88`; `intranet/app/IntranetEnrollmentEconomicHistory.php:18` |
| `SIF_INTERNAL_UC074_API_URL` | `intranet/app/InvoiceFiscalCaseClient.php:15` |
| `SIF_INTERNAL_UC074_SIGNED_PATH` | `intranet/app/InvoiceFiscalCaseClient.php:36` |
| `SIF_INTERNAL_USOC_EXPECTED_HOST` | `intranet/cli/preflight-sif-usoc-runtime.php:10` |
| `SIF_INTRANET_INCIDENT_PANEL_ENABLED` | `intranet/app/SifIncidentPanelRuntimeGate.php:12` |
| `SIF_INVOICE_FULL_READ_ROLES` | `intranet/app/Uc001HistoricalFullReadGate.php:18` |
| `SIF_INVOICE_ISSUE_API_URL` | `intranet/app/SifInternalApiClient.php:138` |
| `SIF_INVOICE_MINIMAL_READ_ROLES` | `intranet/app/Uc001HistoricalFullReadGate.php:19` |
| `SIF_NOTIFICATION_SMTP_ENABLED` | `intranet/app/CourseCancellationQaDelivery.php:14`; `intranet/app/ajax/facturacio/uc012Morosos.php:27`; `intranet/app/pages/facturacio-control-morosos.php:50`; `intranet/app/pages/facturacio-control-morosos.php:71` |
| `SIF_NOTIFICATION_SYNC_ACTOR_ID` | `intranet/scripts/sync-sif-incidents.php:30` |
| `SIF_NOTIFICATION_SYNC_ACTOR_ROLES` | `intranet/scripts/sync-sif-incidents.php:33` |
| `SIF_NOVICE_PROMOTION_UI_ENABLED` | `intranet/app/pages/alumnes-mostrar-alumne.php:177` |
| `SIF_PANEL_INCIDENTS_PATH` | `intranet/app/SifPanelLaunchToken.php:28` |
| `SIF_PANEL_INCIDENTS_URL` | `intranet/app/SifPanelLaunchToken.php:27` |
| `SIF_PANEL_LAUNCH_KEY_ID` | `intranet/app/SifPanelLaunchToken.php:30` |
| `SIF_PANEL_LAUNCH_SECRET` | `intranet/app/SifPanelLaunchToken.php:33` |
| `SIF_PANEL_VERSIONS_PATH` | `intranet/app/ajax/sif/sifPanelLaunch.php:65` |
| `SIF_PANEL_VERSIONS_URL` | `intranet/app/ajax/sif/sifPanelLaunch.php:64` |
| `SIF_PAYMENT_ACADEMIC_REVISION_ENABLED` | `intranet/app/IntranetStudentIdentityWriter.php:20` |
| `SIF_PAYMENT_ACCESS_OTP_ENABLED` | `intranet/app/IntranetStudentIdentityWriter.php:161`; `intranet/app/IntranetEnrollmentPaymentReader.php:132`; `intranet/app/IntranetPayerV2.php:115`; `intranet/app/pages/alumnes-mostrar-alumne.php:180` |
| `SIF_PAYMENT_API_URL` | `intranet/app/SifInternalApiClient.php:108` |
| `SIF_PAYMENT_LINK_BLOCK_API_URL` | `intranet/app/SifInternalApiClient.php:1371` |
| `SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES` | `intranet/app/SifSchoolPayerAdminAccess.php:45`; `intranet/app/SifPaymentLinkAdminService.php:32` |
| `SIF_PAYMENT_RECONCILIATION_API_URL` | `intranet/app/SifInternalApiClient.php:118` |
| `SIF_RECTIFICATION_API_URL` | `intranet/app/InvoiceTreatmentWorkflowRuntime.php:31`; `intranet/app/SifInternalApiClient.php:74`; `intranet/app/ajax/alumnes/sifRectificarFactura.php:75` |
| `SIF_REDSYS_COURSE_CUTOVER_ENABLED` | `intranet/app/IntranetStudentIdentityWriter.php:162` |
| `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` | `intranet/app/IntranetStudentIdentityWriter.php:163` |
| `SIF_REDSYS_WEB_WRITER_USER` | `intranet/app/TransitionalLegacyWriterGuard.php:34` |
| `SIF_SHARED_PREVIEW_API_URL` | `intranet/app/SifInternalApiClient.php:1083` |
| `SIF_STUDENT_ECONOMIC_API_URL` | `intranet/app/SifInternalApiClient.php:83`; `intranet/app/IntranetEnrollmentEconomicHistory.php:17` |
| `SIF_STUDENT_ECONOMIC_READ_ENABLED` | `intranet/app/IntranetEnrollmentEconomicHistory.php:14`; `intranet/app/pages/alumnes-mostrar-alumne.php:49` |
| `SIF_TRANSITIONAL_CERTIFICATE_PRE_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_CERTIFICATE_PRE_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_CERTIFICATE_PROD_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_CERTIFICATE_PROD_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_EQUAL_CHANGE_PRE_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_EQUAL_CHANGE_PRE_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_EQUAL_CHANGE_PROD_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_EQUAL_CHANGE_PROD_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_INTRA_ALLOCATOR_PRE_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_INTRA_ALLOCATOR_PRE_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_INTRA_ALLOCATOR_PROD_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_INTRA_ALLOCATOR_PROD_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV` | `intranet/app/Intranet.php:7502`; `intranet/app/Intranet.php:11728`; `intranet/app/Intranet.php:16186` |
| `SIF_TRANSITIONAL_USOC_CHANGE_PRE_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_USOC_CHANGE_PRE_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_USOC_CHANGE_PROD_PASSWORD` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_TRANSITIONAL_USOC_CHANGE_PROD_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:79-81; intranet/app/LegacyConnexioWeb.php:35,120; intranet/app/UsocCourseChangeAcademicRuntime.php:74` |
| `SIF_UC001_APPROVED_JS_BLOB` | `intranet/app/Uc001InvoicePageCutoverGate.php:111` |
| `SIF_UC001_INVOICE_PAGE_ENABLED` | `intranet/app/InvoiceTreatmentReviewRuntime.php:9`; `intranet/app/Uc001LegacyInvoiceDetail.php:24`; `intranet/app/Uc001LegacyLookupEndpoint.php:19`; `intranet/app/Uc007InvoiceEntryPageTag.php:12` |
| `SIF_UC002_LEGACY_MODAL_READ_ENABLED` | `intranet/app/Uc002LegacyModalPageTag.php:16`; `intranet/app/Uc002LegacyNotePageTag.php:13`; `intranet/app/pages/alumnes-mostrar-alumne.php:112` |
| `SIF_UC002_NOTE_MODAL_EDITOR_ENABLED` | `intranet/app/Uc002LegacyModalPageTag.php:30`; `intranet/app/Uc002LegacyNotePageTag.php:14` |
| `SIF_UC002_WEB_NOTE_WRITER_DSN` | `intranet/app/Uc002LegacyNoteWebConnection.php:30` |
| `SIF_UC002_WEB_NOTE_WRITER_PASSWORD` | `intranet/app/Uc002LegacyNoteWebConnection.php:32` |
| `SIF_UC002_WEB_NOTE_WRITER_USER` | `intranet/app/Uc002LegacyNoteWebConnection.php:31` |
| `SIF_UC002_WEB_NOTICE_READER_USER` | `intranet/app/Uc002LegacyNoteWebConnection.php:41` |
| `SIF_UC002_WEB_WRITER_USER` | `intranet/app/TransitionalLegacyWriterGuard.php:33` |
| `SIF_UC005_RECTIFICATION_UI_ENABLED` | `intranet/app/ajax/alumnes/sifRectificarFactura.php:18`; `intranet/app/ajax/alumnes/sifTractamentFacturaAccio.php:27` |
| `SIF_UC007_QUERY_ENABLED` | `intranet/app/InvoiceTreatmentReviewRuntime.php:9`; `intranet/app/SifLegacyInvoiceMutationGuard.php:269`; `intranet/app/Uc007InvoiceEntryPageTag.php:11`; `intranet/app/Uc007InvoiceEntryPageTag.php:11` |
| `SIF_UC020B_WEB_WRITE_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:97 (comparison only, no password from other channel)` |
| `SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED` | `intranet/app/Uc023PassarPagamentsPageIntegration.php:15` |
| `SIF_UC030_HEAD_REVIEW_API_URL` | `intranet/app/Uc030RejectedHeadClient.php:15` |
| `SIF_UC030_HEAD_REVIEW_ROLES` | `intranet/app/Uc030RejectedHeadAccess.php:115` |
| `SIF_UC030_HEAD_REVIEW_UI_ENABLED` | `intranet/app/Uc030RejectedHeadAccess.php:114` |
| `SIF_UC035_AUDITOR_READ_ROLES` | `intranet/config/uc035-fiscal-audit.env.example:18` |
| `SIF_UC035_GRANTS_ENABLED` | `intranet/config/uc035-fiscal-audit.env.example:5`; `intranet/app/SifFiscalAuditRuntimeGate.php:26` |
| `SIF_UC035_GRANT_MANAGE_ROLES` | `intranet/config/uc035-fiscal-audit.env.example:20` |
| `SIF_UC035_INTERNAL_READ_ROLES` | `intranet/config/uc035-fiscal-audit.env.example:15` |
| `SIF_UC035_READ_ENABLED` | `intranet/config/uc035-fiscal-audit.env.example:4`; `intranet/app/SifFiscalAuditRuntimeGate.php:13`; `intranet/app/SifFiscalAuditNavigation.php:10` |
| `SIF_UC042_ECONOMIC_UI_ENABLED` | `intranet/app/IntranetEnrollmentEconomicHistory.php:13`; `intranet/app/ajax/alumnes/sifSituacioEconomica.php:9`; `intranet/app/pages/alumnes-mostrar-alumne.php:49`; `intranet/app/pages/alumnes-mostrar-alumne.php:169` |
| `SIF_UC044_API_URL` | `intranet/app/SifFactRelationAccess.php:35`; `intranet/app/SifFactRelationAccess.php:57` |
| `SIF_UC044_READ_ROLES` | `intranet/app/SifFactRelationAccess.php:18` |
| `SIF_UC044_UI_ENABLED` | `intranet/app/SifFactRelationAccess.php:7` |
| `SIF_UC044_WRITE_ROLES` | `intranet/app/SifFactRelationAccess.php:18` |
| `SIF_UC047_WEB_WRITE_USER` | `intranet/app/TransitionalLegacyWriterGuard.php:34` |
| `SIF_UC074_TREATMENT_UI_ENABLED` | `intranet/app/InvoiceTreatmentWorkflowRuntime.php:10` |
| `SIF_UC074_WORKFLOW_UI_ENABLED` | `intranet/app/InvoiceFiscalCaseAccess.php:13`; `intranet/app/InvoiceFiscalCaseAccess.php:28`; `intranet/app/pages/factura-tractament.php:23` |
| `SIF_UC075_ANULACIO_REASON_CODES` | `intranet/app/Uc075CancellationConfig.php:14` |
| `SIF_UC075_APPROVAL_ROLES` | `intranet/app/Uc075CancellationConfig.php:12` |
| `SIF_UC075_EXECUTION_ROLES` | `intranet/app/Uc075CancellationConfig.php:13` |
| `SIF_UC075_INTRANET_ENABLED` | `intranet/app/Uc075CancellationConfig.php:11` |
| `SIF_UC076_APPROVAL_ROLES` | `intranet/app/Uc076SubsanationConfig.php:14` |
| `SIF_UC076_EXECUTION_ROLES` | `intranet/app/Uc076SubsanationConfig.php:14` |
| `SIF_UC076_INTRANET_ENABLED` | `intranet/app/Uc076SubsanationConfig.php:9`; `intranet/app/pages/factura-tractament.php:32` |
| `SIF_UC076_SUBSANACIO_REASON_CODES` | `intranet/app/Uc076SubsanationConfig.php:14` |
| `SIF_UC080_DOCUMENT_ENABLED` | `intranet/app/ajax/alumnes/sifDocument.php:9` |
| `SIF_UC090_APPROVAL_DEV_ENABLED` | `intranet/app/UC090SecretaryApprovalAccess.php:11` |
| `SIF_UC090_APPROVAL_SECRETARY_ROLES` | `intranet/app/UC090SecretaryApprovalAccess.php:30` |
| `SIF_UC090_CHOICE_OPEN_DEV_ENABLED` | `intranet/app/ajax/uc090-correccio-fiscal.php:21`; `intranet/app/pages/uc090-correccio-fiscal.php:40` |
| `SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED` | `intranet/app/UC090SecretaryCreditAccess.php:11`; `intranet/app/pages/uc090-correccio-fiscal.php:56` |
| `SIF_UC090_CREDIT_SETTLEMENT_SECRETARY_ROLES` | `intranet/app/UC090SecretaryCreditAccess.php:21` |
| `SIF_UC090_FAMILY_CREDIT_SETTLEMENT_DEV_ENABLED` | `intranet/app/pages/uc090-liquidacio-saldo-familia.php:14` |
| `SIF_UC090_FAMILY_CREDIT_SETTLEMENT_SECRETARY_ROLES` | `intranet/app/pages/uc090-liquidacio-saldo-familia.php:24` |
| `SIF_UC090_FAMILY_FISCAL_DEV_ENABLED` | `intranet/app/pages/uc090-correccio-fiscal.php:65`; `intranet/app/pages/uc090-rectificatives-familia.php:14`; `intranet/app/pages/uc090-repartiment-fiscal.php:14`; `intranet/app/pages/uc090-familia-factures.php:77` |
| `SIF_UC090_FAMILY_FISCAL_EXECUTE_DEV_ENABLED` | `intranet/app/pages/uc090-correccio-fiscal.php:68`; `intranet/app/pages/uc090-rectificatives-familia.php:15`; `intranet/app/pages/uc090-familia-factures.php:80` |
| `SIF_UC090_FAMILY_FISCAL_EXECUTE_SECRETARY_ROLES` | `intranet/app/pages/uc090-rectificatives-familia.php:25` |
| `SIF_UC090_FAMILY_FISCAL_SECRETARY_ROLES` | `intranet/app/pages/uc090-repartiment-fiscal.php:24` |
| `SIF_UC090_FAMILY_NOTIFICATION_CONTACT_DEV_ENABLED` | `intranet/app/pages/uc090-contacte-notificacio-familia.php:11` |
| `SIF_UC090_FAMILY_NOTIFICATION_CONTACT_SECRETARY_ROLES` | `intranet/app/pages/uc090-contacte-notificacio-familia.php:19` |
| `SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_DEV_ENABLED` | `intranet/app/pages/uc090-recuperar-notificacio-familia.php:14` |
| `SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_SECRETARY_ROLES` | `intranet/app/pages/uc090-recuperar-notificacio-familia.php:24` |
| `SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED` | `intranet/app/pages/uc090-mandat-pagador-familia.php:15`; `intranet/app/pages/uc090-revisio-pagadors-familia.php:121`; `intranet/app/pages/uc090-repartiment-pagadors.php:13` |
| `SIF_UC090_FAMILY_OWNER_ALLOCATION_SECRETARY_ROLES` | `intranet/app/pages/uc090-repartiment-pagadors.php:23` |
| `SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED` | `intranet/app/pages/uc090-mandat-pagador-familia.php:14`; `intranet/app/pages/uc090-repartiment-pagadors.php:216` |
| `SIF_UC090_FAMILY_PAYER_MANDATE_SECRETARY_ROLES` | `intranet/app/pages/uc090-mandat-pagador-familia.php:25` |
| `SIF_UC090_FAMILY_PAYER_REVIEW_DEV_ENABLED` | `intranet/app/pages/uc090-rectificatives-familia.php:192`; `intranet/app/pages/uc090-revisio-pagadors-familia.php:13` |
| `SIF_UC090_FAMILY_PAYER_REVIEW_SECRETARY_ROLES` | `intranet/app/pages/uc090-revisio-pagadors-familia.php:23` |
| `SIF_UC090_FAMILY_REFUND_SETTLEMENT_DEV_ENABLED` | `intranet/app/pages/uc090-liquidacio-devolucio-familia.php:14` |
| `SIF_UC090_FAMILY_REFUND_SETTLEMENT_SECRETARY_ROLES` | `intranet/app/pages/uc090-liquidacio-devolucio-familia.php:24` |
| `SIF_UC090_FAMILY_SCOPE_DEV_ENABLED` | `intranet/app/pages/uc090-rectificatives-familia.php:13`; `intranet/app/pages/uc090-repartiment-fiscal.php:13`; `intranet/app/pages/uc090-familia-factures.php:8` |
| `SIF_UC090_FAMILY_SCOPE_SECRETARY_ROLES` | `intranet/app/pages/uc090-familia-factures.php:12` |
| `SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED` | `intranet/app/pages/uc090-pla-liquidacio-familia.php:13` |
| `SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_SECRETARY_ROLES` | `intranet/app/pages/uc090-pla-liquidacio-familia.php:23` |
| `SIF_UC090_FISCAL_DEV_ENABLED` | `intranet/app/UC090SecretaryFiscalAccess.php:10` |
| `SIF_UC090_FISCAL_SECRETARY_ROLES` | `intranet/app/UC090SecretaryFiscalAccess.php:19` |
| `SIF_UC090_INTAKE_DEV_ENABLED` | `intranet/app/UC090SecretaryRequestAccess.php:11` |
| `SIF_UC090_NOTIFICATION_RECONCILIATION_DEV_ENABLED` | `intranet/app/pages/uc090-correccio-fiscal.php:62`; `intranet/app/pages/uc090-recuperar-notificacio.php:11` |
| `SIF_UC090_NOTIFICATION_RECONCILIATION_SECRETARY_ROLES` | `intranet/app/pages/uc090-recuperar-notificacio.php:18` |
| `SIF_UC090_PAYER_ADMIN_DEV_ENABLED` | `intranet/app/UC090SecretaryPayerAccess.php:11`; `intranet/app/pages/uc090-correccio-fiscal.php:53` |
| `SIF_UC090_PAYER_ADMIN_SECRETARY_ROLES` | `intranet/app/UC090SecretaryPayerAccess.php:20` |
| `SIF_UC090_PRICE_DEV_ENABLED` | `intranet/app/UC090SecretaryPriceAccess.php:11` |
| `SIF_UC090_PRICE_SECRETARY_ROLES` | `intranet/app/UC090SecretaryPriceAccess.php:30` |
| `SIF_UC090_PROOF_DEV_ENABLED` | `intranet/app/UC090SecretaryProofAccess.php:11` |
| `SIF_UC090_PROOF_SECRETARY_ROLES` | `intranet/app/UC090SecretaryProofAccess.php:30` |
| `SIF_UC090_REFUND_SETTLEMENT_DEV_ENABLED` | `intranet/app/UC090SecretaryRefundAccess.php:11`; `intranet/app/pages/uc090-correccio-fiscal.php:59` |
| `SIF_UC090_REFUND_SETTLEMENT_SECRETARY_ROLES` | `intranet/app/UC090SecretaryRefundAccess.php:20` |
| `SIF_UC090_SECRETARY_ROLES` | `intranet/app/UC090SecretaryRequestAccess.php:30` |
| `SIF_UC116_WEB_WRITE_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:96 (comparison only, no password from other channel)` |
| `SIF_USOC_ACADEMIC_MOODLE_DATABASE` | `intranet/config/uc013-academic.env.example:13` |
| `SIF_USOC_ACADEMIC_MOODLE_DSN` | `intranet/config/uc013-academic.env.example:12` |
| `SIF_USOC_ACADEMIC_MOODLE_PASSWORD` | `intranet/config/uc013-academic.env.example:15` |
| `SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_DATABASE` | `intranet/config/uc013-academic.env.example:17` |
| `SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_DSN` | `intranet/config/uc013-academic.env.example:16` |
| `SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_PASSWORD` | `intranet/config/uc013-academic.env.example:19` |
| `SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_USER` | `intranet/config/uc013-academic.env.example:18` |
| `SIF_USOC_ACADEMIC_MOODLE_USER` | `intranet/config/uc013-academic.env.example:14` |
| `SIF_USOC_ACADEMIC_WEB_WRITER_DATABASE` | `intranet/config/uc013-academic.env.example:8` |
| `SIF_USOC_ACADEMIC_WEB_WRITER_DSN` | `intranet/config/uc013-academic.env.example:7` |
| `SIF_USOC_ACADEMIC_WEB_WRITER_PASSWORD` | `intranet/config/uc013-academic.env.example:10` |
| `SIF_USOC_ACADEMIC_WEB_WRITER_USER` | `intranet/config/uc013-academic.env.example:9` |
| `SIF_USOC_CANCELLATION_ACADEMIC_ENABLED` | `intranet/config/uc013-academic.env.example:30`; `intranet/app/UsocCourseChangeAcademicRuntime.php:33` |
| `SIF_USOC_CANCELLATION_ACADEMIC_ROLES` | `intranet/config/uc013-academic.env.example:31`; `intranet/app/UsocCourseChangeAcademicRuntime.php:34`; `intranet/cli/preflight-usoc-cancellation-academic.php:7` |
| `SIF_USOC_CANCELLATION_UI_ENABLED` | `intranet/config/uc013-academic.env.example:32`; `intranet/app/pages/alumnes-usoc-financament.php:274` |
| `SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED` | `intranet/config/uc013-academic.env.example:4`; `intranet/app/UsocCourseChangeAcademicRuntime.php:10`; `intranet/app/pages/alumnes-usoc-financament.php:205` |
| `SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES` | `intranet/config/uc013-academic.env.example:5`; `intranet/app/UsocCourseChangeAcademicRuntime.php:11`; `intranet/cli/preflight-usoc-academic.php:8` |
| `SIF_USOC_COURSE_CHANGE_FISCAL_UI_ENABLED` | `intranet/config/uc013-academic.env.example:24`; `intranet/app/pages/alumnes-usoc-financament.php:214` |
| `SIF_USOC_MENU_ROLES` | `intranet/cli/preflight-sif-usoc-runtime.php:16` |
| `SIF_USOC_UI_ENABLED` | `intranet/cli/preflight-sif-usoc-runtime.php:19`; `intranet/app/ajax/alumnes/sifUsoc.php:11`; `intranet/app/ajax/alumnes/usocFinancament.php:11`; `intranet/app/pages/alumnes-mostrar-alumne.php:173` |
| `SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED` | `intranet/app/ajax/facturacio/sifBloquejarEnllacPagament.php:122` |
| `SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED` | `intranet/app/SifPaymentLinkAdminService.php:143`; `intranet/app/ajax/facturacio/sifBloquejarEnllacPagament.php:182`; `intranet/app/pages/facturacio-sif-bloquejar-enllac.php:45` |
| `WEB_DB_USER` | `intranet/app/TransitionalDedicatedWebWriter.php:94 (comparison only)` |

## Exclusions explícites

No són claus de runtime comú INTRA o tenen una frontera pròpia:

| Clau/candidat | Motiu |
| --- | --- |
| `INTRA_MOODLE_` | prefix dinàmic, no clau; s'autoritzen CURRENT/OLD exactes |
| `INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED` | mode exclusiu TEST/lab; bloqueja login DEV; procés només |
| `PASSWORD_RESET_ENABLED` | comentari abreujat, no clau consumida |
| `PRISMA_ENV` | fallback antic; SIF_ENV és obligatori i autoritatiu |
| `PRISMA_UC130_DOCUMENT_ROOT` | selector de frontera al bootstrap privat UC130, procés/deploy |
| `PRISMA_UC130_OWNER_AUTOLOAD` | selector de codi executable privat, procés/deploy |
| `PRISMA_UC130_OWNER_CONFIGURED` | bootstrap privat de propietari UC130, procés/deploy separat |
| `PRISMA_UC130_RECEIPT_FENCE_CODE` | selector de codi executable privat, procés/deploy |
| `PRISMA_UC130_RUNTIME_FILE` | selector de fitxer PHP privat de bootstrap UC130, procés/deploy |
| `SIF_APP_ROOT` | selector de codi PHP privat; mantenir configuració de procés/deploy |
| `SIF_DB` | prefix PAY, no clau |
| `SIF_DB_DSN` | credencial fiscal UC130 separada, no importar a INI comú |
| `SIF_INTERNAL_API_ALLOW_HTTP` | exclusiu TEST/loopback; no importar a INI del hosting |
| `SIF_RUNTIME_SECRETS_FILE` | selector PAY; només pista del preflight |
| `SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_` | prefix dinàmic, PRE/PROD ja admesos |
| `SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_` | prefix dinàmic, PRE/PROD ja admesos |
| `SIF_UC002_TEST_NOTE_TAG` | exclusiu CLI de proves |
| `SIF_UC002_TEST_PAGE_TAG` | exclusiu CLI de proves |
| `SIF_UC035_GRANT_MAX_TTL_SECONDS` | límit de grant aplicat a PAY; només plantilla, sense consumidor INTRA |
| `SIF_UC076_` | prefix dinàmic, no clau; s'autoritzen tres sufixos exactes |
| `SIF_UC130_COMMERCIAL_DB_DSN` | només plantilla PAY UC130 |
| `SIF_UC130_COMMERCIAL_DB_PASSWORD` | només plantilla PAY UC130 |
| `SIF_UC130_COMMERCIAL_DB_USER` | només plantilla PAY UC130 |
| `SIF_UC130_GRANT_SECRET` | secret del propietari UC130 privat/compartit PAY, no INI comú |
| `SIF_UC130_OWNER_DB_USER` | identitat fiscal propietària, bootstrap UC130 separat |
| `SIF_UC130_PAY_BASE_URL` | bootstrap propietari UC130 separat |
| `SIF_UC130_PAY_DOCUMENT_ROOT` | només plantilla PAY UC130 |
| `SIF_UC130_TERMINAL` | bootstrap propietari UC130 separat |
| `UC090_FAMILY_TRANSPORT_DISABLED` | codi d'error, no variable |
| `WEB_WRITER` | nom de perfil, no variable |
| `INTRA_RUNTIME_SECRETS_FILE` | Selector de procés abans de carregar l'INI, no auto-selecció. |
| `SIF_DB_PASSWORD`, `WEB_DB_PASSWORD`, `UC107_RECOVERY_PORTAL_HMAC_SECRET` | Secrets d'altres fronteres, no provisionar al fitxer INTRA comú. |
| `SIF_UC130_OWNER_DB_DSN/PASSWORD` | Identitat de propietari fiscal del bootstrap privat UC130. |
| Perfils de WEB/PAY sense connexió INTRA | No provisionar els seus passwords a INTRA per comparació. |

## Proves i límits

`php intranet/tests/test-runtime-reconciled-allowlist-no-db.php` valida correspondència fragment/allowlist, absència de valors actius al fragment, exclusions, importació sintètica OFF i precedència. PHP no disponible a l'entorn de treball; prova preparada, no PASS natiu. Manté la regressió de #2244. L'auditoria reconcilia la importació, no certifica que cada consumidor carregui l'INI abans de consultar el seu gate, ni la seva ACL/BD/HTTP. PRE/PROD, permisos i activació NV.


## Addenda 27/12/2026 — controls exclusius PAY

Segons [DEC-INTRA-UC004-CONTACT-PREVIEW-2026-12-27-01](../../00-control/01-governanca/DEC-INTRA-UC004-CONTACT-PREVIEW-2026-12-27-01.md), les sis claus documentades no tenen consumidor INTRA i no es carreguen. Treure-les del fitxer privat INTRA (si hi són), sense canviar-ne el valor a PAY. El diagnòstic agrega només noms; les altres claus desconegudes es continuen indicant amb el codi original. No es modifiquen flags, allowlist ni precedència del procés.
