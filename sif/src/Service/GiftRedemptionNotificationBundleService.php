<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Materializes the six legacy UC-018 SMTP side effects as six independent
 * durable outbox rows. Each message can therefore be claimed/completed
 * separately: a partial SMTP failure never forces the already-sent messages to
 * be sent again and never blocks unrelated pending messages in the same bundle.
 */
final class GiftRedemptionNotificationBundleService
{
    public const TEMPLATE_VERSION = '1';
    public const BUNDLE_VERSION = '2';

    private const INTERNAL_DETAIL_PRIMARY = 'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY';
    private const RESGUARD_PRIMARY = 'GIFT_REDEEM_RESGUARD_PRIMARY';
    private const SECRETARY_CONFIRMATION = 'GIFT_REDEEM_SECRETARY_CONFIRMATION';
    private const INTERNAL_DETAIL_GMAIL = 'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL';
    private const RESGUARD_SECONDARY = 'GIFT_REDEEM_RESGUARD_SECONDARY';
    private const STUDENT_CONFIRMATION = 'GIFT_REDEEM_STUDENT_CONFIRMATION';

    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    /**
     * Prepare the complete bundle in a transaction independent of redemption.
     * Existing committed outbox rows remain unchanged; any new rows from a
     * failed preparation roll back together. No automatic retry on an
     * uncertain COMMIT; the next authorized replay uses the same identities.
     */
    public function enqueueAtomically(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        array $execution
    ): array {
        if ($sifDb->inTransaction() || $legacyDb->inTransaction()) {
            throw SifException::conflict('Gift notification preparation requires committed redemption');
        }
        return (new \Prisma\Sif\Database\TransactionRunner($sifDb))->run(
            fn (\PDO $db): array => $this->enqueue($db, $legacyDb, $enrollmentId, $execution)
        );
    }

