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

    public function writeVerified(string $relativePath, string $bytes): array
    {
        $relativePath = trim(str_replace('\\\\', '/', $relativePath));
        if ($relativePath === '' || $this->isAbsolutePath($relativePath)
            || str_contains($relativePath, '../') || str_contains($relativePath, '/..')
            || str_starts_with($relativePath, '..')) {
            throw SifException::validation('Document storage path must be private and relative');
        }

        $length = strlen($bytes);
        if ($length < 1 || $length > $this->maxBytes) {
            throw SifException::validation('Document byte size is invalid');
        }

        $target = $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($target);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw SifException::unavailable('Could not create private document directory');
        }

        $resolvedDirectory = realpath($directory);
        $prefix = $this->root . DIRECTORY_SEPARATOR;
        if ($resolvedDirectory === false
            || ($resolvedDirectory !== $this->root && !str_starts_with($resolvedDirectory, $prefix))) {
            throw SifException::forbidden('Document path escapes private storage');
        }

        $hash = hash('sha256', $bytes);
        if (is_file($target)) {
            $stored = $this->readVerified($relativePath, $hash);
            if (!hash_equals($hash, hash('sha256', $stored))) {
                throw SifException::conflict('Existing document does not match retry bytes');
            }

            return [
                'path' => $relativePath,
                'hash' => $hash,
                'size' => strlen($stored),
                'reused' => true,
            ];
        }

        $file = @fopen($target, 'xb');
        if ($file === false) {
            // A concurrent writer may have won after the is_file() check.
            if (is_file($target)) {
                $stored = $this->readVerified($relativePath, $hash);
                return [
                    'path' => $relativePath,
                    'hash' => $hash,
                    'size' => strlen($stored),
                    'reused' => true,
                ];
            }
            throw SifException::unavailable('Document cannot be created in private storage');
        }

        try {
            $written = fwrite($file, $bytes);
            if ($written !== $length || !fflush($file)
                || (function_exists('fsync') && !fsync($file))) {
                throw SifException::unavailable('Could not durably persist document bytes');
            }
        } finally {
            fclose($file);
        }

        @chmod($target, 0600);
        $stored = $this->readVerified($relativePath, $hash);
        if (!hash_equals($hash, hash('sha256', $stored))) {
            throw SifException::conflict('Document verification failed after write');
        }

        return [
            'path' => $relativePath,
            'hash' => $hash,
            'size' => $length,
            'reused' => false,
        ];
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

        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) {
            throw SifException::unavailable('Document bytes are unavailable');
        }

        $prefix = $this->root . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolved, $prefix)) {
            throw SifException::forbidden('Document path escapes private storage');
        }

        $size = filesize($resolved);
        if ($size === false || $size > $this->maxBytes) {
            throw SifException::unavailable('Document size is invalid');
        }

        $bytes = file_get_contents($resolved);
        if ($bytes === false) {
            throw SifException::unavailable('Document bytes are unavailable');
        }

        if (!hash_equals($expectedHash, hash('sha256', $bytes))) {
            throw SifException::conflict('Document integrity check failed');
        }

        return $bytes;
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }
}
