<?php

namespace Prisma\Sif\Service;

final class ReleaseManifestBuilder
{
    public function build(string $baseDir, string $destination, string $gitRevision): array
    {
        $baseDir = realpath($baseDir) ?: '';
        $destination = trim($destination);
        $gitRevision = strtolower(trim($gitRevision));

        if ($baseDir === '' || !is_dir($baseDir)) {
            throw new \RuntimeException('SIF release tree is not available.');
        }
        if ($destination === '') {
            throw new \RuntimeException('Release manifest destination is required.');
        }
        if (preg_match('/^[0-9a-f]{40}$/D', $gitRevision) !== 1) {
            throw new \RuntimeException('Release manifest requires a valid runtime Git revision.');
        }

        $destinationDir = realpath(dirname($destination));
        if ($destinationDir === false || !is_dir($destinationDir)) {
            throw new \RuntimeException('Release manifest directory does not exist.');
        }
        if ($destinationDir === $baseDir
            || str_starts_with($destinationDir, $baseDir . DIRECTORY_SEPARATOR)
        ) {
            throw new \RuntimeException('Release manifest must be stored outside the SIF release tree.');
        }

        $files = [];
        foreach (ReleaseManifestVerifier::governedRoots() as $root) {
            $absolute = $baseDir . '/' . $root;
            if (is_link($absolute)) {
                throw new \RuntimeException('Release tree contains symlink: ' . $root);
            }
            if (!is_dir($absolute)) {
                throw new \RuntimeException('Required SIF release root is missing: ' . $root);
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                $pathName = $file->getPathname();
                $relative = str_replace('\\', '/', substr($pathName, strlen($baseDir) + 1));

                if ($file->isLink() || is_link($pathName)) {
                    throw new \RuntimeException('Release tree contains symlink: ' . $relative);
                }
                if (!$file->isFile()) {
                    continue;
                }

                $path = $file->getRealPath();
                if ($path === false || !str_starts_with($path, $baseDir . DIRECTORY_SEPARATOR)) {
                    throw new \RuntimeException('Release file resolves outside the SIF release tree: ' . $relative);
                }

                $hash = hash_file('sha256', $path);
                if (!is_string($hash)) {
                    throw new \RuntimeException('Could not hash release file: ' . $relative);
                }
                $files[$relative] = $hash;
            }
        }

        ksort($files, SORT_STRING);
        if ($files === []) {
            throw new \RuntimeException('No release files found.');
        }

        $artifactHash = hash(
            'sha256',
            json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
        $manifest = [
            'schema' => 1,
            'git_revision' => $gitRevision,
            'artifact_hash' => $artifactHash,
            'files' => $files,
        ];

        $json = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . PHP_EOL;
        $temp = $destination . '.tmp.' . bin2hex(random_bytes(6));

        if (file_put_contents($temp, $json, LOCK_EX) === false || !rename($temp, $destination)) {
            @unlink($temp);
            throw new \RuntimeException('Could not write release manifest.');
        }
        @chmod($destination, 0640);

        return [
            'ok' => true,
            'manifest_path' => $destination,
            'git_revision' => $gitRevision,
            'artifact_hash' => $artifactHash,
            'file_count' => count($files),
        ];
    }
}
