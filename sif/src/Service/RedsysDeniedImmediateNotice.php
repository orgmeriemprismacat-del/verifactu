<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Best-effort, post-HTTP-ACK notification of a signed, final Redsys CURS KO.
 *
 * The bank callback must finish both the canonical COMMIT and its HTTP reply
 * BEFORE calling this. It never performs a fiscal/payment mutation and never
 * sends SMTP before the outbox is committed. Comvive's existing planner/worker
 * remain the recovery path if this PHP-FPM continuation is interrupted.
 */
final class RedsysDeniedImmediateNotice
{
    /** @return array{status:string,queued:int,sent:int,review:int} */
    public function afterBankAcknowledgement(\PDO $sif, array $config, string $dsOrder): array
    {
        $empty = ['status' => 'DISABLED', 'queued' => 0, 'sent' => 0, 'review' => 0];
        if (($config['env'] ?? null) !== 'development'
            || getenv('SIF_ENV') !== 'development'
            || getenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED') !== '1') {
            return $empty;
        }
        if ($sif->inTransaction()) {
            throw new \LogicException('Immediate denied payment mail cannot run inside callback transaction');
        }
        $cutoff = trim((string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: ''));
        if (!CourseLegacyNoticePolicy::validCutoff($cutoff)) {
            return ['status' => 'CUTOFF_REQUIRED', 'queued' => 0, 'sent' => 0, 'review' => 1];
        }
        // Stage both role-scoped outbox records first, even if SMTP is not
        // currently enabled. The recurring Comvive worker can deliver later.
        $uuids = (new CourseLegacyNoticeOutboxPlanner(
            new NotificationOutboxRepository(new UuidGenerator())
        ))->enqueueDeniedAfterCommit($sif, $dsOrder, $cutoff);
        if ($uuids === []) {
            return ['status' => 'NOT_ELIGIBLE', 'queued' => 0, 'sent' => 0, 'review' => 0];
        }
        $pending = ['status' => 'STAGED_ONLY', 'queued' => count($uuids), 'sent' => 0, 'review' => 0];
        if (getenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED') !== '1'
            || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') {
            return $pending;
        }
        $qa = trim((string) (getenv('SIF_DEV_SMTP_TEST_RECIPIENT') ?: ''));
        if (!filter_var($qa, FILTER_VALIDATE_EMAIL)
            || strpbrk($qa, "\r\n") !== false
            || !CourseLegacyNoticePolicy::webRuntimeQaCompatible(
                getenv('WEB_DEV_SMTP_MODE'),
                getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
                $qa
            )) {
            return ['status' => 'SMTP_QA_BLOCKED', 'queued' => count($uuids), 'sent' => 0, 'review' => 1];
        }
        // A separate read-only WEB connection obtains the original SMTP
        // identity; no credentials are duplicated or logged.
        $web = ConnectionFactory::makeLegacy($config);
        $smtp = (new CoursePaymentLegacySmtpProfile())->resolve($web, 'development');
        $smtp['env'] = 'development';
        $smtp['dev_test_recipient'] = $qa;
        // Keep two independent messages bounded after the bank has been ACKed.
        $smtp['timeout_seconds'] = 8;
        $worker = new PrivatePaymentNotificationWorker(
            new NotificationOutboxDeliveryService(new UuidGenerator()),
            new NotificationMailComposer(),
            new NotificationPhpMailerTransport($smtp),
            CourseLegacyNoticePolicy::codes()
        );
        $sent = 0;
        $review = 0;
        foreach ($uuids as $uuid) {
            try {
                $result = $worker->processOne($sif, $web, $uuid, '', true);
                if (($result['status'] ?? null) === 'SENT'
                    && ($result['sent'] ?? null) === true) {
                    ++$sent;
                } elseif (!in_array((string) ($result['status'] ?? ''), [
                    'SENT', 'PENDING', 'NOT_DUE', 'SIMULATED_READY'
                ], true)) {
                    ++$review;
                }
            } catch (\Throwable) {
                // Independent recipients: one transport error must never
                // prevent attempting the other or change Redsys's HTTP ACK.
                ++$review;
            }
        }
        return [
            'status' => $review > 0 ? 'REVIEW_REQUIRED'
                : ($sent === count($uuids) ? 'SENT' : 'PENDING'),
            'queued' => count($uuids), 'sent' => $sent, 'review' => $review,
        ];
    }
}
