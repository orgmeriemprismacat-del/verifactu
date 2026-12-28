<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\IncidentRepository;

final class FiscalDocumentJobProcessor
{
    public function __construct(
        private \PDO $db,
        private TransactionRunner $transactions,
        private DocumentJobRepository $jobs,
        private FiscalDocumentRendererInterface $renderer,
        private DocumentStorageWriterInterface $storage,
        private DocumentRepository $documents,
        private int $baseRetrySeconds = 60,
        private int $maxRetrySeconds = 3600,
        private int $leaseSeconds = 900,
        private ?InvoiceDocumentSnapshotRepository $snapshots = null,
        private ?IncidentRepository $incidents = null,
        private ?string $documentTypeFilter = null
    ) {
        $this->baseRetrySeconds = max(1, $this->baseRetrySeconds);
        $this->maxRetrySeconds = max($this->baseRetrySeconds, $this->maxRetrySeconds);
        $this->leaseSeconds = max(60, $this->leaseSeconds);
        $this->snapshots ??= new InvoiceDocumentSnapshotRepository();
        $this->incidents ??= new IncidentRepository();
    }

    public function processNext(): ?array
    {
        // A crash after physical publication can exhaust the final attempt.
        // Reconcile only already-published bytes before the normal stale-job
        // sweeper turns that PROCESSING lease into a terminal ERROR.
        $finalAttemptRecovery = $this->recoverPublishedExhaustedJob();
        if ($finalAttemptRecovery !== null) {
            $this->recordUnreportedTerminalIncidents();
            return $finalAttemptRecovery;
        }

        $job = $this->transactions->run(function (\PDO $db): ?array {
            $this->jobs->recoverStaleProcessing($db, $this->leaseSeconds, null, $this->documentTypeFilter);

            return $this->jobs->claimNext($db, null, $this->documentTypeFilter);
        });

        $this->recordUnreportedTerminalIncidents();

        if ($job === null) {
            return null;
        }

        $jobId = (int) $job['ID'];

        try {
            $snapshot = $this->snapshots->loadFrozen(
                $this->db,
                (string) $job['UUID_FACTURA']
            );
            $this->jobs->assertSnapshotInScope($snapshot);
            $expectedExtension = $this->extensionForType((string) $job['DOCUMENT_TYPE']);
            $storageKey = $this->chooseStorageKey($job, $expectedExtension, $snapshot);

            // Publication and SQL commit cannot be one transaction. If the
            // worker crashed after immutable publication, the exact verified
            // bytes are authoritative; tFPDF's CreationDate=time() makes a
            // new render potentially different even for the same snapshot.
            $recovered = $this->storage->readVerifiedIfExists($storageKey);
            if ($recovered !== null) {
                $contents = $this->verifiedRecoveredBytes($recovered, $expectedExtension);
                // Recheck the published key, including its hash, before DB
                // registration. Never overwrite or silently repair custody.
                $stored = $this->storage->writeVerified($storageKey, $contents);
            } else {
                $rendered = $this->renderer->render($snapshot, $job);
                $contents = $rendered['contents'] ?? null;
                $extension = strtolower(trim((string) ($rendered['extension'] ?? '')));

                if (!is_string($contents) || $contents === '') {
                    throw SifException::validation('Document renderer returned empty contents');
                }
                if ($extension !== $expectedExtension) {
                    throw SifException::validation('Document renderer returned an unexpected extension');
                }

                try {
                    $stored = $this->storage->writeVerified($storageKey, $contents);
                } catch (SifException $publicationConflict) {
                    if ((int) $publicationConflict->getCode() !== 409) {
                        throw $publicationConflict;
                    }
                    // Another leased worker may have published the same key
                    // during rendering. Prefer the original valid bytes,
                    // never the losing render or an overwrite.
                    $raced = $this->storage->readVerifiedIfExists($storageKey);
                    if ($raced === null) {
                        throw $publicationConflict;
                    }
                    $contents = $this->verifiedRecoveredBytes($raced, $expectedExtension);
                    $stored = $this->storage->writeVerified($storageKey, $contents);
                }
            }

            $completed = $this->transactions->run(function (\PDO $db) use (
                $job,
                $jobId,
                $contents,
                $stored
            ): array {
                $current = $this->jobs->findById($db, $jobId, true);
                if ($current === null
                    || strtoupper((string) $current['STATUS']) !== 'PROCESSING'
                    || (string) $current['UUID_JOB'] !== (string) $job['UUID_JOB']
                    || (int) $current['ATTEMPTS'] !== (int) $job['ATTEMPTS']
                ) {
                    throw SifException::conflict('Document job lease changed before completion');
                }

                $registered = $this->documents->registerDocument(
                    $db,
                    (string) $job['UUID_FACTURA'],
                    (string) $job['DOCUMENT_TYPE'],
                    (string) $stored['storage_key'],
                    $contents,
                    'READY'
                );

                if (!hash_equals((string) $stored['hash'], (string) $registered['hash'])) {
                    throw SifException::conflict(
                        'Stored document hash differs from registered document hash'
                    );
                }

                $row = $this->jobs->complete(
                    $db,
                    $jobId,
                    (int) $job['ATTEMPTS'],
                    (int) $registered['document_id'],
                    (string) $stored['storage_key'],
                    (string) $stored['hash']
                );

                return [
                    'job' => $row,
                    'document' => $registered,
                ];
            });

            return [
                'ok' => true,
                'status' => 'COMPLETED',
                'job_id' => $jobId,
                'uuid_job' => (string) $job['UUID_JOB'],
                'uuid_factura' => (string) $job['UUID_FACTURA'],
                'document_id' => (int) $completed['document']['document_id'],
                'document_type' => (string) $job['DOCUMENT_TYPE'],
                'storage_key' => (string) $stored['storage_key'],
                'output_hash' => (string) $stored['hash'],
                'storage_reused' => (bool) $stored['reused'],
            ];
        } catch (\Throwable $exception) {
            $retrySeconds = $this->retrySeconds((int) ($job['ATTEMPTS'] ?? 1));

            try {
                $failed = $this->transactions->run(
                    fn (\PDO $db): array => $this->jobs->fail(
                        $db,
                        $jobId,
                        (int) $job['ATTEMPTS'],
                        $this->safeError($exception),
                        $retrySeconds
                    )
                );
            } catch (SifException $failureRecordingException) {
                if ((int) $failureRecordingException->getCode() === 409) {
                    return [
                        'ok' => false,
                        'status' => 'STALE',
                        'job_id' => $jobId,
                        'uuid_job' => (string) $job['UUID_JOB'],
                        'uuid_factura' => (string) $job['UUID_FACTURA'],
                        'error_code' => 'DOCUMENT_JOB_LEASE_LOST',
                    ];
                }

                throw $failureRecordingException;
            } catch (\Throwable $failureRecordingException) {
                throw new \RuntimeException(
                    'Document processing failed and the job failure could not be recorded',
                    0,
                    $failureRecordingException
                );
            }

            $incident = null;
            if (strtoupper((string) $failed['STATUS']) === 'ERROR') {
                $incident = $this->transactions->run(
                    fn (\PDO $db): array => $this->openTerminalIncident(
                        $db,
                        $failed,
                        (string) ($failed['LAST_ERROR'] ?? $this->safeError($exception))
                    )
                );
            }

            return [
                'ok' => false,
                'status' => (string) $failed['STATUS'],
                'job_id' => $jobId,
                'uuid_job' => (string) $job['UUID_JOB'],
                'uuid_factura' => (string) $job['UUID_FACTURA'],
                'incident_id' => is_array($incident) ? $incident['incident_id'] : null,
                'uuid_incident' => is_array($incident) ? $incident['uuid_incident'] : null,
                'error_code' => 'DOCUMENT_PROCESSING_FAILED',
            ];
        }
    }

