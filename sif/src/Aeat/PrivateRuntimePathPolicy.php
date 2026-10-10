<?php

namespace Prisma\Sif\Aeat;

/**
 * Check that private AEAT material is not inside the HTTP surface or source
 * tree. Supports both a flat PAY deployment (<htdocs>/public, <htdocs>/private)
 * and a nested one (<root>/sif/public, <root>/private).
 *
 * Paths outside the deployed application tree (e.g. dedicated /var/secrets
 * mounts or isolated test fixtures) remain admissible.
 */
final class PrivateRuntimePathPolicy
{
    public static function allows(string $resolvedPath, ?string $runtimeRoot = null): bool
    {
        $runtime = realpath($runtimeRoot ?? dirname(__DIR__, 2));
        if ($runtime === false) {
            return false;
        }

        $parent = realpath(dirname($runtime));
        if ($parent === false) {
            return false;
        }

        $public = realpath($runtime . '/public');
        if ($public !== false && self::within($resolvedPath, $public)) {
            return false;
        }

        // Secrets must not be stored anywhere inside a Git working tree.
        if ((file_exists($runtime . '/.git') && self::within($resolvedPath, $runtime))
            || (file_exists($parent . '/.git') && self::within($resolvedPath, $parent))) {
            return false;
        }

        if (self::within($resolvedPath, $runtime)) {
            $private = realpath($runtime . '/private');
            return $private !== false && self::within($resolvedPath, $private);
        }

        if (self::within($resolvedPath, $parent)) {
            $private = realpath($parent . '/private');
            return $private !== false && self::within($resolvedPath, $private);
        }

        return true;
    }

    private static function within(string $path, string $root): bool
    {
        $path = strtolower(str_replace('\\', '/', $path));
        $root = rtrim(strtolower(str_replace('\\', '/', $root)), '/');
        return $path === $root || str_starts_with($path, $root . '/');
    }
}
