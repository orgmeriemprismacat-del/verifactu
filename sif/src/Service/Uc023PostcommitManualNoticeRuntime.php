<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * UC-058 manual installment notice handoff AFTER a verified SIF COMMIT and
 * successful UC-023 family projection to WEB. This enqueues ONLY: no SMTP,
 * fiscal or payment writes. A failure must never retry a CHARGE.
 */
final class Uc023PostcommitManualNoticeRuntime
{
    public function __construct(private ?\Closure $enqueue = null) {}

    public function afterCommit(
        PDO $sif, array $config, string $uuidPayment, array $projection,
        array $summary = [], array $originalReceipt = []
    ): array {
        $pending = [
            'status'=>'PENDING',
            'uuid_payment'=>$uuidPayment,
            'notification_queued'=>false,
            'smtp_attempted'=>false,
            'retry_payment'=>false
        ];
        if (getenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED') !== '1'
            || getenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED') !== '1') {
            return $pending;
        }
        // The WEB ACK must describe the same invoice and enrollment that
        // belong to the original committed SIF CHARGE, never a sibling F1.
        if (!self::verifiedUc023Projection($projection, $originalReceipt, $uuidPayment)) {
            return $pending + ['code'=>'UC058_UC023_RECEIPT_IDENTITY_NOT_VERIFIED'];
        }
        // The UC-047 producer has already checked original SIF receipt/journal
        // identity. Requiring its typed ACK here prevents a future caller from
        // queueing based on WEB PROJECTED alone. This is only an eligibility
        // check: the actual notification still re-reads committed SIF/WEB.
        if (!self::verifiedUc047Summary($summary, $uuidPayment)) {
            return $pending + ['code'=>'UC058_UC047_SUMMARY_NOT_VERIFIED'];
        }
        try {
            if ($sif->inTransaction()
                || (!in_array(strtolower(trim((string) (getenv('SIF_ENV') ?: ''))),
                    ['development','test','preproduction'],true)&&!ManualLinkedRuntime::active(null,true))) {
                throw new \LogicException('UC023 notice cannot run inside fiscal transaction');
            }
            if ($this->enqueue !== null) {
                $outcome = ($this->enqueue)($sif,$config,$uuidPayment);
            } else {
                $web = Uc002ManualNoticeWebReader::connect(
                    (string) getenv('SIF_ENV'), $sif, $config
                );
                $outcome = (new ManualCourseReceiptNoticeService(
                    new NotificationOutboxRepository(new UuidGenerator())
                ))->queue($sif,$web,$uuidPayment);
            }
            if (!is_array($outcome) || !self::confirmedQueueResult($outcome)) {
                throw new \LogicException('UC023 notice enqueue outcome is not a durable typed outbox row');
            }
            return [
                'status'=>'QUEUED_OR_REUSED',
                'uuid_notification'=>$outcome['uuid_notification'],
                'idempotency_reused'=>$outcome['idempotency_reused'],
                // Observed durable state: QUEUED_OR_REUSED alone must never
                // be interpreted as a fresh email or delivered message.
                'outbox_status'=>$outcome['status'],
                'notification_queued'=>true,
                'smtp_attempted'=>false,
                'retry_payment'=>false
            ];
        } catch (\Throwable) {
            // A queue/WEB/recipient failure cannot roll back an earlier COMMIT.
            // Preserve original payment identity for inspector/recovery only.
            return $pending + ['code'=>'UC023_MANUAL_RECEIPT_NOTICE_PENDING_OR_REVIEW'];
        }
    }

    /**
     * The family writer returns the exact invoice, enrollment and amount it
     * verified against the committed SIF fiscal family. A bare PROJECTED
     * status is not sufficient evidence to enqueue a receipt.
     *
     * This is only an ACK-shape guard; the queue service still rechecks the
     * original CHARGE, coverage, fiscal invoice and WEB recipient.
     */
    public static function verifiedUc023Projection(
        array $projection, array $originalReceipt = [], string $uuidPayment = ''
    ): bool {
        $invoice = $projection['uuid_factura'] ?? null;
        $inscription = $projection['inscription_id'] ?? null;
        $amount = $projection['projected_payment'] ?? null;
        $originalInvoice = $originalReceipt['uuid_factura'] ?? null;
        $originalEnrollment = $originalReceipt['inscription_id'] ?? null;
        $originalPayment = $originalReceipt['uuid_payment'] ?? null;
        $uuidPattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

        return ($projection['status'] ?? null) === 'PROJECTED'
            && ($projection['retry_payment'] ?? null) === false
            && is_string($invoice) && preg_match($uuidPattern, $invoice) === 1
            && is_string($originalInvoice) && $originalInvoice === $invoice
            && is_string($originalPayment) && $originalPayment === $uuidPayment
            && preg_match($uuidPattern, $originalPayment) === 1
            && is_int($inscription) && $inscription > 0
            && is_int($originalEnrollment) && $originalEnrollment === $inscription
            && is_string($amount)
            && preg_match('/^[0-9]{1,10}\\.[0-9]{2}$/D', $amount) === 1
            && preg_match('/[1-9]/', $amount) === 1;
    }

    /**
     * A successful WEB family projection is not a verified UC-047 summary.
     * Accept only the exact receipt and typed, non-monetary VERIFIED result
     * produced by Uc047PostcommitInvoiceSummaryRuntime.
     */
    public static function verifiedUc047Summary(array $summary, string $uuidPayment): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $uuidPayment
        ) === 1
            && ($summary['status'] ?? null) === 'VERIFIED'
            && ($summary['uuid_payment'] ?? null) === $uuidPayment
            // UC-023 first F1 and UC-002 ordinary receipts require exactly
            // ONE original invoice. A second verified summary item may be a
            // sibling fiscal operation and cannot authorize this notice.
            && ($summary['invoice_count'] ?? null) === 1
            && ($summary['retry_payment'] ?? null) === false
            && ($summary['invoice_issued'] ?? null) === false
            && ($summary['payment_created'] ?? null) === false;
    }

    /**
     * An outbox INSERT can only return PENDING. Already SENDING or SENT means
     * a previous identical idempotency key is being reused, never a fresh
     * queue result. An inconsistent status must not authorize SMTP/retry.
     */
    public static function confirmedQueueResult(array $outcome): bool
    {
        $uuid = $outcome['uuid_notification'] ?? null;
        $status = $outcome['status'] ?? null;
        $reused = $outcome['idempotency_reused'] ?? null;
        return is_string($uuid)
            && preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
                $uuid
            ) === 1
            && is_bool($reused)
            && (
                $status === 'PENDING'
                || ($reused === true && in_array($status, ['SENDING','SENT'], true))
            );
    }
}
