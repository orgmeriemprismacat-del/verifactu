<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class DocumentJobRepository
{
    public function __construct(
        private ?UuidGenerator $uuidGenerator = null,
        private bool $transitionalPdfOnly = false
    )
    {
        $this->uuidGenerator ??= new UuidGenerator();
    }

    /** One immutable ALTA with an explicit JSON boolean false, never a legacy
     * missing/string/null marker or an ambiguous set of ALTA records.
     * The alias is internal and never supplied by a caller.
     */
    private static function transitionalPdfPredicate(string $alias): string
    {
        return "({$alias}.DOCUMENT_TYPE = 'PDF'
            AND (SELECT COUNT(*) FROM factura_registres a
                 WHERE a.UUID_FACTURA = {$alias}.UUID_FACTURA AND a.TIPUS_REGISTRE = 'ALTA') = 1
            AND EXISTS (
                SELECT 1 FROM factura_registres r
                WHERE r.UUID_FACTURA = {$alias}.UUID_FACTURA AND r.TIPUS_REGISTRE = 'ALTA'
                  AND CASE WHEN JSON_VALID(r.PAYLOAD_JSON)
                      THEN JSON_TYPE(JSON_EXTRACT(r.PAYLOAD_JSON, '$.fiscal_qr_enabled')) = 'BOOLEAN'
                        AND JSON_UNQUOTE(JSON_EXTRACT(r.PAYLOAD_JSON, '$.fiscal_qr_enabled')) = 'false'
                      ELSE FALSE END
            ))";
    }

    private function scopeCondition(string $alias = 'document_job'): string
    {
        return $this->transitionalPdfOnly ? ' AND ' . self::transitionalPdfPredicate($alias) : '';
    }

    /** Read-only count, not a claim or queue migration. */
    public function countDeferredTransitionalPdfJobs(\PDO $db): int
    {
        if (!$this->transitionalPdfOnly) return 0;
        $stmt = $db->query("SELECT COUNT(*) FROM document_job j
            WHERE j.DOCUMENT_TYPE = 'PDF' AND j.STATUS IN ('PENDING','RETRY','PROCESSING')
              AND NOT " . self::transitionalPdfPredicate('j'));
        if (!$stmt instanceof \PDOStatement) {
            throw SifException::unavailable('Non-transitional PDF backlog could not be inspected');
        }
        $count = filter_var($stmt->fetchColumn(), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($count === false) throw SifException::unavailable('Non-transitional PDF backlog count invalid');
        return $count;
    }

    /** Recheck a hash-verified snapshot before any custody read/write, even
     * when recovering already published bytes rather than rendering a PDF. */
    public function assertSnapshotInScope(array $snapshot): void
    {
        if ($this->transitionalPdfOnly
            && ($snapshot['payload']['fiscal_qr_enabled'] ?? null) !== false) {
            throw SifException::conflict('Document snapshot is outside transitional PDF scope');
        }
    }

    public function enqueue(
        \PDO $db,
        string $uuidFactura,
        string $documentType,
        string $generatorVersion,
        string $correlationId
    ): array {
        $result = $this->ensurePending(
            $db,
            $uuidFactura,
            $documentType,
            $generatorVersion,
            $correlationId
        );

        return [
            'uuid_job' => (string) $result['uuid_job'],
            'document_type' => (string) $result['document_type'],
            'status' => (string) $result['status'],
            'idempotency_reused' => (bool) ($result['reused'] ?? false),
        ];
    }

    public function ensurePending(
        \PDO $db,
        string $uuidFactura,
        string $documentType,
        string $generatorVersion,
        string $correlationId
    ): array {
        $uuidFactura = strtolower(trim($uuidFactura));
        $documentType = strtoupper(trim($documentType));
        $generatorVersion = trim($generatorVersion);
        $correlationId = trim($correlationId);

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuidFactura) !== 1) {
            throw SifException::validation('Invalid document job invoice UUID');
        }
        if (!in_array($documentType, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid document job type');
        }
        if ($generatorVersion === '' || strlen($generatorVersion) > 80) {
            throw SifException::validation('Invalid document generator version');
        }
        if ($correlationId === '' || strlen($correlationId) > 120) {
            throw SifException::validation('Invalid document job correlation id');
        }

        $idempotencyKey = $this->idempotencyKey(
            $uuidFactura,
            $documentType,
            $generatorVersion
        );

        $existing = $this->findByIdempotencyKey($db, $idempotencyKey, true);
        if ($existing !== null) {
            $this->assertMatchingIdempotentJob($existing, $uuidFactura, $documentType, $generatorVersion, $idempotencyKey);
            return $this->result($existing, true);
        }

        $uuidJob = $this->uuidGenerator->generate();

        try {
            $statement = $db->prepare(
                'INSERT INTO document_job (
                    UUID_JOB, UUID_FACTURA, DOCUMENT_TYPE, IDEMPOTENCY_KEY,
                    GENERATOR_VERSION, STATUS, CORRELATION_ID
                 ) VALUES (?, ?, ?, ?, ?, \'PENDING\', ?)'
            );
            if ($statement === false || !$statement->execute([
                $uuidJob,
                $uuidFactura,
                $documentType,
                $idempotencyKey,
                $generatorVersion,
                $correlationId,
            ])) {
                throw SifException::unavailable('Document job could not be enqueued');
            }
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $idempotencyKey, true);
            if ($existing === null) {
                throw $exception;
            }

            $this->assertMatchingIdempotentJob($existing, $uuidFactura, $documentType, $generatorVersion, $idempotencyKey);
            return $this->result($existing, true);
        }

        $documentJobId = filter_var(
            $db->lastInsertId(),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($documentJobId === false) {
            throw SifException::unavailable('Document job insert id is invalid');
        }

        return [
            'ok' => true,
            'reused' => false,
            'document_job_id' => $documentJobId,
            'uuid_job' => $uuidJob,
            'uuid_factura' => $uuidFactura,
            'document_type' => $documentType,
            'generator_version' => $generatorVersion,
            'status' => 'PENDING',
            'idempotency_key' => $idempotencyKey,
            'correlation_id' => $correlationId,
        ];
    }

    /**
     * A physical document may have been published just before the last
     * permitted attempt crashed. Give the processor a chance to finalize
     * that exact immutable artifact before terminalizing the stale job.
     * No new rendering or extra processing attempt is granted here.
     *
     * @return list<array<string,mixed>>
     */
    public function findStaleExhaustedForDocumentRecovery(
        \PDO $db,
        int $leaseSeconds = 900,
        ?\DateTimeImmutable $now = null,
        ?string $documentType = null
    ): array {
        if ($documentType !== null && !in_array($documentType, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid document worker type filter');
        }
        $leaseSeconds = max(60, $leaseSeconds);
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $staleBefore = $now->modify('-' . $leaseSeconds . ' seconds');

        $stmt = $db->prepare(
            "SELECT *
             FROM document_job
             WHERE STATUS = 'PROCESSING'
               AND LOCKED_AT IS NOT NULL
               AND LOCKED_AT < ?
               AND ATTEMPTS >= MAX_ATTEMPTS
               AND (? IS NULL OR DOCUMENT_TYPE = ?)" . $this->scopeCondition() . "
             ORDER BY LOCKED_AT ASC, ID ASC"
        );
        $stmt->execute([
            $staleBefore->format('Y-m-d H:i:s.u'),
            $documentType,
            $documentType,
        ]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function recoverStaleProcessing(
        \PDO $db,
        int $leaseSeconds = 900,
        ?\DateTimeImmutable $now = null,
        ?string $documentType = null
    ): int {
        if ($documentType !== null && !in_array($documentType, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid document worker type filter');
        }
        $leaseSeconds = max(60, $leaseSeconds);
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $staleBefore = $now->modify('-' . $leaseSeconds . ' seconds');

        $retry = $db->prepare(
            "UPDATE document_job
             SET STATUS = 'RETRY',
                 LOCKED_AT = NULL,
                 NEXT_ATTEMPT_AT = ?,
                 LAST_ERROR = CASE
                     WHEN LAST_ERROR IS NULL OR LAST_ERROR = ''
                     THEN 'Recovered stale PROCESSING lease'
                     ELSE CONCAT(LAST_ERROR, '\nRecovered stale PROCESSING lease')
                 END
             WHERE STATUS = 'PROCESSING'
               AND LOCKED_AT IS NOT NULL
               AND LOCKED_AT < ?
               AND ATTEMPTS < MAX_ATTEMPTS
               AND (? IS NULL OR DOCUMENT_TYPE = ?)" . $this->scopeCondition()
        );
        $retry->execute([
            $now->format('Y-m-d H:i:s.u'),
            $staleBefore->format('Y-m-d H:i:s.u'),
            $documentType,
            $documentType,
        ]);
        $recovered = $retry->rowCount();

        $terminal = $db->prepare(
            "UPDATE document_job
             SET STATUS = 'ERROR',
                 LOCKED_AT = NULL,
                 NEXT_ATTEMPT_AT = NULL,
                 FINISHED_AT = ?,
                 LAST_ERROR = CASE
                     WHEN LAST_ERROR IS NULL OR LAST_ERROR = ''
                     THEN 'Stale PROCESSING lease exhausted attempts'
                     ELSE CONCAT(LAST_ERROR, '\nStale PROCESSING lease exhausted attempts')
                 END
             WHERE STATUS = 'PROCESSING'
               AND LOCKED_AT IS NOT NULL
               AND LOCKED_AT < ?
               AND ATTEMPTS >= MAX_ATTEMPTS
               AND (? IS NULL OR DOCUMENT_TYPE = ?)" . $this->scopeCondition()
        );
        $terminal->execute([
            $now->format('Y-m-d H:i:s.u'),
            $staleBefore->format('Y-m-d H:i:s.u'),
            $documentType,
            $documentType,
        ]);

        return $recovered + $terminal->rowCount();
    }

    public function claimNext(\PDO $db, ?\DateTimeImmutable $now = null, ?string $documentType = null): ?array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $timestamp = $now->format('Y-m-d H:i:s.u');

        if ($documentType !== null && !in_array($documentType, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid document worker type filter');
        }

        $stmt = $db->prepare(
            "SELECT *
             FROM document_job
             WHERE STATUS IN ('PENDING', 'RETRY')
               AND ATTEMPTS < MAX_ATTEMPTS
               AND (? IS NULL OR DOCUMENT_TYPE = ?)
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= ?)" . $this->scopeCondition() . "
             ORDER BY CREATED_AT ASC, ID ASC
             LIMIT 1
             FOR UPDATE SKIP LOCKED"
        );
        $stmt->execute([$documentType, $documentType, $timestamp]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        $update = $db->prepare(
            "UPDATE document_job
             SET STATUS = 'PROCESSING',
                 ATTEMPTS = ATTEMPTS + 1,
                 LOCKED_AT = ?,
                 NEXT_ATTEMPT_AT = NULL
             WHERE ID = ?
               AND STATUS IN ('PENDING', 'RETRY')"
        );
        $update->execute([$timestamp, (int) $row['ID']]);
        if ($update->rowCount() !== 1) {
            throw SifException::conflict('Document job could not be claimed');
        }

        $claimed = $this->findById($db, (int) $row['ID'], true);
        if ($claimed === null) {
            throw SifException::conflict('Claimed document job disappeared');
        }

        return $claimed;
    }

    public function complete(
        \PDO $db,
        int $jobId,
        int $expectedAttempt,
        int $documentId,
        string $storageKey,
        string $outputHash,
        ?\DateTimeImmutable $finishedAt = null
    ): array {
        if ($jobId < 1 || $expectedAttempt < 1 || $documentId < 1) {
            throw SifException::validation('Invalid document completion identifiers');
        }

        $storageKey = trim($storageKey);
        $outputHash = strtolower(trim($outputHash));
        if ($storageKey === '' || strlen($storageKey) > 255) {
            throw SifException::validation('Invalid document storage key');
        }
        if (preg_match('/^[0-9a-f]{64}$/D', $outputHash) !== 1) {
            throw SifException::validation('Invalid document output hash');
        }

        $finishedAt ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));

        $stmt = $db->prepare(
            "UPDATE document_job
             SET STATUS = 'COMPLETED',
                 FACTURA_DOCUMENT_ID = ?,
                 STORAGE_KEY = ?,
                 OUTPUT_HASH = ?,
                 LAST_ERROR = NULL,
                 LOCKED_AT = NULL,
                 NEXT_ATTEMPT_AT = NULL,
                 FINISHED_AT = ?
             WHERE ID = ?
               AND STATUS = 'PROCESSING'
               AND ATTEMPTS = ?"
        );
        $stmt->execute([
            $documentId,
            $storageKey,
            $outputHash,
            $finishedAt->format('Y-m-d H:i:s.u'),
            $jobId,
            $expectedAttempt,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict('Document job lease was lost before completion');
        }

        $row = $this->findById($db, $jobId, false);
        if ($row === null) {
            throw SifException::conflict('Completed document job disappeared');
        }

        return $row;
    }

    public function fail(
        \PDO $db,
        int $jobId,
        int $expectedAttempt,
        string $error,
        int $retrySeconds = 60,
        ?\DateTimeImmutable $now = null
    ): array {
        if ($jobId < 1 || $expectedAttempt < 1) {
            throw SifException::validation('Invalid document job lease');
        }

        $error = trim($error);
        if ($error === '') {
            $error = 'Unknown document processing error';
        }
        if (mb_strlen($error, 'UTF-8') > 4000) {
            $error = mb_substr($error, 0, 4000, 'UTF-8');
        }

        $job = $this->findById($db, $jobId, true);
        if ($job === null) {
            throw SifException::notFound('Document job not found');
        }
        if (
            strtoupper((string) $job['STATUS']) !== 'PROCESSING'
            || (int) $job['ATTEMPTS'] !== $expectedAttempt
        ) {
            throw SifException::conflict('Document job lease was lost before failure handling');
        }

        $attempts = (int) $job['ATTEMPTS'];
        $maxAttempts = (int) $job['MAX_ATTEMPTS'];
        $terminal = $attempts >= $maxAttempts;
        $status = $terminal ? 'ERROR' : 'RETRY';

        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $nextAttempt = $terminal
            ? null
            : $now->modify('+' . max(1, $retrySeconds) . ' seconds')->format('Y-m-d H:i:s.u');

        $stmt = $db->prepare(
            'UPDATE document_job
             SET STATUS = ?,
                 LAST_ERROR = ?,
                 LOCKED_AT = NULL,
                 NEXT_ATTEMPT_AT = ?,
                 FINISHED_AT = ?
             WHERE ID = ?
               AND STATUS = \'PROCESSING\'
               AND ATTEMPTS = ?'
        );
        $stmt->execute([
            $status,
            $error,
            $nextAttempt,
            $terminal ? $now->format('Y-m-d H:i:s.u') : null,
            $jobId,
            $expectedAttempt,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict('Document job lease was lost before failure recording');
        }

        $updated = $this->findById($db, $jobId, false);
        if ($updated === null) {
            throw SifException::conflict('Failed document job disappeared');
        }

        return $updated;
    }

    public function findTerminalErrorsWithoutIncident(
        \PDO $db,
        int $limit = 20,
        ?string $documentType = null
    ): array {
        $limit = max(1, min(100, $limit));
        if ($documentType !== null && !in_array($documentType, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid document worker type filter');
        }

        $sql = "SELECT j.*
                FROM document_job j
                LEFT JOIN errors_verifactu e
                  ON e.IDEMPOTENCY_KEY = CONCAT('DOCUMENT_JOB_ERROR|', j.UUID_JOB)
                WHERE j.STATUS = 'ERROR'
                  AND e.ID IS NULL";
        if ($documentType !== null) {
            $sql .= " AND j.DOCUMENT_TYPE = ?";
        }
        $sql .= $this->scopeCondition('j');
        $sql .= " ORDER BY j.FINISHED_AT ASC, j.ID ASC LIMIT " . $limit;
        $stmt = $db->prepare($sql);
        $stmt->execute($documentType === null ? [] : [$documentType]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public function findById(\PDO $db, int $jobId, bool $forUpdate = false): ?array
    {
        if ($jobId < 1) {
            throw SifException::validation('Invalid document job id');
        }

        $sql = 'SELECT * FROM document_job WHERE ID = ? LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$jobId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function findByInvoiceAndType(
        \PDO $db,
        string $uuidFactura,
        string $documentType
    ): array {
        $stmt = $db->prepare(
            'SELECT *
             FROM document_job
             WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = ?
             ORDER BY CREATED_AT DESC, ID DESC'
        );
        $stmt->execute([
            strtolower(trim($uuidFactura)),
            strtoupper(trim($documentType)),
        ]);

        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    private function findByIdempotencyKey(
        \PDO $db,
        string $idempotencyKey,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM document_job WHERE IDEMPOTENCY_KEY = ? LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute([$idempotencyKey])) {
            throw SifException::unavailable('Document job idempotency lookup failed');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function idempotencyKey(
        string $uuidFactura,
        string $documentType,
        string $generatorVersion
    ): string {
        return 'DOCUMENT|'
            . $documentType
            . '|'
            . hash('sha256', $uuidFactura . '|' . $generatorVersion);
    }

    /**
     * A persisted idempotency key must not turn into a successful response
     * for a different invoice, document type or renderer version. Fail closed
     * both on normal reuse and after a concurrent duplicate-key insertion.
     */
    private function assertMatchingIdempotentJob(
        array $row,
        string $uuidFactura,
        string $documentType,
        string $generatorVersion,
        string $idempotencyKey
    ): void {
        $jobId = filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $jobUuid = strtolower(trim((string) ($row['UUID_JOB'] ?? '')));
        $status = strtoupper(trim((string) ($row['STATUS'] ?? '')));

        if (strtolower(trim((string) ($row['UUID_FACTURA'] ?? ''))) !== $uuidFactura
            || strtoupper(trim((string) ($row['DOCUMENT_TYPE'] ?? ''))) !== $documentType
            || (string) ($row['GENERATOR_VERSION'] ?? '') !== $generatorVersion
            || (string) ($row['IDEMPOTENCY_KEY'] ?? '') !== $idempotencyKey
            || $jobId === false
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $jobUuid) !== 1
            || !in_array($status, ['PENDING', 'RETRY', 'PROCESSING', 'COMPLETED', 'ERROR'], true)) {
            throw SifException::conflict('Document job idempotency record mismatch');
        }
    }

    private function result(array $row, bool $reused): array
    {
        return [
            'ok' => true,
            'reused' => $reused,
            'document_job_id' => (int) $row['ID'],
            'uuid_job' => (string) $row['UUID_JOB'],
            'uuid_factura' => (string) $row['UUID_FACTURA'],
            'document_type' => (string) $row['DOCUMENT_TYPE'],
            'generator_version' => (string) $row['GENERATOR_VERSION'],
            'status' => (string) $row['STATUS'],
            'idempotency_key' => (string) $row['IDEMPOTENCY_KEY'],
            'correlation_id' => (string) $row['CORRELATION_ID'],
        ];
    }
}