    /**
     * Reconcile at most one expired final-attempt job per poll. This is not
     * another retry: no renderer is called, ATTEMPTS does not increase and a
     * missing or invalid file still follows the normal terminal-ERROR path.
     * One row is locked per transaction to fence any concurrent completion.
     */
    private function recoverPublishedExhaustedJob(): ?array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $cutoff = $now->modify('-' . $this->leaseSeconds . ' seconds')
            ->format('Y-m-d H:i:s.u');
        $candidates = $this->jobs->findStaleExhaustedForDocumentRecovery(
            $this->db,
            $this->leaseSeconds,
            $now,
            $this->documentTypeFilter
        );

        foreach ($candidates as $candidate) {
            try {
                $completed = $this->transactions->run(function (\PDO $db) use ($candidate, $cutoff): ?array {
                    $current = $this->jobs->findById($db, (int) $candidate['ID'], true);
                    if ($current === null
                        || strtoupper((string) $current['STATUS']) !== 'PROCESSING'
                        || (string) $current['UUID_JOB'] !== (string) $candidate['UUID_JOB']
                        || (int) $current['ATTEMPTS'] !== (int) $candidate['ATTEMPTS']
                        || (int) $current['ATTEMPTS'] < (int) $current['MAX_ATTEMPTS']
                        || empty($current['LOCKED_AT'])
                        || (string) $current['LOCKED_AT'] >= $cutoff
                    ) {
                        return null;
                    }

                    // Do not bypass the immutable ALTA hash check simply
                    // because bytes already exist on disk.
                    $snapshot = $this->snapshots->loadFrozen($db, (string) $current['UUID_FACTURA']);
                    $this->jobs->assertSnapshotInScope($snapshot);
                    $extension = $this->extensionForType((string) $current['DOCUMENT_TYPE']);
                    $storageKey = $this->chooseStorageKey($current, $extension, $snapshot);
                    $published = $this->storage->readVerifiedIfExists($storageKey);
                    if ($published === null) {
                        return null;
                    }
                    $contents = $this->verifiedRecoveredBytes($published, $extension);
                    $stored = $this->storage->writeVerified($storageKey, $contents);
                    $registered = $this->documents->registerDocument(
                        $db,
                        (string) $current['UUID_FACTURA'],
                        (string) $current['DOCUMENT_TYPE'],
                        (string) $stored['storage_key'],
                        $contents,
                        'READY'
                    );
                    if (!hash_equals((string) $stored['hash'], (string) $registered['hash'])) {
                        throw SifException::conflict('Recovered document hash differs from SQL registration');
                    }
                    $this->jobs->complete(
                        $db,
                        (int) $current['ID'],
                        (int) $current['ATTEMPTS'],
                        (int) $registered['document_id'],
                        (string) $stored['storage_key'],
                        (string) $stored['hash']
                    );

                    return [
                        'ok' => true,
                        'status' => 'COMPLETED',
                        'job_id' => (int) $current['ID'],
                        'uuid_job' => (string) $current['UUID_JOB'],
                        'uuid_factura' => (string) $current['UUID_FACTURA'],
                        'document_id' => (int) $registered['document_id'],
                        'document_type' => (string) $current['DOCUMENT_TYPE'],
                        'storage_key' => (string) $stored['storage_key'],
                        'output_hash' => (string) $stored['hash'],
                        'storage_reused' => true,
                    ];
                });
                if ($completed !== null) {
                    return $completed;
                }
            } catch (\Throwable $error) {
                // Leave this job untouched; the existing stale-lease sweeper
                // will terminalize it and record its incident fail-closed.
                // Never create new bytes or reset MAX_ATTEMPTS here.
                continue;
            }
        }

