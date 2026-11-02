<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011: publish immutable private JSONL/manifest files without a TOCTOU overwrite.
 * Caller owns private-directory validation; this class only owns atomic file creation.
 */
final class HistoricalStudentPrivateAtomicPublisher
{
    public static function publish(string $path, string $body): void
    {
        $temporary = $path . '.tmp.' . bin2hex(random_bytes(12));
        $stream = @fopen($temporary, 'x');
        if (!is_resource($stream)) {
            throw new \RuntimeException('PRIVATE_OUTPUT_FAILED');
        }

        try {
            if (!@chmod($temporary, 0600)) {
                throw new \RuntimeException('PRIVATE_OUTPUT_PERMISSIONS_FAILED');
            }
            $length = strlen($body);
            for ($offset = 0; $offset < $length;) {
                $written = @fwrite($stream, substr($body, $offset, min(1048576, $length - $offset)));
                if ($written === false || $written === 0) {
                    throw new \RuntimeException('PRIVATE_WRITE_INCOMPLETE');
                }
                $offset += $written;
            }
            if (!@fflush($stream) || (function_exists('fsync') && !@fsync($stream))) {
                throw new \RuntimeException('PRIVATE_OUTPUT_SYNC_FAILED');
            }
            if (!@fclose($stream)) {
                throw new \RuntimeException('PRIVATE_OUTPUT_CLOSE_FAILED');
            }
            $stream = null;

            // rename() replaces a pre-existing target on Unix. Hard-link creation
            // instead fails atomically when another worker published first.
            if (!@link($temporary, $path)) {
                if (file_exists($path) || is_link($path)) {
                    throw new \RuntimeException('IMMUTABLE_BATCH_CONFLICT');
                }
                throw new \RuntimeException('PRIVATE_ATOMIC_PUBLISH_FAILED');
            }
        } finally {
            if (is_resource($stream)) {
                @fclose($stream);
            }
            @unlink($temporary);
        }
    }
}
