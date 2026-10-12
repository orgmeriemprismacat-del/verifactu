<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

final class PayReleaseIntegrity
{
    public static function inspect(string $runtime): array
    {
        $root = realpath($runtime);
        $manifest = $root === false ? '' : $root . '/release-manifest.json';
        if (!is_file($manifest)) return ['ok' => false, 'error' => 'RELEASE_MANIFEST_MISSING'];
        try { $files = json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)['files'] ?? null; }
        catch (\Throwable) { return ['ok' => false, 'error' => 'RELEASE_MANIFEST_INVALID']; }
        if (!is_array($files) || $files === []) return ['ok' => false, 'error' => 'RELEASE_MANIFEST_EMPTY'];
        $expected = ['release-manifest.json' => true];
        $mismatches = [];
        foreach ($files as $file) {
            $path = $file['path'] ?? '';
            $hash = $file['sha256'] ?? '';
            if (!is_string($path) || !is_string($hash) || str_contains($path, '..')
                || preg_match('~^[A-Za-z0-9_.\-/]+$~D', $path) !== 1 || $path[0] === '/'
                || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1 || isset($expected[$path])) {
                return ['ok' => false, 'error' => 'RELEASE_MANIFEST_INVALID_PATH'];
            }
            $expected[$path] = true;
            $resolved = realpath($root . '/' . $path);
            if ($resolved === false || !is_file($resolved) || is_link($root . '/' . $path)
                || !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)
                || !hash_equals($hash, hash_file('sha256', $resolved))) $mismatches[] = $path;
        }
        $unexpected = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() && !$file->isLink()) continue;
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (!isset($expected[$relative]) || $file->isLink()) $unexpected[] = $relative;
        }
        return ['ok' => $mismatches === [] && $unexpected === [], 'scope' => 'local_package_bytes_only',
            'checked_files' => count($files), 'mismatches' => $mismatches, 'unexpected_files' => $unexpected];
    }
}
