<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc111JasomStageRecoveryAssessment.php';

/**
 * UC-111: read-only operator preview of an uncertain WEB -> PAY staging result.
 * The signed PAY client is owned by PR #1018 and must be loaded by the caller.
 * This service never claims, ACKs, retries, stages, grants or changes WEB data.
 * It is deliberately not an HTTP endpoint, cron or CLI executable entrypoint.
 */
final class Uc111JasomStageRecoveryPreview
{
    public function __construct(private SifNoviceEnrollmentStageClient $client)
    {
    }

    /** @return array{classification:string,manual_review:bool} */
    public function preview(mysqli $webDb, int $enrollmentId): array
    {
        if (PHP_SAPI !== 'cli'
            || !in_array((string) getenv('SIF_ENV'), ['test', 'development'], true)
            || getenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED') !== '1') {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_DISABLED', 503);
        }
        if ($enrollmentId < 1) {
            throw new InvalidArgumentException('UC111_RECOVERY_PREVIEW_INVALID_ID');
        }

        $before = self::readWebState($webDb, $enrollmentId);
        try {
            // #1018 uses a signed read-only PAY recovery endpoint. Never
            // substitute another transport or retry if this call is uncertain.
            $recovery = $this->client->lookupCommitted($enrollmentId);
            if (!is_array($recovery)) {
                throw new RuntimeException('Untrusted recovery payload');
            }
        } catch (Throwable $failure) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_PAY_UNAVAILABLE', 503);
        }

        // The WEB row could change while PAY was queried. Reread the whole
        // technical state before reporting even ALREADY_ACKNOWLEDGED_NO_ACTION.
        $after = self::readWebState($webDb, $enrollmentId);
        if ($before !== $after) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_SOURCE_CHANGED', 503);
        }
        try {
            $classification = Uc111JasomStageRecoveryAssessment::classify(
                $recovery, $after['status'], $after['ack']
            );
        } catch (Throwable $failure) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_PAY_UNTRUSTED', 503);
        }
        return [
            'classification' => $classification,
            'manual_review' => $classification !== 'ALREADY_ACKNOWLEDGED_NO_ACTION',
        ];
    }

    /** @return array{status:string,ack:?string,claim:?string} */
    private static function readWebState(mysqli $db, int $id): array
    {
        $key = 'UC111|JASOM|INSCRIPCIO:' . $id;
        $stmt = $db->prepare(
            'SELECT SOURCE_KIND,SOURCE_ID,EVENT_KIND,STATUS,ACK_RESOURCE_UUID,CLAIM_TOKEN ' .
            'FROM web_sif_integration_outbox WHERE IDEMPOTENCY_KEY=? LIMIT 2'
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE', 503);
        }
        try {
            if (!$stmt->bind_param('s', $key) || !$stmt->execute()
                || !$stmt->store_result() || $stmt->num_rows !== 1
                || !$stmt->bind_result($kind, $sourceId, $event, $status, $ack, $claim)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE', 503);
            }
            return self::validateRow([
                'kind' => $kind, 'source_id' => $sourceId, 'event' => $event,
                'status' => $status, 'ack' => $ack, 'claim' => $claim,
            ], $id);
        } catch (Throwable $failure) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE', 503);
        } finally {
            $stmt->close();
        }
    }

    /**
     * Fail-closed contract for a single outbox row, without exposing identifiers.
     * @return array{status:string,ack:?string,claim:?string}
     */
    public static function validateRow(array $row, int $id): array
    {
        $status = $row['status'] ?? null;
        $ack = $row['ack'] ?? null;
        $claim = $row['claim'] ?? null;
        if ($id < 1 || ($row['kind'] ?? null) !== 'INSCRIPCIO'
            || ($row['source_id'] ?? null) !== (string) $id
            || ($row['event'] ?? null) !== 'NOVICE_JASOM_STAGE_REQUESTED'
            || !in_array($status, [
                'PENDING','PROCESSING','ACKNOWLEDGED','REVIEW_REQUIRED','FAILED',
            ], true)) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_ROW_UNTRUSTED', 503);
        }
        if ($status === 'ACKNOWLEDGED') {
            $valid = self::uuidV4($ack) && $claim === null;
        } elseif ($status === 'PROCESSING') {
            $valid = $ack === null && self::uuidV4($claim);
        } else {
            $valid = $ack === null && $claim === null;
        }
        if (!$valid) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_ROW_UNTRUSTED', 503);
        }
        return ['status' => $status, 'ack' => $ack, 'claim' => $claim];
    }

    private static function uuidV4(mixed $uuid): bool
    {
        return is_string($uuid) && preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
            $uuid
        ) === 1;
    }
}
