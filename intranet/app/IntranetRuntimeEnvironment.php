<?php
declare(strict_types=1);

/** Private non-production configuration; no DB connections or implicit activation. */
final class IntranetRuntimeEnvironment
{
    private static ?string $loadedPath = null;

    /** Separate complete connection bundles; a process override must not mix INI credentials. */
    private const LEGACY_CONNECTION_PREFIXES = [
        'INTRA_LEGACY_WEB_DB', 'INTRA_LEGACY_MOODLE_DB', 'INTRA_LEGACY_MOODLE_OLD_DB',
    ];

    /** @return list<string> */
    private static function allowedKeys(): array
    {
        $keys = [
            'SIF_ENV', 'SIF_INTRANET_PREPARED_IDENTITY_ENABLED',
            'SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED',
            'SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256',
            'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
            'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
            'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
        ];
        foreach (['USOC','NOVICE','DISCOUNT','DISCOUNT_PROJECTION','DISCOUNT_INTAKE','DISCOUNT_PAYMENT','MANUAL_UC004','MANUAL_WORKSPACE','MANUAL_UC023','MANUAL_LATER','MANUAL_COLLECTION','MANUAL_SHARED_COLLECTION','MANUAL_SHARED_FISCAL','MANUAL_HISTORICAL_RECEIPT','MANUAL_HISTORICAL_FISCAL','MANUAL_TPV','MANUAL_RECTIFICATION','MANUAL_MAIL','MANUAL_RECOVERY','PAYMENT_PROJECTION_FENCE','PAYMENT_PROJECTION_FENCE_QUALIFIED','MANUAL_UC004_WRITE'] as $scope) {
            foreach (['PRE','PROD'] as $target) $keys[]='SIF_TRANSITIONAL_'.$scope.'_'.$target.'_ENABLED';
        }
        $keys[] = 'SIF_LEGACY_HISTORY_DB_PRE_DATABASE'; // Explicit non-flag PRE historical schema binding.
        foreach (['SIF_LEGACY_INTRANET_DB', 'SIF_LEGACY_DB', 'SIF_LEGACY_HISTORY_DB'] as $prefix) {
            foreach (['DSN', 'USER', 'PASSWORD'] as $suffix) $keys[] = $prefix . '_' . $suffix;
        }
        foreach (self::LEGACY_CONNECTION_PREFIXES as $prefix) {
            foreach (['HOST','NAME','USER','PASSWORD','PORT'] as $suffix) $keys[] = $prefix . '_' . $suffix;
        }
        foreach (['CURRENT','OLD'] as $campus) {
            foreach (['PRE','PROD','TEST'] as $environment) $keys[] = 'INTRA_MOODLE_' . $campus . '_' . $environment . '_DATABASE';
        }
        // Explicit opt-in configuration for the already guarded discount
        // endpoints. These values may only be supplied by the private file or
        // pre-existing process environment, never from public PHP, Git or HTTP.
        // Listing a key does not enable any feature or grant a SIF case right.
        foreach ([
            'SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET',
            'SIF_UC004_TRANSITIONAL_DEV_ENABLED',
            'SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED',
            'SIF_INTERNAL_UC004_URL', 'SIF_INTERNAL_UC004_SIGNED_PATH',
            'SIF_INTERNAL_UC004_DOCUMENT_API_URL', 'SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH',
            'SIF_INTERNAL_NOVICE_PROMOTION_URL', 'SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH',
            'SIF_NOVICE_SECRETARY_DECISION_ENABLED',
            'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED',
            'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED',
            'SIF_NOVICE_WEB_WRITE_DSN', 'SIF_NOVICE_WEB_WRITE_USER', 'SIF_NOVICE_WEB_WRITE_PASSWORD',
            'SIF_INTERNAL_USOC_URL', 'SIF_INTERNAL_USOC_SIGNED_PATH',
            'SIF_UC019_SECRETARIA_DEV_ENABLED', 'SIF_USOC_MANAGE_ROLES',
            'SIF_UC116_SECRETARY_DEV_ENABLED', 'SIF_UC116_SECRETARY_ROLES',
            'SIF_UC116_INTERNAL_URL',
            'SIF_UC020B_SECRETARIA_DEV_ENABLED',
            'SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON',
            'SIF_UC020B_INTAKE_DEV_ENABLED', 'SIF_UC020B_INTAKE_URL',
            'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED',
            'SIF_UC020B_PROJECTION_URL',
            'SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED',
            'SIF_UC116_GRANT_ADMIN_ENABLED', 'SIF_UC116_GRANT_ADMIN_ACTOR',
            'SIF_UC020B_GRANT_ADMIN_ROLE', 'SIF_UC020B_GRANT_ADMIN_KEY_ID',
            'SIF_UC020B_GRANT_ADMIN_SECRET',
        ] as $name) $keys[] = $name;
        // Notification inbox is staged. This allowlist only permits reading
        // operator-owned private configuration; it does not enable a feature.
        foreach ([
            'INTRANET_ALLOWED_ORIGINS',
            'INTRA_COURSE_STATUS_EXECUTION_DEV',
            // Legacy pin is recognized for existing INIs but no longer consumed by CUR010.
            'INTRA_COURSE_STATUS_FACTORY_SHA256',
            'INTRA_COURSE_STATUS_SIF_ROOT', 'INTRA_COURSE_STATUS_SIF_DSN',
            'INTRA_COURSE_STATUS_SIF_USER', 'INTRA_COURSE_STATUS_SIF_PASSWORD',
            'INTRA_COURSE_STATUS_WEB_USER', 'INTRA_COURSE_STATUS_WEB_PASSWORD',
            'INTRA_COURSE_OUTCOME_WRITE_ENABLED', 'INTRA_COURSE_OUTCOME_WRITE_DSN',
            'INTRA_COURSE_OUTCOME_WRITE_USER', 'INTRA_COURSE_OUTCOME_WRITE_PASSWORD',
            'INTRA_GIFT_CARD_RECOVERY_ENABLED',
            'INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED',
            'SIF_UC018_CONFIRMATION_RECOVERY_ROLES',
            'SIF_UC018_RECOVERY_KEY_ID', 'SIF_UC018_RECOVERY_SECRET',
            'INTRA_ERROR_NOTIFICATIONS_ENABLED',
            'INTRA_ERROR_NOTIFICATIONS_SYNC_ENABLED',
            'INTRA_ERROR_NOTIFICATIONS_WEB_SYNC_ENABLED',
            'WEB_ERROR_NOTIFICATIONS_HMAC_SECRET',
            'INTRA_REFUND_INTAKE_ACTOR_DEV',
            'INTRA_PENDING_REFUNDS_DEV', 'INTRA_PENDING_REFUNDS_WRITE_DEV',
            'INTRA_PENDING_REFUNDS_REGISTER_DEV', 'INTRA_PENDING_REFUNDS_RECONCILE_DEV', 'INTRA_PENDING_REFUNDS_NOTICE_SYNC_DEV',
            'SIF_INTERNAL_REFUND_REGISTRATION_API_URL', 'SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH',
            'SIF_REFUND_REGISTRATION_UI_ENABLED',
            'INTRA_PENDING_NOTICE_PREVIEW_ENABLED',
            'INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED',
            'INTRA_PENDING_NOTICE_OBSERVATIONS_DB_DSN',
            'INTRA_PENDING_NOTICE_OBSERVATIONS_DB_USER',
            'INTRA_PENDING_NOTICE_OBSERVATIONS_DB_PASSWORD',
            'INTRA_PENDING_NOTICE_QUEUE_ENABLED',
            'INTRA_PENDING_NOTICE_DB_DSN',
            'INTRA_PENDING_NOTICE_DB_USER',
            'INTRA_PENDING_NOTICE_DB_PASSWORD',
            'INTRA_NOTIFICACIONS_ENABLED',
            'INTRA_NOTIFICACIONS_SIF_ROLS',
            'INTRA_NOTIFICACIONS_WEB_ROLS',
            'INTRA_NOTIFICACIONS_INTRANET_ROLS',
            'INTRA_NOTIFICACIONS_SYNC_ENABLED',
            'INTRA_NOTIFICACIONS_SYNC_WEB_ENABLED',
            'INTRA_NOTIFICACIONS_SYNC_ROLS',
            'INTRA_NOTIFICACIONS_EXPECTED_DB',
            'INTRA_NOTIFICACIONS_EXPECTED_SIF_ENV',
            'INTRA_NOTIFICACIONS_ALLOWED_SIF_HOST',
            'SIF_INTERNAL_INCIDENTS_URL',
            'SIF_INTERNAL_INCIDENT_SIGNED_PATH',
            'SIF_INTERNAL_SYNC_ROLES',
            'SIF_INTERNAL_SYNC_ACTOR',
            'SIF_INTERNAL_API_URL',
            'SIF_INTERNAL_API_SIGNED_PATH',
            'INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED',
            'INTRA_INDEPENDENT_ENTITY_WRITE_DEV_ENABLED',
            'INTRA_MANUAL_ENTITY_WRITE_DSN',
            'INTRA_MANUAL_ENTITY_WRITE_USER',
            'INTRA_MANUAL_ENTITY_WRITE_PASSWORD',
            'INTRA_STUDENT_NOTES_WRITE_DSN', 'INTRA_STUDENT_NOTES_WRITE_USER', 'INTRA_STUDENT_NOTES_WRITE_PASSWORD',
        ] as $name) $keys[] = $name;
        foreach ([
            'INTRANET_ACCESS_MANAGER_ENABLED',
            'INTRANET_ACCESS_MANAGER_WRITE_ENABLED',
            'INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED',
            'INTRANET_ACCESS_MANAGER_DB_DSN',
            'INTRANET_ACCESS_MANAGER_DB_USER',
            'INTRANET_ACCESS_MANAGER_DB_PASSWORD',
            // UC107 secretary recovery: isolated WEB HMAC, never the Moodle key.
            'UC107_CONFIRMATION_RECOVERY_ENABLED',
            'UC107_CONFIRMATION_RECOVERY_STAFF_ROLES',
            'UC107_RECOVERY_SECRETARY_HMAC_SECRET',
            // Private code root used by the signed secretary handoff.
            'PRISMA_COURSE_ACCESS_CODE_ROOT',
            'INTRA_EDUCATION_REPORTS_WRITE_ENABLED',
            'INTRA_EDUCATION_REPORTS_WEB_WRITE_DSN',
            'INTRA_EDUCATION_REPORTS_WEB_WRITE_USER',
            'INTRA_EDUCATION_REPORTS_WEB_WRITE_PASSWORD',
        ] as $name) $keys[] = $name;
        foreach (['HOST', 'NAME', 'USER', 'PASSWORD', 'PORT', 'SOCKET'] as $suffix) {
            $keys[] = 'GESTIO_ADMIN_DB_' . $suffix;
        }
        // DEC-INTRA-RUNTIME-ALLOWLIST-2026-12-25-01: explicit audited INTRA consumers.
        // Admission is not activation: no default value, no prefix wildcard.
        // Process-only deployment selectors, foreign secrets and test-only
        // gates remain excluded. See config/runtime-reconciled.private.example.ini.
        foreach ([
            // Altres controls i metadades.
            'INTRANET_LEGACY_RECOVERY_EXPECTED_HOST',
            'INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED',
            'INTRA_COURSE_TERMS_DEV',
            'INTRA_COURSE_CHANGE_2007_DEV',
            'INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY',
            'SIF_TRANSITIONAL_COURSE_CHANGE_API_URL',
            'SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER',
            'SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD',
            'PRISMA_UC130_ENABLED',
            'PRISMA_UC130_WEB_UC107_URL',
            'SIF_BLOCK_LEGACY_INVOICE_MUTATIONS',
            'SIF_BUSINESS_TIMEZONE',
            'SIF_CREDIT_CREATION_UI_ENABLED',
            'SIF_DB_USER',
            'SIF_GROUP_SCHOOL_ADMIN_ENABLED',
            'SIF_NOVICE_PROMOTION_UI_ENABLED',
            'SIF_REDSYS_COURSE_CUTOVER_ENABLED',
            'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED',
            'SIF_REDSYS_WEB_WRITER_USER',
            'SIF_STUDENT_ECONOMIC_READ_ENABLED',
            'SIF_UC116_WEB_WRITE_USER',
            'WEB_DB_USER',
            // Identitat, consulta informació i Moodle.
            'INTRA_ACADEMIC_IDENTITY_AUDIT_KEY',
            'INTRA_ACADEMIC_IDENTITY_DEV_DSN',
            'INTRA_ACADEMIC_IDENTITY_DEV_PASSWORD',
            'INTRA_ACADEMIC_IDENTITY_DEV_USER',
            'INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED',
            'INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED',
            'INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED',
            'INTRA_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED',
            'INTRA_ACADEMIC_PROJECTION_AUDIT_KEY',
            'INTRA_ACADEMIC_PROJECTION_DEV_DSN',
            'INTRA_ACADEMIC_PROJECTION_DEV_PASSWORD',
            'INTRA_ACADEMIC_PROJECTION_DEV_USER',
            'INTRA_ACADEMIC_LINKED_DEV_DSN',
            'INTRA_ACADEMIC_LINKED_DEV_USER',
            'INTRA_ACADEMIC_LINKED_DEV_PASSWORD',
            'INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET',
            'INTRA_CONSULTA_INFO_EDIT_DEV',
            'INTRA_MOODLE_CURRENT_DEV_DATABASE',






            'INTRA_MOODLE_OLD_DEV_DATABASE',
            // Baixes.
            'INTRA_INDIVIDUAL_SPECIALIST_FACTORY_SHA256',
            'SIF_PENDING_REFUNDS_DEV','SIF_PENDING_REFUNDS_WRITE_DEV','SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV',
            'INTRA_CANCELLATION_2008_DEV',
            'INTRA_CANCELLATION_2008_PAID',
            'INTRA_CANCELLATION_2008_QA',
            'SIF_ENROLLMENT_CANCELLATION_API_URL',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_DATABASE',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_DSN',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_PASSWORD',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_DATABASE',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_DSN',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_PASSWORD',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_PREVIOUS_USER',
            'SIF_ENROLLMENT_CANCELLATION_MOODLE_USER',
            'SIF_ENROLLMENT_CANCELLATION_UI_ENABLED',
            'SIF_ENROLLMENT_CANCELLATION_WEB_DATABASE',
            'SIF_ENROLLMENT_CANCELLATION_WEB_DSN',
            'SIF_ENROLLMENT_CANCELLATION_WEB_PASSWORD',
            'SIF_ENROLLMENT_CANCELLATION_WEB_USER',
            // Factura manual.
            'INTRA_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED',
            'INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED',
            'INTRA_MANUAL_LINKED_INVOICE_MAIL_ENABLED',
            'INTRA_MANUAL_LINKED_UC023_DEV_ENABLED',
            'INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED',
            'INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED',
            'INTRA_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED',
            'INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED',
            'INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED',
            'INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED',
            // Notificacions, panell i QA SMTP.
            'INTRA_NOTIFICATION_DB_DSN',
            'INTRA_NOTIFICATION_DB_PASSWORD',
            'INTRA_NOTIFICATION_DB_USER',
            'INTRA_NOTIFICATION_RECIPIENT_ROLE_IDS',
            'SIF_DEV_SMTP_TEST_RECIPIENT',
            'SIF_INTRANET_INCIDENT_PANEL_ENABLED',
            'SIF_NOTIFICATION_SMTP_ENABLED',
            'SIF_NOTIFICATION_SYNC_ACTOR_ID',
            'SIF_NOTIFICATION_SYNC_ACTOR_ROLES',
            'SIF_PANEL_INCIDENTS_PATH',
            'SIF_PANEL_INCIDENTS_URL',
            'SIF_PANEL_LAUNCH_KEY_ID',
            'SIF_PANEL_LAUNCH_SECRET',
            'SIF_PANEL_VERSIONS_PATH',
            'SIF_PANEL_VERSIONS_URL',
            // Pagaments, TPV, devolucions, morosos i pagadors.
            'INTRA_PAYER_DIRECTORY_WRITE_DEV',
            'INTRA_PAYER_V2_DEV',
            'INTRA_PAYER_V2_WRITE_DEV',
            'INTRA_PAYMENT_AUDIT_DEV',
            'INTRA_PAYMENT_AUDIT_SECRET',
            'INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV',
            'INTRA_PENDING_REFUNDS_RECOVERY_DEV',
            'INTRA_PENDING_REFUNDS_RETENTION_DEV',
            'INTRA_TPV_RECONCILE_DEV_ENABLED',
            'SIF_CLAIM_PAYMENT_UI_ENABLED',
            'SIF_CLAIM_WEB_WRITER_USER',
            'SIF_PAYMENT_ACADEMIC_REVISION_ENABLED',
            'SIF_PAYMENT_ACCESS_OTP_ENABLED',
            'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
            'SIF_PAYMENT_API_URL',
            'SIF_PAYMENT_LINK_BLOCK_API_URL',
            'SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES',
            'SIF_PAYMENT_RECONCILIATION_API_URL',
            'SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED',
            'SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED',
            // UC fiscals i lectura de factures.
            'SIF_AEAT_READ_ROLES',
            'SIF_INVOICE_FULL_READ_ROLES',
            'SIF_INVOICE_MINIMAL_READ_ROLES',
            'SIF_UC001_APPROVED_JS_BLOB',
            'SIF_UC001_INVOICE_PAGE_ENABLED',
            'SIF_UC002_LEGACY_MODAL_READ_ENABLED',
            'SIF_UC002_NOTE_MODAL_EDITOR_ENABLED',
            'SIF_UC002_WEB_NOTE_WRITER_DSN',
            'SIF_UC002_WEB_NOTE_WRITER_PASSWORD',
            'SIF_UC002_WEB_NOTE_WRITER_USER',
            'SIF_UC002_WEB_NOTICE_READER_USER',
            'SIF_UC002_WEB_WRITER_USER',
            'SIF_UC005_RECTIFICATION_UI_ENABLED',
            'SIF_UC007_QUERY_ENABLED',
            'SIF_UC020B_WEB_WRITE_USER',
            'SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED',
            'SIF_UC030_HEAD_REVIEW_ROLES',
            'SIF_UC030_HEAD_REVIEW_UI_ENABLED',
            'SIF_UC035_AUDITOR_READ_ROLES',
            'SIF_UC035_GRANTS_ENABLED',
            'SIF_UC035_GRANT_MANAGE_ROLES',
            'SIF_UC035_INTERNAL_READ_ROLES',
            'SIF_UC035_READ_ENABLED',
            'SIF_UC042_ECONOMIC_UI_ENABLED',
            'SIF_UC044_READ_ROLES',
            'SIF_UC044_UI_ENABLED',
            'SIF_UC044_WRITE_ROLES',
            'SIF_UC047_WEB_WRITE_USER',
            'SIF_UC074_TREATMENT_UI_ENABLED',
            'SIF_UC074_WORKFLOW_UI_ENABLED',
            'SIF_UC075_ANULACIO_REASON_CODES',
            'SIF_UC075_APPROVAL_ROLES',
            'SIF_UC075_EXECUTION_ROLES',
            'SIF_UC075_INTRANET_ENABLED',
            'SIF_UC076_APPROVAL_ROLES',
            'SIF_UC076_EXECUTION_ROLES',
            'SIF_UC076_INTRANET_ENABLED',
            'SIF_UC076_SUBSANACIO_REASON_CODES',
            'SIF_UC080_DOCUMENT_ENABLED',
            // Transport signat i endpoints PAY.
            'SIF_BANK_RECEIPT_API_URL',
            'SIF_COURSE_CHANGE_API_URL',
            'SIF_COURSE_CHANGE_MANAGE_API_URL',
            'SIF_CREDIT_APPLY_API_URL',
            'SIF_GROUP_SCHOOL_ADMIN_API_URL',
            'SIF_INTERNAL_AEAT_OPERATIONS_SIGNED_PATH',
            'SIF_INTERNAL_AEAT_URL',
            'SIF_INTERNAL_BANK_RECEIPT_SIGNED_PATH',
            'SIF_INTERNAL_COURSE_CHANGE_MANAGE_SIGNED_PATH',
            'SIF_INTERNAL_COURSE_CHANGE_SIGNED_PATH',
            'SIF_INTERNAL_CREDIT_APPLY_SIGNED_PATH',
            'SIF_INTERNAL_CREDIT_CREATION_API_URL',
            'SIF_INTERNAL_CREDIT_CREATION_SIGNED_PATH',
            'SIF_INTERNAL_DOCUMENT_API_URL',
            'SIF_INTERNAL_DOCUMENT_SIGNED_PATH',
            'SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH',
            'SIF_INTERNAL_FISCAL_AUDIT_GRANTS_URL',
            'SIF_INTERNAL_FISCAL_AUDIT_URL',
            'SIF_INTERNAL_GROUP_SCHOOL_ADMIN_SIGNED_PATH',
            'SIF_INTERNAL_INSTALLMENT_SIGNED_PATH',
            'SIF_INTERNAL_INSTALLMENT_URL',
            'SIF_INTERNAL_INVOICE_ISSUE_SIGNED_PATH',
            'SIF_INTERNAL_LEGACY_RECOVERY_SIGNED_PATH',
            'SIF_INTERNAL_PAYMENT_LINK_BLOCK_SIGNED_PATH',
            'SIF_INTERNAL_PAYMENT_RECONCILIATION_SIGNED_PATH',
            'SIF_INTERNAL_PAYMENT_SIGNED_PATH',
            'SIF_INTERNAL_QUERY_API_URL',
            'SIF_INTERNAL_RECTIFICATION_SIGNED_PATH',
            'SIF_INTERNAL_SHARED_PREVIEW_SIGNED_PATH',
            'SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH',
            'SIF_INTERNAL_UC074_API_URL',
            'SIF_INTERNAL_UC074_SIGNED_PATH',
            'SIF_INTERNAL_USOC_EXPECTED_HOST',
            'SIF_INVOICE_ISSUE_API_URL',
            'SIF_RECTIFICATION_API_URL',
            'SIF_SHARED_PREVIEW_API_URL',
            'SIF_STUDENT_ECONOMIC_API_URL',
            'SIF_UC030_HEAD_REVIEW_API_URL',
            'SIF_UC044_API_URL',
            // Frontera transitoria i comptes dedicats.
            'SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD',
            'SIF_TRANSITIONAL_CERTIFICATE_DEV_USER',
            'SIF_TRANSITIONAL_EQUAL_CHANGE_DEV_PASSWORD',
            'SIF_TRANSITIONAL_EQUAL_CHANGE_DEV_USER',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_DEV_PASSWORD',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_DEV_USER',
            'SIF_TRANSITIONAL_USOC_CHANGE_DEV_PASSWORD',
            'SIF_TRANSITIONAL_USOC_CHANGE_DEV_USER',
            'SIF_TRANSITIONAL_CANCELLATION_DEV_USER',
            'SIF_TRANSITIONAL_CANCELLATION_DEV_PASSWORD',
            'SIF_TRANSITIONAL_CANCELLATION_PRE_USER',
            'SIF_TRANSITIONAL_CANCELLATION_PRE_PASSWORD',
            'SIF_TRANSITIONAL_CERTIFICATE_PRE_PASSWORD',
            'SIF_TRANSITIONAL_CERTIFICATE_PRE_USER',
            'SIF_TRANSITIONAL_CERTIFICATE_PROD_PASSWORD',
            'SIF_TRANSITIONAL_CERTIFICATE_PROD_USER',
            'SIF_TRANSITIONAL_EQUAL_CHANGE_PRE_PASSWORD',
            'SIF_TRANSITIONAL_EQUAL_CHANGE_PRE_USER',
            'SIF_TRANSITIONAL_EQUAL_CHANGE_PROD_PASSWORD',
            'SIF_TRANSITIONAL_EQUAL_CHANGE_PROD_USER',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_PRE_PASSWORD',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_PRE_USER',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_PROD_PASSWORD',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_PROD_USER',
            'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV',
            'SIF_TRANSITIONAL_USOC_CHANGE_PRE_PASSWORD',
            'SIF_TRANSITIONAL_USOC_CHANGE_PRE_USER',
            'SIF_TRANSITIONAL_USOC_CHANGE_PROD_PASSWORD',
            'SIF_TRANSITIONAL_USOC_CHANGE_PROD_USER',
            // Descomptes i família UC090.
            'SIF_UC090_APPROVAL_DEV_ENABLED',
            'SIF_UC090_APPROVAL_SECRETARY_ROLES',
            'SIF_UC090_CHOICE_OPEN_DEV_ENABLED',
            'SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED',
            'SIF_UC090_CREDIT_SETTLEMENT_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_CREDIT_SETTLEMENT_DEV_ENABLED',
            'SIF_UC090_FAMILY_CREDIT_SETTLEMENT_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_FISCAL_DEV_ENABLED',
            'SIF_UC090_FAMILY_FISCAL_EXECUTE_DEV_ENABLED',
            'SIF_UC090_FAMILY_FISCAL_EXECUTE_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_FISCAL_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_NOTIFICATION_CONTACT_DEV_ENABLED',
            'SIF_UC090_FAMILY_NOTIFICATION_CONTACT_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_DEV_ENABLED',
            'SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED',
            'SIF_UC090_FAMILY_OWNER_ALLOCATION_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED',
            'SIF_UC090_FAMILY_PAYER_MANDATE_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_PAYER_REVIEW_DEV_ENABLED',
            'SIF_UC090_FAMILY_PAYER_REVIEW_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_REFUND_SETTLEMENT_DEV_ENABLED',
            'SIF_UC090_FAMILY_REFUND_SETTLEMENT_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_SCOPE_DEV_ENABLED',
            'SIF_UC090_FAMILY_SCOPE_SECRETARY_ROLES',
            'SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED',
            'SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_SECRETARY_ROLES',
            'SIF_UC090_FISCAL_DEV_ENABLED',
            'SIF_UC090_FISCAL_SECRETARY_ROLES',
            'SIF_UC090_INTAKE_DEV_ENABLED',
            'SIF_UC090_NOTIFICATION_RECONCILIATION_DEV_ENABLED',
            'SIF_UC090_NOTIFICATION_RECONCILIATION_SECRETARY_ROLES',
            'SIF_UC090_PAYER_ADMIN_DEV_ENABLED',
            'SIF_UC090_PAYER_ADMIN_SECRETARY_ROLES',
            'SIF_UC090_PRICE_DEV_ENABLED',
            'SIF_UC090_PRICE_SECRETARY_ROLES',
            'SIF_UC090_PROOF_DEV_ENABLED',
            'SIF_UC090_PROOF_SECRETARY_ROLES',
            'SIF_UC090_REFUND_SETTLEMENT_DEV_ENABLED',
            'SIF_UC090_REFUND_SETTLEMENT_SECRETARY_ROLES',
            'SIF_UC090_SECRETARY_ROLES',
            // USOC.
            'SIF_USOC_ACADEMIC_MOODLE_DATABASE',
            'SIF_USOC_ACADEMIC_MOODLE_DSN',
            'SIF_USOC_ACADEMIC_MOODLE_PASSWORD',
            'SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_DATABASE',
            'SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_DSN',
            'SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_PASSWORD',
            'SIF_USOC_ACADEMIC_MOODLE_PREVIOUS_USER',
            'SIF_USOC_ACADEMIC_MOODLE_USER',
            'SIF_USOC_ACADEMIC_WEB_WRITER_DATABASE',
            'SIF_USOC_ACADEMIC_WEB_WRITER_DSN',
            'SIF_USOC_ACADEMIC_WEB_WRITER_PASSWORD',
            'SIF_USOC_ACADEMIC_WEB_WRITER_USER',
            'SIF_USOC_CANCELLATION_ACADEMIC_ENABLED',
            'SIF_USOC_CANCELLATION_ACADEMIC_ROLES',
            'SIF_USOC_CANCELLATION_UI_ENABLED',
            'SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED',
            'SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES',
            'SIF_USOC_COURSE_CHANGE_FISCAL_UI_ENABLED',
            'SIF_USOC_MENU_ROLES',
            'SIF_USOC_UI_ENABLED',
        ] as $name) $keys[] = $name;
        return $keys;
    }

