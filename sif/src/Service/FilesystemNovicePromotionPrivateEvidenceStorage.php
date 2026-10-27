<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Local private-filesystem implementation for UC-111 evidence.
 *
 * The trusted root must be outside every HTTP DocumentRoot. A private
 * subdirectory and exclusive hard-link publication protect immutable blobs
 * against accidental overwrite by concurrent attempts/retries.
 */
final class FilesystemNovicePromotionPrivateEvidenceStorage implements NovicePromotionPrivateEvidenceStorageInterface
{
    private string $root;

    public function __construct(string $root)
    {
        $resolved = realpath(trim($root));
        if ($resolved === false || !is_dir($resolved) || !is_writable($resolved)) {
            throw new \RuntimeException('Novice evidence private storage root is not available.');
        }

        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    public function putPrivate(
        string $sourceLocalPath,
        string $storageRef,
        string $mimeType,
        string $expectedSha256,
        int $expectedSizeBytes
    ): void {
        $this->assertStorageRef($storageRef);
        $source = realpath($sourceLocalPath);
        if ($source === false || !is_file($source) || !is_readable($source)) {
            throw SifException::unavailable('Evidence source bytes are unavailable.');
        }

        $expectedSha256 = strtolower(trim($expectedSha256));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedSha256) !== 1 || $expectedSizeBytes < 1) {
            throw SifException::validation('Evidence integrity metadata is invalid.');
        }

        $size = filesize($source);
        $hash = hash_file('sha256', $source);
        if ($size === false || $hash === false
            || (int) $size !== $expectedSizeBytes
            || !hash_equals($expectedSha256, strtolower($hash))
        ) {
            throw SifException::conflict('Evidence source does not match the expected immutable snapshot.');
        }

        $directory = $this->privateDirectory(true);
        $destination = $this->pathFor($storageRef);
        if ($this->existingMatches($destination, $expectedSha256, $expectedSizeBytes)) {
            return;
        }
        if (file_exists($destination) || is_link($destination)) {
            throw SifException::conflict('Private evidence reference already contains different bytes.');
        }

        // tempnam() creates a new same-filesystem inode, by default mode 0600.
        // link() publishes only when the destination does NOT exist. Unlike
        // rename(), it never replaces an object written by another worker.
        $temporary = tempnam($directory, '.uc111-');
        if ($temporary === false || dirname($temporary) !== $directory) {
            if ($temporary !== false) {
                @unlink($temporary);
            }
            throw SifException::unavailable('Could not reserve a private evidence temporary object.');
        }

        try {
            if (!copy($source, $temporary) || !@chmod($temporary, 0600)) {
                throw SifException::unavailable('Could not write restricted evidence bytes.');
            }
            $writtenSize = filesize($temporary);
            $writtenHash = hash_file('sha256', $temporary);
            if ($writtenSize === false || $writtenHash === false
                || (int) $writtenSize !== $expectedSizeBytes
                || !hash_equals($expectedSha256, strtolower($writtenHash))
            ) {
                throw SifException::conflict('Private evidence integrity verification failed.');
            }

            if (!@link($temporary, $destination)) {
                // A competing attempt may have published exactly the same
                // content. Reuse only if bytes AND restricted mode match.
                if ($this->existingMatches($destination, $expectedSha256, $expectedSizeBytes)) {
                    return;
                }
                if (file_exists($destination) || is_link($destination)) {
                    throw SifException::conflict('Private evidence reference was occupied by different bytes.');
                }
                throw SifException::unavailable('Could not publish immutable private evidence.');
            }

            if (!$this->existingMatches($destination, $expectedSha256, $expectedSizeBytes)) {
                throw SifException::conflict('Published evidence failed integrity verification.');
            }
        } finally {
            @unlink($temporary);
        }
    }

    public function deletePrivate(string $storageRef): void
    {
        $this->assertStorageRef($storageRef);
        if ($this->privateDirectory(false) === null) {
            return;
        }
        $path = $this->pathFor($storageRef);
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw SifException::conflict('Private evidence destination is not a regular file.');
        }
        if (is_file($path) && !@unlink($path)) {
            throw SifException::unavailable('Could not delete private evidence object.');
        }
    }

    private function privateDirectory(bool $create): ?string
    {
        $directory = $this->root . DIRECTORY_SEPARATOR . 'novice-evidence';
        if (is_link($directory)) {
            throw SifException::conflict('Private evidence directory must not be a symbolic link.');
        }
        if (!is_dir($directory)) {
            if (!$create && !file_exists($directory)) {
                return null;
            }
            if (!$create || !@mkdir($directory, 0700, false)) {
                throw SifException::unavailable('Could not create private evidence directory.');
            }
        }

        clearstatcache(true, $directory);
        $permissions = @fileperms($directory);
        if (is_link($directory) || !is_dir($directory)
            || realpath($directory) !== $directory
            || !is_writable($directory)
            || $permissions === false
            || (($permissions & 0077) !== 0)
        ) {
            throw SifException::conflict('Private evidence directory must be private and canonical.');
        }
        return $directory;
    }

    private function existingMatches(string $path, string $sha256, int $size): bool
    {
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw SifException::conflict('Private evidence storage reference must not be a symbolic link.');
        }
        if (!is_file($path)) {
            return false;
        }
        $permissions = @fileperms($path);
        if ($permissions === false || (($permissions & 0077) !== 0)) {
            throw SifException::conflict('Private evidence object has unsafe filesystem permissions.');
        }
        $existingSize = filesize($path);
        $existingHash = hash_file('sha256', $path);
        return $existingSize === $size
            && is_string($existingHash)
            && hash_equals($sha256, strtolower($existingHash));
    }

    private function assertStorageRef(string $storageRef): void
    {
        if (preg_match(
            '/^novice-evidence\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.bin$/D',
            strtolower(trim($storageRef))
        ) !== 1) {
            throw SifException::validation('Invalid private evidence storage reference.');
        }
    }

    private function pathFor(string $storageRef): string
    {
        return $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, strtolower(trim($storageRef)));
    }
}