    /**
     * Record the operational problem after the independent mail transaction.
     * Stable incident identity, no recipients, gift code or exception text.
     * No automatic resolution: delivery may still require operator review.
     */
    public static function recordPreparationFailure(
        \PDO $db,
        int $enrollmentId,
        string $uuidOperation,
        string $uuidEntitlement
    ): void {
        if ($db->inTransaction() || $enrollmentId < 1
            || !self::uuid($uuidOperation) || !self::uuid($uuidEntitlement)) {
            throw SifException::conflict('Gift notification incident context invalid');
        }
        $key = 'UC018-MAIL-BUNDLE|ENT:' . $uuidEntitlement . '|INSC:' . $enrollmentId;
        (new \Prisma\Sif\Database\TransactionRunner($db))->run(
            static function (\PDO $tx) use ($key, $enrollmentId, $uuidOperation): void {
                (new \Prisma\Sif\Repository\IncidentRepository())->openDetailedWithJournal($tx, [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => (string) $enrollmentId,
                    'resource_type' => 'COMMERCIAL_OPERATION',
                    'resource_id' => $uuidOperation,
                    'type' => 'UC018_GIFT_MAIL_BUNDLE_REVIEW',
                    'severity' => 'MEDIUM',
                    'reason_code' => 'UC018_GIFT_MAIL_BUNDLE_REVIEW',
                    'message' => 'Confirmed gift redemption requires notification bundle reconciliation.',
                    'correlation_id' => $key,
                    'idempotency_key' => 'INCIDENT|' . $key,
                ], ['actor_id' => 'uc018-gift-mail', 'actor_role' => 'SYSTEM']);
            }
        );
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) === 1;
    }

    public function enqueue(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        array $execution
    ): array {
        if ($enrollmentId < 1) {
            throw SifException::validation('Invalid gift enrollment notification ID');
        }

        $stage = $execution['stage'] ?? null;
        $redemption = $execution['redemption'] ?? null;
        $legacyReconciliation = $execution['legacy_reconciliation'] ?? null;

        if (!is_array($stage)
            || !is_array($redemption)
            || !is_array($legacyReconciliation)
            || strtoupper((string) ($redemption['status'] ?? '')) !== 'CONSUMED'
            || strtoupper((string) ($legacyReconciliation['status'] ?? '')) !== 'RECONCILED'
        ) {
            throw SifException::conflict(
                'Gift notification cannot be enqueued before successful reconciliation'
            );
        }

        $uuidOperation = trim((string) ($stage['uuid_operation'] ?? ''));
        $uuidEntitlement = trim((string) ($stage['uuid_entitlement'] ?? ''));
        if ($uuidOperation === '' || $uuidEntitlement === '') {
            throw SifException::validation('Gift notification references are incomplete');
        }

        $statement = $legacyDb->prepare(
            'SELECT CORREU FROM inscripcions WHERE ID = ?'
        );
        if (!$statement instanceof \PDOStatement || !$statement->execute([$enrollmentId])) {
            throw SifException::unavailable('Gift enrollment notification recipient unavailable');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || !in_array($statement->errorCode(), [null, '00000', '02000'], true)
            || !is_string($rows[0]['CORREU'] ?? null)) {
            throw SifException::conflict('Gift enrollment notification recipient not unique');
        }
        $studentEmail = trim(strtolower($rows[0]['CORREU']));
        if ($studentEmail === ''
            || filter_var($studentEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw SifException::conflict(
                'Gift enrollment has no valid notification email'
            );
        }

        $messages = [
            [
                'message_code' => self::INTERNAL_DETAIL_PRIMARY,
                'recipient' => 'inscripcions@formacio.prisma.cat',
            ],
            [
                'message_code' => self::RESGUARD_PRIMARY,
                'recipient' => 'resguard.secretaria@formacio.prisma.cat',
            ],
            [
                'message_code' => self::SECRETARY_CONFIRMATION,
                'recipient' => 'inscripcions@formacio.prisma.cat',
            ],
            [
                'message_code' => self::INTERNAL_DETAIL_GMAIL,
                'recipient' => 'inscripcions.prisma@gmail.com',
            ],
            [
                'message_code' => self::RESGUARD_SECONDARY,
                'recipient' => 'resguard.secretaria@formacio.prisma.cat',
            ],
            [
                'message_code' => self::STUDENT_CONFIRMATION,
                'recipient' => $studentEmail,
            ],
        ];

        $notifications = [];
        $allReused = true;

        foreach ($messages as $message) {
            $messageCode = (string) $message['message_code'];
            $recipient = strtolower(trim((string) $message['recipient']));

            $key = sprintf(
                'GIFT_MAIL|ENT:%s|INSC:%d|MSG:%s|V1',
                $uuidEntitlement, $enrollmentId, $messageCode
            );
            $recipientHash = hash('sha256', $recipient);
            // Preserve the immutable identity of historical rows. The delivery
            // claim rejects a pending row whose actual recipient differs.
            $existing = null;
            $addresses = GiftHistoricalNotificationRecoveryService::addresses($messageCode);
            if ($addresses !== null) {
                if (!hash_equals($recipientHash, hash('sha256', $addresses[1]))) {
                    throw SifException::conflict('Gift notification recipient policy mismatch');
                }
                $existing = $this->outbox->findByIdempotencyKey($sifDb, $key);
                $oldHash = hash('sha256', $addresses[0]);
                if ($existing !== null && hash_equals($oldHash, (string) ($existing['RECIPIENT_HASH'] ?? ''))) {
                    $recipientHash = $oldHash;
                }
            }

            $result = $this->outbox->enqueue(
                $sifDb,
                [
                    'idempotency_key' => $key,
                    'template_code' => $messageCode,
                    'template_version' => self::TEMPLATE_VERSION,
                    'recipient_type' => 'EMAIL',
                    'recipient_hash' => $recipientHash,
                    'payload' => [
                        'enrollment_id' => $enrollmentId,
                        'uuid_operation' => $uuidOperation,
                        'uuid_entitlement' => $uuidEntitlement,
                        'bundle_version' => self::BUNDLE_VERSION,
                        'message_code' => $messageCode,
                    ],
                    'correlation_id' => sprintf(
                        'UC018-MAIL|ENT:%s|INSC:%d|MSG:%s',
                        $uuidEntitlement,
                        $enrollmentId,
                        $messageCode
                    ),
                ]
            );

            // The original enqueue above validates the immutable original payload.
            // Only a previously reviewed, atomically superseded original can
            // resolve to its replacement. Never generate one during replay.
            if ($addresses !== null && $result['status'] === 'CANCELLED') {
                // Reload after enqueue: recovery may have committed between
                // the first lookup and enqueue. Never resolve a stale row.
                $cancelled = $this->outbox->findByIdempotencyKey($sifDb, $key);
                if ($cancelled === null || $cancelled['UUID_NOTIFICATION'] !== $result['uuid_notification']
                    || $cancelled['STATUS'] !== 'CANCELLED') {
                    throw SifException::conflict('Cancelled gift notice identity changed');
                }
                if (($cancelled['CANCEL_REASON'] ?? null) === GiftHistoricalNotificationRecoveryService::CANCEL_REASON) {
                    $result = (new GiftHistoricalNotificationRecoveryService(
                        $this->outbox, new SifAuditEventRepository()
                    ))->replacementForReplay($sifDb, $cancelled);
                }
            }

            $notifications[] = [
                'message_code' => $messageCode,
                'uuid_notification' => (string) $result['uuid_notification'],
                'status' => (string) $result['status'],
                'idempotency_reused' => (bool) $result['idempotency_reused'],
            ];
            $allReused = $allReused && (bool) $result['idempotency_reused'];
        }

        return [
            'bundle_version' => self::BUNDLE_VERSION,
            'count' => count($notifications),
            'notifications' => $notifications,
            'idempotency_reused' => $allReused,
        ];
    }
}