    /**
     * Default on hosting: sibling of public/, private/config/runtime-secrets.ini.
     * An explicit path is trusted operator configuration, never request input.
     * Existing process environment wins. Missing default files are tolerated for
     * existing env-based/local setups; consumers retain their own validation.
     */
    public static function load(?string $file = null): bool
    {
        $explicit = $file ?? getenv('INTRA_RUNTIME_SECRETS_FILE');
        if ($explicit !== false && (!is_string($explicit) || trim($explicit) === '')) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_PATH_INVALID', 503);
        }
        $candidate = is_string($explicit) ? $explicit
            : dirname(__DIR__) . '/private/config/runtime-secrets.ini';
        // The DEV login interprets host-configured relative paths from public/.
        // Gateways and legacy includes may subsequently chdir into app/root.
        // Keep the explicit method argument's contract for tests/tools.
        if ($file === null && is_string($explicit) && !str_starts_with($candidate, '/')
            && in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)) {
            $candidate = dirname(__DIR__) . '/public/' . $candidate;
        }
        // Revalidate replacements made by FTP/another process, including symlinks.
        // A cached private realpath must not authorize a now-public target.
        clearstatcache(true);
        if (!is_file($candidate)) {
            if (is_string($explicit)) throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_MISSING', 503);
            return false;
        }
        $path = realpath($candidate);
        if ($path === false || !is_readable($path)) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_UNREADABLE', 503);
        }
        $roots = [realpath(__DIR__), realpath(dirname(__DIR__) . '/public')];
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        if (is_string($documentRoot) && $documentRoot !== '') {
            $root = realpath($documentRoot);
            if ($root === false) throw new RuntimeException('INTRA_RUNTIME_WEBROOT_UNKNOWN', 503);
            $roots[] = $root;
        }
        foreach ($roots as $root) {
            if ($root !== false && ($path === $root || str_starts_with($path, rtrim($root, '/') . '/'))) {
                throw new RuntimeException('INTRA_RUNTIME_FILE_MUST_BE_PRIVATE', 503);
            }
        }
        if (self::$loadedPath !== null) {
            if (self::$loadedPath !== $path) throw new RuntimeException('INTRA_RUNTIME_PATH_CHANGED', 503);
            return true;
        }
        $size = @filesize($path);
        if (!function_exists('putenv') || !is_int($size) || $size > 65536) {
            throw new RuntimeException('INTRA_RUNTIME_LOAD_UNAVAILABLE', 503);
        }
        $contents = @file_get_contents($path, false, null, 0, 65537);
        if (!is_string($contents) || strlen($contents) > 65536 || str_contains($contents, "\0")) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_UNREADABLE', 503);
        }
        // Flat INI only; PHP's last-key-wins behavior must not mask duplicate keys.
        $seen = [];
        $quotedValues = [];
        $allowed = array_fill_keys(self::allowedKeys(), true);
        foreach (preg_split('/\r\n|\n|\r/', $contents) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, ';')) continue;
            if (preg_match('/^([A-Z][A-Z0-9_]*)\s*=/', $line, $match) !== 1) {
                throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
            }
            if (isset($seen[$match[1]])) {
                @error_log('INTRA_RUNTIME_DUPLICATE_KEY name=' . substr($match[1], 0, 128));
                throw new RuntimeException('INTRA_RUNTIME_KEYS_DUPLICATED', 503);
            }
            $seen[$match[1]] = true;
            // PHP's INI parser can tolerate an unterminated quote. Reject it
            // explicitly instead of installing a silently truncated credential.
            $syntax = ltrim(substr($line, strpos($line, '=') + 1));
            if (str_starts_with($syntax, '"')) {
                $closing = null;
                $escaped = false;
                for ($i = 1; $i < strlen($syntax); ++$i) {
                    if ($escaped) { $escaped = false; continue; }
                    if ($syntax[$i] === '\\') { $escaped = true; continue; }
                    if ($syntax[$i] === '"') { $closing = $i; break; }
                }
                $tail = $closing === null ? '' : trim(substr($syntax, $closing + 1));
                if ($closing === null || ($tail !== '' && !str_starts_with($tail, ';'))) {
                    throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
                }
                // Decode only INI quote/backslash escapes. INI_SCANNER_RAW
                // deliberately avoids interpolation but retains these escapes.
                $body = substr($syntax, 1, $closing - 1);
                $decoded = '';
                for ($i = 0; $i < strlen($body); ++$i) {
                    if ($body[$i] === '\\' && $i + 1 < strlen($body)
                        && in_array($body[$i + 1], ['\\', '"'], true)) ++$i;
                    $decoded .= $body[$i];
                }
                $quotedValues[$match[1]] = $decoded;
            } elseif (str_contains($syntax, '"') || str_starts_with($syntax, "'")) {
                throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
            }
        }
        try {
            $values = @parse_ini_string($contents, false, INI_SCANNER_RAW);
        } catch (Throwable $ignored) {
            throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
        }
        if (!is_array($values) || array_diff_key($seen, $values) !== [] || array_diff_key($values, $seen) !== []) {
            throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
        }
        foreach ($quotedValues as $name => $value) $values[$name] = $value;
        foreach ($values as $name => $value) {
            if (!is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new RuntimeException('INTRA_RUNTIME_VALUE_INVALID', 503);
            }
        }
        if (!isset($values['SIF_ENV']) || $values['SIF_ENV'] === '') {
            @error_log('INTRA_RUNTIME_REQUIRED_KEY_MISSING name=SIF_ENV');
            throw new RuntimeException('INTRA_RUNTIME_REQUIRED_KEY_MISSING', 503);
        }
        if (!in_array($values['SIF_ENV'], ['development', 'test', 'preproduction'], true)
            && !($values['SIF_ENV']==='production'&&getenv('SIF_ENV')==='production')) {
            throw new RuntimeException('INTRA_RUNTIME_DEV_FILE_REQUIRED', 503);
        }
        $existingMode = getenv('SIF_ENV');
        if ($existingMode !== false && $existingMode !== $values['SIF_ENV']) {
            throw new RuntimeException('INTRA_RUNTIME_ENVIRONMENT_CONFLICT', 503);
        }
        // All lines must still be valid and unique, but extra keys never become
        // process variables. Keep the existing allowlist and every feature gate.
        $unknown = array_diff_key($values, $allowed);
        // These are PAY-owned controls, not aliases or INTRA flags. Report
        // misplaced names once per bootstrap, never import their values.
        $payOnly = ['SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED','SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED',
            'SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED','SIF_PAYMENT_RECONCILE_ROLES',
            'SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED','SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED'];
        $misplaced=array_values(array_intersect($payOnly,array_keys($unknown)));
        if ($misplaced!==[]) {
            @error_log('INTRA_RUNTIME_PAY_ONLY_KEYS_IGNORED names='.implode(',',$misplaced));
            $unknown=array_diff_key($unknown,array_flip($misplaced));
        }
        foreach (array_slice(array_keys($unknown), 0, 20) as $name) {
            @error_log('INTRA_RUNTIME_UNKNOWN_KEY_IGNORED name=' . substr($name, 0, 128));
        }
        if (count($unknown) > 20) {
            @error_log('INTRA_RUNTIME_UNKNOWN_KEYS_ADDITIONAL count=' . (count($unknown) - 20));
        }
        $values = array_intersect_key($values, $allowed);
        // Process configuration wins as a whole bundle. A partial override remains
        // incomplete and fails only when its legacy connector is requested.
        $bundles = [];
        foreach (self::LEGACY_CONNECTION_PREFIXES as $prefix) {
            $bundles[] = array_map(static fn(string $suffix): string => $prefix . '_' . $suffix,
                ['HOST','NAME','USER','PASSWORD','PORT']);
        }
        $bundles[] = ['INTRA_COURSE_STATUS_WEB_USER','INTRA_COURSE_STATUS_WEB_PASSWORD'];
        // Legacy UC071 dedicated pair is retained as tolerated configuration for
        // older releases; UC071 INTRA now reuses the atomic INTRA_LEGACY_WEB_DB bundle.
        $bundles[] = ['SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER',
            'SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD'];
        $bundles[] = ['GESTIO_ADMIN_DB_HOST','GESTIO_ADMIN_DB_NAME','GESTIO_ADMIN_DB_USER',
            'GESTIO_ADMIN_DB_PASSWORD','GESTIO_ADMIN_DB_PORT','GESTIO_ADMIN_DB_SOCKET'];
        // Only group DSNs already admitted by the explicit allowlist, including dedicated writers.
        foreach (array_keys($allowed) as $key) {
            if (!str_ends_with($key, '_DSN')) continue;
            $prefix = substr($key, 0, -4);
            if (isset($allowed[$prefix . '_USER'], $allowed[$prefix . '_PASSWORD'])) {
                $bundle = [$key, $prefix . '_USER', $prefix . '_PASSWORD'];
                if ($prefix === 'SIF_LEGACY_HISTORY_DB') $bundle[] = 'SIF_LEGACY_HISTORY_DB_PRE_DATABASE';
                $bundles[] = $bundle;
            }
        }
        foreach ($bundles as $bundle) {
            if (array_filter($bundle, static fn(string $key): bool => getenv($key) !== false) !== []) {
                foreach ($bundle as $key) unset($values[$key]);
            }
        }
        // Validate everything before the first putenv. Never print or log values.
        $installed = [];
        try {
            foreach ($values as $name => $value) {
                // FastCGI may export an empty placeholder for the QA mailbox.
                // An explicitly configured private value is usable only for this
                // address; the SMTP enable flag and nonempty process overrides
                // retain their precedence. No default recipient is installed.
                $existing = getenv($name);
                // Inspect only the two non-secret UC001 release-pin keys. A
                // differing process value still wins: no implicit approval.
                if ($values['SIF_ENV']==='development' && $existing!==false && $existing!==$value
                    && in_array($name,['SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB','SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'],true)) {
                    @error_log('INTRA_RUNTIME_READ_PIN_SHADOWED key='.$name);
                }
                if ($existing !== false && !($name==='SIF_DEV_SMTP_TEST_RECIPIENT' && trim($existing)==='')) continue;
                if (!putenv($name . '=' . $value)) throw new RuntimeException('INTRA_RUNTIME_EXPORT_FAILED', 503);
                $installed[] = $name;
            }
        } catch (Throwable $ignored) {
            foreach ($installed as $name) putenv($name);
            throw new RuntimeException('INTRA_RUNTIME_EXPORT_FAILED', 503);
        }
        self::$loadedPath = $path;
        return true;
    }
}

