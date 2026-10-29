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
            if ($hasData && $hasManifest) {
                // Compatibility for complete batches written before the
                // intent marker existed. Never silently add a marker to them.
                return self::REUSED;
            }
            if ($hasManifest || ($hasData && !$hasIntent)) {
                // A manifest-only pair is corrupt. A JSONL-only legacy orphan
                // has no trustworthy proof of its original source snapshot.
                throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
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
