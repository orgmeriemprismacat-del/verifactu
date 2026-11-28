<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Recovery of an already committed enrollment. No public code lookup, new
 * enrollment, payment, invoice, or direct SMTP send.
 */
final class GiftRedemptionRecoveryService
{
    public const GRANT = 'INTRANET_GIFT_REDEMPTION_RECOVERY_GRANTED';
    public const CONFIRMATION = 'RECOVER_VERIFIED_GIFT_ENROLLMENT';

    public function __construct(
        private GiftRedemptionTrustedContextResolver $resolver,
        private GiftRedemptionOrchestrator $orchestrator,
        private GiftRedemptionNotificationBundleService $notifications,
        private SifAuditEventRepository $audit
    ) {}

    public static function authorize(array $actor): string
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_GIFT_REDEMPTION_RECOVERY_ENABLED') !== '1'
            || ($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !in_array(self::GRANT, (array) ($actor['roles'] ?? []), true)
            || !is_string($actor['actor_id'] ?? null)
            || trim($actor['actor_id']) === '' || strlen($actor['actor_id']) > 100
            || !is_string($actor['request_id'] ?? null)
            || $actor['request_id'] === ''
        ) {
            throw SifException::forbidden('Gift redemption recovery not authorized');
        }
        $allowed = array_filter(
            array_map('trim', explode(',', (string) getenv('SIF_GIFT_REDEMPTION_RECOVERY_ROLES'))),
            static fn ($role): bool => preg_match('/^[1-9][0-9]{0,9}$/D', $role) === 1
        );
        foreach ((array) $actor['roles'] as $role) {
            if (is_string($role) && in_array($role, $allowed, true)) {
                return $role;
            }
        }
        throw SifException::forbidden('Gift redemption recovery role not authorized');
    }

    /** Explicitly bound gift/enrollment pair; no PII or code in caller output. */
    public function execute(\PDO $sifDb, \PDO $legacyDb, array $actor, array $command): array
    {
        $role = self::authorize($actor);
        $action = $command['action'] ?? null;
        if (!in_array($action, ['inspect_recovery', 'recover_redemption'], true)) {
            throw SifException::validation('Unknown recovery command');
        }
        $expected = $action === 'recover_redemption'
            ? ['action', 'gift_id', 'enrollment_id', 'confirmation']
            : ['action', 'gift_id', 'enrollment_id'];
        if (array_diff(array_keys($command), $expected) !== []
            || array_diff($expected, array_keys($command)) !== []) {
            throw SifException::validation('Invalid recovery command');
        }
        $giftId = self::positiveId($command['gift_id']);
        $enrollmentId = self::positiveId($command['enrollment_id']);
        if ($action === 'recover_redemption'
            && $command['confirmation'] !== self::CONFIRMATION) {
            throw SifException::validation('Verified ownership confirmation required');
        }

        // Log the requested action before reading or mutating the pair.
        // Never log recipient fields, the code, or remote exception messages.
        $this->record($sifDb, $actor, $role, $action, 'REQUESTED', $giftId, $enrollmentId);
        try {
            $stmt = $legacyDb->prepare(
                'SELECT r.CODI, r.USAT
                 FROM regal r JOIN inscripcions i
                   ON BINARY i.pag_observacions = BINARY r.CODI
                 WHERE r.ID = ? AND i.ID = ? LIMIT 2'
            );
            if (!$stmt->execute([$giftId, $enrollmentId])) {
                throw SifException::unavailable('Recovery pair unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1) {
                throw SifException::conflict('Recovery pair unavailable');
            }
            $code = (string) ($rows[0]['CODI'] ?? '');
            if (trim($code) !== $code || $code === '' || strlen($code) > 200) {
                throw SifException::conflict('Recovery pair unavailable');
            }
            $usedBy = (int) ($rows[0]['USAT'] ?? 0);
            $ctx = $this->resolver->resolve($sifDb, $legacyDb, $enrollmentId, $code);
            $state = (string) ($ctx['entitlement']['status'] ?? '');
            if ($usedBy !== 0 && ($usedBy !== $enrollmentId || $state !== 'CONSUMED')) {
                throw SifException::conflict('Recovery pair unavailable');
            }
            if ($action === 'inspect_recovery') {
                $this->record($sifDb, $actor, $role, $action, 'SUCCESS', $giftId, $enrollmentId);
                return [
                    'ok' => true, 'gift_id' => $giftId, 'enrollment_id' => $enrollmentId,
                    'entitlement_status' => $state,
                    'legacy_link_status' => $usedBy === $enrollmentId ? 'LINKED' : 'PENDING',
                    // The read is not proof of final economic or academic status.
                    'status' => 'RECOVERY_REQUIRES_CONFIRMATION',
                ];
            }
            $execution = $this->orchestrator->execute(
                $sifDb, $legacyDb, $enrollmentId, $code, 'INTRANET',
                $actor['request_id'], $actor['actor_id']
            );
            if (($execution['redemption']['status'] ?? null) !== 'CONSUMED'
                || (string) ($execution['redemption']['enrollment_id'] ?? '') !== (string) $enrollmentId
                || ($execution['legacy_reconciliation']['status'] ?? null) !== 'RECONCILED'
                || (string) ($execution['legacy_reconciliation']['gift_id'] ?? '') !== (string) $giftId
                || (string) ($execution['legacy_reconciliation']['enrollment_id'] ?? '') !== (string) $enrollmentId
            ) {
                throw SifException::conflict('Recovery acknowledgement unavailable');
            }
            // Same six durable outbox identities, never a new SMTP attempt.
            $bundle = $this->notifications->enqueue($sifDb, $legacyDb, $enrollmentId, $execution);
            if (($bundle['count'] ?? null) !== 6) {
                throw SifException::conflict('Recovery notification acknowledgement unavailable');
            }
            $this->record($sifDb, $actor, $role, $action, 'SUCCESS', $giftId, $enrollmentId);
            return [
                'ok' => true, 'gift_id' => $giftId, 'enrollment_id' => $enrollmentId,
                'status' => 'RECONCILED', 'entitlement_status' => 'CONSUMED',
                'legacy_link_status' => 'LINKED', 'notification_count' => 6,
                'mail_sent' => false,
            ];
        } catch (\Throwable $error) {
            $this->record($sifDb, $actor, $role, $action, 'REVIEW', $giftId, $enrollmentId);
            throw $error;
        }
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) !== 1
            || (int) $value > 2147483647) {
            throw SifException::validation('Invalid recovery reference');
        }
        return (int) $value;
    }

    private function record(
        \PDO $db, array $actor, string $role, string $action, string $result,
        int $giftId, int $enrollmentId
    ): void {
        $this->audit->append($db, [
            'request_id' => $actor['request_id'],
            'correlation_id' => 'UC018-RECOVERY-' . $enrollmentId,
            'action' => $action === 'inspect_recovery' ? 'GIFT_REDEMPTION_INSPECT' : 'GIFT_REDEMPTION_RECOVERY',
            'result' => $result, 'resource_type' => 'ENROLLMENT',
            'resource_id' => (string) $enrollmentId,
            'source_environment' => strtoupper((string) getenv('SIF_ENV')),
            'source_channel' => 'INTERNAL_API', 'actor_type' => 'INTERNAL_USER',
            'actor_id' => $actor['actor_id'], 'actor_role' => $role,
            'reason_code' => 'UC018_INTERRUPTED_REDEMPTION',
            'changeset' => ['gift_id' => $giftId],
        ]);
    }
}
