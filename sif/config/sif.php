<?php

require_once __DIR__ . '/load-runtime-secrets.php';
require_once dirname(__DIR__) . '/src/Service/FiscalRuntimeFlags.php';

// TEST/local fixtures remain supported. Deployed DEV/PRE/PROD never fall
// back to credentials intended for sif_test.
$sifEnvironment = strtolower(trim((string) (getenv('SIF_ENV') ?: 'local')));
$allowLocalFixtureFallback = in_array($sifEnvironment, ['local', 'test'], true);


$resolveRuntimePath = static function (string $path): string {
    $path = trim($path);
    if ($path === '') {
        return '';
    }

    $path = str_replace('\\', '/', $path);
    $isAbsolute = str_starts_with($path, '/')
        || preg_match('/^[A-Za-z]:\//D', $path) === 1;

    if (!$isAbsolute) {
        $path = str_replace('\\', '/', dirname(__DIR__)) . '/' . $path;
    }

    $prefix = '';
    if (preg_match('/^[A-Za-z]:\//D', $path) === 1) {
        $prefix = substr($path, 0, 3);
        $path = substr($path, 3);
    } elseif (str_starts_with($path, '/')) {
        $prefix = '/';
        $path = ltrim($path, '/');
    }

    $segments = [];
    foreach (explode('/', $path) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            if ($segments !== []) {
                array_pop($segments);
            }
            continue;
        }
        $segments[] = $segment;
    }

    return $prefix . implode(DIRECTORY_SEPARATOR, $segments);
};


/**
 * Queue retry policy must not turn an explicitly configured zero or malformed
 * value into a default. Both the AEAT worker and UC-054 preflights share these
 * values; reject inconsistent values before any transport or DB access.
 */
$positiveAeatRetrySetting = static function (string $name, int $default): int {
    $raw = getenv($name);
    if ($raw === false) {
        return $default;
    }
    if ($raw === '' || !ctype_digit($raw)) {
        throw new InvalidArgumentException('Invalid AEAT queue retry setting.');
    }
    $digits = ltrim($raw, '0');
    $limit = (string) PHP_INT_MAX;
    if ($digits === '' || strlen($digits) > strlen($limit)
        || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
        throw new InvalidArgumentException('Invalid AEAT queue retry setting.');
    }
    return (int) $digits;
};

