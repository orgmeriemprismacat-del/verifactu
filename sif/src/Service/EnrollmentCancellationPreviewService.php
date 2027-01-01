<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;

final class EnrollmentCancellationPreviewService
{
    public function __construct(
        private \PDO $db,
        private EnrollmentCancellationCaseRepository $cases,
        private EnrollmentCancellationSnapshotService $snapshots,
        private EnrollmentCancellationDecisionValidator $decisions
    ) {
    }

    public function preview(
        string $requestId,
        int $enrollmentId,
        string $reasonCode,
        string $actorId,
        array $roles
    ): array {
        if ($enrollmentId <= 0) {
            throw SifException::validation(
                'Invalid cancellation enrollment ID'
            );
        }

        $request = [
            'enrollment_id' => $enrollmentId,
            'reason_code' => strtoupper(trim($reasonCode)),
        ];

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            if (TransitionalBusinessRuntime::individualCancellation() && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$requestId)) {
                $this->cases->lockTransitionalScope($this->db,$enrollmentId,$requestId);
            }
            $case = $this->cases->begin(
                $this->db,
                $requestId,
                $enrollmentId,
                $request['reason_code'],
                $actorId,
                $roles,
                $request
            );

            $currentSnapshot = $this->snapshots->resolve($enrollmentId);

            if ($case['SNAPSHOT_JSON'] === null) {
                $case = $this->cases->attachSnapshot(
                    $this->db,
                    $requestId,
                    $currentSnapshot
                );
                $snapshot = $currentSnapshot;
            } else {
                $stored = $this->decode(
                    (string) $case['SNAPSHOT_JSON']
                );
                // MySQL JSON normalizes object key order. The persisted
                // digest was computed from the canonical live projection,
                // not from JSON read back after normalization.
                $currentHash=$this->hash($currentSnapshot);
                if (!hash_equals((string)$case['SNAPSHOT_HASH'],$currentHash)) {
                    $case = $this->cases->refreshSnapshotBeforeExecution(
                        $this->db,
                        $requestId,
                        $currentSnapshot
                    );
                    $snapshot = $currentSnapshot;
                } else {
                    if (!self::sameSnapshot($stored,$currentSnapshot))
                        throw SifException::conflict('Stored cancellation snapshot differs from its canonical projection');
                    $snapshot = $currentSnapshot;
                }
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => (string) $case['STATE'],
                'snapshot' => $snapshot,
                'snapshot_hash' => (string) $case['SNAPSHOT_HASH'],
                'capabilities' => $this->decisions->capabilities($snapshot),
                'invoice_before_payment_detected' => (bool) (
                    $snapshot['invoice_before_payment_detected'] ?? false
                ),
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /** Strict scalar types and list ordering, ignore only object key order. */
    public static function sameSnapshot(mixed $a,mixed $b): bool
    {
        if (!is_array($a) || !is_array($b)) return $a===$b;
        if (array_is_list($a)!==array_is_list($b) || count($a)!==count($b)) return false;
        foreach ($a as $k=>$v) {
            if (!array_key_exists($k,$b) || !self::sameSnapshot($v,$b[$k])) return false;
        }
        return true;
    }

    private function hash(array $value): string
    {
        return hash(
            'sha256',
            json_encode(
                $value,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
            )
        );
    }

    private function decode(string $json): array
    {
        $value = json_decode($json, true);
        if (!is_array($value)) {
            throw SifException::conflict(
                'Stored cancellation snapshot is invalid'
            );
        }

        return $value;
    }
}
