<?php

declare(strict_types=1);

/** Content-addressed, no-overwrite custody of the exact uploaded bytes. */
final class TpvStatementEvidenceStore
{
    private string $root;

    public function __construct(string $root, string $documentRoot)
    {
        $resolved = realpath($root);
        $public = realpath($documentRoot);
        if ($root === '' || $documentRoot === '' || $resolved === false || $public === false
            || !is_dir($resolved) || !is_writable($resolved)
            || $this->within($resolved, $public) || $this->within($resolved, __DIR__)) {
            throw new RuntimeException('Custòdia TPV privada no configurada', 503);
        }
        $this->root = $resolved;
        $this->assertPrivateRoot();
    }

    public function put(string $bytes): string
    {
        $this->assertPrivateRoot();
        if ($bytes === '' || strlen($bytes) > TpvStatementParser::MAX_BYTES) {
            throw new InvalidArgumentException('Fitxer TPV fora de límits', 422);
        }
        $hash = hash('sha256', $bytes);
        $target = $this->root . '/' . $hash . '.tpv';
        if (is_link($target)) throw new RuntimeException('Custòdia TPV no vàlida', 503);
        if (file_exists($target)) {
            $this->verify($target, $hash, strlen($bytes));
            return $hash;
        }
        $tmp = tempnam($this->root, '.tpv-');
        if ($tmp === false) throw new RuntimeException('No es pot custodiar el TPV', 503);
        try {
            if (!chmod($tmp, 0600) || file_put_contents($tmp, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Custòdia TPV incompleta', 503);
            }
            $this->verify($tmp, $hash, strlen($bytes));
            // link() publishes complete bytes atomically and cannot overwrite.
            if (!@link($tmp, $target) && !file_exists($target)) {
                throw new RuntimeException('No es pot publicar la custòdia TPV', 503);
            }
            $this->verify($target, $hash, strlen($bytes));
        } finally {
            @unlink($tmp);
        }
        return $hash;
    }

    private function assertPrivateRoot(): void
    {
        clearstatcache(true, $this->root);
        $mode = @fileperms($this->root);
        // Existing custody files must never be placed in a directory another
        // local user can replace. Group/world-writable roots fail closed.
        if ($mode === false || ($mode & 0022) !== 0) {
            throw new RuntimeException('Directori de custòdia TPV amb permisos insegurs', 503);
        }
    }

    private function verify(string $path, string $hash, int $size): void
    {
        clearstatcache(true, $path);
        $mode = @fileperms($path);
        // Created files are chmod 0600. Do not silently repair an existing
        // artifact whose permissions were later broadened.
        if (is_link($path) || !is_file($path) || $mode === false
            || ($mode & 0077) !== 0 || filesize($path) !== $size
            || !hash_equals($hash, (string) hash_file('sha256', $path))) {
            throw new RuntimeException('La custòdia TPV no supera la verificació', 503);
        }
    }

    private function within(string $path, string $root): bool
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $root = rtrim(str_replace('\\', '/', $root), '/');
        return $path === $root || str_starts_with($path, $root . '/');
    }
}
