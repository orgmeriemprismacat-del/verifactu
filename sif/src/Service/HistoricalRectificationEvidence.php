<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Independent, documented UC-011 review of a historical R invoice. No inference from group/amount. */
final class HistoricalRectificationEvidence
{
    /**
     * Validate the prepared, hash-stable evidence shape at the canonical
     * service AND repository boundary. A direct CLI must not bypass the
     * reviewed-original contract by passing arbitrary rectification JSON.
     * This validates structure and lineage identity; the actual original
     * and archive decision are additionally checked with locked SIF rows.
     */
    public static function assertPrepared(mixed $link, int $legacyRectificationId): void
    {
        if (!is_array($link) || array_is_list($link)) {
            throw SifException::validation('Historical R requires prepared evidence');
        }
        if ($legacyRectificationId <= 0 || $legacyRectificationId > 2147483647) {
            throw SifException::validation('Historical R source identity is invalid');
        }
        $allowed = [
            'original_archive_decision', 'original_legacy_id',
            'original_uuid_factura', 'original_num_visible',
            'mode', 'reason', 'review_reference_sha256',
        ];
        $actual = array_keys($link);
        sort($allowed);
        sort($actual);
        if ($actual !== $allowed) {
            throw SifException::validation('Historical R evidence fields are missing or unexpected');
        }
        $parentId = $link['original_legacy_id'];
        if (!is_int($parentId) || $parentId <= 0
            || $parentId > 2147483647 || $parentId === $legacyRectificationId) {
            throw SifException::validation('Historical R original source ID is invalid');
        }
        $uuid = $link['original_uuid_factura'];
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Historical R original UUID is not canonical');
        }
        $number = $link['original_num_visible'];
        if (!is_string($number)
            || preg_match('/^([AD])[0-9]{4}\\/[0-9]{1,10}$/D', $number, $matches) !== 1
            || (int) substr($number, 1, 4) <= 0
            || (int) substr($number, 6) <= 0
            || (int) substr($number, 6) > 2147483647) {
            throw SifException::validation('Historical R original visible number is invalid');
        }
        if (!in_array($link['mode'], ['DIFERENCIES', 'SUBSTITUCIO'], true)
            || !is_string($link['reason'])
            || preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D', $link['reason']) !== 1
            || !is_string($link['review_reference_sha256'])
            || preg_match('/^[0-9a-f]{64}$/D', $link['review_reference_sha256']) !== 1) {
            throw SifException::validation('Historical R mode, reason or review proof is invalid');
        }
        $decision = $link['original_archive_decision'];
        if ($matches[1] === 'D') {
            if ($decision !== 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01') {
                throw SifException::validation('Historical D original has no approved archive decision');
            }
        } elseif ($decision !== null) {
            throw SifException::validation('Ordinary A original must not claim a D-archive decision');
        }
    }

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
        $prepared = [
            'original_archive_decision' => $archiveDecision,
            'original_legacy_id' => (int) $originalId,
            'original_uuid_factura' => $uuid,
            'original_num_visible' => $originalNumber,
            'mode' => $mode,
            'reason' => $reason,
            'review_reference_sha256' => hash('sha256', $reference),
        ];
        self::assertPrepared($prepared, $legacyRectificationId);
        return $prepared;
    }
}
