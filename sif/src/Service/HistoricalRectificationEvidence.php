<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Independent, documented UC-011 review of a historical R invoice. No inference from group/amount. */
final class HistoricalRectificationEvidence
{
    public static function prepare(array $evidence, int $legacyRectificationId): array
    {
        $review = $evidence['rectification'] ?? null;
        if (!is_array($review) || array_is_list($review)) {
            throw SifException::validation('Historical R needs reviewed original and rectification mode');
        }
        foreach (['original_link_verified', 'mode_verified', 'reason_verified'] as $flag) {
            if (($review[$flag] ?? null) !== true) {
                throw SifException::validation('Historical R evidence is not independently verified');
            }
        }
        $originalId = filter_var($review['original_legacy_id'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($originalId === false || $originalId === $legacyRectificationId) {
            throw SifException::validation('Historical R original source ID is invalid');
        }
        $uuid = strtolower(trim((string) ($review['original_uuid_factura'] ?? '')));
        if (preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Historical R original UUID is invalid');
        }
        $originalNumber = trim((string) ($review['original_num_visible'] ?? ''));
        if ($originalNumber === '' || strlen($originalNumber) > 30) {
            throw SifException::validation('Historical R original visible number is required');
        }
        $mode = strtoupper(trim((string) ($review['mode'] ?? '')));
        if (!in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw SifException::validation('Historical R mode requires explicit reviewed classification');
        }
        $reason = strtoupper(trim((string) ($review['reason'] ?? '')));
        if (preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D', $reason) !== 1) {
            throw SifException::validation('Historical R reason requires explicit reviewed classification');
        }
        $reference = trim((string) ($review['review_reference'] ?? ''));
        if (strlen($reference) < 8 || strlen($reference) > 160) {
            throw SifException::validation('Historical R requires an independent review reference');
        }
        $archiveDecision = null;
        if (preg_match('/^D\\d{4}\\/\\d+$/D', strtoupper($originalNumber)) === 1) {
            if (($review['archive_alias_audit_verified'] ?? null) !== true
                || ($review['archive_alias_decision'] ?? null)
                    !== 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01') {
                throw SifException::validation('Historical R parent uses D-archive numbering without approved alias audit evidence');
            }
            $archiveDecision = (string) $review['archive_alias_decision'];
        }
        return [
            'original_archive_decision' => $archiveDecision,
            'original_legacy_id' => (int) $originalId,
            'original_uuid_factura' => $uuid,
            'original_num_visible' => $originalNumber,
            'mode' => $mode,
            'reason' => $reason,
            'review_reference_sha256' => hash('sha256', $reference),
        ];
    }
}
