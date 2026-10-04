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
                if ($this->hash($stored) !== $this->hash($currentSnapshot)) {
                    $case = $this->cases->refreshSnapshotBeforeExecution(
                        $this->db,
                        $requestId,
                        $currentSnapshot
                    );
                    $snapshot = $currentSnapshot;
                } else {
                    $snapshot = $stored;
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
