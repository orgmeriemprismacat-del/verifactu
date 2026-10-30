<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011: read-only privacy boundary shared by the preview, DEV trial and
 * directly invoked historical import. This is NOT a fiscal authorization gate.
 */
final class HistoricalInvoicePrivateInputGuard
{
    public static function resolvedFile(
        string $input,
        string $checkoutRoot,
        string $publicRoot,
        int $maxBytes = 8388608
    ): string {
        // Check the spelling supplied by the caller before resolving aliases:
        // realpath() loses the fact that a private file was reached through a
        // symlink below the checkout or its public DocumentRoot.
        if ($input === '' || $input[0] !== '/' || str_contains($input, "\0") || $maxBytes < 1) {
            throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
        }
        $segments = explode('/', substr($input, 1));
        $cursor = '';
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
            }
            $cursor .= '/' . $segment;
            if (is_link($cursor)) {
                throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
            }
        }
        $checkout = realpath($checkoutRoot);
        $public = realpath($publicRoot);
        $resolved = realpath($input);
        if ($checkout === false || $resolved === false || !is_file($resolved)
            || !is_readable($resolved)
            || self::isInside($input, $checkout)
            || self::isInside($resolved, $checkout)
            || ($public !== false && (self::isInside($input, $public)
                || self::isInside($resolved, $public)))) {
            throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
        }
        clearstatcache(true, $resolved);
        $size = @filesize($resolved);
        if (!is_int($size) || $size > $maxBytes) {
            throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
        }
        return $resolved;
    }

    /** Read bounded bytes from the validated source, not an unchecked alias. */
    public static function readBytes(
        string $input,
        string $checkoutRoot,
        string $publicRoot,
        int $maxBytes = 8388608
    ): string {
        $resolved = self::resolvedFile($input, $checkoutRoot, $publicRoot, $maxBytes);
        clearstatcache(true, $resolved);
        $before = @stat($resolved);
        $handle = @fopen($resolved, 'rb');
        if (!is_resource($handle) || !is_array($before)) {
            if (is_resource($handle)) fclose($handle);
            throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
        }
        try {
            $opened = fstat($handle);
            if (!is_array($opened) || $opened['ino'] !== $before['ino']
                || $opened['dev'] !== $before['dev']) {
                throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
            }
            $bytes = stream_get_contents($handle, $maxBytes + 1);
            if (!is_string($bytes) || strlen($bytes) > $maxBytes) {
                throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
            }
            clearstatcache(true, $resolved);
            $after = @stat($resolved);
            if (!is_array($after) || $after['ino'] !== $opened['ino']
                || $after['dev'] !== $opened['dev']
                || self::resolvedFile($input, $checkoutRoot, $publicRoot, $maxBytes) !== $resolved) {
                throw new \InvalidArgumentException('UC011_PRIVATE_INPUT_REQUIRED');
            }
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    private static function isInside(string $path, string $root): bool
    {
        return $path === $root || str_starts_with($path, rtrim($root, '/') . '/');
    }
}
