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
        PDO $sif, array $config, string $uuidPayment, array $projection
    ): array {
        $pending = [
            'status'=>'PENDING',
            'uuid_payment'=>$uuidPayment,
            'notification_queued'=>false,
            'smtp_attempted'=>false,
            'retry_payment'=>false
        ];
        if (($projection['status'] ?? null) !== 'PROJECTED'
            || getenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED') !== '1'
            || getenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED') !== '1') {
            return $pending;
        }
        try {
            if ($sif->inTransaction()
                || !in_array(strtolower(trim((string) (getenv('SIF_ENV') ?: ''))),
                    ['development','test','preproduction'],true)) {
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
