<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Compose a review-only release manifest without altering the shared manifest.
 * Never publishes, deploys, enables flags, performs SQL or asserts release GO.
 */
final class Uc002PayManifestCandidate
{
    public static function compose(array $manifest, array $required, callable $sourceExists): array
    {
        $files = $manifest['sifFiles'] ?? null;
        if (!is_array($files) || !array_is_list($files)
            || !array_is_list($required) || $required === []) {
            return self::refused('INVALID_INVENTORY');
        }
        $seen = [];
        foreach ($files as $path) {
            if (!self::validPath($path) || isset($seen[$path])) {
                return self::refused('INVALID_MANIFEST');
            }
            $seen[$path] = true;
        }
        $requiredSeen = [];
        foreach ($required as $path) {
            if (!self::validPath($path) || isset($requiredSeen[$path])) {
                return self::refused('INVALID_REQUIREMENTS');
            }
            $requiredSeen[$path] = true;
        }

        $missingSources = [];
        foreach ($required as $path) {
            try {
                if ($sourceExists($path) !== true) $missingSources[] = $path;
            } catch (\Throwable) {
                $missingSources[] = $path;
            }
        }
        if ($missingSources !== []) {
            return self::refused('MISSING_SOURCE', $missingSources);
        }

        $additions = [];
        foreach ($required as $path) {
            if (!isset($seen[$path])) {
                $files[] = $path;
                $additions[] = $path;
            }
        }
        $candidate = $manifest;
        $candidate['sifFiles'] = $files;
        return [
            'status' => 'CANDIDATE_ONLY',
            'production_authorized' => false,
            'deploy_allowed' => false,
            'source_validated' => true,
            'required_paths' => count($required),
            'added_paths' => $additions,
            'candidate_manifest' => $candidate,
        ];
    }

    private static function validPath(mixed $path): bool
    {
        if (!is_string($path) || $path === '' || strlen($path) > 512
            || str_contains($path, "\\") || str_contains($path, "\0")
            || str_starts_with($path, '/') || str_contains($path, '//')
            || !preg_match('~^[A-Za-z0-9._/+@-]+$~D', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '.' || $part === '..' || $part === '') return false;
        }
        return true;
    }

    private static function refused(string $status, array $missing = []): array
    {
        return [
            'status' => $status,
            'production_authorized' => false,
            'deploy_allowed' => false,
            'source_validated' => false,
            'missing_source' => $missing,
            'candidate_manifest' => null,
        ];
    }
}
