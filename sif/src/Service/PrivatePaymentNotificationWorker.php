<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * All fiscal/payment mutations have ALREADY committed when this worker runs.
 * Never calls InvoiceService, PaymentService or Redsys. SMTP cannot roll back
 * or repeat the original CHARGE.
 *
 * A transport exception is AMBIGUOUS (possibly accepted before timeout).
 * Never automatically requeue SENDING, including after process death.
 * PACK/GRUP receipts, GIFT purchases and committed USOC course changes. COURSE receipts remain separately owned.
 */
final class PrivatePaymentNotificationWorker
{
    // Never compete with the existing COURSE worker or WEB gift mailers.
    private const APPROVED_CODES = [
        'PACK_PAYMENT_CONFIRMED',
        'PACK_RECEIPT_CONFIRMED',
        'GROUP_RECEIPT_CONFIRMED',
        'RECIPIENT_SCOPED_RECEIPT_CONFIRMED',
        'GIFT_PAYMENT_CONFIRMED',
        GiftPaymentResguard::CODE,
        GiftCardRecoveryService::RESEND,
        'COURSE_CHANGE_CONFIRMED',
        // UC049 DEV QA mail must never be available in PRE/PROD.
        'UC049_DEV_INVOICE_QA',
        // Fixed fiscal invoice notice to the confirmed invoice-bound contact.
        'UC049_FISCAL_INVOICE',
    ];

    /**
     * Dedicated Comvive payment RECEIPTS only. The generic CLI still handles
     * its own approved roles; this scope cannot claim course, gift, UC049 or
     * staff notices. Preserve the existing CURS-legacy scope separately.
     */
    public const PAYMENT_RECEIPT_CODES = [
        'PACK_PAYMENT_CONFIRMED',
        'PACK_RECEIPT_CONFIRMED',
        'GROUP_RECEIPT_CONFIRMED',
        'RECIPIENT_SCOPED_RECEIPT_CONFIRMED',
        // Each is an independent confirmed-receipt role, never an extra
        // SMTP recipient silently added to a fiscal invoice message.
        ConfirmedPaymentExtraMail::GESTIO,
        ConfirmedPaymentExtraMail::SECRETARIA,
        ConfirmedPaymentExtraMail::CONTACT,
    ];

    /** Separate, exact REGAL scope; never included in PACK/GRUP cron. */
    public const GIFT_RECEIPT_CODES = ['GIFT_PAYMENT_CONFIRMED', GiftCardRecoveryService::RESEND, GiftPaymentResguard::CODE];

    // Only the existing REGAL cron may select the separate fiscal template.
    public const GIFT_FISCAL_CODES = [GiftFiscalDeliveryPlanner::TEMPLATE];

    public static function giftSmtpReady(): bool
    {
        return (in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                || self::giftProductionRecipientReady())
            && getenv('SIF_POSTPAYMENT_GIFT_SMTP_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') === '1'
            && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1'
            && (self::giftProductionRecipientReady() || CourseLegacyNoticePolicy::smtpRecipientPolicyReady());
    }

    /** Production permission is REGAL-specific; do not broaden CURS/PACK/GRUP QA. */
    public static function giftProductionRecipientReady(): bool
    {
        return getenv('SIF_ENV') === 'production'
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1'
            && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1';
    }

