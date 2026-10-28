<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Immutable, private, content-addressed custody. Files are never served by URL. */
final class RefundRegistrationEvidenceSource
{
    public function __construct(private array $config)
    {
    }

    public function load(string $evidenceId): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $evidenceId) !== 1) throw SifException::validation('Invalid refund evidence identifier');
        $root = $this->directory();
        $json = self::readPrivateFile($root . '/' . $evidenceId . '.json', 131072);
        try { $document = json_decode($json, true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::conflict('Stored refund evidence is invalid'); }
        if (!is_array($document) || !hash_equals($evidenceId, RefundRegistrationEvidenceVerifier::documentId($document))) {
            throw SifException::conflict('Stored refund evidence identity changed');
        }
        $source = self::readPrivateFile($root . '/' . $evidenceId . '.source', 4 * 1024 * 1024);
        return (new RefundRegistrationEvidenceVerifier($this->config))->verify($document, $source);
    }

    public function import(array $document, string $sourceBytes): array
    {
        if (($this->config['refund_registration']['evidence_import_enabled'] ?? false) !== true) {
            throw SifException::forbidden('Refund evidence intake is disabled');
        }
        $verified = (new RefundRegistrationEvidenceVerifier($this->config))->verify($document, $sourceBytes);
        $json = RefundRegistrationEvidenceVerifier::canonicalJson($document) . "\n";
        if (strlen($json) > 131072) throw SifException::validation('Refund attestation is too large');
        $root = $this->directory();
        $id = $verified['evidence_id'];
        // Publish the source before its envelope. An interrupted intake is
        // recoverable using the same immutable identity; it never moves money.
        $this->writeOnce($root . '/' . $id . '.source', $sourceBytes);
        $this->writeOnce($root . '/' . $id . '.json', $json);
        $this->load($id);
        return ['ok' => true, 'evidence_id' => $id, 'state' => 'VERIFIED_PRIVATE_SOURCE', 'creates_payment' => false];
    }

    public static function readPrivateFile(string $path, int $maxBytes): string
    {
        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw SifException::unavailable('Private refund evidence is unavailable');
        }
        $before = lstat($path);
        if (!is_array($before) || ($before['mode'] & 0077) !== 0 || $before['size'] < 1 || $before['size'] > $maxBytes) {
            throw SifException::unavailable('Private refund evidence permissions or size are invalid');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) throw SifException::unavailable('Private refund evidence cannot be read');
        try {
            $opened = fstat($handle);
            if (!$opened || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino']) {
                throw SifException::unavailable('Private refund evidence changed during access');
            }
            $bytes = stream_get_contents($handle, $maxBytes + 1);
            if (!is_string($bytes) || strlen($bytes) !== $before['size'] || strlen($bytes) > $maxBytes) {
                throw SifException::unavailable('Private refund evidence could not be read completely');
            }
            return $bytes;
        } finally { fclose($handle); }
    }

    public static function assertPrivateDirectory(string $path): string
    {
        if ($path === '' || $path[0] !== '/' || str_contains($path, "\0") || !is_dir($path)) {
            throw SifException::unavailable('Refund private directory must be provisioned outside public roots');
        }
        $normalized = rtrim($path, '/');
        $real = realpath($normalized);
        if ($real === false || $real !== $normalized) throw SifException::unavailable('Refund private directory cannot contain aliases or symlinks');
        $cursor = $normalized;
        while ($cursor !== '/' && $cursor !== '.') {
            if (is_link($cursor)) throw SifException::unavailable('Refund private directory cannot contain symlinks');
            $cursor = dirname($cursor);
        }
        // PAY may legitimately keep htdocs/private beside htdocs/public.
        // Match public roots, not their common hosting parent directory.
        if ((fileperms($real) & 0022) !== 0 || preg_match('~/(?:public|public_html|wwwroot)(?:/|$)~i', $real)) {
            throw SifException::unavailable('Refund evidence directory is public or writable by another principal');
        }
        $repository = dirname(__DIR__, 3);
        $roots = [dirname(__DIR__, 2) . '/public', $repository . '/web', $repository . '/intranet',
            $repository . '/intranet-alumne', $repository . '/intranet-tutor'];
        if (is_string($_SERVER['DOCUMENT_ROOT'] ?? null) && $_SERVER['DOCUMENT_ROOT'] !== '') $roots[] = $_SERVER['DOCUMENT_ROOT'];
        foreach ($roots as $root) {
            $root = rtrim(realpath($root) ?: $root, '/');
            if ($real === $root || str_starts_with($real, $root . '/')) throw SifException::unavailable('Refund evidence cannot be stored in a public application');
        }
        return $real;
    }

    private function directory(): string
    {
        $path = $this->config['refund_registration']['private_evidence_dir'] ?? '';
        if (!is_string($path)) throw SifException::unavailable('Refund private evidence directory is invalid');
        return self::assertPrivateDirectory($path);
    }

    private function writeOnce(string $path, string $bytes): void
    {
        if (file_exists($path) || is_link($path)) {
            if (!hash_equals(hash('sha256', $bytes), hash('sha256', self::readPrivateFile($path, max(strlen($bytes), 1))))) {
                throw SifException::conflict('Existing refund evidence cannot be replaced');
            }
            return;
        }
        $file = @fopen($path, 'xb');
        if ($file === false) {
            // A concurrent identical intake may have won. Never truncate it.
            if (is_file($path) && hash_equals(hash('sha256', $bytes), hash('sha256', self::readPrivateFile($path, max(strlen($bytes), 1))))) return;
            throw SifException::unavailable('Could not reserve immutable refund evidence');
        }
        $complete = false;
        try {
            if (!chmod($path, 0600)) throw SifException::unavailable('Could not protect refund evidence');
            $offset = 0;
            while ($offset < strlen($bytes)) {
                $written = fwrite($file, substr($bytes, $offset));
                if (!is_int($written) || $written < 1) throw SifException::unavailable('Refund evidence write was not acknowledged');
                $offset += $written;
            }
            if (!fflush($file) || (function_exists('fsync') && !fsync($file))) throw SifException::unavailable('Refund evidence durability was not acknowledged');
            $complete = true;
        } finally {
            fclose($file);
            if (!$complete) @unlink($path);
        }
    }
}
