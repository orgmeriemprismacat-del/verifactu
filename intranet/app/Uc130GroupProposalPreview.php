<?php
declare(strict_types=1);

/**
 * UC-130: pure, read-only preview of externally resolved commercial prices.
 *
 * This class NEVER calculates a tariff, accepts a payment, writes a price,
 * confirms a proposal or declares fiscal coverage. A trusted, authorized
 * caller must retrieve versions, group membership, course-specific tariffs
 * and SIF coverage before exposing any result to an actor.
 */
final class Uc130GroupProposalPreview
{
    private const MAX_MEMBERS = 200;
    private const MAX_LINE_CENTS = 100000000000;

    /**
     * @param list<array<string,mixed>> $members
     * @return array<string,mixed>
     */
    public static function build(array $members, string $sourceVersion): array
    {
        if ($sourceVersion === '' || strlen($sourceVersion) > 128) {
            throw new InvalidArgumentException('UC130_VERSION_REQUIRED', 422);
        }
        if (!array_is_list($members) || count($members) < 1 || count($members) > self::MAX_MEMBERS) {
            throw new InvalidArgumentException('UC130_MEMBERS_INVALID', 422);
        }

        $seen = [];
        $rows = [];
        $before = 0;
        $suggested = 0;
        $complete = true;
        $requiresFiscalReview = false;
        $hasNegotiatedPrice = false;

        foreach ($members as $member) {
            if (!is_array($member)) {
                throw new InvalidArgumentException('UC130_MEMBER_INVALID', 422);
            }
            $id = $member['id_insc'] ?? null;
            $course = $member['course_edition'] ?? null;
            $basis = $member['price_basis'] ?? null;
            $reference = $member['source_reference'] ?? null;
            $fiscal = $member['fiscal_coverage'] ?? null;
            if (!is_int($id) || $id < 1 || isset($seen[$id])
                || !is_string($course) || trim($course) === '' || strlen($course) > 120
                || !in_array($basis, ['tariff', 'agreed'], true)
                || !is_string($reference) || trim($reference) === '' || strlen($reference) > 128
                || !in_array($fiscal, ['unknown', 'none', 'existing'], true)) {
                throw new InvalidArgumentException('UC130_MEMBER_SOURCE_INVALID', 422);
            }
            $seen[$id] = true;
            $current = self::cents($member['current_cents'] ?? null);
            $candidate = array_key_exists('candidate_cents', $member) && $member['candidate_cents'] === null
                ? null : self::cents($member['candidate_cents'] ?? null);

            $before += $current;
            if ($candidate === null) {
                $complete = false;
            } else {
                $suggested += $candidate;
            }
            $hasNegotiatedPrice = $hasNegotiatedPrice || $basis === 'agreed';
            $requiresFiscalReview = $requiresFiscalReview || $fiscal !== 'none';
            $rows[] = [
                'id_insc' => $id,
                'course_edition' => $course,
                'price_basis' => $basis,
                'source_reference' => $reference,
                'fiscal_coverage' => $fiscal,
                'current_cents' => $current,
                'candidate_cents' => $candidate,
                'difference_cents' => $candidate === null ? null : $candidate - $current,
                // Negotiated prices are ALWAYS retained as effective values.
                // The same holds for ordinary prices pending approval.
                'effective_cents' => $current,
                'requires_explicit_confirmation' => $candidate !== null && $candidate !== $current,
            ];
        }

        return [
            'source_version' => $sourceVersion,
            'entries' => $rows,
            'current_total_cents' => $before,
            'candidate_total_cents' => $complete ? $suggested : null,
            'difference_total_cents' => $complete ? $suggested - $before : null,
            'effective_total_cents' => $before,
            'complete' => $complete,
            'has_agreed_prices' => $hasNegotiatedPrice,
            'requires_fiscal_review' => $requiresFiscalReview,
            'requires_explicit_confirmation' => true,
            'can_apply' => false,
            'writes_performed' => false,
            'authoritative_fiscal_balance' => null,
        ];
    }

    private static function cents(mixed $value): int
    {
        if (!is_int($value) || $value < 0 || $value > self::MAX_LINE_CENTS) {
            throw new InvalidArgumentException('UC130_INVALID_CENTS', 422);
        }
        return $value;
    }
}
