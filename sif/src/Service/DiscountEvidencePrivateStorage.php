<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-116 private bytes boundary; no HTTP, database, public URL or actor claims.
 * Callers MUST authenticate/authorize the enrollment and bind storageRef in
 * discount_evidence before invoking this component. It grants no access itself.
 */
final class DiscountEvidencePrivateStorage
{
    private string $root;
    /** @var array<string,true> */
    private array $allowedMime = [];

    /** @param list<string> $allowedMimeTypes From trusted server configuration. */
    public function __construct(
        string $privateRoot,
        string $httpDocumentRoot,
        private int $maxBytes,
        array $allowedMimeTypes
    ) {
        $root = realpath(trim($privateRoot));
        $public = realpath(trim($httpDocumentRoot));
        if ($root === false || $public === false || !is_dir($root) || !is_dir($public)
            || is_link(rtrim($privateRoot, '/\\')) || is_link(rtrim($httpDocumentRoot, '/\\'))
            || !is_writable($root) || $this->overlaps($root, $public)
        ) {
            throw SifException::unavailable('Discount evidence private root is not safely configured.');
        }
        if ((fileperms($root) & 0077) !== 0) {
            throw SifException::forbidden('Discount evidence private root permissions are too broad.');
        }
        if ($maxBytes < 1 || $allowedMimeTypes === []) {
            throw SifException::validation('Discount evidence upload policy is incomplete.');
        }
        foreach ($allowedMimeTypes as $value) {
            $mime = strtolower(trim($value));
            if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
                throw SifException::validation('Unsupported discount evidence MIME policy.');
            }
            $this->allowedMime[$mime] = true;
        }
        $this->root = rtrim($root, DIRECTORY_SEPARATOR);
    }

    /**
     * Trusted internal preflight: inspect real bytes without creating a storage
     * folder. Never use a browser filename or claimed MIME as evidence.
     * @return array{content_hash:string,mime_type:string,size_bytes:int}
     */
    public function inspectSource(string $sourcePath): array
    {
        if (is_link($sourcePath) || !is_file($sourcePath) || !is_readable($sourcePath)) {
            throw SifException::unavailable('Discount evidence input is unavailable.');
        }
        $source = realpath($sourcePath);
        if ($source === false) {
            throw SifException::unavailable('Discount evidence input is unavailable.');
        }
        return $this->inspectFile($source);
    }

    /**
     * Store already-authorized local bytes under a caller-generated opaque UUIDv4
     * reference, without overwriting on concurrent requests or retries.
     * @return array{storage_ref:string,content_hash:string,mime_type:string,size_bytes:int,idempotency_reused:bool}
     */
    public function putVerified(
        string $sourcePath,
        string $storageRef,
        string $expectedSha256,
        int $expectedSizeBytes
    ): array {
        $this->assertRef($storageRef);
        $this->assertDigest($expectedSha256);
        if ($expectedSizeBytes < 1 || $expectedSizeBytes > $this->maxBytes) {
            throw SifException::validation('Discount evidence size exceeds the configured limit.');
        }
        $observed = $this->inspectSource($sourcePath);
        $source = realpath($sourcePath);
        if ($source === false) {
            throw SifException::unavailable('Discount evidence input is unavailable.');
        }
        if ($observed['size_bytes'] !== $expectedSizeBytes
            || !hash_equals($expectedSha256, $observed['content_hash'])
        ) {
            throw SifException::conflict('Discount evidence content does not match its expected snapshot.');
        }
        $target = $this->target($storageRef, true);
        if (is_link($target)) {
            throw SifException::forbidden('Discount evidence target cannot be a symbolic link.');
        }
        if (is_file($target)) {
            $this->assertExisting($target, $observed);
            return $this->result($storageRef, $observed, true);
        }
        $temp = tempnam(dirname($target), '.uc116-');
        if ($temp === false) {
            throw SifException::unavailable('Could not allocate private evidence staging.');
        }
        try {
            if (!@chmod($temp, 0600) || !@copy($source, $temp)) {
                throw SifException::unavailable('Could not write private discount evidence.');
            }
            $copy = $this->inspectFile($temp);
            if ($copy !== $observed) {
                throw SifException::conflict('Discount evidence changed during private storage.');
            }
            if (!@link($temp, $target)) {
                if (!is_file($target) || is_link($target)) {
                    throw SifException::unavailable('Could not publish private discount evidence.');
                }
                $this->assertExisting($target, $observed);
                return $this->result($storageRef, $observed, true);
            }
            if ((fileperms($target) & 0077) !== 0) {
                throw SifException::forbidden('Private discount evidence permissions are too broad.');
            }
            return $this->result($storageRef, $observed, false);
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Integrity check for a trusted, authorized caller; returns no bytes/path.
     * @return array{storage_ref:string,content_hash:string,mime_type:string,size_bytes:int}
     */
    public function verifyPrivate(string $storageRef, string $expectedSha256, int $expectedSizeBytes): array
    {
        $this->assertRef($storageRef);
        $this->assertDigest($expectedSha256);
        $target = $this->target($storageRef, false);
        if (is_link($target) || !is_file($target) || !is_readable($target)) {
            throw SifException::unavailable('Private discount evidence is unavailable.');
        }
        if ((fileperms($target) & 0077) !== 0) {
            throw SifException::forbidden('Private discount evidence permissions are too broad.');
        }
        $meta = $this->inspectFile($target);
        if ($meta['size_bytes'] !== $expectedSizeBytes
            || !hash_equals($expectedSha256, $meta['content_hash'])
        ) {
            throw SifException::conflict('Private discount evidence integrity check failed.');
        }
        return array_merge(['storage_ref' => $storageRef], $meta);
    }

    /** Trusted caller only: authorize the case immediately before this call. */
    public function readVerified(string $storageRef, string $expectedSha256, int $expectedSizeBytes): array
    {
        return $this->lockedObject($storageRef, $expectedSha256, $expectedSizeBytes, false, false);
    }

    /**
     * Physical removal only. The caller MUST persist a matching deletion journal
     * before calling this method; allowMissing is exclusively for that recovery.
     * Never use this for fiscal documents or unrelated files.
     */
    public function eraseVerified(string $storageRef, string $expectedSha256, int $expectedSizeBytes, bool $allowMissing = false): array
    {
        return $this->lockedObject($storageRef, $expectedSha256, $expectedSizeBytes, true, $allowMissing);
    }

    private function lockedObject(string $ref, string $hash, int $size, bool $erase, bool $allowMissing): array
    {
        $this->assertRef($ref);
        $this->assertDigest($hash);
        if ($size < 1 || $size > $this->maxBytes) {
            throw SifException::validation('Discount evidence size is invalid.');
        }
        $path = $this->target($ref, false);
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw SifException::forbidden('Private evidence cannot be a symbolic link.');
        }
        if (!file_exists($path)) {
            if ($erase && $allowMissing) return ['already_absent' => true];
            throw SifException::unavailable('Private discount evidence is unavailable.');
        }
        $stream = @fopen($path, 'rb');
        if ($stream === false) throw SifException::unavailable('Private discount evidence cannot be opened.');
        try {
            if (!flock($stream, $erase ? LOCK_EX : LOCK_SH)) {
                throw SifException::unavailable('Private discount evidence cannot be locked.');
            }
            $stat = fstat($stream);
            clearstatcache(true, $path);
            $named = @lstat($path);
            if (!is_array($stat) || !is_array($named)
                || ($stat['mode'] & 0170000) !== 0100000
                || ($stat['mode'] & 0077) !== 0 || $stat['size'] !== $size
                || $stat['ino'] !== $named['ino'] || $stat['dev'] !== $named['dev']
                || ($named['mode'] & 0170000) !== 0100000) {
                throw SifException::conflict('Private evidence object is inconsistent.');
            }
            $bytes = stream_get_contents($stream, $this->maxBytes + 1);
            $mime = is_string($bytes) ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : false;
            if (!is_string($bytes) || strlen($bytes) !== $size || !is_string($mime)
                || !isset($this->allowedMime[$mime]) || !hash_equals($hash, hash('sha256', $bytes))) {
                throw SifException::conflict('Private evidence content integrity check failed.');
            }
            if (!$erase) return ['bytes' => $bytes, 'content_hash' => $hash, 'size_bytes' => $size, 'mime_type' => $mime];
            clearstatcache(true, $path);
            $current = @lstat($path);
            if (!is_array($current) || $current['ino'] !== $stat['ino'] || $current['dev'] !== $stat['dev']
                || ($current['mode'] & 0170000) !== 0100000) {
                throw SifException::conflict('Private evidence path changed before removal.');
            }
            if (!@unlink($path)) throw SifException::unavailable('Private evidence could not be removed.');
            clearstatcache(true, $path);
            if (@lstat($path) !== false) throw SifException::conflict('Private evidence absence cannot be confirmed.');
            return ['already_absent' => false];
        } finally {
            flock($stream, LOCK_UN);
            fclose($stream);
        }
    }

    private function target(string $storageRef, bool $allowCreate): string
    {
        $directory = $this->root . DIRECTORY_SEPARATOR . 'discount-evidence';
        // Inspect BEFORE mkdir: an existing symlink must not create files outside
        // the private root, even if its target is also writable.
        if (is_link($directory)) {
            throw SifException::forbidden('Private evidence folder cannot be a symbolic link.');
        }
        if (!is_dir($directory)) {
            if (!$allowCreate || !@mkdir($directory, 0700)) {
                throw SifException::unavailable('Private evidence folder is unavailable.');
            }
        }
        if (is_link($directory) || realpath($directory) !== $directory
            || (fileperms($directory) & 0077) !== 0
        ) {
            throw SifException::forbidden('Private evidence folder is not isolated.');
        }
        return $directory . DIRECTORY_SEPARATOR . substr($storageRef, strlen('discount-evidence/'));
    }

    /** @return array{content_hash:string,mime_type:string,size_bytes:int} */
    private function inspectFile(string $file): array
    {
        $size = @filesize($file);
        if ($size === false || $size < 1 || $size > $this->maxBytes) {
            throw SifException::validation('Discount evidence size is invalid.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!is_string($mime) || !isset($this->allowedMime[strtolower($mime)])) {
            throw SifException::validation('Discount evidence content type is not allowed.');
        }
        $hash = @hash_file('sha256', $file);
        if (!is_string($hash)) {
            throw SifException::unavailable('Discount evidence cannot be checked.');
        }
        return ['content_hash' => $hash, 'mime_type' => strtolower($mime), 'size_bytes' => (int) $size];
    }

    /** @param array{content_hash:string,mime_type:string,size_bytes:int} $expected */
    private function assertExisting(string $target, array $expected): void
    {
        if (is_link($target) || (fileperms($target) & 0077) !== 0
            || $this->inspectFile($target) !== $expected) {
            throw SifException::conflict('Private discount evidence reference already has different or exposed bytes.');
        }
    }

    /** @param array{content_hash:string,mime_type:string,size_bytes:int} $meta */
    private function result(string $ref, array $meta, bool $reused): array
    {
        return array_merge(['storage_ref' => $ref], $meta, ['idempotency_reused' => $reused]);
    }

    private function assertRef(string $ref): void
    {
        if (preg_match(
            '/^discount-evidence\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.bin$/D',
            $ref
        ) !== 1) {
            throw SifException::validation('Discount evidence reference must be an opaque UUIDv4 object.');
        }
    }

    private function assertDigest(string $hash): void
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw SifException::validation('Expected discount evidence hash is invalid.');
        }
    }

    private function overlaps(string $a, string $b): bool
    {
        $a = rtrim($a, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $b = rtrim($b, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return str_starts_with($a, $b) || str_starts_with($b, $a);
    }
}
