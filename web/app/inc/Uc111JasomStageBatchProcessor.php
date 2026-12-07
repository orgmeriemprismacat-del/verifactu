<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


if (!class_exists('Uc111JasomStageDispatchCoordinator', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomStageDispatchCoordinator.php');
}
if (!class_exists('Uc111JasomStageSessionGuard', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomStageSessionGuard.php');
}

/**
 * UC-111: explicit, bounded CLI orchestration over ALREADY COMMITTED WEB intents.
 * The injected coordinator owns every identity/price recheck, CAS claim and PAY
 * HMAC handoff. This selector neither builds fiscal data nor retries unknown
 * outcomes, and it is NOT a cron/HTTP entrypoint or an activation mechanism.
 */
final class Uc111JasomStageBatchProcessor
{
    public function __construct(private Uc111JasomStageDispatchCoordinator $dispatcher)
    {
    }

    /**
     * @return array{selected:int,acknowledged:int,not_acknowledged:int}
     */
    public function run(mysqli $db, int $limit = 10): array
    {
        // Check BEFORE any database read. Deployment and flags are separate
        // authorizations; merely constructing this class never runs a batch.
        if (PHP_SAPI !== 'cli'
            || !in_array((string) getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)
            || getenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED') !== '1'
            || getenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED') !== '1') {
            throw new RuntimeException('UC111_STAGE_BATCH_DISABLED', 503);
        }
        if ($limit < 1 || $limit > 20) {
            throw new InvalidArgumentException('UC111_STAGE_BATCH_LIMIT_INVALID');
        }

        // One read-only selection. There is deliberately no FOR UPDATE or
        // transaction around the network: dispatch() independently performs
        // the source/authority rereads and its exclusive CAS claim.
        Uc111JasomStageSessionGuard::assertOutsideTransaction($db);
        $ids = self::pendingIds($db, $limit);
        Uc111JasomStageSessionGuard::assertOutsideTransaction($db);
        $acknowledged = 0;
        $notAcknowledged = 0;
        foreach ($ids as $id) {
            try {
                $result = $this->dispatcher->dispatch($db, $id);
                if (is_array($result) && $result === [
                    'ok' => true, 'stage_status' => 'ACKNOWLEDGED',
                ]) {
                    ++$acknowledged;
                } else {
                    ++$notAcknowledged;
                }
            } catch (Throwable $ignored) {
                // The coordinator persists REVIEW_REQUIRED or leaves its
                // PROCESSING claim non-retryable on an uncertain outcome.
                // Never retry this id and never expose exception details.
                ++$notAcknowledged;
            }
        }
        return [
            'selected' => count($ids),
            'acknowledged' => $acknowledged,
            'not_acknowledged' => $notAcknowledged,
        ];
    }

    /** @return list<int> */
    private static function pendingIds(mysqli $db, int $limit): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new InvalidArgumentException('UC111_STAGE_BATCH_LIMIT_INVALID');
        }
        $stmt = $db->prepare(
            "SELECT o.SOURCE_ID FROM web_sif_integration_outbox o " .
            "WHERE o.SOURCE_KIND='INSCRIPCIO' " .
            "AND o.EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED' " .
            "AND o.STATUS='PENDING' AND o.CLAIM_TOKEN IS NULL " .
            "AND o.ACK_RESOURCE_UUID IS NULL AND o.ATTEMPTS < 5 " .
            "AND (o.NEXT_ATTEMPT_AT IS NULL " .
            "OR o.NEXT_ATTEMPT_AT <= UTC_TIMESTAMP(6)) " .
            "ORDER BY o.ID ASC LIMIT ?"
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_STAGE_BATCH_SELECT_UNAVAILABLE');
        }
        try {
            if (!$stmt->bind_param('i', $limit) || !$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($raw)) {
                throw new RuntimeException('UC111_STAGE_BATCH_SELECT_UNAVAILABLE');
            }
            $expectedRows=$stmt->num_rows;
            if (!is_int($expectedRows) || $expectedRows<0) {
                throw new RuntimeException('UC111_STAGE_BATCH_SELECT_UNAVAILABLE');
            }
            $ids = [];
            $seen = [];
            while (($fetched = $stmt->fetch()) === true) {
                if (!is_string($raw) && !is_int($raw)) {
                    throw new RuntimeException('UC111_STAGE_BATCH_SOURCE_INVALID');
                }
                $text = (string) $raw;
                $parsed = filter_var($text, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($parsed === false || (string) $parsed !== $text
                    || isset($seen[$text]) || count($ids) >= $limit) {
                    throw new RuntimeException('UC111_STAGE_BATCH_SOURCE_INVALID');
                }
                $seen[$text] = true;
                $ids[] = (int) $parsed;
            }
            if ($fetched !== null || $stmt->errno !== 0 || count($ids)!==$expectedRows) {
                throw new RuntimeException('UC111_STAGE_BATCH_SELECT_UNAVAILABLE');
            }
            return $ids;
        } finally {
            $stmt->close();
        }
    }
}
