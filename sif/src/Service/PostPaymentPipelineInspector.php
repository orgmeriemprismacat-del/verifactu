<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only PAY-DEV snapshot of three independent post-invoice consumers:
 * signed AEAT submission, immutable fiscal PDF and redirected SMTP.
 *
 * No writes, no client/network transport and no operations on the worker
 * queues. Missing dependencies are reported, never reconstructed or guessed.
 */
final class PostPaymentPipelineInspector
{
    /**
     * @param list<string> $orders
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    public function inspect(\PDO $db, array $orders, array $config): array
    {
        if (($config['env'] ?? null) !== 'development' || $db->inTransaction()) {
            throw SifException::conflict('Postpayment inspection is DEV-only and read-only');
        }
        if ($orders === [] || count($orders) > 5
            || count($orders) !== count(array_unique($orders))) {
            throw SifException::validation('Invalid postpayment inspection order list');
        }

        foreach ($orders as $order) {
            if (!is_string($order)
                || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
                throw SifException::validation('Invalid postpayment DS_ORDER');
            }
        }

        $report = [
            'read_only' => true,
            'environment' => 'development',
            'configs' => $this->configChecks($db, $config),
            'orders' => [],
        ];
        foreach ($orders as $order) {
            try {
                $report['orders'][] = $this->inspectOrder($db, $order);
            } catch (\Throwable) {
                $report['orders'][] = [
                    'ds_order' => $order,
                    'status' => 'REVIEW_REQUIRED',
                    'reason' => 'POSTPAYMENT_SOURCE_READ_FAILED',
                ];
            }
        }
        return $report;
    }

    /** @return array<string,mixed> */
    private function inspectOrder(\PDO $db, string $order): array
    {
        $intent = $this->one($db,
            'SELECT i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID, i.SNAPSHOT_JSON,
                    i.EXPECTED_AMOUNT, p.UUID_PAYMENT, p.ESTAT AS PAYMENT_STATUS,
                    l.UUID_FACTURA, f.NUM_VISIBLE, f.ESTAT_FACTURA, f.ESTAT_AEAT
             FROM redsys_payment_intent i
             LEFT JOIN payment_transaction p ON p.DS_ORDER = i.DS_ORDER
             LEFT JOIN course_payment_fiscal_link l ON l.DS_ORDER = i.DS_ORDER
             LEFT JOIN factura f ON f.UUID_FACTURA = l.UUID_FACTURA
             WHERE i.DS_ORDER = ? AND BINARY i.DS_ORDER = BINARY ?',
            [$order, $order]
        );
        if ($intent === null || ($intent['SOURCE_TYPE'] ?? '') !== 'CURS') {
            return ['ds_order' => $order, 'status' => 'REVIEW_REQUIRED',
                'reason' => 'NO_UNIQUE_CURSO_INTENT'];
        }
        $invoice = trim((string) ($intent['UUID_FACTURA'] ?? ''));
        $uuidPayment = trim((string) ($intent['UUID_PAYMENT'] ?? ''));
        if ($invoice === '' || $uuidPayment === ''
            || ($intent['PAYMENT_STATUS'] ?? null) !== 'CONFIRMED') {
            // A signed rejection is a valid bank outcome, not a missing
            // fiscal pipeline. It must have no CHARGE or invoice at all.
            if ($invoice === '' && $uuidPayment === '') {
                $rejected = $this->one($db,
                    'SELECT STATUS, SIGNATURE_VALID, RESPONSE_CODE, IMPORT AS BANK_AMOUNT
                     FROM redsys_notifications
                     WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?',
                    [$order,$order]
                );
                if ($rejected !== null
                    && self::signedDenialMatchesFrozenIntent($intent, $rejected)) {
                    return [
                        'ds_order'=>$order, 'status'=>'INSPECTED',
                        'bank_outcome'=>'SIGNED_DENIED_NO_FISCAL_EFFECT',
                        'invoice_issued'=>false,'payment_confirmed'=>false,
                        'legacy_internal_mail'=>[
                            'statuses'=>$this->legacyMailStatuses($db,$order),
                            'buyer_fiscal_mail_is_independent'=>true,
                        ],
                        'next_steps'=>['mail'=>'CHECK_DECLINED_BUYER_AND_INTERNAL_QA'],
                    ];
                }
                if ($rejected !== null && ($rejected['STATUS'] ?? '') === 'ERROR'
                    && (int) ($rejected['SIGNATURE_VALID'] ?? 0) === 1) {
                    return ['ds_order' => $order, 'status' => 'REVIEW_REQUIRED',
                        'reason' => 'SIGNED_DENIAL_SOURCE_MISMATCH'];
                }
            }
            return ['ds_order' => $order, 'status' => 'REVIEW_REQUIRED',
                'reason' => 'PAYMENT_OR_INVOICE_NOT_SETTLED'];
        }

        $mail = $this->one($db,
            'SELECT STATUS, RECIPIENT_HASH, UUID_FACTURA, UUID_PAYMENT
             FROM notification_outbox WHERE IDEMPOTENCY_KEY = ?',
            ['NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:' . $order]
        );
        $emailMatches = false;
        try {
            $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''),
                true, 64, JSON_THROW_ON_ERROR);
            if (is_array($snapshot) && is_array($mail)) {
                $recipient = CoursePaymentBillingRecipient::fromSnapshot($snapshot);
                $emailMatches = hash_equals(
                    hash('sha256', $recipient['email']),
                    strtolower((string) ($mail['RECIPIENT_HASH'] ?? ''))
                ) && ($mail['UUID_FACTURA'] ?? null) === $invoice
                  && ($mail['UUID_PAYMENT'] ?? null) === $uuidPayment;
            }
        } catch (\Throwable) {
        }

        $pdfJobs = $this->rows($db,
            "SELECT STATUS, ATTEMPTS FROM document_job
             WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF'
             ORDER BY ID DESC LIMIT 5",
            [$invoice]
        );
        $pdfDocs = $this->one($db,
            "SELECT COUNT(*) AS TOTAL,
                    SUM(CASE WHEN ESTAT = 'READY' AND TIPUS = 'PDF'
                        THEN 1 ELSE 0 END) AS READY_TOTAL
             FROM factura_documents WHERE UUID_FACTURA = ?",
            [$invoice]
        );
        $aeatJobs = $this->rows($db,
            "SELECT STATUS, ATTEMPTS FROM fiscal_queue
             WHERE UUID_FACTURA = ?
             ORDER BY ID ASC LIMIT 5",
            [$invoice]
        );
        $record = $this->one($db,
            "SELECT COUNT(*) AS TOTAL FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'",
            [$invoice]
        );
        $pdfStatus = $pdfJobs === [] ? 'MISSING_PDF_JOB' : (string) $pdfJobs[0]['STATUS'];
        $aeatStatus = $aeatJobs === [] ? 'MISSING_AEAT_JOB' : (string) $aeatJobs[0]['STATUS'];
        $mailStatus = $mail === null ? 'MISSING_MAIL_OUTBOX' : (string) $mail['STATUS'];
        $readyPdfCount = (int) ($pdfDocs['READY_TOTAL'] ?? 0);
        // Preserve the distinct original recipients as separate durable
        // notification rows. Never infer a Sent status from the fiscal mail.
        $legacyStatus = $this->legacyMailStatuses($db,$order);
        $aeatRegistered = CoursePaymentFiscalMailAttachment::isAeatRegistered(
            (string) ($intent['ESTAT_AEAT'] ?? '')
        );
        $transitionalMail = false;
        if (!$aeatRegistered) {
            try {
                $transitionalMail = CoursePaymentFiscalMailAttachment::canDeliverDuringPause(
                    $db, $invoice, (string) ($intent['ESTAT_AEAT'] ?? '')
                );
            } catch (\Throwable) {
                // Diagnostic remains fail-closed; the delivery guard is authoritative.
            }
        }
        $firstBlocker = !$aeatRegistered && !$transitionalMail
            ? 'AEAT'
            : ($readyPdfCount === 0 ? 'PDF' : (
                $mailStatus === 'MISSING_MAIL_OUTBOX' ? 'MAIL_OUTBOX' : (
                    !$emailMatches ? 'RECIPIENT_PROVENANCE' : (
                        $mailStatus === 'SENT' ? 'COMPLETE' : 'SMTP_QA'
                    )
                )
            ));

        return [
            'ds_order' => $order,
            'status' => 'INSPECTED',
            // INSPECTED describes read-only query success, not delivery.
            'first_unfinished_stage' => $firstBlocker,
            'invoice_number' => (string) ($intent['NUM_VISIBLE'] ?? ''),
            'invoice_issued' => ($intent['ESTAT_FACTURA'] ?? null) === 'ISSUED',
            'payment_confirmed' => true,
            'fiscal_record_alta_count' => (int) ($record['TOTAL'] ?? 0),
            'aeat' => [
                'invoice_state' => (string) ($intent['ESTAT_AEAT'] ?? 'UNKNOWN'),
                'registered' => $aeatRegistered,
                'transitional_mail_eligible' => $transitionalMail,
                'requires_subsanation' => ($intent['ESTAT_AEAT'] ?? null) === 'ACCEPTED_WITH_ERRORS',
                'queue_state' => $aeatStatus,
                'jobs' => array_map(static fn(array $v): array => [
                    'status' => (string) $v['STATUS'],
                    'attempts' => (int) ($v['ATTEMPTS'] ?? 0),
                ], $aeatJobs),
            ],
            'pdf' => [
                'queue_state' => $pdfStatus,
                'jobs' => array_map(static fn(array $v): array => [
                    'status' => (string) $v['STATUS'],
                    'attempts' => (int) ($v['ATTEMPTS'] ?? 0),
                ], $pdfJobs),
                'ready_documents' => $readyPdfCount,
            ],
            'mail' => [
                'status' => $mailStatus,
                'frozen_billing_recipient_matches' => $emailMatches,
            ],
            'legacy_internal_mail' => [
                'message_count' => count($legacyStatus),
                'statuses' => $legacyStatus,
                'buyer_fiscal_mail_is_independent' => true,
            ],
            'next_steps' => [
                'aeat' => $aeatStatus === 'MISSING_AEAT_JOB'
                    ? 'RECONCILE_FISCAL_QUEUE' : (
                    $transitionalMail ? 'AEAT_SEND_DISABLED' : (
                    $aeatRegistered
                    ? (($intent['ESTAT_AEAT'] ?? null) === 'ACCEPTED_WITH_ERRORS'
                        ? 'AEAT_ACCEPTED_WITH_ERRORS_REVIEW_SUBSANATION'
                        : 'AEAT_ACCEPTED') : (
                        getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') !== '1'
                        ? 'AEAT_TEST_WORKER_DISABLED'
                        : 'CHECK_AEAT_READINESS_AND_QUEUE'
                    ))),
                'pdf' => $readyPdfCount > 0
                    ? 'CHECK_PDF_CUSTODY_AND_FROZEN_QR_POLICY' : (
                    $pdfStatus === 'MISSING_PDF_JOB'
                        ? 'INSPECT_MISSING_PDF_JOB_RECOVERY' : (
                        getenv('SIF_POSTPAYMENT_PDF_DEV_ENABLED') !== '1'
                        ? 'PDF_WORKER_DISABLED' : 'CHECK_DOCUMENT_WORKER'
                    )),
                'mail' => $mail === null ? 'OUTBOX_MISSING' : (
                    !$emailMatches ? 'REVIEW_RECIPIENT_PROVENANCE' : (
                    $mailStatus === 'SENT' ? 'ALREADY_SENT' : (
                    in_array($mailStatus, ['SENDING','FAILED'], true)
                        ? 'MAIL_DELIVERY_REQUIRES_REVIEW' : (
                    !$aeatRegistered && !$transitionalMail
                        ? 'WAIT_AEAT_ACCEPTANCE' : (
                    $readyPdfCount === 0 ? 'WAIT_PRIVATE_PDF' : (
                    getenv('SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED') !== '1'
                        ? 'COURSE_FISCAL_SMTP_QA_DISABLED' : 'CHECK_SMTP_QA_TRANSPORT'
                    )))))),
            ],
        ];
    }

    /**
     * A signed failure alone is not sufficient to classify a declined CURS:
     * the frozen intent and amount must still match its bank notification.
     * No fiscal effect or source can be reconstructed by this inspector.
     */
    private static function signedDenialMatchesFrozenIntent(array $intent, array $bank): bool
    {
        $response = (string) ($bank['RESPONSE_CODE'] ?? '');
        if (($bank['STATUS'] ?? '') !== 'ERROR'
            || (int) ($bank['SIGNATURE_VALID'] ?? 0) !== 1
            || !ctype_digit($response) || (int) $response < 100
            || (int) $response > 9999
            || ($intent['SOURCE_TYPE'] ?? null) !== 'CURS') {
            return false;
        }
        try {
            $snapshot = json_decode(
                (string) ($intent['SNAPSHOT_JSON'] ?? ''),
                true, 64, JSON_THROW_ON_ERROR
            );
            if (!is_array($snapshot)
                || (string) ($intent['SOURCE_ID'] ?? '') !==
                    (string) ($snapshot['inscription']['ID'] ?? '')
                || (string) ($intent['IDPAG'] ?? '') !==
                    (string) ($snapshot['payment']['idpag'] ?? '')) {
                return false;
            }
            $expected = CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT'] ?? null);
            return $expected > 0
                && $expected === CourseLegacyNoticePolicy::cents($bank['BANK_AMOUNT'] ?? null)
                && $expected === CourseLegacyNoticePolicy::cents(
                    $snapshot['payment']['amount'] ?? null
                );
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string,string> */
    private function legacyMailStatuses(\PDO $db,string $order): array
    {
        $legacyMessages = $this->rows($db,
            "SELECT TEMPLATE_CODE, STATUS FROM notification_outbox
             WHERE CORRELATION_ID = ? AND TEMPLATE_CODE IN (
                'COURSE_TPV_GESTIO','COURSE_TPV_SUPORT','COURSE_TPV_RESGUARD',
                'COURSE_TPV_MOROSITAT','COURSE_TPV_DENEGAT_GESTIO',
                'COURSE_TPV_DENEGAT_RESGUARD','COURSE_TPV_DENEGAT_COMPRADOR')
             ORDER BY ID ASC LIMIT 8",
            ['REDSYS|' . $order]
        );
        $statuses = [];
        foreach ($legacyMessages as $message) {
            $code = (string)$message['TEMPLATE_CODE'];
            if (isset($statuses[$code])) {
                throw SifException::conflict('Duplicate original TPV notice');
            }
            $statuses[$code] = (string)$message['STATUS'];
        }
        return $statuses;
    }

    /** @param array<string,mixed> $config @return array<string,mixed> */
    private function configChecks(\PDO $db, array $config): array
    {
        $aeat = is_array($config['aeat'] ?? null) ? $config['aeat'] : [];
        $docs = is_array($config['documents'] ?? null) ? $config['documents'] : [];
        $root = trim((string) ($docs['root'] ?? ''));
        $public = realpath(dirname(__DIR__, 2) . '/public');
        $private = $root !== '' ? realpath($root) : false;
        $privateRootOkay = is_string($private) && is_dir($private)
            && is_writable($private)
            && is_string($public) && $private !== $public
            && !str_starts_with($private . '/', rtrim($public, '/') . '/')
            && !str_starts_with($public . '/', rtrim($private, '/') . '/');
        $inbox = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
        $mailFiles = dirname(__DIR__, 2) . '/vendor/phpmailer/src/';
        $mailLibrary = is_file($mailFiles . 'Exception.php')
            && is_file($mailFiles . 'PHPMailer.php')
            && is_file($mailFiles . 'SMTP.php');
        $smtpSource = 'PRIVATE_RUNTIME_ENV';
        $smtpConfigured = false;
        $smtpProfileStatus = 'NOT_INSPECTED';
        if (($config['env'] ?? '') === 'development') {
            // Original CURS payment SMTP lives in the currently effective
            // web_dev.params row (DATAI/DATAF), not in SIF_SMTP_* variables.
            // This is a credential-availability check only: no mail, no
            // password/address in returned JSON, no SQL writer.
            $smtpSource = CoursePaymentLegacySmtpProfile::SOURCE;
            try {
                $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
                $profile = (new CoursePaymentLegacySmtpProfile())
                    ->inspect($web, 'development');
                $smtpConfigured = ($profile['ready'] ?? false) === true;
                $smtpProfileStatus = (string) ($profile['status_code'] ?? 'SOURCE_READ_FAILED');
            } catch (\Throwable) {
                $smtpConfigured = false;
                $smtpProfileStatus = 'WEB_CONNECTION_UNAVAILABLE';
            } finally {
                unset($web);
            }
        } else {
            $smtpConfigured = true;
            foreach (['SIF_SMTP_HOST', 'SIF_SMTP_USERNAME',
                'SIF_SMTP_PASSWORD', 'SIF_SMTP_FROM_EMAIL'] as $field) {
                if (trim((string) getenv($field)) === '') {
                    $smtpConfigured = false;
                }
            }
            $smtpConfigured = $smtpConfigured
                && filter_var(getenv('SIF_SMTP_FROM_EMAIL'), FILTER_VALIDATE_EMAIL) !== false;
        }

        // Constructors validate availability without rendering, writing
        // files or invoking a QR/SMTP/AEAT transport.
        $pdfEngineReady = false;
        $qrEncoderReady = false;
        try {
            PdfEngineFactory::fromConfig($docs);
            $pdfEngineReady = true;
        } catch (\Throwable) {
        }
        try {
            QrCodePngEncoderFactory::fromConfig($docs);
            $qrEncoderReady = true;
        } catch (\Throwable) {
        }
        $mode = strtolower(trim((string) ($aeat['mode'] ?? 'disabled')));

        // A paused sender is not necessarily technically unready. Preserve
        // the canonical preflight dimensions instead of collapsing them.
        $aeatCheck = [
            'ready' => false, 'technical_ready' => false,
            'aeat_send_enabled' => null, 'ready_to_send' => false,
            'failed_checks' => ['AEAT_PREFLIGHT_NOT_EXECUTED'],
        ];
        try {
            $c = (new AeatPreflight())->check($aeat + ['runtime_environment' => 'development']);
            $aeatCheck = [
                'ready' => ($c['ready'] ?? false) === true,
                'technical_ready' => ($c['technical_ready'] ?? false) === true,
                'aeat_send_enabled' => $c['aeat_send_enabled'] ?? null,
                'ready_to_send' => ($c['ready_to_send'] ?? false) === true,
                'failed_checks' => array_values(array_keys(
                    array_filter($c['checks'] ?? [], static fn ($v, $k) =>
                        in_array($k, $c['required_checks'] ?? [], true) && $v !== true,
                        ARRAY_FILTER_USE_BOTH
                    )
                )),
            ];
        } catch (\Throwable) {
            $aeatCheck['failed_checks'] = ['AEAT_PREFLIGHT_FAILED'];
        }

        // A prior REVIEW/DEAD_LETTER or throttled queue head can prevent
        // the later invoices from being sent even if their own job is PENDING.
        // Use the canonical queue metrics, not a guessed per-invoice ETA.
        $queueMetrics = [
            'readable' => false,
            'head_status' => 'UNKNOWN',
            'flow_control_hold' => null,
        ];
        try {
            $metrics = (new \Prisma\Sif\Repository\FiscalQueueMetricsRepository())->snapshot($db);
            $queueMetrics = [
                'readable' => true,
                'head_status' => (string) ($metrics['head']['status'] ?? 'NONE'),
                'head_attempts' => (int) ($metrics['head']['attempts'] ?? 0),
                'due' => (int) ($metrics['due'] ?? 0),
                'unresolved_dead_letter' => (int) ($metrics['unresolved_dead_letter'] ?? 0),
                'flow_control_hold' => ($metrics['flow_control_hold'] ?? null),
            ];
        } catch (\Throwable) {
            // Error remains visible as UNKNOWN; do not promote a false READY.
        }

        // This is the runtime policy for NEW invoices only; some frozen
        // historical invoices may still require an encoder during a pause.
        $qrForNewInvoices = null;
        try {
            $qrForNewInvoices = FiscalRuntimeFlags::qrEnabled();
        } catch (\Throwable) {
            // Unknown/invalid policy is not proof that QR is disabled.
        }

        return [
            'aeat' => [
                'mode' => $mode,
                'test_mode_selected' => $mode === 'test',
                'preflight' => $aeatCheck,
                'queue_global' => $queueMetrics,
            ],
            'pdf' => [
                'document_root_private_and_writable' => $privateRootOkay,
                'pdf_engine' => (string) ($docs['pdf_engine'] ?? 'tfpdf'),
                'pdf_engine_initialized' => $pdfEngineReady,
                'qr_encoder' => (string) ($docs['qr_encoder'] ?? 'php'),
                'qr_encoder_initialized' => $qrEncoderReady,
                'fiscal_qr_enabled_for_new_invoices' => $qrForNewInvoices,
            ],
            'smtp' => [
                'dev_test_inbox_valid' =>
                    filter_var($inbox, FILTER_VALIDATE_EMAIL) !== false,
                'smtp_enabled' => getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1',
                'smtp_credentials_source' => $smtpSource,
                'smtp_settings_present' => $smtpConfigured,
                'smtp_profile_status_code' => $smtpProfileStatus,
                'smtp_transport_verified' => false,
                'phpmailer_private_library_present' => $mailLibrary,
            ],
            'cron' => [
                'scheduling_cannot_be_confirmed_from_database' => true,
                // These are effective private PAY runtime flags only, not
                // evidence that a scheduled task exists or has executed.
                'aeat_test_dev_enabled' =>
                    getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') === '1',
                'pdf_dev_enabled' =>
                    getenv('SIF_POSTPAYMENT_PDF_DEV_ENABLED') === '1',
                'course_fiscal_smtp_dev_enabled' =>
                    getenv('SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED') === '1',
                'aeat_readiness_script_present' =>
                    is_file(dirname(__DIR__, 2) . '/scripts/comvive-postpayment-aeat-readiness.php'),
                'course_legacy_notice_enqueue_dev_enabled' =>
                    getenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED') === '1',
                'course_legacy_notice_smtp_dev_enabled' =>
                    getenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED') === '1',
                'course_legacy_notice_start_at_configured' =>
                    CourseLegacyNoticePolicy::validCutoff(
                        (string) getenv('SIF_COURSE_LEGACY_NOTICES_START_AT')),
            ],
        ];
    }

    /** @param list<mixed> $params @return array<string,mixed>|null */
    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $rows = $this->rows($db, $sql, $params);
        if (count($rows) > 1) {
            throw SifException::conflict('Postpayment source is ambiguous');
        }
        return $rows[0] ?? null;
    }

    /** @param list<mixed> $params @return list<array<string,mixed>> */
    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute($params) !== true) {
            throw SifException::unavailable('Postpayment inspection SQL unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $code = $stmt->errorCode();
        if (!is_array($rows) || ($code !== null
            && !in_array($code, ['00000', '02000'], true))) {
            throw SifException::unavailable('Postpayment inspection SQL read failed');
        }
        return $rows;
    }
}
