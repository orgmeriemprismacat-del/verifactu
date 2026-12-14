<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Commercial WEB custody. A reservation is not evidence of payment.
 * The only writer is the reservation flow; PAY only reads and verifies.
 * Both hosts must resolve the same private, environment-specific storage.
 */
final class WebGiftCardReservationCustody
{
    private const MAX_BYTES = 20971520;
    private string $root;
    private string $environment;

    public static function enabled(): bool
    {
        return getenv('SIF_GIFT_WEB_CARD_ENABLED') === '1';
    }

    public function __construct(string $localPublicRoot)
    {
        $configured = rtrim(trim((string) getenv('SIF_GIFT_WEB_CARD_ROOT')), DIRECTORY_SEPARATOR);
        $root = $configured !== '' ? realpath($configured) : false;
        $webPublicPath = trim((string) getenv('SIF_GIFT_WEB_PUBLIC_ROOT'));
        $webPublic = $webPublicPath !== '' ? realpath($webPublicPath) : false;
        $localPublic = realpath($localPublicRoot);
        $env = (string) getenv('SIF_ENV');
        if ($root === false || $root !== $configured || !is_dir($root) || !is_readable($root)
            || $webPublic === false || !is_dir($webPublic) || $localPublic === false || !is_dir($localPublic)
            || !in_array($env, ['development', 'test', 'preproduction', 'production'], true)
            || (fileperms($root) & 0007) !== 0) {
            throw new \RuntimeException('GIFT_WEB_CUSTODY_CONFIGURATION_INVALID');
        }
        foreach ([$webPublic, $localPublic] as $public) {
            if ($root === $public || str_starts_with($root, $public . DIRECTORY_SEPARATOR)
                || str_starts_with($public, $root . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('GIFT_WEB_CUSTODY_PUBLIC_ROOT');
            }
        }
        $this->root = $root;
        $this->environment = $env;
    }

    public static function fields(array $gift): array
    {
        $style = $gift['ESTIL'] ?? null;
        if ((!is_int($style) && !is_string($style))
            || preg_match('/^[1-9][0-9]?$/D', (string) $style) !== 1
            || !array_key_exists('DEDICATORIA', $gift)) {
            throw new \RuntimeException('GIFT_WEB_CARD_PERSONALIZATION_INVALID');
        }
        foreach (['CCURS', 'NOM_CURS', 'DESTI', 'ORIGEN', 'CODI'] as $name) {
            if (!is_string($gift[$name] ?? null)) {
                throw new \RuntimeException('GIFT_WEB_CARD_FIELDS_INVALID');
            }
        }
        if (trim($gift['CCURS']) === '' || trim($gift['NOM_CURS']) === '' || trim($gift['CODI']) === ''
            || ($gift['DEDICATORIA'] !== null && !is_string($gift['DEDICATORIA']))) {
            throw new \RuntimeException('GIFT_WEB_CARD_FIELDS_INVALID');
        }
        return [
            'course_code' => $gift['CCURS'], 'course_title' => $gift['NOM_CURS'],
            'style' => 'estil-' . $style, 'recipient' => $gift['DESTI'],
            'dedication' => $gift['DEDICATORIA'] ?? '', 'sender' => $gift['ORIGEN'],
            'code' => trim($gift['CODI']),
        ];
    }

    private function key(int $giftId): string
    {
        if ($giftId <= 0) throw new \RuntimeException('GIFT_WEB_CARD_ID_INVALID');
        return $this->environment . '-gift-' . $giftId;
    }

    public static function cardHash(array $card): string
    {
        return hash('sha256', json_encode($card, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function proof(int $giftId, array $card, string $bytes): array
    {
        return $this->proofFromHash($giftId, self::cardHash($card), $bytes);
    }

    private function proofFromHash(int $giftId, string $cardHash, string $bytes): array
    {
        return ['version' => 1, 'environment' => $this->environment, 'gift_id' => $giftId,
            'card_sha256' => $cardHash, 'pdf_sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)];
    }

    /** MySQL JSON may reorder keys. Compare exact keys and scalar types, not insertion order. */
    private static function sameProof(mixed $actual, array $expected): bool
    {
        if (!is_array($actual)) return false;
        ksort($actual);
        ksort($expected);
        return $actual === $expected;
    }

    private function assertPdf(string $bytes): void
    {
        if (strlen($bytes) > self::MAX_BYTES || !str_starts_with($bytes, '%PDF-')
            || !str_contains(substr($bytes, -1024), '%%EOF')) {
            throw new \RuntimeException('GIFT_WEB_CARD_PDF_INVALID');
        }
    }

    private function readFile(string $file, int $max): string
    {
        clearstatcache(true, $file);
        if (is_link($file) || realpath($file) !== $file || !is_file($file)
            || !is_readable($file) || (fileperms($file) & 0077) !== 0) {
            throw new \RuntimeException('GIFT_WEB_CARD_FILE_UNSAFE');
        }
        $size = filesize($file);
        if ($size === false || $size < 1 || $size > $max) {
            throw new \RuntimeException('GIFT_WEB_CARD_SIZE_INVALID');
        }
        $bytes = file_get_contents($file, false, null, 0, $max + 1);
        clearstatcache(true, $file);
        if (!is_string($bytes) || strlen($bytes) !== $size || is_link($file) || realpath($file) !== $file) {
            throw new \RuntimeException('GIFT_WEB_CARD_READ_FAILED');
        }
        return $bytes;
    }

    /** Read-only. No rendering, repair, write, or public URL. */
    public function read(int $giftId, array $card, ?array $frozenProof = null): ?array
    {
        return $this->readByCardHash($giftId, self::cardHash($card), $frozenProof);
    }

    /** Internal HTTPS reader: no personalization or redemption code in the request. */
    public function readByCardHash(int $giftId, string $cardHash, ?array $frozenProof = null): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $cardHash) !== 1) {
            throw new \RuntimeException('GIFT_WEB_CARD_HASH_INVALID');
        }
        $key = $this->key($giftId);
        $dir = $this->root . DIRECTORY_SEPARATOR . $key;
        clearstatcache(true, $dir);
        if (is_link($dir)) throw new \RuntimeException('GIFT_WEB_CARD_DIRECTORY_UNSAFE');
        if (!file_exists($dir)) return null;
        if (!is_dir($dir) || realpath($dir) !== $dir || (fileperms($dir) & 0077) !== 0) {
            throw new \RuntimeException('GIFT_WEB_CARD_DIRECTORY_UNSAFE');
        }
        $meta = $this->readFile($dir . '/metadata.json', 4096);
        $bytes = $this->readFile($dir . '/card.pdf', self::MAX_BYTES);
        $this->assertPdf($bytes);
        $proof = $this->proofFromHash($giftId, $cardHash, $bytes);
        $seal = $this->readFile($dir . '.sealed', 4096);
        if (!self::sameProof(json_decode($seal, true, 16, JSON_THROW_ON_ERROR), $proof)
            || !self::sameProof(json_decode($meta, true, 16, JSON_THROW_ON_ERROR), $proof)
            || ($frozenProof !== null && !self::sameProof($frozenProof, $proof))
            || $this->readFile($dir . '/metadata.json', 4096) !== $meta
            || !hash_equals($proof['pdf_sha256'], hash('sha256', $this->readFile($dir . '/card.pdf', self::MAX_BYTES)))) {
            throw new \RuntimeException('GIFT_WEB_CARD_CUSTODY_MISMATCH');
        }
        return ['storage_key' => $key . '/card.pdf', 'hash' => $proof['pdf_sha256'],
            'size' => $proof['size'], 'reused' => true, 'bytes' => $bytes, 'proof' => $proof];
    }

    /** Exclusive marker publication. No absent marker may authorize a replay. */
    private function publishMarker(string $path, string $contents): void
    {
        $temp = $this->root . '/.gift-marker-' . bin2hex(random_bytes(16));
        $handle = fopen($temp, 'xb');
        if ($handle === false) throw new \RuntimeException('GIFT_WEB_CARD_MARKER_FAILED');
        try {
            if (!chmod($temp, 0600) || fwrite($handle, $contents) !== strlen($contents)
                || !fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
                throw new \RuntimeException('GIFT_WEB_CARD_MARKER_FAILED');
            }
            if (!@link($temp, $path) && !file_exists($path)) {
                throw new \RuntimeException('GIFT_WEB_CARD_MARKER_FAILED');
            }
        } finally {
            fclose($handle);
            @unlink($temp);
        }
        if ($this->readFile($path, 4096) !== $contents) {
            throw new \RuntimeException('GIFT_WEB_CARD_MARKER_MISMATCH');
        }
    }

    /**
     * WEB reservation preparation. A failed initial render is retryable only
     * with the same reservation marker and before the publication seal.
     * An already published (or possibly published) card must never be rendered again.
     */
    public function prepare(int $giftId, array $card, callable $render, bool $newReservation): ?array
    {
        $existing = $this->read($giftId, $card);
        if ($existing !== null) return $existing;
        $key = $this->root . '/' . $this->key($giftId);
        $pending = $key . '.pending';
        $sealed = $key . '.sealed';
        $marker = json_encode(['version'=>1, 'environment'=>$this->environment, 'gift_id'=>$giftId,
            'card_sha256'=>$this->proof($giftId,$card,'')['card_sha256']], JSON_THROW_ON_ERROR);
        clearstatcache();
        if (is_link($pending) || is_link($sealed)) throw new \RuntimeException('GIFT_WEB_CARD_MARKER_UNSAFE');
        if (!file_exists($pending)) {
            if (file_exists($sealed)) throw new \RuntimeException('GIFT_WEB_CARD_PUBLICATION_REVIEW_REQUIRED');
            if (!$newReservation) return null;
            if (!is_writable($this->root)) throw new \RuntimeException('GIFT_WEB_CARD_ROOT_NOT_WRITABLE');
            $this->publishMarker($pending, $marker);
        }
        if ($this->readFile($pending, 4096) !== $marker) throw new \RuntimeException('GIFT_WEB_CARD_MARKER_MISMATCH');
        $lock = fopen($pending, 'rb');
        if ($lock === false) throw new \RuntimeException('GIFT_WEB_CARD_LOCK_UNAVAILABLE');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('GIFT_WEB_CARD_LOCK_UNAVAILABLE');
            $existing = $this->read($giftId, $card);
            if ($existing !== null) return $existing;
            clearstatcache(true, $sealed);
            if (is_link($sealed) || file_exists($sealed)) {
                throw new \RuntimeException('GIFT_WEB_CARD_PUBLICATION_REVIEW_REQUIRED');
            }
            if ($this->readFile($pending, 4096) !== $marker) throw new \RuntimeException('GIFT_WEB_CARD_MARKER_MISMATCH');
            return $this->renderAndPublish($giftId, $card, $render, $sealed);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function renderAndPublish(int $giftId, array $card, callable $render, string $sealed): array
    {
        $bytes = $render($card);
        if (!is_string($bytes)) throw new \RuntimeException('GIFT_WEB_CARD_PDF_INVALID');
        $this->assertPdf($bytes);
        $proof = $this->proof($giftId, $card, $bytes);
        $temp = $this->root . '/.gift-stage-' . bin2hex(random_bytes(16));
        if (!mkdir($temp, 0700) || !chmod($temp, 0700)) throw new \RuntimeException('GIFT_WEB_CARD_STAGE_FAILED');
        try {
            foreach (['card.pdf' => $bytes, 'metadata.json' => json_encode($proof, JSON_THROW_ON_ERROR)] as $name => $content) {
                $file = $temp . '/' . $name;
                $handle = fopen($file, 'xb');
                if ($handle === false) throw new \RuntimeException('GIFT_WEB_CARD_STAGE_FAILED');
                try {
                    if (!chmod($file, 0600) || fwrite($handle, $content) !== strlen($content) || !fflush($handle)
                        || (function_exists('fsync') && !fsync($handle))) {
                        throw new \RuntimeException('GIFT_WEB_CARD_STAGE_FAILED');
                    }
                } finally {
                    fclose($handle);
                }
                if (!hash_equals(hash('sha256', $content), hash('sha256', $this->readFile($file, self::MAX_BYTES)))) {
                    throw new \RuntimeException('GIFT_WEB_CARD_STAGE_FAILED');
                }
            }
            // Seal BEFORE exposing the final directory. If publication becomes
            // uncertain, do not render again even if the final directory is lost.
            $this->publishMarker($sealed, json_encode($proof, JSON_THROW_ON_ERROR));
            // A completed target is nonempty: rename cannot replace it.
            $target = $this->root . '/' . $this->key($giftId);
            clearstatcache(true, $target);
            if (!file_exists($target) && !is_link($target)) @rename($temp, $target);
            $result = $this->read($giftId, $card);
            if ($result === null) throw new \RuntimeException('GIFT_WEB_CARD_PUBLICATION_FAILED');
            return $result;
        } finally {
            if (is_dir($temp) && !is_link($temp)) {
                @unlink($temp . '/card.pdf');
                @unlink($temp . '/metadata.json');
                @rmdir($temp);
            }
        }
    }
}