        return null;
    }

    private function recordUnreportedTerminalIncidents(): void
    {
        $this->transactions->run(function (\PDO $db): void {
            foreach ($this->jobs->findTerminalErrorsWithoutIncident($db, 20, $this->documentTypeFilter) as $terminalJob) {
                $this->openTerminalIncident(
                    $db,
                    $terminalJob,
                    (string) ($terminalJob['LAST_ERROR'] ?? 'Document job exhausted retry attempts')
                );
            }
        });
    }

    private function openTerminalIncident(\PDO $db, array $job, string $error): array
    {
        return $this->incidents->openDetailedWithJournal($db, [
            'uuid_factura' => (string) $job['UUID_FACTURA'],
            'resource_type' => 'DOCUMENT_JOB',
            'resource_id' => (string) $job['UUID_JOB'],
            'source_type' => 'DOCUMENT_WORKER',
            'source_id' => (string) $job['UUID_JOB'],
            'type' => 'DOCUMENT_JOB_EXHAUSTED',
            'message' => 'Document job exhausted retry attempts: ' . trim($error),
            'severity' => 'HIGH',
            'correlation_id' => 'DOCUMENT_JOB:' . (string) $job['UUID_JOB'],
            'idempotency_key' => 'DOCUMENT_JOB_ERROR|' . (string) $job['UUID_JOB'],
            'reason_code' => 'DOCUMENT_RETRIES_EXHAUSTED',
        ], [
            'actor_id' => 'fiscal-document-worker',
            'actor_role' => 'SYSTEM',
        ]);
    }

    /**
     * The custody reader checks the private path, size and stable SHA-256.
     * Re-check the returned bytes and minimal PDF signature at the processor
     * boundary before registering the artifact under the fiscal job.
     */
    private function verifiedRecoveredBytes(array $recovered, string $extension): string
    {
        $contents = $recovered['contents'] ?? null;
        $expectedHash = $recovered['hash'] ?? null;
        if (!is_string($contents) || $contents === ''
            || !is_string($expectedHash)
            || preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1
            || !hash_equals($expectedHash, hash('sha256', $contents))) {
            throw SifException::conflict('Recovered document bytes failed integrity verification');
        }
        if ($extension === 'pdf'
            && (!str_starts_with($contents, '%PDF-')
                || preg_match('/%%EOF[ \t\r\n]*\z/', $contents) !== 1)) {
            throw SifException::conflict('Recovered immutable PDF is not structurally recognizable');
        }

        return $contents;
    }

    /**
     * The logical custody directories are part of the PAY fiscal contract:
     * invoices/ for ordinary documents and rectifications/ for R1-R5.
     *
     * A crash may have published immutable bytes using the old factures/
     * key without a SQL commit. Keep that old key when those bytes already
     * exist; never overwrite or render an alternate copy of the same job.
     * Completed documents are never moved or rewritten by this worker.
     *
     * @param array<string,mixed> $job
     * @param array<string,mixed> $snapshot Frozen, hash-verified ALTA snapshot
     */
    private function chooseStorageKey(array $job, string $extension, array $snapshot): string
    {
        $type = strtoupper(trim((string) ($snapshot['invoice']['type'] ?? '')));
        $directory = match ($type) {
            'F1', 'F2' => 'invoices',
            'R1', 'R2', 'R3', 'R4', 'R5' => 'rectifications',
            default => throw SifException::conflict('Unknown frozen fiscal invoice type for PDF custody'),
        };
        $modern = $this->storageKey($job, $extension, $directory);
        $legacy = $this->storageKey($job, $extension, 'factures');

        $oldBytes = $this->storage->readVerifiedIfExists($legacy);
        $newBytes = $this->storage->readVerifiedIfExists($modern);
        if ($oldBytes !== null && $newBytes !== null) {
            throw SifException::conflict(
                'Document job has two physical custody candidates; manual reconciliation required'
            );
        }
        return $oldBytes !== null ? $legacy : $modern;
    }

    private function storageKey(array $job, string $extension, string $directory): string
    {
        if (!in_array($directory, ['factures', 'invoices', 'rectifications'], true)) {
            throw SifException::validation('Unsupported fiscal document custody directory');
        }
        $versionHash = substr(
            hash('sha256', (string) $job['GENERATOR_VERSION']),
            0,
            16
        );

        return $directory . '/'
            . strtolower((string) $job['UUID_FACTURA'])
            . '/'
            . strtolower((string) $job['DOCUMENT_TYPE'])
            . '/'
            . $versionHash
            . '-'
            . strtolower((string) $job['UUID_JOB'])
            . '.'
            . $extension;
    }

    private function extensionForType(string $type): string
    {
        return match (strtoupper(trim($type))) {
            'PDF' => 'pdf',
            'XML' => 'xml',
            'QR' => 'png',
            default => throw SifException::validation('Unsupported document job type'),
        };
    }

    private function retrySeconds(int $attempt): int
    {
        $exponent = max(0, min(10, $attempt - 1));
        $seconds = $this->baseRetrySeconds * (2 ** $exponent);

        return min($this->maxRetrySeconds, $seconds);
    }

    private function safeError(\Throwable $exception): string
    {
        $class = get_class($exception);
        $message = preg_replace('/\s+/', ' ', trim($exception->getMessage()));
        if (!is_string($message) || $message === '') {
            $message = 'Document processing failed';
        }

        return mb_substr($class . ': ' . $message, 0, 4000, 'UTF-8');
    }
}
