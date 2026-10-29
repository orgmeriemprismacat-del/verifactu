<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-111: compare declared evidence MIME with bytes before storing metadata.
 * The configured allowlist/size/hash policy remains the caller's obligation.
 * This is MIME sniffing, not a malware scan or full PDF/image parser.
 */
final class NovicePromotionEvidenceMimeGuard
{
    public static function assertContentMatches(string $sourceLocalPath, string $declaredMime): void
    {
        $declaredMime = strtolower(trim($declaredMime));
        if ($declaredMime === '' || !str_contains($declaredMime, '/')) {
            throw SifException::validation('Invalid novice evidence MIME metadata.');
        }
        if (!is_file($sourceLocalPath) || !is_readable($sourceLocalPath)) {
            throw SifException::unavailable('Novice evidence bytes are unavailable.');
        }
        if (!class_exists(\finfo::class)) {
            throw SifException::unavailable('Evidence MIME inspection is unavailable.');
        }
        try {
            $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($sourceLocalPath);
        } catch (\Throwable $ignored) {
            throw SifException::unavailable('Evidence MIME inspection failed.');
        }
        if (!is_string($detected) || !hash_equals($declaredMime, strtolower(trim($detected)))) {
            throw SifException::validation('Novice evidence content does not match the declared MIME type.');
        }
    }
}
