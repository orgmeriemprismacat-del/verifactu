<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Compare evidence captured before and while holding the version/declaration
 * transaction. A database lock does not lock deployed files or private PDFs.
 * This check reduces that TOCTOU window; a final preflight still applies.
 */
final class Uc010EvidenceSnapshotGuard
{
    public function assertRuntimeUnchanged(array $before, array $now): void
    {
        if (($before['complete'] ?? null) !== true
            || ($now['complete'] ?? null) !== true
            || ($before['schema_verified'] ?? null) !== true
            || ($now['schema_verified'] ?? null) !== true
        ) {
            throw SifException::conflict('SIF runtime evidence changed before registration');
        }

        foreach (['git_revision', 'artifact_hash', 'config_hash', 'database_version', 'environment'] as $field) {
            $expected = $before[$field] ?? null;
            $actual = $now[$field] ?? null;
            if (!is_string($expected) || $expected === ''
                || !is_string($actual) || !hash_equals($expected, $actual)
            ) {
                throw SifException::conflict('SIF runtime evidence changed before registration');
            }
        }
        // Matching summary hashes are not enough if the physical migration
        // checks or manifest verification counters changed during the writer.
        foreach (['schema_checks', 'manifest'] as $field) {
            if (!is_array($before[$field] ?? null)
                || !is_array($now[$field] ?? null)
                || $before[$field] === [] || $now[$field] === []
                || $before[$field] !== $now[$field]
            ) {
                throw SifException::conflict('SIF runtime evidence vector changed before registration: ' . $field);
            }
        }
    }

    public function assertDeclarationUnchanged(array $expected, array $now): void
    {
        $expectedPath = $expected['path'] ?? null;
        $actualPath = $now['path'] ?? null;
        $expectedHash = $expected['hash'] ?? null;
        $actualHash = $now['hash'] ?? null;
        $expectedBytes = $expected['bytes'] ?? null;
        $actualBytes = $now['bytes'] ?? null;
        if (!is_string($expectedPath) || $expectedPath === ''
            || !is_string($actualPath) || !hash_equals($expectedPath, $actualPath)
            || !is_string($expectedHash) || preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1
            || !is_string($actualHash) || !hash_equals($expectedHash, $actualHash)
            || !is_int($expectedBytes) || $expectedBytes < 0
            || !is_int($actualBytes) || $expectedBytes !== $actualBytes
        ) {
            throw SifException::conflict('SIF declaration document changed during approval');
        }
    }

    /**
     * Snapshot equality is necessary, but an acceptable backup is required
     * even if a caller supplies two matching invalid snapshots.
     */
    public function assertBackupUnchanged(?array $expected, ?array $now, bool $acceptable): void
    {
        if ($acceptable !== true || $expected === null || $expected === []
            || $now === null || $now === [] || $expected !== $now) {
            throw SifException::conflict('SIF backup evidence changed during version activation');
        }
    }

    /**
     * The selected approved declaration must still be represented by the
     * physical bytes being activated, before taking their second snapshot.
     */
    public function assertApprovedDeclarationHash(string $approvedHash, array $snapshot): void
    {
        $expected = strtolower(trim($approvedHash));
        $actual = $snapshot['hash'] ?? null;
        if (preg_match('/^[0-9a-f]{64}$/D', $expected) !== 1
            || !is_string($actual)
            || preg_match('/^[0-9a-f]{64}$/D', $actual) !== 1
            || !hash_equals($expected, $actual)
        ) {
            throw SifException::conflict('SIF approved declaration document changed before activation');
        }
    }
}
