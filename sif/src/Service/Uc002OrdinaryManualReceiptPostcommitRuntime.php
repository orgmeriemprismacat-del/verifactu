<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * UC-002 -> UC-047 -> UC-058: ONE optional post-COMMIT handoff for an already
 * confirmed, ordinary INTRANET course CHARGE on an existing F1/A invoice.
 *
 * The payment writer and WEB monetary projector remain the original owners.
 * This class never creates a payment, invoice, external email or HTTP route.
 * The UC-047 writer is reused; the UC-058 existing manual receipt queue is
 * reused. Errors cannot change an already-committed CHARGE result.
 */
final class Uc002OrdinaryManualReceiptPostcommitRuntime
{
    public function __construct(
        private ?\Closure $summarize = null,
        private ?\Closure $enqueue = null
    ) {}

    public function afterCommit(
        PDO $sif, array $config, array $command, array $receipt, array $projection
    ): array {
        $uuidPayment = $receipt['uuid_payment'] ?? null;
        $pending = [
            'status' => 'PENDING',
            'uuid_payment' => is_string($uuidPayment) ? $uuidPayment : null,
            'web_summary_status' => 'PENDING_OR_REVIEW',
            'notification_queued' => false,
            'smtp_attempted' => false,
            'retry_payment' => false,
        ];

        // All flags default to OFF; no control in the browser can enable them.
        // The enrollment payment pilot and WEB projection are separately
        // gated by register.php and Uc002WebPaymentProjectionRuntime.
        if (getenv('SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED') !== '1'
            || getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1'
            || getenv('SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED') !== '1'
            || getenv('SIF_UC047_WEB_WRITE_ENABLED') !== '1') {
            return $pending;
        }

        try {
            $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
            if ((!in_array($environment, ['development', 'test', 'preproduction'], true)&&!ManualLinkedRuntime::active(null,true))
                || ($config['env'] ?? null) !== $environment
                || $sif->inTransaction()
                || ($receipt['ok'] ?? null) !== true
                || !is_bool($receipt['idempotency_reused'] ?? null)
                || !self::uuid($uuidPayment)
                || ($command['source_channel'] ?? null) !== 'INTRANET'
                || !in_array($command['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
                || ($command['movement_type'] ?? null) !== 'CHARGE'
                || !is_string($command['idempotency_key'] ?? null)
                || preg_match(
                    '/^INTRANET\|PAGAMENT\|COMMAND:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                    $command['idempotency_key']
                ) !== 1
                || ($projection['status'] ?? null) !== 'PROJECTED'
                || ($projection['retry_payment'] ?? null) !== false
            ) {
                throw new \LogicException('Ordinary confirmed receipt source is unavailable');
            }
            // The original ordinary WEB projector has already verified the
            // committed SIF CHARGE. Repeat its PURE input/ACK boundaries here
            // before starting a versioned UC-047 summary writer, so this
            // optional runtime cannot be called later with browser-only proof.
            Uc002PostcommitAckGuard::assertCoherent($receipt);
            Uc002PostcommitReceiptSourceGuard::assertPayload($command);
            $allocations = $command['allocations'] ?? null;
            if (!is_array($allocations) || !array_is_list($allocations)
                || count($allocations) !== 1
                || !is_array($allocations[0])
                || ($allocations[0]['allocation_type'] ?? null) !== 'INVOICE_PAYMENT') {
                throw new \LogicException('Ordinary receipt allocation must be unique');
            }
            // This is only a postcommit observer: still require the exact
            // textual cents of the original authenticated monetary command,
            // including the single allocation, before any WEB journal write.
            $amount = StrictMoneyCents::parse(ExactSqlDecimal::normalize($command['amount'] ?? null));
            $allocated = StrictMoneyCents::parse(
                ExactSqlDecimal::normalize($allocations[0]['amount'] ?? null)
            );
            if ($amount <= 0 || $allocated !== $amount) {
                throw new \LogicException('UC002 ordinary notice amount mismatch');
            }
            $invoice = $allocations[0]['uuid_factura'] ?? null;
            if (!self::uuid($invoice)
                || ($projection['uuid_factura'] ?? null) !== $invoice
                || (array_key_exists('uuid_factura', $receipt)
                    && ($receipt['uuid_factura'] ?? null) !== $invoice)) {
                throw new \LogicException('Original invoice and WEB projection identities differ');
            }
            $enrollments = $projection['enrollments'] ?? null;
            if (!is_array($enrollments) || !array_is_list($enrollments)
                || count($enrollments) !== 1 || !is_array($enrollments[0])
                || !is_int($enrollments[0]['inscription_id'] ?? null)
                || $enrollments[0]['inscription_id'] <= 0
                || !is_string($enrollments[0]['projected_payment'] ?? null)
                || preg_match(
                    '/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',
                    $enrollments[0]['projected_payment']
                ) !== 1
                || !preg_match('/[1-9]/', $enrollments[0]['projected_payment'])) {
                throw new \LogicException('Ordinary receipt enrollment is not unambiguous');
            }

            // The UC-047 journal verifies the original confirmed UUID_PAYMENT
            // from SIF again. It must describe exactly ONE original invoice.
            $family = ['status' => 'PROJECTED', 'retry_payment' => false];
            $summary = $this->summarize !== null
                ? ($this->summarize)($sif, $config, $uuidPayment, $family)
                : (new Uc047PostcommitInvoiceSummaryRuntime(
                    null, 'SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED'
                ))->afterCommit($sif, $config, $uuidPayment, $family);
            if (!Uc023PostcommitManualNoticeRuntime::verifiedUc047Summary(
                is_array($summary) ? $summary : [], $uuidPayment
            ) || ($summary['invoice_count'] ?? null) !== 1) {
                return $pending + ['code' => 'UC047_ORDINARY_SUMMARY_PENDING_OR_REVIEW'];
            }

            $webStatus = 'VERIFIED';
            try {
                $outcome = $this->enqueue !== null
                    ? ($this->enqueue)($sif, $config, $uuidPayment)
                    : (new ManualCourseReceiptNoticeService(
                        new NotificationOutboxRepository(new UuidGenerator())
                    ))->queue(
                        $sif,
                        Uc002ManualNoticeWebReader::connect($environment, $sif, $config),
                        $uuidPayment
                    );
                if (!is_array($outcome)
                    || !Uc023PostcommitManualNoticeRuntime::confirmedQueueResult($outcome)) {
                    throw new \LogicException('Manual receipt outbox outcome ambiguous');
                }
                return [
                    'status' => 'QUEUED_OR_REUSED',
                    'uuid_payment' => $uuidPayment,
                    'web_summary_status' => $webStatus,
                    'uuid_notification' => $outcome['uuid_notification'],
                    'outbox_status' => $outcome['status'],
                    'idempotency_reused' => $outcome['idempotency_reused'],
                    'notification_queued' => true,
                    'smtp_attempted' => false,
                    'retry_payment' => false,
                ];
            } catch (\Throwable) {
                return array_replace($pending, [
                    'web_summary_status' => $webStatus,
                    'code' => 'UC058_ORDINARY_OUTBOX_PENDING_OR_REVIEW',
                ]);
            }
        } catch (\Throwable) {
            // Never return a payment failure or allow a new charge after
            // the fiscal/payment COMMIT has already been acknowledged.
            return $pending + ['code' => 'UC002_ORDINARY_NOTICE_SOURCE_REQUIRES_REVIEW'];
        }
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $value
            ) === 1;
    }
}
