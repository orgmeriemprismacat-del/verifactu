<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure, fail-closed UC-111 A111-03 journal progression rules.
 *
 * A state is an OBSERVATION checkpoint, not a permission to mutate legacy,
 * project SIF or send SMTP. Each stage requires a separate live DB verification.
 */
final class NoviceSecretaryDecisionJournalPolicy
{
    private const STAGES = [
        'REQUESTED' => 0,
        'LEGACY_COMMITTED' => 1,
        'SIF_PROJECTED' => 2,
        'OUTBOX_QUEUED' => 3,
    ];

    /**
     * The same durable request identity must be used by HTTP, journal
     * insertion and replay. Never coerce JSON scalars or trim away CR/LF.
     * Whitespace around a textual ID remains supported for compatibility.
     */
    public static function canonicalRequestId(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/[\x00-\x1F\x7F]/', $raw) !== 0) {
            throw SifException::validation('Invalid novice decision request id');
        }

        $value = trim($raw);
        if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $value) !== 1) {
            throw SifException::validation('Invalid novice decision request id');
        }
        return $value;
    }

    /**
     * @return bool true if a state change is required; false if replayed
     */
    public function shouldAdvance(string $current, string $target): bool
    {
        if ($current === 'REVIEW_REQUIRED') {
            throw SifException::conflict('Secretary decision requires manual review.');
        }
        if (!isset(self::STAGES[$current]) || !isset(self::STAGES[$target])) {
            throw SifException::validation('Unrecognized secretary decision checkpoint.');
        }

        $from = self::STAGES[$current];
        $to = self::STAGES[$target];

        if ($to <= $from) {
            return false;
        }
        if ($to !== $from + 1) {
            throw SifException::conflict('Secretary decision checkpoint cannot skip a phase.');
        }
        return true;
    }

    public function statusForLegacy(int $status): string
    {
        return match ($status) {
            1 => 'VALIDATED',
            2 => 'REJECTED',
            default => throw SifException::conflict('Legacy JASOM decision must already be final.'),
        };
    }
}
