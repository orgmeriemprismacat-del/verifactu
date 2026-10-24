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
            if (!is_array($outcome)
                || !is_string($outcome['uuid_notification'] ?? null)
                || !in_array($outcome['status'] ?? null,
                    ['PENDING','SENDING','SENT'],true)
                || !is_bool($outcome['idempotency_reused'] ?? null)) {
                throw new \LogicException('UC023 notice enqueue outcome is not typed');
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
}
