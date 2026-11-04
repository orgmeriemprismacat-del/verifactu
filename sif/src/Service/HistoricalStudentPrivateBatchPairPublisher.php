<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011: immutable JSONL and manifest publication, serialized per batch.
 * No SQL writes. Recovery only completes a byte-identical partial pair.
 */
final class HistoricalStudentPrivateBatchPairPublisher
{
    public const WRITTEN = 'WRITTEN';
    public const REUSED = 'REUSED';
    public const RECOVERED = 'RECOVERED';

    public static function publishOrReuse(string $directory, string $name, string $jsonl, string $manifest): string
    {
        if (preg_match('/^batch-[0-9]{6}$/D', $name) !== 1
            || !is_dir($directory) || is_link($directory) || !is_writable($directory)
            || ((fileperms($directory) ?: 0) & 0077) !== 0) {
            throw new \RuntimeException('UNSAFE_PRIVATE_BATCH_DIRECTORY');
        }

        // Reject an inconsistent batch before creating even its lock file.
        // This is a read-model manifest, never an authority to import funds.
        self::assertManifest($name, $jsonl, $manifest);

        $lockPath = $directory . '/.' . $name . '.lock';
        if (is_link($lockPath)) {
            throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
        }
        $previousUmask = umask(0077);
        try {
            $lock = @fopen($lockPath, 'c');
        } finally {
            umask($previousUmask);
        }
        if (!is_resource($lock)) {
            throw new \RuntimeException('PRIVATE_BATCH_LOCK_FAILED');
        }

        try {
            $opened = fstat($lock);
            $current = @lstat($lockPath);
            if (!is_array($opened) || !is_array($current)
                || !is_file($lockPath) || is_link($lockPath)
                || $opened['ino'] !== $current['ino'] || $opened['dev'] !== $current['dev']
                || !@chmod($lockPath, 0600) || !@flock($lock, LOCK_EX)) {
                throw new \RuntimeException('PRIVATE_BATCH_LOCK_FAILED');
            }

            $dataPath = $directory . '/' . $name . '.jsonl';
            $manifestPath = $directory . '/' . $name . '.manifest.json';
            $intentPath = $directory . '/.' . $name . '.intent.json';
            $expectedData = hash('sha256', $jsonl);
            $expectedManifest = hash('sha256', $manifest);
            // Pin BOTH expected file hashes before publishing either file.
            // A bare orphan JSONL is not enough to prove source provenance.
            $intent = json_encode([
                'contract' => 'UC011-PRIVATE-BATCH-INTENT-V1',
                'name' => $name,
                'jsonl_sha256' => $expectedData,
                'manifest_sha256' => $expectedManifest,
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            // lstat/is_link is essential: file_exists() is false for broken symlinks.
            if (is_link($dataPath) || is_link($manifestPath) || is_link($intentPath)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            $hasData = file_exists($dataPath);
            $hasManifest = file_exists($manifestPath);
            $hasIntent = file_exists($intentPath);
            if ($hasIntent && !self::matches($intentPath, hash('sha256', $intent))) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }

            if ($hasData && !self::matches($dataPath, $expectedData)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            if ($hasManifest && !self::matches($manifestPath, $expectedManifest)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            // Reject corrupted partial pairs before publishing even a new
            // directory-source binding; only an intent-pinned JSONL-only pair
            // is eligible for controlled recovery.
            if (($hasManifest && !$hasData)
                || ($hasData && !$hasManifest && !$hasIntent)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            // All batch numbers in one private output directory must come
            // from the same frozen export; the per-batch lock alone does not
            // prevent mixed snapshots during --start-batch resumption.
            self::assertSourceFingerprint($directory, $name, $manifest);

            if ($hasData && $hasManifest) {
                // Compatibility for complete batches written before the
                // intent marker existed. Never silently add a marker to them.
                return self::REUSED;
            }
            if (!$hasIntent) {
                HistoricalStudentPrivateAtomicPublisher::publish($intentPath, $intent);
            }
            if (!$hasData) {
                HistoricalStudentPrivateAtomicPublisher::publish($dataPath, $jsonl);
            }
            // No cleanup of a successfully published intent/JSONL on error:
            // after a crash, a replay verifies exact provenance and content.
            HistoricalStudentPrivateAtomicPublisher::publish($manifestPath, $manifest);
            return $hasIntent ? self::RECOVERED : self::WRITTEN;
        } finally {
            @flock($lock, LOCK_UN);
            fclose($lock);
        }
    }


    private static function assertManifest(string $name, string $jsonl, string $manifest): void
    {
        try {
            $data = json_decode($manifest, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \RuntimeException('INVALID_PRIVATE_BATCH_MANIFEST');
        }
        $fingerprint = is_array($data) ? ($data['source_fingerprint_sha256'] ?? null) : null;
        if (!is_array($data) || array_is_list($data)
            || ($data['contract'] ?? null) !== 'UC011-STUDENT-BATCH-V1'
            || ($data['batch'] ?? null) !== (int) substr($name, strlen('batch-'))
            || $data['batch'] < 1
            || !is_int($data['count'] ?? null)
            || $data['count'] < 1 || $data['count'] > 1000
            || ($data['read_only'] ?? null) !== true
            || ($data['ledger_written'] ?? null) !== false
            || ($data['fully_reconciled'] ?? null) !== false
            || !is_string($fingerprint)
            || preg_match('/^[0-9a-f]{64}$/D', $fingerprint) !== 1
            || ($data['jsonl_sha256'] ?? null) !== hash('sha256', $jsonl)
            || !str_ends_with($jsonl, "\n")
            || substr_count($jsonl, "\n") !== $data['count']) {
            throw new \RuntimeException('INVALID_PRIVATE_BATCH_MANIFEST');
        }
        self::assertRecords($jsonl, $data['count']);
    }

    /**
     * The digest and line count authenticate bytes, but not the schema.
     * Every line must be a read-only UC-011 result or an explicitly rejected
     * per-student reconstruction. No arbitrary JSON/PII can be certified.
     */
    private static function assertRecords(string $jsonl, int $expectedCount): void
    {
        $seen = [];
        $rows = explode("\n", substr($jsonl, 0, -1));
        if (count($rows) !== $expectedCount) {
            throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
        }
        foreach ($rows as $line) {
            try {
                $row = json_decode($line, true, 48, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            if (!is_array($row) || array_is_list($row)
                || ($row['contract'] ?? null) !== 'UC011-STUDENT-HISTORY-V1'
                || !is_string($row['student_key'] ?? null)
                || preg_match('/^[0-9a-f]{64}$/D', $row['student_key']) !== 1
                || isset($seen[$row['student_key']])
                || ($row['read_only'] ?? null) !== true
                || array_key_exists('ready_for_import', $row) && $row['ready_for_import'] !== false) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            $seen[$row['student_key']] = true;

            if (array_key_exists('error_code', $row)) {
                $allowed = ['contract','student_key','read_only','ready_for_import',
                    'error_code','record_count','issues'];
                if (array_diff(array_keys($row), $allowed) !== []
                    || ($row['error_code'] ?? null) !== 'STUDENT_RECONSTRUCTION_REVIEW_REQUIRED'
                    || ($row['ready_for_import'] ?? null) !== false
                    || !is_int($row['record_count'] ?? null)
                    || $row['record_count'] < 1 || $row['record_count'] > 20000
                    || ($row['issues'] ?? null) !== ['INVALID_STUDENT_HISTORY']) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
                continue;
            }

            $allowed = ['contract','student_key','read_only','economic_ledger_mutations',
                'fiscal_ledger_mutations','fully_reconciled','authoritative_pending_balance_cents',
                'enrollment_count','enrollments','totals','events','issues','requires_review',
                'projection_sha256'];
            if (array_diff(array_keys($row), $allowed) !== []
                || ($row['economic_ledger_mutations'] ?? null) !== false
                || ($row['fiscal_ledger_mutations'] ?? null) !== false
                || ($row['fully_reconciled'] ?? null) !== false
                || !array_key_exists('authoritative_pending_balance_cents', $row)
                || $row['authoritative_pending_balance_cents'] !== null
                || ($row['requires_review'] ?? null) !== true
                || !is_int($row['enrollment_count'] ?? null)
                || $row['enrollment_count'] < 1 || $row['enrollment_count'] > 20000
                || !is_array($row['enrollments'] ?? null)
                || !array_is_list($row['enrollments'])
                || count($row['enrollments']) !== $row['enrollment_count']
                || !is_array($row['totals'] ?? null) || !is_array($row['events'] ?? null)
                || !array_is_list($row['events']) || !is_array($row['issues'] ?? null)
                || !array_is_list($row['issues'])
                || !is_string($row['projection_sha256'] ?? null)
                || preg_match('/^[0-9a-f]{64}$/D', $row['projection_sha256']) !== 1) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            // A matching digest alone does not prevent injected nested PII.
            // Validate the actual projection child contracts before trusting it.
            self::assertProjectionChildren($row);
            $hash = $row['projection_sha256'];
            unset($row['projection_sha256']);
            $calculated = hash('sha256', json_encode($row,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            if (!hash_equals($hash, $calculated)) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
        }
    }

    /**
     * The HMAC and projection digest authenticate bytes, not nested schemas.
     * Allow only fields emitted by HistoricalStudentEconomicReconstructor;
     * preserve a minimal legacy verified projection for already-published
     * synthetic/compatibility fixtures without allowing extra personal keys.
     */
    private static function assertProjectionChildren(array $row): void
    {
        $enrollmentKeys = ['enrollment_id','course_code','course_year','course_month',
            'inscription_type','enrolled_at','idpag','billing_group_id',
            'contracted_cents','legacy_paid_snapshot_cents','legacy_paid_at_indicator',
            'installment_indicator','fraction_note_present','sif_charge_cents',
            'sif_refund_cents','sif_compensation_cents','sif_invoice_uuids',
            'pending_balance_authoritative_cents','reconciliation_status',
            'sif_net_attributed_cents','legacy_vs_sif_net_difference_cents',
            'indicative_uncovered_cents'];
        foreach ($row['enrollments'] as $enrollment) {
            self::assertAllowedFields($enrollment, $enrollmentKeys);
            if (!is_int($enrollment['enrollment_id'] ?? null)
                || $enrollment['enrollment_id'] < 1
                || (array_key_exists('pending_balance_authoritative_cents', $enrollment)
                    && $enrollment['pending_balance_authoritative_cents'] !== null)) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            foreach (['contracted_cents','legacy_paid_snapshot_cents','sif_charge_cents',
                'sif_refund_cents','sif_compensation_cents','sif_net_attributed_cents',
                'legacy_vs_sif_net_difference_cents','indicative_uncovered_cents'] as $field) {
                if (array_key_exists($field, $enrollment) && !is_int($enrollment[$field])) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
            }
            foreach (['course_code','course_year','course_month','inscription_type'] as $field) {
                $code = $enrollment[$field] ?? null;
                if ($code !== null && (!is_string($code)
                    || preg_match('/^[a-zA-Z0-9_-]{1,24}$/D', $code) !== 1)) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
            }
            foreach (['enrolled_at','legacy_paid_at_indicator'] as $field) {
                $date = $enrollment[$field] ?? null;
                if ($date !== null && (!is_string($date)
                    || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $date) !== 1)) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
            }
            foreach (['idpag','billing_group_id'] as $field) {
                $id = $enrollment[$field] ?? null;
                if ($id !== null && (!is_int($id) || $id < 1)) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
            }
            if (isset($enrollment['sif_invoice_uuids'])) {
                if (!is_array($enrollment['sif_invoice_uuids'])
                    || !array_is_list($enrollment['sif_invoice_uuids'])) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
                foreach ($enrollment['sif_invoice_uuids'] as $uuid) {
                    if (!is_string($uuid) || preg_match('/^[a-zA-Z0-9_-]{3,80}$/D', $uuid) !== 1) {
                        throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                    }
                }
            }
            if (array_key_exists('fraction_note_present', $enrollment)
                && !is_bool($enrollment['fraction_note_present'])) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            if (isset($enrollment['installment_indicator'])
                && !in_array($enrollment['installment_indicator'], [0,1], true)) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            if (isset($enrollment['reconciliation_status'])
                && !in_array($enrollment['reconciliation_status'],
                    ['REVIEW_REQUIRED','TECHNICAL_MATCH_REVIEW_REQUIRED'], true)) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
        }

        self::assertAllowedFields($row['totals'],
            ['contracted_cents','legacy_paid_snapshot_cents','sif_charge_cents',
             'sif_refund_cents','sif_compensation_cents']);
        foreach ($row['totals'] as $amount) {
            if (!is_int($amount)) throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
        }
        foreach ($row['events'] as $event) {
            self::assertAllowedFields($event, ['type','enrollment_id','date','amount_cents',
                'evidence_class','reference']);
            if (!is_string($event['type'] ?? null)
                || preg_match('/^[A-Z][A-Z0-9_]{2,90}$/D', $event['type']) !== 1
                || !is_int($event['enrollment_id'] ?? null) || $event['enrollment_id'] < 1
                || !is_string($event['evidence_class'] ?? null)
                || preg_match('/^[A-Z][A-Z0-9_]{2,100}$/D', $event['evidence_class']) !== 1
                || (isset($event['amount_cents']) && !is_int($event['amount_cents']))) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            $date = $event['date'] ?? null;
            if ($date !== null && (!is_string($date)
                || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $date) !== 1)) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
            if (isset($event['reference'])) {
                self::assertAllowedFields($event['reference'], ['uuid_payment',
                    'uuid_factura','allocation_id','target_enrollment_id','evidence_sha256']);
                foreach (['uuid_payment','uuid_factura'] as $key) {
                    if (isset($event['reference'][$key])
                        && (!is_string($event['reference'][$key])
                            || preg_match('/^[a-zA-Z0-9_-]{3,80}$/D', $event['reference'][$key]) !== 1)) {
                        throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                    }
                }
                foreach (['allocation_id','target_enrollment_id'] as $key) {
                    if (isset($event['reference'][$key])
                        && (!is_int($event['reference'][$key])
                            || $event['reference'][$key] < 1)) {
                        throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                    }
                }
                if (isset($event['reference']['evidence_sha256'])
                    && (!is_string($event['reference']['evidence_sha256'])
                        || preg_match('/^[a-f0-9]{64}$/D',
                            $event['reference']['evidence_sha256']) !== 1)) {
                    throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
                }
            }
        }
        foreach ($row['issues'] as $issue) {
            self::assertAllowedFields($issue, ['enrollment_id','code']);
            if (!is_int($issue['enrollment_id'] ?? null) || $issue['enrollment_id'] < 1
                || !is_string($issue['code'] ?? null)
                || preg_match('/^[A-Z][A-Z0-9_]{2,100}$/D', $issue['code']) !== 1) {
                throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
            }
        }
    }

    /** @param list<string> $allowed */
    private static function assertAllowedFields(mixed $fields, array $allowed): void
    {
        if (!is_array($fields) || ($fields !== [] && array_is_list($fields))
            || array_diff(array_keys($fields), $allowed) !== []) {
            throw new \RuntimeException('INVALID_PRIVATE_BATCH_RECORD');
        }
    }

    /**
     * Atomically bind a batch directory to exactly one reviewed source.
     * Existing unbound directories are inspected and only adopted if all
     * complete batches match; a foreign/incomplete batch is not overwritten.
     * A concurrent first writer wins via the same exclusive hard-link
     * publisher used for individual immutable batch files.
     */
    private static function assertSourceFingerprint(string $directory, string $name, string $manifest): void
    {
        $decoded = json_decode($manifest, true, 32, JSON_THROW_ON_ERROR);
        $fingerprint = $decoded['source_fingerprint_sha256'];
        $path = $directory . '/.uc011-source-binding.json';
        $binding = json_encode([
            'contract' => 'UC011-STUDENT-OUTPUT-BINDING-V1',
            'source_fingerprint_sha256' => $fingerprint,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $expected = hash('sha256', $binding);

        if (is_link($path)) {
            throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
        }
        if (file_exists($path)) {
            if (!self::matches($path, $expected)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            return;
        }

        // Old complete pairs without a binding may be adopted, but an orphan
        // from another batch cannot be assigned to a new snapshot on trust.
        $previousManifests = @glob($directory . '/batch-*.manifest.json');
        if ($previousManifests === false) throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
        foreach ($previousManifests as $previous) {
            $base = basename($previous);
            if (preg_match('/^(batch-[0-9]{6})\.manifest\.json$/D', $base, $match) !== 1
                || is_link($previous) || !is_file($previous)
                || ((fileperms($previous) ?: 0) & 0077) !== 0) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            $previousData = $directory . '/' . $match[1] . '.jsonl';
            if (is_link($previousData) || !is_file($previousData)
                || ((fileperms($previousData) ?: 0) & 0077) !== 0) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            $previousManifest = @file_get_contents($previous);
            $previousJsonl = @file_get_contents($previousData);
            if (!is_string($previousManifest) || !is_string($previousJsonl)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            try {
                self::assertManifest($match[1], $previousJsonl, $previousManifest);
                $old = json_decode($previousManifest, true, 32, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            if (!hash_equals($fingerprint, $old['source_fingerprint_sha256'])) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
        }
        $previousJsonls = @glob($directory . '/batch-*.jsonl');
        if ($previousJsonls === false) throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
        foreach ($previousJsonls as $previous) {
            $base = basename($previous);
            if (preg_match('/^(batch-[0-9]{6})\.jsonl$/D', $base, $match) !== 1
                || is_link($previous) || !is_file($previous)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            if (!is_file($directory . '/' . $match[1] . '.manifest.json')
                && ($match[1] !== $name
                    || !is_file($directory . '/.' . $match[1] . '.intent.json')
                    || is_link($directory . '/.' . $match[1] . '.intent.json'))) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
        }
        $previousIntents = @glob($directory . '/.batch-*.intent.json');
        if ($previousIntents === false) throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
        foreach ($previousIntents as $previous) {
            if (preg_match('/^\.(batch-[0-9]{6})\.intent\.json$/D', basename($previous), $match) !== 1
                || is_link($previous) || !is_file($previous)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
            if (!is_file($directory . '/' . $match[1] . '.manifest.json')
                && $match[1] !== $name) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
        }

        try {
            HistoricalStudentPrivateAtomicPublisher::publish($path, $binding);
        } catch (\RuntimeException) {
            // Another process may have published the same binding concurrently.
            if (!self::matches($path, $expected)) {
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
            }
        }
    }

    private static function matches(string $path, string $expectedHash): bool
    {
        if (is_link($path) || !is_file($path) || ((fileperms($path) ?: 0) & 0077) !== 0) {
            return false;
        }
        $actualHash = @hash_file('sha256', $path);
        return is_string($actualHash) && hash_equals($expectedHash, $actualHash);
    }
}