$configuration = [
    'env' => getenv('SIF_ENV') ?: 'local',
    'db' => [
        'dsn' => getenv('SIF_DB_DSN')
            ?: ($allowLocalFixtureFallback ? 'mysql:host=127.0.0.1;dbname=sif_test;charset=utf8mb4' : ''),
        'user' => getenv('SIF_DB_USER') ?: ($allowLocalFixtureFallback ? 'sif_test' : ''),
        'password' => getenv('SIF_DB_PASSWORD') ?: '',
    ],
    'legacy_db' => [
        'dsn' => getenv('SIF_LEGACY_DB_DSN') ?: '',
        'user' => getenv('SIF_LEGACY_DB_USER') ?: '',
        'password' => getenv('SIF_LEGACY_DB_PASSWORD') ?: '',
    ],
    'legacy_intranet_db' => [
        'dsn' => getenv('SIF_LEGACY_INTRANET_DB_DSN') ?: '',
        'user' => getenv('SIF_LEGACY_INTRANET_DB_USER') ?: '',
        'password' => getenv('SIF_LEGACY_INTRANET_DB_PASSWORD') ?: '',
    ],
    // UC-019 secretary-only WEB mutation; NEVER reuse SIF_LEGACY_DB_USER.
    // No fallback and gated to DEV by ConnectionFactory and the USOC API.
    'uc019_secretary_web_write_db' => [
        'dsn' => getenv('SIF_UC019_WEB_WRITE_DSN') ?: '',
        'user' => getenv('SIF_UC019_WEB_WRITE_USER') ?: '',
        'password' => getenv('SIF_UC019_WEB_WRITE_PASSWORD') ?: '',
    ],
    'issuer' => [
        'nif' => getenv('SIF_ISSUER_NIF') ?: 'G00000000',
        // Deployed environments must supply the exact fiscal issuer.
        // The legal-name fallback exists only for LOCAL/TEST fixtures.
        'name' => getenv('SIF_ISSUER_NAME') ?: ($allowLocalFixtureFallback
            ? 'Associació per al Desenvolupament Infantil i Familiar PrisMa' : ''),
    ],
    'series' => [
        'invoice' => getenv('SIF_SERIES_INVOICE') ?: 'A',
        'rectification' => getenv('SIF_SERIES_RECTIFICATION') ?: 'R',
    ],
    'invoice_issue' => [
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INVOICE_ISSUE_WRITE_ROLES') ?: '')
        ))),
    ],
    'credit_creation' => [
        'enabled' => getenv('SIF_CREDIT_CREATION_ENABLED') === '1',
        'write_roles' => array_values(array_filter(array_map('trim', explode(',', getenv('SIF_CREDIT_CREATION_WRITE_ROLES') ?: '')))),
    ],
    'payments' => [
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_PAYMENT_WRITE_ROLES') ?: '')
        ))),
        'reconcile_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_PAYMENT_RECONCILE_ROLES')
                    ?: getenv('SIF_PAYMENT_WRITE_ROLES')
                    ?: ''
            )
        ))),
    ],
    'installment_payment' => [
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES') ?: '')
        ))),
    ],
    'invoice_before_payment' => [
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INVOICE_BEFORE_PAYMENT_WRITE_ROLES') ?: '')
        ))),
    ],
    'rectification' => [
        'enabled' => filter_var(
            getenv('SIF_UC005_RECTIFICATION_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOL
        ),
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_RECTIFICATION_WRITE_ROLES') ?: '')
        ))),
    ],
    // Independent UC-074 human fiscal classification approval. The DEV
    // rectification-only consumers may reuse a live UC005 role when the
    // separate list is empty; generic UC074 and other executors never do.
    'fiscal_correction' => [
        // Common case lifecycle; no environment activation implied.
        'workflow_enabled' => getenv('SIF_UC074_WORKFLOW_ENABLED') === '1',
        'workflow_record_write_roles' => array_values(array_filter(array_map(
            'trim', explode(',', getenv('SIF_UC074_RECORD_WRITE_ROLES') ?: '')
        ))),
        'enabled' => filter_var(
            getenv('SIF_UC074_CLASSIFICATION_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOL
        ),
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_UC074_CLASSIFICATION_WRITE_ROLES') ?: ''
            )
        ))),
        'policy_version' => trim((string) (
            getenv('SIF_UC074_POLICY_VERSION') ?: ''
        )),
        // Independent, explicit HUMAN no-fiscal-effect approval. All gates OFF
        // until a validated business source and the exact intranet roles exist.
        'no_effect_enabled' => filter_var(
            getenv('SIF_UC074_NO_EFFECT_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOL
        ),
        'no_effect_write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_UC074_NO_EFFECT_WRITE_ROLES') ?: '')
        ))),
        'no_effect_reason_codes' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_UC074_NO_EFFECT_REASON_CODES') ?: '')
        ))),
        'no_effect_operation_types' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_UC074_NO_EFFECT_OPERATION_TYPES') ?: '')
        ))),

    ],
    'invoice_query' => [
        'full_read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INVOICE_FULL_READ_ROLES') ?: '')
        ))),
        'minimal_read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INVOICE_MINIMAL_READ_ROLES') ?: '')
        ))),
        'max_results' => (int) (getenv('SIF_INVOICE_QUERY_MAX_RESULTS') ?: 50),
    ],
    'student_economics' => [
        'full_read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_STUDENT_ECONOMIC_FULL_READ_ROLES')
                    ?: getenv('SIF_INVOICE_FULL_READ_ROLES')
                    ?: ''
            )
        ))),
        'minimal_read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_STUDENT_ECONOMIC_MINIMAL_READ_ROLES')
                    ?: getenv('SIF_INVOICE_MINIMAL_READ_ROLES')
                    ?: ''
            )
        ))),
        'max_enrollments' => (int) (getenv('SIF_STUDENT_ECONOMIC_MAX_ENROLLMENTS') ?: 200),
    ],
    'documents' => [
        'fiscal_qr_enabled' => \Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled(),
        'root' => $resolveRuntimePath(getenv('SIF_DOCUMENT_ROOT') ?: ''),
        'max_bytes' => (int) (getenv('SIF_DOCUMENT_MAX_BYTES') ?: 20971520),
        'generator_version' => getenv('SIF_DOCUMENT_GENERATOR_VERSION') ?: 'uc004-fiscal-pdf-v1',
        'verifactu_qr_base_url' => getenv('SIF_VERIFACTU_QR_BASE_URL') ?: (
            (getenv('SIF_ENV') ?: 'local') === 'production'
                ? 'https://www2.agenciatributaria.gob.es/wlpl/TIKE-CONT/ValidarQR'
                : 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
        ),
        'qr_spec_version' => getenv('SIF_VERIFACTU_QR_SPEC_VERSION') ?: '0.5.0',
        'qr_size_mm' => (int) (getenv('SIF_VERIFACTU_QR_SIZE_MM') ?: 35),
        'qr_encoder' => strtolower(trim(getenv('SIF_QR_ENCODER') ?: 'php')),
        'qr_php_library' => getenv('SIF_QR_PHP_LIBRARY')
            ?: dirname(__DIR__) . '/vendor/phpqrcode/phpqrcode.php',
        'qrencode_binary' => getenv('SIF_QRENCODE_BINARY') ?: '/usr/bin/qrencode',
        'zbarimg_binary' => getenv('SIF_ZBARIMG_BINARY') ?: '/usr/bin/zbarimg',
        'pdfinfo_binary' => getenv('SIF_PDFINFO_BINARY') ?: '/usr/bin/pdfinfo',
        'pdftoppm_binary' => getenv('SIF_PDFTOPPM_BINARY') ?: '/usr/bin/pdftoppm',
        'pdfimages_binary' => getenv('SIF_PDFIMAGES_BINARY') ?: '/usr/bin/pdfimages',
        'pdf_engine' => strtolower(trim(getenv('SIF_PDF_ENGINE') ?: 'tfpdf')),
        'tfpdf_library' => getenv('SIF_TFPDF_LIBRARY')
            ?: dirname(__DIR__) . '/vendor/tfpdf/tfpdf.php',
        'tfpdf_font_directory' => getenv('SIF_TFPDF_FONT_DIRECTORY')
            ?: dirname(__DIR__) . '/vendor/tfpdf/font/unifont',
        'dompdf_autoload' => getenv('SIF_DOMPDF_AUTOLOAD') ?: '',
    ],
    'internal_api' => [
        'key_id' => getenv('SIF_INTERNAL_API_KEY_ID') ?: '',
        'secret' => getenv('SIF_INTERNAL_API_SECRET') ?: '',
        'max_clock_skew_seconds' => (int) (getenv('SIF_INTERNAL_API_MAX_SKEW') ?: 300),
        'signed_path' => getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php',
        'legacy_recovery_signed_path' => getenv('SIF_INTERNAL_LEGACY_RECOVERY_SIGNED_PATH') ?: '/api/payments/legacy-recovery-preview.php',
        'legacy_recovery_read_roles' => array_values(array_filter(array_map('trim', explode(',', getenv('SIF_LEGACY_RECOVERY_READ_ROLES') ?: '')))),
        'student_economics_signed_path' => getenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH') ?: '/api/students/economics.php',
        'payment_signed_path' => getenv('SIF_INTERNAL_PAYMENT_SIGNED_PATH') ?: '/api/payments/register.php',
        'payment_reconciliation_signed_path' => getenv('SIF_INTERNAL_PAYMENT_RECONCILIATION_SIGNED_PATH') ?: '/api/payments/reconcile.php',
        'bank_receipt_signed_path' => getenv('SIF_INTERNAL_BANK_RECEIPT_SIGNED_PATH') ?: '/api/payments/bank-receipt.php',
        'credit_apply_signed_path' => getenv('SIF_INTERNAL_CREDIT_APPLY_SIGNED_PATH') ?: '/api/credits/apply.php',
        'installment_payment_signed_path' => getenv('SIF_INTERNAL_INSTALLMENT_SIGNED_PATH') ?: '/api/payments/installment.php',
        'invoice_issue_signed_path' => getenv('SIF_INTERNAL_INVOICE_ISSUE_SIGNED_PATH') ?: '/api/factures/issue.php',
        'invoice_before_payment_signed_path' => getenv('SIF_INTERNAL_UC004_SIGNED_PATH') ?: '/api/factures/before-payment.php',
        'invoice_before_payment_document_signed_path' => getenv('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH') ?: '/api/factures/before-payment-document.php',
        'rectification_signed_path' => getenv('SIF_INTERNAL_RECTIFICATION_SIGNED_PATH') ?: '/api/factures/rectify.php',
        'fiscal_correction_signed_path' => getenv('SIF_INTERNAL_UC074_SIGNED_PATH')
            ?: '/api/factures/classify-correction.php',
        'document_signed_path' => getenv('SIF_INTERNAL_DOCUMENT_SIGNED_PATH') ?: '/api/documents/download.php',
        'course_change_signed_path' => getenv('SIF_INTERNAL_COURSE_CHANGE_SIGNED_PATH') ?: '/api/course-changes/preview.php',
        'course_change_manage_signed_path' => getenv('SIF_INTERNAL_COURSE_CHANGE_MANAGE_SIGNED_PATH') ?: '/api/course-changes/manage.php',
        'enrollment_cancellation_signed_path' => getenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH') ?: '/api/enrollment-cancellations/manage.php',
        'aeat_operations_signed_path' => getenv('SIF_INTERNAL_AEAT_OPERATIONS_SIGNED_PATH') ?: '/api/aeat/operations.php',
        'incident_signed_path' => getenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH') ?: '/api/incidents/manage.php',
        'dashboard_signed_path' => getenv('SIF_INTERNAL_DASHBOARD_SIGNED_PATH') ?: '/api/dashboard/index.php',
        'redsys_intent_signed_path' => getenv('SIF_INTERNAL_REDSYS_INTENT_SIGNED_PATH') ?: '/api/redsys/intents/create.php',
        'redsys_course_intent_signed_path' => getenv('SIF_INTERNAL_REDSYS_COURSE_INTENT_SIGNED_PATH') ?: '/api/redsys/course-intent.php',
        'payment_link_block_signed_path' => getenv('SIF_INTERNAL_PAYMENT_LINK_BLOCK_SIGNED_PATH') ?: '/api/redsys/payment-link/block.php',
        'payment_link_status_signed_path' => getenv('SIF_INTERNAL_PAYMENT_LINK_STATUS_SIGNED_PATH') ?: '/api/redsys/payment-link/status.php',
        'withdrawal_debt_signed_path' => getenv('SIF_INTERNAL_WITHDRAWAL_DEBT_SIGNED_PATH') ?: '/api/withdrawn-course-debt/manage.php',
        'withdrawn_debt_checkout_signed_path' => getenv('SIF_INTERNAL_WITHDRAWN_DEBT_CHECKOUT_SIGNED_PATH') ?: '/api/withdrawn-course-debt/checkout.php',
        'redsys_group_intent_signed_path' => getenv('SIF_INTERNAL_REDSYS_GROUP_INTENT_SIGNED_PATH') ?: '/api/redsys/group-intent.php',
        'redsys_gift_intent_signed_path' => getenv('SIF_INTERNAL_REDSYS_GIFT_INTENT_SIGNED_PATH') ?: '/api/redsys/gift-intent.php',
        'redsys_gift_status_signed_path' => getenv('SIF_INTERNAL_REDSYS_GIFT_STATUS_SIGNED_PATH') ?: '/api/redsys/gift-status.php',
        'redsys_course_status_signed_path' => getenv('SIF_INTERNAL_REDSYS_COURSE_STATUS_SIGNED_PATH') ?: '/api/redsys/course-status.php',
        'usoc_signed_path' => getenv('SIF_INTERNAL_USOC_SIGNED_PATH') ?: '/api/usoc/manage.php',
        'novice_promotion_signed_path' => getenv('SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH') ?: '/api/novice-promotion/manage.php',
        'claim_payment_signed_path' => getenv('SIF_INTERNAL_CLAIM_PAYMENT_SIGNED_PATH') ?: '/api/claim-payments/register.php',
        'debt_claim_signed_path' => getenv('SIF_INTERNAL_DEBT_CLAIM_SIGNED_PATH') ?: '/api/debt-claims/manage.php',
        'gift_redemption_signed_path' => getenv('SIF_INTERNAL_GIFT_REDEMPTION_SIGNED_PATH') ?: '/api/gifts/redemption/redeem.php',
        'gift_redemption_notification_signed_path' => getenv('SIF_INTERNAL_GIFT_REDEMPTION_NOTIFICATION_SIGNED_PATH') ?: '/api/gifts/redemption/notifications.php',
        'gift_reservation_notification_signed_path' => getenv('SIF_INTERNAL_GIFT_RESERVATION_NOTIFICATION_SIGNED_PATH') ?: '/api/gifts/reservation/notifications.php',
    ],
    'payment_link_revocation' => [
        // Empty by default: no HMAC caller can revoke a link without a role
        // explicitly configured for backoffice financial administration.
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: '')
        ))),
    ],
    'course_change' => [
        'preview_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_COURSE_CHANGE_PREVIEW_ROLES')
                    ?: getenv('SIF_INVOICE_FULL_READ_ROLES')
                    ?: ''
            )
        ))),
        'write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_COURSE_CHANGE_WRITE_ROLES')
                    ?: getenv('SIF_COURSE_CHANGE_PREVIEW_ROLES')
                    ?: getenv('SIF_INVOICE_FULL_READ_ROLES')
                    ?: ''
            )
        ))),
    ],
    'enrollment_cancellation' => [
        'preview_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_ENROLLMENT_CANCELLATION_PREVIEW_ROLES')
                    ?: getenv('SIF_INVOICE_FULL_READ_ROLES')
                    ?: ''
            )
        ))),
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_ENROLLMENT_CANCELLATION_MANAGE_ROLES') ?: '')
        ))),
    ],
    'usoc' => [
        'read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_USOC_READ_ROLES') ?: '')
        ))),
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_USOC_MANAGE_ROLES') ?: '')
        ))),
        // A generic USOC management permission must never silently enable
        // issuance of fiscal documents or registration of money movements.
        'aeat_exemption_reason' => strtoupper(trim(getenv('SIF_USOC_AEAT_EXEMPTION_REASON') ?: '')),
        'course_change_execution_enabled' => filter_var(getenv('SIF_USOC_COURSE_CHANGE_EXECUTION_ENABLED') ?: '0', FILTER_VALIDATE_BOOL),
        'course_change_write_roles' => array_values(array_filter(array_map('trim', explode(',', getenv('SIF_USOC_COURSE_CHANGE_WRITE_ROLES') ?: '')))),
        'cancellation_enabled' => filter_var(
            getenv('SIF_USOC_CANCELLATION_EXECUTION_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOL
        ),
        'cancellation_write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_USOC_CANCELLATION_WRITE_ROLES') ?: '')
        ))),
        'refund_registration_enabled' => filter_var(
            getenv('SIF_USOC_REFUND_REGISTRATION_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOL
        ),
        'refund_write_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_USOC_REFUND_WRITE_ROLES') ?: '')
        ))),
    ],
    'claim_payments' => [
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_CLAIM_PAYMENT_MANAGE_ROLES') ?: '')
        ))),
    ],
    'aeat_alerts' => [
        // Panel publication only; never SMTP or AEAT transport. Explicit opt-in.
        'enabled' => filter_var(getenv('SIF_AEAT_PANEL_ALERTS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN),
        'publisher_role' => getenv('SIF_AEAT_ALERT_PUBLISH_ROLE') ?: '',
        'target_roles' => array_values(array_filter(array_map(
            'trim', explode(',', getenv('SIF_AEAT_ALERT_TARGET_ROLES') ?: '')
        ))),
    ],
    'dashboard' => [
        // Both allowlists fail closed when unset.
        'read_roles' => array_values(array_filter(array_map(
            'trim', explode(',', getenv('SIF_DASHBOARD_READ_ROLES') ?: '')
        ))),
        'publish_roles' => array_values(array_filter(array_map(
            'trim', explode(',', getenv('SIF_DASHBOARD_PUBLISH_ROLES') ?: '')
        ))),
    ],
    'debt_claims' => [
        'enabled' => filter_var(
            getenv('SIF_DEBT_CLAIM_LIFECYCLE_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        ),
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_DEBT_CLAIM_MANAGE_ROLES')
                    ?: getenv('SIF_CLAIM_PAYMENT_MANAGE_ROLES')
                    ?: ''
            )
        ))),
        'extension_guard_mode' => strtoupper(trim(
            getenv('SIF_DEBT_CLAIM_EXTENSION_GUARD_MODE') ?: 'BLOCK'
        )),
        'policy_version' => getenv('SIF_DEBT_CLAIM_POLICY_VERSION')
            ?: 'UC012-2026-10-V1',
        'defaulter_repeat_days' => (int) (
            getenv('SIF_DEBT_CLAIM_DEFAULTER_REPEAT_DAYS') ?: 30
        ),
    ],
    'legacy_reconciliation' => [
        'read_roles' => array_values(array_filter(array_map('trim', explode(',', getenv('SIF_RECONCILIATION_READ_ROLES') ?: '')))),
        'manage_roles' => array_values(array_filter(array_map('trim', explode(',', getenv('SIF_RECONCILIATION_MANAGE_ROLES') ?: '')))),
    ],
    'incidents' => [
        'read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INCIDENT_READ_ROLES') ?: '')
        ))),
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_INCIDENT_MANAGE_ROLES') ?: '')
        ))),
        'open_roles' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                getenv('SIF_INCIDENT_OPEN_ROLES')
                    ?: getenv('SIF_COURSE_CHANGE_WRITE_ROLES')
                    ?: getenv('SIF_INCIDENT_MANAGE_ROLES')
                    ?: ''
            )
        ))),
        'max_results' => (int) (getenv('SIF_INCIDENT_QUERY_MAX_RESULTS') ?: 50),
    ],
    'panel' => [
        'launch_key_id' => getenv('SIF_PANEL_LAUNCH_KEY_ID') ?: '',
        'launch_secret' => getenv('SIF_PANEL_LAUNCH_SECRET') ?: '',
        'launch_path' => getenv('SIF_PANEL_INCIDENTS_PATH') ?: '/sif/incidencies/',
        'version_launch_path' => getenv('SIF_PANEL_VERSIONS_PATH') ?: '/sif/versions/',
        'intranet_base_url' => getenv('SIF_INTRANET_BASE_URL') ?: match (strtolower((string) (getenv('SIF_ENV') ?: getenv('PRISMA_ENV') ?: 'local'))) {
            'production' => 'https://intranet.prisma.cat',
            'preproduction' => 'https://intranet-pre.prisma.cat',
            'test' => 'https://intranet-test.prisma.cat',
            'development', 'dev' => 'https://intranet-dev.prisma.cat',
            default => '',
        },
        'max_clock_skew_seconds' => (int) (getenv('SIF_PANEL_LAUNCH_MAX_SKEW') ?: 120),
        'session_name' => getenv('SIF_PANEL_SESSION_NAME') ?: 'SIFPANELSESSID',
        'version_session_ttl_seconds' => (int) (getenv('SIF_PANEL_VERSION_SESSION_TTL') ?: 1800),
    ],
    'redsys' => [
        'merchant_key' => getenv('SIF_REDSYS_MERCHANT_KEY') ?: '',
        'course_intent_ttl_seconds' => (int) (getenv('SIF_REDSYS_COURSE_INTENT_TTL_SECONDS') ?: 1800),
        'merchant_code' => getenv('SIF_REDSYS_MERCHANT_CODE') ?: getenv('REDSYS_MERCHANT_CODE') ?: '',
        'intent_create_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_REDSYS_INTENT_CREATE_ROLES') ?: '')
        ))),
    ],
    'gift_redemption' => [
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_GIFT_REDEMPTION_MANAGE_ROLES') ?: '')
        ))),
    ],
    'novice_promotion' => [
        // 32-byte AES wrapping key encoded as 64 hex chars. Keep it only in
        // the runtime secret store/environment, never in Git.
        'wrapping_key_hex' => getenv('SIF_NOVICE_PROMO_WRAP_KEY_HEX') ?: '',
        'key_version' => getenv('SIF_NOVICE_PROMO_KEY_VERSION') ?: 'v1',
        // Optional private Secretariat recipient. Missing value remains OFF/fail-closed.
        'secretary_notification_email' => getenv('SIF_NOVICE_SECRETARY_NOTIFICATION_EMAIL') ?: '',
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_NOVICE_PROMOTION_MANAGE_ROLES') ?: '')
        ))),
    ],
    'version_governance' => [
        'read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_VERSION_READ_ROLES') ?: '')
        ))),
        'manage_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_VERSION_MANAGE_ROLES') ?: '')
        ))),
        'runtime_git_revision' => getenv('SIF_RUNTIME_GIT_REVISION') ?: '',
        'release_manifest_path' => getenv('SIF_RELEASE_MANIFEST_PATH') ?: '',
        'declaration_root' => getenv('SIF_DECLARATION_ROOT') ?: '',
        'activation_enabled' => filter_var(
            getenv('SIF_VERSION_ACTIVATION_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        ),
        'require_backup_evidence' => filter_var(
            getenv('SIF_VERSION_REQUIRE_BACKUP_EVIDENCE') ?: '1',
            FILTER_VALIDATE_BOOLEAN
        ),
        'require_maker_checker' => filter_var(
            getenv('SIF_VERSION_REQUIRE_MAKER_CHECKER') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        ),
    ],
    'aeat' => [
        'send_enabled' => \Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled(),
        'mode' => strtolower(trim(getenv('SIF_AEAT_MODE') ?: getenv('SIF_AEAT_TRANSPORT_MODE') ?: 'disabled')),
        'wsdl' => getenv('SIF_AEAT_WSDL') ?: '',
        'endpoint' => getenv('SIF_AEAT_ENDPOINT') ?: '',
        'production_enabled' => getenv('SIF_AEAT_PRODUCTION_ENABLED') === '1',
        'release_id' => getenv('SIF_AEAT_RELEASE_ID') ?: '',
        'release_gate_file' => getenv('SIF_AEAT_RELEASE_GATE_FILE') ?: '',
        'runtime_environment' => getenv('SIF_ENV') ?: 'local',
        'xsd_path' => getenv('SIF_AEAT_XSD_PATH') ?: '',
        'certificate_path' => getenv('SIF_AEAT_CERT_PATH') ?: '',
        'certificate_password' => getenv('SIF_AEAT_CERT_PASSWORD') ?: '',
        'evidence_directory' => getenv('SIF_AEAT_EVIDENCE_DIR') ?: '',
        'issuer_nif' => getenv('SIF_ISSUER_NIF') ?: '',
        'system_producer_name' => getenv('SIF_AEAT_SYSTEM_PRODUCER_NAME')
            ?: getenv('SIF_ISSUER_NAME') ?: '',
        'system_producer_nif' => getenv('SIF_AEAT_SYSTEM_PRODUCER_NIF')
            ?: getenv('SIF_ISSUER_NIF') ?: '',
        'system_name' => getenv('SIF_AEAT_SYSTEM_NAME') ?: '',
        'system_id' => getenv('SIF_AEAT_SYSTEM_ID') ?: '',
        'system_version' => getenv('SIF_AEAT_SYSTEM_VERSION') ?: '',
        'installation_id' => getenv('SIF_AEAT_INSTALLATION_ID') ?: '',
        'producer_name' => getenv('SIF_AEAT_PRODUCER_NAME') ?: '',
        'producer_nif' => getenv('SIF_AEAT_PRODUCER_NIF') ?: '',
        'gift_tax_code' => getenv('SIF_AEAT_GIFT_TAX_CODE') ?: '',
        'gift_regime_key' => getenv('SIF_AEAT_GIFT_REGIME_KEY') ?: '',
        'gift_exemption_code' => getenv('SIF_AEAT_GIFT_EXEMPTION_CODE') ?: '',
        'max_attempts' => $positiveAeatRetrySetting('SIF_AEAT_MAX_ATTEMPTS', 3),
        'base_retry_seconds' => $positiveAeatRetrySetting('SIF_AEAT_BASE_RETRY_SECONDS', 60),
        'max_retry_seconds' => $positiveAeatRetrySetting('SIF_AEAT_MAX_RETRY_SECONDS', 3600),
        'read_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_AEAT_READ_ROLES') ?: '')
        ))),
        'reconcile_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('SIF_AEAT_RECONCILE_ROLES') ?: '')
        ))),
    ],
];

// Keep preflight and worker aligned with FiscalQueueProcessor's backoff policy.
if ($configuration['aeat']['max_retry_seconds'] < $configuration['aeat']['base_retry_seconds']) {
    throw new InvalidArgumentException('Invalid AEAT queue retry backoff configuration.');
}

// Check exact database name and independent credentials before any PDO
// connection is opened; error codes never contain secret values.
require_once __DIR__ . '/SifDatabaseCredentialBoundary.php';
// Only the versioned internal owner controllers set this local include variable.
// Never derive it from request input or import it through runtime-secrets.ini.
if (isset($sifSharedDevOwner) && in_array($sifSharedDevOwner,['UC006','FAC044','MANUAL_WORKSPACE','UC004','CUR010','COURSE_TERMS','FAC028'],true))
    $configuration['shared_dev_owner']=$sifSharedDevOwner;
SifDatabaseCredentialBoundary::assertSafe($configuration);
return $configuration;
