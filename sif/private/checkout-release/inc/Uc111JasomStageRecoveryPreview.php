<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomStageRecoveryAssessment.php');
if (!class_exists('Uc111JasomStageSessionGuard', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomStageSessionGuard.php');
}

/**
 * UC-111: read-only operator preview of an uncertain WEB -> PAY staging result.
 * The signed PAY client is owned by PR #1018 and must be loaded by the caller.
 * This service never claims, ACKs, retries, stages, grants or changes WEB data.
 * The explicit inspect CLI composes this service; never an HTTP endpoint/cron.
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
            || !in_array((string) getenv('SIF_ENV'), ['test', 'development', 'preproduction'], true)
            || getenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED') !== '1') {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_DISABLED', 503);
        }
        if ($enrollmentId < 1) {
            throw new InvalidArgumentException('UC111_RECOVERY_PREVIEW_INVALID_ID');
        }

        // A caller transaction could make both WEB reads agree on a stale
        // snapshot even though PAY sees a different committed origin.
        Uc111JasomStageSessionGuard::assertOutsideTransaction($webDb);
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
        Uc111JasomStageSessionGuard::assertOutsideTransaction($webDb);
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

    /** @return array{status:string,ack:?string,claim:?string,digest:string,idpag:int,novice:int,attempts:int,continuity_sha256:string} */
    private static function readWebState(mysqli $db, int $id): array
    {
        $key = 'UC111|JASOM|INSCRIPCIO:' . $id;
        // Verify the same committed academic origin as the staging worker.
        // An outbox ACK by itself cannot prove a coherent JASOM enrollment.
        $stmt = $db->prepare(
            'SELECT o.SOURCE_KIND,o.SOURCE_ID,o.EVENT_KIND,o.STATUS,o.ACK_RESOURCE_UUID,o.CLAIM_TOKEN,' .
            'o.SNAPSHOT_SHA256,o.ATTEMPTS,i.CURS,i.IDPAG,r.VALIDAT,' .
            'receipt.CHANNEL,receipt.STATUS,receipt.IDPAG,' .
            'i.DNI,i.TIPUS_DOCUMENT,i.PAIS_EMISSOR_DOCUMENT,i.NOM,i.COGNOMS,' .
            'i.USUARI,i.`ANY`,i.MES,i.A_PAGAR,i.TIPUS_DESC,i.VALID_DESC,i.`INSC CURS`,' .
            'o.SOURCE_SNAPSHOT_JSON ' .
            'FROM web_sif_integration_outbox o ' .
            'JOIN inscripcions i ON i.ID=? ' .
            'JOIN recent_titulat r ON r.ID_INSC=i.ID ' .
            'JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID ' .
            'WHERE o.IDEMPOTENCY_KEY=? ' .
            'AND (SELECT COUNT(*) FROM information_schema.TABLES t ' .
            'WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN ' .
            "('inscripcions','recent_titulat','uc107_enrollment_receipt','web_sif_integration_outbox') " .
            "AND UPPER(t.ENGINE)='INNODB')=4 LIMIT 2"
        );
        if ($stmt === false) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE', 503);
        }
        try {
            if (!$stmt->bind_param('is', $id, $key) || !$stmt->execute()
                || !$stmt->store_result() || $stmt->num_rows !== 1
                || !$stmt->bind_result($kind, $sourceId, $event, $status, $ack, $claim,
                    $digest, $attempts, $course, $idpag, $novice,
                    $receiptChannel, $receiptStatus, $receiptIdpag,
                    $document,$documentType,$issuer,$name,$surnames,$user,$year,$edition,
                    $net,$discount,$discountValid,$enrollmentState,$quote)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE', 503);
            }
            $technical=self::validateEvidence([
                'kind' => $kind, 'source_id' => $sourceId, 'event' => $event,
                'status' => $status, 'ack' => $ack, 'claim' => $claim,
                'digest' => $digest, 'attempts' => $attempts, 'course' => $course,
                'idpag' => $idpag, 'novice' => $novice,
                'receipt_channel' => $receiptChannel, 'receipt_status' => $receiptStatus,
                'receipt_idpag' => $receiptIdpag,
            ], $id);
            // Opaque continuity only. This is not a price approval or a person
            // key, and can cover advanced secretary states and legacy NULLs.
            $lineage=[$document,$documentType,$issuer,$name,$surnames,$user,$year,$edition,
                $net,$discount,$discountValid,$enrollmentState,$quote];
            foreach($lineage as $part) {
                if ($part!==null&&!is_string($part)&&!is_int($part)) {
                    throw new RuntimeException('Invalid recovery continuity');
                }
                if (is_string($part)&&strlen($part)>8192) {
                    throw new RuntimeException('Oversized recovery continuity');
                }
            }
            $lineage=array_map(static fn($part)=>$part===null?null:(string)$part,$lineage);
            return $technical+['continuity_sha256'=>hash('sha256','uc111:recovery-continuity:v1|'
                .json_encode($lineage,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))];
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

    /**
     * Pure verification of the WEB academic origin and technical intent.
     * It intentionally does NOT claim that this proves fiscal/person identity.
     * @return array{status:string,ack:?string,claim:?string,digest:string,idpag:int,novice:int,attempts:int}
     */
    public static function validateEvidence(array $row, int $id): array
    {
        $state = self::validateRow($row, $id);
        $idpag = self::positiveId($row['idpag'] ?? null);
        $receiptIdpag = self::positiveId($row['receipt_idpag'] ?? null);
        $attempts = self::attemptCount($row['attempts'] ?? null);
        $novice = $row['novice'] ?? null;
        $expected = hash('sha256', 'uc111:stage-intent:v1|' . $id . '|' . $idpag);
        if (($row['course'] ?? null) !== 'JASOM'
            || !in_array($novice, [0, 1, 2, '0', '1', '2'], true)
            || ($row['receipt_channel'] ?? null) !== 'CURS'
            || ($row['receipt_status'] ?? null) !== 'COMMITTED'
            || $idpag !== $receiptIdpag
            || !is_string($row['digest'] ?? null)
            || !hash_equals($expected, $row['digest'])
            || ($state['status'] === 'PROCESSING' && $attempts < 1)
            || ($state['status'] === 'ACKNOWLEDGED' && $attempts < 1)) {
            throw new RuntimeException('UC111_RECOVERY_PREVIEW_ORIGIN_UNTRUSTED', 503);
        }
        return $state + [
            'digest' => $expected, 'idpag' => $idpag,
            'novice' => (int) $novice, 'attempts' => $attempts,
        ];
    }

    private static function positiveId(mixed $value): int
    {
        if (is_int($value) && $value > 0) return $value;
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) return $id;
        }
        throw new RuntimeException('UC111_RECOVERY_PREVIEW_ORIGIN_UNTRUSTED', 503);
    }

    private static function attemptCount(mixed $value): int
    {
        if (is_int($value) && $value >= 0 && $value <= 5) return $value;
        if (is_string($value) && preg_match('/^(0|[1-5])$/D', $value) === 1) {
            return (int) $value;
        }
        throw new RuntimeException('UC111_RECOVERY_PREVIEW_ORIGIN_UNTRUSTED', 503);
    }

    private static function uuidV4(mixed $uuid): bool
    {
        return is_string($uuid) && preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
            $uuid
        ) === 1;
    }
}