    /**
     * The old generic SMTP route remains available while cutover is explicitly
     * OFF, subject to the same environment authorization as its original CLI.
     * This is not authorization for the dedicated REGAL cron or a resend.
     */
    public static function legacyGiftReceiptMode(): bool
    {
        $cutover = filter_var(
            getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE
        );
        $env = getenv('SIF_ENV');
        return $cutover === false
            && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1'
            && ($env === 'development'
                || (in_array($env, ['preproduction', 'production'], true)
                    && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1'));
    }

    /**
     * A v1 message is not sufficient proof of legacy ownership: both
     * producers use v1. A persisted cutover billing snapshot, inconsistent
     * intent or unknown provenance must not fall back after flag rollback.
     * No-intent historical recovery was already supported by the old service.
     */
    private static function legacyGiftReceiptPredicate(): string
    {
        return "notification_outbox.TEMPLATE_CODE = 'GIFT_PAYMENT_CONFIRMED'
            AND notification_outbox.TEMPLATE_VERSION = 'v1'
            AND JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.source_type')) = 'REGAL'
            AND JSON_TYPE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.ds_order')) = 'STRING'
            AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.ds_order')), '') <> ''
            AND JSON_TYPE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.gift_id')) IN ('INTEGER','UNSIGNED INTEGER')
            AND JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.gift_id')) REGEXP '^[1-9][0-9]*$'
            AND notification_outbox.RECIPIENT_TYPE = 'COMPRADOR'
            AND notification_outbox.IDEMPOTENCY_KEY = CONCAT('NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:', JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.ds_order')))
            AND notification_outbox.CORRELATION_ID = CONCAT('REDSYS|', JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.ds_order')))
            AND NOT EXISTS (
                SELECT 1 FROM redsys_payment_intent i
                 WHERE i.DS_ORDER = JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.ds_order'))
                   AND (COALESCE(i.SOURCE_TYPE, '') <> 'REGAL'
                        OR COALESCE(i.SOURCE_ID, '') <> JSON_UNQUOTE(JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.gift_id'))
                        OR i.SNAPSHOT_JSON IS NULL
                        OR JSON_TYPE(i.SNAPSHOT_JSON) <> 'OBJECT'
                        OR COALESCE(JSON_TYPE(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.gift')), '') <> 'OBJECT'
                        OR JSON_CONTAINS_PATH(i.SNAPSHOT_JSON, 'one',
                            '$.confirmed_billing', '$.confirmed_gift_scope',
                            '$.billing_confirmed_at', '$.fiscal_checkout_evidence') = 1)
            )";
    }

    private function isLegacyGiftReceipt(\PDO $sif, string $uuid): bool
    {
        if ($this->allowedCodes !== self::APPROVED_CODES || !self::legacyGiftReceiptMode()) {
            return false;
        }
        $query = $sif->prepare(
            'SELECT 1 FROM notification_outbox WHERE UUID_NOTIFICATION = ? AND ('
            . self::legacyGiftReceiptPredicate() . ')'
        );
        if (!$query instanceof \PDOStatement || !$query->execute([$uuid])) {
            throw new \RuntimeException('Legacy gift receipt provenance lookup failed');
        }
        $result = $query->fetchColumn();
        $state = $query->errorCode();
        if ($state !== null && $state !== '' && !in_array($state, ['00000', '02000'], true)) {
            throw new \RuntimeException('Legacy gift receipt provenance unavailable');
        }
        return $result !== false;
    }
    /** Only the dedicated manual F1 cron may consume these two notice kinds. */
    public const MANUAL_INVOICE_CODES = [
        ManualIndependentInvoiceNotice::TEMPLATE,
        ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE,
        ManualWorkspaceInvoiceMail::PRIMARY,
        ManualWorkspaceInvoiceMail::COPY,
        ManualWorkspaceInvoiceMail::DIRECT_PRIMARY,
        ManualWorkspaceInvoiceMail::DIRECT_COPY,
        InvoicePaymentLinkMail::CODE,
    ];

    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private NotificationMailComposer $composer,
        private ?NotificationMailTransportInterface $transport = null,
        ?array $scopedCodes = null,
        private ?\Closure $transportResolver = null
    ) {
        // Only exact, code-owned scopes may be supplied. In particular,
        // the payment receipts cron must NOT claim gifts, invoices, course
        // academic/staff notices or any future generic template by accident.
        $isLegacy = $scopedCodes !== null
            && $scopedCodes === CourseLegacyNoticePolicy::acceptedCodes();
        $isDeniedPayment = $scopedCodes !== null
            && $scopedCodes === RedsysDeniedPaymentNoticePolicy::codes();
        $isPaymentReceipts = $scopedCodes !== null
            && $scopedCodes === self::PAYMENT_RECEIPT_CODES;
        $isManualInvoice = $scopedCodes !== null
            && $scopedCodes === self::MANUAL_INVOICE_CODES;
        $isGiftReceipts = $scopedCodes !== null && $scopedCodes === self::GIFT_RECEIPT_CODES;
        $isGiftFiscal = $scopedCodes !== null && $scopedCodes === self::GIFT_FISCAL_CODES;
        if ($scopedCodes !== null && !$isLegacy && !$isPaymentReceipts && !$isDeniedPayment && !$isGiftReceipts && !$isGiftFiscal && !$isManualInvoice) {
            throw new \InvalidArgumentException('Unapproved notification worker scope');
        }
        if ($this->transportResolver !== null && ($scopedCodes !== null || $this->transport !== null))
            throw new \InvalidArgumentException('Template transport resolver is generic-only');
        $this->allowedCodes = $scopedCodes ?? self::APPROVED_CODES;
        $this->legacyCourseScope = $isLegacy;
        $this->deniedPaymentScope = $isDeniedPayment;
        $this->giftReceiptScope = $isGiftReceipts;
        $this->manualInvoiceScope = $isManualInvoice;
        $this->paymentReceiptScope = $isPaymentReceipts;
    }

    /** @var list<string> */
    private array $allowedCodes;
    private bool $legacyCourseScope = false;
    private bool $deniedPaymentScope = false;
    private bool $giftReceiptScope = false;
    private bool $manualInvoiceScope = false;
    private bool $paymentReceiptScope = false;

    /** Exactly the same manual lanes are used by selection, direct processing
     * and cron diagnostics. A disabled producer must not poison PENDING rows. */
    public static function manualInvoiceEligibleCodes(): array
    {
        $codes=self::MANUAL_INVOICE_CODES;
        if (!ManualWorkspaceInvoiceMail::enabled())
            $codes=array_values(array_diff($codes,[ManualWorkspaceInvoiceMail::PRIMARY,ManualWorkspaceInvoiceMail::COPY]));
        if (!ManualWorkspaceInvoiceMail::directDeliveryEnabled())
            $codes=array_values(array_diff($codes,[ManualWorkspaceInvoiceMail::DIRECT_PRIMARY,ManualWorkspaceInvoiceMail::DIRECT_COPY]));
        if (!InvoicePaymentLinkMail::enabled())
            $codes=array_values(array_diff($codes,[InvoicePaymentLinkMail::CODE]));
        return $codes;
    }

    /** Enforced on processOne and runBatch BEFORE querying or SMTP. */
    private function assertManualInvoiceSmtpEnabled(bool $sendReal): void
    {
        if ($this->manualInvoiceScope && $sendReal
            && !TransitionalCronEnvironment::mailReady('MANUAL')) {
            throw new \LogicException('Manual invoice SMTP requires DEV QA authorization');
        }
    }

    private function assertLegacyCourseSmtpEnabled(bool $sendReal): void
    {
        // Both the private Comvive wrapper AND the worker itself enforce
        // this boundary. A caller cannot bypass it by invoking processOne()
        // directly or passing an approved custom scope in another environment.
        if ($this->legacyCourseScope && $sendReal
            && (!TransitionalCronEnvironment::mailReady('LEGACY_COURSE')
                || (getenv('SIF_ENV') !== 'production' && getenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED') !== '1')
                || !CourseLegacyNoticePolicy::validCutoff((string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: ''))
                || (getenv('SIF_ENV') === 'development' && !CourseLegacyNoticePolicy::webRuntimeQaCompatible(
                    getenv('WEB_DEV_SMTP_MODE'),
                    getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
                    getenv('SIF_DEV_SMTP_TEST_RECIPIENT')
                )))) {
            throw new \LogicException('Legacy CURS SMTP requires explicit DEV QA authorization');
        }
    }

    private function assertDeniedPaymentSmtpEnabled(bool $sendReal): void
    {
        if ($this->deniedPaymentScope && $sendReal
            && (!RedsysDeniedPaymentNoticePolicy::smtpAllowed()
                || $this->allowedCodes !== RedsysDeniedPaymentNoticePolicy::codes()
                || !CourseLegacyNoticePolicy::validCutoff(
                    (string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: '')
                )
                || (getenv('SIF_ENV') === 'development' && !CourseLegacyNoticePolicy::webRuntimeQaCompatible(
                    getenv('WEB_DEV_SMTP_MODE'),
                    getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
                    getenv('SIF_DEV_SMTP_TEST_RECIPIENT')
                )))) {
            throw new \LogicException('Denied-payment SMTP requires explicitly approved environment and scope');
        }
    }

    public function runBatch(
        \PDO $sif,
        \PDO $legacy,
        string $documentRoot,
        int $limit = 25,
        bool $sendReal = false
    ): array {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Notification batch limit must be 1..100');
        }
        $this->assertLegacyCourseSmtpEnabled($sendReal);
        $this->assertDeniedPaymentSmtpEnabled($sendReal);
        $this->assertManualInvoiceSmtpEnabled($sendReal);
        if ($sendReal && $this->manualInvoiceScope) {
            ManualInvoiceMailCronReport::assertDocumentRoot($documentRoot,dirname(__DIR__,2));
        }
        if ($sendReal && getenv('SIF_ENV') === 'production'
            && ($this->paymentReceiptScope || $this->legacyCourseScope || $this->manualInvoiceScope)) {
            if ($this->paymentReceiptScope && !TransitionalCronEnvironment::productionMailReady('RECEIPT')) {
                throw new \LogicException('PACK/GRUP production SMTP not authorized');
            }
            TransitionalCronEnvironment::assertConnectedDatabases($sif, $legacy);
        }
        if ($sendReal && $this->manualInvoiceScope && getenv('SIF_ENV') !== 'production') {
            TransitionalCronEnvironment::assertConnectedDatabases($sif, $legacy);
        }
        // Batch entrypoint has the same pre-I/O safety fence as processOne().
        // A bad real-send configuration must not even enumerate outbox rows.
        if ($sendReal && $this->transport === null && $this->transportResolver === null) {
            throw new \LogicException('Real notification delivery has no configured transport');
        }
        if ($sendReal && $this->giftReceiptScope && !self::giftSmtpReady()) {
            throw new \LogicException('REGAL SMTP requires explicit environment authorization');
        }
        $eligible = $this->manualInvoiceScope ? self::manualInvoiceEligibleCodes() : $this->allowedCodes;
        $legacyGiftFilter = '';
        if (!$this->manualInvoiceScope) {
            if ($sendReal && $this->deniedPaymentScope && getenv('SIF_ENV')==='production') {
                $eligible=array_values(array_intersect($eligible,RedsysDeniedPaymentNoticePolicy::codes(true)));
            }
            if ($sendReal && !$this->paymentReceiptScope && TransitionalCronEnvironment::productionMailReady('RECEIPT')) {
                $eligible = array_values(array_diff($eligible, self::PAYMENT_RECEIPT_CODES));
            }
            if (!InvoicePaymentLinkMail::enabled()) $eligible=array_values(array_diff($eligible,[InvoicePaymentLinkMail::CODE]));
            if (!GiftFiscalDeliveryProducer::enabled()) {
                $eligible = array_values(array_diff($eligible,[GiftFiscalDeliveryPlanner::TEMPLATE]));
            }
            if (!RedsysDeniedPaymentNoticePolicy::giftEnabled()) {
                $eligible = array_values(array_diff($eligible,RedsysDeniedPaymentNoticePolicy::codesFor('REGAL')));
            }
            if ($sendReal && (!self::giftSmtpReady()
                || (getenv('SIF_ENV') === 'production' && !$this->giftReceiptScope))) {
                if ($this->allowedCodes === self::APPROVED_CODES && self::legacyGiftReceiptMode()) {
                    $eligible = array_values(array_diff($eligible, [GiftCardRecoveryService::RESEND, GiftPaymentResguard::CODE]));
                    // Filter before LIMIT so blocked new rows cannot starve the
                    // historical queue or unrelated notification templates.
                    $legacyGiftFilter = " AND (TEMPLATE_CODE <> 'GIFT_PAYMENT_CONFIRMED' OR ("
                        . self::legacyGiftReceiptPredicate() . "))";
                } else {
                    $eligible = array_values(array_diff($eligible, self::GIFT_RECEIPT_CODES));
                }
            }
            if ($sendReal && getenv('SIF_GIFT_CARD_RECOVERY_ENABLED') !== '1') {
                $eligible = array_values(array_diff($eligible, [GiftCardRecoveryService::RESEND]));
            }
            if ($sendReal && !GiftPaymentResguard::smtpAllowed()) {
                $eligible = array_values(array_diff($eligible, [GiftPaymentResguard::CODE]));
            }
        }
        if ($eligible === []) return [];
        if (getenv('SIF_ENV') !== 'development') {
            $eligible = array_values(array_diff($eligible, ['UC049_DEV_INVOICE_QA']));
        }
        $codes = implode(', ', array_map(
            static fn(string $code): string => "'" . $code . "'",
            $eligible
        ));
        // NotificationOutboxDeliveryService claims using Europe/Madrid.
        // Compare and postpone in the SAME clock domain; MySQL may run UTC.
        $nowMadrid = $this->nowMadrid();
        $query = $sif->prepare(
            "SELECT UUID_NOTIFICATION FROM notification_outbox
             WHERE STATUS = 'PENDING'
               AND TEMPLATE_CODE IN (" . $codes . ")
               AND (TEMPLATE_CODE <> 'COURSE_CHANGE_CONFIRMED' OR JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON,'$.usoc')) = 'true')
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= ?)"
             . $legacyGiftFilter . "
             ORDER BY ID ASC LIMIT " . $limit
        );
        // A silent PDO error is NOT an empty batch: monitoring must fail
        // closed and the operator must investigate before any delivery.
        if (!$query instanceof \PDOStatement || !$query->execute([$nowMadrid])) {
            throw new \RuntimeException('Notification batch selection failed');
        }
        $uuids = $query->fetchAll(\PDO::FETCH_COLUMN);
        // PDO::ERRMODE_SILENT can return an empty-looking result after a
        // failed fetch. Only SQLSTATE success / no-data permits an empty lot.
        $batchState = $query->errorCode();
        if (!is_array($uuids) || ($batchState !== null && $batchState !== ''
            && !in_array($batchState, ['00000', '02000'], true))) {
            throw new \RuntimeException('Notification batch results unavailable');
        }
        $results = [];
        foreach ($uuids as $uuid) {
            $results[] = $this->processOne(
                $sif, $legacy, (string) $uuid, $documentRoot, $sendReal
            );
        }
        return $results;
    }

    public function processOne(
        \PDO $sif,
        \PDO $legacy,
        string $uuid,
        string $documentRoot,
        bool $sendReal = false
    ): array {
        if (!self::validNotificationUuid($uuid)) {
            throw new \InvalidArgumentException('Invalid notification UUID');
        }
        $this->assertLegacyCourseSmtpEnabled($sendReal);
        $this->assertDeniedPaymentSmtpEnabled($sendReal);
        $this->assertManualInvoiceSmtpEnabled($sendReal);
        if ($sendReal && $this->manualInvoiceScope) {
            ManualInvoiceMailCronReport::assertDocumentRoot($documentRoot,dirname(__DIR__,2));
        }
        if ($sendReal && getenv('SIF_ENV') === 'production'
            && ($this->paymentReceiptScope || $this->legacyCourseScope || $this->manualInvoiceScope)) {
            if ($this->paymentReceiptScope && !TransitionalCronEnvironment::productionMailReady('RECEIPT')) {
                throw new \LogicException('PACK/GRUP production SMTP not authorized');
            }
            TransitionalCronEnvironment::assertConnectedDatabases($sif, $legacy);
        }
        if ($sendReal && $this->manualInvoiceScope && getenv('SIF_ENV') !== 'production') {
            TransitionalCronEnvironment::assertConnectedDatabases($sif, $legacy);
        }
        // Fail BEFORE any source read, composer or outbox claim. Otherwise a
        // pre-SMTP preparation failure could be marked FAILED even though no
        // transport was configured for this invocation.
        if ($sendReal && $this->transport === null && $this->transportResolver === null) {
            throw new \LogicException('Real notification delivery has no configured transport');
        }
        if ($sendReal && $this->giftReceiptScope && !self::giftSmtpReady()) {
            throw new \LogicException('REGAL SMTP requires explicit environment authorization');
        }
        $statement = $sif->prepare(
            'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
        );
        // Do not report NOT_FOUND when the SELECT itself failed in
        // PDO::ERRMODE_SILENT. In that case the outbox status is unknown.
        if (!$statement instanceof \PDOStatement || !$statement->execute([$uuid])) {
            throw new \RuntimeException('Notification outbox lookup failed');
        }
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            // Missing row is not the same as a failed fetch in SILENT mode.
            $fetchState = $statement->errorCode();
            if ($fetchState !== null && $fetchState !== ''
                && !in_array($fetchState, ['00000', '02000'], true)) {
                throw new \RuntimeException('Notification outbox fetch failed');
            }
            return ['uuid_notification' => $uuid, 'status' => 'NOT_FOUND'];
        }
        if (!is_array($row)) {
            throw new \RuntimeException('Notification outbox result invalid');
        }
        if ($sendReal && !$this->paymentReceiptScope && TransitionalCronEnvironment::productionMailReady('RECEIPT')
            && in_array($row['TEMPLATE_CODE'] ?? null, self::PAYMENT_RECEIPT_CODES, true)) {
            return ['uuid_notification'=>$uuid,'status'=>'DEDICATED_RECEIPT_SCOPE','sent'=>false];
        }
        if ($sendReal && $this->deniedPaymentScope && getenv('SIF_ENV')==='production'
            && !in_array($row['TEMPLATE_CODE']??null,RedsysDeniedPaymentNoticePolicy::codes(true),true)) {
            return ['uuid_notification'=>$uuid,'status'=>'DENIED_LANE_DISABLED','sent'=>false];
        }
        if ((string) $row['STATUS'] !== 'PENDING') {
            return ['uuid_notification' => $uuid, 'status' => (string) $row['STATUS'], 'sent' => false];
        }
        // A historical legacy RESGUARD outbox may predate activation of the
        // same-message archive BCC. Keep it untouched for manual review, but
        // never send a second archive copy when the canonical course worker
        // now owns delivery. Denied-payment RESGUARD remains independent.
        if ($this->legacyCourseScope
            && ($row['TEMPLATE_CODE'] ?? null) === 'COURSE_TPV_RESGUARD'
            && PaymentResguardCopyPolicy::shouldArchive(
                (string) getenv('SIF_ENV'), true
            )) {
            return ['uuid_notification' => $uuid,
                'status' => 'ARCHIVE_OWNED_BY_COURSE_CONFIRMATION',
                'sent' => false];
        }
        if ((string) $row['TEMPLATE_CODE'] === 'UC049_DEV_INVOICE_QA'
            && getenv('SIF_ENV') !== 'development') {
            return ['uuid_notification' => $uuid, 'status' => 'QA_ENV_DENIED', 'sent' => false];
        }
        if (!in_array((string) $row['TEMPLATE_CODE'], $this->allowedCodes, true)) {
            return ['uuid_notification' => $uuid, 'status' => 'UNSUPPORTED_TEMPLATE_REVIEW', 'sent' => false];
        }
        if ($this->manualInvoiceScope
            && in_array($row['TEMPLATE_CODE'],[ManualWorkspaceInvoiceMail::PRIMARY,ManualWorkspaceInvoiceMail::COPY],true)
            && !ManualWorkspaceInvoiceMail::enabled()) {
            return ['uuid_notification'=>$uuid,'status'=>'LINKED_TERMINAL_DISABLED','sent'=>false];
        }
        if ($this->manualInvoiceScope && in_array($row['TEMPLATE_CODE'], [ManualWorkspaceInvoiceMail::DIRECT_PRIMARY, ManualWorkspaceInvoiceMail::DIRECT_COPY], true)
            && !ManualWorkspaceInvoiceMail::directDeliveryEnabled()) {
            return ['uuid_notification'=>$uuid,'status'=>'UC004_MAIL_DISABLED','sent'=>false];
        }
        if ($row['TEMPLATE_CODE']===InvoicePaymentLinkMail::CODE&&!InvoicePaymentLinkMail::enabled())return ['uuid_notification'=>$uuid,'status'=>'INVOICE_LINK_MAIL_DISABLED','sent'=>false];
        if ($row['TEMPLATE_CODE']==='COURSE_CHANGE_CONFIRMED' && (json_decode((string)$row['PAYLOAD_JSON'],true)['usoc'] ?? null)!==true) {
            return ['uuid_notification'=>$uuid,'status'=>'UNSUPPORTED_TEMPLATE_REVIEW','sent'=>false];
        }
        if ($sendReal && ($row['TEMPLATE_CODE'] ?? null) === GiftPaymentResguard::CODE
            && !GiftPaymentResguard::smtpAllowed()) {
            return ['uuid_notification' => $uuid, 'status' => 'GIFT_SMTP_DISABLED', 'sent' => false];
        }
        // Only proven historical purchase receipts may keep using the
        // original generic SMTP route when cutover is OFF.
        if ($sendReal && in_array($row['TEMPLATE_CODE'] ?? null, self::GIFT_RECEIPT_CODES, true)
            && (!self::giftSmtpReady()
                || (getenv('SIF_ENV') === 'production' && !$this->giftReceiptScope))
            && (($row['TEMPLATE_CODE'] ?? null) !== 'GIFT_PAYMENT_CONFIRMED'
                || !$this->isLegacyGiftReceipt($sif, $uuid))) {
            return ['uuid_notification' => $uuid, 'status' => 'GIFT_SMTP_DISABLED', 'sent' => false];
        }
        if ($sendReal && ($row['TEMPLATE_CODE'] ?? null) === GiftCardRecoveryService::RESEND
            && getenv('SIF_GIFT_CARD_RECOVERY_ENABLED') !== '1') {
            return ['uuid_notification' => $uuid, 'status' => 'GIFT_SMTP_DISABLED', 'sent' => false];
        }
        if (in_array($row['TEMPLATE_CODE'] ?? null,RedsysDeniedPaymentNoticePolicy::codesFor('REGAL'),true)
            && !RedsysDeniedPaymentNoticePolicy::giftEnabled()) {
            return ['uuid_notification'=>$uuid,'status'=>'GIFT_SMTP_DISABLED','sent'=>false];
        }
        if (($row['TEMPLATE_CODE'] ?? null) === GiftFiscalDeliveryPlanner::TEMPLATE
            && !GiftFiscalDeliveryProducer::enabled()) {
            return ['uuid_notification'=>$uuid,'status'=>'GIFT_FISCAL_POLICY_DISABLED','sent'=>false];
        }
        $next = (string) ($row['NEXT_ATTEMPT_AT'] ?? '');
        if ($next !== '' && $next > $this->nowMadrid()) {
            return ['uuid_notification' => $uuid, 'status' => 'NOT_DUE', 'sent' => false];
        }

        // Resolve before any preparation, recovery or claim. An unavailable
        // profile leaves the notice pending, with no possible SMTP attempt.
        $transport = $this->transport;
        if ($sendReal && $this->transportResolver !== null) {
            try {
                $transport = ($this->transportResolver)((string)$row['TEMPLATE_CODE']);
                if (!$transport instanceof NotificationMailTransportInterface)
                    throw new \RuntimeException('SMTP_PROFILE_UNAVAILABLE');
            } catch (\Throwable) {
                return ['uuid_notification'=>$uuid,'status'=>'SMTP_PROFILE_UNAVAILABLE','sent'=>false];
            }
        }
        try {
            // Only a real worker invocation can recover a missing authorized
            // invoice link (or publish a missing paid gift card).
            // Dry runs and the postclaim check remain read-only.
            $prepared = $this->composer->prepare($sif, $legacy, $row, $documentRoot, $sendReal, $sendReal);
        } catch (\Throwable $error) {
            if ($sendReal && $this->manualInvoiceScope
                && ($error instanceof \PDOException
                    || ($error instanceof \Prisma\Sif\Exception\SifException && $error->getCode()===503))) {
                // Storage/dependency/SQL read unavailable before any claim or
                // SMTP. Preserve the notice; only a proven conditional
                // postponement authorizes the next scan. Never retry SENDING.
                $this->postponeManualPreparation($sif,$row,5);
                return ['uuid_notification'=>$uuid,'status'=>'WAIT_PREPARATION','sent'=>false];
            }
            // Known PRE-SMTP preparation failure is safe to classify as FAILED;
            // an operator can repair the source and explicitly requeue it.
            if ($sendReal) {
                $claim = $this->manualInvoiceScope
                    ? $this->delivery->claim($sif,$uuid,'SMTP',(string)$row['RECIPIENT_HASH'],(string)$row['TEMPLATE_CODE'])
                    : $this->delivery->claim($sif, $uuid);
                if ($claim['should_send'] === true) {
                    $this->delivery->complete(
                        $sif, $uuid, (string) $claim['uuid_delivery_attempt'],
                        false, null, 'PRE_SEND_CONFLICT'
                    );
                    return ['uuid_notification' => $uuid, 'status' => 'FAILED_PRE_SEND', 'sent' => false];
                }
            }
            return ['uuid_notification' => $uuid, 'status' => 'REVIEW_REQUIRED', 'sent' => false];
        }
        if ($prepared['ready'] !== true) {
            if ($sendReal && $this->manualInvoiceScope && in_array($prepared['reason'] ?? '', ['WAIT_DOCUMENT', 'WAIT_SETTLEMENT'], true)) {
                $this->postponeManualPreparation($sif,$row,1);
            } elseif ($sendReal && in_array($prepared['reason'] ?? '', ['WAIT_DOCUMENT', 'WAIT_SETTLEMENT'], true)) {
                $postpone = $sif->prepare(
                    "UPDATE notification_outbox
                     SET NEXT_ATTEMPT_AT = ?
                     WHERE UUID_NOTIFICATION = ? AND STATUS = 'PENDING'"
                );
                $nextAttempt = (new \DateTimeImmutable(
                    'now', new \DateTimeZone('Europe/Madrid')
                ))->modify('+1 minute')->format('Y-m-d H:i:s.u');
                // A failed postpone is not a confirmed document or settlement delay.
                // Keep this outside the SMTP claim, and alert the operator.
                if (!$postpone instanceof \PDOStatement
                    || !$postpone->execute([$nextAttempt, $uuid])
                    || $postpone->rowCount() !== 1) {
                    // STATUS may have transitioned out of PENDING while the
                    // PDF was inspected. Do not claim a scheduled retry when
                    // the conditional UPDATE affected no row.
                    throw new \RuntimeException('Notification postponement failed');
                }
            }
            $result=['uuid_notification' => $uuid, 'status' => (string) $prepared['reason'], 'sent' => false];
            if($this->manualInvoiceScope&&$result['status']==='WAIT_SETTLEMENT'){
                $diagnostic=InvoicePaymentLinkDiagnostic::normalize($prepared['link_wait']??null);
                if($diagnostic!==null)$result['link_wait']=$diagnostic;
            }
            return $result;
        }
        if (!$sendReal) {
            return ['uuid_notification' => $uuid, 'status' => 'SIMULATED_READY', 'sent' => false];
        }
        // The SIF transaction commits BEFORE any network operation.
        $claim = $this->manualInvoiceScope
                    ? $this->delivery->claim($sif,$uuid,'SMTP',(string)$row['RECIPIENT_HASH'],(string)$row['TEMPLATE_CODE'])
                    : $this->delivery->claim($sif, $uuid);
        if ($claim['should_send'] !== true) {
            return [
                'uuid_notification' => $uuid,
                'status' => (string) $claim['reason'],
                'sent' => false,
            ];
        }

        $attempt = (string) $claim['uuid_delivery_attempt'];
        // Pre-flight rendering was made on a read-only snapshot; a sender or
        // legacy email could have changed between preparation and claim.
        try {
            $refresh = $sif->prepare(
                'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
            );
            $refresh->execute([$uuid]);
            $current = $refresh->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($current)) {
                throw new \RuntimeException('Claimed notification disappeared');
            }
            // An accepted claim must still own a SENDING row at the moment
            // of dispatch. A concurrent reconciliation or an unexpected
            // terminal transition cannot authorize another SMTP send.
            if (!self::stillClaimedForDispatch($current)) {
                // Another actor may have reconciled this exact attempt.
                // Never overwrite its terminal state with FAILED or send a
                // second email. Inspection, not automatic completion/retry.
                return [
                    'uuid_notification' => $uuid,
                    'status' => 'REVIEW_REQUIRED',
                    'reason' => 'POSTCLAIM_STATUS_CHANGED',
                    'sent' => false,
                ];
            }
            foreach ([
                'IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION',
                'RECIPIENT_TYPE', 'RECIPIENT_HASH',
                'UUID_FACTURA', 'UUID_PAYMENT', 'CORRELATION_ID',
            ] as $field) {
                if ((string) ($row[$field] ?? '') !== (string) ($current[$field] ?? '')) {
                    throw new \RuntimeException('Claimed notification changed before SMTP');
                }
            }
            // Compare committed JSON objects semantically: MySQL may reorder
            // members, while missing/extra keys, types and list order matter.
            // Reject any real mutation before opening the SMTP transport.
            if (!self::samePayloadJson(
                (string) ($row['PAYLOAD_JSON'] ?? ''),
                (string) ($current['PAYLOAD_JSON'] ?? '')
            )) {
                throw new \RuntimeException('Claimed notification payload changed before SMTP');
            }
            // Revalidate legacy provenance immediately before SMTP.
            if (($current['TEMPLATE_CODE'] ?? null) === 'GIFT_PAYMENT_CONFIRMED'
                && (!self::giftSmtpReady() || (getenv('SIF_ENV') === 'production' && !$this->giftReceiptScope))
                && !$this->isLegacyGiftReceipt($sif, $uuid)) {
                throw new \RuntimeException('Gift receipt provenance changed after claim');
            }
            if (($current['TEMPLATE_CODE'] ?? null) === GiftPaymentResguard::CODE
                && (!self::giftSmtpReady() || !GiftPaymentResguard::smtpAllowed()
                    || (getenv('SIF_ENV') === 'production' && !$this->giftReceiptScope))) {
                throw new \RuntimeException('Gift resguard SMTP authorization changed after claim');
            }
            if (($current['TEMPLATE_CODE'] ?? null) === GiftCardRecoveryService::RESEND
                && (!self::giftSmtpReady() || getenv('SIF_GIFT_CARD_RECOVERY_ENABLED') !== '1'
                    || (getenv('SIF_ENV') === 'production' && !$this->giftReceiptScope))) {
                throw new \RuntimeException('Gift resend SMTP authorization changed after claim');
            }
            if (($current['TEMPLATE_CODE'] ?? null) === GiftFiscalDeliveryPlanner::TEMPLATE
                && !GiftFiscalDeliveryProducer::enabled()) {
                throw new \RuntimeException('REGAL fiscal delivery policy disabled after claim');
            }
            if ($this->manualInvoiceScope && (!TransitionalCronEnvironment::mailReady('MANUAL')
                || !in_array($current['TEMPLATE_CODE'],self::manualInvoiceEligibleCodes(),true))) {
                throw new \RuntimeException('Manual mail authorization changed after claim');
            }
            $latest = $this->composer->prepare($sif, $legacy, $current, $documentRoot);
            if ($latest['ready'] !== true
                || $latest['to'] !== $prepared['to']
                || $latest['subject'] !== $prepared['subject']
                || $latest['text'] !== $prepared['text']
                || $latest['html'] !== $prepared['html']
                || ($latest['dev_qa_banner'] ?? null)
                    !== ($prepared['dev_qa_banner'] ?? null)
                || ($latest['archive_payment_copy'] ?? false)
                    !== ($prepared['archive_payment_copy'] ?? false)
                || hash('sha256', serialize($latest['attachments']))
                    !== hash('sha256', serialize($prepared['attachments']))
            ) {
                throw new \RuntimeException('Notification changed after claim');
            }
            // Record the actual fiscal-only dispatch scope on the durable
            // attempt before transport. Failure is a definitive pre-send conflict.
            if (($current['TEMPLATE_CODE'] ?? null) === GiftFiscalDeliveryPlanner::TEMPLATE) {
                GiftFiscalDeliveryReceipt::recordBeforeTransport($sif, $current, $attempt, $latest);
            }
        } catch (\Throwable $error) {
            // Definitive PRE-TRANSPORT error: no SMTP send occurred. It may be
            // manually reviewed and requeued, but is never retried on autopilot.
            $this->delivery->complete($sif, $uuid, $attempt, false, null, 'PRE_SEND_CONFLICT');
            return ['uuid_notification' => $uuid, 'status' => 'FAILED_PRE_SEND', 'sent' => false];
        }

        try {
            $providerRef = $transport->send(
                $prepared,
                (string) $row['IDEMPOTENCY_KEY']
            );
        } catch (\Throwable $error) {
            // Timeout or a crash following SMTP 250 is unknowable locally.
            // Keep SENDING for operator investigation: NEVER second send.
            return ['uuid_notification' => $uuid, 'status' => 'AMBIGUOUS_REVIEW', 'sent' => false];
        }

        try {
            $completed = $this->delivery->complete($sif, $uuid, $attempt, true, $providerRef);
            return [
                'uuid_notification' => $uuid,
                'status' => (string) $completed['status'],
                'sent' => true,
                // Provider acknowledged one SMTP envelope with buyer + BCC,
                // never a second independent mail. Do not imply inbox delivery.
                'archive_copy_with_smtp' =>
                    $transport instanceof NotificationPhpMailerTransport
                    && PaymentResguardCopyPolicy::shouldArchive(
                        (string) getenv('SIF_ENV'),
                        ($prepared['archive_payment_copy'] ?? null) === true
                    ),
            ];
        } catch (\Throwable $error) {
            // SMTP may have accepted and DB acknowledgement failed.
            return ['uuid_notification' => $uuid, 'status' => 'ACCEPTED_UNRECORDED_REVIEW', 'sent' => true];
        }
    }

    /**
     * Pure guard re-evaluated after the exclusive claim. No transport can run
     * if an external reconciliation changed the persisted delivery state.
     */
    /**
     * Shared CLI/worker scope guard. No database lookup or transport side
     * effects may follow a malformed notification id.
     */
    public static function validNotificationUuid(string $uuid): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
            $uuid
        ) === 1;
    }

    private static function stillClaimedForDispatch(array $row): bool
    {
        return ($row['STATUS'] ?? null) === 'SENDING';
    }

    /**
     * Compare persisted JSON objects, not their MySQL serialization order.
     * Reject changes to field names, scalar types, nested objects and list
     * ordering. This is strictly pre-transport; never triggers a second send.
     */
    private static function samePayloadJson(string $before, string $after): bool
    {
        try {
            $old = json_decode($before, false, 64, JSON_THROW_ON_ERROR);
            $current = json_decode($after, false, 64, JSON_THROW_ON_ERROR);
            if (!$old instanceof \stdClass || !$current instanceof \stdClass) {
                return false;
            }
            $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;
            return json_encode(self::canonicalJsonValue($old), $flags)
                === json_encode(self::canonicalJsonValue($current), $flags);
        } catch (\JsonException | \ValueError) {
            return false;
        }
    }

    private static function canonicalJsonValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);
            $ordered = new \stdClass();
            foreach ($fields as $key => $item) {
                $ordered->{(string) $key} = self::canonicalJsonValue($item);
            }
            return $ordered;
        }
        if (is_array($value)) {
            return array_map(self::canonicalJsonValue(...), $value);
        }
        return $value;
    }

    private function postponeManualPreparation(\PDO $sif,array $row,int $minutes): void
    {
        $next=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))
            ->modify('+'.$minutes.' minutes')->format('Y-m-d H:i:s.u');
        $q=$sif->prepare("UPDATE notification_outbox SET NEXT_ATTEMPT_AT=?
            WHERE UUID_NOTIFICATION=? AND STATUS='PENDING' AND TEMPLATE_CODE=?
              AND RECIPIENT_HASH=? AND (NEXT_ATTEMPT_AT <=> ?)");
        if (!$q instanceof \PDOStatement || !$q->execute([$next,$row['UUID_NOTIFICATION'],
            $row['TEMPLATE_CODE'],$row['RECIPIENT_HASH'],$row['NEXT_ATTEMPT_AT']??null])
            || $q->rowCount()!==1) {
            throw new \RuntimeException('Manual notification postponement not confirmed');
        }
    }

    private function nowMadrid(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u');
    }

}

