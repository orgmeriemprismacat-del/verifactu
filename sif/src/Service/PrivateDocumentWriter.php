<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Exception\SifException;

final class PrivateDocumentWriter implements DocumentStorageWriterInterface
{
    private string $root;

    public function __construct(
        string $root,
        private int $maxBytes = 20971520,
        ?string $publicRoot = null
    )
    {
        $resolved = realpath(trim($root));
        if ($resolved === false || !is_dir($resolved) || !is_writable($resolved)) {
            throw new \RuntimeException('Private document root is not configured or writable');
        }

        // Operational workers supply their physical HTTP root before opening
        // SQL. Keep this boundary in the existing deployed storage component.
        if ($publicRoot !== null) {
            $public = realpath(trim($publicRoot));
            if ($public === false || !is_dir($public)) {
                throw new \RuntimeException('SIF public root could not be resolved');
            }
            $public = rtrim($public, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
            $private = rtrim($resolved, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
            $publicPrefix = $public === DIRECTORY_SEPARATOR
                ? DIRECTORY_SEPARATOR
                : $public . DIRECTORY_SEPARATOR;
            $privatePrefix = $private === DIRECTORY_SEPARATOR
                ? DIRECTORY_SEPARATOR
                : $private . DIRECTORY_SEPARATOR;
            // The custody root must neither be public, reside inside public,
            // NOR contain the HTTP root. An application-root setting must not
            // be accepted as an allegedly private document directory.
            if ($private === $public
                || str_starts_with($private, $publicPrefix)
                || str_starts_with($public, $privatePrefix)) {
                throw SifException::conflict(
                    'Private document root must be outside the HTTP document root. '
                    . 'For flat PAY FTP deployments, use private/documents next to public/.'
                );
            }
        }

        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
        $this->maxBytes = max(1024, $this->maxBytes);
    }

    public function writeVerified(string $storageKey, string $contents): array
    {
        $storageKey = $this->normaliseStorageKey($storageKey);
        $size = strlen($contents);
        if ($size < 1 || $size > $this->maxBytes) {
            throw SifException::validation('Document bytes size is invalid');
        }

        $hash = hash('sha256', $contents);
        $target = $this->targetPath($storageKey);
        $parent = dirname($target);
        // Fail closed BEFORE a recursive mkdir can traverse an existing
        // symlinked ancestor and create directories outside the intended key.
        $this->assertNoSymlinkedAncestors($target);
        $this->ensureDirectory($parent);
        // Keep the post-creation check: the path may change during mkdir.
        $this->assertNoSymlinkedAncestors($target);

        if (is_link($target)) {
            throw SifException::forbidden('Document storage target cannot be a symbolic link');
        }

        if (is_file($target)) {
            return $this->existingResult($storageKey, $hash, $size);
        }

        $tmp = tempnam($parent, '.sif-doc-');
        if ($tmp === false) {
            throw new \RuntimeException('Could not create private document temporary file');
        }

        try {
            $written = file_put_contents($tmp, $contents, LOCK_EX);
            if ($written !== $size) {
                throw new \RuntimeException('Could not persist complete document bytes');
            }

            @chmod($tmp, 0600);
            $readBack = file_get_contents($tmp);
            if ($readBack === false || !hash_equals($hash, hash('sha256', $readBack))) {
                throw SifException::conflict('Document storage verification failed before publication');
            }

            // Atomic immutable publication. link() fails when another worker
            // has already published the same storage key.
            if (!@link($tmp, $target)) {
                if (!is_file($target)) {
                    throw new \RuntimeException('Could not publish private document');
                }

                return $this->existingResult($storageKey, $hash, $size);
            }

            @chmod($target, 0600);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        $verified = file_get_contents($target);
        if ($verified === false) {
            throw SifException::conflict('Published document integrity verification failed');
        }

        $verifiedHash = hash('sha256', $verified);
        $verifiedSize = strlen($verified);
        if (!hash_equals($hash, $verifiedHash) || $verifiedSize !== $size) {
            throw SifException::conflict('Published document integrity verification failed');
        }

        return [
            'storage_key' => $storageKey,
            'hash' => $verifiedHash,
            'size' => $verifiedSize,
            'reused' => false,
        ];
    }

    /**
     * A worker may have published the file and died before the DB transaction.
     * The immutable key is the recovery identity: inspect it before rendering.
     * The returned bytes are the very bytes that were verified on disk.
     */
    public function readVerifiedIfExists(string $storageKey): ?array
    {
        $storageKey = $this->normaliseStorageKey($storageKey);
        $target = $this->targetPath($storageKey);
        $this->assertNoSymlinkedAncestors($target);

        if (is_link($target)) {
            throw SifException::forbidden('Document storage target cannot be a symbolic link');
        }
        if (!file_exists($target)) {
            return null;
        }
        if (!is_file($target) || !is_readable($target)) {
            throw SifException::unavailable('Existing private document is not a readable regular file');
        }

        // Reject symlinked ancestor directories and paths outside private custody.
        $resolved = realpath($target);
        if ($resolved === false || !str_starts_with($resolved, $this->root . DIRECTORY_SEPARATOR)) {
            throw SifException::forbidden('Existing document escapes private storage');
        }

        $size = filesize($resolved);
        if ($size === false || $size < 1 || $size > $this->maxBytes) {
            throw SifException::conflict('Existing private document size is invalid');
        }

        $bytes = file_get_contents($resolved);
        if (!is_string($bytes) || strlen($bytes) !== $size) {
            throw SifException::conflict('Existing private document could not be verified');
        }
        $hash = hash('sha256', $bytes);

        // Confirm the published path has not changed while the bytes were read.
        $again = file_get_contents($resolved);
        if (!is_string($again) || !hash_equals($hash, hash('sha256', $again))
            || strlen($again) !== $size || is_link($target) || realpath($target) !== $resolved) {
            throw SifException::conflict('Existing private document changed during verification');
        }

        return [
            'contents' => $bytes,
            'storage_key' => $storageKey,
            'hash' => $hash,
            'size' => $size,
            'reused' => true,
        ];
    }

    private function existingResult(
        string $storageKey,
        string $expectedHash,
        int $expectedSize
    ): array {
        // Reuse must meet the SAME fail-closed custody and stable-byte checks
        // as crash recovery. A target could become a symlink after the early
        // is_link() check or during an atomic hard-link collision.
        $existing = $this->readVerifiedIfExists($storageKey);
        if ($existing === null) {
            throw SifException::unavailable('Existing private document is unavailable');
        }

        if (!hash_equals($expectedHash, $existing['hash'])
            || $existing['size'] !== $expectedSize) {
            throw SifException::conflict(
                'Private document storage key already exists with different contents'
            );
        }

        return [
            'storage_key' => $storageKey,
            'hash' => $existing['hash'],
            'size' => $existing['size'],
            'reused' => true,
        ];
    }

    private function normaliseStorageKey(string $storageKey): string
    {
        $storageKey = trim(str_replace('\\', '/', $storageKey), '/');
        if ($storageKey === '' || strlen($storageKey) > 240) {
            throw SifException::validation('Invalid private document storage key');
        }

        $segments = explode('/', $storageKey);
        foreach ($segments as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || preg_match('/^[A-Za-z0-9._-]+$/D', $segment) !== 1
            ) {
                throw SifException::validation('Invalid private document storage key');
            }
        }

        return implode('/', $segments);
    }

    private function targetPath(string $storageKey): string
    {
        return $this->root
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
    }

    /**
     * A symlink inside the private root can redirect a key to another invoice
     * while still passing the realpath containment test. Custody keys must
     * map directly to physical directories, never aliases.
     */
    private function assertNoSymlinkedAncestors(string $target): void
    {
        $cursor = dirname($target);
        $prefix = $this->root . DIRECTORY_SEPARATOR;
        while ($cursor !== $this->root) {
            if (!str_starts_with($cursor, $prefix) || is_link($cursor)) {
                throw SifException::forbidden('Document directory is a symbolic link or escapes private storage');
            }
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                throw SifException::forbidden('Invalid private document directory ancestry');
            }
            $cursor = $parent;
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create private document directory');
        }

        $resolved = realpath($directory);
        $prefix = $this->root . DIRECTORY_SEPARATOR;
        if ($resolved === false || ($resolved !== $this->root && !str_starts_with($resolved, $prefix))) {
            throw SifException::forbidden('Document directory escapes private storage');
        }

        if (!is_writable($resolved)) {
            throw SifException::unavailable('Private document directory is not writable');
        }
    }
}
