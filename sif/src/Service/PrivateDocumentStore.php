<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class PrivateDocumentStore
{
    private string $root;

    public function __construct(string $root, private int $maxBytes = 20971520)
    {
        $resolved = realpath(trim($root));
        if ($resolved === false || !is_dir($resolved)) {
            throw new \RuntimeException('Private document root is not configured or does not exist');
        }

        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
        $this->maxBytes = max(1024, $this->maxBytes);
    }

    public function readVerified(string $storedPath, string $expectedHash): string
    {
        $storedPath = trim($storedPath);
        $expectedHash = strtolower(trim($expectedHash));

        if ($storedPath === '' || preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1) {
            throw SifException::unavailable('Document metadata is incomplete');
        }

        $candidate = $this->isAbsolutePath($storedPath)
            ? $storedPath
            : $this->root . DIRECTORY_SEPARATOR . ltrim($storedPath, '/\\');

        // Fail closed on private-root aliases, including symbolic-link
        // ancestors that resolve to another file within this same root.
        $this->assertNoSymlinkedPath($candidate);
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) {
            throw SifException::unavailable('Document bytes are unavailable');
        }

        $prefix = $this->root . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolved, $prefix)) {
            throw SifException::forbidden('Document path escapes private storage');
        }

        clearstatcache(true, $resolved);
        $size = filesize($resolved);
        if ($size === false || $size <= 0 || $size > $this->maxBytes) {
            throw SifException::unavailable('Document size is invalid');
        }

        // Bound the actual read too: a file may grow after the stat check.
        // The extra byte distinguishes an oversized file from a valid prefix.
        $bytes = file_get_contents($resolved, false, null, 0, $this->maxBytes + 1);
        if ($bytes === false) {
            throw SifException::unavailable('Document bytes are unavailable');
        }
        if ($bytes === '' || strlen($bytes) > $this->maxBytes) {
            throw SifException::unavailable('Document size is invalid');
        }

        if (!hash_equals($expectedHash, hash('sha256', $bytes))) {
            throw SifException::conflict('Document integrity check failed');
        }

        // Recheck the original lexical path; never report success if it
        // changed to a symlink during I/O, even with identical bytes.
        $this->assertNoSymlinkedPath($candidate);
        if (realpath($candidate) !== $resolved) {
            throw SifException::conflict('Document path changed during verification');
        }

        return $bytes;
    }

    private function assertNoSymlinkedPath(string $candidate): void
    {
        // realpath() hides an alias to another location inside custody.
        // Walk lexical path components before and after reading the file.
        for ($cursor = $candidate; ; $cursor = dirname($cursor)) {
            if (is_link($cursor)) {
                throw SifException::forbidden('Document path contains a symbolic link');
            }
            if (dirname($cursor) === $cursor) {
                break;
            }
        }
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }
}
